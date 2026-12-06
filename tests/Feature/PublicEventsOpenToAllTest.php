<?php

use App\Models\Event;
use App\Models\Friendship;
use App\Models\Organizer;
use App\Models\User;

/*
 * Owner's decision 2026-12-03: a public event is open to everyone for now,
 * as a searchable one is, behind config('events.public_open_to_all').
 */

test('with the switch on, a stranger opens a public event, answers it and gets its calendar file', function () {
    $stranger = User::factory()->create();
    $event = Event::factory()->public()->create(['starts_at' => now()->addDays(2)]);

    $this->actingAs($stranger)->get("/events/{$event->id}")->assertOk();
    $this->actingAs($stranger)->get("/events/{$event->id}/calendar.ics")->assertOk();
    $this->actingAs($stranger)->put("/events/{$event->id}/attendance", [
        'status' => 'interested',
        'attendance_visibility' => 'everyone',
    ])->assertRedirect();

    $this->assertDatabaseHas('event_attendees', ['event_id' => $event->id, 'user_id' => $stranger->id, 'status' => 'interested']);
});

test('with the switch on, a stranger finds a public event in the everyone list, on the profile and on the organizer page', function () {
    $stranger = User::factory()->create();
    $host = User::factory()->create();
    $organizer = Organizer::factory()->create();
    $personal = Event::factory()->public()->create(['user_id' => $host->id, 'name' => 'Open picnic', 'starts_at' => now()->addDays(2)]);
    $organizers = Event::factory()->public()->create(['user_id' => $host->id, 'organizer_id' => $organizer->id, 'name' => 'Open concert', 'starts_at' => now()->addDays(3)]);
    Event::factory()->create(['user_id' => $host->id, 'name' => 'Closed picnic', 'starts_at' => now()->addDays(2)]);

    $this->actingAs($stranger)->get('/events/all?q=picnic')
        ->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$personal->id]));
    $this->actingAs($stranger)->get("/users/{$host->id}")
        ->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$personal->id]));
    $this->actingAs($stranger)->get("/organizers/{$organizer->id}")
        ->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$organizers->id]));
});

test('with the switch on, a strangers public event still stays out of the list', function () {
    $stranger = User::factory()->create();
    Event::factory()->public()->create(['starts_at' => now()->addDays(2)]);
    Event::factory()->searchable()->create(['starts_at' => now()->addDays(2)]);

    $this->actingAs($stranger)->get('/')
        ->assertInertia(fn ($page) => $page->has('events', 0));
});

test('with the switch on, a strangers public event is in the list once a friend forwards it', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $event = Event::factory()->public()->create(['starts_at' => now()->addDays(2)]);
    Event::factory()->public()->create(['starts_at' => now()->addDays(3)]);
    $friend->forwardedEvents()->attach($event->id);

    $this->actingAs($viewer)->get('/')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $event->id));
});

test('a private event stays closed to strangers either way', function (bool $openToAll) {
    config(['events.public_open_to_all' => $openToAll]);
    $stranger = User::factory()->create();
    $event = Event::factory()->create(['name' => 'Private picnic', 'starts_at' => now()->addDays(2)]);

    $this->actingAs($stranger)->get("/events/{$event->id}")->assertForbidden();
    $this->actingAs($stranger)->get('/events/all?q=picnic')->assertInertia(fn ($page) => $page->has('events', 0));
    $this->actingAs($stranger)->get("/users/{$event->user_id}")->assertInertia(fn ($page) => $page->has('events', 0));
})->with([true, false]);

test('with the switch off, a public event is for friends and followers only, and searchable is the open tier', function () {
    config(['events.public_open_to_all' => false]);
    $stranger = User::factory()->create();
    $host = User::factory()->create();
    $public = Event::factory()->public()->create(['user_id' => $host->id, 'name' => 'Public picnic', 'starts_at' => now()->addDays(2)]);
    $searchable = Event::factory()->searchable()->create(['user_id' => $host->id, 'name' => 'Searchable picnic', 'starts_at' => now()->addDays(3)]);

    $this->actingAs($stranger)->get("/events/{$public->id}")->assertForbidden();
    $this->actingAs($stranger)->get("/events/{$searchable->id}")->assertOk();
    $this->actingAs($stranger)->get('/events/all?q=picnic')
        ->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$searchable->id]));
    $this->actingAs($stranger)->get("/users/{$host->id}")
        ->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$searchable->id]));
});

test('the pages are told whether public events are open to everyone', function (bool $openToAll) {
    config(['events.public_open_to_all' => $openToAll]);

    $this->actingAs(User::factory()->create())->get('/')
        ->assertInertia(fn ($page) => $page->where('publicEventsOpenToAll', $openToAll));
})->with([true, false]);
