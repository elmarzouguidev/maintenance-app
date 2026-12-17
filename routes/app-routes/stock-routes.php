<?php

use App\Http\Controllers\Stock\StockAdjustmentController;
use App\Http\Controllers\Stock\StockCategoryController;
use App\Http\Controllers\Stock\StockDashboardController;
use App\Http\Controllers\Stock\StockItemController;
use App\Http\Controllers\Stock\StockItemPhotoController;
use App\Http\Controllers\Stock\StockMovementController;
use App\Http\Controllers\Stock\StockPurchaseReceiptController;
use App\Http\Controllers\Stock\TicketPartController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Stock management (admin:stock:*), mounted under /app/stock.
|--------------------------------------------------------------------------
|
| Every route requires auth (the group is registered with the "auth" middleware in
| bootstrap/app.php). Access is enforced by permission: stock.browse for the lists and
| details, stock.items.manage / stock.categories.manage for editing, stock.adjust for
| adjustments, stock.receive for purchase receipts, stock.parts.manage for ticket parts.
|
*/

Route::get('/', [StockDashboardController::class, 'index'])->can('stock.browse')->name('home');

// Items
Route::group(['prefix' => 'items'], function () {
    Route::get('/', [StockItemController::class, 'index'])->can('stock.browse')->name('items.index');
    Route::get('/create', [StockItemController::class, 'create'])->can('stock.items.manage')->name('items.create');
    Route::post('/create', [StockItemController::class, 'store'])->can('stock.items.manage')->name('items.store');

    Route::group(['prefix' => 'item'], function () {
        Route::get('/{item}', [StockItemController::class, 'show'])->can('stock.browse')->name('items.show');
        Route::get('/{item}/edit', [StockItemController::class, 'edit'])->can('stock.items.manage')->name('items.edit');
        Route::post('/{item}/edit', [StockItemController::class, 'update'])->can('stock.items.manage')->name('items.update');
        Route::delete('/{item}', [StockItemController::class, 'destroy'])->can('stock.items.manage')->name('items.destroy');
        Route::delete('/{item}/photos/{photo}', [StockItemPhotoController::class, 'destroy'])
            ->whereNumber('photo')
            ->can('stock.items.manage')
            ->name('items.photos.destroy');

        // Manual adjustments (in / out) against this item.
        Route::post('/{item}/adjust', [StockAdjustmentController::class, 'store'])->can('stock.adjust')->name('items.adjust');
    });
});

// Categories
Route::group(['prefix' => 'categories'], function () {
    Route::get('/', [StockCategoryController::class, 'index'])->can('stock.browse')->name('categories.index');
    Route::get('/create', [StockCategoryController::class, 'create'])->can('stock.categories.manage')->name('categories.create');
    Route::post('/create', [StockCategoryController::class, 'store'])->can('stock.categories.manage')->name('categories.store');

    Route::group(['prefix' => 'category'], function () {
        Route::get('/{category}/edit', [StockCategoryController::class, 'edit'])->can('stock.categories.manage')->name('categories.edit');
        Route::post('/{category}/edit', [StockCategoryController::class, 'update'])->can('stock.categories.manage')->name('categories.update');
        Route::delete('/{category}', [StockCategoryController::class, 'destroy'])->can('stock.categories.manage')->name('categories.destroy');
    });
});

// Movements (read-only ledger)
Route::get('/movements', [StockMovementController::class, 'index'])->can('stock.movements.browse')->name('movements.index');

// Purchase receipt (BCommand -> stock in)
Route::group(['prefix' => 'receipts'], function () {
    Route::get('/{command}', [StockPurchaseReceiptController::class, 'show'])->can('stock.receive')->name('receipts.show');
    Route::post('/{command}', [StockPurchaseReceiptController::class, 'store'])->can('stock.receive')->name('receipts.store');
});

// Ticket parts (mounted from a ticket)
Route::group(['prefix' => 'tickets'], function () {
    Route::post('/{ticket}/parts', [TicketPartController::class, 'store'])->can('stock.parts.manage')->name('tickets.parts.store');
});
