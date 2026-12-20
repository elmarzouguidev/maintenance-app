<?php

use App\Constants\Status;
use App\Models\Client;
use App\Models\TechnicianCapacity;
use App\Models\Ticket;
use App\Models\User;
use App\Support\AdminNavigation;
use App\Support\TicketPlanning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * Technician planning: assigned open tickets grouped by active technician, repair time from
 * the status history, expected delivery date from the SLA threshold, workload suggestions and
 * quick reassignment through the existing ticket reassignment endpoint.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();
    insertTicketStatuses();

    $this->client = Client::factory()->create(['entreprise' => 'Atlas Services'])->refresh();
    $this->userId = User::factory()->create()->id;

    $this->addHistory = fn (Ticket $ticket, int $statusId, string $startAt): int => DB::table('ticket_status')->insertGetId([
        'status_id' => $statusId,
        'ticket_id' => $ticket->id,
        'user_id' => $this->userId,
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

/**
 * An active technician who receives tickets (ticket.work).
 */
function planningTechnician(string $nom, string $prenom): User
{
    return userWithPermissions(['ticket.work'], ['nom' => $nom, 'prenom' => $prenom, 'active' => true]);
}

it('ships the ticket.planning.browse permission ungranted', function () {
    $permission = Permission::query()
        ->where('name', 'ticket.planning.browse')
        ->where('guard_name', 'admin')
        ->first();

    expect($permission)->not->toBeNull()
        ->and($permission?->public_name)->toBe('Voir le planning des techniciens')
        ->and(DB::table('model_has_permissions')->where('permission_id', $permission?->id)->exists())->toBeFalse()
        ->and(DB::table('role_has_permissions')->where('permission_id', $permission?->id)->exists())->toBeFalse();
});

it('forbids the planning page without the ticket.planning.browse permission', function () {
    $this->actingAs(userWithPermissions([]))
        ->get(route('admin:tickets.planning'))
        ->assertForbidden();
});

it('renders the planning board with technicians, loads, repair time and expected delivery dates', function () {
    $planner = userWithPermissions(['ticket.planning.browse']);
    $youssef = planningTechnician('Amrani', 'Youssef');
    $salma = planningTechnician('Bennani', 'Salma');

    $inRepair = insertTicket($this->client->id, '1042', [
        'article' => 'Imprimante laser',
        'status' => Status::EN_COURS_DE_REPARATION,
        'user_id' => $youssef->id,
        'created_at' => '2026-12-10 09:00:00',
        'updated_at' => '2026-12-10 09:00:00',
    ]);
    ($this->addHistory)($inRepair, Status::NON_TRAITE, '2026-12-10 09:00:00');
    ($this->addHistory)($inRepair, Status::EN_COURS_DE_REPARATION, '2026-12-11 09:00:00');

    insertTicket($this->client->id, '1043', [
        'article' => 'Photocopieur',
        'status' => Status::A_REPARER,
        'user_id' => $youssef->id,
    ]);

    $overdue = insertTicket($this->client->id, '1044', [
        'article' => 'Scanner',
        'status' => Status::NON_TRAITE,
        'user_id' => $salma->id,
        'created_at' => '2026-12-10 09:00:00',
        'updated_at' => '2026-12-10 09:00:00',
    ]);
    ($this->addHistory)($overdue, Status::NON_TRAITE, '2026-12-10 09:00:00');

    Carbon::setTestNow('2026-12-12 09:00:00');

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('<title>Planning des techniciens - CASAMAINTENANCE</title>', false)
        ->assertSee('Planning des techniciens')
        ->assertSee('Amrani Youssef')
        ->assertSee('Bennani Salma')
        ->assertSee('1042')
        ->assertSee('Atlas Services')
        ->assertSee('Temps de réparation')
        ->assertSee('1 jour')
        ->assertSee('Livraison prévue')
        ->assertSee('14/12/2026')
        ->assertSee('En retard')
        ->assertSee('Surchargé')
        ->assertSee('Disponible')
        ->assertSee('Rééquilibrage suggéré');
});

it('leaves out closed, returned, delivered and unassigned tickets', function () {
    $planner = userWithPermissions(['ticket.planning.browse']);
    $technician = planningTechnician('Amrani', 'Youssef');

    insertTicket($this->client->id, '1042', ['article' => 'Ticket actif', 'status' => Status::A_REPARER, 'user_id' => $technician->id]);
    insertTicket($this->client->id, '1043', ['article' => 'Ticket clôturé', 'status' => Status::CLOSED, 'user_id' => $technician->id]);
    insertTicket($this->client->id, '1044', ['article' => 'Ticket livré', 'status' => Status::LIVRE, 'user_id' => $technician->id]);
    insertTicket($this->client->id, '1045', ['article' => 'Ticket retourné', 'status' => Status::RETOUR_NON_REPARABLE, 'user_id' => $technician->id]);
    insertTicket($this->client->id, '1046', ['article' => 'Ticket sans technicien', 'status' => Status::A_REPARER]);

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('Ticket actif')
        ->assertDontSee('Ticket clôturé')
        ->assertDontSee('Ticket livré')
        ->assertDontSee('Ticket retourné')
        ->assertDontSee('Ticket sans technicien');
});

it('computes repair time from the repair stage and flags an overdue delivery date', function () {
    config()->set('ticket-sla.thresholds', [Status::EN_COURS_DE_REPARATION => 24]);
    $planner = userWithPermissions(['ticket.planning.browse']);
    $technician = planningTechnician('Amrani', 'Youssef');

    $ticket = insertTicket($this->client->id, '1042', [
        'status' => Status::EN_COURS_DE_REPARATION,
        'user_id' => $technician->id,
        'created_at' => '2026-12-09 09:00:00',
        'updated_at' => '2026-12-09 09:00:00',
    ]);
    ($this->addHistory)($ticket, Status::NON_TRAITE, '2026-12-09 09:00:00');
    ($this->addHistory)($ticket, Status::EN_COURS_DE_REPARATION, '2026-12-11 09:00:00');
    ($this->addHistory)($ticket, Status::EN_COURS_DE_REPARATION, '2026-12-11 10:00:00');

    Carbon::setTestNow('2026-12-12 10:00:00');

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('12/12/2026')
        ->assertSee('1 jour et 1 h')
        ->assertSee('En retard');
});

it('suggests a transfer from the busiest to the least-loaded technician and reassigns through the ticket action', function () {
    $planner = userWithPermissions(['ticket.planning.browse', 'ticket.reassign']);
    $youssef = planningTechnician('Amrani', 'Youssef');
    $salma = planningTechnician('Bennani', 'Salma');

    $toMove = insertTicket($this->client->id, '1042', ['status' => Status::EN_COURS_DE_REPARATION, 'user_id' => $youssef->id]);
    insertTicket($this->client->id, '1043', ['status' => Status::EN_COURS_DE_REPARATION, 'user_id' => $youssef->id]);
    insertTicket($this->client->id, '1044', ['status' => Status::A_REPARER, 'user_id' => $salma->id]);

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('Rééquilibrage suggéré')
        ->assertSee('Déplacer de')
        ->assertSee('Amrani Youssef')
        ->assertSee('Bennani Salma')
        ->assertSee('action="'.route('admin:tickets.reassign', $toMove->uuid).'"', false)
        ->assertSee('Rééquilibrage de charge depuis le planning');

    $this->actingAs($planner)
        ->from(route('admin:tickets.planning'))
        ->post(route('admin:tickets.reassign', $toMove->uuid), [
            'technicien_id' => $salma->id,
            'reassignment_reason' => 'Rééquilibrage de charge depuis le planning',
        ])
        ->assertRedirect(route('admin:tickets.planning'))
        ->assertSessionHas('success');

    expect((int) $toMove->fresh()->user_id)->toBe($salma->id)
        ->and(DB::table('ticket_status')->where('ticket_id', $toMove->id)->orderByDesc('id')->value('description'))
        ->toContain('Bennani Salma');
});

it('renders inline drag-and-drop and quick-select reassignment controls for permitted planners', function () {
    $planner = userWithPermissions(['ticket.planning.browse', 'ticket.reassign']);
    $youssef = planningTechnician('Amrani', 'Youssef');
    $salma = planningTechnician('Bennani', 'Salma');

    $ticket = insertTicket($this->client->id, '1042', ['status' => Status::A_REPARER, 'user_id' => $youssef->id]);
    insertTicket($this->client->id, '1043', ['status' => Status::A_REPARER, 'user_id' => $salma->id]);

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('Glissez un ticket vers un autre technicien')
        ->assertSee('data-planning-drag-handle="'.$ticket->id.'"', false)
        ->assertSee('data-planning-drop-group="'.$salma->id.'"', false)
        ->assertSee('data-planning-drop-target="'.$salma->id.'"', false)
        ->assertSee('id="planning-reassign-'.$ticket->id.'"', false)
        ->assertSee('id="planning-move-'.$ticket->id.'"', false)
        ->assertSee('action="'.route('admin:tickets.reassign', $ticket->uuid).'"', false)
        ->assertSee('name="reassignment_reason" value="Rééquilibrage de charge depuis le planning"', false)
        ->assertSee('startDrag('.$ticket->id, false)
        ->assertSee('dropOn('.$salma->id.')', false);
});

it('keeps suggestions read-only without the ticket.reassign permission', function () {
    $planner = userWithPermissions(['ticket.planning.browse']);
    $youssef = planningTechnician('Amrani', 'Youssef');
    $salma = planningTechnician('Bennani', 'Salma');

    $ticket = insertTicket($this->client->id, '1042', ['status' => Status::EN_COURS_DE_REPARATION, 'user_id' => $youssef->id]);
    insertTicket($this->client->id, '1043', ['status' => Status::EN_COURS_DE_REPARATION, 'user_id' => $youssef->id]);
    insertTicket($this->client->id, '1044', ['status' => Status::A_REPARER, 'user_id' => $salma->id]);

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('Rééquilibrage suggéré')
        ->assertSee('Permission de réassignation requise pour déplacer un ticket.')
        ->assertDontSee('action="'.route('admin:tickets.reassign', $ticket->uuid).'"', false)
        ->assertDontSee('name="reassignment_reason"', false)
        ->assertDontSee('data-planning-drag-handle', false)
        ->assertDontSee('data-planning-drop-group', false)
        ->assertDontSee('data-planning-drop-target', false)
        ->assertDontSee('id="planning-reassign-', false);
});

it('shows an empty state when there is no active technician and a column with no ticket for a technician', function () {
    $planner = userWithPermissions(['ticket.planning.browse']);

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('Aucun technicien actif');

    planningTechnician('Bennani', 'Salma');

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('Bennani Salma')
        ->assertSee('Aucun ticket à planifier');
});

it('computes technician charges and overdue counts from the status history', function () {
    config()->set('ticket-sla.thresholds', [Status::NON_TRAITE => 24, Status::EN_COURS_DE_REPARATION => 72]);
    $youssef = planningTechnician('Amrani', 'Youssef');

    $overdue = insertTicket($this->client->id, '1042', [
        'status' => Status::NON_TRAITE,
        'user_id' => $youssef->id,
        'created_at' => '2026-12-10 09:00:00',
        'updated_at' => '2026-12-10 09:00:00',
    ]);
    ($this->addHistory)($overdue, Status::NON_TRAITE, '2026-12-10 09:00:00');

    $fresh = insertTicket($this->client->id, '1043', [
        'status' => Status::EN_COURS_DE_REPARATION,
        'user_id' => $youssef->id,
        'created_at' => '2026-12-12 09:00:00',
        'updated_at' => '2026-12-12 09:00:00',
    ]);
    ($this->addHistory)($fresh, Status::EN_COURS_DE_REPARATION, '2026-12-12 09:00:00');

    Carbon::setTestNow('2026-12-12 10:00:00');
    $planning = TicketPlanning::make();

    expect($planning['summary'])->toMatchArray([
        'tickets_count' => 2,
        'technicians_count' => 1,
        'overdue_count' => 1,
        'charge_minutes' => (24 + 72) * 60,
    ])->and($planning['technicians'][0])->toMatchArray([
        'count' => 2,
        'overdue_count' => 1,
        'charge_minutes' => (24 + 72) * 60,
    ]);
});

it('paginates the ticket board and keeps the technician filter in the links', function () {
    $planner = userWithPermissions(['ticket.planning.browse']);
    $technician = planningTechnician('Amrani', 'Youssef');

    for ($index = 0; $index < TicketPlanning::TICKETS_PER_PAGE + 2; $index++) {
        insertTicket($this->client->id, (string) (1042 + $index), [
            'article' => 'Ticket '.$index,
            'status' => Status::A_REPARER,
            'user_id' => $technician->id,
        ]);
    }

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('1042')
        ->assertSee((string) (1042 + TicketPlanning::TICKETS_PER_PAGE - 1))
        ->assertDontSee((string) (1042 + TicketPlanning::TICKETS_PER_PAGE))
        ->assertSee('?page=2', false);

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning', ['page' => 2]))
        ->assertOk()
        ->assertSee((string) (1042 + TicketPlanning::TICKETS_PER_PAGE))
        ->assertSee((string) (1042 + TicketPlanning::TICKETS_PER_PAGE + 1))
        ->assertDontSee('1042');

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning', ['technicien' => $technician->id]))
        ->assertOk()
        ->assertSee('Filtré')
        ->assertSee('Voir tous les techniciens')
        ->assertSee('technicien='.$technician->id.'&amp;page=2', false);
});

it('filters the planning board to one technician', function () {
    $planner = userWithPermissions(['ticket.planning.browse']);
    $youssef = planningTechnician('Amrani', 'Youssef');
    $salma = planningTechnician('Bennani', 'Salma');

    insertTicket($this->client->id, '1042', ['article' => 'Ticket de Youssef', 'status' => Status::A_REPARER, 'user_id' => $youssef->id]);
    insertTicket($this->client->id, '1043', ['article' => 'Ticket de Salma', 'status' => Status::A_REPARER, 'user_id' => $salma->id]);

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning', ['technicien' => $salma->id]))
        ->assertOk()
        ->assertSee('Ticket de Salma')
        ->assertDontSee('Ticket de Youssef')
        ->assertSee('Filtré');
});

it('ships the ticket.planning.capacity permission ungranted', function () {
    $permission = Permission::query()
        ->where('name', 'ticket.planning.capacity')
        ->where('guard_name', 'admin')
        ->first();

    expect($permission)->not->toBeNull()
        ->and($permission?->public_name)->toBe('Gérer la capacité des techniciens')
        ->and(DB::table('model_has_permissions')->where('permission_id', $permission?->id)->exists())->toBeFalse()
        ->and(DB::table('role_has_permissions')->where('permission_id', $permission?->id)->exists())->toBeFalse();
});

it('weights technician workload by weekly capacity', function () {
    config()->set('ticket-sla.thresholds', [
        Status::EN_COURS_DE_REPARATION => 72,
        Status::A_REPARER => 48,
    ]);
    $youssef = planningTechnician('Amrani', 'Youssef');
    $salma = planningTechnician('Bennani', 'Salma');

    insertTicket($this->client->id, '1042', ['status' => Status::EN_COURS_DE_REPARATION, 'user_id' => $youssef->id]);
    insertTicket($this->client->id, '1043', ['status' => Status::EN_COURS_DE_REPARATION, 'user_id' => $youssef->id]);
    insertTicket($this->client->id, '1044', ['status' => Status::EN_COURS_DE_REPARATION, 'user_id' => $salma->id]);

    $before = TicketPlanning::make();

    expect($before['technicians'][0])->toMatchArray([
        'charge_minutes' => 144 * 60,
        'weekly_minutes' => TicketPlanning::DEFAULT_WEEKLY_MINUTES,
        'load_label' => 'Surchargé',
    ])->and($before['technicians'][1])->toMatchArray([
        'charge_minutes' => 72 * 60,
        'weekly_minutes' => TicketPlanning::DEFAULT_WEEKLY_MINUTES,
        'load_label' => 'Disponible',
    ]);

    TechnicianCapacity::factory()->create(['user_id' => $salma->id, 'weekly_minutes' => 1200]);

    $after = TicketPlanning::make();

    expect($after['technicians'][0]['load'])->toBe('balanced')
        ->and($after['technicians'][1])->toMatchArray([
            'weekly_minutes' => 1200,
            'load' => 'balanced',
        ]);
});

it('updates technician weekly capacity with the capacity permission and resets the default', function () {
    $manager = userWithPermissions(['ticket.planning.browse', 'ticket.planning.capacity']);
    $technician = planningTechnician('Amrani', 'Youssef');

    $this->actingAs($manager)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('Heures / sem.');

    $this->actingAs($manager)
        ->from(route('admin:tickets.planning'))
        ->post(route('admin:tickets.planning.capacity'), [
            'technician_id' => $technician->id,
            'weekly_hours' => '35',
        ])
        ->assertRedirect(route('admin:tickets.planning'))
        ->assertSessionHas('success');

    expect((int) TechnicianCapacity::query()->where('user_id', $technician->id)->value('weekly_minutes'))->toBe(2100);

    $this->actingAs($manager)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('35');

    $this->actingAs($manager)
        ->from(route('admin:tickets.planning'))
        ->post(route('admin:tickets.planning.capacity'), [
            'technician_id' => $technician->id,
            'weekly_hours' => '40',
        ])
        ->assertRedirect(route('admin:tickets.planning'));

    expect(TechnicianCapacity::query()->where('user_id', $technician->id)->exists())->toBeFalse();
});

it('validates capacity hours and hides capacity editing without the capacity permission', function () {
    $planner = userWithPermissions(['ticket.planning.browse']);
    $manager = userWithPermissions(['ticket.planning.browse', 'ticket.planning.capacity']);
    $technician = planningTechnician('Amrani', 'Youssef');

    $this->actingAs($planner)
        ->get(route('admin:tickets.planning'))
        ->assertOk()
        ->assertSee('Amrani Youssef')
        ->assertDontSee('Heures / sem.');

    $this->actingAs($planner)
        ->post(route('admin:tickets.planning.capacity'), [
            'technician_id' => $technician->id,
            'weekly_hours' => '20',
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->from(route('admin:tickets.planning'))
        ->post(route('admin:tickets.planning.capacity'), [
            'technician_id' => $technician->id,
            'weekly_hours' => '200',
        ])
        ->assertRedirect(route('admin:tickets.planning'))
        ->assertSessionHasErrors('weekly_hours');

    expect(TechnicianCapacity::query()->where('user_id', $technician->id)->exists())->toBeFalse();
});

it('accounts for weekly capacity in suggested transfers', function () {
    config()->set('ticket-sla.thresholds', [
        Status::EN_COURS_DE_REPARATION => 72,
        Status::A_REPARER => 48,
    ]);
    $youssef = planningTechnician('Amrani', 'Youssef');
    $salma = planningTechnician('Bennani', 'Salma');

    insertTicket($this->client->id, '1042', ['status' => Status::EN_COURS_DE_REPARATION, 'user_id' => $youssef->id]);
    insertTicket($this->client->id, '1043', ['status' => Status::A_REPARER, 'user_id' => $youssef->id]);
    insertTicket($this->client->id, '1044', ['status' => Status::EN_COURS_DE_REPARATION, 'user_id' => $salma->id]);

    expect(TicketPlanning::make()['suggestions'])->toBe([]);

    TechnicianCapacity::factory()->create(['user_id' => $youssef->id, 'weekly_minutes' => 1200]);

    $suggestions = TicketPlanning::make()['suggestions'];

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]['from']->id)->toBe($youssef->id)
        ->and($suggestions[0]['to']->id)->toBe($salma->id);
});

it('adds the planning entry to the navigation only for users allowed to browse it', function () {
    $layout = app(AdminNavigation::class)->forUser(userWithPermissions(['ticket.planning.browse']), 'app/tickets/planning');
    $items = collect($layout['navigation'])->flatMap(fn (array $group): array => $group['items']);

    expect($items->pluck('label')->all())->toContain('Planning')
        ->and($items->firstWhere('label', 'Planning')['active'])->toBeTrue();

    $without = app(AdminNavigation::class)->forUser(userWithPermissions([]), 'app/tickets/planning');

    expect(collect($without['navigation'])->flatMap(fn (array $group): array => $group['items'])->pluck('label')->all())
        ->not->toContain('Planning');
});

it('lets a SuperAdmin open the planning page', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));

    $this->actingAs($admin)
        ->get(route('admin:tickets.planning'))
        ->assertOk();
});
