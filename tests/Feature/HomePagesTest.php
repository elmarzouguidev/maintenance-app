<?php

use App\Constants\Etat;
use App\Constants\Status;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/*
 * K2: the dashboard (theme/pages/Home) on the UI kit layout, without Livewire: the top clients
 * table of the former Livewire component is computed by DashboardController.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    DB::table('companies')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'name' => 'CASA MAINTENANCE', 'addresse' => 'Casablanca', 'ice' => '001234567890123']);
    $this->client = Client::factory()->create(['entreprise' => 'Atlas Services'])->refresh();
    DB::table('invoices')->insert([
        'uuid' => (string) Str::uuid(), 'code' => '00042', 'full_number' => 'FAC-00042', 'company_id' => 1, 'client_id' => $this->client->id,
        'status' => 'non-paid', 'invoice_date' => now()->format('Y-m-d'), 'due_date' => now()->addMonth()->format('Y-m-d'),
        'price_ht' => 1000, 'price_tva' => 200, 'price_total' => 1200, 'created_at' => now(), 'updated_at' => now(),
    ]);
});

it('shows the admins the figures, the charts and the top clients', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));

    $this->actingAs($admin)
        ->withViewErrors([])
        ->get(route('admin:home'))
        ->assertOk()
        ->assertSee('Chiffre d’affaires HT')
        ->assertSee('Chiffre d’affaires par client')
        ->assertSee('Atlas Services')
        ->assertSee('id="chart-chiffre-daffaires-ht-'.now()->year.'"', false)
        ->assertDontSee('wire:', false)
        ->assertDontSee('livewire', false);
});

it('applies a period filter', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));

    $this->actingAs($admin)
        ->withViewErrors([])
        ->get(route('admin:home', ['appFilter' => ['GetPeriod' => 1, 'GetCompany' => 1]]))
        ->assertOk()
        ->assertSee('Chiffres de la période choisie.');
});

it('counts on each ticket card what the page it opens lists', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    $technician = User::factory()->create();
    insertTicket($this->client->id, '1001');
    insertTicket($this->client->id, '1002', ['user_id' => $technician->id]);
    insertTicket($this->client->id, '1003', ['etat' => Etat::REPARABLE, 'status' => Status::PRET_A_ETRE_LIVRE, 'livrable' => true]);
    insertTicket($this->client->id, '1004', ['etat' => Etat::REPARABLE, 'status' => Status::PRET_A_ETRE_LIVRE, 'can_invoiced' => true]);
    insertTicket($this->client->id, '1005', ['etat' => Etat::REPARABLE, 'status' => Status::LIVRE, 'can_invoiced' => true]);

    $this->actingAs($admin)
        ->withViewErrors([])
        ->get(route('admin:home'))
        ->assertOk()
        ->assertViewHas('ticketsLast', 1)
        ->assertViewHas('ticketsPret', 2)
        ->assertViewHas('tickets', 1)
        ->assertViewHas('ticketsCount', 5);

    $this->actingAs(userWithPermissions(receptionPermissions()))
        ->get(route('admin:home'))
        ->assertOk()
        ->assertViewHas('ticketsPret', 1);
});

it('shows a technician only the tickets', function () {
    $technician = User::factory()->create();
    $technician->givePermissionTo(technicianPermissions());

    $this->actingAs($technician)
        ->get(route('admin:home'))
        ->assertOk()
        ->assertSee('Nouveaux tickets')
        ->assertDontSee('Chiffre d’affaires');
});
