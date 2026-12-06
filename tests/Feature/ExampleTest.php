<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('returns a successful response', function () {
    $response = $this->get(route('events.index'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('Welcome'));
});

test('an authenticated user gets their events at the front address, with no redirect', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get('/');

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('events/Index')
        ->where('auth.user.id', $user->id));
});

test('the old list address sends people to the front address with their filters', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/events?mine=going&tags[]=music&q=jazz')
        ->assertRedirect('/?mine=going&tags%5B0%5D=music&q=jazz');
});

test('the old list address still asks a guest to sign in first', function () {
    $this->get('/events?mine=going')->assertRedirect(route('login'));
});

test('the event pages stay under /events', function () {
    expect(route('events.show', 5, false))->toBe('/events/5')
        ->and(route('events.calendar', [], false))->toBe('/events/calendar')
        ->and(route('events.index', [], false))->toBe('/');
});
