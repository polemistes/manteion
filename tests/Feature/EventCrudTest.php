<?php

use App\Enums\EventVisibility;
use App\Models\Event;
use App\Models\Follow;
use App\Models\Tag;
use App\Models\User;
use App\Services\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('a user can create a private event with categories and images', function () {
    Storage::fake(ImageProcessor::PRIVATE_DISK);
    $user = User::factory()->create();
    $games = Tag::query()->where('slug', 'games')->firstOrFail();

    $response = $this->actingAs($user)->post('/events', [
        'name' => 'Board Game Night',
        'place' => 'My apartment',
        'description' => 'Bring snacks.',
        'starts_at' => now()->addWeek()->toDateTimeString(),
        'ends_at' => null,
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
        'tag_ids' => [$games->id],
        'image' => UploadedFile::fake()->image('photo.jpg'),
    ]);

    $event = Event::query()->where('name', 'Board Game Night')->firstOrFail();
    $response->assertRedirect("/events/{$event->id}#invite");

    expect($event->user_id)->toBe($user->id);
    expect($event->visibility)->toBe(EventVisibility::Private);
    // Selecting the "Games" subcategory should also attach its "Social" parent category.
    expect($event->tags()->pluck('slug')->sort()->values()->all())->toBe(['games', 'social']);
    expect($event->images)->toHaveCount(1);
    Storage::disk(ImageProcessor::PRIVATE_DISK)->assertExists($event->images->first()->path);
});

test('uploading a new event image replaces and deletes the old one', function () {
    Storage::fake(ImageProcessor::PRIVATE_DISK);
    $user = User::factory()->create();
    $event = Event::factory()->create(['user_id' => $user->id]);
    $event->images()->create(['path' => 'events/1/old.jpg', 'position' => 0]);
    Storage::disk(ImageProcessor::PRIVATE_DISK)->put('events/1/old.jpg', 'fake-content');

    $this->actingAs($user)->put("/events/{$event->id}", [
        'name' => $event->name,
        'place' => $event->place,
        'description' => $event->description,
        'starts_at' => $event->starts_at->toDateTimeString(),
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
        'image' => UploadedFile::fake()->image('new.jpg'),
    ])->assertRedirect();

    $event->refresh();
    expect($event->images)->toHaveCount(1);
    expect($event->images->first()->path)->not->toBe('events/1/old.jpg');
    Storage::disk(ImageProcessor::PRIVATE_DISK)->assertMissing('events/1/old.jpg');
    Storage::disk(ImageProcessor::PRIVATE_DISK)->assertExists($event->images->first()->path);
});

test('a user can create an event with a map location', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/events', [
        'name' => 'Beach Cleanup',
        'place' => 'Bygdøy beach',
        'latitude' => 59.9022,
        'longitude' => 10.6802,
        'city' => 'Oslo',
        'country' => 'Norway',
        'country_code' => 'NO',
        'description' => 'Bring gloves.',
        'starts_at' => now()->addWeek()->toDateTimeString(),
        'ends_at' => null,
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
    ]);

    $event = Event::query()->where('name', 'Beach Cleanup')->firstOrFail();
    $response->assertRedirect("/events/{$event->id}#invite");

    expect($event->latitude)->toBe(59.9022);
    expect($event->longitude)->toBe(10.6802);
    expect($event->city)->toBe('Oslo');
    expect($event->country)->toBe('Norway');
    expect($event->country_code)->toBe('NO');

    $this->actingAs($user)->get("/events/{$event->id}")
        ->assertInertia(fn ($page) => $page
            ->where('event.latitude', 59.9022)
            ->where('event.longitude', 10.6802)
            ->where('event.city', 'Oslo')
            ->where('event.country', 'Norway')
            ->where('event.country_code', 'NO'));
});

test('a country code must be two letters', function (string $code) {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/events', [
        'name' => 'Beach Cleanup',
        'city' => 'Oslo',
        'country' => 'Norway',
        'country_code' => $code,
        'description' => 'Bring gloves.',
        'starts_at' => now()->addWeek()->toDateTimeString(),
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
    ])->assertInvalid(['country_code']);
})->with(['Norway', 'N', 'N1', 'Nø']);

test('an event list and the edit form carry the country code', function () {
    $user = User::factory()->create();
    $event = Event::factory()->create([
        'user_id' => $user->id,
        'city' => 'Oslo',
        'country' => 'Norge',
        'country_code' => 'no',
        'starts_at' => now()->addDay(),
    ]);

    $this->actingAs($user)->get('/events')
        ->assertInertia(fn ($page) => $page->where('events.0.country_code', 'NO'));

    $this->actingAs($user)->get("/events/{$event->id}/edit")
        ->assertInertia(fn ($page) => $page->where('event.country_code', 'NO'));
});

test('a user can create an event without a place or map location', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/events', [
        'name' => 'Online Meetup',
        'description' => 'Link shared beforehand.',
        'starts_at' => now()->addWeek()->toDateTimeString(),
        'ends_at' => null,
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
    ]);

    $event = Event::query()->where('name', 'Online Meetup')->firstOrFail();
    $response->assertRedirect("/events/{$event->id}#invite");

    expect($event->place)->toBeNull();
    expect($event->latitude)->toBeNull();
});

test('a private event is only visible to its owner', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $event = Event::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($owner)->get("/events/{$event->id}")->assertOk();
    $this->actingAs($stranger)->get("/events/{$event->id}")->assertForbidden();
});

test('a public event is visible to a follower but not to a stranger', function () {
    // Public events closed to strangers, as before 2026-12-03 (config/events.php).
    config(['events.public_open_to_all' => false]);

    $owner = User::factory()->create();
    $follower = User::factory()->create();
    $stranger = User::factory()->create();
    Follow::factory()->create(['follower_id' => $follower->id, 'followed_id' => $owner->id]);
    $event = Event::factory()->public()->create(['user_id' => $owner->id]);

    $this->actingAs($follower)->get("/events/{$event->id}")->assertOk();
    $this->actingAs($stranger)->get("/events/{$event->id}")->assertForbidden();
});

test('a searchable event is visible to anyone', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $event = Event::factory()->searchable()->create(['user_id' => $owner->id]);

    $this->actingAs($stranger)->get("/events/{$event->id}")->assertOk();
});

test('only the owner can update or delete an event', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $event = Event::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($stranger)->put("/events/{$event->id}", [
        'name' => 'Hijacked',
        'place' => $event->place,
        'description' => $event->description,
        'starts_at' => $event->starts_at->toDateTimeString(),
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
    ])->assertForbidden();

    $this->actingAs($stranger)->delete("/events/{$event->id}")->assertForbidden();

    $this->actingAs($owner)->delete("/events/{$event->id}")->assertRedirect('/events');
    $this->assertModelMissing($event);
});

test('an oversized event image is scaled down to fit before it is stored', function () {
    Storage::fake(ImageProcessor::PRIVATE_DISK);
    $owner = User::factory()->create();

    $this->actingAs($owner)->post('/events', [
        'name' => 'Big Picture',
        'description' => 'A wide banner.',
        'starts_at' => now()->addWeek()->toDateTimeString(),
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
        'image' => UploadedFile::fake()->image('banner.png', 3200, 1600),
    ])->assertRedirect();

    $path = Event::query()->where('name', 'Big Picture')->firstOrFail()->images->first()->path;
    [$width, $height] = getimagesize(Storage::disk(ImageProcessor::PRIVATE_DISK)->path($path));

    expect($width)->toBe(1600)->and($height)->toBe(800);
});

test('an image beyond the decoding cap is rejected by validation', function () {
    $owner = User::factory()->create();

    $this->actingAs($owner)->post('/events', [
        'name' => 'Huge Picture',
        'description' => 'Far too large.',
        'starts_at' => now()->addWeek()->toDateTimeString(),
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
        'image' => UploadedFile::fake()->image('huge.jpg', 5001, 100),
    ])->assertInvalid(['image']);
});

test('a time sent with another offset is stored as UTC', function () {
    $user = User::factory()->create();
    $games = Tag::query()->where('slug', 'games')->firstOrFail();

    $this->actingAs($user)->post('/events', [
        'name' => 'Board Game Night',
        'description' => 'Bring snacks.',
        'starts_at' => '2026-11-10T18:00:00+01:00',
        'ends_at' => '2026-11-10T22:30:00+01:00',
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
        'tag_ids' => [$games->id],
    ])->assertRedirect();

    $event = Event::query()->latest('id')->firstOrFail();

    expect($event->starts_at->toDateTimeString())->toBe('2026-11-10 17:00:00')
        ->and($event->ends_at->toDateTimeString())->toBe('2026-11-10 21:30:00');
});

test('what is wrong with an event is said in plain words, in the host\'s language', function (string $locale, string $endsMessage, string $nameMessage) {
    $user = User::factory()->create(['locale' => $locale]);
    $event = Event::factory()->for($user, 'owner')->create();
    $starts = now()->addWeek();
    $payload = [
        'name' => '',
        'description' => 'Bring snacks.',
        'starts_at' => $starts->toDateTimeString(),
        'ends_at' => $starts->copy()->subHour()->toDateTimeString(),
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
    ];

    $this->actingAs($user)->post('/events', $payload)
        ->assertSessionHasErrors(['ends_at' => $endsMessage, 'name' => $nameMessage]);

    $this->actingAs($user)->put("/events/{$event->id}", $payload)
        ->assertSessionHasErrors(['ends_at' => $endsMessage, 'name' => $nameMessage]);
})->with([
    'English' => ['en', 'The event has to end after it starts.', 'Give the event a name.'],
    'Norwegian' => ['nb', 'Arrangementet må slutte etter at det starter.', 'Gi arrangementet et navn.'],
]);

test('an event needs no description, and its host lands on inviting', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/events', [
        'name' => 'Dinner at mine',
        'description' => '',
        'starts_at' => now()->addWeek()->toDateTimeString(),
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
    ]);

    $event = Event::query()->where('name', 'Dinner at mine')->firstOrFail();

    $response->assertValid()->assertRedirect("/events/{$event->id}#invite");
    expect($event->description)->toBe('');

    // The words can be taken out of an event that had some, too.
    $described = Event::factory()->for($user, 'owner')->create(['description' => 'Bring snacks.']);

    $this->actingAs($user)->put("/events/{$described->id}", [
        'name' => $described->name,
        'starts_at' => $described->starts_at->toDateTimeString(),
        'visibility' => 'private',
        'allow_invitee_invites' => false,
        'allow_invitee_comments' => true,
    ])->assertValid()->assertRedirect("/events/{$described->id}");

    expect($described->refresh()->description)->toBe('');
});
