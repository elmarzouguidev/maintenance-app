<?php

namespace App\Http\Controllers\Stock;

use App\Constants\StockMovementType;
use App\Http\Controllers\Controller;
use App\Models\Stock\StockItem;
use App\Models\Stock\StockMovement;
use App\Support\ListSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Read-only stock movement history. Adjustments are the only way to add movements from the UI
 * (see StockAdjustmentController); this controller never writes.
 */
class StockMovementController extends Controller
{
    private const PER_PAGE = 40;

    public function index(Request $request): View
    {
        abort_unless(auth()->user()->can('stock.movements.browse'), 403);

        $search = ListSearch::term();

        $type = $request->input('type');
        $type = is_string($type) && StockMovementType::tryFrom($type) ? $type : null;

        $movements = StockMovement::query()
            ->listing($search)
            ->when($request->filled('stock_item_id'), fn ($q) => $q->where('stock_item_id', (int) $request->input('stock_item_id')))
            ->when($type !== null, fn ($q) => $q->where('type', $type))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('occurred_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('occurred_at', '<=', $request->date('to')))
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $items = StockItem::query()->orderBy('name')->get(['id', 'reference', 'name']);
        $types = collect(StockMovementType::cases())->mapWithKeys(fn (StockMovementType $t): array => [$t->value => $t->label()]);

        return view('theme.pages.Stock.Movements.index', compact('movements', 'items', 'types', 'search'));
    }
}
