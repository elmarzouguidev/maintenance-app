<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\PurchaseReceiptFormRequest;
use App\Models\Finance\BCommand;
use App\Services\Stock\PurchaseReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Receive a purchase order (BCommand) into stock. Only the lines linked to a stock item are
 * receivable; the increase happens at this confirmed receipt, never when the order is created.
 */
class StockPurchaseReceiptController extends Controller
{
    public function __construct(private PurchaseReceiptService $receipts) {}

    public function show(BCommand $command): View
    {
        abort_unless(auth()->user()->can('stock.receive'), 403);

        $lines = $this->receipts->receivableLines($command);
        $received = $this->receipts->receivedByArticle($command);
        $remaining = $this->receipts->remainingByArticle($command);

        return view('theme.pages.Stock.Receipts.show', [
            'command' => $command->load('provider:id,entreprise', 'company:id,name'),
            'lines' => $lines,
            'received' => $received,
            'remaining' => $remaining,
        ]);
    }

    public function store(PurchaseReceiptFormRequest $request, BCommand $command): RedirectResponse
    {
        abort_unless(auth()->user()->can('stock.receive'), 403);

        $written = $this->receipts->receive(
            $command,
            $request->validated('quantities') ?? [],
            $request->validated('note'),
        );

        return redirect(route('admin:stock:receipts.show', $command->uuid))
            ->with('success', $written > 0
                ? $written.' ligne(s) réceptionnée(s) et ajoutée(s) au stock.'
                : 'Aucune quantité à réceptionner : vérifiez les valeurs saisies.');
    }
}
