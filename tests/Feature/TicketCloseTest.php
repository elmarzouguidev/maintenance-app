<?php

use App\Constants\Etat;
use App\Constants\Status;
use App\Models\Client;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TicketSla;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * Forced ticket closure: the terminal CLOSED status, the ticket.close permission (SuperAdmin
 * bypasses through Gate::before), the guarded close action and the disappearance of SLA/aging
 * indicators once a ticket is closed.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();
    insertTicketStatuses();

    $this->client = Client::factory()->create(['entreprise' => 'Atlas Services'])->refresh();
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));

    $this->addHistory = fn (Ticket $ticket, int $statusId, string $startAt): int => DB::table('ticket_status')->insertGetId([
        'status_id' => $statusId,
        'ticket_id' => $ticket->id,
        'user_id' => $this->admin->id,
        'description' => 'Étape',
        'start_at' => $startAt,
        'ticket_stop' => false,
        'created_at' => $startAt,
        'updated_at' => $startAt,
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('ships the closed status, its label and the ticket.close permission', function () {
    expect(Status::CLOSED)->toBe(14)
        ->and(Status::TICKET_STATUS['closed'])->toBe(Status::CLOSED)
        ->and(__('status.statuses.'.Status::CLOSED))->toBe('Clôturé')
        ->and(Permission::query()->where('name', 'ticket.close')->where('guard_name', 'admin')->exists())->toBeTrue()
        ->and(DB::table('statuses')->where('id', Status::CLOSED)->where('slug', 'closed')->exists())->toBeTrue();
});

it('forces a ticket closed with a history entry and hides its aging indicators', function () {
    config()->set('ticket-sla.thresholds', [Status::EN_COURS_DE_REPARATION => 24]);
    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::EN_COURS_DE_REPARATION]);
    ($this->addHistory)($ticket, Status::NON_TRAITE, '2026-12-09 09:00:00');
    ($this->addHistory)($ticket, Status::EN_COURS_DE_REPARATION, '2026-12-10 09:00:00');

    Carbon::setTestNow('2026-12-12 09:00:00');

    $this->actingAs($this->admin)
        ->get($ticket->url)
        ->assertOk()
        ->assertSee('Temps dans cette étape')
        ->assertSee('En retard')
        ->assertSee('Clôturer le ticket');

    $this->actingAs($this->admin)
        ->get(route('admin:tickets.list.old'))
        ->assertOk()
        ->assertSee('Clôturer le ticket 1042')
        ->assertSee('Modifier le ticket 1042')
        ->assertSee('id="close-ticket"', false);

    $this->actingAs($this->admin)
        ->post(route('admin:tickets.close', $ticket->uuid), ['reason' => 'Client injoignable'])
        ->assertRedirect($ticket->url)
        ->assertSessionHas('success', 'Le ticket a été clôturé.');

    $ticket->refresh();

    expect((int) $ticket->status)->toBe(Status::CLOSED)
        ->and($ticket->isClosed())->toBeTrue()
        ->and(TicketSla::current($ticket))->toBeNull()
        ->and(TicketSla::isOverdue($ticket))->toBeFalse()
        ->and(TicketSla::durations($ticket))->toBe([]);

    $history = DB::table('ticket_status')->where('ticket_id', $ticket->id)->where('status_id', Status::CLOSED)->first();

    expect($history)->not->toBeNull()
        ->and((int) $history->user_id)->toBe($this->admin->id)
        ->and($history->start_at)->toBe('2026-12-12 09:00:00')
        ->and($history->description)->toContain('a clôturé le ticket')
        ->and($history->description)->toContain('Client injoignable');

    $this->actingAs($this->admin)
        ->get($ticket->url)
        ->assertOk()
        ->assertSee('Clôturé')
        ->assertDontSee('Temps dans cette étape')
        ->assertDontSee('En retard')
        ->assertDontSee('Clôturer le ticket')
        ->assertDontSee('id="close-ticket"', false);

    $this->actingAs($this->admin)
        ->get(route('admin:tickets.list.old'))
        ->assertOk()
        ->assertSee('>1042<', false)
        ->assertSee('Clôturé')
        ->assertDontSee('Modifier le ticket 1042')
        ->assertDontSee('Clôturer le ticket 1042')
        ->assertDontSee('id="close-ticket"', false)
        ->assertDontSee('En retard')
        ->assertDontSee('bg-status-danger-soft', false);

    $this->actingAs($this->admin)
        ->get($ticket->historical_url)
        ->assertOk()
        ->assertSee('a clôturé le ticket')
        ->assertDontSee('Durée :');
});

it('lets a user with the permission close a ticket and refuses a user without it', function () {
    $closer = userWithPermissions(['ticket.browse', 'ticket.read', 'ticket.close']);
    $viewer = userWithPermissions(['ticket.browse', 'ticket.read']);

    $allowed = insertTicket($this->client->id, '1042', ['status' => Status::A_REPARER]);
    $refused = insertTicket($this->client->id, '1043', ['status' => Status::A_REPARER]);

    $this->actingAs($viewer)
        ->get($allowed->url)
        ->assertOk()
        ->assertDontSee('Clôturer le ticket');

    $this->actingAs($viewer)
        ->withViewErrors([])
        ->get(route('admin:tickets.list.old'))
        ->assertOk()
        ->assertSee('>1042<', false)
        ->assertDontSee('Clôturer le ticket 1042')
        ->assertDontSee('id="close-ticket"', false);

    $this->post(route('admin:tickets.close', $allowed->uuid))
        ->assertForbidden();
    expect((int) $allowed->fresh()->status)->toBe(Status::A_REPARER);

    $this->actingAs($closer)
        ->get($allowed->url)
        ->assertOk()
        ->assertSee('Clôturer le ticket');

    $this->actingAs($closer)
        ->withViewErrors([])
        ->get(route('admin:tickets.list.old'))
        ->assertOk()
        ->assertSee('Clôturer le ticket 1042')
        ->assertSee('id="close-ticket"', false);

    $this->post(route('admin:tickets.close', $allowed->uuid))
        ->assertRedirect($allowed->url);

    expect((int) $allowed->fresh()->status)->toBe(Status::CLOSED);

    $this->actingAs($closer)
        ->post(route('admin:tickets.close', $refused->uuid))
        ->assertRedirect($refused->url);

    $closed = $refused->fresh();
    expect((int) $closed->status)->toBe(Status::CLOSED);

    $this->actingAs($closer)
        ->post(route('admin:tickets.close', $closed->uuid))
        ->assertRedirect($closed->url);

    expect(DB::table('ticket_status')->where('ticket_id', $closed->id)->where('status_id', Status::CLOSED)->count())->toBe(1);
});

it('hides reassignment and editing on closed rows but keeps viewing the photos', function () {
    $technician = User::factory()->create();
    $open = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER, 'user_id' => $technician->id]);
    insertTicket($this->client->id, '1043', ['status' => Status::CLOSED, 'user_id' => $technician->id]);

    $this->actingAs($this->admin)
        ->withViewErrors([])
        ->get(route('admin:tickets.list.old'))
        ->assertOk()
        ->assertSee('Clôturer le ticket 1042')
        ->assertSee('Modifier le ticket 1042')
        ->assertSee('Réassigner le ticket 1042')
        ->assertSee('Photos du ticket 1043')
        ->assertDontSee('Clôturer le ticket 1043')
        ->assertDontSee('Modifier le ticket 1043')
        ->assertDontSee('Réassigner le ticket 1043')
        ->assertSee('openClose(', false);

    $this->actingAs($this->admin)
        ->post(route('admin:tickets.close', $open->uuid))
        ->assertRedirect($open->url);

    expect((int) $open->fresh()->status)->toBe(Status::CLOSED);

    $this->actingAs($this->admin)
        ->withViewErrors([])
        ->get(route('admin:tickets.list.old'))
        ->assertOk()
        ->assertSee('Photos du ticket 1042')
        ->assertDontSee('Clôturer le ticket 1042')
        ->assertDontSee('Modifier le ticket 1042')
        ->assertDontSee('Réassigner le ticket 1042')
        ->assertDontSee('id="close-ticket"', false);
});

it('blocks editing and reassignment of a closed ticket even with the permissions or as SuperAdmin', function () {
    $editor = userWithPermissions(['ticket.browse', 'ticket.read', 'ticket.edit', 'ticket.reassign']);
    $technician = User::factory()->create(['nom' => 'Amrani', 'prenom' => 'Youssef', 'active' => true]);
    $technician->givePermissionTo(technicianPermissions());

    $closed = insertTicket($this->client->id, '1042', [
        'article' => 'Imprimante laser',
        'description' => '<p>Ne démarre plus</p>',
        'etat' => Etat::REPARABLE,
        'status' => Status::CLOSED,
        'user_id' => $this->admin->id,
    ]);

    expect($editor->can('update', $closed))->toBeFalse()
        ->and($editor->can('canReassign', $closed))->toBeFalse();

    $this->actingAs($this->admin)
        ->get($closed->url)
        ->assertOk()
        ->assertDontSee('href="'.$closed->edit.'"', false);

    $this->actingAs($this->admin)
        ->get($closed->edit)
        ->assertRedirect($closed->url)
        ->assertSessionHas('error');

    $update = ['article' => 'Modifié', 'description' => '<p>Modifié</p>', 'client_id' => $this->client->id, 'created_at' => '18-11-2026'];
    $reassign = ['technicien_id' => $technician->id, 'reassignment_reason' => 'Test'];

    $this->actingAs($this->admin)
        ->put($closed->update_url, $update)
        ->assertRedirect($closed->url)
        ->assertSessionHas('error');

    $this->actingAs($this->admin)
        ->post(route('admin:tickets.reassign', $closed->uuid), $reassign)
        ->assertRedirect($closed->url)
        ->assertSessionHas('error');

    $closed->refresh();

    expect($closed->article)->toBe('Imprimante laser')
        ->and((int) $closed->user_id)->toBe($this->admin->id)
        ->and((int) $closed->status)->toBe(Status::CLOSED);

    $historyCount = DB::table('ticket_status')->where('ticket_id', $closed->id)->count();

    $this->actingAs($editor)
        ->get($closed->edit)
        ->assertForbidden();

    $this->actingAs($editor)
        ->put($closed->update_url, $update)
        ->assertForbidden();

    $this->actingAs($editor)
        ->post(route('admin:tickets.reassign', $closed->uuid), $reassign)
        ->assertForbidden();

    expect($closed->fresh()->article)->toBe('Imprimante laser')
        ->and(DB::table('ticket_status')->where('ticket_id', $closed->id)->count())->toBe($historyCount);
});

it('never treats a closed ticket as overdue, even when a threshold is configured for it', function () {
    config()->set('ticket-sla.thresholds', [Status::A_REPARER => 1, Status::CLOSED => 1]);
    DB::table('companies')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'name' => 'CASA MAINTENANCE', 'addresse' => 'Casablanca', 'ice' => '001234567890123']);

    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER]);
    ($this->addHistory)($ticket, Status::A_REPARER, '2026-12-10 09:00:00');
    Carbon::setTestNow('2026-12-12 09:00:00');

    expect(TicketSla::thresholdFor(Status::CLOSED))->toBeNull()
        ->and(TicketSla::thresholds())->not->toHaveKey(Status::CLOSED);

    $this->actingAs($this->admin)->post(route('admin:tickets.close', $ticket->uuid));

    expect(TicketSla::overdueTickets())->toHaveCount(0)
        ->and(TicketSla::isOverdue($ticket->fresh()))->toBeFalse();

    $this->actingAs($this->admin)
        ->withViewErrors([])
        ->get(route('admin:home'))
        ->assertOk()
        ->assertViewHas('overdueCount', 0)
        ->assertDontSee('id="dashboard-overdue"', false);
});

it('keeps a closed ticket out of the diagnostic and repair workflows', function () {
    $technician = User::factory()->create();
    $technician->givePermissionTo(technicianPermissions());

    $unassigned = insertTicket($this->client->id, '1042', ['status' => Status::CLOSED]);
    $assigned = insertTicket($this->client->id, '1043', ['etat' => Etat::REPARABLE, 'status' => Status::CLOSED, 'user_id' => $technician->id]);

    $this->actingAs($technician)
        ->get($unassigned->diagnose_url)
        ->assertRedirect($unassigned->url)
        ->assertSessionHas('error');
    expect((int) $unassigned->fresh()->status)->toBe(Status::CLOSED);

    $this->actingAs($technician)
        ->get($assigned->repear_url)
        ->assertRedirect($assigned->url)
        ->assertSessionHas('error');
    expect((int) $assigned->fresh()->status)->toBe(Status::CLOSED);

    $this->actingAs($technician)
        ->post($assigned->diagnose_url, ['etat' => Etat::REPARABLE, 'content' => '<p>Rapport</p>', 'type' => 'diagnostique', 'sendreport' => 'yessendit'])
        ->assertForbidden();
    expect((int) $assigned->fresh()->status)->toBe(Status::CLOSED);
});
