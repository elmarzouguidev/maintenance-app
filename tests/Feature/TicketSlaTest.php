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
use Spatie\Permission\Models\Role;

/*
 * SLA and aging indicators: the time a ticket has spent in its current status compared with
 * the per-status thresholds of config/ticket-sla.php (App\Support\TicketSla), the overdue
 * highlight on the boards and dashboard, and the duration of every stage in the history.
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

it('reads a configurable threshold per status', function () {
    expect(TicketSla::thresholdFor(Status::EN_COURS_DE_DIAGNOSTIC))->toBe(48)
        ->and(TicketSla::thresholdFor(Status::EN_ATTENTE_DE_DEVIS))->toBe(48)
        ->and(TicketSla::thresholdFor(Status::EN_COURS_DE_REPARATION))->toBe(72)
        ->and(TicketSla::thresholdFor(Status::PRET_A_ETRE_LIVRE))->toBe(48)
        ->and(TicketSla::thresholdFor(Status::LIVRE))->toBeNull();

    config()->set('ticket-sla.thresholds', [Status::A_REPARER => 3, Status::DEVIS_CONFIRME => null]);

    expect(TicketSla::thresholdFor(Status::A_REPARER))->toBe(3)
        ->and(TicketSla::thresholdFor(Status::DEVIS_CONFIRME))->toBeNull()
        ->and(TicketSla::thresholdFor(Status::EN_COURS_DE_DIAGNOSTIC))->toBeNull();
});

it('ages a ticket from the first row of the current status run', function () {
    config()->set('ticket-sla.thresholds', [Status::EN_COURS_DE_DIAGNOSTIC => 24]);
    $ticket = insertTicket($this->client->id, '1042', ['status' => Status::EN_COURS_DE_DIAGNOSTIC]);

    ($this->addHistory)($ticket, Status::NON_TRAITE, '2026-12-09 09:00:00');
    ($this->addHistory)($ticket, Status::EN_COURS_DE_DIAGNOSTIC, '2026-12-10 09:00:00');
    ($this->addHistory)($ticket, Status::EN_COURS_DE_DIAGNOSTIC, '2026-12-11 09:00:00');

    Carbon::setTestNow('2026-12-12 09:00:00');
    $sla = TicketSla::current($ticket->fresh());

    expect($sla['started_at']->format('Y-m-d H:i'))->toBe('2026-12-10 09:00')
        ->and($sla['elapsed_minutes'])->toBe(2880)
        ->and($sla['threshold_minutes'])->toBe(1440)
        ->and($sla['overdue'])->toBeTrue()
        ->and($sla['remaining_minutes'])->toBe(-1440);
});

it('falls back to the creation date and compares elapsed time to the threshold', function () {
    config()->set('ticket-sla.thresholds', [Status::A_REPARER => 2]);
    $ticket = insertTicket($this->client->id, '1042', [
        'status' => Status::A_REPARER,
        'created_at' => '2026-12-10 08:00:00',
        'updated_at' => '2026-12-10 08:00:00',
    ]);

    Carbon::setTestNow('2026-12-10 10:00:00');
    expect(TicketSla::isOverdue($ticket))->toBeFalse()
        ->and(TicketSla::current($ticket)['elapsed_minutes'])->toBe(120);

    Carbon::setTestNow('2026-12-10 10:01:00');
    expect(TicketSla::isOverdue($ticket))->toBeTrue();

    Carbon::setTestNow('2026-12-20 10:00:00');
    $ticket->update(['status' => Status::LIVRE]);
    expect(TicketSla::isOverdue($ticket->fresh()))->toBeFalse();
});

it('computes the duration of each recorded stage from the history', function () {
    $ticket = insertTicket($this->client->id, '1042', ['status' => Status::EN_COURS_DE_REPARATION]);

    ($this->addHistory)($ticket, Status::NON_TRAITE, '2026-12-10 09:00:00');
    ($this->addHistory)($ticket, Status::EN_COURS_DE_DIAGNOSTIC, '2026-12-10 11:00:00');
    ($this->addHistory)($ticket, Status::EN_COURS_DE_REPARATION, '2026-12-10 14:00:00');

    Carbon::setTestNow('2026-12-10 16:00:00');
    $durations = array_values(TicketSla::durations($ticket->fresh()));

    expect(array_column($durations, 'minutes'))->toBe([120, 180, 120])
        ->and(array_column($durations, 'current'))->toBe([false, false, true]);
});

it('highlights overdue tickets on the diagnostic board', function () {
    config()->set('ticket-sla.thresholds', [Status::A_REPARER => 24]);
    $technician = User::factory()->create();
    $technician->givePermissionTo(technicianPermissions());

    $overdue = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER, 'user_id' => $technician->id]);
    ($this->addHistory)($overdue, Status::A_REPARER, '2026-12-10 09:00:00');

    $fresh = insertTicket($this->client->id, '1043', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER, 'user_id' => $technician->id]);
    ($this->addHistory)($fresh, Status::A_REPARER, '2026-12-12 09:00:00');

    Carbon::setTestNow('2026-12-12 12:00:00');

    $response = $this->actingAs($technician)
        ->get(route('admin:diagnostic.index', ['etape' => 'a-reparer']))
        ->assertOk()
        ->assertSee('>1042<', false)
        ->assertSee('>1043<', false)
        ->assertSee('En retard')
        ->assertSee('bg-status-danger-soft', false);

    expect(substr_count($response->getContent(), 'En retard'))->toBe(1);
});

it('highlights overdue tickets on the delivery board', function () {
    config()->set('ticket-sla.thresholds', [Status::PRET_A_ETRE_LIVRE => 24]);
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));

    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::PRET_A_ETRE_LIVRE]);
    ($this->addHistory)($ticket, Status::PRET_A_ETRE_LIVRE, '2026-12-10 09:00:00');
    Carbon::setTestNow('2026-12-12 09:00:00');

    $this->actingAs($admin)
        ->get(route('admin:tickets.livrable'))
        ->assertOk()
        ->assertSee('>1042<', false)
        ->assertSee('En retard')
        ->assertSee('bg-status-danger-soft', false);
});

it('counts and lists overdue tickets on the dashboard', function () {
    config()->set('ticket-sla.thresholds', [Status::A_REPARER => 24]);
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    DB::table('companies')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'name' => 'CASA MAINTENANCE', 'addresse' => 'Casablanca', 'ice' => '001234567890123']);

    $overdue = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER]);
    ($this->addHistory)($overdue, Status::A_REPARER, '2026-12-10 09:00:00');

    $fresh = insertTicket($this->client->id, '1043', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER]);
    ($this->addHistory)($fresh, Status::A_REPARER, '2026-12-12 09:00:00');

    Carbon::setTestNow('2026-12-12 12:00:00');

    $this->actingAs($admin)
        ->withViewErrors([])
        ->get(route('admin:home'))
        ->assertOk()
        ->assertSee('Tickets en retard')
        ->assertSee('>1042<', false)
        ->assertDontSee('>1043<', false)
        ->assertSee('bg-status-danger-soft', false)
        ->assertViewHas('overdueCount', 1);
});

it('shows the current stage SLA on the ticket and the stage durations in the history', function () {
    config()->set('ticket-sla.thresholds', [Status::EN_COURS_DE_REPARATION => 24]);
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));

    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::EN_COURS_DE_REPARATION]);
    ($this->addHistory)($ticket, Status::NON_TRAITE, '2026-12-09 09:00:00');
    ($this->addHistory)($ticket, Status::EN_COURS_DE_REPARATION, '2026-12-10 09:00:00');

    Carbon::setTestNow('2026-12-12 09:00:00');

    $this->actingAs($admin)
        ->get($ticket->url)
        ->assertOk()
        ->assertSee('Temps dans cette étape')
        ->assertSee('En retard')
        ->assertSee('Seuil : 1 jour')
        ->assertSee('dépassé de 1 jour');

    $this->actingAs($admin)
        ->get($ticket->historical_url)
        ->assertOk()
        ->assertSee('Durée :')
        ->assertSee('1 jour')
        ->assertSee('2 jours')
        ->assertSee('en cours');
});
