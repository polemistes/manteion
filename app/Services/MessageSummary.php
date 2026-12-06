<?php

namespace App\Services;

use App\Models\Message;
use App\Models\Reaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The message shapes the chat sends: `for()` is what the conversation page
 * renders for one viewer (initial load, older and newer pages, a sent
 * message's response); `broadcast()` is the viewer-agnostic version sent
 * over the conversation channel, from which each client derives `for()`'s
 * viewer-specific fields itself.
 */
class MessageSummary
{
    /**
     * How much of a message the conversation list and in-app toasts show.
     */
    public const PREVIEW_LENGTH = 120;

    /**
     * How much of a message is quoted over an answer to it.
     */
    public const QUOTE_LENGTH = 160;

    /**
     * What a message must have loaded to be shaped here without a query
     * per message.
     *
     * @var list<string>
     */
    public const RELATIONS = ['sender', 'reactions', 'seenBy', 'pictures', 'replyTo.sender', 'replyTo.pictures'];

    /**
     * @return array{id: int, body: string|null, pictures: list<array{id: int, url: string, thumb_url: string, width: int|null, height: int|null}>, is_deleted: bool, created_at: string, sender: array{id: int, name: string, username: string, avatar_url: string|null}, is_mine: bool, can_delete: bool, can_report: bool, reactions: array<int, array{emoji: string, count: int, reacted: bool}>, seen_by: list<array{id: int, name: string, avatar_url: string|null}>, reply_to: array{id: int, sender: array{id: int, name: string}, body: string|null, picture_count: int, thumb_url: string|null, is_deleted: bool}|null}
     */
    public static function for(Message $message, User $viewer): array
    {
        return [
            'id' => $message->id,
            'body' => $message->visibleBody(),
            'pictures' => $message->picturesPresentation(),
            'is_deleted' => $message->is_deleted,
            'created_at' => $message->created_at->toIso8601String(),
            'sender' => self::sender($message),
            'is_mine' => $message->user_id === $viewer->id,
            'can_delete' => ! $message->is_deleted && Gate::forUser($viewer)->allows('delete', $message),
            'can_report' => ! $message->is_deleted && $message->user_id !== $viewer->id,
            'reactions' => Reaction::summarize($message->reactions, $viewer),
            'seen_by' => self::seenBy($message),
            'reply_to' => self::quote($message),
        ];
    }

    /**
     * The same message for everyone in the conversation at once: who
     * reacted is listed instead of whether the viewer did.
     *
     * @return array{id: int, conversation_id: int, body: string|null, pictures: list<array{id: int, url: string, thumb_url: string, width: int|null, height: int|null}>, is_deleted: bool, created_at: string, sender: array{id: int, name: string, username: string, avatar_url: string|null}, reactions: array<int, array{emoji: string, count: int, user_ids: array<int, int>}>, seen_by: list<array{id: int, name: string, avatar_url: string|null}>, reply_to: array{id: int, sender: array{id: int, name: string}, body: string|null, picture_count: int, thumb_url: string|null, is_deleted: bool}|null}
     */
    public static function broadcast(Message $message): array
    {
        // In Reaction::summarize's order (most used first, ties in the
        // order they first appeared), so a live update lines up with what
        // a page load shows.
        $reactions = $message->reactions
            ->sortBy('id')
            ->groupBy('emoji')
            ->map(fn (EloquentCollection $group, string $emoji) => [
                'emoji' => $emoji,
                'count' => $group->count(),
                'user_ids' => $group->map(fn (Reaction $reaction) => $reaction->user_id)->values()->all(),
                'first_id' => $group->min('id'),
            ])
            ->sortBy([['count', 'desc'], ['first_id', 'asc']])
            ->map(fn (array $summary) => ['emoji' => $summary['emoji'], 'count' => $summary['count'], 'user_ids' => $summary['user_ids']])
            ->values()
            ->all();

        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'body' => $message->visibleBody(),
            'pictures' => $message->picturesPresentation(),
            'is_deleted' => $message->is_deleted,
            'created_at' => $message->created_at->toIso8601String(),
            'sender' => self::sender($message),
            'reactions' => $reactions,
            'seen_by' => self::seenBy($message),
            'reply_to' => self::quote($message),
        ];
    }

    /**
     * Who marked the message as seen on purpose, oldest first.
     *
     * @return list<array{id: int, name: string, avatar_url: string|null}>
     */
    private static function seenBy(Message $message): array
    {
        return array_values($message->seenBy
            ->map(fn (User $person) => [
                'id' => $person->id,
                'name' => $person->name,
                'avatar_url' => $person->avatar_url,
            ])
            ->all());
    }

    /**
     * The message this one answers, as the small quote shown over it: who
     * wrote it, the start of its text, and its first picture. Read from the
     * original every time and never copied, so a deleted message's words
     * and pictures are gone from the answers to it as well. Null for a
     * message that answers nothing.
     *
     * @return array{id: int, sender: array{id: int, name: string}, body: string|null, picture_count: int, thumb_url: string|null, is_deleted: bool}|null
     */
    private static function quote(Message $message): ?array
    {
        $original = $message->replyTo;

        if ($original === null) {
            return null;
        }

        $body = $original->visibleBody();
        $pictures = $original->picturesPresentation();

        return [
            'id' => $original->id,
            'sender' => ['id' => $original->sender->id, 'name' => $original->sender->name],
            'body' => $body === null ? null : Str::limit(Str::squish($body), self::QUOTE_LENGTH, '…'),
            'picture_count' => count($pictures),
            'thumb_url' => $pictures[0]['thumb_url'] ?? null,
            'is_deleted' => $original->is_deleted,
        ];
    }

    /**
     * The message on one line and cut to the given length, for lists,
     * toasts and pushes: its text, or "📷 Photo" ("📷 3 photos") for
     * pictures without words (in `$locale`, else the current one); a
     * caption gets the camera in front. Null for a wiped delete.
     */
    public static function preview(Message $message, int $length = self::PREVIEW_LENGTH, ?string $locale = null): ?string
    {
        $body = $message->visibleBody();

        if ($body === null) {
            return null;
        }

        $pictures = $message->pictures->count();

        if ($pictures === 0) {
            return Str::limit(Str::squish($body), $length, '…');
        }

        $text = $body === '' ? trans_choice('chat.preview.photos', $pictures, [], $locale) : Str::squish($body);

        return Str::limit('📷 '.$text, $length, '…');
    }

    /**
     * @return array{id: int, name: string, username: string, avatar_url: string|null}
     */
    private static function sender(Message $message): array
    {
        return [
            'id' => $message->sender->id,
            'name' => $message->sender->name,
            'username' => $message->sender->username,
            'avatar_url' => $message->sender->avatar_url,
        ];
    }
}
