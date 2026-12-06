<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;

test('a user can log in with correct credentials', function () {
    $user = User::factory()->create();

    $response = $this->post('/login', [
        'username' => $user->username,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect('/events');
});

test('logging in with remember me issues a long-lived remember cookie', function () {
    $user = User::factory()->create();

    $response = $this->post('/login', [
        'username' => $user->username,
        'password' => 'password',
        'remember' => 'on',
    ]);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->remember_token)->not->toBeNull();
    $response->assertCookie(Auth::guard('web')->getRecallerName());
});

test('a user cannot log in with an incorrect password', function () {
    $user = User::factory()->create();

    $response = $this->post('/login', [
        'username' => $user->username,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
    $response->assertInvalid(['username']);
});

test('too many login attempts are answered with a message under the username, not a bare 429 page', function () {
    $user = User::factory()->create();
    $attempt = fn () => $this->from('/login')
        ->withHeader('X-Inertia', 'true')
        ->post('/login', ['username' => $user->username, 'password' => 'wrong-password']);

    foreach (range(1, 5) as $ignored) {
        $attempt();
    }

    $response = $attempt();

    $response->assertRedirect('/login');
    $response->assertInvalid(['username' => 'Too many login attempts. Please try again in ']);
    $this->assertGuest();
});

test('the message about too many login attempts follows the chosen language', function () {
    $user = User::factory()->create();
    $this->put('/locale', ['locale' => 'nb']);

    foreach (range(1, 5) as $ignored) {
        $this->post('/login', ['username' => $user->username, 'password' => 'wrong-password']);
    }

    $this->post('/login', ['username' => $user->username, 'password' => 'wrong-password'])
        ->assertInvalid(['username' => 'For mange innloggingsforsøk. Prøv igjen om ']);
});

test('two accounts sharing an email can each log in with their own username', function () {
    $first = User::factory()->create(['email' => 'shared@example.com', 'username' => 'first_account']);
    $second = User::factory()->create(['email' => 'shared@example.com', 'username' => 'second_account']);

    $this->post('/login', ['username' => 'first_account', 'password' => 'password']);
    $this->assertAuthenticatedAs($first);

    $this->post('/logout');

    $this->post('/login', ['username' => 'second_account', 'password' => 'password']);
    $this->assertAuthenticatedAs($second);
});

test('a user can log out', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/logout');

    $this->assertGuest();
    $response->assertRedirect('/');
});
