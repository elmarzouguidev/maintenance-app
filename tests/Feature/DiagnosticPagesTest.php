<?php

use App\Constants\Etat;
use App\Constants\Response;
use App\Constants\Status;
use App\Models\Client;
use App\Models\User;
use App\Support\DiagnosticBoard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/*
 * K2: the diagnostic boards (theme/pages/Diagnostic) on the UI kit layout, without jQuery,
 * Select2, Bootstrap tabs or DataTables; one step at a time, paginated. Tickets come from
 * insertTicket() (tests/Pest.php).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $this->technician = User::factory()->create(['nom' => 'Amrani', 'prenom' => 'Youssef', 'active' => true]);
    $this->technician->givePermissionTo(technicianPermissions());
    $this->client = Client::factory()->create(['entreprise' => 'Atlas Services'])->refresh();
});

it('shows the admins the diagnosed tickets one step at a time and filters them by state', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::EN_ATTENTE_DE_DEVIS, 'user_id' => $this->technician->id]);
    insertTicket($this->client->id, '1043', ['etat' => Etat::NON_REPARABLE, 'status' => Status::RETOUR_NON_REPARABLE, 'user_id' => $this->technician->id]);

    $this->actingAs($admin)
        ->get(route('admin:diagnostic.index'))
        ->assertOk()
        ->assertSee('<title>Diagnostics - CASAMAINTENANCE</title>', false)
        ->assertSee('href="'.route('admin:diagnostic.index', ['etape' => 'non-reparables']).'"', false)
        ->assertSee('>1042<', false)
        ->assertDontSee('>1043<', false)
        ->assertSee('Youssef')
        ->assertDontSee('select2(', false);

    $this->actingAs($admin)
        ->get(route('admin:diagnostic.index', ['etape' => 'non-reparables']))
        ->assertOk()
        ->assertSee('>1043<', false)
        ->assertDontSee('>1042<', false);

    $this->actingAs($admin)
        ->get(route('admin:diagnostic.index', ['etape' => 'non-reparables', 'appFilter' => ['GetEtat' => Etat::REPARABLE]]))
        ->assertOk()
        ->assertSee('Aucun résultat')
        ->assertDontSee('>1043<', false);
});

it('shows a technician the count of their own tickets at each step and opens the first step with tickets', function () {
    $colleague = User::factory()->create();
    insertTicket($this->client->id, '1042', ['etat' => Etat::NON_DIAGNOSTIQUER, 'status' => Status::EN_COURS_DE_DIAGNOSTIC, 'user_id' => $this->technician->id]);
    $ticket = insertTicket($this->client->id, '1044', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER, 'user_id' => $this->technician->id]);
    insertTicket($this->client->id, '1045', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER, 'user_id' => $colleague->id]);

    $this->actingAs($this->technician)
        ->get(route('admin:diagnostic.index'))
        ->assertOk()
        ->assertViewHas('steps', fn (array $steps): bool => collect($steps)->pluck('count', 'key')->only(['en-diagnostic', 'a-reparer'])->all() === ['en-diagnostic' => 1, 'a-reparer' => 1])
        ->assertSee('>1042<', false)
        ->assertDontSee('>1044<', false);

    $this->actingAs($this->technician)
        ->get(route('admin:diagnostic.index', ['etape' => 'a-reparer']))
        ->assertOk()
        ->assertSee('href="'.$ticket->repear_url.'"', false)
        ->assertDontSee('>1045<', false);
});

it('lists a work step one page at a time, the ticket waiting the longest first', function () {
    $perPage = DiagnosticBoard::TICKETS_PER_PAGE;
    foreach (range(1, $perPage + 1) as $day) {
        insertTicket($this->client->id, (string) (2000 + $day), ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER, 'user_id' => $this->technician->id, 'created_at' => now()->subDays($day)]);
    }

    $this->actingAs($this->technician)
        ->get(route('admin:diagnostic.index', ['etape' => 'a-reparer']))
        ->assertOk()
        ->assertViewHas('tickets', fn ($tickets): bool => $tickets->count() === $perPage && $tickets->total() === $perPage + 1 && $tickets->first()->code === (string) (2001 + $perPage))
        ->assertSee('etape=a-reparer&amp;page=2', false);
});

it('searches a technician\'s tickets by number, device, reference or client in every step', function () {
    $other = Client::factory()->create(['entreprise' => 'Benali Froid'])->refresh();
    insertTicket($this->client->id, '1042', ['status' => Status::EN_COURS_DE_DIAGNOSTIC, 'user_id' => $this->technician->id]);
    insertTicket($other->id, '1043', ['article' => 'Climatiseur mural', 'article_reference' => 'SN-77801', 'etat' => Etat::REPARABLE, 'status' => Status::A_REPARER, 'user_id' => $this->technician->id]);

    $this->actingAs($this->technician)
        ->get(route('admin:diagnostic.index', ['q' => 'benali']))
        ->assertOk()
        ->assertViewHas('step', fn (array $step): bool => $step['key'] === 'a-reparer')
        ->assertViewHas('steps', fn (array $steps): bool => collect($steps)->sum('count') === 1)
        ->assertSee('>1043<', false)
        ->assertSee('q=benali&amp;etape=en-diagnostic', false);

    foreach (['climatiseur', 'SN-778', '1043'] as $search) {
        $this->actingAs($this->technician)
            ->get(route('admin:diagnostic.index', ['q' => $search]))
            ->assertSee('>1043<', false)
            ->assertDontSee('>1042<', false);
    }

    $this->actingAs($this->technician)
        ->get(route('admin:diagnostic.index', ['q' => 'introuvable', 'etape' => 'a-reparer']))
        ->assertOk()
        ->assertSee('Aucun résultat')
        ->assertSee('Tout afficher');
});

it('combines the admin search with the filters', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::EN_ATTENTE_DE_DEVIS, 'user_id' => $this->technician->id]);
    insertTicket($this->client->id, '1043', ['article' => 'Onduleur', 'etat' => Etat::REPARABLE, 'status' => Status::EN_ATTENTE_DE_DEVIS, 'user_id' => $this->technician->id]);

    $this->actingAs($admin)
        ->get(route('admin:diagnostic.index', ['q' => 'imprimante', 'appFilter' => ['GetEtat' => Etat::REPARABLE]]))
        ->assertOk()
        ->assertSee('>1042<', false)
        ->assertDontSee('>1043<', false)
        ->assertSee('value="imprimante"', false);
});

it('lists the repaired tickets newest first', function () {
    insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::PRET_A_ETRE_LIVRE, 'user_id' => $this->technician->id, 'created_at' => now()->subDays(9)]);
    insertTicket($this->client->id, '1043', ['etat' => Etat::REPARABLE, 'status' => Status::PRET_A_ETRE_LIVRE, 'user_id' => $this->technician->id, 'created_at' => now()->subDay()]);

    $this->actingAs($this->technician)
        ->get(route('admin:diagnostic.index', ['etape' => 'repares']))
        ->assertOk()
        ->assertSeeInOrder(['>1043<', '>1042<'], false);
});

it('records the client\'s answer on the estimates linked to the ticket', function () {
    insertTicketStatuses();
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::EN_ATTENTE_DE_BON_DE_COMMAND, 'user_id' => $this->technician->id]);
    $companyId = DB::table('companies')->insertGetId(['uuid' => (string) Str::uuid(), 'name' => 'CASA MAINTENANCE', 'addresse' => 'Casablanca', 'ice' => '001234567890123']);
    $estimateId = DB::table('estimates')->insertGetId([
        'uuid' => (string) Str::uuid(), 'code' => '00042', 'full_number' => 'DEV-00042', 'company_id' => $companyId, 'client_id' => $this->client->id,
        'status' => 0, 'estimate_date' => '2026-11-10', 'due_date' => '2026-12-10', 'payment_mode' => 'Virement',
    ]);
    DB::table('ticket_estimate')->insert(['estimate_id' => $estimateId, 'ticket_id' => $ticket->id]);

    $this->actingAs($admin)
        ->post(route('admin:tickets.diagnose.send-confirm', $ticket->uuid), ['response' => Response::DEVIS_ACCEPTE])
        ->assertRedirect();

    expect((int) DB::table('estimates')->where('id', $estimateId)->value('status'))->toBe(Response::DEVIS_ACCEPTE)
        ->and((int) $ticket->fresh()->status)->toBe(Status::A_REPARER);
});

it('lets the technician write the repair report and close the repair', function () {
    insertTicketStatuses();
    $ticket = insertTicket($this->client->id, '1044', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER, 'user_id' => $this->technician->id]);

    $this->actingAs($this->technician)
        ->withViewErrors([])
        ->get($ticket->repear_url)
        ->assertOk()
        ->assertSee('Réparation du ticket 1044')
        ->assertSee('name="reparation_done" value="reparation_done"', false)
        ->assertDontSee('sweetalert2', false);

    expect((int) $ticket->fresh()->status)->toBe(Status::EN_COURS_DE_REPARATION);

    $this->actingAs($this->technician)
        ->post(route('admin:reparations.store', $ticket->uuid), ['content' => '<p>Carte mère remplacée</p>', 'reparation_done' => 'reparation_done'])
        ->assertRedirect(route('admin:diagnostic.index'));

    expect((int) $ticket->fresh()->status)->toBe(Status::PRET_A_ETRE_LIVRE)
        ->and((bool) $ticket->fresh()->can_invoiced)->toBeTrue();
});
