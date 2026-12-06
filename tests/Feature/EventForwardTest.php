<?php

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceVisibility;
use App\Enums\AttendeeSource;
use App\Events\BadgesUpdated;
use App\Events\EventActivity;
use App\Models\Event;
use App\Models\EventAttendee;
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
