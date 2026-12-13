<?php

use App\Models\Client;
use App\Models\Stock\StockItem;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/*
 * Reservation safety / concurrency.
 *
 * The guarantee is that the "available" figure is computed *inside* the item's row lock
 * (StockService::reserveUpTo / apply use SELECT ... FOR UPDATE), so two reservations of the same
 * item can never together exceed physical stock, whatever order or timing they are issued in.
 * RefreshDatabase wraps each test in one transaction, so a genuine second blocking connection
 * cannot be used here; instead the race is exercised deterministically — every call starts from
 * the availability the previous one left — and the invariant is asserted. When the two calls are
 * serialised by the lock, this is exactly the state the second one sees.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $this->user = User::factory()->create();
    $this->user->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    $this->actingAs($this->user);

    $client = Client::factory()->create();
    $this->ticket = Ticket::findOrFail(DB::table('tickets')->insertGetId([
        'uuid' => (string) Str::uuid(), 'code' => '4001', 'article' => 'Test', 'description' => 't',
        'client_id' => $client->id, 'etat' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]));
});

it('never over-holds an item across competing reservations', function () {
    $item = StockItem::factory()->create();
    app(StockService::class)->initial($item, 5);

    $first = app(StockService::class)->reserveUpTo($item, 4, $this->ticket);
    $second = app(StockService::class)->reserveUpTo($item, 4, $this->ticket);

    expect((float) $first)->toBe(4.0)
        ->and((float) $second)->toBe(1.0)
        ->and((float) $item->refresh()->reserved_quantity)->toBe(5.0)
        ->and((float) $item->availableQuantity())->toBe(0.0);
})->group('concurrency');

it('leaves physical stock unchanged when reserving', function () {
    $item = StockItem::factory()->create();
    app(StockService::class)->initial($item, 5);

    app(StockService::class)->reserveUpTo($item, 5, $this->ticket);

    expect((float) $item->refresh()->quantity)->toBe(5.0);
});

it('keeps stock non-negative and reserved <= physical across interleaved operations', function () {
    $item = StockItem::factory()->create();
    $stock = app(StockService::class);
    $stock->initial($item, 20);

    // Reserve 5, consume 5, reserve 8 (8 available), release 3, consume the held 5, then reserve
    // far more than is left (clamped). After every step: quantity >= 0 and reserved <= quantity.
    $stock->reserveUpTo($item, 5, $this->ticket);
    $stock->consume($item, 5, $this->ticket);
    $stock->reserveUpTo($item, 8, $this->ticket);
    $stock->release($item, 3, $this->ticket);
    $stock->consume($item, 5, $this->ticket);
    $stock->reserveUpTo($item, 999, $this->ticket);

    $fresh = $item->refresh();
    expect((float) $fresh->quantity)->toBe(10.0)
        ->and((float) $fresh->reserved_quantity)->toBe(10.0)
        ->and((float) $fresh->reserved_quantity)->toBeLessThanOrEqual((float) $fresh->quantity);
})->group('concurrency');
