<?php

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceVisibility;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Friendship;
use App\Models\User;

/**
 * A public event with five answers: Ann going for everyone, Bo going for
 * friends, Cy going for nobody but the host, Di maybe for everyone, and
 * Ed invited without an answer.
 *
 * @return array{event: Event, host: User, ann: User, bo: User, cy: User, di: User, ed: User}
 */
function guestListEvent(): array
{
    $host = User::factory()->create(['name' => 'Host']);
    $event = Event::factory()->public()->create(['user_id' => $host->id]);
    $people = ['event' => $event, 'host' => $host];

    foreach ([
        'ann' => [AttendanceStatus::Attending, AttendanceVisibility::Everyone],
        'bo' => [AttendanceStatus::Attending, AttendanceVisibility::Friends],
        'cy' => [AttendanceStatus::Attending, AttendanceVisibility::None],
        'di' => [AttendanceStatus::Interested, AttendanceVisibility::Everyone],
        'ed' => [AttendanceStatus::NoResponse, AttendanceVisibility::Everyone],
    ] as $key => [$status, $visibility]) {
        $people[$key] = User::factory()->create(['name' => ucfirst($key)]);
        EventAttendee::factory()->create([
            'event_id' => $event->id,
            'user_id' => $people[$key]->id,
            'status' => $status,
            'attendance_visibility' => $visibility,
        ]);
    }

    return $people;
}

function guestNames(array $list): array
{
    return array_column($list['people'], 'name');
}

test('the host sees everyone who answered, and nobody is left out', function () {
    ['event' => $event, 'host' => $host] = guestListEvent();

    $response = $this->actingAs($host)->getJson("/events/{$event->id}/guests")->assertOk();

    expect(guestNames($response->json('going')))->toBe(['Ann', 'Bo', 'Cy'])
        ->and($response->json('going.more'))->toBe(0)
        ->and(guestNames($response->json('maybe')))->toBe(['Di'])
        ->and($response->json('maybe.more'))->toBe(0)
        ->and($response->json('host_id'))->toBe($host->id);
});

test('a friend of someone answering for friends sees them; the hidden answer is only counted', function () {
    ['event' => $event, 'bo' => $bo] = guestListEvent();
    $viewer = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $bo->id]);

    $response = $this->actingAs($viewer)->getJson("/events/{$event->id}/guests")->assertOk();

    expect(guestNames($response->json('going')))->toBe(['Ann', 'Bo'])
        ->and($response->json('going.more'))->toBe(1)
        ->and(guestNames($response->json('maybe')))->toBe(['Di'])
        ->and($response->json('maybe.more'))->toBe(0);
});

test('a stranger sees only answers shown to everyone, and how many more there are', function () {
    ['event' => $event] = guestListEvent();

    $response = $this->actingAs(User::factory()->create())->getJson("/events/{$event->id}/guests")->assertOk();

    expect(guestNames($response->json('going')))->toBe(['Ann'])
        ->and($response->json('going.more'))->toBe(2);
});

test('someone who hid their answer still sees themselves, and nothing says why others are left out', function () {
    ['event' => $event, 'cy' => $cy] = guestListEvent();

    $response = $this->actingAs($cy)->getJson("/events/{$event->id}/guests")->assertOk();

    expect(guestNames($response->json('going')))->toBe(['Ann', 'Cy'])
        ->and($response->json('going.more'))->toBe(1)
        ->and(array_keys($response->json('going.people.0')))->toBe(['id', 'name', 'username', 'avatar_url']);
});

test('the host is listed first when they answered', function () {
    ['event' => $event, 'host' => $host] = guestListEvent();
    EventAttendee::factory()->attending()->create(['event_id' => $event->id, 'user_id' => $host->id]);

    $response = $this->actingAs(User::factory()->create())->getJson("/events/{$event->id}/guests")->assertOk();

    expect(guestNames($response->json('going')))->toBe(['Host', 'Ann']);
});

test('the guest list is refused for an event the user may not see, and gone with a deleted event', function () {
    $private = Event::factory()->create();
    $deleted = Event::factory()->public()->create(['is_deleted' => true]);
    $viewer = User::factory()->create();

    $this->actingAs($viewer)->getJson("/events/{$private->id}/guests")->assertForbidden();
    $this->actingAs($viewer)->getJson("/events/{$deleted->id}/guests")->assertNotFound();
});
