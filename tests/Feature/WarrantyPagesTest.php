<?php

use App\Constants\Status;
use App\Constants\WarrantyState;
use App\Exports\WarrantiesExport;
use App\Models\Finance\Invoice;
use App\Models\Ticket;
use App\Models\Utilities\Warranty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/*
 * K1: the warranties page (theme/pages/Warranty) runs on the UI kit layout with a server-side
 * table, search and Excel/PDF exports, replacing the DataTables setup of B5. Complete CRUD,
 * warranty period states, expiry alerts and links to the original ticket and invoices.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $this->actingAs(userWithPermissions([
        'warranty.browse', 'warranty.create', 'warranty.edit', 'warranty.delete',
    ]));
});

/**
 * A ticket inserted directly: the Ticket factory downloads a photo after creating (BL-53).
 */
function makeWarrantyTicket(string $ticketCode): Ticket
{
    $ticketId = DB::table('tickets')->insertGetId([
        'uuid' => (string) Str::uuid(),
        'code' => $ticketCode,
        'article' => 'Imprimante HP 4200',
        'description' => 'Ne démarre plus',
        'status' => Status::NON_TRAITE,
    ]);

    return Ticket::findOrFail($ticketId);
}

/**
 * A ticket and its warranty, inserted directly: the ticket and warranty factories cannot be
 * used offline (BL-31, BL-53).
 *
 * @param  array<string, mixed>  $attributes
 */
function makeWarranty(string $ticketCode, string $startAt = '2026-11-01', string $endAt = '2027-05-01', array $attributes = []): Warranty
{
    $ticket = makeWarrantyTicket($ticketCode);

    $id = DB::table('warranties')->insertGetId([
        'uuid' => (string) Str::uuid(),
        'ticket_id' => $ticket->id,
        'start_at' => $startAt.' 00:00:00',
        'end_at' => $endAt.' 00:00:00',
        ...$attributes,
    ]);

    return Warranty::query()->findOrFail($id);
}

/**
 * An invoice linked to the ticket through ticket_invoice (the only link since 2026-12-01).
 */
function attachWarrantyInvoice(Ticket $ticket, string $fullNumber = 'FAC-00042'): Invoice
{
    if (DB::table('companies')->where('id', 1)->doesntExist()) {
        DB::table('companies')->insert([
            'id' => 1, 'uuid' => (string) Str::uuid(), 'name' => 'CASA MAINTENANCE',
            'addresse' => 'Casablanca', 'ice' => '001234567890123',
        ]);
    }

    $invoiceId = DB::table('invoices')->insertGetId([
        'uuid' => (string) Str::uuid(),
        'code' => '00042',
        'full_number' => $fullNumber,
        'company_id' => 1,
        'status' => 'non-paid',
        'invoice_date' => '2026-12-01',
        'due_date' => '2026-12-31',
        'price_ht' => 1000,
        'price_total' => 1200,
        'price_tva' => 200,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('ticket_invoice')->insert([
        'uuid' => (string) Str::uuid(),
        'invoice_id' => $invoiceId,
        'ticket_id' => $ticket->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Invoice::query()->findOrFail($invoiceId);
}

it('renders the warranties table on the kit layout, without DataTables', function () {
    makeWarranty('TCK-0042');

    $this->get(route('admin:warranty.index'))
        ->assertOk()
        ->assertSee('<title>Garanties - CASAMAINTENANCE</title>', false)
        ->assertSee('http://vite.test/resources/css/ui-kit.css', false)
        ->assertDontSee('http://vite.test/resources/css/app.css', false)
        ->assertDontSee('legacy', false)
        ->assertDontSee('dataTables', false)
        ->assertSee('TCK-0042')
        ->assertSee('Non traité')
        ->assertSee('01/11/2026')
        ->assertSee('01/05/2027')
        ->assertSee('href="'.route('admin:warranty.export', ['format' => 'xlsx']).'"', false)
        ->assertSee('href="'.route('admin:warranty.export', ['format' => 'pdf']).'"', false);
});

it('renders the create form for tickets without a warranty', function () {
    $available = makeWarrantyTicket('TCK-0042');
    $existing = makeWarranty('TCK-0099');

    $this->get(route('admin:warranty.create'))
        ->assertOk()
        ->assertSee('<title>Nouvelle garantie - CASAMAINTENANCE</title>', false)
        ->assertSee('action="'.route('admin:warranty.store').'"', false)
        ->assertSee('name="ticket"', false)
        ->assertSee('name="start_at"', false)
        ->assertSee('name="end_at"', false)
        ->assertSee('value="'.$available->uuid.'"', false)
        ->assertDontSee('value="'.$existing->ticket->uuid.'"', false);
});

it('filters the warranties by ticket code and keeps the search in the exports', function () {
    makeWarranty('TCK-0042');
    makeWarranty('TCK-0099');

    $this->get(route('admin:warranty.index', ['q' => '0042']))
        ->assertOk()
        ->assertSee('TCK-0042')
        ->assertDontSee('TCK-0099')
        ->assertSee('value="0042"', false)
        ->assertSee('href="'.route('admin:warranty.export', ['format' => 'xlsx', 'q' => '0042']).'"', false);
});

it('shows the no-result state when the search matches nothing', function () {
    makeWarranty('TCK-0042');

    $this->get(route('admin:warranty.index', ['q' => 'ZZZ']))
        ->assertOk()
        ->assertSee('Aucun résultat')
        ->assertSee('Aucune garantie ne correspond au ticket « ZZZ ».')
        ->assertDontSee('admin-table', false);
});

it('shows the empty state when there is no warranty', function () {
    $this->get(route('admin:warranty.index'))
        ->assertOk()
        ->assertSee('Aucune garantie')
        ->assertDontSee('admin-table', false);
});

it('lists the warranties newest first, thirty per page', function () {
    foreach (range(1, 31) as $day) {
        makeWarranty(sprintf('TCK-%04d', $day), sprintf('2026-10-%02d', $day));
    }

    $this->get(route('admin:warranty.index'))
        ->assertOk()
        ->assertSeeInOrder(['TCK-0031', 'TCK-0030'])
        ->assertDontSee('TCK-0001')
        ->assertSee('href="'.route('admin:warranty.index', ['page' => 2]).'"', false);
});

it('links each warranty to its original ticket and the ticket invoice', function () {
    $warranty = makeWarranty('TCK-0042');
    $invoice = attachWarrantyInvoice($warranty->ticket, 'FAC-00042');

    $this->get(route('admin:warranty.index'))
        ->assertOk()
        ->assertSee('href="'.$warranty->ticket->url.'"', false)
        ->assertSee('href="'.$invoice->url.'"', false)
        ->assertSee('FAC-00042');
});

it('creates a warranty for a ticket', function () {
    $ticket = makeWarrantyTicket('TCK-0050');

    $this->post(route('admin:warranty.store'), [
        'ticket' => $ticket->uuid,
        'start_at' => '2026-12-01',
        'end_at' => '2027-03-01',
        'description' => 'Garantie pièces et main d’œuvre',
        'active' => '1',
        'notify_admin' => '1',
        'notify_client' => '0',
    ])->assertRedirect(route('admin:warranty.index'))->assertSessionHasNoErrors();

    $warranty = $ticket->warranty()->firstOrFail();

    expect($warranty->start_at->format('Y-m-d'))->toBe('2026-12-01')
        ->and($warranty->end_at->format('Y-m-d'))->toBe('2027-03-01')
        ->and($warranty->description)->toBe('Garantie pièces et main d’œuvre')
        ->and($warranty->active)->toBeTrue()
        ->and($warranty->notify_admin)->toBeTrue()
        ->and($warranty->notify_client)->toBeFalse();
});

it('defaults a new warranty to active with admin alerts', function () {
    $ticket = makeWarrantyTicket('TCK-0050');

    $this->post(route('admin:warranty.store'), [
        'ticket' => $ticket->uuid,
        'start_at' => '2026-12-01',
        'end_at' => '2027-03-01',
    ])->assertRedirect(route('admin:warranty.index'))->assertSessionHasNoErrors();

    $warranty = $ticket->warranty()->firstOrFail();

    expect($warranty->active)->toBeTrue()
        ->and($warranty->notify_admin)->toBeTrue()
        ->and($warranty->notify_client)->toBeFalse();
});

it('validates the warranty period and the ticket', function () {
    $ticket = makeWarrantyTicket('TCK-0050');

    $this->post(route('admin:warranty.store'), [
        'ticket' => $ticket->uuid,
        'start_at' => '2026-12-10',
        'end_at' => '2026-12-10',
    ])->assertSessionHasErrors('end_at');

    $this->post(route('admin:warranty.store'), [
        'ticket' => $ticket->uuid,
        'start_at' => '2026-12-10',
        'end_at' => '2026-12-09',
    ])->assertSessionHasErrors('end_at');

    $this->post(route('admin:warranty.store'), [
        'ticket' => (string) Str::uuid(),
        'start_at' => '2026-12-10',
        'end_at' => '2026-12-11',
    ])->assertSessionHasErrors('ticket');

    $this->post(route('admin:warranty.store'), [
        'start_at' => '2026-12-10',
        'end_at' => '2026-12-11',
    ])->assertSessionHasErrors('ticket');

    $this->post(route('admin:warranty.store'), [
        'ticket' => $ticket->uuid,
        'start_at' => '10-12-2026',
        'end_at' => '11-12-2026',
    ])->assertSessionHasErrors('start_at');

    expect($ticket->warranty()->count())->toBe(0);
});

it('refuses a second warranty for the same ticket', function () {
    $warranty = makeWarranty('TCK-0050');

    $this->post(route('admin:warranty.store'), [
        'ticket' => $warranty->ticket->uuid,
        'start_at' => '2026-12-01',
        'end_at' => '2027-03-01',
    ])->assertSessionHasErrors('ticket');

    expect($warranty->ticket->warranty()->count())->toBe(1);
});

it('shows the edit form with links to the original ticket and invoice', function () {
    $warranty = makeWarranty('TCK-0042', '2026-11-01', '2027-02-01', ['description' => 'Conditions initiales']);
    $invoice = attachWarrantyInvoice($warranty->ticket, 'FAC-00042');

    $this->get(route('admin:warranty.edit', $warranty->uuid))
        ->assertOk()
        ->assertSee('<title>Modifier la garantie - CASAMAINTENANCE</title>', false)
        ->assertSee('action="'.route('admin:warranty.update', $warranty->uuid).'"', false)
        ->assertSee('name="_method" value="PUT"', false)
        ->assertSee('Conditions initiales')
        ->assertSee('href="'.$warranty->ticket->url.'"', false)
        ->assertSee('TCK-0042')
        ->assertSee('href="'.$invoice->url.'"', false)
        ->assertSee('FAC-00042');
});

it('updates the warranty period, description and flags without moving it to another ticket', function () {
    $warranty = makeWarranty('TCK-0042', '2026-11-01', '2027-02-01', [
        'description' => 'Ancienne période',
        'active' => 1,
        'notify_admin' => 1,
        'notify_client' => 0,
    ]);
    $other = makeWarrantyTicket('TCK-0099');
    $originalTicketId = $warranty->ticket_id;

    $this->put(route('admin:warranty.update', $warranty->uuid), [
        'ticket' => $other->uuid,
        'start_at' => '2026-12-01',
        'end_at' => '2027-06-01',
        'description' => 'Nouvelle période',
        'active' => '0',
        'notify_admin' => '1',
        'notify_client' => '1',
    ])->assertRedirect(route('admin:warranty.index'))->assertSessionHasNoErrors();

    $warranty->refresh();

    expect($warranty->ticket_id)->toBe($originalTicketId)
        ->and($warranty->start_at->format('Y-m-d'))->toBe('2026-12-01')
        ->and($warranty->end_at->format('Y-m-d'))->toBe('2027-06-01')
        ->and($warranty->description)->toBe('Nouvelle période')
        ->and($warranty->active)->toBeFalse()
        ->and($warranty->notify_admin)->toBeTrue()
        ->and($warranty->notify_client)->toBeTrue();
});

it('validates the period on update', function () {
    $warranty = makeWarranty('TCK-0042');

    $this->put(route('admin:warranty.update', $warranty->uuid), [
        'start_at' => '2026-12-10',
        'end_at' => '2026-12-09',
    ])->assertSessionHasErrors('end_at');
});

it('deletes a warranty', function () {
    $warranty = makeWarranty('TCK-0042');

    $this->delete(route('admin:warranty.destroy', $warranty->uuid))
        ->assertRedirect(route('admin:warranty.index'))
        ->assertSessionHas('success');

    expect(Warranty::query()->whereKey($warranty->id)->exists())->toBeFalse();
});

it('requires warranty permissions for the list and management actions', function () {
    $warranty = makeWarranty('TCK-0042');
    $ticket = makeWarrantyTicket('TCK-0050');

    $plain = userWithPermissions([]);

    $this->actingAs($plain)->get(route('admin:warranty.index'))->assertForbidden();
    $this->actingAs($plain)->get(route('admin:warranty.create'))->assertForbidden();
    $this->actingAs($plain)->post(route('admin:warranty.store'), [
        'ticket' => $ticket->uuid,
        'start_at' => '2026-12-01',
        'end_at' => '2027-03-01',
    ])->assertForbidden();
    $this->actingAs($plain)->get(route('admin:warranty.edit', $warranty->uuid))->assertForbidden();
    $this->actingAs($plain)->put(route('admin:warranty.update', $warranty->uuid), [
        'start_at' => '2026-12-01',
        'end_at' => '2027-03-01',
    ])->assertForbidden();
    $this->actingAs($plain)->delete(route('admin:warranty.destroy', $warranty->uuid))->assertForbidden();

    expect($ticket->warranty()->count())->toBe(0)
        ->and(Warranty::query()->count())->toBe(1);
});

it('lets a browse-only user read the list but not manage warranties', function () {
    $warranty = makeWarranty('TCK-0042');
    $viewer = userWithPermissions(['warranty.browse']);

    $this->actingAs($viewer)->get(route('admin:warranty.index'))->assertOk();
    $this->actingAs($viewer)->get(route('admin:warranty.create'))->assertForbidden();
    $this->actingAs($viewer)->get(route('admin:warranty.edit', $warranty->uuid))->assertForbidden();
    $this->actingAs($viewer)->delete(route('admin:warranty.destroy', $warranty->uuid))->assertForbidden();
});

it('shows the warranty states and counts the active warranties needing attention', function () {
    makeWarranty('TCK-0001', now()->subDays(10)->format('Y-m-d'), now()->addDays(90)->format('Y-m-d'));
    makeWarranty('TCK-0002', now()->subDays(10)->format('Y-m-d'), now()->addDays(10)->format('Y-m-d'));
    makeWarranty('TCK-0003', now()->subDays(60)->format('Y-m-d'), now()->subDays(5)->format('Y-m-d'));
    makeWarranty('TCK-0004', now()->subDays(10)->format('Y-m-d'), now()->addDays(10)->format('Y-m-d'), ['active' => 0]);
    makeWarranty('TCK-0005', now()->subDays(10)->format('Y-m-d'), now()->addDays(10)->format('Y-m-d'), ['notify_admin' => 0]);

    $this->get(route('admin:warranty.index'))
        ->assertOk()
        ->assertSee('Active')
        ->assertSee('Expire bientôt')
        ->assertSee('Expirée')
        ->assertSee('Inactive')
        ->assertSee('2 garanties actives arrivent à échéance dans les 30 jours ou sont expirées.');
});

it('shows the warranty expiry count on the dashboard card to users who can browse warranties', function () {
    makeWarranty('TCK-0042', now()->subDays(10)->format('Y-m-d'), now()->addDays(10)->format('Y-m-d'));
    makeWarranty('TCK-0099', now()->subDays(10)->format('Y-m-d'), now()->addDays(10)->format('Y-m-d'), ['notify_admin' => 0]);
    makeWarranty('TCK-0100', now()->subDays(10)->format('Y-m-d'), now()->addDays(10)->format('Y-m-d'), ['active' => 0]);

    $this->withViewErrors([])
        ->get(route('admin:home'))
        ->assertOk()
        ->assertSee('Garanties à échéance')
        ->assertSee('href="'.route('admin:warranty.index').'"', false)
        ->assertViewHas('warrantyAlertsCount', 1)
        ->assertDontSee('id="dashboard-warranties"', false);

    $this->actingAs(userWithPermissions([]))
        ->withViewErrors([])
        ->get(route('admin:home'))
        ->assertOk()
        ->assertDontSee('Garanties à échéance')
        ->assertViewHas('warrantyAlertsCount', 0);
});

it('derives the warranty state from its active flag and period', function () {
    $warranty = new Warranty([
        'start_at' => now()->subDay()->format('Y-m-d'),
        'end_at' => now()->addDays(60)->format('Y-m-d'),
        'active' => true,
    ]);

    expect($warranty->state())->toBe(WarrantyState::Active)
        ->and($warranty->daysRemaining())->toBe(60);
});

it('downloads the listed warranties as an Excel file, with the search', function () {
    Excel::fake();

    $this->get(route('admin:warranty.export', ['format' => 'xlsx', 'q' => '0042']))
        ->assertOk();

    Excel::assertDownloaded('garanties.xlsx', fn (WarrantiesExport $export): bool => $export->search === '0042');
});

it('exports one row per matching warranty, with the list\'s formats', function () {
    makeWarranty('TCK-0042');
    makeWarranty('TCK-0099');
    $export = new WarrantiesExport('0042');

    $rows = $export->query()->get()->map(fn ($warranty): array => $export->map($warranty))->all();

    expect($export->headings())->toBe(['Ticket', 'Statut du ticket', 'Date de début', 'Date de fin'])
        ->and($rows)->toBe([['TCK-0042', 'Non traité', '01/11/2026', '01/05/2027']]);
});

it('downloads the list as a PDF written by mPDF', function () {
    makeWarranty('TCK-0042');

    $response = $this->get(route('admin:warranty.export', ['format' => 'pdf']));

    $response->assertOk()
        ->assertDownload('garanties.pdf');
    expect($response->baseResponse->getFile()->getContent())->toStartWith('%PDF');
});

it('rejects an unknown export format with a 404', function () {
    $this->get('/app/warranties/export/csv')->assertNotFound();
});
