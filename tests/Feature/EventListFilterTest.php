<?php

use App\Enums\AttendanceStatus;
use App\Enums\AttendeeSource;
use App\Models\ContactTagPreference;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\EventImage;
use App\Models\Follow;
use App\Models\Friendship;
use App\Models\Organizer;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Carbon;

test('the list includes events the viewer is invited to and public events from people they follow', function () {
    $viewer = User::factory()->create();
    $inviter = User::factory()->create();
    $followed = User::factory()->create();
    $stranger = User::factory()->create();

    $invitedEvent = Event::factory()->create(['user_id' => $inviter->id, 'name' => 'Invited Event', 'starts_at' => now()->addDay()]);
    EventAttendee::factory()->create(['event_id' => $invitedEvent->id, 'user_id' => $viewer->id, 'source' => AttendeeSource::Invited]);

    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);
    $publicEvent = Event::factory()->public()->create(['user_id' => $followed->id, 'name' => 'Followed Public Event', 'starts_at' => now()->addDays(2)]);

    Event::factory()->create(['user_id' => $stranger->id, 'name' => 'Unrelated Private Event']);
    Event::factory()->create(['user_id' => $followed->id, 'name' => 'Followed Private Event']);

    $response = $this->actingAs($viewer)->get('/events');

    $response->assertInertia(fn ($page) => $page
        ->component('events/Index')
        ->has('events', 2)
        ->where('events.0.name', 'Invited Event')
        ->where('events.1.name', 'Followed Public Event'));
});

test('the list includes events the viewer owns even without an attendee record', function () {
    $owner = User::factory()->create();

    $event = Event::factory()->create(['user_id' => $owner->id, 'name' => 'My Own Event']);

    $response = $this->actingAs($owner)->get('/events');

    $response->assertInertia(fn ($page) => $page
        ->has('events', 1)
        ->where('events.0.name', 'My Own Event')
        ->where('events.0.my_status', null));
});

test('an explicit invitation always shows regardless of the contact tag preference', function () {
    $viewer = User::factory()->create();
    $inviter = User::factory()->create();
    $musicTag = Tag::factory()->create(['name' => 'music']);
    $sportsTag = Tag::factory()->create(['name' => 'sports']);

    ContactTagPreference::factory()->create([
        'user_id' => $viewer->id,
        'contact_user_id' => $inviter->id,
        'tag_id' => $musicTag->id,
    ]);

    $event = Event::factory()->create(['user_id' => $inviter->id]);
    $event->tags()->attach($sportsTag);
    EventAttendee::factory()->create(['event_id' => $event->id, 'user_id' => $viewer->id]);

    $response = $this->actingAs($viewer)->get('/events');

    $response->assertInertia(fn ($page) => $page->has('events', 1));
});

test('a followed users public events are hidden when the viewer muted that tag for them', function () {
    $viewer = User::factory()->create();
    $followed = User::factory()->create();
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);

    $musicTag = Tag::factory()->create(['name' => 'music']);
    $sportsTag = Tag::factory()->create(['name' => 'sports']);
    ContactTagPreference::factory()->create([
        'user_id' => $viewer->id,
        'contact_user_id' => $followed->id,
        'tag_id' => $musicTag->id,
    ]);

    $musicEvent = Event::factory()->public()->create(['user_id' => $followed->id, 'name' => 'Music Night']);
    $musicEvent->tags()->attach($musicTag);

    $sportsEvent = Event::factory()->public()->create(['user_id' => $followed->id, 'name' => 'Sports Night']);
    $sportsEvent->tags()->attach($sportsTag);

    $response = $this->actingAs($viewer)->get('/events');

    $response->assertInertia(fn ($page) => $page
        ->has('events', 1)
        ->where('events.0.name', 'Sports Night'));
});

test('a fully muted followed users public events never show, tagged or not', function () {
    $viewer = User::factory()->create();
    $followed = User::factory()->create();
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);

    ContactTagPreference::factory()->create([
        'user_id' => $viewer->id,
        'contact_user_id' => $followed->id,
        'tag_id' => null,
    ]);

    $sportsTag = Tag::factory()->create(['name' => 'sports']);
    $taggedEvent = Event::factory()->public()->create(['user_id' => $followed->id, 'name' => 'Sports Night']);
    $taggedEvent->tags()->attach($sportsTag);

    Event::factory()->public()->create(['user_id' => $followed->id, 'name' => 'Untagged Meetup']);

    $response = $this->actingAs($viewer)->get('/events');

    $response->assertInertia(fn ($page) => $page->has('events', 0));
});

test('the owner filter narrows the list to friends, followed contacts, or a specific person', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    $followed = User::factory()->create();

    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);

    $friendEvent = Event::factory()->create(['user_id' => $friend->id]);
    EventAttendee::factory()->create(['event_id' => $friendEvent->id, 'user_id' => $viewer->id]);

    $followedEvent = Event::factory()->public()->create(['user_id' => $followed->id]);

    $this->actingAs($viewer)->get('/events?owner_filter[]=friends')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $friendEvent->id));

    $this->actingAs($viewer)->get('/events?owner_filter[]=following')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $followedEvent->id));

    $this->actingAs($viewer)->get('/events?owner_filter[]=friends&owner_filter[]=following')
        ->assertInertia(fn ($page) => $page->has('events', 2));

    $this->actingAs($viewer)->get('/events?owner_filter[]='.$friend->id)
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $friendEvent->id));
});

test('the organizers token narrows to events of organizers the viewer follows, alone or added to the others', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    $spokesperson = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);

    $followedOrganizer = Organizer::factory()->withSpokesperson($spokesperson)->create();
    $followedOrganizer->followers()->attach($viewer->id);
    $otherOrganizer = Organizer::factory()->withSpokesperson($spokesperson)->create();

    $organizerEvent = Event::factory()->public()->create(['user_id' => $spokesperson->id, 'organizer_id' => $followedOrganizer->id, 'starts_at' => now()->addDay()]);
    $friendEvent = Event::factory()->public()->create(['user_id' => $friend->id, 'starts_at' => now()->addDays(2)]);
    $otherEvent = Event::factory()->create(['user_id' => $spokesperson->id, 'organizer_id' => $otherOrganizer->id, 'starts_at' => now()->addDays(3)]);
    EventAttendee::factory()->create(['event_id' => $otherEvent->id, 'user_id' => $viewer->id]);

    $this->actingAs($viewer)->get('/events?owner_filter[]=organizers')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $organizerEvent->id));

    $this->actingAs($viewer)->get('/events?owner_filter[]=organizers&owner_filter[]=friends')
        ->assertInertia(fn ($page) => $page->has('events', 2)
            ->where('events.0.id', $organizerEvent->id)
            ->where('events.1.id', $friendEvent->id));

    $this->actingAs($viewer)->get('/events?owner_filter[]=friends')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $friendEvent->id));
});

test('an owner filter of only unknown values shows nothing, as before', function () {
    $viewer = User::factory()->create();
    Event::factory()->create(['user_id' => $viewer->id]);

    $this->actingAs($viewer)->get('/events?owner_filter[]=nonsense')
        ->assertInertia(fn ($page) => $page->has('events', 0));
});

test('the list reports the cover image and attendance counts for each event', function () {
    $owner = User::factory()->create();
    $attending = User::factory()->create();
    $interested = User::factory()->create();

    $eventWithImage = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Has A Photo', 'starts_at' => now()->addDay()]);
    $cover = EventImage::factory()->create(['event_id' => $eventWithImage->id, 'path' => 'events/cover.jpg', 'position' => 0]);
    EventAttendee::factory()->attending()->create(['event_id' => $eventWithImage->id, 'user_id' => $attending->id]);
    EventAttendee::factory()->create(['event_id' => $eventWithImage->id, 'user_id' => $interested->id, 'status' => AttendanceStatus::Interested]);

    $eventWithoutImage = Event::factory()->create(['user_id' => $owner->id, 'name' => 'No Photo Yet', 'starts_at' => now()->addDays(2)]);

    $response = $this->actingAs($owner)->get('/events');

    $response->assertInertia(fn ($page) => $page
        ->has('events', 2)
        ->where('events.0.cover.url', route('events.images.show', [$eventWithImage, $cover, 'cover.jpg']))
        ->where('events.0.attending_count', 1)
        ->where('events.0.interested_count', 1)
        ->where('events.1.cover', null)
        ->where('events.1.attending_count', 0)
        ->where('events.1.interested_count', 0));
});

test('near_lat and near_lng sort events nearest-first and push events without coordinates to the end', function () {
    $owner = User::factory()->create();

    // Oslo, roughly 470km from the viewer's point below.
    $near = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Near Event', 'latitude' => 59.9139, 'longitude' => 10.7522, 'starts_at' => now()->addDay()]);
    // Bergen, further away.
    $far = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Far Event', 'latitude' => 60.3913, 'longitude' => 5.3221, 'starts_at' => now()->addDays(2)]);
    $noLocation = Event::factory()->create(['user_id' => $owner->id, 'name' => 'No Location Event', 'latitude' => null, 'longitude' => null, 'starts_at' => now()->addDays(3)]);

    // Trondheim as the viewer's reference point — closer to Oslo than Bergen.
    $response = $this->actingAs($owner)->get('/events?near_lat=63.4305&near_lng=10.3951');

    $response->assertInertia(fn ($page) => $page
        ->has('events', 3)
        ->where('events.0.id', $near->id)
        ->where('events.1.id', $far->id)
        ->where('events.2.id', $noLocation->id)
        ->where('events.2.distance_km', null)
        ->where('events.0.distance_km', fn ($km) => $km > 0));
});

test('within_km keeps events inside the radius of the near point and drops those outside or without a place', function () {
    $owner = User::factory()->create();

    // From the centre of Oslo: Sandvika is about 14 km away, Drammen about
    // 37 km, Bergen over 300.
    $centre = Event::factory()->create(['user_id' => $owner->id, 'latitude' => 59.9133, 'longitude' => 10.7389, 'starts_at' => now()->addDay()]);
    $sandvika = Event::factory()->create(['user_id' => $owner->id, 'latitude' => 59.8890, 'longitude' => 10.5236, 'starts_at' => now()->addDays(2)]);
    $drammen = Event::factory()->create(['user_id' => $owner->id, 'latitude' => 59.7439, 'longitude' => 10.2045, 'starts_at' => now()->addDays(3)]);
    Event::factory()->create(['user_id' => $owner->id, 'latitude' => 60.3913, 'longitude' => 5.3221, 'starts_at' => now()->addDays(4)]);
    $nowhere = Event::factory()->create(['user_id' => $owner->id, 'latitude' => null, 'longitude' => null, 'starts_at' => now()->addDays(5)]);

    $ids = fn (string $query) => collect($this->actingAs($owner)->get('/events?near_lat=59.9139&near_lng=10.7522'.$query)
        ->viewData('page')['props']['events'])->pluck('id')->all();

    expect($ids('&within_km=5'))->toBe([$centre->id])
        ->and($ids('&within_km=25'))->toBe([$centre->id, $sandvika->id])
        ->and($ids('&within_km=50'))->toBe([$centre->id, $sandvika->id, $drammen->id])
        ->and($ids(''))->toHaveCount(5)
        ->and($ids(''))->toContain($nowhere->id);

    $this->actingAs($owner)->get('/events?near_lat=59.9139&near_lng=10.7522&within_km=25')
        ->assertInertia(fn ($page) => $page->where('filters.within_km', 25));
});

test('within_km is ignored without a near point, and for a radius the filter does not offer', function () {
    $owner = User::factory()->create();
    Event::factory()->create(['user_id' => $owner->id, 'latitude' => 60.3913, 'longitude' => 5.3221, 'starts_at' => now()->addDay()]);
    Event::factory()->create(['user_id' => $owner->id, 'latitude' => null, 'longitude' => null, 'starts_at' => now()->addDays(2)]);

    $this->actingAs($owner)->get('/events?within_km=5')
        ->assertInertia(fn ($page) => $page->has('events', 2)->where('filters.within_km', null));

    $this->actingAs($owner)->get('/events?near_lat=59.9139&near_lng=10.7522&within_km=7')
        ->assertInertia(fn ($page) => $page->has('events', 2)->where('filters.within_km', null));
});

test('by default only events starting today or later are shown', function () {
    $owner = User::factory()->create();

    $pastEvent = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Yesterday Event', 'starts_at' => now()->subDay()]);
    $todayEvent = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Today Event', 'starts_at' => now()]);
    $futureEvent = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Future Event', 'starts_at' => now()->addWeek()]);

    $response = $this->actingAs($owner)->get('/events');

    $response->assertInertia(fn ($page) => $page
        ->has('events', 2)
        ->where('events.0.id', $todayEvent->id)
        ->where('events.1.id', $futureEvent->id));

    expect($pastEvent)->not->toBeNull();
});

test('the list keeps an event that is still running', function () {
    $owner = User::factory()->create();

    $running = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Cabin Weekend', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    Event::factory()->create(['user_id' => $owner->id, 'name' => 'Over', 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addHours(3)]);

    $this->actingAs($owner)->get('/events')
        ->assertInertia(fn ($page) => $page
            ->has('events', 1)
            ->where('events.0.id', $running->id));
});

test('date filters count days in the display time zone', function () {
    Carbon::setTestNow('2026-09-18 12:00:00');
    $owner = User::factory()->create();

    // 23:30 on Saturday 19 September in Oslo (UTC+2).
    $saturday = Event::factory()->create(['user_id' => $owner->id, 'starts_at' => '2026-09-19 21:30:00']);
    // 00:30 on Sunday 20 September in Oslo, still the 19th in UTC.
    $sunday = Event::factory()->create(['user_id' => $owner->id, 'starts_at' => '2026-09-19 22:30:00']);

    $this->actingAs($owner)->get('/events?start_date=2026-09-19&end_date=2026-09-19')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $saturday->id));

    $this->actingAs($owner)->get('/events?start_date=2026-09-20&end_date=2026-09-20')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $sunday->id));
});

test('an explicit empty start_date removes the default today lower bound', function () {
    $owner = User::factory()->create();

    $pastEvent = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Yesterday Event', 'starts_at' => now()->subDay()]);
    Event::factory()->create(['user_id' => $owner->id, 'name' => 'Future Event', 'starts_at' => now()->addWeek()]);

    $response = $this->actingAs($owner)->get('/events?start_date=');

    $response->assertInertia(fn ($page) => $page
        ->has('events', 2)
        ->where('events.0.id', $pastEvent->id));
});

test('start_date and end_date narrow the list to a date range', function () {
    $owner = User::factory()->create();

    Event::factory()->create(['user_id' => $owner->id, 'name' => 'Too Early', 'starts_at' => now()->addDay()]);
    $inRange = Event::factory()->create(['user_id' => $owner->id, 'name' => 'In Range', 'starts_at' => now()->addDays(5)]);
    Event::factory()->create(['user_id' => $owner->id, 'name' => 'Too Late', 'starts_at' => now()->addDays(10)]);

    $start = now()->addDays(3)->toDateString();
    $end = now()->addDays(7)->toDateString();

    $response = $this->actingAs($owner)->get("/events?start_date={$start}&end_date={$end}");

    $response->assertInertia(fn ($page) => $page
        ->has('events', 1)
        ->where('events.0.id', $inRange->id));
});

test('an out-of-range near_lat or near_lng is ignored rather than erroring', function () {
    $owner = User::factory()->create();
    Event::factory()->create(['user_id' => $owner->id, 'name' => 'Some Event']);

    $response = $this->actingAs($owner)->get('/events?near_lat=999&near_lng=10');

    $response->assertOk()->assertInertia(fn ($page) => $page
        ->has('events', 1)
        ->where('events.0.distance_km', null));
});

test('the list is paginated thirty events a page, ordered by start time', function () {
    $owner = User::factory()->create();

    foreach (range(1, 31) as $day) {
        Event::factory()->create(['user_id' => $owner->id, 'name' => "Day {$day}", 'starts_at' => now()->addDays($day)]);
    }

    $this->actingAs($owner)->get('/events')
        ->assertInertia(fn ($page) => $page
            ->has('events', 30)
            ->where('events.0.name', 'Day 1')
            ->where('pagination.current_page', 1)
            ->where('pagination.last_page', 2)
            ->where('pagination.total', 31)
            ->where('pagination.previous_url', null)
            ->where('pagination.next_url', fn ($url) => str_contains($url, 'page=2')));

    $this->actingAs($owner)->get('/events?page=2')
        ->assertInertia(fn ($page) => $page
            ->has('events', 1)
            ->where('events.0.name', 'Day 31')
            ->where('pagination.next_url', null));
});

test('filters and the page number travel together in the pager links', function () {
    $owner = User::factory()->create();
    $music = Tag::factory()->create(['name' => 'music']);

    foreach (range(1, 31) as $day) {
        $event = Event::factory()->create(['user_id' => $owner->id, 'starts_at' => now()->addDays($day)]);
        $event->tags()->attach($music);
    }

    $this->actingAs($owner)->get('/events?tags[]=music')
        ->assertInertia(fn ($page) => $page
            ->has('events', 30)
            ->where('pagination.next_url', fn ($url) => str_contains($url, 'tags%5B0%5D=music') && str_contains($url, 'page=2')));
});

test('a malformed date filter is ignored rather than erroring', function () {
    $owner = User::factory()->create();
    Event::factory()->create(['user_id' => $owner->id, 'starts_at' => now()->addDay()]);

    $this->actingAs($owner)->get('/events?start_date=not-a-date&end_date=2026-13-99x')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('filters.end_date', ''));
});
