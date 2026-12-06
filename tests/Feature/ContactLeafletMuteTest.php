<?php

use App\Models\Follow;
use App\Models\Friendship;
use App\Models\Leaflet;
use App\Models\Organizer;
use App\Models\User;

function leafletBodiesFor(User $viewer): array
{
    return collect(test()->actingAs($viewer)->get('/leaflets')->viewData('page')['props']['leaflets'])->pluck('body')->sort()->values()->all();
}

test('a muted friend’s and a muted followed person’s leaflets leave the feed, and unmuting brings them back', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    $followed = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    Follow::factory()->create(['follower_id' => $viewer->id, 'followed_id' => $followed->id]);

    Leaflet::factory()->friends()->create(['user_id' => $friend->id, 'body' => 'friend']);
    Leaflet::factory()->friendsAndFollowers()->create(['user_id' => $followed->id, 'body' => 'followed']);

    expect(leafletBodiesFor($viewer))->toBe(['followed', 'friend']);

    $this->actingAs($viewer)->put("/contacts/{$friend->id}/leaflet-mute")->assertRedirect();
    $this->actingAs($viewer)->put("/contacts/{$followed->id}/leaflet-mute")->assertRedirect();

    $this->assertDatabaseHas('contact_leaflet_mutes', ['user_id' => $viewer->id, 'contact_user_id' => $friend->id]);
    expect(leafletBodiesFor($viewer))->toBe([]);

    $this->actingAs($viewer)->delete("/contacts/{$friend->id}/leaflet-mute")->assertRedirect();

    expect(leafletBodiesFor($viewer))->toBe(['friend']);
});

test('muting twice keeps one row', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);

    $this->actingAs($viewer)->put("/contacts/{$friend->id}/leaflet-mute");
    $this->actingAs($viewer)->put("/contacts/{$friend->id}/leaflet-mute");

    expect($viewer->leafletMutedContacts()->count())->toBe(1);
});

test('a mute leaves the viewer’s own, official and organizers’ leaflets alone', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $organizer = Organizer::factory()->create();
    $organizer->followers()->attach($viewer->id);
    $viewer->leafletMutedContacts()->attach($friend->id);

    Leaflet::factory()->create(['user_id' => $viewer->id, 'body' => 'own']);
    Leaflet::factory()->official()->create(['user_id' => $friend->id, 'body' => 'official']);
    Leaflet::factory()->friendsAndFollowers()->create(['user_id' => $friend->id, 'organizer_id' => $organizer->id, 'body' => 'organizer']);
    Leaflet::factory()->friends()->create(['user_id' => $friend->id, 'body' => 'muted']);

    expect(leafletBodiesFor($viewer))->toBe(['official', 'organizer', 'own']);
});

test('a muted person’s leaflet still opens from a link', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $viewer->leafletMutedContacts()->attach($friend->id);
    $leaflet = Leaflet::factory()->friends()->create(['user_id' => $friend->id]);

    $this->actingAs($viewer)->get("/leaflets/{$leaflet->id}")->assertOk();
});

test('anyone but oneself can be muted, also a stranger', function () {
    $viewer = User::factory()->create();
    $stranger = User::factory()->create();
    $follower = User::factory()->create();
    Follow::factory()->create(['follower_id' => $follower->id, 'followed_id' => $viewer->id]);

    $this->actingAs($viewer)->put("/contacts/{$viewer->id}/leaflet-mute")->assertForbidden();
    $this->assertDatabaseCount('contact_leaflet_mutes', 0);

    $this->actingAs($viewer)->put("/contacts/{$stranger->id}/leaflet-mute")->assertRedirect();
    $this->actingAs($viewer)->put("/contacts/{$follower->id}/leaflet-mute")->assertRedirect();

    expect($viewer->leafletMutedContacts()->pluck('users.id')->sort()->values()->all())
        ->toBe(collect([$stranger->id, $follower->id])->sort()->values()->all());
});

test('the profile and the people page show the leaflet mute', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);

    $this->actingAs($viewer)->get("/users/{$friend->id}")
        ->assertInertia(fn ($page) => $page->where('mute.leaflets', false));
    $this->actingAs($viewer)->get('/contacts')
        ->assertInertia(fn ($page) => $page->where('friends.0.leaflets_muted', false));

    $viewer->leafletMutedContacts()->attach($friend->id);

    $this->actingAs($viewer)->get("/users/{$friend->id}")
        ->assertInertia(fn ($page) => $page->where('mute.leaflets', true)->where('mute.all', false));
    $this->actingAs($viewer)->get('/contacts')
        ->assertInertia(fn ($page) => $page->where('friends.0.leaflets_muted', true)->where('friends.0.muted', false));
});

test('the muted person cannot tell from their own pages', function () {
    $viewer = User::factory()->create();
    $friend = User::factory()->create();
    Friendship::factory()->accepted()->create(['requester_id' => $viewer->id, 'addressee_id' => $friend->id]);
    $viewer->leafletMutedContacts()->attach($friend->id);

    $this->actingAs($friend)->get("/users/{$viewer->id}")
        ->assertInertia(fn ($page) => $page->where('mute.leaflets', false));
    $this->actingAs($friend)->get('/contacts')
        ->assertInertia(fn ($page) => $page->where('friends.0.leaflets_muted', false));
});
