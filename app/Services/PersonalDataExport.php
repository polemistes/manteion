<?php

namespace App\Services;

use App\Models\ContactGroup;
use App\Models\ContactTagPreference;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\EventComment;
use App\Models\EventImage;
use App\Models\EventTemplate;
use App\Models\Follow;
use App\Models\Friendship;
use App\Models\Leaflet;
use App\Models\LeafletResponse;
use App\Models\Message;
use App\Models\Organizer;
use App\Models\Picture;
use App\Models\ProblemReport;
use App\Models\PushSubscription;
use App\Models\Reaction;
use App\Models\Report;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Everything Manteion keeps about one person, for "Download my data" (the
 * rights of access and portability): a zip with data.json and the files
 * they uploaded. Other people appear only as name and username, where
 * they are part of the person's own data (friends, conversations).
 * Secrets stay out: the password hash, tokens and push keys.
 */
class PersonalDataExport
{
    /**
     * Files to put in the zip: path in the zip => [disk, path on disk].
     *
     * @var array<string, array{string, string}>
     */
    private array $files = [];

    public function __construct(private User $user) {}

    /**
     * Write the zip to a temporary file and return its path.
     */
    public function writeZip(): string
    {
        $data = $this->data();
        $path = tempnam(sys_get_temp_dir(), 'manteion-export-');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export file.');
        }

        $zip->addFromString('data.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        foreach ($this->files as $name => [$disk, $file]) {
            if (Storage::disk($disk)->exists($file)) {
                $zip->addFile(Storage::disk($disk)->path($file), $name);
            }
        }

        $zip->close();

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $this->files = [];
        $user = $this->user;

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'email_verified_at' => $this->plain($user->email_verified_at),
                'bio' => $user->bio,
                'avatar' => $user->avatar_path ? $this->file('public', $user->avatar_path, 'files/avatar') : null,
                'role' => $this->plain($user->role),
                'locale' => $user->locale,
                'timezone' => $user->timezone,
                'created_at' => $this->plain($user->created_at),
                'suspended_at' => $this->plain($user->suspended_at),
                'settings' => [
                    'allow_public_follow' => $user->allow_public_follow,
                    'show_friends_list' => $user->show_friends_list,
                    'appear_in_friends_lists' => $user->appear_in_friends_lists,
                    'searchable' => $user->searchable,
                    'share_typing' => $user->share_typing,
                    'theme_mode' => $this->plain($user->theme_mode),
                    'theme_style' => $this->plain($user->theme_style),
                    'notifications' => $user->notificationSettings(),
                    'event_lists' => $user->eventListSettings(),
                ],
            ],
            'events_hosted' => $this->eventsHosted(),
            'event_answers' => $this->eventAnswers(),
            'events_forwarded' => $this->eventsForwarded(),
            'event_templates' => $this->eventTemplates(),
            'event_comments' => $this->eventComments(),
            'leaflets' => $this->leaflets(),
            'leaflet_responses' => LeafletResponse::query()->where('user_id', $user->id)->oldest()->get()
                ->map(fn (LeafletResponse $response) => [
                    'leaflet_id' => $response->leaflet_id,
                    'body' => $response->body,
                    'created_at' => $this->plain($response->created_at),
                ])->all(),
            'conversations' => $this->conversations(),
            'reactions' => Reaction::query()->where('user_id', $user->id)->oldest()->get()
                ->map(fn (Reaction $reaction) => [
                    'emoji' => $reaction->emoji,
                    'on' => $reaction->reactable_type,
                    'on_id' => $reaction->reactable_id,
                    'created_at' => $this->plain($reaction->created_at),
                ])->all(),
            'friendships' => $this->friendships(),
            'follows' => $this->follows(),
            'mutes' => $this->mutes(),
            'contact_groups' => ContactGroup::query()->where('user_id', $user->id)->with('members')->get()
                ->map(fn (ContactGroup $group) => [
                    'name' => $group->name,
                    'type' => $this->plain($group->type),
                    'members' => $group->members->map(fn (User $member) => $this->person($member))->all(),
                ])->all(),
            'organizers' => $user->organizers()->get()
                ->map(fn (Organizer $organizer) => [
                    'name' => $organizer->name,
                    'handle' => $organizer->handle,
                    'role' => $this->plain($organizer->pivot->role ?? null),
                ])->all(),
            'organizers_followed' => $user->followedOrganizers()->get()
                ->map(fn (Organizer $organizer) => ['name' => $organizer->name, 'handle' => $organizer->handle])->all(),
            'reports_filed' => Report::query()->where('reporter_id', $user->id)->oldest()->get()
                ->map(fn (Report $report) => [
                    'what' => $report->reportable_type,
                    'what_id' => $report->reportable_id,
                    'reason' => $report->reason,
                    'status' => $this->plain($report->status),
                    'created_at' => $this->plain($report->created_at),
                ])->all(),
            'problem_reports' => ProblemReport::query()->where('user_id', $user->id)->oldest()->get()
                ->map(fn (ProblemReport $problem) => [
                    'body' => $problem->body,
                    'page' => $problem->page_url,
                    'device' => $problem->device,
                    'created_at' => $this->plain($problem->created_at),
                    'resolved_at' => $this->plain($problem->resolved_at),
                ])->all(),
            'notifications' => $user->notifications()->oldest()->get()
                ->map(fn ($notification) => [
                    'type' => class_basename($notification->type),
                    'data' => $notification->data,
                    'read_at' => $this->plain($notification->read_at),
                    'created_at' => $this->plain($notification->created_at),
                ])->all(),
            'push_devices' => PushSubscription::query()
                ->where('subscribable_type', $user->getMorphClass())
                ->where('subscribable_id', $user->id)
                ->get()
                ->map(fn (PushSubscription $subscription) => [
                    'kind' => $this->plain($subscription->kind),
                    'device' => DeviceLabel::for($subscription->user_agent),
                    'created_at' => $this->plain($subscription->created_at),
                ])->all(),
            'sessions' => DB::table('sessions')->where('user_id', $user->id)->get()
                ->map(fn (object $session) => [
                    'ip_address' => $session->ip_address,
                    'browser' => $session->user_agent,
                    'last_activity' => date(DATE_ATOM, (int) $session->last_activity),
                ])->all(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eventsHosted(): array
    {
        return array_values(Event::query()->where('user_id', $this->user->id)->with('images')->oldest()->get()
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'name' => $event->name,
                'place' => $event->place,
                'city' => $event->city,
                'country' => $event->country,
                'latitude' => $event->latitude,
                'longitude' => $event->longitude,
                'description' => $event->description,
                'starts_at' => $this->plain($event->starts_at),
                'ends_at' => $this->plain($event->ends_at),
                'timezone' => $event->timezone,
                'visibility' => $this->plain($event->visibility),
                'deleted' => (bool) $event->is_deleted,
                'created_at' => $this->plain($event->created_at),
                'pictures' => $event->images->values()->map(fn (EventImage $image, int $index) => $this->file(
                    ImageProcessor::PRIVATE_DISK, $image->path, "files/events/{$event->id}/".($index + 1),
                ))->all(),
            ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eventAnswers(): array
    {
        return array_values(EventAttendee::query()->where('user_id', $this->user->id)->with('event')->oldest()->get()
            ->map(fn (EventAttendee $attendance) => [
                'event_id' => $attendance->event_id,
                'event' => $attendance->event?->name,
                'starts_at' => $this->plain($attendance->event?->starts_at),
                'answer' => $this->plain($attendance->status),
                'who_may_see_it' => $this->plain($attendance->attendance_visibility),
                'updated_at' => $this->plain($attendance->updated_at),
            ])->all());
    }

    /**
     * Events the user forwarded to their friends with the Forward button.
     * Forwarding by an answer friends may see is in event_answers.
     *
     * @return list<array<string, mixed>>
     */
    private function eventsForwarded(): array
    {
        return array_values($this->user->forwardedEvents()
            ->select(['events.*', 'event_forwards.created_at as forwarded_at'])
            ->withCasts(['forwarded_at' => 'datetime'])
            ->orderBy('event_forwards.created_at')
            ->get()
            ->map(fn (Event $event) => [
                'event_id' => $event->id,
                'event' => $event->name,
                'starts_at' => $this->plain($event->starts_at),
                'forwarded_at' => $this->plain($event->getAttribute('forwarded_at')),
            ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eventTemplates(): array
    {
        return array_values(EventTemplate::query()->where('user_id', $this->user->id)->oldest()->get()
            ->map(fn (EventTemplate $template) => [
                'name' => $template->name,
                'place' => $template->place,
                'city' => $template->city,
                'country' => $template->country,
                'description' => $template->description,
                'starts_time' => $template->starts_time,
                'ends_time' => $template->ends_time,
                'picture' => $template->image_path
                    ? $this->file(ImageProcessor::PRIVATE_DISK, $template->image_path, "files/templates/{$template->id}")
                    : null,
            ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eventComments(): array
    {
        return array_values(EventComment::query()->where('user_id', $this->user->id)->with(['event', 'pictures'])->oldest()->get()
            ->map(fn (EventComment $comment) => [
                'event_id' => $comment->event_id,
                'event' => $comment->event?->name,
                'body' => $comment->body,
                'deleted' => (bool) $comment->is_deleted,
                'created_at' => $this->plain($comment->created_at),
                'pictures' => $this->pictures($comment->pictures),
            ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function leaflets(): array
    {
        return array_values(Leaflet::query()->where('user_id', $this->user->id)->with('pictures')->oldest()->get()
            ->map(fn (Leaflet $leaflet) => [
                'id' => $leaflet->id,
                'body' => $leaflet->body,
                'visibility' => $this->plain($leaflet->visibility),
                'link' => $leaflet->link_url,
                'created_at' => $this->plain($leaflet->created_at),
                'pictures' => $this->pictures($leaflet->pictures),
            ])->all());
    }

    /**
     * The conversations the person is in, with who else is in them and the
     * messages the person sent there (others' messages are theirs).
     *
     * @return list<array<string, mixed>>
     */
    private function conversations(): array
    {
        $sent = Message::query()->where('user_id', $this->user->id)->with('pictures')->oldest()->get()
            ->groupBy('conversation_id');

        return array_values(Conversation::query()
            ->whereHas('participants', fn ($query) => $query->where('user_id', $this->user->id))
            ->with('participants.user')
            ->oldest()
            ->get()
            ->map(fn (Conversation $conversation) => [
                'id' => $conversation->id,
                'type' => $this->plain($conversation->type),
                'name' => $conversation->name,
                'participants' => $conversation->participants
                    ->filter(fn ($participant) => $participant->user !== null)
                    ->map(fn ($participant) => $this->person($participant->user))
                    ->values()->all(),
                'messages_you_sent' => ($sent->get($conversation->id) ?? collect())
                    ->map(fn (Message $message) => [
                        'body' => $message->body,
                        'deleted' => (bool) $message->is_deleted,
                        'sent_at' => $this->plain($message->created_at),
                        'pictures' => $this->pictures($message->pictures),
                    ])->values()->all(),
            ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function friendships(): array
    {
        return array_values(Friendship::query()
            ->where('requester_id', $this->user->id)
            ->orWhere('addressee_id', $this->user->id)
            ->with(['requester', 'addressee'])
            ->get()
            ->map(function (Friendship $friendship) {
                $youAsked = $friendship->requester_id === $this->user->id;
                $other = $youAsked ? $friendship->addressee : $friendship->requester;

                return [
                    'with' => $other ? $this->person($other) : null,
                    'you_asked' => $youAsked,
                    'status' => $this->plain($friendship->status),
                    'since' => $this->plain($friendship->created_at),
                ];
            })->all());
    }

    /**
     * @return array{following: list<array<string, mixed>>, followers: list<array<string, mixed>>}
     */
    private function follows(): array
    {
        $describe = fn (Follow $follow, ?User $other) => [
            'who' => $other ? $this->person($other) : null,
            'status' => $this->plain($follow->status),
            'since' => $this->plain($follow->created_at),
        ];

        return [
            'following' => array_values(Follow::query()->where('follower_id', $this->user->id)->with('followed')->get()
                ->map(fn (Follow $follow) => $describe($follow, $follow->followed))->all()),
            'followers' => array_values(Follow::query()->where('followed_id', $this->user->id)->with('follower')->get()
                ->map(fn (Follow $follow) => $describe($follow, $follow->follower))->all()),
        ];
    }

    /**
     * @param  Collection<int, Picture>  $pictures
     * @return list<string>
     */
    private function pictures(Collection $pictures): array
    {
        return array_values($pictures->map(fn (Picture $picture) => $this->file(
            ImageProcessor::PRIVATE_DISK, $picture->path, "files/pictures/{$picture->id}",
        ))->all());
    }

    /**
     * Queue a file for the zip and return its name there.
     */
    private function file(string $disk, string $path, string $nameWithoutExtension): string
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $name = $extension === '' ? $nameWithoutExtension : "{$nameWithoutExtension}.{$extension}";
        $this->files[$name] = [$disk, $path];

        return $name;
    }

    /**
     * Whose events (all, or one category), whose leaflets and which
     * organizers' events the user keeps out of their feeds.
     *
     * @return array{events: list<array<string, mixed>>, leaflets: list<array{name: string, username: string}>, organizers: list<array<string, mixed>>}
     */
    private function mutes(): array
    {
        return [
            'events' => array_values(ContactTagPreference::query()->where('user_id', $this->user->id)->with(['contact', 'tag'])->get()
                ->map(fn (ContactTagPreference $preference) => [
                    'who' => $this->person($preference->contact),
                    'category' => $preference->tag?->slug,
                    'since' => $this->plain($preference->created_at),
                ])->all()),
            'leaflets' => array_values($this->user->leafletMutedContacts()->get()
                ->map(fn (User $contact) => $this->person($contact))->all()),
            'organizers' => array_values($this->user->mutedOrganizers()->get()
                ->map(fn (Organizer $organizer) => [
                    'name' => $organizer->name,
                    'handle' => $organizer->handle,
                    'since' => $this->plain($organizer->pivot->created_at ?? null),
                ])->all()),
        ];
    }

    /**
     * @return array{name: string, username: string}
     */
    private function person(User $other): array
    {
        return ['name' => $other->name, 'username' => $other->username];
    }

    private function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(DATE_ATOM),
            default => $value,
        };
    }
}
