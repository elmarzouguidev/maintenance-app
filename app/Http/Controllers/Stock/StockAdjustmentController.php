<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StockAdjustmentFormRequest;
use App\Models\Stock\StockItem;
use App\Models\Stock\StockMovement;
use App\Services\Stock\InsufficientStockException;
use App\Services\Stock\StockService;
use Illuminate\Http\RedirectResponse;

/**
 * Manual stock adjustments: the only UI entry point that writes a movement besides item
 * creation (opening balance), ticket parts and purchase receipts. Every adjustment needs a
 * reason and is written as an immutable ledger row.
 */
class StockAdjustmentController extends Controller
{
    public function store(StockAdjustmentFormRequest $request, StockItem $item, StockService $stock): RedirectResponse
    {
        abort_unless(auth()->user()->can('stock.adjust'), 403);

        $quantity = (float) $request->validated('quantity');
        $note = $request->validated('note');
        $direction = $request->validated('direction');

        try {
            if ($direction === StockMovement::IN) {
                $stock->increase($item, $quantity, ['user' => auth()->user(), 'note' => $note]);
                $message = 'Entrée de stock enregistrée.';
            } else {
                $stock->decrease($item, $quantity, ['user' => auth()->user(), 'note' => $note]);
                $message = 'Sortie de stock enregistrée.';
            }
        } catch (InsufficientStockException $e) {
            return redirect()->back()->withErrors(['quantity' => $e->getMessage()])->withInput();
        }

        return redirect($item->url)->with('success', $message);
    }
}
