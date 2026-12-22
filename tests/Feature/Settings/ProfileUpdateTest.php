<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('profile page is displayed', function () {
    $user = onboardedUser();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = onboardedUser();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = onboardedUser();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = onboardedUser();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $user = onboardedUser();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('an admin must enter their password to change their email', function (array $data) {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $admin->assignRole('admin');

    $this->actingAs($admin)
        ->patch(route('profile.update'), ['name' => 'Admin', 'email' => 'new@example.com', ...$data])
        ->assertSessionHasErrors('current_password');

    expect($admin->refresh()->email)->toBe('admin@example.com');
})->with([
    'missing' => [[]],
    'wrong' => [['current_password' => 'wrong-password']],
]);

test('an admin can change their email with their password', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)
        ->patch(route('profile.update'), [
            'name' => 'Admin',
            'email' => 'new@example.com',
            'current_password' => 'password',
        ])
        ->assertSessionHasNoErrors();

    expect($admin->refresh()->email)->toBe('new@example.com')
        ->and($admin->email_verified_at)->toBeNull();
});

test('an admin can change their name without their password', function () {
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)
        ->patch(route('profile.update'), ['name' => 'New Name', 'email' => $admin->email])
        ->assertSessionHasNoErrors();

    expect($admin->refresh()->name)->toBe('New Name');
});
