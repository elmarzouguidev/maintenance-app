<?php

use App\Constants\Etat;
use App\Constants\Status;
use App\Models\Client;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * K2: the ticket pages (theme/pages/Ticket) on the UI kit layout, without jQuery, DataTables
 * or Bootstrap.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $this->user = User::factory()->create();
    $this->user->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    $this->actingAs($this->user);

    $this->client = Client::factory()->create(['entreprise' => 'Atlas Services'])->refresh();
});

it('lists the new tickets on the kit layout', function () {
    $new = insertTicket($this->client->id, '1042');
    insertTicket($this->client->id, '1043', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER]);

    $this->get(route('admin:tickets.list'))
        ->assertOk()
        ->assertSee('<title>Nouveaux tickets - CASAMAINTENANCE</title>', false)
        ->assertDontSee('dataTables', false)
        ->assertSee('href="'.$new->url.'"', false)
        ->assertSee('Non traité')
        ->assertDontSee('1043');
});

it('lists all the tickets with their state', function () {
    insertTicket($this->client->id, '1043', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER]);

    $this->get(route('admin:tickets.list.old'))
        ->assertOk()
        ->assertSee('Tous les tickets')
        ->assertSee('1043')
        ->assertSee('Réparable');
});

it('filters the tickets by status and by d-m-Y dates', function () {
    insertTicket($this->client->id, '1042');
    insertTicket($this->client->id, '1043', ['status' => Status::A_REPARER, 'created_at' => '2026-10-01 09:00:00']);

    $this->get(route('admin:tickets.list', ['appFilter' => ['GetStatus' => Status::NON_TRAITE]]))
        ->assertOk()
        ->assertSee('1042')
        ->assertDontSee('>1043<', false);

    $this->get(route('admin:tickets.list', ['appFilter' => ['GetStartDate' => '15-11-2026', 'GetEndDate' => '30-11-2026']]))
        ->assertOk()
        ->assertSee('1042')
        ->assertDontSee('>1043<', false)
        ->assertSee("datePicker('2026-11-15'", false);
});

it('renders the new ticket form with the returned tickets and the client dialog', function () {
    insertTicket($this->client->id, '1042');

    $this->withViewErrors([])
        ->get(route('admin:tickets.create'))
        ->assertOk()
        ->assertSee('<title>Nouveau ticket - CASAMAINTENANCE</title>', false)
        ->assertSee('1042 · Imprimante laser')
        ->assertSee('<dialog id="create-client"', false)
        ->assertSee('assets/libs/tinymce/tinymce.min.js', false)
        ->assertDontSee('select2(', false);
});

it('creates a ticket with its photo', function () {
    Storage::fake('public');
    insertTicketStatuses();
    insertTicket($this->client->id, '1042');

    $this->post(route('admin:tickets.createPost'), [
        'article' => 'Écran Dell', 'description' => 'Rayures', 'client' => $this->client->id,
        'photo' => UploadedFile::fake()->image('ecran.jpg', 40, 40),
    ])->assertRedirect(route('admin:tickets.list'))->assertSessionHasNoErrors();

    $ticket = Ticket::latest('id')->first();
    expect($ticket->article)->toBe('Écran Dell')
        ->and($ticket->getMedia('tickets-images'))->toHaveCount(1)
        ->and($ticket->statuses()->count())->toBe(1);
});

it('renders the ticket overview with its documents', function () {
    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER]);

    $this->get($ticket->url)
        ->assertOk()
        ->assertSee('<title>Ticket 1042 - CASAMAINTENANCE</title>', false)
        ->assertSee('Imprimante laser')
        ->assertSee('Ne démarre plus')
        ->assertSee('Réparable')
        ->assertSee('Aucune photo')
        ->assertSee('href="'.route('admin:tickets.report.generate', $ticket->uuid).'"', false)
        ->assertDontSee('magnific-popup', false);
});

it('renders the ticket overview without the documents for a user who cannot read reports', function () {
    $reader = User::factory()->create();
    $reader->givePermissionTo(collect(['ticket.browse', 'ticket.read'])->map(fn (string $name) => Permission::findOrCreate($name, 'admin')));
    $ticket = insertTicket($this->client->id, '1042');

    $html = $this->actingAs($reader)->get($ticket->url)
        ->assertOk()
        ->assertSee('Imprimante laser')
        ->assertDontSee('Rapport complet')
        ->getContent();

    expect(substr_count($html, '<div'))->toBe(substr_count($html, '</div>'));
});

it('renders the photos page with the upload form', function () {
    $ticket = insertTicket($this->client->id, '1042');

    $this->withViewErrors([])
        ->get($ticket->media_url)
        ->assertOk()
        ->assertSee('Photos du ticket 1042')
        ->assertSee('action="'.route('admin:tickets.attachements', $ticket->uuid).'"', false)
        ->assertSee('Aucune photo');
});

it('opens the ticket photos in the gallery lightbox on the overview, diagnostic and photos pages', function () {
    Storage::fake('public');
    insertTicketStatuses();
    $ticket = insertTicket($this->client->id, '1042');
    foreach (['face.jpg', 'dos.jpg'] as $name) {
        $ticket->addMedia(UploadedFile::fake()->image($name, 300, 300))
            ->toMediaCollection('tickets-images');
    }

    $photos = $ticket->getMedia('tickets-images');
    $technician = User::factory()->create();
    $technician->givePermissionTo(technicianPermissions());

    $pages = [
        [$this->user, $ticket->url],
        [$technician, $ticket->diagnose_url],
        [$this->user, $ticket->media_url],
    ];

    foreach ($pages as [$user, $url]) {
        $this->actingAs($user)
            ->get($url)
            ->assertOk()
            ->assertSee('data-photo-gallery', false)
            ->assertSee('x-ref="lightbox"', false)
            ->assertSee('x-on:click.prevent="open(0)"', false)
            ->assertSee('x-on:click.prevent="open(1)"', false)
            ->assertSee('aria-label="Photo précédente"', false)
            ->assertSee('aria-label="Photo suivante"', false)
            ->assertSee('aria-label="Fermer la galerie"', false)
            ->assertSee('Miniatures des photos', false)
            ->assertSee('x-on:keydown.arrow-left.prevent="previous()"', false)
            ->assertSee($photos[0]->getFullUrl(), false)
            ->assertSee($photos[1]->getFullUrl(), false);
    }

    $this->actingAs($this->user)
        ->get($ticket->media_url)
        ->assertOk()
        ->assertSee(route('admin:tickets.media.delete', ['ticket' => $ticket->uuid, 'mediaId' => $photos[0]->id]), false);
});

it('shows the history of the ticket from its own page', function () {
    insertTicketStatuses();
    $ticket = insertTicket($this->client->id, '1042');
    $ticket->statuses()->attach(Status::NON_TRAITE, ['user_id' => $this->user->id, 'start_at' => '2026-11-20 09:00:00', 'description' => 'Ticket ajouté à l’accueil']);

    $this->get($ticket->historical_url)
        ->assertOk()
        ->assertSee('Historique du ticket 1042')
        ->assertSee('Ticket ajouté à l’accueil');
});

it('renders the edit form with the rich text description and the reassignment', function () {
    $ticket = insertTicket($this->client->id, '1042', ['description' => '<p>Ne démarre plus</p>']);
    $technician = User::factory()->create(['nom' => 'Amrani', 'prenom' => 'Youssef', 'active' => true]);
    $technician->givePermissionTo(technicianPermissions());

    $this->withViewErrors([])
        ->get($ticket->edit)
        ->assertOk()
        ->assertSee('Modifier le ticket 1042')
        ->assertSee('assets/libs/tinymce/tinymce.min.js', false)
        ->assertSee('&lt;p&gt;Ne démarre plus&lt;/p&gt;', false)
        ->assertSee('id="reassignment"', false)
        ->assertSee($technician->full_name)
        ->assertDontSee('sweetalert2', false);
});

it('updates a ticket with its d-m-Y entry date', function () {
    $ticket = insertTicket($this->client->id, '1042');

    $this->put($ticket->update_url, [
        'article' => 'Imprimante HP', 'description' => '<p>Bourrage papier</p>', 'client_id' => $this->client->id, 'created_at' => '18-11-2026',
    ])->assertRedirect($ticket->edit)->assertSessionHasNoErrors();

    $ticket->refresh();
    expect($ticket->article)->toBe('Imprimante HP')
        ->and($ticket->created_at->format('Y-m-d'))->toBe('2026-11-18');
});

it('lets an admin create the estimate and record the answer from the processing page', function () {
    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::EN_ATTENTE_DE_DEVIS]);

    $this->withViewErrors([])
        ->get($ticket->diagnose_url)
        ->assertOk()
        ->assertSee('Traitement du ticket 1042')
        ->assertSee('href="'.route('commercial:estimates.create.ticket', $ticket->uuid).'"', false)
        ->assertSee('action="'.route('admin:tickets.diagnose.send-confirm', $ticket->uuid).'"', false)
        ->assertDontSee('sweetalert2', false);
});

it('lets the technician write and send the diagnostic report', function () {
    insertTicketStatuses();
    $technician = User::factory()->create();
    $technician->givePermissionTo(technicianPermissions());
    $ticket = insertTicket($this->client->id, '1042');

    $this->actingAs($technician)
        ->withViewErrors([])
        ->get($ticket->diagnose_url)
        ->assertOk()
        ->assertSee('name="sendreport" value="yessendit"', false);

    expect($ticket->fresh()->user_id)->toBe($technician->id);

    $this->actingAs($technician)
        ->post($ticket->diagnose_url, ['type' => 'diagnostique', 'etat' => Etat::REPARABLE, 'content' => '<p>Carte mère à remplacer</p>', 'sendreport' => 'yessendit'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect((int) $ticket->fresh()->status)->toBe(Status::EN_ATTENTE_DE_DEVIS)
        ->and((bool) $ticket->diagnoseReports()->first()->close_report)->toBeTrue();
});

it('lets an admin release a ready ticket and the reception confirm its delivery', function () {
    insertTicketStatuses();
    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::PRET_A_ETRE_LIVRE]);

    $this->get(route('admin:tickets.livrable'))
        ->assertOk()
        ->assertSee('<title>Tickets à livrer - CASAMAINTENANCE</title>', false)
        ->assertSee('Autoriser la livraison')
        ->assertDontSee('dataTables', false);

    $this->post(route('admin:tickets.livrablePostAdmin'), ['ticket' => $ticket->uuid])->assertRedirect();

    $reception = User::factory()->create();
    $reception->givePermissionTo(receptionPermissions());

    $this->actingAs($reception)
        ->withViewErrors([])
        ->get(route('admin:tickets.livrable'))
        ->assertOk()
        ->assertSee('<dialog id="confirm-delivery"', false)
        ->assertSee('Confirmer la livraison');

    $this->actingAs($reception)
        ->post(route('admin:tickets.livrablePost'), ['ticket' => $ticket->uuid, 'date_end' => '2026-11-25', 'mode' => 'parclient', 'info_client' => 'M. Idrissi'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect((int) $ticket->fresh()->status)->toBe(Status::LIVRE)
        ->and($ticket->delivery()->count())->toBe(1);
});

it('lets the delivery agent confirm a released ticket, not the SuperAdmin who released it', function () {
    insertTicketStatuses();
    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::PRET_A_ETRE_LIVRE, 'livrable' => true]);
    $delivery = ['ticket' => $ticket->uuid, 'date_end' => '2026-12-01', 'mode' => 'parmoi'];

    $this->get(route('admin:tickets.livrable'))
        ->assertOk()
        ->assertSee('Livraison autorisée')
        ->assertDontSee('x-on:click="openDelivery(', false)
        ->assertDontSee('<dialog id="confirm-delivery"', false);
    $this->post(route('admin:tickets.livrablePost'), $delivery)->assertForbidden();
    expect((int) $ticket->fresh()->status)->toBe(Status::PRET_A_ETRE_LIVRE);

    $agent = User::factory()->create();
    $agent->givePermissionTo(collect(['ticket.delivery.browse', 'ticket.delivery.confirm'])->map(fn (string $name) => Permission::findOrCreate($name, 'admin')));

    $this->actingAs($agent)
        ->get(route('admin:tickets.livrable'))
        ->assertOk()
        ->assertSee('x-on:click="openDelivery(\''.$ticket->uuid.'\', \'1042\')"', false)
        ->assertDontSee('@js(', false);
    $this->actingAs($agent)
        ->post(route('admin:tickets.livrablePost'), $delivery)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect((int) $ticket->fresh()->status)->toBe(Status::LIVRE)
        ->and($ticket->delivery()->count())->toBe(1)
        ->and($ticket->warranty()->count())->toBe(1);
});

it('lists the tickets to deliver one step at a time with the count of every step', function () {
    insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::PRET_A_ETRE_LIVRE]);
    insertTicket($this->client->id, '1043', ['etat' => Etat::NON_REPARABLE, 'status' => Status::RETOUR_NON_REPARABLE]);

    $this->get(route('admin:tickets.livrable'))
        ->assertOk()
        ->assertViewHas('steps', fn (array $steps): bool => collect($steps)->pluck('count', 'key')->all() === ['repares' => 1, 'non-reparables' => 1, 'devis-refuses' => 0])
        ->assertSee('>1042<', false)
        ->assertDontSee('>1043<', false);

    $this->get(route('admin:tickets.livrable', ['etape' => 'non-reparables']))
        ->assertOk()
        ->assertSee('>1043<', false)
        ->assertDontSee('>1042<', false);
});

it('shows the reception the released tickets to deliver, and any ticket it searches for', function () {
    $reception = User::factory()->create();
    $reception->givePermissionTo(receptionPermissions());
    insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::PRET_A_ETRE_LIVRE, 'article_reference' => 'SN-55120']);
    insertTicket($this->client->id, '1043', ['etat' => Etat::REPARABLE, 'status' => Status::PRET_A_ETRE_LIVRE, 'livrable' => true]);

    $this->actingAs($reception)
        ->get(route('admin:tickets.livrable'))
        ->assertOk()
        ->assertSee('>1043<', false)
        ->assertDontSee('>1042<', false);

    $this->actingAs($reception)
        ->get(route('admin:tickets.livrable', ['q' => 'SN-551']))
        ->assertOk()
        ->assertSee('>1042<', false)
        ->assertDontSee('>1043<', false)
        ->assertSee('En attente d’autorisation');
});

it('lists the delivered tickets to invoice with a link to the invoice form', function () {
    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::LIVRE, 'can_invoiced' => true]);

    $this->get(route('admin:tickets.invoiceable'))
        ->assertOk()
        ->assertSee('Tickets à facturer')
        ->assertSee('href="'.route('commercial:invoices.create', ['ticket' => $ticket->uuid]).'"', false);

    DB::table('companies')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'name' => 'CASA MAINTENANCE', 'addresse' => 'Casablanca', 'ice' => '001234567890123']);

    $this->withViewErrors([])
        ->get(route('commercial:invoices.create', ['ticket' => $ticket->uuid]))
        ->assertOk()
        ->assertSee("selectedTickets: JSON.parse('[\\u0022{$ticket->id}\\u0022]')", false);
});

it('builds the ticket report as a PDF, also for a ticket without photo', function () {
    $ticket = insertTicket($this->client->id, '1042', ['etat' => Etat::REPARABLE, 'status' => Status::A_REPARER]);

    $this->get(route('admin:tickets.report.generate', $ticket->uuid))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="Rapport-ticket-1042.pdf"');
});

it('searches the ticket lists by number, device, reference or client', function () {
    $other = Client::factory()->create(['entreprise' => 'Benali Froid'])->refresh();
    insertTicket($this->client->id, 'TCK-1001');
    insertTicket($other->id, 'TCK-1002', ['article' => 'Climatiseur', 'article_reference' => 'SN-77801', 'etat' => Etat::REPARABLE, 'status' => Status::A_REPARER]);

    $this->get(route('admin:tickets.list.old', ['q' => 'benali']))
        ->assertOk()
        ->assertSee('TCK-1002')
        ->assertDontSee('TCK-1001')
        ->assertSee('value="benali"', false);
    $this->get(route('admin:tickets.list.old', ['q' => 'SN-778']))->assertSee('TCK-1002')->assertDontSee('TCK-1001');

    $this->get(route('admin:tickets.list', ['q' => 'TCK-100']))->assertSee('TCK-1001')->assertDontSee('TCK-1002');
});
