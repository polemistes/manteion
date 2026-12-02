<?php

use App\Models\User;
use Illuminate\Support\Facades\Schema;

test('a user can register with a name, username, email and password', function () {
    $response = $this->post('/register', [
        'name' => 'Ada Lovelace',
        'username' => 'ada',
        'email' => 'ada@example.com',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect('/events');

    $user = User::query()->where('email', 'ada@example.com')->firstOrFail();
    expect($user->username)->toBe('ada');
    expect($user->allow_public_follow)->toBeTrue();
});

test('registration requires a unique username', function () {
    User::factory()->create(['username' => 'ada']);

    $response = $this->post('/register', [
        'name' => 'Ada Lovelace',
        'username' => 'ada',
        'email' => 'ada2@example.com',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
    ]);

    $response->assertInvalid(['username']);
    $this->assertGuest();
});

test('registration informs about the alpha test but asks no one to accept anything', function () {
    $this->post('/register', [
        'name' => 'Ada Lovelace',
        'username' => 'ada',
        'email' => 'ada@example.com',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
    ]);

    $this->assertAuthenticated();
    expect(Schema::hasColumn('users', 'accepted_test_terms_at'))->toBeFalse();
});
