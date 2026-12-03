<?php

use App\Enums\EventVisibility;
use App\Models\Event;
use App\Models\Friendship;
use App\Models\Leaflet;
use App\Models\Organizer;
use App\Models\User;
use App\Notifications\FollowedUserPublishedEvent;
use App\Notifications\NewLeafletResponse;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * An organizer run by $main with $second speaking for it too, $follower
 * following it, and $stranger with no tie to it.
 *
 * @return array{main: User, second: User, follower: User, stranger: User, organizer: Organizer}
 */
function organizerCast(): array
{
    [$main, $second, $follower, $stranger] = User::factory()->count(4)->create()->all();
    $organizer = Organizer::factory()->runBy($main)->withSpokesperson($second)->create();
    $organizer->followers()->attach($follower->id);

    return compact('main', 'second', 'follower', 'stranger', 'organizer');
}

test('a spokesperson can comment as the organizer, and the comment names them too', function () {
    ['second' => $second, 'follower' => $follower, 'organizer' => $organizer, 'main' => $main] = organizerCast();
    $event = Event::factory()->public()->create(['user_id' => $main->id, 'organizer_id' => $organizer->id, 'allow_invitee_comments' => true]);

    $this->actingAs($second)->post("/events/{$event->id}/comments", ['body' => 'Doors open at seven.', 'as_organizer' => 1])->assertRedirect();
    // Asking to speak as the organizer means nothing for anyone else.
    $this->actingAs($follower)->post("/events/{$event->id}/comments", ['body' => 'Great!', 'as_organizer' => 1])->assertRedirect();

    $this->assertDatabaseHas('event_comments', ['event_id' => $event->id, 'user_id' => $second->id, 'organizer_id' => $organizer->id]);
    $this->assertDatabaseHas('event_comments', ['event_id' => $event->id, 'user_id' => $follower->id, 'organizer_id' => null]);

    $this->actingAs($follower)->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.can_comment_as_organizer', false)
            ->where('comments.0.organizer.id', $organizer->id)
            ->where('comments.0.user.id', $second->id)
            ->where('comments.0.is_host', true)
            ->where('comments.1.organizer', null)
            ->where('comments.1.is_host', false));
    $this->actingAs($second)->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page->where('event.can_comment_as_organizer', true));
});

test('a spokesperson may invite the organizer\'s followers, not only their own friends', function () {
    ['main' => $main, 'follower' => $follower, 'organizer' => $organizer] = organizerCast();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $main->id, 'addressee_id' => $friend->id]);
    $event = Event::factory()->create(['user_id' => $main->id, 'organizer_id' => $organizer->id]);
    $personal = Event::factory()->create(['user_id' => $main->id]);

    $this->actingAs($main)->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page->where(
            'inviteCandidates',
            fn ($candidates) => collect($candidates)->pluck('id')->sort()->values()->all() === collect([$friend->id, $follower->id])->sort()->values()->all()
        ));
    $this->actingAs($main)->get("/events/{$personal->id}")
        ->assertInertia(fn (Assert $page) => $page->has('inviteCandidates', 1)->where('inviteCandidates.0.id', $friend->id));
});

test('People finds organizers by name or handle and lists the ones you follow', function () {
    ['follower' => $follower, 'stranger' => $stranger, 'organizer' => $organizer] = organizerCast();
    $organizer->update(['name' => 'Kafé Hærverk', 'handle' => 'haerverk']);
    Organizer::factory()->create(['name' => 'Other place', 'handle' => 'other']);

    $this->actingAs($follower)->get('/contacts?find=haerv')
        ->assertInertia(fn (Assert $page) => $page->component('contacts/Index')
            ->has('findOrganizers', 1)
            ->where('findOrganizers.0.id', $organizer->id)
            ->where('findOrganizers.0.is_following', true)
            ->has('followedOrganizers', 1)
            ->where('followedOrganizers.0.id', $organizer->id));
    $this->actingAs($stranger)->get('/contacts?find=Kafé')
        ->assertInertia(fn (Assert $page) => $page
            ->where('findOrganizers.0.is_following', false)
            ->has('followedOrganizers', 0));
});

test('an organizer that may not be found stays out of the search, but keeps its followers', function () {
    ['follower' => $follower, 'stranger' => $stranger, 'organizer' => $organizer] = organizerCast();
    $organizer->update(['name' => 'Kafé Hærverk', 'handle' => 'haerverk', 'searchable' => false]);

    $this->actingAs($stranger)->get('/contacts?find=haerv')
        ->assertInertia(fn (Assert $page) => $page->has('findOrganizers', 0));
    $this->actingAs($follower)->get('/contacts?find=haerv')
        ->assertInertia(fn (Assert $page) => $page
            ->has('findOrganizers', 0)
            ->has('followedOrganizers', 1));
    $this->actingAs($stranger)->get("/organizers/{$organizer->id}")->assertOk();
});

test('a profile lists the organizers the person speaks for, when they chose to be listed', function () {
    ['second' => $second, 'stranger' => $stranger, 'organizer' => $organizer] = organizerCast();
    $organizer->memberships()->where('user_id', $second->id)->update(['listed' => true]);

    $this->actingAs($stranger)->get("/users/{$second->id}")
        ->assertInertia(fn (Assert $page) => $page->has('organizers', 1)->where('organizers.0.id', $organizer->id));

    $organizer->memberships()->where('user_id', $second->id)->update(['listed' => false]);

    $this->actingAs($stranger)->get("/users/{$second->id}")
        ->assertInertia(fn (Assert $page) => $page->has('organizers', 0));
});

test('a spokesperson can post a leaflet from the organizer; it reaches its followers and every spokesperson', function () {
    Notification::fake();
    ['main' => $main, 'second' => $second, 'follower' => $follower, 'stranger' => $stranger, 'organizer' => $organizer] = organizerCast();
    $friendOfWriter = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $second->id, 'addressee_id' => $friendOfWriter->id]);

    $this->actingAs($second)->get('/leaflets')
        ->assertInertia(fn (Assert $page) => $page->has('organizers', 1)->where('organizers.0.id', $organizer->id));

    $this->actingAs($second)->post('/leaflets', ['body' => 'Quiz on Thursday', 'visibility' => 'friends_and_followers', 'organizer_id' => $organizer->id])
        ->assertRedirect('/leaflets');
    $leaflet = Leaflet::query()->where('organizer_id', $organizer->id)->firstOrFail();
    expect($leaflet->user_id)->toBe($second->id);

    // An organizer has no friends, and no outsider may post as it.
    $this->actingAs($second)->post('/leaflets', ['body' => 'x', 'visibility' => 'friends', 'organizer_id' => $organizer->id])->assertInvalid(['visibility']);
    $this->actingAs($stranger)->post('/leaflets', ['body' => 'x', 'visibility' => 'official', 'organizer_id' => $organizer->id])->assertForbidden();

    // Its followers and spokespersons read it; the writer's own friends do not.
    foreach ([$main, $follower] as $reader) {
        $this->actingAs($reader)->get('/leaflets')->assertInertia(fn (Assert $page) => $page
            ->where('leaflets.0.id', $leaflet->id)
            ->where('leaflets.0.organizer.id', $organizer->id)
            ->where('leaflets.0.owner.id', $second->id));
    }
    foreach ([$friendOfWriter, $stranger] as $reader) {
        $this->actingAs($reader)->get('/leaflets')->assertInertia(fn (Assert $page) => $page->has('leaflets', 0));
        $this->actingAs($reader)->get("/leaflets/{$leaflet->id}")->assertForbidden();
    }

    // Every spokesperson may edit and delete it, and hears about responses.
    $this->actingAs($main)->get("/leaflets/{$leaflet->id}/edit")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('leaflet.organizer.id', $organizer->id));
    $this->actingAs($follower)->post("/leaflets/{$leaflet->id}/responses", ['body' => 'We will be there'])->assertRedirect();
    Notification::assertSentTo([$main, $second], NewLeafletResponse::class);
    Notification::assertNotSentTo($follower, NewLeafletResponse::class);
    $this->actingAs($main)->delete("/leaflets/{$leaflet->id}")->assertRedirect();
    $this->assertDatabaseMissing('leaflets', ['id' => $leaflet->id]);
});

/**
 * What the event form sends when it is saved, with whatever is changed.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function eventFormOf(Event $event, array $changes = []): array
{
    return [
        'name' => $event->name,
        'place' => $event->place,
        'description' => $event->description,
        'starts_at' => $event->starts_at->toDateTimeString(),
        'visibility' => $event->visibility === EventVisibility::Private ? 'private' : 'public',
        'allow_invitee_invites' => $event->allow_invitee_invites,
        'allow_invitee_comments' => $event->allow_invitee_comments,
        ...$changes,
    ];
}

test('the edit form offers the hosts an event can be moved to', function () {
    ['main' => $main, 'organizer' => $organizer] = organizerCast();
    $other = Organizer::factory()->runBy($main)->create();
    Organizer::factory()->create();
    $event = Event::factory()->create(['user_id' => $main->id, 'organizer_id' => $organizer->id]);

    $this->actingAs($main)->get("/events/{$event->id}/edit")
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.organizer_id', $organizer->id)
            ->where('organizers', fn ($organizers) => collect($organizers)->pluck('id')->sort()->values()->all() === collect([$organizer->id, $other->id])->sort()->values()->all()));
});

test('a host can hand their own event to an organizer they speak for, whose followers are told', function () {
    Notification::fake();
    ['main' => $main, 'second' => $second, 'follower' => $follower, 'organizer' => $organizer] = organizerCast();
    $event = Event::factory()->public()->create(['user_id' => $main->id, 'followers_notified_at' => now()->subDay()]);

    $this->actingAs($second)->get("/events/{$event->id}/edit")->assertForbidden();

    $this->actingAs($main)->put("/events/{$event->id}", eventFormOf($event, ['organizer_id' => $organizer->id]))
        ->assertRedirect("/events/{$event->id}");

    expect($event->fresh())->organizer_id->toBe($organizer->id)->user_id->toBe($main->id);
    Notification::assertSentToTimes($follower, FollowedUserPublishedEvent::class, 1);
    // The organizer's other spokespersons host it too now.
    $this->actingAs($second)->get("/events/{$event->id}/edit")->assertOk();

    // Saving it again without a change of host tells nobody anything.
    $this->actingAs($main)->put("/events/{$event->id}", eventFormOf($event, ['organizer_id' => $organizer->id, 'name' => 'Renamed']))->assertRedirect();
    Notification::assertSentToTimes($follower, FollowedUserPublishedEvent::class, 1);
});

test('a spokesperson who takes an organizer\'s event as their own, or moves it, stands for it from then on', function () {
    ['main' => $main, 'second' => $second, 'organizer' => $organizer] = organizerCast();
    $secondsOwn = Organizer::factory()->runBy($second)->create();
    $event = Event::factory()->create(['user_id' => $main->id, 'organizer_id' => $organizer->id]);
    $moved = Event::factory()->create(['user_id' => $main->id, 'organizer_id' => $organizer->id]);

    // An empty host is the person saving the form.
    $this->actingAs($second)->put("/events/{$event->id}", eventFormOf($event, ['organizer_id' => '']))->assertRedirect();
    $this->actingAs($second)->put("/events/{$moved->id}", eventFormOf($moved, ['organizer_id' => $secondsOwn->id]))->assertRedirect();

    expect($event->fresh())->organizer_id->toBeNull()->user_id->toBe($second->id)
        ->and($moved->fresh())->organizer_id->toBe($secondsOwn->id)->user_id->toBe($second->id);
    $this->actingAs($main)->get("/events/{$event->id}/edit")->assertForbidden();
    $this->actingAs($main)->get("/events/{$moved->id}/edit")->assertForbidden();
});

test('an event cannot be moved to an organizer its host does not speak for', function () {
    ['main' => $main, 'stranger' => $stranger, 'organizer' => $organizer] = organizerCast();
    $foreign = Organizer::factory()->runBy($stranger)->create();
    $event = Event::factory()->create(['user_id' => $main->id, 'organizer_id' => $organizer->id]);

    $this->actingAs($main)->put("/events/{$event->id}", eventFormOf($event, ['organizer_id' => $foreign->id]))->assertForbidden();
    $this->actingAs($main)->put("/events/{$event->id}", eventFormOf($event, ['organizer_id' => 999999]))->assertSessionHasErrors('organizer_id');

    expect($event->fresh())->organizer_id->toBe($organizer->id)->user_id->toBe($main->id);
});

test('an event saved without a host keeps the one it has, and one that is over is moved quietly', function () {
    Notification::fake();
    ['main' => $main, 'second' => $second, 'follower' => $follower, 'organizer' => $organizer] = organizerCast();
    $event = Event::factory()->public()->create(['user_id' => $main->id, 'organizer_id' => $organizer->id]);
    $past = Event::factory()->public()->create(['user_id' => $main->id, 'starts_at' => now()->subWeek(), 'ends_at' => now()->subWeek()->addHours(2)]);

    $this->actingAs($second)->put("/events/{$event->id}", eventFormOf($event, ['name' => 'Renamed']))->assertRedirect();
    $this->actingAs($main)->put("/events/{$past->id}", eventFormOf($past, ['organizer_id' => $organizer->id]))->assertRedirect();

    expect($event->fresh())->organizer_id->toBe($organizer->id)->user_id->toBe($main->id)->name->toBe('Renamed')
        ->and($past->fresh())->organizer_id->toBe($organizer->id);
    Notification::assertNotSentTo($follower, FollowedUserPublishedEvent::class);
});
