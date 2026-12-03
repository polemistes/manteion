<?php

use App\Enums\ConversationType;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Event;
use App\Models\Friendship;
use App\Models\Message;
use App\Models\User;
use App\Notifications\InvitedToEvent;
use App\Services\BadgeCounts;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The app reads the tab pages ahead and shows that copy when a tab is
 * tapped (resources/js/lib/quickTabs.ts). The server then never hears of
 * the visit itself, so this only holds for pages that mark nothing as seen.
 */

dataset('tab pages', [
    'events' => ['/events', 'events/Index'],
    'leaflets' => ['/leaflets', 'leaflets/Index'],
    'messages' => ['/messages', 'messages/Index'],
    'contacts' => ['/contacts', 'contacts/Index'],
    'settings' => ['/settings', 'settings/Index'],
]);

/**
 * Someone with one of each thing a badge counts waiting for them.
 */
function userWithSomethingWaiting(): User
{
    $user = User::factory()->create();
    $friend = User::factory()->create();

    $user->notify(new InvitedToEvent(Event::factory()->create(), $friend));

    $conversation = Conversation::factory()->create(['type' => ConversationType::Direct, 'creator_id' => $friend->id]);
    ConversationParticipant::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $user->id]);
    ConversationParticipant::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $friend->id]);
    Message::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $friend->id]);

    Friendship::factory()->create(['requester_id' => User::factory()->create()->id, 'addressee_id' => $user->id]);

    return $user;
}

test('a tab page read ahead is the page itself', function (string $url, string $component) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get($url, ['Purpose' => 'prefetch'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component)->where('auth.user.id', $user->id));
})->with('tab pages');

test('opening a tab page marks nothing as seen, so a copy read ahead can stand in for the visit', function (string $url) {
    $user = userWithSomethingWaiting();
    $waiting = ['messages' => 1, 'activity' => 1, 'requests' => 1];

    expect(BadgeCounts::for($user))->toBe($waiting);

    $this->actingAs($user)->get($url)->assertOk();

    expect(BadgeCounts::for($user))->toBe($waiting);
})->with('tab pages');

test('only the tab pages are read ahead', function () {
    $source = file_get_contents(resource_path('js/lib/quickTabs.ts'));

    preg_match_all("/import \{ index as \w+ \} from '@\/routes\/([\w-]+)';/", $source, $matches);

    expect($matches[1])->toEqualCanonicalizing(['events', 'leaflets', 'messages', 'contacts', 'settings'])
        ->and($source)->not->toContain('@/routes/notifications');
});
