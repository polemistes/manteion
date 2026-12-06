<?php

use App\Models\ContactTagPreference;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Friendship;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The everyone list (/events/all), the second tab on Events: every event
 * the viewer may see (EventFeedQuery::reachable()), with their mutes, so
 * the contacts list is always a part of it.
 */

/**
 * The ids of the events in someone's everyone list.
 *
 * @return array<int, int>
 */
function everyoneListIds(User $viewer, string $query = ''): array
{
    return collect(test()->actingAs($viewer)->get('/events/all'.($query === '' ? '' : '?'.$query))->viewData('page')['props']['events'])
        ->pluck('id')->all();
}

/**
 * A viewer, what their contacts list holds, and what only the everyone
 * list could add: a stranger's public and searchable events.
 *
 * @return array{viewer: User, invited: Event, friends: Event, strangersPublic: Event, strangersSearchable: Event, strangersPrivate: Event}
 */
function everyoneListWorld(): array
{
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);

    $invited = Event::factory()->create(['starts_at' => now()->addDays(1)]);
    EventAttendee::factory()->create(['event_id' => $invited->id, 'user_id' => $viewer->id]);

    return [
        'viewer' => $viewer,
        'invited' => $invited,
        'friends' => Event::factory()->public()->create(['user_id' => $friend->id, 'starts_at' => now()->addDays(2)]),
        'strangersPublic' => Event::factory()->public()->create(['starts_at' => now()->addDays(3)]),
        'strangersSearchable' => Event::factory()->searchable()->create(['starts_at' => now()->addDays(4)]),
        'strangersPrivate' => Event::factory()->create(['starts_at' => now()->addDays(5)]),
    ];
}

test('the everyone list is the second tab, a page of its own', function () {
    $viewer = User::factory()->create();

    $this->actingAs($viewer)->get(route('events.all'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('events/All')->has('categories')->has('pagination'));
    expect(route('events.all', [], false))->toBe('/events/all');
});

test('with the switch on, it holds the contacts list and every public event', function () {
    $world = everyoneListWorld();

    expect(everyoneListIds($world['viewer']))->toBe([
        $world['invited']->id,
        $world['friends']->id,
        $world['strangersPublic']->id,
        $world['strangersSearchable']->id,
    ]);
});

test('with the switch off, it holds the contacts list and searchable events from anyone', function () {
    config(['events.public_open_to_all' => false]);
    $world = everyoneListWorld();

    expect(everyoneListIds($world['viewer']))->toBe([
        $world['invited']->id,
        $world['friends']->id,
        $world['strangersSearchable']->id,
    ]);
});

test('mutes hold in the everyone list too, and an invitation still wins', function () {
    $viewer = User::factory()->create();
    $muted = User::factory()->create();
    ContactTagPreference::factory()->create(['user_id' => $viewer->id, 'contact_user_id' => $muted->id, 'tag_id' => null]);
    Event::factory()->public()->create(['user_id' => $muted->id, 'starts_at' => now()->addDay()]);
    $invited = Event::factory()->public()->create(['user_id' => $muted->id, 'starts_at' => now()->addDays(2)]);
    EventAttendee::factory()->create(['event_id' => $invited->id, 'user_id' => $viewer->id]);

    expect(everyoneListIds($viewer))->toBe([$invited->id]);
});

test('the old public events address leads to the everyone list with its search', function () {
    $this->actingAs(User::factory()->create())
        ->get('/events/search?q=picnic&tags[]=music')
        ->assertRedirect('/events/all?q=picnic&tags%5B0%5D=music');
});

test('a forwarded event carries its forwarded line in the everyone list as in the contacts list', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $event = Event::factory()->public()->create(['starts_at' => now()->addDay()]);
    $friend->forwardedEvents()->attach($event->id);

    $this->actingAs($viewer)->get('/events/all')
        ->assertInertia(fn (Assert $page) => $page->where('events.0.id', $event->id)->where('events.0.forwarded_by_count', 1));
});
