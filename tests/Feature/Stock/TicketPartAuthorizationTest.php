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
 * M-1: stock operations on a ticket respect the app's ticket authorization. `stock.parts.manage`
 * alone must NOT allow touching another technician's ticket; the assigned technician (with
 * reparations.edit) or a work manager may. SuperAdmin is bound by the same work relation (it does
 * not "work" every ticket), matching TicketPolicy::canRepear / User::repairs().
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $client = Client::factory()->create();

    $this->ticket = Ticket::findOrFail(DB::table('tickets')->insertGetId([
        'uuid' => (string) Str::uuid(), 'code' => '7001', 'article' => 'Imprimante', 'description' => 't',
        'client_id' => $client->id, 'etat' => 1, 'status' => 1,
        'user_id' => null, 'created_at' => now(), 'updated_at' => now(),
    ]));

    $this->item = StockItem::factory()->create();
    app(StockService::class)->initial($this->item, 10);

    $this->url = route('admin:stock:tickets.parts.store', $this->ticket->uuid);
    $this->payload = ['action' => 'request', 'stock_item_id' => $this->item->id, 'quantity' => 1];
});

/** Assign the ticket to $user (the technician who "works" it). */
function assignTicketTo(Ticket $ticket, User $user): void
{
    DB::table('tickets')->where('id', $ticket->id)->update(['user_id' => $user->id]);
    $ticket->refresh();
}

it('allows the assigned technician (reparations.edit) who also holds stock.parts.manage', function () {
    $tech = userWithPermissions(['stock.parts.manage', 'reparations.edit']);
    assignTicketTo($this->ticket, $tech);

    $this->actingAs($tech)->post($this->url, $this->payload)->assertRedirect();

    expect($this->ticket->stockParts()->where('stock_item_id', $this->item->id)->exists())->toBeTrue();
});

it('forbids a user with stock.parts.manage but no ticket relation (M-1)', function () {
    $stranger = userWithPermissions(['stock.parts.manage']);
    // Ticket belongs to someone else.
    $other = userWithPermissions(['reparations.edit']);
    assignTicketTo($this->ticket, $other);

    $this->actingAs($stranger)->post($this->url, $this->payload)->assertForbidden();

    expect($this->ticket->stockParts()->count())->toBe(0);
});

it('forbids the assigned technician who lacks stock.parts.manage', function () {
    $tech = userWithPermissions(['reparations.edit']);
    assignTicketTo($this->ticket, $tech);

    // Route-level ->can('stock.parts.manage') blocks it before the policy.
    $this->actingAs($tech)->post($this->url, $this->payload)->assertForbidden();
});

it('allows a technician-work manager (reparations.manage_assigned) with stock.parts.manage on any ticket', function () {
    $manager = userWithPermissions(['stock.parts.manage', 'reparations.manage_assigned']);
    $other = userWithPermissions(['reparations.edit']);
    assignTicketTo($this->ticket, $other);

    $this->actingAs($manager)->post($this->url, $this->payload)->assertRedirect();

    expect($this->ticket->stockParts()->where('stock_item_id', $this->item->id)->exists())->toBeTrue();
});

it('blocks an unassigned ticket with no work relation even for stock.parts.manage + ticket.work', function () {
    // ticket.work is not, by itself, a relation to *this* ticket; the ticket is unassigned.
    $worker = userWithPermissions(['stock.parts.manage', 'ticket.work']);

    $this->actingAs($worker)->post($this->url, $this->payload)->assertForbidden();
});

it('allows SuperAdmin on any ticket (Gate::before bypass, consistent with the rest of the app)', function () {
    // The app registers Gate::before(fn ($u) => $u->hasRole('SuperAdmin') ? true : null), so a
    // SuperAdmin passes every ability, including canRepear and manageStockParts, on any ticket.
    // This is the existing, documented SuperAdmin behavior; manageStockParts keeps it.
    $super = User::factory()->create(['active' => true]);
    $super->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));

    $this->actingAs($super)->post($this->url, $this->payload)->assertRedirect();

    expect($this->ticket->stockParts()->where('stock_item_id', $this->item->id)->exists())->toBeTrue();
});

it('rejects a direct HTTP request without stock.parts.manage outright', function () {
    $plain = User::factory()->create(['active' => true]);
    assignTicketTo($this->ticket, $plain);

    $this->actingAs($plain)->post($this->url, $this->payload)->assertForbidden();
});
