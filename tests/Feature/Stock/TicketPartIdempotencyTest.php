<?php

use App\Models\Client;
use App\Models\Stock\StockItem;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Stock\InsufficientStockException;
use App\Services\Stock\StockService;
use App\Services\Stock\TicketPartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/*
 * Repeated actions and idempotency on the ticket-part lifecycle: requesting twice accumulates,
 * consuming twice deducts twice (no double-count / no double-release), returning more than consumed
 * is clamped, releasing twice is a no-op the second time, and forgetting after consumption is
 * refused. Guarantees stock is neither deducted nor restored twice for a single intent.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    $this->actingAs($user);

    $client = Client::factory()->create();
    $this->ticket = Ticket::findOrFail(DB::table('tickets')->insertGetId([
        'uuid' => (string) Str::uuid(), 'code' => '8001', 'article' => 'X', 'description' => 't',
        'client_id' => $client->id, 'etat' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]));

    $this->item = StockItem::factory()->create();
    app(StockService::class)->initial($this->item, 20);
});

it('accumulates repeated requests without moving stock', function () {
    $s = app(TicketPartService::class);
    $s->request($this->ticket, $this->item, 3);
    $s->request($this->ticket, $this->item, 2);

    expect((float) $this->item->refresh()->quantity)->toBe(20.0)
        ->and((float) $this->ticket->stockParts()->where('stock_item_id', $this->item->id)->first()->pivot->requested_quantity)->toBe(5.0);
});

it('reserving twice is bounded by availability and never over-holds', function () {
    $s = app(TicketPartService::class);
    $s->reserve($this->ticket, $this->item, 15);
    $s->reserve($this->ticket, $this->item, 15);

    expect((float) $this->item->refresh()->reserved_quantity)->toBe(20.0)
        ->and((float) $this->item->availableQuantity())->toBe(0.0);
});

it('consuming deducts physical stock once per consumed quantity', function () {
    $s = app(TicketPartService::class);
    $s->consume($this->ticket, $this->item, 4);

    expect((float) $this->item->refresh()->quantity)->toBe(16.0);

    // A second, distinct consumption deducts again (it is a new intent, not a repeat of the same).
    $s->consume($this->ticket, $this->item, 4);

    expect((float) $this->item->refresh()->quantity)->toBe(12.0);
});

it('refuses to consume beyond physical stock and leaves stock untouched', function () {
    $s = app(TicketPartService::class);

    expect(fn () => $s->consume($this->ticket, $this->item, 999))->toThrow(InsufficientStockException::class);
    expect((float) $this->item->refresh()->quantity)->toBe(20.0);
});

it('clamps a return to the consumed quantity and cannot restore more than was used', function () {
    $s = app(TicketPartService::class);
    $s->consume($this->ticket, $this->item, 3);

    // Ask to return 999: only 3 was consumed, so only 3 goes back.
    $s->returnPart($this->ticket, $this->item, 999);

    $pivot = $this->ticket->stockParts()->where('stock_item_id', $this->item->id)->first()->pivot;

    expect((float) $this->item->refresh()->quantity)->toBe(20.0)
        ->and((float) $pivot->consumed_quantity)->toBe(0.0)
        ->and((float) $pivot->returned_quantity)->toBe(3.0);
});

it('releasing twice frees only the held amount and the second release is a no-op', function () {
    $s = app(TicketPartService::class);
    $s->reserve($this->ticket, $this->item, 5);

    $first = $s->release($this->ticket, $this->item, 5);
    $second = $s->release($this->ticket, $this->item, 5);

    expect((float) $first)->toBe(5.0)
        ->and((float) $second)->toBe(0.0)
        ->and((float) $this->item->refresh()->reserved_quantity)->toBe(0.0);
});

it('refuses to forget a consumed part (must return it instead)', function () {
    $s = app(TicketPartService::class);
    $s->consume($this->ticket, $this->item, 2);

    expect(fn () => $s->forget($this->ticket, $this->item))->toThrow(InvalidArgumentException::class);
});
