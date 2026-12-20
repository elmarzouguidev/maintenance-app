<?php

use App\Models\Finance\BCommand;
use App\Models\Finance\Provider;
use App\Models\Stock\StockCategory;
use App\Models\Stock\StockItem;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/*
 * Each stock screen renders as Blade without errors (catches component / view mistakes the
 * service-level tests cannot): items list/create/edit/show, categories, movements, and the
 * purchase-receipt page. Also checks the BC overview now shows the "Réceptionner" action.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();

    $this->superAdmin = User::factory()->create(['active' => true]);
    $this->superAdmin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    $this->actingAs($this->superAdmin);
});

it('renders the items list, create and edit screens', function () {
    $category = StockCategory::factory()->create(['name' => 'Cartes']);
    $item = StockItem::factory()->create(['name' => 'Carte mère', 'stock_category_id' => $category->id]);
    app(StockService::class)->initial($item, 3);

    $this->get(route('admin:stock:items.index'))->assertOk()->assertSee('Carte mère');
    $this->get(route('admin:stock:items.create'))->assertOk()->assertSee('Nouvel article de stock');
    $this->get(route('admin:stock:items.edit', $item->uuid))->assertOk()->assertSee('Enregistrer');
});

it('renders the item detail with its movement history', function () {
    $item = StockItem::factory()->create(['name' => 'Ventilateur']);
    app(StockService::class)->initial($item, 4);

    $this->get(route('admin:stock:items.show', $item->uuid))
        ->assertOk()
        ->assertSee('Ventilateur')
        ->assertSee('Stock initial')
        ->assertSee('Ajustement manuel');
});

it('renders the categories list, create and edit screens', function () {
    $category = StockCategory::factory()->create(['name' => 'Consommables']);

    $this->get(route('admin:stock:categories.index'))->assertOk()->assertSee('Consommables');
    $this->get(route('admin:stock:categories.create'))->assertOk()->assertSee('Nouvelle catégorie de stock');
    $this->get(route('admin:stock:categories.edit', $category->uuid))->assertOk()->assertSee('Consommables');
});

it('renders the movements list', function () {
    $item = StockItem::factory()->create(['name' => 'Écran']);
    app(StockService::class)->initial($item, 2);

    $this->get(route('admin:stock:movements.index'))->assertOk()->assertSee('Mouvements de stock')->assertSee('Écran');
});

it('renders the purchase-receipt page and the BC overview action', function () {
    $company = DB::table('companies')->insertGetId(['id' => 1, 'uuid' => (string) Str::uuid(), 'name' => 'CASA', 'addresse' => 'Casa', 'ice' => '001234567890123']);
    $provider = Provider::factory()->create(['entreprise' => 'Pièces Atlas']);
    $item = StockItem::factory()->create(['name' => 'Batterie']);

    $command = BCommand::findOrFail(DB::table('b_commands')->insertGetId([
        'uuid' => (string) Str::uuid(), 'code' => '00009', 'full_number' => 'BC-00009', 'company_id' => $company, 'provider_id' => $provider->id,
        'date_command' => '2026-12-01', 'price_ht' => 100, 'price_tva' => 20, 'price_total' => 120, 'created_at' => now(), 'updated_at' => now(),
    ]));

    DB::table('articles')->insert([
        'uuid' => (string) Str::uuid(), 'stock_item_id' => $item->id, 'articleable_id' => $command->id, 'articleable_type' => BCommand::class,
        'designation' => 'Batterie 12V', 'quantity' => 5, 'prix_unitaire' => 20, 'montant_ht' => 100, 'remise' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->get(route('admin:stock:receipts.show', $command->uuid))
        ->assertOk()
        ->assertSee('Réception BC-00009')
        ->assertSee('Batterie 12V')
        ->assertSee('Réceptionner en stock');

    $this->get(route('commercial:bcommandes.single', $command->uuid))
        ->assertOk()
        ->assertSee('Réceptionner en stock');
});

/*
 * The ticket overview render is covered by the pre-existing TicketPagesTest; it loads the media
 * library (the "media" table is not created in the local testing database), so it is intentionally
 * not duplicated here. The required-parts panel logic is covered by TicketPartLifecycleTest.
 */
