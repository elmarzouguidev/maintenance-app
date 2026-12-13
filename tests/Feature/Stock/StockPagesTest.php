<?php

use App\Models\Client;
use App\Models\Finance\BCommand;
use App\Models\Finance\Invoice;
use App\Models\Finance\Provider;
use App\Models\Stock\StockItem;
use App\Models\Stock\StockMovement;
use App\Models\User;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/*
 * Stock UI + HTTP surface: dashboard, item CRUD, adjustments, authorization, purchase receipt,
 * and historical-document compatibility.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $this->superAdmin = User::factory()->create(['active' => true]);
    $this->superAdmin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
});

it('forbids a user without stock permissions from the stock dashboard', function () {
    $plain = User::factory()->create(['active' => true]);

    $this->actingAs($plain)->get(route('admin:stock:home'))->assertForbidden();
});

it('shows the stock dashboard to a permitted user', function () {
    StockItem::factory()->create(['quantity' => 0, 'minimum_stock' => 5]);

    $this->actingAs($this->superAdmin)
        ->get(route('admin:stock:home'))
        ->assertOk()
        ->assertSee('Stock')
        ->assertSee('Rupture de stock');
});

it('creates a stock item with an opening balance movement', function () {
    $this->actingAs($this->superAdmin)
        ->post(route('admin:stock:items.store'), [
            'name' => 'Écran 15"',
            'unit' => 'unité',
            'purchase_price' => 1000,
            'selling_price' => 1500,
            'minimum_stock' => 2,
            'initial_quantity' => 8,
            'active' => 1,
        ])
        ->assertRedirect();

    $item = StockItem::query()->where('name', 'Écran 15"')->firstOrFail();

    expect((float) $item->quantity)->toBe(8.0)
        ->and($item->movements()->where('type', 'initial')->count())->toBe(1);
});

it('updates a stock item without touching its counters', function () {
    $item = StockItem::factory()->create(['quantity' => 7]);

    $this->actingAs($this->superAdmin)
        ->post(route('admin:stock:items.update', $item->uuid), [
            'name' => 'Nom modifié',
            'unit' => 'unité',
            'purchase_price' => 10,
            'selling_price' => 20,
            'minimum_stock' => 1,
            'active' => 1,
            // A malicious quantity must be ignored (not in rules / fillable path).
            'quantity' => 9999,
        ])
        ->assertRedirect();

    $item->refresh();
    expect($item->name)->toBe('Nom modifié')
        ->and((float) $item->quantity)->toBe(7.0);
});

it('adjusts stock up and down through the item endpoint', function () {
    $item = StockItem::factory()->create();
    app(StockService::class)->initial($item, 5);

    $this->actingAs($this->superAdmin)
        ->post(route('admin:stock:items.adjust', $item->uuid), ['direction' => 'in', 'quantity' => 4, 'note' => 'Réappro'])
        ->assertRedirect();
    $this->actingAs($this->superAdmin)
        ->post(route('admin:stock:items.adjust', $item->uuid), ['direction' => 'out', 'quantity' => 2, 'note' => 'Casse'])
        ->assertRedirect();

    expect((float) $item->refresh()->quantity)->toBe(7.0);
});

it('refuses an adjustment without a reason', function () {
    $item = StockItem::factory()->create();

    $this->actingAs($this->superAdmin)
        ->post(route('admin:stock:items.adjust', $item->uuid), ['direction' => 'in', 'quantity' => 4])
        ->assertSessionHasErrors('note');
});

it('refuses a decrease that would make stock negative through HTTP', function () {
    $item = StockItem::factory()->create();
    app(StockService::class)->initial($item, 3);

    $this->actingAs($this->superAdmin)
        ->post(route('admin:stock:items.adjust', $item->uuid), ['direction' => 'out', 'quantity' => 10, 'note' => 'Test'])
        ->assertSessionHasErrors('quantity');

    expect((float) $item->refresh()->quantity)->toBe(3.0);
});

it('receives a linked purchase-order line into stock, partially and then fully', function () {
    $company = DB::table('companies')->insertGetId(['id' => 1, 'uuid' => (string) Str::uuid(), 'name' => 'CASA', 'addresse' => 'Casa', 'ice' => '001234567890123']);
    $provider = Provider::factory()->create();

    $item = StockItem::factory()->create();

    $command = BCommand::findOrFail(DB::table('b_commands')->insertGetId([
        'uuid' => (string) Str::uuid(), 'code' => '00001', 'full_number' => 'BC-00001', 'company_id' => $company, 'provider_id' => $provider->id,
        'date_command' => '2026-12-01', 'price_ht' => 100, 'price_tva' => 20, 'price_total' => 120, 'created_at' => now(), 'updated_at' => now(),
    ]));

    $articleId = DB::table('articles')->insertGetId([
        'uuid' => (string) Str::uuid(), 'stock_item_id' => $item->id, 'articleable_id' => $command->id, 'articleable_type' => BCommand::class,
        'designation' => 'Vis M3', 'quantity' => 10, 'prix_unitaire' => 10, 'montant_ht' => 100, 'remise' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // First: partial receipt of 4.
    $this->actingAs($this->superAdmin)
        ->post(route('admin:stock:receipts.store', $command->uuid), ['quantities' => [$articleId => 4]])
        ->assertRedirect();

    expect((float) $item->refresh()->quantity)->toBe(4.0);

    // Second: ask for 100 but only 6 remain -> clamps to 6.
    $this->actingAs($this->superAdmin)
        ->post(route('admin:stock:receipts.store', $command->uuid), ['quantities' => [$articleId => 100]])
        ->assertRedirect();

    expect((float) $item->refresh()->quantity)->toBe(10.0);
});

it('does not receive lines that have no stock item', function () {
    $company = DB::table('companies')->insertGetId(['id' => 1, 'uuid' => (string) Str::uuid(), 'name' => 'CASA', 'addresse' => 'Casa', 'ice' => '001234567890123']);
    $provider = Provider::factory()->create();

    $command = BCommand::findOrFail(DB::table('b_commands')->insertGetId([
        'uuid' => (string) Str::uuid(), 'code' => '00002', 'full_number' => 'BC-00002', 'company_id' => $company, 'provider_id' => $provider->id,
        'date_command' => '2026-12-01', 'price_ht' => 100, 'price_tva' => 20, 'price_total' => 120, 'created_at' => now(), 'updated_at' => now(),
    ]));

    $articleId = DB::table('articles')->insertGetId([
        'uuid' => (string) Str::uuid(), 'stock_item_id' => null, 'articleable_id' => $command->id, 'articleable_type' => BCommand::class,
        'designation' => 'Service', 'quantity' => 1, 'prix_unitaire' => 100, 'montant_ht' => 100, 'remise' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($this->superAdmin)
        ->post(route('admin:stock:receipts.store', $command->uuid), ['quantities' => [$articleId => 5]])
        ->assertRedirect();

    expect(StockMovement::query()->where('type', 'receipt')->count())->toBe(0);
});

it('keeps existing document lines untouched when stock_item_id is null (historical compatibility)', function () {
    // A line as it exists in production: no stock link, its own designation and amounts.
    $client = Client::factory()->create();
    $invoiceId = DB::table('invoices')->insertGetId([
        'uuid' => (string) Str::uuid(), 'code' => '00001', 'full_number' => 'FACTURE-00001', 'company_id' => insertTestCompany(),
        'client_id' => $client->id, 'price_ht' => 200, 'price_total' => 240, 'price_tva' => 40, 'status' => 'non-paid',
        'invoice_date' => '2026-01-01', 'due_date' => '2026-02-01', 'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('articles')->insert([
        'uuid' => (string) Str::uuid(), 'stock_item_id' => null, 'articleable_id' => $invoiceId, 'articleable_type' => Invoice::class,
        'designation' => "Main d'œuvre", 'quantity' => 2, 'prix_unitaire' => 100, 'montant_ht' => 200, 'remise' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $line = DB::table('articles')->where('articleable_id', $invoiceId)->first();

    expect((float) $line->montant_ht)->toBe(200.0)
        ->and($line->stock_item_id)->toBeNull();
});

/**
 * A minimal company row for the foreign key.
 */
function insertTestCompany(): int
{
    return DB::table('companies')->insertGetId([
        'id' => 1, 'uuid' => (string) Str::uuid(), 'name' => 'CASA', 'addresse' => 'Casa', 'ice' => '001234567890999',
    ]);
}
