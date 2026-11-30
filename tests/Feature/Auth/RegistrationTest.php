<?php

use App\Models\User;

test('a user can register with a name, username, email and password', function () {
    $response = $this->post('/register', [
        'name' => 'Ada Lovelace',
        'username' => 'ada',
        'email' => 'ada@example.com',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
        'accepts_test_terms' => '1',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect('/events');

    $user = User::query()->where('email', 'ada@example.com')->firstOrFail();
    expect($user->username)->toBe('ada');
    expect($user->allow_public_follow)->toBeTrue();
    expect($user->accepted_test_terms_at)->not->toBeNull();
});

test('registration requires a unique username', function () {
    User::factory()->create(['username' => 'ada']);

    $response = $this->post('/register', [
        'name' => 'Ada Lovelace',
        'username' => 'ada',
        'email' => 'ada2@example.com',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
        'accepts_test_terms' => '1',
    ]);

    $response->assertInvalid(['username']);
    $this->assertGuest();
});

test('registration requires accepting that this is a test version', function () {
    $response = $this->post('/register', [
        'name' => 'Ada Lovelace',
        'username' => 'ada',
        'email' => 'ada@example.com',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
    ]);

    $response->assertInvalid(['accepts_test_terms' => 'understand this is a test version']);
    $this->assertGuest();
    expect(User::query()->where('username', 'ada')->exists())->toBeFalse();
});
