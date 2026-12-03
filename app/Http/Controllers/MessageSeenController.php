<?php

namespace App\Http\Controllers;

use App\Events\MessageUpdated;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\MessageSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageSeenController extends Controller
{
    /**
     * The reader marks someone else's message as seen, on purpose: the only
     * "Seen" there is (no read receipts happen by themselves). It shows under
     * the message to everyone in the conversation, the reader included, and
     * reaches the others' open threads live; nothing else tells them (no
     * push, Activity, badge, sound or unread count). Marking twice changes
     * nothing.
     */
    public function store(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        $user = $request->user();
        $this->authorizeMark($request, $conversation, $message);

        $message->seenBy()->syncWithoutDetaching([$user->id => ['created_at' => now()]]);

        return $this->changed($message, $user);
    }

    /** The reader takes their mark back. */
    public function destroy(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        $user = $request->user();
        $this->authorizeMark($request, $conversation, $message);

        $message->seenBy()->detach($user->id);

        return $this->changed($message, $user);
    }

    private function authorizeMark(Request $request, Conversation $conversation, Message $message): void
    {
        $user = $request->user();

        // Staff may read a conversation for moderation; this is taking part.
        abort_unless($conversation->isVisibleTo($user), 403);
        abort_unless($message->conversation_id === $conversation->id, 404);
        abort_if($message->user_id === $user->id || $message->is_deleted, 403);
    }

    private function changed(Message $message, User $user): JsonResponse
    {
        $message->load(['sender', 'reactions', 'seenBy']);

        broadcast(new MessageUpdated($message))->toOthers();

        return response()->json(['message' => MessageSummary::for($message, $user)]);
    }
}
