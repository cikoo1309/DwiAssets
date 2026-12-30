<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('guests are sent to the login page before opening the dashboard', function () {
    $this->get(route('dashboard'))
        ->assertRedirect(route('login'));
});

test('active users can sign in and their role determines the dashboard', function () {
    $user = User::factory()->admin()->create();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('activity_logs', [
        'actor_id' => $user->id,
        'action' => 'login',
    ]);

    $this->get(route('dashboard'))
        ->assertRedirect(route('dashboard.admin'));
});

test('inactive users cannot sign in', function () {
    $user = User::factory()->inactive()->create();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ])->assertSessionHasErrors('username');

    $this->assertGuest();
});

test('users cannot open dashboards for another role', function () {
    $borrower = User::factory()->create();

    $this->actingAs($borrower)
        ->get(route('dashboard.admin'))
        ->assertForbidden();
});

test('authenticated pages are not cached', function () {
    $borrower = User::factory()->create();

    $response = $this->actingAs($borrower)
        ->get(route('dashboard.peminjam'))
        ->assertOk()
        ->assertHeader('Pragma', 'no-cache')
        ->assertHeader('Expires', '0');

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('private')
        ->toContain('max-age=0')
        ->toContain('must-revalidate');
});

test('logout invalidates the session and records the action', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
    $this->assertDatabaseHas('activity_logs', [
        'actor_id' => $user->id,
        'action' => 'logout',
    ]);
});
