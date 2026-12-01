<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * The error pages (resources/views/errors) on the UI kit, in French, like the maintenance page.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();
});

it('shows a kit 404 page in French', function () {
    $this->get('/app/cette-page-n-existe-pas')
        ->assertNotFound()
        ->assertSee('<title>Page introuvable - CASAMAINTENANCE</title>', false)
        ->assertSee('Erreur 404')
        ->assertSee('http://vite.test/resources/css/ui-kit.css', false)
        ->assertDontSee('fonts.googleapis.com', false);
});

it('shows a kit 403 page when a permission is missing', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('commercial:companies.index'))
        ->assertForbidden()
        ->assertSee('Accès refusé')
        ->assertSee('Retour à l’accueil');
});

it('renders every error page on the kit layout', function (string $code, string $title) {
    $this->view("errors.{$code}")
        ->assertSee("<title>{$title} - CASAMAINTENANCE</title>", false)
        ->assertSee("Erreur {$code}");
})->with([
    ['401', 'Connexion requise'],
    ['419', 'Session expirée'],
    ['429', 'Trop de requêtes'],
    ['500', 'Erreur du serveur'],
    ['503', 'Maintenance en cours'],
]);
