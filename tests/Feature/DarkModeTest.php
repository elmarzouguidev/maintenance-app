<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

/*
 * Dark mode (ui-kit/REFERENCE.md, "Dark mode"): every standalone page applies the visitor's
 * theme in <head> before the stylesheet loads, so no page flashes light, and the topbar offers
 * the Clair / Sombre / Système choice.
 */

uses(RefreshDatabase::class);

beforeEach(fn () => useFakeViteServer());

it('applies the theme before the stylesheet', function (Closure $request) {
    $response = $request($this);

    $response->assertSeeInOrder(['<head>', "var key = 'ui-kit-theme';", 'http://vite.test/resources/css/ui-kit.css', '</head>'], false);
})->with([
    'admin layout' => fn ($test): TestResponse => $test->actingAs(User::factory()->create())->get(route('admin:profile.index'))->assertOk(),
    'guest layout' => fn ($test): TestResponse => $test->get(route('admin:auth:login'))->assertOk(),
    'error page' => fn ($test): TestResponse => $test->get('/app/cette-page-n-existe-pas')->assertNotFound(),
]);

it('offers the light, dark and system themes in the admin topbar', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin:profile.index'))
        ->assertOk()
        ->assertSee('x-data="adminTheme"', false)
        ->assertSeeInOrder(["x-on:click=\"choose('light')\"", 'Clair', "x-on:click=\"choose('dark')\"", 'Sombre', "x-on:click=\"choose('system')\"", 'Système'], false);
});
