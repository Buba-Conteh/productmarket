<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users without a role are sent to pick a role', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($user);

    $this->get(route('dashboard'))->assertRedirect(route('role.select'));
});

test('onboarded users can visit the dashboard', function () {
    $this->actingAs(onboardedUser());

    $this->get(route('dashboard'))->assertOk();
});
