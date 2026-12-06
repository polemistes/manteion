<?php

use App\Enums\ConversationType;
use App\Events\MessageSent;
use App\Events\MessageUpdated;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use App\Services\MessageSummary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A direct conversation between the two users.
 */
function replyChat(User $user, User $other): Conversation
{
    $conversation = Conversation::factory()->create(['type' => ConversationType::Direct, 'creator_id' => $user->id]);
    ConversationParticipant::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $user->id]);
    ConversationParticipant::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $other->id]);

    return $conversation;
}

test('a message can answer an earlier one, and comes back with that one quoted', function () {
    $user = User::factory()->create();
    $other = User::factory()->create(['name' => 'Bjørn']);
    $conversation = replyChat($user, $other);
    $original = Message::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $other->id, 'body' => "Pizza\ntonight?"]);

    $response = $this->actingAs($user)->postJson("/messages/{$conversation->id}/send", ['body' => 'Yes!', 'reply_to_id' => $original->id]);

    $response->assertCreated()->assertJsonPath('message.reply_to', [
        'id' => $original->id,
        'sender' => ['id' => $other->id, 'name' => 'Bjørn'],
        'body' => 'Pizza tonight?',
        'picture_count' => 0,
        'thumb_url' => null,
        'is_deleted' => false,
    ]);
    $this->assertDatabaseHas('messages', ['body' => 'Yes!', 'reply_to_id' => $original->id]);
});

test('a message that answers nothing says so', function () {
    $user = User::factory()->create();
    $conversation = replyChat($user, User::factory()->create());

    $this->actingAs($user)->postJson("/messages/{$conversation->id}/send", ['body' => 'Hello'])
        ->assertCreated()
        ->assertJsonPath('message.reply_to', null);
});

test('a message cannot answer one from another conversation, or one that does not exist', function () {
    $user = User::factory()->create();
    $conversation = replyChat($user, User::factory()->create());
    $elsewhere = Message::factory()->create(['conversation_id' => replyChat($user, User::factory()->create())->id, 'user_id' => $user->id]);

    $this->actingAs($user)->postJson("/messages/{$conversation->id}/send", ['body' => 'Yes!', 'reply_to_id' => $elsewhere->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reply_to_id']);
    $this->actingAs($user)->postJson("/messages/{$conversation->id}/send", ['body' => 'Yes!', 'reply_to_id' => $elsewhere->id + 1000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reply_to_id']);

    expect(Message::query()->where('conversation_id', $conversation->id)->count())->toBe(0);
});

test('a long message is quoted by its beginning, a picture by its first thumbnail', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $conversation = replyChat($user, $other);
    $long = Message::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $other->id, 'body' => str_repeat('word ', 100)]);
    $photos = Message::factory()->withPictures(3)->create(['conversation_id' => $conversation->id, 'user_id' => $other->id, 'body' => '']);
    $toLong = Message::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $user->id, 'reply_to_id' => $long->id]);
    $toPhotos = Message::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $user->id, 'reply_to_id' => $photos->id]);

    $quote = MessageSummary::for($toLong, $user)['reply_to'];
    expect(mb_strlen($quote['body']))->toBeLessThanOrEqual(MessageSummary::QUOTE_LENGTH + 1)->toBeGreaterThan(100);
    expect($quote['body'])->toEndWith('…');

    expect(MessageSummary::for($toPhotos, $user)['reply_to'])
        ->body->toBe('')
        ->picture_count->toBe(3)
        ->thumb_url->toBe($photos->picturesPresentation()[0]['thumb_url']);
});

test('deleting a message takes its words and pictures out of the answers to it', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $conversation = replyChat($user, $other);
    $original = Message::factory()->withPictures()->create(['conversation_id' => $conversation->id, 'user_id' => $user->id, 'body' => 'Secret plans']);
    Message::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $other->id, 'body' => 'Noted', 'reply_to_id' => $original->id]);

    $this->actingAs($user)->deleteJson("/messages/{$conversation->id}/messages/{$original->id}")->assertNoContent();

    $this->actingAs($other)->get("/messages/{$conversation->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('messages.1.body', 'Noted')
            ->where('messages.1.reply_to', [
                'id' => $original->id,
                'sender' => ['id' => $user->id, 'name' => $user->name],
                'body' => null,
                'picture_count' => 0,
                'thumb_url' => null,
                'is_deleted' => true,
            ]));
});

test('an answer is broadcast with its quote, the same for everyone', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $conversation = replyChat($user, $other);
    $original = Message::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $other->id, 'body' => 'Pizza tonight?']);
    Event::fake([MessageSent::class]);

    $this->actingAs($user)->postJson("/messages/{$conversation->id}/send", ['body' => 'Yes!', 'reply_to_id' => $original->id])->assertCreated();

    Event::assertDispatched(MessageSent::class, fn (MessageSent $event) => $event->broadcastWith()['message']['reply_to'] === [
        'id' => $original->id,
        'sender' => ['id' => $other->id, 'name' => $other->name],
        'body' => 'Pizza tonight?',
        'picture_count' => 0,
        'thumb_url' => null,
        'is_deleted' => false,
    ]);
    expect((new MessageUpdated($original))->broadcastWith()['message']['reply_to'])->toBeNull();
});

test('a thread full of answers is read in the same number of queries as one with a single answer', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $conversation = replyChat($user, $other);
    $original = Message::factory()->withPictures()->create(['conversation_id' => $conversation->id, 'user_id' => $other->id]);
    $answer = fn () => Message::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $user->id, 'reply_to_id' => $original->id]);
    $queriesToRead = function () use ($user, $conversation, $original): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->getJson("/messages/{$conversation->id}/messages?after={$original->id}")->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $answer();
    $withOne = $queriesToRead();

    foreach (range(1, 8) as $ignored) {
        $answer();
    }

    expect($queriesToRead())->toBe($withOne);
});
