<?php

use App\Models\ContactTagPreference;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Event;
use App\Models\EventImage;
use App\Models\Friendship;
use App\Models\Leaflet;
use App\Models\Message;
use App\Models\Organizer;
use App\Models\Picture;
use App\Models\ProblemReport;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Download the signed-in user's export and open it.
 *
 * @return array{data: array<string, mixed>, files: list<string>, raw: string}
 */
function downloadExport(User $user): array
{
    $response = test()->actingAs($user)->get('/settings/account/export');
    $response->assertOk()->assertDownload();

    $zipPath = tempnam(sys_get_temp_dir(), 'export-test-');
    file_put_contents($zipPath, file_get_contents($response->baseResponse->getFile()->getPathname()));

    $zip = new ZipArchive;
    $zip->open($zipPath);
    $files = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $files[] = $zip->getNameIndex($i);
    }

    $raw = $zip->getFromName('data.json');
    $zip->close();
    unlink($zipPath);

    return ['data' => json_decode($raw, true), 'files' => $files, 'raw' => $raw];
}

test('a user downloads their own data and files, without secrets or other people’s messages', function () {
    Storage::fake('local');
    Storage::fake('public');

    $user = User::factory()->create(['name' => 'Ada Lovelace', 'avatar_path' => 'avatars/ada.jpg']);
    Storage::disk('public')->put('avatars/ada.jpg', 'avatar');

    $event = Event::factory()->create(['user_id' => $user->id, 'name' => 'Engine night']);
    EventImage::factory()->create(['event_id' => $event->id, 'path' => 'events/engine.jpg']);
    Storage::disk('local')->put('events/engine.jpg', 'cover');

    $leaflet = Leaflet::factory()->create(['user_id' => $user->id, 'body' => 'Lending a loom.']);
    $picture = Picture::factory()->create(['leaflet_id' => $leaflet->id, 'path' => 'pictures/loom.jpg']);
    Storage::disk('local')->put('pictures/loom.jpg', 'loom');

    $friend = User::factory()->create(['name' => 'Charles Babbage', 'username' => 'charles']);
    Friendship::factory()->accepted()->create(['requester_id' => $user->id, 'addressee_id' => $friend->id]);

    $conversation = Conversation::factory()->create();
    ConversationParticipant::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $user->id]);
    ConversationParticipant::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $friend->id]);
    Message::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $user->id, 'body' => 'Shall we meet?']);
    Message::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $friend->id, 'body' => 'Charles’s own words']);

    ProblemReport::factory()->for($user)->create(['body' => 'The map is blank.']);

    ContactTagPreference::factory()->create(['user_id' => $user->id, 'contact_user_id' => $friend->id, 'tag_id' => null]);
    $user->leafletMutedContacts()->attach($friend->id);
    $forwarded = Event::factory()->public()->create(['user_id' => $friend->id, 'name' => 'Difference engine demo']);
    $user->forwardedEvents()->attach($forwarded->id);

    ['data' => $data, 'files' => $files, 'raw' => $raw] = downloadExport($user);

    expect($data['account']['name'])->toBe('Ada Lovelace')
        ->and($data['account']['email'])->toBe($user->email)
        ->and($data['events_hosted'][0]['name'])->toBe('Engine night')
        ->and($data['events_hosted'][0]['pictures'])->toBe(["files/events/{$event->id}/1.jpg"])
        ->and($data['leaflets'][0]['pictures'])->toBe(["files/pictures/{$picture->id}.jpg"])
        ->and($data['friendships'][0]['with'])->toBe(['name' => 'Charles Babbage', 'username' => 'charles'])
        ->and($data['conversations'][0]['messages_you_sent'][0]['body'])->toBe('Shall we meet?')
        ->and($data['problem_reports'][0]['body'])->toBe('The map is blank.')
        ->and($data['mutes']['events'][0]['who'])->toBe(['name' => 'Charles Babbage', 'username' => 'charles'])
        ->and($data['mutes']['events'][0]['category'])->toBeNull()
        ->and($data['mutes']['leaflets'])->toBe([['name' => 'Charles Babbage', 'username' => 'charles']])
        ->and($data['events_forwarded'][0]['event_id'])->toBe($forwarded->id)
        ->and($data['events_forwarded'][0]['event'])->toBe('Difference engine demo')
        ->and($data['events_forwarded'][0]['forwarded_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/')
        ->and($files)->toContain('data.json', 'files/avatar.jpg', "files/events/{$event->id}/1.jpg", "files/pictures/{$picture->id}.jpg");

    expect($raw)->not->toContain('Charles’s own words')
        ->and($raw)->not->toContain($user->password)
        ->and($raw)->not->toContain('remember_token');
});

test('the export needs an account', function () {
    $this->get('/settings/account/export')->assertRedirect('/login');
});

test('the export holds what the person keeps for their event lists', function () {
    $user = User::factory()->create(['event_list_settings' => [
        'where' => 'place',
        'place' => ['label' => 'Bergen', 'latitude' => 60.391, 'longitude' => 5.322],
        'within_km' => 50,
        'tags' => ['music'],
        'forwards_in_list' => false,
    ]]);

    expect(downloadExport($user)['data']['account']['settings']['event_lists'])->toBe([
        'where' => 'place',
        'place' => ['label' => 'Bergen', 'latitude' => 60.391, 'longitude' => 5.322],
        'within_km' => 50,
        'tags' => ['music'],
        'forwards_in_list' => false,
    ]);
});

test('the export lists the organizers whose events the person hides', function () {
    $user = User::factory()->create();
    $organizer = Organizer::factory()->runBy(User::factory()->create())->create(['name' => 'Kafé Hærverk', 'handle' => 'haerverk']);
    $user->mutedOrganizers()->attach($organizer->id);

    $organizers = downloadExport($user)['data']['mutes']['organizers'];

    expect($organizers)->toHaveCount(1)
        ->and($organizers[0]['name'])->toBe('Kafé Hærverk')
        ->and($organizers[0]['handle'])->toBe('haerverk')
        ->and($organizers[0]['since'])->toMatch('/^\d{4}-\d{2}-\d{2}T/');
});
