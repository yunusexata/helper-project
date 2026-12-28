<?php

use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Role::firstOrCreate(['name' => 'Staff']);
    Role::firstOrCreate(['name' => 'Admin']);
    Role::firstOrCreate(['name' => 'Helper']);
});

test('returns a successful response', function () {
    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertSee('Monitoring Progres Harian Petugas');
});

test('hides main content area on welcome page when authenticated user has Staff role', function () {
    $staff = User::factory()->create();
    $staff->assignRole('Staff');

    $this->actingAs($staff)
        ->get(route('home'))
        ->assertOk()
        ->assertDontSee('Monitoring Progres Harian Petugas')
        ->assertDontSee('<main', false);
});

test('shows main content area on welcome page for authenticated non-Staff users', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');

    $this->actingAs($admin)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('<header', false)
        ->assertSee('Monitoring Progres Harian Petugas')
        ->assertSee('<main', false);
});

test('hides top header navbar on welcome page for Helper role while keeping main content and footer visible', function () {
    $helper = User::factory()->create();
    $helper->assignRole('Helper');

    $this->actingAs($helper)
        ->get(route('home'))
        ->assertOk()
        ->assertDontSee('<header', false)
        ->assertSee('<main', false)
        ->assertSee('<footer', false)
        ->assertSee('Rutinitas')
        ->assertSee('Request');
});
