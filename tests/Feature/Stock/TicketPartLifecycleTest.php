<?php

use App\Constants\StockMovementType;
use App\Models\Client;
use App\Models\Stock\StockItem;
use App\Models\Stock\StockItemTicket;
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
 * Repair-ticket integration: request -> reserve -> consume -> return, plus release and forget.
 * Verifies the pivot roll-up AND the ledger stay consistent, and that requesting a part never
 * moves stock.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $this->user = User::factory()->create();
    $this->user->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    $this->actingAs($this->user);

    $client = Client::factory()->create();
    $this->ticket = Ticket::findOrFail(DB::table('tickets')->insertGetId([
        'uuid' => (string) Str::uuid(), 'code' => '2001', 'article' => 'Imprimante', 'description' => 'Test',
        'client_id' => $client->id, 'etat' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]));

    $this->item = StockItem::factory()->create();
    app(StockService::class)->initial($this->item, 10);
});

function rowFor(Ticket $ticket, StockItem $item): ?StockItemTicket
{
    return StockItemTicket::query()->where('ticket_id', $ticket->id)->where('stock_item_id', $item->id)->first();
}

it('requests a part without moving stock', function () {
    app(TicketPartService::class)->request($this->ticket, $this->item, 4);

    $this->item->refresh();
    expect((float) $this->item->quantity)->toBe(10.0)
        ->and($this->item->movements()->count())->toBe(1) // only the initial
        ->and((float) rowFor($this->ticket, $this->item)->requested_quantity)->toBe(4.0);
});

it('reserves part of the available quantity and holds it', function () {
    $service = app(TicketPartService::class);

    $reserved = $service->reserve($this->ticket, $this->item, 6);

    $this->item->refresh();
    expect((float) $reserved)->toBe(6.0)
        ->and((float) $this->item->quantity)->toBe(10.0)
        ->and((float) $this->item->reserved_quantity)->toBe(6.0)
        ->and((float) $this->item->availableQuantity())->toBe(4.0)
        ->and((float) rowFor($this->ticket, $this->item)->reserved_quantity)->toBe(6.0);
});

it('never reserves more than is available', function () {
    $service = app(TicketPartService::class);
    $service->reserve($this->ticket, $this->item, 8);

    $reserved = $service->reserve($this->ticket, $this->item, 8);

    $this->item->refresh();
    expect((float) $reserved)->toBe(2.0)
        ->and((float) $this->item->reserved_quantity)->toBe(10.0);
});

it('consumes a reserved part: physical stock down, hold released', function () {
    $service = app(TicketPartService::class);
    $service->reserve($this->ticket, $this->item, 3);

    $service->consume($this->ticket, $this->item, 3);

    $this->item->refresh();
    $row = rowFor($this->ticket, $this->item);

    expect((float) $this->item->quantity)->toBe(7.0)
        ->and((float) $this->item->reserved_quantity)->toBe(0.0)
        ->and((float) $row->consumed_quantity)->toBe(3.0)
        ->and((float) $row->reserved_quantity)->toBe(0.0);
});

it('refuses to consume more than the physical stock', function () {
    $service = app(TicketPartService::class);

    expect(fn () => $service->consume($this->ticket, $this->item, 50))
        ->toThrow(InsufficientStockException::class);

    expect((float) $this->item->refresh()->quantity)->toBe(10.0);
});

it('returns a consumed part to stock', function () {
    $service = app(TicketPartService::class);
    $service->consume($this->ticket, $this->item, 4);

    $service->returnPart($this->ticket, $this->item, 4);

    $this->item->refresh();
    $row = rowFor($this->ticket, $this->item);

    expect((float) $this->item->quantity)->toBe(10.0)
        ->and((float) $row->consumed_quantity)->toBe(0.0)
        ->and((float) $row->returned_quantity)->toBe(4.0);
});

it('releases a hold without consuming', function () {
    $service = app(TicketPartService::class);
    $service->reserve($this->ticket, $this->item, 5);

    $service->release($this->ticket, $this->item, 5);

    $this->item->refresh();
    expect((float) $this->item->reserved_quantity)->toBe(0.0)
        ->and((float) $this->item->quantity)->toBe(10.0);
});

it('refuses to forget a part that was consumed', function () {
    $service = app(TicketPartService::class);
    $service->consume($this->ticket, $this->item, 2);

    expect(fn () => $service->forget($this->ticket, $this->item))->toThrow(InvalidArgumentException::class);
});

it('records the ticket as the source of each movement', function () {
    $service = app(TicketPartService::class);
    $service->consume($this->ticket, $this->item, 1);

    $movement = $this->item->movements()->where('type', StockMovementType::Consumption)->first();

    expect($movement->source_type)->toBe($this->ticket->getMorphClass())
        ->and((int) $movement->source_id)->toBe($this->ticket->id);
});
