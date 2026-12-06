<?php

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceVisibility;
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
use Illuminate\Support\Facades\DB;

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

    $response = $this->actingAs($viewer)->get('/');

    $response->assertInertia(fn ($page) => $page
        ->component('events/Index')
        ->has('events', 2)
        ->where('events.0.name', 'Invited Event')
        ->where('events.1.name', 'Followed Public Event'));
});

test('the list includes events the viewer owns even without an attendee record', function () {
    $owner = User::factory()->create();

    $event = Event::factory()->create(['user_id' => $owner->id, 'name' => 'My Own Event']);

    $response = $this->actingAs($owner)->get('/');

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

    $response = $this->actingAs($viewer)->get('/');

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

    $response = $this->actingAs($viewer)->get('/');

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

    $response = $this->actingAs($viewer)->get('/');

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

    $this->actingAs($viewer)->get('/?owner_filter[]=friends')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $friendEvent->id));

    $this->actingAs($viewer)->get('/?owner_filter[]=following')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $followedEvent->id));

    $this->actingAs($viewer)->get('/?owner_filter[]=friends&owner_filter[]=following')
        ->assertInertia(fn ($page) => $page->has('events', 2));

    $this->actingAs($viewer)->get('/?owner_filter[]='.$friend->id)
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

    $this->actingAs($viewer)->get('/?owner_filter[]=organizers')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $organizerEvent->id));

    $this->actingAs($viewer)->get('/?owner_filter[]=organizers&owner_filter[]=friends')
        ->assertInertia(fn ($page) => $page->has('events', 2)
            ->where('events.0.id', $organizerEvent->id)
            ->where('events.1.id', $friendEvent->id));

    $this->actingAs($viewer)->get('/?owner_filter[]=friends')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $friendEvent->id));
});

test('the followed token narrows to events hosted by people or organizers the viewer follows', function () {
    $viewer = User::factory()->create();
    $followed = User::factory()->create();
    $friend = User::factory()->create();
    $spokesperson = User::factory()->create();
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $organizer = Organizer::factory()->withSpokesperson($spokesperson)->create();
    $organizer->followers()->attach($viewer->id);

    $organizerEvent = Event::factory()->public()->create(['user_id' => $spokesperson->id, 'organizer_id' => $organizer->id, 'starts_at' => now()->addDay()]);
    $followedEvent = Event::factory()->public()->create(['user_id' => $followed->id, 'starts_at' => now()->addDays(2)]);
    Event::factory()->public()->create(['user_id' => $friend->id, 'starts_at' => now()->addDays(3)]);

    $this->actingAs($viewer)->get('/?owner_filter[]=followed')
        ->assertInertia(fn ($page) => $page->has('events', 2)
            ->where('events.0.id', $organizerEvent->id)
            ->where('events.1.id', $followedEvent->id)
            ->missing('friends')
            ->missing('following'));
});

test('an owner filter of only unknown values shows nothing, as before', function () {
    $viewer = User::factory()->create();
    Event::factory()->create(['user_id' => $viewer->id]);

    $this->actingAs($viewer)->get('/?owner_filter[]=nonsense')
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

    $response = $this->actingAs($owner)->get('/');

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
    $response = $this->actingAs($owner)->get('/?near_lat=63.4305&near_lng=10.3951');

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

    $ids = fn (string $query) => collect($this->actingAs($owner)->get('/?near_lat=59.9139&near_lng=10.7522'.$query)
        ->viewData('page')['props']['events'])->pluck('id')->all();

    expect($ids('&within_km=5'))->toBe([$centre->id])
        ->and($ids('&within_km=25'))->toBe([$centre->id, $sandvika->id])
        ->and($ids('&within_km=50'))->toBe([$centre->id, $sandvika->id, $drammen->id])
        ->and($ids(''))->toHaveCount(5)
        ->and($ids(''))->toContain($nowhere->id);

    $this->actingAs($owner)->get('/?near_lat=59.9139&near_lng=10.7522&within_km=25')
        ->assertInertia(fn ($page) => $page->where('filters.within_km', 25));
});

test('within_km is ignored without a near point, and for a radius the filter does not offer', function () {
    $owner = User::factory()->create();
    Event::factory()->create(['user_id' => $owner->id, 'latitude' => 60.3913, 'longitude' => 5.3221, 'starts_at' => now()->addDay()]);
    Event::factory()->create(['user_id' => $owner->id, 'latitude' => null, 'longitude' => null, 'starts_at' => now()->addDays(2)]);

    $this->actingAs($owner)->get('/?within_km=5')
        ->assertInertia(fn ($page) => $page->has('events', 2)->where('filters.within_km', null));

    $this->actingAs($owner)->get('/?near_lat=59.9139&near_lng=10.7522&within_km=7')
        ->assertInertia(fn ($page) => $page->has('events', 2)->where('filters.within_km', null));
});

test('by default only events starting today or later are shown', function () {
    $owner = User::factory()->create();

    $pastEvent = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Yesterday Event', 'starts_at' => now()->subDay()]);
    $todayEvent = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Today Event', 'starts_at' => now()]);
    $futureEvent = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Future Event', 'starts_at' => now()->addWeek()]);

    $response = $this->actingAs($owner)->get('/');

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

    $this->actingAs($owner)->get('/')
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

    $this->actingAs($owner)->get('/?start_date=2026-09-19&end_date=2026-09-19')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $saturday->id));

    $this->actingAs($owner)->get('/?start_date=2026-09-20&end_date=2026-09-20')
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.id', $sunday->id));
});

test('an explicit empty start_date removes the default today lower bound', function () {
    $owner = User::factory()->create();

    $pastEvent = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Yesterday Event', 'starts_at' => now()->subDay()]);
    Event::factory()->create(['user_id' => $owner->id, 'name' => 'Future Event', 'starts_at' => now()->addWeek()]);

    $response = $this->actingAs($owner)->get('/?start_date=');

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

    $response = $this->actingAs($owner)->get("/?start_date={$start}&end_date={$end}");

    $response->assertInertia(fn ($page) => $page
        ->has('events', 1)
        ->where('events.0.id', $inRange->id));
});

test('an out-of-range near_lat or near_lng is ignored rather than erroring', function () {
    $owner = User::factory()->create();
    Event::factory()->create(['user_id' => $owner->id, 'name' => 'Some Event']);

    $response = $this->actingAs($owner)->get('/?near_lat=999&near_lng=10');

    $response->assertOk()->assertInertia(fn ($page) => $page
        ->has('events', 1)
        ->where('events.0.distance_km', null));
});

test('the list is paginated thirty events a page, ordered by start time', function () {
    $owner = User::factory()->create();

    foreach (range(1, 31) as $day) {
        Event::factory()->create(['user_id' => $owner->id, 'name' => "Day {$day}", 'starts_at' => now()->addDays($day)]);
    }

    $this->actingAs($owner)->get('/')
        ->assertInertia(fn ($page) => $page
            ->has('events', 30)
            ->where('events.0.name', 'Day 1')
            ->where('pagination.current_page', 1)
            ->where('pagination.last_page', 2)
            ->where('pagination.total', 31)
            ->where('pagination.previous_url', null)
            ->where('pagination.next_url', fn ($url) => str_contains($url, 'page=2')));

    $this->actingAs($owner)->get('/?page=2')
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

    $this->actingAs($owner)->get('/?tags[]=music')
        ->assertInertia(fn ($page) => $page
            ->has('events', 30)
            ->where('pagination.next_url', fn ($url) => str_contains($url, 'tags%5B0%5D=music') && str_contains($url, 'page=2')));
});

test('a malformed date filter is ignored rather than erroring', function () {
    $owner = User::factory()->create();
    Event::factory()->create(['user_id' => $owner->id, 'starts_at' => now()->addDay()]);

    $this->actingAs($owner)->get('/?start_date=not-a-date&end_date=2026-13-99x')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('events', 1)->where('filters.end_date', ''));
});

/**
 * The ids the list shows the viewer for a query string, in list order.
 *
 * @return list<int>
 */
function listedEventIds(User $viewer, string $query = ''): array
{
    return collect(test()->actingAs($viewer)->get('/'.($query === '' ? '' : '?'.$query))->viewData('page')['props']['events'])
        ->pluck('id')->all();
}

/**
 * A viewer with a friend, and a stranger who is friends with neither.
 *
 * @return array{0: User, 1: User, 2: User}
 */
function viewerFriendAndStranger(): array
{
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    $stranger = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);

    return [$viewer, $friend, $stranger];
}

test('friends means hosted by a friend, forwarded means forwarded by one, and both give the union', function () {
    [$viewer, $friend, $stranger] = viewerFriendAndStranger();

    $hosted = Event::factory()->public()->create(['user_id' => $friend->id, 'starts_at' => now()->addDay()]);
    $forwarded = Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDays(2)]);
    $friend->forwardedEvents()->attach($forwarded->id);

    expect(listedEventIds($viewer, 'owner_filter[]=friends'))->toBe([$hosted->id])
        ->and(listedEventIds($viewer, 'owner_filter[]=forwarded'))->toBe([$forwarded->id])
        ->and(listedEventIds($viewer, 'owner_filter[]=friends&owner_filter[]=forwarded'))->toBe([$hosted->id, $forwarded->id])
        // A friend's forward is a connection: the list holds both by default.
        ->and(listedEventIds($viewer))->toBe([$hosted->id, $forwarded->id]);
});

test('people I follow, a group and a single person still mean hosting when forwarded is on too', function () {
    [$viewer, $friend, $stranger] = viewerFriendAndStranger();
    $followed = User::factory()->create();
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);

    $followedEvent = Event::factory()->public()->create(['user_id' => $followed->id, 'starts_at' => now()->addDay()]);
    $friendEvent = Event::factory()->public()->create(['user_id' => $friend->id, 'starts_at' => now()->addDays(2)]);
    $forwarded = Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDays(3)]);
    $friend->forwardedEvents()->attach($forwarded->id);
    Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDays(4)]);

    expect(listedEventIds($viewer, 'owner_filter[]=following&owner_filter[]=forwarded'))->toBe([$followedEvent->id, $forwarded->id])
        ->and(listedEventIds($viewer, 'owner_filter[]='.$friend->id.'&owner_filter[]=forwarded'))->toBe([$friendEvent->id, $forwarded->id])
        // A stranger's id brings in what of theirs is connected to the
        // viewer (here through a friend's forward), never what is only open
        // to all.
        ->and(listedEventIds($viewer, 'owner_filter[]='.$stranger->id))->toBe([$forwarded->id]);
});

test('forwarded brings in strangers’ open events a friend answered visibly or forwarded, and feed events a friend forwarded', function () {
    [$viewer, $friend, $stranger] = viewerFriendAndStranger();
    $followed = User::factory()->create();
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);

    $answered = Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDay()]);
    EventAttendee::factory()->attending()->visibility(AttendanceVisibility::Friends)->create(['event_id' => $answered->id, 'user_id' => $friend->id, 'source' => AttendeeSource::Follower]);

    $searchable = Event::factory()->searchable()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDays(2)]);
    $friend->forwardedEvents()->attach($searchable->id);

    $inFeed = Event::factory()->public()->create(['user_id' => $followed->id, 'starts_at' => now()->addDays(3)]);
    $friend->forwardedEvents()->attach($inFeed->id);

    expect(listedEventIds($viewer, 'owner_filter[]=forwarded'))->toBe([$answered->id, $searchable->id, $inFeed->id]);
});

test('someone who answered an event a friend forwarded keeps it when the forward is taken back', function () {
    [$viewer, $friend, $stranger] = viewerFriendAndStranger();
    $event = Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDay()]);
    $this->actingAs($friend)->put("/events/{$event->id}/attendance", ['status' => 'attending', 'attendance_visibility' => 'friends'])->assertRedirect();

    // In the list through the friend's forward only, then answered.
    expect(listedEventIds($viewer))->toBe([$event->id])
        ->and(listedEventIds($viewer, 'owner_filter[]=forwarded'))->toBe([$event->id]);
    $this->actingAs($viewer)->put("/events/{$event->id}/attendance", ['status' => 'interested', 'attendance_visibility' => 'everyone'])->assertRedirect();

    $this->actingAs($friend)->delete("/events/{$event->id}/forward")->assertRedirect();

    // No longer forwarded, but the answer keeps it in the list and open,
    // even if strangers' public events stop being open to everyone.
    config(['events.public_open_to_all' => false]);
    expect(listedEventIds($viewer, 'owner_filter[]=forwarded'))->toBe([])
        ->and(listedEventIds($viewer))->toBe([$event->id]);
    $this->actingAs($viewer)->get("/events/{$event->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('myAttendance.status', 'interested'));
});

test('forwarded never brings in a private event or a forward by a followed non-friend, and a friend’s forward holds with the switch off', function () {
    [$viewer, $friend, $stranger] = viewerFriendAndStranger();
    $followed = User::factory()->create();
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);

    $private = Event::factory()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDay()]);
    EventAttendee::factory()->attending()->create(['event_id' => $private->id, 'user_id' => $friend->id]);

    $byFollowed = Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDays(2)]);
    $followed->forwardedEvents()->attach($byFollowed->id);

    $public = Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDays(3)]);
    $friend->forwardedEvents()->attach($public->id);

    expect(listedEventIds($viewer, 'owner_filter[]=forwarded'))->toBe([$public->id])
        ->and(listedEventIds($viewer))->toBe([$public->id]);

    // When reaching unconnected people stops being free, a friend's forward
    // still connects: the stranger's public event stays.
    config(['events.public_open_to_all' => false]);

    expect(listedEventIds($viewer, 'owner_filter[]=forwarded'))->toBe([$public->id])
        ->and(listedEventIds($viewer))->toBe([$public->id]);
});

test('every given answer forwards when friends may see it, and a hidden one only with the button', function () {
    [$viewer, $friend, $stranger] = viewerFriendAndStranger();

    $make = function (AttendanceStatus $status, AttendanceVisibility $visibility, int $day) use ($friend, $stranger): Event {
        $event = Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDays($day)]);
        EventAttendee::factory()->visibility($visibility)->create(['event_id' => $event->id, 'user_id' => $friend->id, 'status' => $status]);

        return $event;
    };

    $going = $make(AttendanceStatus::Attending, AttendanceVisibility::Everyone, 1);
    $maybe = $make(AttendanceStatus::Interested, AttendanceVisibility::Friends, 2);
    $cantGo = $make(AttendanceStatus::NotAttending, AttendanceVisibility::Friends, 3);
    $make(AttendanceStatus::NoResponse, AttendanceVisibility::Everyone, 4);
    $make(AttendanceStatus::Attending, AttendanceVisibility::None, 5);
    $hiddenButPressed = $make(AttendanceStatus::Attending, AttendanceVisibility::None, 6);
    $friend->forwardedEvents()->attach($hiddenButPressed->id);

    expect(listedEventIds($viewer, 'owner_filter[]=forwarded'))->toBe([$going->id, $maybe->id, $cantGo->id, $hiddenButPressed->id]);
});

test('mutes hold among forwarded events, and an invitation still wins over a mute', function () {
    [$viewer, $friend, $stranger] = viewerFriendAndStranger();
    $music = Tag::factory()->create(['name' => 'music']);
    $other = User::factory()->create();

    ContactTagPreference::factory()->create(['user_id' => $viewer->id, 'contact_user_id' => $stranger->id, 'tag_id' => null]);
    ContactTagPreference::factory()->create(['user_id' => $viewer->id, 'contact_user_id' => $other->id, 'tag_id' => $music->id]);

    $wholly = Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDay()]);
    $byCategory = Event::factory()->public()->create(['user_id' => $other->id, 'starts_at' => now()->addDays(2)]);
    $byCategory->tags()->attach($music);
    $invited = Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDays(3)]);
    EventAttendee::factory()->create(['event_id' => $invited->id, 'user_id' => $viewer->id]);
    $unmuted = Event::factory()->public()->create(['user_id' => $other->id, 'starts_at' => now()->addDays(4)]);

    $friend->forwardedEvents()->attach([$wholly->id, $byCategory->id, $invited->id, $unmuted->id]);

    expect(listedEventIds($viewer, 'owner_filter[]=forwarded'))->toBe([$invited->id, $unmuted->id]);
});

test('a card counts the friends forwarding an event only when a forward is what brought it in', function () {
    [$viewer, $friend, $stranger] = viewerFriendAndStranger();
    $secondFriend = User::factory()->create();
    $hiddenFriend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $secondFriend->id, 'addressee_id' => $viewer->id]);
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $hiddenFriend->id]);

    $broughtIn = Event::factory()->public()->create(['user_id' => $stranger->id, 'starts_at' => now()->addDay()]);
    $friend->forwardedEvents()->attach($broughtIn->id);
    // Pressed the button and answered visibly: one friend, counted once.
    $secondFriend->forwardedEvents()->attach($broughtIn->id);
    EventAttendee::factory()->attending()->create(['event_id' => $broughtIn->id, 'user_id' => $secondFriend->id, 'source' => AttendeeSource::Follower]);
    EventAttendee::factory()->attending()->visibility(AttendanceVisibility::None)->create(['event_id' => $broughtIn->id, 'user_id' => $hiddenFriend->id, 'source' => AttendeeSource::Follower]);

    $alreadyThere = Event::factory()->public()->create(['user_id' => $friend->id, 'starts_at' => now()->addDays(2)]);
    $secondFriend->forwardedEvents()->attach($alreadyThere->id);

    $this->actingAs($viewer)->get('/?owner_filter[]=forwarded&owner_filter[]=friends')
        ->assertInertia(fn ($page) => $page
            ->has('events', 2)
            ->where('events.0.id', $broughtIn->id)
            ->where('events.0.forwarded_by_count', 2)
            ->where('events.1.id', $alreadyThere->id)
            ->where('events.1.forwarded_by_count', null));

    // The same in the list with no filter on: the forward brought it in.
    $this->actingAs($viewer)->get('/')
        ->assertInertia(fn ($page) => $page
            ->has('events', 2)
            ->where('events.0.id', $broughtIn->id)
            ->where('events.0.forwarded_by_count', 2)
            ->where('events.1.forwarded_by_count', null));
});

test('the mine chips and a text search combine with forwarded', function () {
    [$viewer, $friend, $stranger] = viewerFriendAndStranger();

    $pottery = Event::factory()->public()->create(['user_id' => $stranger->id, 'name' => 'Pottery evening', 'starts_at' => now()->addDay()]);
    $quiz = Event::factory()->public()->create(['user_id' => $stranger->id, 'name' => 'Pub quiz', 'starts_at' => now()->addDays(2)]);
    $friend->forwardedEvents()->attach([$pottery->id, $quiz->id]);
    EventAttendee::factory()->attending()->create(['event_id' => $quiz->id, 'user_id' => $viewer->id, 'source' => AttendeeSource::Follower]);

    expect(listedEventIds($viewer, 'owner_filter[]=forwarded&q=pottery'))->toBe([$pottery->id])
        ->and(listedEventIds($viewer, 'owner_filter[]=forwarded&mine=going'))->toBe([$quiz->id])
        ->and(listedEventIds($viewer, 'owner_filter[]=forwarded&mine=hosting'))->toBe([]);
});

test('the list, the forwarded filter and the calendar cost the same number of queries for three forwarded events as for twelve', function (string $url) {
    [$viewer, $friend, $stranger] = viewerFriendAndStranger();

    $addForwarded = function (int $count) use ($friend, $stranger): void {
        Event::factory()->public()->count($count)->create(['user_id' => $stranger->id, 'starts_at' => now()->addDays(2)])
            ->each(fn (Event $event) => $friend->forwardedEvents()->attach($event->id));
    };

    $queriesFor = function () use ($viewer, $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($viewer)->get($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $addForwarded(3);
    $queriesFor();
    $withThree = $queriesFor();

    $addForwarded(9);
    expect($queriesFor())->toBe($withThree);
})->with(['list' => '/', 'forwarded filter' => '/?owner_filter[]=forwarded', 'calendar' => '/events/calendar']);

test('the list can show the most recently added events first instead of the soonest', function () {
    $viewer = User::factory()->create();
    $addedFirst = Event::factory()->create(['user_id' => $viewer->id, 'starts_at' => now()->addDays(2), 'created_at' => now()->subDays(3)]);
    $addedLast = Event::factory()->create(['user_id' => $viewer->id, 'starts_at' => now()->addDays(9), 'created_at' => now()->subDay()]);
    $addedBetween = Event::factory()->create(['user_id' => $viewer->id, 'starts_at' => now()->addDays(5), 'created_at' => now()->subDays(2)]);

    $this->actingAs($viewer)->get('/')
        ->assertInertia(fn ($page) => $page
            ->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$addedFirst->id, $addedBetween->id, $addedLast->id])
            ->where('filters.sort', null));

    $this->actingAs($viewer)->get('/?sort=added')
        ->assertInertia(fn ($page) => $page
            ->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$addedLast->id, $addedBetween->id, $addedFirst->id])
            ->where('filters.sort', 'added'));

    $this->actingAs($viewer)->get('/?sort=nonsense')
        ->assertInertia(fn ($page) => $page->where('filters.sort', null));
});
