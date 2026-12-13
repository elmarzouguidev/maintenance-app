<?php

use App\Constants\StockMovementType;
use App\Models\Stock\StockItem;
use App\Models\User;
use App\Services\Stock\InsufficientStockException;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

/*
 * The stock domain itself: manual increases / decreases, negative-stock protection, the ledger
 * being the source of truth, and the low / out-of-stock helpers.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $this->user = User::factory()->create();
    $this->user->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    $this->actingAs($this->user);
});

it('records an initial stock as a movement', function () {
    $item = StockItem::factory()->create();

    app(StockService::class)->initial($item, 10);
    $item->refresh();

    expect((float) $item->quantity)->toBe(10.0)
        ->and($item->movements()->count())->toBe(1)
        ->and($item->movements()->first()->type)->toBe(StockMovementType::Initial);
});

it('increases and decreases stock, keeping the ledger aligned with the counters', function () {
    $stock = app(StockService::class);
    $item = StockItem::factory()->create();
    $stock->initial($item, 10);

    $stock->increase($item, 5);
    $stock->decrease($item, 3);

    $item->refresh();

    expect((float) $item->quantity)->toBe(12.0)
        ->and($item->movements()->count())->toBe(3);
});

it('refuses a decrease that would make stock negative', function () {
    $stock = app(StockService::class);
    $item = StockItem::factory()->create();
    $stock->initial($item, 2);

    expect(fn () => $stock->decrease($item, 5))->toThrow(InsufficientStockException::class);

    $item->refresh();
    expect((float) $item->quantity)->toBe(2.0)
        ->and($item->movements()->count())->toBe(1);
});

it('rebuilds the counters from the ledger without deleting movements', function () {
    $stock = app(StockService::class);
    $item = StockItem::factory()->create();
    $stock->initial($item, 7);
    $stock->increase($item, 3);

    // Tamper with the counter as a bad write would.
    StockItem::query()->whereKey($item->id)->update(['quantity' => 999]);

    $stock->recalculate($item->refresh());

    expect((float) $item->refresh()->quantity)->toBe(10.0)
        ->and($item->movements()->count())->toBe(2);
});

it('classifies low and out of stock items', function () {
    $low = StockItem::factory()->create(['quantity' => 3, 'minimum_stock' => 5]);
    $out = StockItem::factory()->create(['quantity' => 0, 'minimum_stock' => 5]);
    $ok = StockItem::factory()->create(['quantity' => 50, 'minimum_stock' => 5]);

    expect($low->isLowStock())->toBeTrue()
        ->and($out->isOutOfStock())->toBeTrue()
        ->and($ok->isLowStock())->toBeFalse()
        ->and($ok->isOutOfStock())->toBeFalse();
});

it('never writes a movement with a non-positive quantity', function () {
    $item = StockItem::factory()->create();

    expect(fn () => app(StockService::class)->increase($item, 0))->toThrow(InvalidArgumentException::class);
    expect(fn () => app(StockService::class)->increase($item, -1))->toThrow(InvalidArgumentException::class);

    expect($item->movements()->count())->toBe(0);
});
