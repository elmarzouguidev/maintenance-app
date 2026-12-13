<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\TicketPartFormRequest;
use App\Models\Stock\StockItem;
use App\Models\Ticket;
use App\Services\Stock\InsufficientStockException;
use App\Services\Stock\TicketPartService;
use App\Support\Stock\Quantity;
use Illuminate\Http\RedirectResponse;

/**
 * The required-parts panel of a repair ticket. Actions: request (ask for a part), reserve
 * (hold it), release (free a hold), consume (actually use it -> physical stock down), return
 * (put a used part back), forget (drop a line that was never reserved or consumed).
 *
 * A stock movement happens on reserve/release/consume/return, never on request, and never from
 * an estimate or an invoice.
 */
class TicketPartController extends Controller
{
    public function __construct(private TicketPartService $parts) {}

    public function store(TicketPartFormRequest $request, Ticket $ticket): RedirectResponse
    {
        // Server-side authorization, not just a hidden panel: the stock permission AND a ticket
        // relation (assigned technician, or a technician-work manager) are required. See
        // TicketPolicy::manageStockParts.
        $this->authorize('manageStockParts', $ticket);

        $item = StockItem::query()->findOrFail((int) $request->validated('stock_item_id'));
        $quantity = (float) ($request->validated('quantity') ?? 0);
        $note = $request->validated('note');

        try {
            $message = match ($request->validated('action')) {
                'request' => $this->requestPart($ticket, $item, $quantity, $note),
                'reserve' => $this->reservePart($ticket, $item, $quantity, $note),
                'release' => $this->releasePart($ticket, $item, $quantity, $note),
                'consume' => $this->consumePart($ticket, $item, $quantity, $note),
                'return' => $this->returnPart($ticket, $item, $quantity, $note),
                'forget' => $this->forgetPart($ticket, $item),
            };
        } catch (InsufficientStockException|\InvalidArgumentException $e) {
            return redirect()->back()->withErrors(['quantity' => $e->getMessage()])->withInput();
        }

        return redirect()->back()->with('success', $message);
    }

    private function requestPart(Ticket $ticket, StockItem $item, float $quantity, ?string $note): string
    {
        $this->parts->request($ticket, $item, $quantity, $note);

        return 'Pièce demandée sur le ticket.';
    }

    private function reservePart(Ticket $ticket, StockItem $item, float $quantity, ?string $note): string
    {
        $reserved = $this->parts->reserve($ticket, $item, $quantity, $note);

        return Quantity::isPositive($reserved)
            ? number_format((float) $reserved, 2, ',', ' ').' réservé(s) pour ce ticket.'
            : 'Stock insuffisant : aucune quantité réservée.';
    }

    private function releasePart(Ticket $ticket, StockItem $item, float $quantity, ?string $note): string
    {
        $released = $this->parts->release($ticket, $item, $quantity, $note);

        return Quantity::isPositive($released) ? 'Réservation libérée.' : 'Aucune réservation à libérer.';
    }

    private function consumePart(Ticket $ticket, StockItem $item, float $quantity, ?string $note): string
    {
        $this->parts->consume($ticket, $item, $quantity, $note);

        return 'Pièce consommée : stock mis à jour.';
    }

    private function returnPart(Ticket $ticket, StockItem $item, float $quantity, ?string $note): string
    {
        $this->parts->returnPart($ticket, $item, $quantity, $note);

        return 'Pièce retournée au stock.';
    }

    private function forgetPart(Ticket $ticket, StockItem $item): string
    {
        $this->parts->forget($ticket, $item);

        return 'Pièce retirée de la demande du ticket.';
    }
}
