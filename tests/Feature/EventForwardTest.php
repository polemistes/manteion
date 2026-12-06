<?php

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceVisibility;
use App\Enums\AttendeeSource;
use App\Events\BadgesUpdated;
use App\Events\EventActivity;
use App\Models\ContactTagPreference;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Follow;
use App\Models\Friendship;
use App\Models\Organizer;
use App\Models\User;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Notification;

test('a user forwards an open event and takes it back, and nobody is told', function () {
    Notification::fake();
    Events::fake([EventActivity::class, BadgesUpdated::class]);
    $user = User::factory()->create();
    $event = Event::factory()->public()->create();

    $this->actingAs($user)->put("/events/{$event->id}/forward")->assertRedirect();
    $this->actingAs($user)->put("/events/{$event->id}/forward")->assertRedirect();

    expect($user->forwardedEvents()->pluck('events.id')->all())->toBe([$event->id]);

    $this->actingAs($user)->delete("/events/{$event->id}/forward")->assertRedirect();

    expect($user->forwardedEvents()->count())->toBe(0);
    Notification::assertNothingSent();
    Events::assertNotDispatched(EventActivity::class);
    Events::assertNotDispatched(BadgesUpdated::class);
});

test('a searchable event can be forwarded too', function () {
    $user = User::factory()->create();
    $event = Event::factory()->searchable()->create();

    $this->actingAs($user)->put("/events/{$event->id}/forward")->assertRedirect();

    $this->assertDatabaseHas('event_forwards', ['event_id' => $event->id, 'user_id' => $user->id]);
});

test('the host, a private event and an event the user may not see cannot be forwarded', function () {
    $host = User::factory()->create();
    $spokesperson = User::factory()->create();
    $guest = User::factory()->create();
    $stranger = User::factory()->create();

    $public = Event::factory()->public()->create(['user_id' => $host->id]);
    $organizer = Organizer::factory()->withSpokesperson($spokesperson)->create();
    $organizers = Event::factory()->public()->create(['user_id' => $spokesperson->id, 'organizer_id' => $organizer->id]);
    $private = Event::factory()->create(['user_id' => $host->id]);
    EventAttendee::factory()->create(['event_id' => $private->id, 'user_id' => $guest->id]);
    $deleted = Event::factory()->public()->create(['is_deleted' => true]);

    $this->actingAs($host)->put("/events/{$public->id}/forward")->assertForbidden();
    $this->actingAs($spokesperson)->put("/events/{$organizers->id}/forward")->assertForbidden();
    $this->actingAs($guest)->put("/events/{$private->id}/forward")->assertForbidden();
    $this->actingAs($stranger)->put("/events/{$private->id}/forward")->assertForbidden();
    $this->actingAs($stranger)->put("/events/{$deleted->id}/forward")->assertForbidden();

    config(['events.public_open_to_all' => false]);
    $this->actingAs($stranger)->put("/events/{$public->id}/forward")->assertForbidden();

    $this->assertDatabaseCount('event_forwards', 0);
});

test('the event page says whether the viewer may forward it and whether they do', function () {
    $host = User::factory()->create();
    $viewer = User::factory()->create();
    $event = Event::factory()->public()->create(['user_id' => $host->id]);
    $private = Event::factory()->create(['user_id' => $host->id]);
    EventAttendee::factory()->create(['event_id' => $private->id, 'user_id' => $viewer->id]);

    $forward = fn (User $user, Event $event) => $this->actingAs($user)->get("/events/{$event->id}")->viewData('page')['props']['forward'];

    expect($forward($host, $event))->toBe(['can' => false, 'by_button' => false, 'by_answer' => false, 'withheld' => false])
        ->and($forward($viewer, $private))->toBe(['can' => false, 'by_button' => false, 'by_answer' => false, 'withheld' => false])
        ->and($forward($viewer, $event))->toBe(['can' => true, 'by_button' => false, 'by_answer' => false, 'withheld' => false]);

    $viewer->forwardedEvents()->attach($event->id);
    expect($forward($viewer, $event))->toBe(['can' => true, 'by_button' => true, 'by_answer' => false, 'withheld' => false]);

    $viewer->forwardedEvents()->detach($event->id);
    $answer = EventAttendee::factory()->attending()->visibility(AttendanceVisibility::Friends)->create(['event_id' => $event->id, 'user_id' => $viewer->id, 'source' => AttendeeSource::Follower]);
    expect($forward($viewer, $event))->toBe(['can' => true, 'by_button' => false, 'by_answer' => true, 'withheld' => false]);

    $answer->update(['attendance_visibility' => AttendanceVisibility::None]);
    expect($forward($viewer, $event)['by_answer'])->toBeFalse();

    $answer->update(['attendance_visibility' => AttendanceVisibility::Everyone, 'status' => AttendanceStatus::NoResponse]);
    expect($forward($viewer, $event)['by_answer'])->toBeFalse();
});

test('a forward is taken back while the answer stands, and given again', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $event = Event::factory()->public()->create();
    $answer = EventAttendee::factory()->attending()->visibility(AttendanceVisibility::Friends)->create(['event_id' => $event->id, 'user_id' => $viewer->id, 'source' => AttendeeSource::Follower]);
    $viewer->forwardedEvents()->attach($event->id);

    $forward = fn () => $this->actingAs($viewer)->get("/events/{$event->id}")->viewData('page')['props']['forward'];
    $forwarders = fn () => $this->actingAs($friend)->getJson("/events/{$event->id}/forwarders")->json('people.*.id');

    expect($forwarders())->toBe([$viewer->id]);

    $this->actingAs($viewer)->delete("/events/{$event->id}/forward")->assertRedirect();

    expect($forward())->toBe(['can' => true, 'by_button' => false, 'by_answer' => false, 'withheld' => true])
        ->and($forwarders())->toBe([])
        ->and(EventAttendee::query()->forwarding()->where('event_id', $event->id)->count())->toBe(0)
        ->and($answer->fresh())->status->toBe(AttendanceStatus::Attending)->attendance_visibility->toBe(AttendanceVisibility::Friends);

    // Another answer does not bring the forward back by itself.
    $this->actingAs($viewer)->put("/events/{$event->id}/attendance", ['status' => 'interested', 'attendance_visibility' => 'everyone'])->assertRedirect();

    expect($forward()['by_answer'])->toBeFalse()->and($forwarders())->toBe([]);

    $this->actingAs($viewer)->put("/events/{$event->id}/forward")->assertRedirect();

    expect($forward())->toBe(['can' => true, 'by_button' => true, 'by_answer' => true, 'withheld' => false])
        ->and($forwarders())->toBe([$viewer->id]);
});

test('taking a forward back without an answer leaves nothing behind', function () {
    $viewer = User::factory()->create();
    $event = Event::factory()->public()->create();
    $viewer->forwardedEvents()->attach($event->id);

    $this->actingAs($viewer)->delete("/events/{$event->id}/forward")->assertRedirect();

    $this->assertDatabaseCount('event_forwards', 0);
    $this->assertDatabaseCount('event_attendees', 0);
});

test('the forwarders are the viewer’s friends who forward it, by button or shown answer, names only', function () {
    $viewer = User::factory()->create();
    $byButton = User::factory()->create(['name' => 'Bjørn']);
    $byAnswer = User::factory()->create(['name' => 'Anna']);
    $hidden = User::factory()->create(['name' => 'Hidden']);
    $notFriend = User::factory()->create(['name' => 'Stranger']);
    foreach ([$byButton, $byAnswer, $hidden] as $friend) {
        Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    }

    $event = Event::factory()->public()->create();
    $byButton->forwardedEvents()->attach($event->id);
    $notFriend->forwardedEvents()->attach($event->id);
    EventAttendee::factory()->visibility(AttendanceVisibility::Friends)->create(['event_id' => $event->id, 'user_id' => $byAnswer->id, 'status' => AttendanceStatus::Interested, 'source' => AttendeeSource::Follower]);
    EventAttendee::factory()->attending()->visibility(AttendanceVisibility::None)->create(['event_id' => $event->id, 'user_id' => $hidden->id, 'source' => AttendeeSource::Follower]);

    $response = $this->actingAs($viewer)->getJson("/events/{$event->id}/forwarders")->assertOk();

    expect(collect($response->json('people'))->pluck('name')->all())->toBe(['Anna', 'Bjørn'])
        ->and(array_keys($response->json('people.0')))->toBe(['id', 'name', 'username', 'avatar_url'])
        ->and(array_keys($response->json()))->toBe(['people']);
});

test('the forwarders of an event the viewer may not see stay hidden', function () {
    $viewer = User::factory()->create();
    $private = Event::factory()->create();
    $deleted = Event::factory()->public()->create(['is_deleted' => true]);

    $this->actingAs($viewer)->getJson("/events/{$private->id}/forwarders")->assertForbidden();
    $this->actingAs($viewer)->getJson("/events/{$deleted->id}/forwarders")->assertNotFound();
});

/**
 * The ids of the events in someone's list, as the page gets them.
 *
 * @return array<int, int>
 */
function forwardListIds(User $viewer): array
{
    return collect(test()->actingAs($viewer)->get('/')->viewData('page')['props']['events'])->pluck('id')->all();
}

test('a friend’s forward puts a public event in the list by default, with its forwarded line', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $event = Event::factory()->public()->create(['starts_at' => now()->addDay()]);
    $friend->forwardedEvents()->attach($event->id);

    $this->actingAs($viewer)->get('/')
        ->assertInertia(fn ($page) => $page
            ->has('events', 1)
            ->where('events.0.id', $event->id)
            ->where('events.0.forwarded_by_count', 1));
});

test('a private event never travels through a forward, not even an answer friends may see', function (bool $openToAll) {
    config(['events.public_open_to_all' => $openToAll]);
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $private = Event::factory()->create(['starts_at' => now()->addDay()]);
    EventAttendee::factory()->attending()->visibility(AttendanceVisibility::Everyone)->create(['event_id' => $private->id, 'user_id' => $friend->id]);

    expect(forwardListIds($viewer))->toBe([])
        ->and($private->fresh()->isVisibleTo($viewer))->toBeFalse();
    $this->actingAs($viewer)->get("/events/{$private->id}")->assertForbidden();
})->with(['switch on' => true, 'switch off' => false]);

test('a forwarded event from a muted host stays out of the list, and an answer still wins', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    $host = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    ContactTagPreference::factory()->create(['user_id' => $viewer->id, 'contact_user_id' => $host->id, 'tag_id' => null]);
    $muted = Event::factory()->public()->create(['user_id' => $host->id, 'starts_at' => now()->addDay()]);
    $answered = Event::factory()->public()->create(['user_id' => $host->id, 'starts_at' => now()->addDays(2)]);
    EventAttendee::factory()->attending()->create(['event_id' => $answered->id, 'user_id' => $viewer->id, 'source' => AttendeeSource::Follower]);
    $friend->forwardedEvents()->attach([$muted->id, $answered->id]);

    expect(forwardListIds($viewer))->toBe([$answered->id]);
});

test('with the switch off, a friend’s forward opens the event, it may be forwarded on, and the next friend sees it', function () {
    config(['events.public_open_to_all' => false]);
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    $viewersFriend = User::factory()->create();
    $host = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $friend->id, 'addressee_id' => $host->id]);
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $viewersFriend->id]);
    $event = Event::factory()->public()->create(['user_id' => $host->id, 'starts_at' => now()->addDay()]);

    // Not yet forwarded: closed to the viewer and their friend.
    $this->actingAs($viewer)->get("/events/{$event->id}")->assertForbidden();
    $this->actingAs($viewer)->put("/events/{$event->id}/forward")->assertForbidden();

    // The host's friend forwards it: the viewer may open it and pass it on.
    $this->actingAs($friend)->put("/events/{$event->id}/forward")->assertRedirect();
    $this->actingAs($viewer)->get("/events/{$event->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('forward.can', true));
    expect(forwardListIds($viewer))->toBe([$event->id]);
    $this->actingAs($viewersFriend)->get("/events/{$event->id}")->assertForbidden();

    $this->actingAs($viewer)->put("/events/{$event->id}/forward")->assertRedirect();

    $this->actingAs($viewersFriend)->get("/events/{$event->id}")->assertOk();
    expect(forwardListIds($viewersFriend))->toBe([$event->id]);
});

test('with the switch off, a stranger’s public event nobody forwards to the viewer stays closed', function () {
    config(['events.public_open_to_all' => false]);
    $viewer = User::factory()->create();
    $followed = User::factory()->create();
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);
    $event = Event::factory()->public()->create(['starts_at' => now()->addDay()]);
    // A forward by someone who is not the viewer's friend does not count.
    $followed->forwardedEvents()->attach($event->id);

    $this->actingAs($viewer)->get("/events/{$event->id}")->assertForbidden();
    expect(forwardListIds($viewer))->toBe([]);
});

test('with friends’ forwards switched off, they leave the list and the calendar, still open, and the forwarded filter still finds them', function () {
    config(['events.public_open_to_all' => false]);
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    $viewersFriend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $viewersFriend->id]);
    $forwarded = Event::factory()->public()->create(['starts_at' => now()->addDay()]);
    $friendsOwn = Event::factory()->public()->create(['user_id' => $friend->id, 'starts_at' => now()->addDays(2)]);
    $friend->forwardedEvents()->attach($forwarded->id);

    $this->actingAs($viewer)->from('/settings/events')
        ->put('/events/all/preferences', ['forwards_in_list' => false])
        ->assertRedirect('/settings/events');
    $viewer->refresh();

    expect(forwardListIds($viewer))->toBe([$friendsOwn->id]);
    $this->actingAs($viewer)->get('/events/calendar?date='.now()->addDay()->toDateString())
        ->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$friendsOwn->id]));
    $this->actingAs($viewer)->get('/?owner_filter[]=forwarded')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $forwarded->id));

    // Still connected: it opens, may be forwarded on, and is in the
    // everyone list.
    $this->actingAs($viewer)->get("/events/{$forwarded->id}")->assertOk()
        ->assertInertia(fn ($page) => $page->where('forward.can', true));
    $this->actingAs($viewer)->put("/events/{$forwarded->id}/forward")->assertRedirect();
    $this->actingAs($viewersFriend)->get("/events/{$forwarded->id}")->assertOk();
    $this->actingAs($viewer)->get('/events/all')
        ->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->pluck('id')->sort()->values()->all() === collect([$forwarded->id, $friendsOwn->id])->sort()->values()->all()));

    // And back on.
    $this->actingAs($viewer)->put('/events/all/preferences', ['forwards_in_list' => true]);
    $viewer->refresh();
    expect(forwardListIds($viewer))->toBe([$forwarded->id, $friendsOwn->id]);
});
