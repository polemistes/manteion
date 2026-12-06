<?php

use App\Models\Event;
use App\Models\Tag;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The everyone list's limits: Where (a saved place, Near me or anywhere,
 * with a distance), When (by name, in the viewer's days), and an order of
 * its own. None of them changes another.
 */

/**
 * A public event by a stranger, starting at a wall-clock time in Oslo.
 *
 * @param  array<string, mixed>  $attributes
 */
function everyoneEvent(string $name, string $osloStart, array $attributes = []): Event
{
    return Event::factory()->public()->create([
        'name' => $name,
        'starts_at' => CarbonImmutable::parse($osloStart, 'Europe/Oslo')->utc(),
        'ends_at' => null,
        ...$attributes,
    ]);
}

/**
 * The names in the viewer's everyone list.
 *
 * @return array<int, string>
 */
function everyoneNames(User $viewer, string $query = ''): array
{
    return collect(test()->actingAs($viewer)->get('/events/all'.($query === '' ? '' : '?'.$query))->viewData('page')['props']['events'])
        ->pluck('name')->all();
}

function osloViewer(array $attributes = []): User
{
    return User::factory()->create(['timezone' => 'Europe/Oslo', ...$attributes]);
}

dataset('weekend days', [
    // Today in Oslo => [first day, last day] of "This weekend".
    'a Wednesday' => ['2026-12-09 12:00', ['Fri', 'Sat', 'Sun']],
    'a Friday' => ['2026-12-11 09:00', ['Fri', 'Sat', 'Sun']],
    'a Saturday' => ['2026-12-12 12:00', ['Sat', 'Sun']],
    'a Sunday just before midnight' => ['2026-12-13 23:30', ['Sun']],
    // 23:30 UTC on Sunday is already Monday in Oslo: next weekend.
    'a Monday just after midnight' => ['2026-12-14 00:30', ['Fri 2', 'Sat 2', 'Sun 2']],
]);

test('this weekend is the coming Friday to Sunday, and from Saturday what is left of it', function (string $now, array $expected) {
    $this->travelTo(CarbonImmutable::parse($now, 'Europe/Oslo'));
    $viewer = osloViewer();
    everyoneEvent('Thu', '2026-12-10 23:00');
    everyoneEvent('Fri', '2026-12-11 23:30');
    everyoneEvent('Sat', '2026-12-12 12:00');
    everyoneEvent('Sun', '2026-12-13 23:45');
    everyoneEvent('Mon', '2026-12-14 00:15');
    everyoneEvent('Fri 2', '2026-12-18 20:00');
    everyoneEvent('Sat 2', '2026-12-19 20:00');
    everyoneEvent('Sun 2', '2026-12-20 20:00');

    expect(everyoneNames($viewer, 'when=weekend'))->toBe($expected);
})->with('weekend days');

test('today is the viewer’s day around midnight, not the server’s', function () {
    // 00:30 on Tuesday in Oslo is still Monday in UTC.
    $this->travelTo(CarbonImmutable::parse('2026-12-08 00:30', 'Europe/Oslo'));
    $viewer = osloViewer();
    everyoneEvent('Monday night', '2026-12-07 22:00', ['ends_at' => CarbonImmutable::parse('2026-12-07 23:00', 'Europe/Oslo')->utc()]);
    everyoneEvent('Tuesday morning', '2026-12-08 09:00');
    everyoneEvent('Tuesday last thing', '2026-12-08 23:59');
    everyoneEvent('Wednesday', '2026-12-09 00:05');

    expect(everyoneNames($viewer, 'when=today'))->toBe(['Tuesday morning', 'Tuesday last thing']);
});

test('the next 7 and 30 days count from today, and any time is from today on', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00', 'Europe/Oslo'));
    $viewer = osloViewer();
    everyoneEvent('Yesterday', '2026-12-08 12:00');
    everyoneEvent('Day 7', '2026-12-15 23:30');
    everyoneEvent('Day 8', '2026-12-16 00:30');
    everyoneEvent('Day 30', '2027-01-07 22:00');
    everyoneEvent('Day 31', '2027-01-08 08:00');

    expect(everyoneNames($viewer, 'when=week'))->toBe(['Day 7'])
        ->and(everyoneNames($viewer, 'when=month'))->toBe(['Day 7', 'Day 8', 'Day 30'])
        ->and(everyoneNames($viewer))->toBe(['Day 7', 'Day 8', 'Day 30', 'Day 31'])
        ->and(everyoneNames($viewer, 'when=any'))->toBe(['Day 7', 'Day 8', 'Day 30', 'Day 31']);
});

test('chosen dates are a range of the viewer’s days, or one day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00', 'Europe/Oslo'));
    $viewer = osloViewer();
    everyoneEvent('Before', '2026-12-19 23:00');
    everyoneEvent('First', '2026-12-20 00:30');
    everyoneEvent('Last', '2026-12-22 23:30');
    everyoneEvent('After', '2026-12-23 00:30');

    expect(everyoneNames($viewer, 'when=dates&start_date=2026-12-20&end_date=2026-12-22'))->toBe(['First', 'Last'])
        ->and(everyoneNames($viewer, 'start_date=2026-12-22'))->toBe(['Last']);

    $this->actingAs($viewer)->get('/events/all?when=dates&start_date=2026-12-20&end_date=2026-12-22')
        ->assertInertia(fn (Assert $page) => $page
            ->where('choices.when', 'dates')
            ->where('choices.from', '2026-12-20')
            ->where('choices.until', '2026-12-22'));
});

test('the order is its own choice: by time, nearest or recently added', function () {
    $viewer = osloViewer();
    // Oslo is the point; Drammen is ~35 km away, Bergen ~300 km.
    everyoneEvent('Bergen soon', now('Europe/Oslo')->addDay()->format('Y-m-d 18:00'), ['latitude' => 60.39, 'longitude' => 5.32, 'created_at' => now()->subDays(1)]);
    everyoneEvent('Oslo later', now('Europe/Oslo')->addDays(3)->format('Y-m-d 18:00'), ['latitude' => 59.91, 'longitude' => 10.75, 'created_at' => now()->subDays(3)]);
    everyoneEvent('Drammen middle', now('Europe/Oslo')->addDays(2)->format('Y-m-d 18:00'), ['latitude' => 59.74, 'longitude' => 10.20, 'created_at' => now()->subDays(2)]);

    $point = 'near_lat=59.913&near_lng=10.752&within_km=any';

    expect(everyoneNames($viewer, $point))->toBe(['Bergen soon', 'Drammen middle', 'Oslo later'])
        ->and(everyoneNames($viewer, $point.'&order=time'))->toBe(['Bergen soon', 'Drammen middle', 'Oslo later'])
        ->and(everyoneNames($viewer, $point.'&order=nearest'))->toBe(['Oslo later', 'Drammen middle', 'Bergen soon'])
        ->and(everyoneNames($viewer, $point.'&order=added'))->toBe(['Bergen soon', 'Drammen middle', 'Oslo later'])
        // Choosing an order changes neither Where nor When.
        ->and(everyoneNames($viewer, $point.'&order=nearest&when=week&within_km=50'))->toBe(['Oslo later', 'Drammen middle']);
});

test('nearest without a point is by time, and the page is told so', function () {
    $viewer = osloViewer();

    $this->actingAs($viewer)->get('/events/all?order=nearest')
        ->assertInertia(fn (Assert $page) => $page->where('choices.order', 'time')->where('choices.where', 'anywhere'));
});

test('a distance with by time keeps the order by time within the distance, and drops events without a place', function () {
    $viewer = osloViewer();
    everyoneEvent('Drammen first', now('Europe/Oslo')->addDay()->format('Y-m-d 18:00'), ['latitude' => 59.74, 'longitude' => 10.20]);
    everyoneEvent('Online', now('Europe/Oslo')->addDays(2)->format('Y-m-d 18:00'), ['latitude' => null, 'longitude' => null]);
    everyoneEvent('Oslo second', now('Europe/Oslo')->addDays(3)->format('Y-m-d 18:00'), ['latitude' => 59.91, 'longitude' => 10.75]);
    everyoneEvent('Bergen', now('Europe/Oslo')->addDays(4)->format('Y-m-d 18:00'), ['latitude' => 60.39, 'longitude' => 5.32]);

    expect(everyoneNames($viewer, 'near_lat=59.913&near_lng=10.752&within_km=50'))->toBe(['Drammen first', 'Oslo second'])
        ->and(everyoneNames($viewer, 'near_lat=59.913&near_lng=10.752&within_km=10'))->toBe(['Oslo second'])
        ->and(everyoneNames($viewer, 'near_lat=59.913&near_lng=10.752&within_km=any'))->toBe(['Drammen first', 'Online', 'Oslo second', 'Bergen']);
});

test('the saved place, distance and categories apply when the address carries none', function () {
    $music = Tag::factory()->create(['name' => 'Music']);
    $viewer = osloViewer(['event_list_settings' => [
        'where' => 'place',
        'place' => ['label' => 'Oslo', 'latitude' => 59.913, 'longitude' => 10.752],
        'within_km' => 10,
        'tags' => [$music->slug],
    ]]);
    $concert = everyoneEvent('Oslo concert', now('Europe/Oslo')->addDay()->format('Y-m-d 18:00'), ['latitude' => 59.91, 'longitude' => 10.75]);
    $concert->tags()->attach($music);
    everyoneEvent('Oslo quiz', now('Europe/Oslo')->addDay()->format('Y-m-d 19:00'), ['latitude' => 59.91, 'longitude' => 10.75]);
    everyoneEvent('Drammen concert', now('Europe/Oslo')->addDay()->format('Y-m-d 20:00'), ['latitude' => 59.74, 'longitude' => 10.20])->tags()->attach($music);

    expect(everyoneNames($viewer))->toBe(['Oslo concert'])
        // The address may set them aside, for that visit only.
        ->and(everyoneNames($viewer, 'within_km=50'))->toBe(['Oslo concert', 'Drammen concert'])
        ->and(everyoneNames($viewer, 'where=anywhere&tags[]='))->toBe(['Oslo concert', 'Oslo quiz', 'Drammen concert']);

    $this->actingAs($viewer)->get('/events/all')
        ->assertInertia(fn (Assert $page) => $page
            ->where('choices.where', 'place')
            ->where('choices.place_label', 'Oslo')
            ->where('choices.within_km', 10)
            ->where('choices.tags', [$music->slug])
            ->where('choices.when', 'any')
            ->where('choices.order', 'time')
            ->where('events.0.distance_km', fn ($km) => $km < 1));
});

test('"Near me" without a position returns no list from everywhere, and with one looks near it', function () {
    $viewer = osloViewer(['event_list_settings' => ['where' => 'near_me', 'within_km' => 10]]);
    everyoneEvent('Oslo', now('Europe/Oslo')->addDay()->format('Y-m-d 18:00'), ['latitude' => 59.91, 'longitude' => 10.75]);
    everyoneEvent('Bergen', now('Europe/Oslo')->addDay()->format('Y-m-d 19:00'), ['latitude' => 60.39, 'longitude' => 5.32]);

    $this->actingAs($viewer)->get('/events/all')
        ->assertInertia(fn (Assert $page) => $page
            ->where('awaitingPosition', true)
            ->has('events', 0)
            ->where('choices.where', 'near_me')
            ->where('pagination.total', 0));

    $this->actingAs($viewer)->get('/events/all?near_lat=59.9134&near_lng=10.7522')
        ->assertInertia(fn (Assert $page) => $page
            ->where('awaitingPosition', false)
            ->where('choices.where', 'near_me')
            ->where('choices.near_lat', 59.913)
            ->has('events', 1)
            ->where('events.0.name', 'Oslo'));

    // The device said no: anywhere, for this visit.
    expect(everyoneNames($viewer, 'where=anywhere'))->toBe(['Oslo', 'Bergen'])
        ->and($viewer->fresh()->eventListSettings()['where'])->toBe('near_me');
});
