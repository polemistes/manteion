<?php

use App\Jobs\NotifyFollowersOfEvent;
use App\Models\ContactTagPreference;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Friendship;
use App\Models\Organizer;
use App\Models\Tag;
use App\Models\User;
use App\Notifications\FollowedUserPublishedEvent;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Hiding a host (PLAN-PUBLIC-EVENTS part 6): an organizer's events can be
 * kept out of both lists with one switch per organizer.
 */

function listedIds(User $viewer, string $url = '/'): array
{
    $ids = [];

    test()->actingAs($viewer)->get($url)
        ->assertInertia(function (Assert $page) use (&$ids) {
            $ids = collect($page->toArray()['props']['events'])->pluck('id')->sort()->values()->all();
        });

    return $ids;
}

test('anyone hides an organizers events and shows them again; nobody is told', function () {
    Notification::fake();
    $viewer = User::factory()->create();
    $organizer = Organizer::factory()->runBy(User::factory()->create())->create();

    $this->actingAs($viewer)->put("/organizers/{$organizer->id}/mute")->assertRedirect();
    $this->actingAs($viewer)->put("/organizers/{$organizer->id}/mute")->assertRedirect();
    expect($viewer->mutedOrganizers()->pluck('organizers.id')->all())->toBe([$organizer->id]);

    $this->actingAs($viewer)->delete("/organizers/{$organizer->id}/mute")->assertRedirect();
    expect($viewer->mutedOrganizers()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('a spokesperson cannot hide their own organizer', function () {
    $main = User::factory()->create();
    $spokesperson = User::factory()->create();
    $organizer = Organizer::factory()->runBy($main)->withSpokesperson($spokesperson)->create();

    $this->actingAs($main)->put("/organizers/{$organizer->id}/mute")->assertForbidden();
    $this->actingAs($spokesperson)->put("/organizers/{$organizer->id}/mute")->assertForbidden();
    $this->assertDatabaseCount('organizer_mutes', 0);
});

test('a hidden organizers events leave both lists and the calendar, also when followed', function () {
    $viewer = User::factory()->create();
    $organizer = Organizer::factory()->runBy(User::factory()->create())->create();
    $other = Organizer::factory()->runBy(User::factory()->create())->create();
    $organizer->followers()->attach($viewer->id);
    $hidden = Event::factory()->public()->create(['user_id' => $organizer->created_by, 'organizer_id' => $organizer->id, 'starts_at' => now()->addDays(2)]);
    $shown = Event::factory()->public()->create(['user_id' => $other->created_by, 'organizer_id' => $other->id, 'starts_at' => now()->addDays(3)]);
    $other->followers()->attach($viewer->id);

    expect(listedIds($viewer))->toBe(collect([$hidden->id, $shown->id])->sort()->values()->all());

    $viewer->mutedOrganizers()->attach($organizer->id);

    expect(listedIds($viewer))->toBe([$shown->id])
        ->and(listedIds($viewer, '/events/all'))->toBe([$shown->id]);

    $this->actingAs($viewer)->get('/events/calendar?month='.now()->addDays(2)->format('Y-m'))
        ->assertInertia(fn (Assert $page) => $page->where('events', fn ($events) => ! collect($events)->pluck('id')->contains($hidden->id)));

    // The organizer's own page and the event itself still open.
    $this->actingAs($viewer)->get("/events/{$hidden->id}")->assertOk();
    $this->actingAs($viewer)->get("/organizers/{$organizer->id}")
        ->assertInertia(fn (Assert $page) => $page->where('is_muted', true));
});

test('an invitation or an answer still wins over a hidden organizer', function () {
    $viewer = User::factory()->create();
    $organizer = Organizer::factory()->runBy(User::factory()->create())->create();
    $viewer->mutedOrganizers()->attach($organizer->id);
    $invited = Event::factory()->create(['user_id' => $organizer->created_by, 'organizer_id' => $organizer->id, 'starts_at' => now()->addDays(2)]);
    EventAttendee::factory()->create(['event_id' => $invited->id, 'user_id' => $viewer->id]);
    $answered = Event::factory()->public()->create(['user_id' => $organizer->created_by, 'organizer_id' => $organizer->id, 'starts_at' => now()->addDays(3)]);
    EventAttendee::factory()->create(['event_id' => $answered->id, 'user_id' => $viewer->id, 'status' => 'interested']);
    Event::factory()->public()->create(['user_id' => $organizer->created_by, 'organizer_id' => $organizer->id, 'starts_at' => now()->addDays(4)]);

    expect(listedIds($viewer))->toBe(collect([$invited->id, $answered->id])->sort()->values()->all())
        ->and(listedIds($viewer, '/events/all'))->toBe(collect([$invited->id, $answered->id])->sort()->values()->all());
});

test('a spokesperson always sees their own organizers events', function () {
    $spokesperson = User::factory()->create();
    $organizer = Organizer::factory()->runBy(User::factory()->create())->withSpokesperson($spokesperson)->create();
    $event = Event::factory()->create(['user_id' => $organizer->created_by, 'organizer_id' => $organizer->id, 'starts_at' => now()->addDays(2)]);
    // Muted before they joined.
    $spokesperson->mutedOrganizers()->attach($organizer->id);

    expect(listedIds($spokesperson))->toBe([$event->id]);
    $this->actingAs($spokesperson)->get("/organizers/{$organizer->id}")
        ->assertInertia(fn (Assert $page) => $page->where('is_muted', null));
});

test('a friends forward does not bring a hidden organizers event back', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $organizer = Organizer::factory()->runBy(User::factory()->create())->create();
    $event = Event::factory()->public()->create(['user_id' => $organizer->created_by, 'organizer_id' => $organizer->id, 'starts_at' => now()->addDays(2)]);
    $friend->forwardedEvents()->attach($event->id);

    expect(listedIds($viewer))->toBe([$event->id]);

    $viewer->mutedOrganizers()->attach($organizer->id);

    expect(listedIds($viewer))->toBe([])
        ->and(listedIds($viewer, '/?owner_filter[]=forwarded'))->toBe([]);
});

test('hiding a person does not hide their organizers events, nor the other way round', function () {
    $viewer = User::factory()->create();
    $host = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $host->id]);
    $organizer = Organizer::factory()->runBy($host)->create();
    $organizer->followers()->attach($viewer->id);
    $own = Event::factory()->public()->create(['user_id' => $host->id, 'starts_at' => now()->addDays(2)]);
    $organizers = Event::factory()->public()->create(['user_id' => $host->id, 'organizer_id' => $organizer->id, 'starts_at' => now()->addDays(3)]);

    ContactTagPreference::factory()->create(['user_id' => $viewer->id, 'contact_user_id' => $host->id, 'tag_id' => null]);
    expect(listedIds($viewer))->toBe([$organizers->id])
        ->and(listedIds($viewer, '/events/all'))->toBe([$organizers->id]);

    ContactTagPreference::query()->delete();
    $viewer->mutedOrganizers()->attach($organizer->id);
    expect(listedIds($viewer))->toBe([$own->id])
        ->and(listedIds($viewer, '/events/all'))->toBe([$own->id]);
});

test('a follower who hid the organizer is not told of its new event', function () {
    Notification::fake();
    [$spokesperson, $follower, $hider] = User::factory()->count(3)->create()->all();
    $organizer = Organizer::factory()->runBy($spokesperson)->create();
    $organizer->followers()->attach([$follower->id, $hider->id]);
    $hider->mutedOrganizers()->attach($organizer->id);
    $event = Event::factory()->public()->create(['user_id' => $spokesperson->id, 'organizer_id' => $organizer->id]);

    (new NotifyFollowersOfEvent($event))->handle();

    Notification::assertSentTo($follower, FollowedUserPublishedEvent::class);
    Notification::assertNotSentTo($hider, FollowedUserPublishedEvent::class);
});

test('the event page says whether the viewer hides its host', function () {
    $viewer = User::factory()->create();
    $host = User::factory()->create();
    $organizer = Organizer::factory()->runBy(User::factory()->create())->create();
    $personal = Event::factory()->public()->create(['user_id' => $host->id]);
    $organizers = Event::factory()->public()->create(['user_id' => $organizer->created_by, 'organizer_id' => $organizer->id]);
    $music = Tag::factory()->create();

    $hidden = fn (Event $event) => $this->actingAs($viewer)->get("/events/{$event->id}")->inertiaProps('event.host_hidden');

    expect($hidden($personal))->toBeFalse()->and($hidden($organizers))->toBeFalse();

    // Only some kinds of a person's events is not hiding the host.
    ContactTagPreference::factory()->create(['user_id' => $viewer->id, 'contact_user_id' => $host->id, 'tag_id' => $music->id]);
    expect($hidden($personal))->toBeFalse();

    ContactTagPreference::factory()->create(['user_id' => $viewer->id, 'contact_user_id' => $host->id, 'tag_id' => null]);
    $viewer->mutedOrganizers()->attach($organizer->id);
    expect($hidden($personal))->toBeTrue()->and($hidden($organizers))->toBeTrue();

    expect($this->actingAs($host)->get("/events/{$personal->id}")->inertiaProps('event.host_hidden'))->toBeNull();
});

test('Settings → Events lists the hidden hosts', function () {
    $viewer = User::factory()->create();
    $wholly = User::factory()->create(['name' => 'A Wholly']);
    $partly = User::factory()->create(['name' => 'B Partly']);
    $music = Tag::factory()->create(['name' => 'Music', 'slug' => 'music']);
    $organizer = Organizer::factory()->runBy(User::factory()->create())->create(['name' => 'Kafé Hærverk']);
    ContactTagPreference::factory()->create(['user_id' => $viewer->id, 'contact_user_id' => $wholly->id, 'tag_id' => null]);
    ContactTagPreference::factory()->create(['user_id' => $viewer->id, 'contact_user_id' => $partly->id, 'tag_id' => $music->id]);
    $viewer->mutedOrganizers()->attach($organizer->id);

    $this->actingAs($viewer)->get('/settings/events')
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Events')
            ->has('hiddenHosts.people', 2)
            ->where('hiddenHosts.people.0.id', $wholly->id)
            ->where('hiddenHosts.people.0.all', true)
            ->where('hiddenHosts.people.0.categories', [])
            ->where('hiddenHosts.people.1.id', $partly->id)
            ->where('hiddenHosts.people.1.all', false)
            ->where('hiddenHosts.people.1.categories', [['slug' => 'music', 'name' => 'Music']])
            ->where('hiddenHosts.organizers', [$organizer->summary()]));
});

test('deleting an organizer takes its mutes with it', function () {
    $main = User::factory()->create();
    $viewer = User::factory()->create();
    $organizer = Organizer::factory()->runBy($main)->create();
    $viewer->mutedOrganizers()->attach($organizer->id);

    $this->actingAs($main)->delete("/organizers/{$organizer->id}")->assertRedirect();
    $this->assertDatabaseCount('organizer_mutes', 0);
});
