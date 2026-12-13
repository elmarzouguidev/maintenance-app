<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Stock\StockItem;
use App\Models\Stock\StockMovement;
use Illuminate\Contracts\View\View;

/**
 * Stock dashboard: headline figures, out-of-stock, recent movements. Counts are computed in SQL
 * (never by loading the whole table). Low-stock was removed with the minimum_stock column.
 */
class StockDashboardController extends Controller
{
    public function index(): View
    {
        abort_unless(auth()->user()->can('stock.browse'), 403);

        $stats = [
            'items' => StockItem::query()->count(),
            'active_items' => StockItem::query()->where('active', true)->count(),
            'out' => StockItem::query()->outOfStock()->count(),
            'value' => (float) StockItem::query()->selectRaw('COALESCE(SUM(quantity * purchase_price), 0) as total')->value('total'),
        ];

        $outOfStock = StockItem::query()->outOfStock()->with('category')->orderBy('name')->limit(10)->get();

        $recentMovements = StockMovement::query()
            ->with(['item:id,uuid,reference,name', 'user:id,nom,prenom'])
            ->latest('occurred_at')
            ->latest('id')
            ->limit(12)
            ->get();

        return view('theme.pages.Stock.index', compact('stats', 'outOfStock', 'recentMovements'));
    }
}
