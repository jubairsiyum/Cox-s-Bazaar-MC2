<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('renders the global page loader hidden in the application layout', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertSee('id="app-loader"', false)
        ->assertSee('role="status"', false)
        ->assertSee('aria-hidden="true"', false)
        ->assertDontSee('id="app-loader" class="is-visible"', false);
});

it('does not render the page loader on the login page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('id="app-loader"', false);
});
