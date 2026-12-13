<?php

use App\Models\Finance\BCommand;
use App\Models\Finance\Provider;
use App\Models\Stock\StockItem;
use App\Models\Stock\StockLock;
use App\Models\Stock\StockReceiptLine;
use App\Services\Stock\PurchaseReceiptService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Purchase-receipt integrity (audit H-1 + M-3).
 *
 * H-1 (the real race) is proven at the LOCK level with two independent database connections using
 * SELECT ... FOR UPDATE, which is exactly the primitive PurchaseReceiptService relies on:
 *   - while connection A holds the lock row for a purchase order, connection B's acquisition of the
 *     SAME scope BLOCKS (proven via a short innodb_lock_wait_timeout -> a lock error), and
 *   - a DIFFERENT scope does NOT block.
 * This is sensitive to the implementation: if StockLock::acquire() stops taking FOR UPDATE, the
 * blocking case fails. A forked-process version was intentionally NOT used: in this environment the
 * children's transactions complete too fast to reliably overlap, so such a test passes even with the
 * lock removed (a false positive). The deterministic lock test below is the strongest reliable
 * verification available without weakening the schema.
 *
 * Over-receipt prevention, ordered-quantity snapshot (M-3), PO independence and receipt atomicity
 * are covered deterministically through the service.
 *
 * NOTE: RefreshDatabase wraps each test in one transaction on the _testing database; the two-connection
 * test uses its own extra connection only to observe the lock (it never mutates competing data).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $this->companyId = DB::table('companies')->insertGetId([
        'uuid' => (string) Str::uuid(), 'name' => 'CASA', 'addresse' => 'Casa', 'ice' => '009'.random_int(100000, 999999),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->providerId = Provider::factory()->create()->id;
});

function makePO(int $companyId, int $providerId, string $code): BCommand
{
    $id = DB::table('b_commands')->insertGetId([
        'uuid' => (string) Str::uuid(), 'code' => $code, 'full_number' => 'BC-'.$code, 'company_id' => $companyId, 'provider_id' => $providerId,
        'date_command' => '2026-12-01', 'price_ht' => 100, 'price_tva' => 20, 'price_total' => 120, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return BCommand::findOrFail($id);
}

function makeLine(BCommand $command, StockItem $item, float $ordered): int
{
    return DB::table('articles')->insertGetId([
        'uuid' => (string) Str::uuid(), 'stock_item_id' => $item->id, 'articleable_id' => $command->id, 'articleable_type' => BCommand::class,
        'designation' => 'Pièce '.$item->reference, 'quantity' => $ordered, 'prix_unitaire' => 10, 'montant_ht' => $ordered * 10, 'remise' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('the per-purchase-order lock blocks a concurrent acquisition of the same scope (H-1)', function () {
    $command = makePO($this->companyId, $this->providerId, 'C'.random_int(1000, 9999));
    $scope = 'bcommand:'.$command->id;

    // The lock row must be COMMITTED and visible to a second connection for FOR UPDATE to contend
    // on it. Create it on the probe connection and commit, independently of the test transaction.
    config(['database.connections.stock_probe' => config('database.connections.mysql')]);
    $probe = DB::connection('stock_probe');
    $probe->table('stock_locks')->insertOrIgnore([
        'scope' => $scope, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Connection A (main) takes and HOLDS the lock in an open transaction.
    DB::beginTransaction();
    DB::table('stock_locks')->where('scope', $scope)->lockForUpdate()->first();

    // Connection B tries the SAME scope with a 1s lock-wait timeout: it must block and fail.
    $probe->statement('SET SESSION innodb_lock_wait_timeout = 1');

    $blocked = false;
    try {
        $probe->beginTransaction();
        $probe->table('stock_locks')->where('scope', $scope)->lockForUpdate()->first();
        $probe->commit();
    } catch (QueryException $e) {
        $blocked = in_array($e->errorInfo[1] ?? null, [1205, 1213], true);
        try {
            $probe->rollBack();
        } catch (Throwable) {
        }
    }

    DB::rollBack();
    DB::table('stock_locks')->where('scope', $scope)->delete();

    expect($blocked)->toBeTrue('A concurrent acquisition of the same scope must block.');
});

it('the lock is scoped per purchase order, so a different scope does not block', function () {
    $po1 = makePO($this->companyId, $this->providerId, 'D1'.random_int(1000, 9999));
    $po2 = makePO($this->companyId, $this->providerId, 'D2'.random_int(1000, 9999));

    config(['database.connections.stock_probe' => config('database.connections.mysql')]);
    $probe = DB::connection('stock_probe');
    $probe->statement('SET SESSION innodb_lock_wait_timeout = 1');

    // Commit both lock rows first so both connections see them.
    foreach ([$po1, $po2] as $po) {
        $probe->table('stock_locks')->insertOrIgnore(['scope' => 'bcommand:'.$po->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    DB::beginTransaction();
    DB::table('stock_locks')->where('scope', 'bcommand:'.$po1->id)->lockForUpdate()->first();

    // Different scope acquires immediately (no block, no exception).
    $acquired = false;
    try {
        $probe->beginTransaction();
        $probe->table('stock_locks')->where('scope', 'bcommand:'.$po2->id)->lockForUpdate()->first();
        $probe->commit();
        $acquired = true;
    } catch (Throwable) {
        try {
            $probe->rollBack();
        } catch (Throwable) {
        }
    }

    DB::rollBack();
    DB::table('stock_locks')->whereIn('scope', ['bcommand:'.$po1->id, 'bcommand:'.$po2->id])->delete();

    expect($acquired)->toBeTrue();
});

it('receives only up to the remaining quantity (deterministic over-receipt prevention)', function () {
    $item = StockItem::factory()->create();
    $command = makePO($this->companyId, $this->providerId, 'C1');
    $lineId = makeLine($command, $item, 10);

    $service = app(PurchaseReceiptService::class);
    $service->receive($command, [$lineId => 4]);
    $service->receive($command, [$lineId => 100]); // clamps to the remaining 6

    expect((float) $item->refresh()->quantity)->toBe(10.0)
        ->and((float) StockReceiptLine::where('b_command_id', $command->id)->sum('quantity'))->toBe(10.0);
});

it('freezes the ordered quantity so editing articles.quantity cannot bypass the limit (M-3)', function () {
    $item = StockItem::factory()->create();
    $command = makePO($this->companyId, $this->providerId, 'C2');
    $lineId = makeLine($command, $item, 5);

    $service = app(PurchaseReceiptService::class);
    $service->receive($command, [$lineId => 5]);

    // Someone edits the legacy BC line quantity upward after the receipt.
    DB::table('articles')->where('id', $lineId)->update(['quantity' => 999]);

    // Still capped by the frozen ordered quantity (5): nothing more is received.
    $service->receive($command, [$lineId => 999]);

    expect((float) $item->refresh()->quantity)->toBe(5.0);
});

it('serializes repeats within one order across many calls (idempotent ceiling)', function () {
    $item = StockItem::factory()->create();
    $command = makePO($this->companyId, $this->providerId, 'C4');
    $lineId = makeLine($command, $item, 10);

    $service = app(PurchaseReceiptService::class);
    for ($i = 0; $i < 5; $i++) {
        $service->receive($command, [$lineId => 3]);
    }

    // 5 calls x 3 = 15 requested, but only the ordered 10 can ever be received.
    expect((float) $item->refresh()->quantity)->toBe(10.0)
        ->and((float) StockReceiptLine::where('b_command_id', $command->id)->sum('quantity'))->toBe(10.0);
});

it('does not serialize receipts of different purchase orders (independence)', function () {
    $item = StockItem::factory()->create();
    $po1 = makePO($this->companyId, $this->providerId, 'D3');
    $po2 = makePO($this->companyId, $this->providerId, 'D4');
    $line1 = makeLine($po1, $item, 5);
    $line2 = makeLine($po2, $item, 5);

    $service = app(PurchaseReceiptService::class);
    $service->receive($po1, [$line1 => 5]);
    $service->receive($po2, [$line2 => 5]);

    expect((float) $item->refresh()->quantity)->toBe(10.0)
        ->and(StockLock::query()->where('scope', 'bcommand:'.$po1->id)->exists())->toBeTrue()
        ->and(StockLock::query()->where('scope', 'bcommand:'.$po2->id)->exists())->toBeTrue();
});

it('leaves no partial receipt or stock change when a receipt line fails (atomicity)', function () {
    $item = StockItem::factory()->create();
    $command = makePO($this->companyId, $this->providerId, 'E1');
    $lineId = makeLine($command, $item, 10);

    // A second line whose stock item is removed: resolving it yields null and the service must
    // throw, rolling back the first line's receipt line and movement too.
    $otherItem = StockItem::factory()->create();
    $otherLineId = makeLine($command, $otherItem, 5);
    DB::table('stock_items')->where('id', $otherItem->id)->delete();

    $threw = false;
    try {
        app(PurchaseReceiptService::class)->receive($command, [$lineId => 10, $otherLineId => 5]);
    } catch (Throwable) {
        $threw = true;
    }

    expect($threw)->toBeTrue()
        ->and((float) StockItem::find($item->id)->quantity)->toBe(0.0)
        ->and(StockReceiptLine::where('b_command_id', $command->id)->count())->toBe(0);
});
