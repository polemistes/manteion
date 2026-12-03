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

    expect($forward($host, $event))->toBe(['can' => false, 'by_button' => false, 'by_answer' => false])
        ->and($forward($viewer, $private))->toBe(['can' => false, 'by_button' => false, 'by_answer' => false])
        ->and($forward($viewer, $event))->toBe(['can' => true, 'by_button' => false, 'by_answer' => false]);

    $viewer->forwardedEvents()->attach($event->id);
    expect($forward($viewer, $event))->toBe(['can' => true, 'by_button' => true, 'by_answer' => false]);

    $viewer->forwardedEvents()->detach($event->id);
    $answer = EventAttendee::factory()->attending()->visibility(AttendanceVisibility::Friends)->create(['event_id' => $event->id, 'user_id' => $viewer->id, 'source' => AttendeeSource::Follower]);
    expect($forward($viewer, $event))->toBe(['can' => true, 'by_button' => false, 'by_answer' => true]);

    $answer->update(['attendance_visibility' => AttendanceVisibility::None]);
    expect($forward($viewer, $event)['by_answer'])->toBeFalse();

    $answer->update(['attendance_visibility' => AttendanceVisibility::Everyone, 'status' => AttendanceStatus::NoResponse]);
    expect($forward($viewer, $event)['by_answer'])->toBeFalse();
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
