<?php

use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Follow;
use App\Models\Friendship;
use App\Models\Organizer;
use App\Models\User;

test('a user can view another users profile page with their bio and avatar', function () {
    $viewer = User::factory()->create();
    $target = User::factory()->create(['bio' => 'I build board games.']);

    $response = $this->actingAs($viewer)->get("/users/{$target->id}");

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('users/Show')
        ->where('profile.bio', 'I build board games.')
        ->where('profile.username', $target->username)
        ->where('friend_status', 'none')
        ->where('follow_status', 'none'));
});

test('the profile page reflects an existing friendship and follow', function () {
    $viewer = User::factory()->create();
    $target = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $target->id]);
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $target->id]);

    $response = $this->actingAs($viewer)->get("/users/{$target->id}");

    $response->assertInertia(fn ($page) => $page
        ->where('friend_status', 'friends')
        ->where('follow_status', 'following'));
});

test('a profile page shows the owners friends list to other viewers', function () {
    $viewer = User::factory()->create();
    $target = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $target->id, 'addressee_id' => $friend->id]);

    $response = $this->actingAs($viewer)->get("/users/{$target->id}");

    $response->assertInertia(fn ($page) => $page
        ->has('friends', 1)
        ->where('friends.0.id', $friend->id));
});

test('a profile page hides the friends list from other viewers when disabled, but not from the owner', function () {
    $viewer = User::factory()->create();
    $target = User::factory()->create(['show_friends_list' => false]);
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $target->id, 'addressee_id' => $friend->id]);

    $this->actingAs($viewer)->get("/users/{$target->id}")
        ->assertInertia(fn ($page) => $page->has('friends', 0));

    $this->actingAs($target)->get("/users/{$target->id}")
        ->assertInertia(fn ($page) => $page->has('friends', 1));
});

test('a friend who opted out is excluded from friends list displays', function () {
    $viewer = User::factory()->create();
    $target = User::factory()->create();
    $visibleFriend = User::factory()->create();
    $hiddenFriend = User::factory()->create(['appear_in_friends_lists' => false]);
    Friendship::factory()->accepted()->create(['requester_id' => $target->id, 'addressee_id' => $visibleFriend->id]);
    Friendship::factory()->accepted()->create(['requester_id' => $target->id, 'addressee_id' => $hiddenFriend->id]);

    $response = $this->actingAs($viewer)->get("/users/{$target->id}");

    $response->assertInertia(fn ($page) => $page
        ->has('friends', 1)
        ->where('friends.0.id', $visibleFriend->id));
});

test('a profile lists the upcoming events of theirs the viewer may see', function () {
    $viewer = User::factory()->create();
    $owner = User::factory()->create();
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $owner->id]);

    $public = Event::factory()->public()->create(['user_id' => $owner->id, 'name' => 'Public', 'starts_at' => now()->addDays(2)]);
    $searchable = Event::factory()->searchable()->create(['user_id' => $owner->id, 'name' => 'Searchable', 'starts_at' => now()->addDays(3)]);
    $invited = Event::factory()->create(['user_id' => $owner->id, 'name' => 'Invited', 'starts_at' => now()->addDays(4)]);
    EventAttendee::factory()->create(['event_id' => $invited->id, 'user_id' => $viewer->id]);
    Event::factory()->create(['user_id' => $owner->id, 'name' => 'Private', 'starts_at' => now()->addDays(5)]);
    Event::factory()->public()->create(['user_id' => $owner->id, 'name' => 'Over', 'starts_at' => now()->subWeek()]);
    Event::factory()->public()->create(['user_id' => User::factory()->create()->id, 'name' => 'Someone else']);

    $this->actingAs($viewer)->get("/users/{$owner->id}")
        ->assertInertia(fn ($page) => $page
            ->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$public->id, $searchable->id, $invited->id])
            ->where('events.2.my_status', 'no_response'));
});

test('a profile counts the friends you have in common', function () {
    $viewer = User::factory()->create();
    $owner = User::factory()->create();
    $shared = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $shared->id]);
    Friendship::factory()->accepted()->create(['requester_id' => $owner->id, 'addressee_id' => $shared->id]);

    $this->actingAs($viewer)->get("/users/{$owner->id}")
        ->assertInertia(fn ($page) => $page->where('mutual_count', 1));

    $this->actingAs($owner)->get("/users/{$owner->id}")
        ->assertInertia(fn ($page) => $page->where('mutual_count', null));
});

test('a friend\'s profile lists the upcoming events they forward, but not to someone who only follows them', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    $follower = User::factory()->create();
    $host = User::factory()->create(['name' => 'Hanne Host']);
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    Follow::factory()->create(['follower_id' => $follower->id, 'followed_id' => $friend->id]);

    $forwarded = Event::factory()->public()->create(['user_id' => $host->id, 'starts_at' => now()->addDays(2)]);
    $byAnswer = Event::factory()->searchable()->create(['user_id' => $host->id, 'starts_at' => now()->addDays(3)]);
    $over = Event::factory()->public()->create(['user_id' => $host->id, 'starts_at' => now()->subWeek()]);
    $ownEvent = Event::factory()->public()->create(['user_id' => $friend->id, 'starts_at' => now()->addDays(4)]);
    $friend->forwardedEvents()->attach([$forwarded->id, $over->id, $ownEvent->id]);
    EventAttendee::factory()->attending()->create(['event_id' => $byAnswer->id, 'user_id' => $friend->id]);

    $this->actingAs($viewer)->get("/users/{$friend->id}")
        ->assertInertia(fn ($page) => $page
            ->where('forwarded', fn ($events) => collect($events)->pluck('id')->all() === [$forwarded->id, $byAnswer->id])
            ->where('forwarded.0.host', 'Hanne Host')
            ->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$ownEvent->id]));

    $this->actingAs($follower)->get("/users/{$friend->id}")
        ->assertInertia(fn ($page) => $page->where('forwarded', []));
});

test('a profile\'s hosted events include those they host as a listed spokesperson', function () {
    $viewer = User::factory()->create();
    $spokesperson = User::factory()->create();
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $spokesperson->id]);

    $listed = Organizer::factory()->withSpokesperson($spokesperson)->create(['name' => 'Kulturkirken']);
    $unlisted = Organizer::factory()->withSpokesperson($spokesperson)->create();
    $unlisted->memberships()->where('user_id', $spokesperson->id)->update(['listed' => false]);

    $own = Event::factory()->public()->create(['user_id' => $spokesperson->id, 'starts_at' => now()->addDays(2)]);
    $asOrganizer = Event::factory()->public()->create(['user_id' => $spokesperson->id, 'organizer_id' => $listed->id, 'starts_at' => now()->addDays(3)]);
    Event::factory()->public()->create(['user_id' => $spokesperson->id, 'organizer_id' => $unlisted->id, 'starts_at' => now()->addDays(4)]);

    $this->actingAs($viewer)->get("/users/{$spokesperson->id}")
        ->assertInertia(fn ($page) => $page
            ->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$own->id, $asOrganizer->id])
            ->where('events.0.organizer', null)
            ->where('events.1.organizer', 'Kulturkirken'));
});

test('a friend\'s forwarded events say when the viewer hosts one, and leave out what the friend hosts as a spokesperson', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $organizer = Organizer::factory()->withSpokesperson($friend)->create();

    $viewersEvent = Event::factory()->public()->create(['user_id' => $viewer->id, 'starts_at' => now()->addDays(2)]);
    $organizerEvent = Event::factory()->public()->create(['user_id' => $friend->id, 'organizer_id' => $organizer->id, 'starts_at' => now()->addDays(3)]);
    $friend->forwardedEvents()->attach([$viewersEvent->id, $organizerEvent->id]);

    $this->actingAs($viewer)->get("/users/{$friend->id}")
        ->assertInertia(fn ($page) => $page
            ->has('forwarded', 1)
            ->where('forwarded.0.id', $viewersEvent->id)
            ->where('forwarded.0.hosted_by_viewer', true)
            ->where('events', fn ($events) => collect($events)->pluck('id')->all() === [$organizerEvent->id]));
});
