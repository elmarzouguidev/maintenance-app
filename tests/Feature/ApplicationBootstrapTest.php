<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * The application configuration in bootstrap/app.php (Laravel 11+ structure, since 2026-12-01):
 * the redirects of the former Authenticate and RedirectIfAuthenticated middleware, the global
 * /app redirect, and the API's JSON answer to a wrong HTTP method (former exception handler).
 */

uses(RefreshDatabase::class);

it('sends a guest to the login page', function () {
    $this->get(route('admin:home'))->assertRedirect(route('admin:auth:login'));
});

it('sends a signed-in user from the login page to the dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin:auth:login'))
        ->assertRedirect(route('admin:home'));
});

it('sends /app to the dashboard', function () {
    $this->get('/app')->assertRedirect(route('admin:home'));
});

it('answers a wrong HTTP method on the API with a JSON 405', function () {
    $this->post('/api/user')
        ->assertStatus(405)
        ->assertExactJson(['msg' => ['error' => 'sorry this URL is not Allowed from Browser Directly']]);
});
