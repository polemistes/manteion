<?php

use App\Enums\FriendshipStatus;
use App\Jobs\NotifyFollowersOfEvent;
use App\Models\ContactTagPreference;
use App\Models\Event;
use App\Models\Follow;
use App\Models\Friendship;
use App\Models\Tag;
use App\Models\User;
use App\Notifications\FollowedUserPublishedEvent;
use App\Notifications\NewFollower;
use App\Services\EventFeedQuery;
use Illuminate\Support\Facades\Notification;

function makeFriends(User $requester, User $addressee): Friendship
{
    return Friendship::factory()->accepted()->create(['requester_id' => $requester->id, 'addressee_id' => $addressee->id]);
}

test('a friends public event reaches you as if you followed them', function () {
    $owner = User::factory()->create();
    $friend = User::factory()->create();
    makeFriends($friend, $owner);
    $public = Event::factory()->public()->create(['user_id' => $owner->id]);
    $private = Event::factory()->create(['user_id' => $owner->id]);

    $visible = (new EventFeedQuery($friend))->visible()->pluck('events.id');

    expect($visible)->toContain($public->id)->not->toContain($private->id)
        ->and($public->isVisibleTo($friend))->toBeTrue()
        ->and($private->isVisibleTo($friend))->toBeFalse();
});

test('a friend you muted stays out of your feed, but their public events still open', function () {
    $owner = User::factory()->create();
    $friend = User::factory()->create();
    makeFriends($owner, $friend);
    ContactTagPreference::factory()->create(['user_id' => $friend->id, 'contact_user_id' => $owner->id, 'tag_id' => null]);
    $public = Event::factory()->public()->create(['user_id' => $owner->id]);

    expect((new EventFeedQuery($friend))->visible()->pluck('events.id'))->not->toContain($public->id);

    $this->actingAs($friend)->get("/events/{$public->id}")->assertOk();
});

test('an open friend request brings nothing of the other persons public events', function (string $status) {
    // Public events closed to strangers, as before 2026-12-03 (config/events.php).
    config(['events.public_open_to_all' => false]);

    $owner = User::factory()->create();
    $other = User::factory()->create();
    Friendship::factory()->create(['requester_id' => $owner->id, 'addressee_id' => $other->id, 'status' => $status]);
    $public = Event::factory()->public()->create(['user_id' => $owner->id]);

    expect((new EventFeedQuery($other))->visible()->pluck('events.id'))->not->toContain($public->id)
        ->and($public->isVisibleTo($other))->toBeFalse()
        ->and($other->isFriendsWith($owner))->toBeFalse()
        ->and($owner->isFriendsWith($other))->toBeFalse();
})->with([FriendshipStatus::Pending->value, FriendshipStatus::Declined->value]);

test('friends hear about a new public event unless they muted it', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $friend = User::factory()->create();
    $mutedFriend = User::factory()->create();
    $tagMutedFriend = User::factory()->create();
    $follower = User::factory()->create();
    makeFriends($owner, $friend);
    makeFriends($mutedFriend, $owner);
    makeFriends($owner, $tagMutedFriend);
    Follow::factory()->create(['follower_id' => $follower->id, 'followed_id' => $owner->id]);
    $music = Tag::factory()->create(['name' => 'music']);
    ContactTagPreference::factory()->create(['user_id' => $mutedFriend->id, 'contact_user_id' => $owner->id, 'tag_id' => null]);
    ContactTagPreference::factory()->create(['user_id' => $tagMutedFriend->id, 'contact_user_id' => $owner->id, 'tag_id' => $music->id]);
    $event = Event::factory()->public()->create(['user_id' => $owner->id]);
    $event->tags()->attach($music);

    (new NotifyFollowersOfEvent($event))->handle();

    Notification::assertSentToTimes($friend, FollowedUserPublishedEvent::class, 1);
    Notification::assertSentToTimes($follower, FollowedUserPublishedEvent::class, 1);
    Notification::assertNotSentTo($mutedFriend, FollowedUserPublishedEvent::class);
    Notification::assertNotSentTo($tagMutedFriend, FollowedUserPublishedEvent::class);
});

test('accepting a friendship takes up the follows between the two, with their notifications', function () {
    $requester = User::factory()->create();
    $addressee = User::factory()->privateFollow()->create();
    $bystander = User::factory()->create();

    $this->actingAs($requester)->post('/follows', ['user_id' => $addressee->id])->assertRedirect();
    $this->actingAs($addressee)->post('/follows', ['user_id' => $requester->id])->assertRedirect();
    $this->actingAs($bystander)->post('/follows', ['user_id' => $addressee->id])->assertRedirect();
    $friendship = Friendship::factory()->create(['requester_id' => $requester->id, 'addressee_id' => $addressee->id]);

    $this->actingAs($addressee)->patch("/friendships/{$friendship->id}", ['action' => 'accept'])->assertRedirect();

    expect(Follow::query()->where('followed_id', $addressee->id)->pluck('follower_id')->all())->toBe([$bystander->id])
        ->and(Follow::query()->where('followed_id', $requester->id)->exists())->toBeFalse()
        ->and($addressee->notifications()->where('type', NewFollower::class)->count())->toBe(1)
        ->and($requester->notifications()->where('type', NewFollower::class)->exists())->toBeFalse();
});

test('declining a friendship leaves the follows alone', function () {
    $requester = User::factory()->create();
    $addressee = User::factory()->create();
    Follow::factory()->create(['follower_id' => $requester->id, 'followed_id' => $addressee->id]);
    $friendship = Friendship::factory()->create(['requester_id' => $requester->id, 'addressee_id' => $addressee->id]);

    $this->actingAs($addressee)->patch("/friendships/{$friendship->id}", ['action' => 'decline'])->assertRedirect();

    expect(Follow::query()->where('follower_id', $requester->id)->exists())->toBeTrue();
});

test('a friend cannot be followed', function () {
    $user = User::factory()->create();
    $friend = User::factory()->create();
    makeFriends($friend, $user);

    $this->actingAs($user)->post('/follows', ['user_id' => $friend->id])->assertInvalid(['user_id']);

    expect(Follow::query()->exists())->toBeFalse();
});

test('a profile offers muting to anyone but its owner, with what is muted so far', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    $stranger = User::factory()->create();
    makeFriends($viewer, $friend);
    $music = Tag::factory()->create(['name' => 'music']);
    ContactTagPreference::factory()->create(['user_id' => $viewer->id, 'contact_user_id' => $friend->id, 'tag_id' => $music->id]);

    $this->actingAs($viewer)->get("/users/{$friend->id}")
        ->assertInertia(fn ($page) => $page
            ->where('mute.all', false)
            ->where('mute.tag_ids', [$music->id])
            ->has('categories'));

    $this->actingAs($viewer)->get("/users/{$stranger->id}")
        ->assertInertia(fn ($page) => $page
            ->where('mute', ['all' => false, 'tag_ids' => [], 'leaflets' => false])
            ->has('categories'));

    $this->actingAs($viewer)->get("/users/{$viewer->id}")
        ->assertInertia(fn ($page) => $page
            ->where('mute', null)
            ->where('categories', []));
});

test('the migration removes follows between friends and their notifications, and keeps the rest', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $c = User::factory()->create();
    makeFriends($a, $b);
    $between = Follow::factory()->create(['follower_id' => $b->id, 'followed_id' => $a->id]);
    $other = Follow::factory()->create(['follower_id' => $c->id, 'followed_id' => $a->id]);
    $a->notify(new NewFollower($between));
    $a->notify(new NewFollower($other));

    (require database_path('migrations/2026_12_03_020356_remove_follows_between_friends.php'))->up();

    expect(Follow::query()->pluck('id')->all())->toBe([$other->id])
        ->and($a->notifications()->get()->pluck('data.follow_id')->all())->toBe([$other->id]);
});
