<?php

use App\Models\Tag;
use App\Models\User;

/*
 * What a person keeps for their event lists (User::eventListSettings),
 * saved through PUT events/all/preferences. A GET never writes them.
 */

test('nothing stored means anywhere, 25 km once a point is picked, no categories, and forwards in the list', function () {
    expect(User::factory()->create()->eventListSettings())->toBe([
        'where' => 'anywhere',
        'place' => null,
        'within_km' => 25,
        'tags' => [],
        'forwards_in_list' => true,
    ]);
});

test('a picked place is stored to three decimals, starts at 25 km, and the list comes back with its own query', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put('/events/all/preferences', [
            'where' => 'place',
            'place' => ['label' => 'Kristiansund', 'latitude' => 63.110512, 'longitude' => 7.727934],
            'list' => ['when' => 'week', 'order' => 'time', 'q' => ''],
        ])
        ->assertRedirect('/events/all?when=week&order=time');

    expect($user->fresh()->eventListSettings())->toMatchArray([
        'where' => 'place',
        'place' => ['label' => 'Kristiansund', 'latitude' => 63.111, 'longitude' => 7.728],
        'within_km' => 25,
    ]);
});

test('"Near me" keeps only the choice, never a position', function () {
    $user = User::factory()->create(['event_list_settings' => [
        'where' => 'place',
        'place' => ['label' => 'Bergen', 'latitude' => 60.391, 'longitude' => 5.322],
        'within_km' => 100,
    ]]);

    $this->actingAs($user)
        ->put('/events/all/preferences', ['where' => 'near_me', 'within_km' => 10, 'list' => ['near_lat' => '59.913', 'near_lng' => '10.752']])
        ->assertRedirect('/events/all?near_lat=59.913&near_lng=10.752');

    $stored = $user->fresh()->event_list_settings;
    expect($stored)->toBe(['where' => 'near_me', 'within_km' => 10])
        ->and(json_encode($stored))->not->toContain('59.9');
});

test('anywhere drops the stored place; a distance, the categories and the forwards switch are kept as chosen', function () {
    $music = Tag::factory()->create(['name' => 'Music']);
    $user = User::factory()->create(['event_list_settings' => [
        'where' => 'place',
        'place' => ['label' => 'Bergen', 'latitude' => 60.391, 'longitude' => 5.322],
    ]]);

    $this->actingAs($user)->from('/settings/events')
        ->put('/events/all/preferences', ['where' => 'anywhere', 'within_km' => null, 'tags' => [$music->slug], 'forwards_in_list' => false])
        ->assertRedirect('/settings/events');

    expect($user->fresh()->eventListSettings())->toBe([
        'where' => 'anywhere',
        'place' => null,
        'within_km' => null,
        'tags' => [$music->slug],
        'forwards_in_list' => false,
    ]);
});

test('the preferences are validated', function (array $payload, string $field) {
    $music = Tag::factory()->create(['name' => 'Music']);
    Tag::factory()->create(['name' => 'Jazz', 'parent_id' => $music->id]);

    $this->actingAs(User::factory()->create())
        ->put('/events/all/preferences', $payload)
        ->assertSessionHasErrors($field);
})->with([
    'an unknown where' => [['where' => 'mars'], 'where'],
    'a place without its point' => [['where' => 'place', 'place' => ['label' => 'Oslo']], 'place.latitude'],
    'a place for near me' => [['where' => 'near_me', 'place' => ['label' => 'Oslo', 'latitude' => 1, 'longitude' => 1]], 'place'],
    'no place for place' => [['where' => 'place'], 'place'],
    'a latitude off the globe' => [['where' => 'place', 'place' => ['label' => 'X', 'latitude' => 91, 'longitude' => 1]], 'place.latitude'],
    'a distance not offered' => [['within_km' => 30], 'within_km'],
    'an unknown category' => [['tags' => ['nonsense']], 'tags.0'],
    'a subcategory' => [['tags' => ['jazz']], 'tags.0'],
    'a non-strict switch' => [['forwards_in_list' => 'no'], 'forwards_in_list'],
    'an unknown list key' => [['list' => ['tags' => 'x']], 'list'],
]);

test('opening the everyone list never writes the preferences, whatever the address carries', function () {
    $music = Tag::factory()->create(['name' => 'Music']);
    $user = User::factory()->create();

    $this->actingAs($user)->get('/events/all?tags[]='.$music->slug.'&near_lat=59.9&near_lng=10.7&within_km=5')->assertOk();
    $this->actingAs($user)->get('/events/all', ['Purpose' => 'prefetch'])->assertOk();

    expect($user->fresh()->event_list_settings)->toBeNull();
});

test('a guest cannot save preferences', function () {
    $this->put('/events/all/preferences', ['where' => 'anywhere'])->assertRedirect('/login');
});
