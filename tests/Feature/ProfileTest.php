<?php

use App\Models\User;
use App\Services\Auth\OwnProfileService;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'profile_uuid' => $user->api_uuid,
            'account_version' => 1,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    $this->assertSame('Test User', $user->name);
    $this->assertSame('test@example.com', $user->email);
    $this->assertNull($user->email_verified_at);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => $user->email,
            'profile_uuid' => $user->api_uuid,
            'account_version' => 1,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertNotNull($user->refresh()->email_verified_at);
});

test('user can deactivate their account without deleting its identity', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete('/profile', [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    $this->assertGuest();
    $this->assertSame('Inactivo', $user->fresh()->estado);
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->delete('/profile', [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrorsIn('userDeletion', 'password')
        ->assertRedirect('/profile');

    $this->assertNotNull($user->fresh());
});

test('Blade and API profile writes share validation and retain structured names', function () {
    $user = User::factory()->create();
    app(OwnProfileService::class)->update($user, $user->api_uuid, 1, ['first_name' => 'Ana', 'paternal_last_name' => 'Del Río']);
    $user->refresh();
    $this->actingAs($user)->get('/profile')->assertOk()->assertSee('name="first_name"', false)->assertSee('name="phone"', false);
    $this->patch('/profile', [
        'first_name' => 'Ana María', 'paternal_last_name' => 'Del Río', 'maternal_last_name' => '',
        'phone' => '+52 55 1234 5678', 'email' => $user->email,
        'profile_uuid' => $user->api_uuid, 'account_version' => 2,
    ])->assertSessionHasNoErrors()->assertRedirect('/profile');
    expect($user->refresh()->name)->toBe('Ana María Del Río')->and($user->phone)->toBe('+52 55 1234 5678');
});

test('stale Blade edits redirect to freshly loaded profile without replay or stale flashed input', function () {
    $user = User::factory()->create();
    app(OwnProfileService::class)->update($user, $user->api_uuid, 1, ['phone' => '1234']);
    $this->actingAs($user)->patch('/profile', [
        'phone' => '5678', 'profile_uuid' => $user->api_uuid, 'account_version' => 1,
    ])->assertRedirect('/profile')->assertSessionHasErrors('account_version')->assertSessionMissing('_old_input');
    expect($user->refresh()->phone)->toBe('1234');
});

test('Blade identity precondition prevents a form from another login editing the current account', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $this->actingAs($second)->patch('/profile', [
        'phone' => '1234', 'profile_uuid' => $first->api_uuid, 'account_version' => 1,
    ])->assertRedirect('/profile')->assertSessionHasErrors('account_version');
    expect($first->fresh()->phone)->toBeNull()->and($second->fresh()->phone)->toBeNull();
});
