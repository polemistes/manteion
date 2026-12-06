<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\EventVisibility;
use App\Enums\FollowStatus;
use App\Models\ContactTagPreference;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Follow;
use App\Models\Organizer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the event queries behind the list and search pages, so that
 * visibility, filters, distance ordering and pagination all happen in the
 * database rather than over every event loaded into memory.
 */
class EventFeedQuery
{
    /** The radii the filter offers, in kilometres. */
    public const RADII_KM = [5, 10, 25, 50, 100];

    /** Kilometres per degree of latitude, near enough everywhere. */
    private const KM_PER_DEGREE = 111.32;

    /** @var array<int, int>|null */
    private ?array $friendIds = null;

    public function __construct(private User $viewer) {}

    /**
     * The viewer's time zone: "today" and every day filter are days there.
     */
    public function timeZone(): string
    {
        return $this->viewer->displayTimeZone();
    }

    /**
     * The events directly connected to the viewer: their own, those they
     * have an attendee row for (invited, or responded to), their
     * organizers', and public ones from the organizers, friends and people
     * they follow, minus contacts they muted fully, minus events tagged
     * with something they muted for that contact, and minus organizers they
     * muted. A friend counts as followed: muting is how a friend's events
     * are kept out. An attendee row always wins over a mute (an explicit
     * invitation is never hidden), and a spokesperson always sees their
     * own organizers' events.
     * Friends' forwards are not here: connected() adds them.
     *
     * @return Builder<Event>
     */
    public function visible(): Builder
    {
        return $this->base()->where(fn (Builder $query) => $this->whereVisible($query));
    }

    /**
     * Everything connected to the viewer: visible(), and the public and
     * searchable events one of their friends forwards (a friend's forward
     * is a connection, the owner's decision of 2026-12-06). This is what
     * stays open to the viewer whatever config('events.public_open_to_all')
     * says. Whether forwards also show in their list is listed()'s question.
     *
     * @return Builder<Event>
     */
    public function connected(): Builder
    {
        return $this->base()->where(fn (Builder $query) => $this->whereConnected($query));
    }

    /**
     * The contacts list and the calendar: connected(), or visible() alone
     * for a viewer who chose to leave friends' forwards out of their list.
     * Never an event without a connection to the viewer.
     *
     * @return Builder<Event>
     */
    public function listed(): Builder
    {
        return $this->base()->where(fn (Builder $query) => $this->whereListed($query));
    }

    /**
     * What the viewer could open, as Event::isVisibleTo() allows:
     * connected() and the events open to everyone
     * (EventVisibility::openToAll), minus those hosted by a person the
     * viewer muted, as in visible(). Never a private event the viewer is
     * not invited to.
     *
     * @return Builder<Event>
     */
    public function reachable(): Builder
    {
        return $this->base()->where(fn (Builder $query) => $this->whereReachable($query));
    }

    /**
     * The list and calendar narrowed by host (owner_filter[]): `friends`,
     * `followed` (people and organizers the viewer follows: the filter's
     * "Hosted by those I follow"), `following` (people only), `organizers`
     * (organizers only) and people's ids mean who hosts it, within
     * listed(); `forwarded` means the events one of the viewer's friends
     * forwards (in connected(), so also for a viewer who leaves forwards
     * out of their list). The tokens add up; with no tokens it is
     * listed(), and unknown values alone match nothing.
     *
     * @param  array<int, mixed>  $ownerFilter
     * @param  Collection<int, int>  $followedIds
     * @return Builder<Event>
     */
    public function hostedOrForwarded(array $ownerFilter, Collection $followedIds): Builder
    {
        if ($ownerFilter === []) {
            return $this->listed();
        }

        $hostIds = collect($ownerFilter)
            ->filter(fn (mixed $value) => is_numeric($value))
            ->map(fn (mixed $value) => (int) $value)
            ->when(in_array('friends', $ownerFilter, true), fn (Collection $ids) => $ids->merge($this->friendIds()))
            ->when(in_array('following', $ownerFilter, true) || in_array('followed', $ownerFilter, true), fn (Collection $ids) => $ids->merge($followedIds))
            ->unique()
            ->values()
            ->all();
        $followsOrganizers = in_array('organizers', $ownerFilter, true) || in_array('followed', $ownerFilter, true);
        $hostTokens = array_diff($ownerFilter, ['forwarded']);

        return $this->base()->where(fn (Builder $query) => $query
            ->when($hostTokens !== [], fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $this->whereListed($query))
                ->where(fn (Builder $query) => $this->whereHostedBy($query, $hostIds, $followsOrganizers))))
            ->when(in_array('forwarded', $ownerFilter, true), fn (Builder $query) => $query
                ->orWhere(fn (Builder $query) => $this->whereFriendForwarded($query))));
    }

    /**
     * How many of the viewer's friends forward each of the events that are
     * in the list only through a forward (outside visible()), for the card's
     * "Forwarded by 3 of your friends". Events in visible(), and events no
     * friend forwards, get no entry. Three queries for a page, whatever its
     * size.
     *
     * @param  array<int, int>  $eventIds
     * @return array<int, int> event id => number of friends
     */
    public function forwardedOnlyCounts(array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }

        $inFeed = $this->visibleIds($eventIds);
        $outside = array_values(array_diff($eventIds, $inFeed));

        if ($outside === []) {
            return [];
        }

        return $this->forwarders($outside, $this->friendIds())
            ->groupBy('event_id')
            ->map(fn (Collection $rows) => $rows->pluck('user_id')->unique()->count())
            ->all();
    }

    /**
     * The viewer's friends who forward the event, by button or by an answer
     * friends may see.
     *
     * @return array<int, int>
     */
    public function friendsForwarding(Event $event): array
    {
        return $this->forwarders([$event->id], $this->friendIds())
            ->pluck('user_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The (event_id, user_id) pairs of those among $userIds who forward
     * any of $eventIds: forward rows, and answers that forward
     * (EventAttendee::scopeForwarding).
     *
     * @param  array<int, int>  $eventIds
     * @param  array<int, int>  $userIds
     * @return Collection<int, array{event_id: int, user_id: int}>
     */
    private function forwarders(array $eventIds, array $userIds): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        return DB::table('event_forwards')
            ->select(['event_id', 'user_id'])
            ->whereIn('event_id', $eventIds)
            ->whereIn('user_id', $userIds)
            ->union(EventAttendee::query()
                ->forwarding()
                ->select(['event_id', 'user_id'])
                ->whereIn('event_id', $eventIds)
                ->whereIn('user_id', $userIds)
                ->toBase())
            ->get()
            ->map(fn (object $row) => ['event_id' => (int) $row->event_id, 'user_id' => (int) $row->user_id]);
    }

    /**
     * Which of $eventIds are in visible().
     *
     * @param  array<int, int>  $eventIds
     * @return array<int, int>
     */
    private function visibleIds(array $eventIds): array
    {
        return Event::query()
            ->where('is_deleted', false)
            ->whereIn('events.id', $eventIds)
            ->where(fn (Builder $query) => $this->whereVisible($query))
            ->pluck('events.id')
            ->map(fn (mixed $id) => (int) $id)
            ->all();
    }

    /**
     * Hosted by one of $hostIds, or by an organizer the viewer follows.
     *
     * @param  Builder<Event>  $query
     * @param  array<int, int>  $hostIds
     */
    private function whereHostedBy(Builder $query, array $hostIds, bool $followsOrganizers): void
    {
        $query->whereIn('user_id', $hostIds)
            ->when($followsOrganizers, fn (Builder $query) => $query->orWhereIn('organizer_id', DB::table('organizer_follows')
                ->select('organizer_id')
                ->where('user_id', $this->viewer->id)));
    }

    /**
     * The viewer's friends, asked once per feed.
     *
     * @return array<int, int>
     */
    private function friendIds(): array
    {
        return $this->friendIds ??= $this->viewer->friendIds()->map(fn (mixed $id) => (int) $id)->values()->all();
    }

    /**
     * The conditions of visible(), to group inside a where().
     *
     * @param  Builder<Event>  $query
     */
    private function whereVisible(Builder $query): void
    {
        $viewerId = $this->viewer->id;
        $organizerIds = $this->viewer->organizerIds()->all();
        $friendIds = $this->friendIds();

        $query->where('user_id', $viewerId)
            ->orWhereHas('attendees', fn (Builder $attendees) => $attendees->where('user_id', $viewerId))
            // A spokesperson sees everything of their organizers.
            ->orWhereIn('organizer_id', $organizerIds)
            // An organizer's public events reach whoever follows it, unless
            // they muted it.
            ->orWhere(fn (Builder $query) => $this->whereOrganizerNotMuted($query
                ->whereIn('visibility', [EventVisibility::Public->value, EventVisibility::Searchable->value])
                ->whereIn('organizer_id', DB::table('organizer_follows')->select('organizer_id')->where('user_id', $viewerId))))
            // A person's public events reach their friends and the people
            // following them.
            ->orWhere(fn (Builder $query) => $this->whereHostNotMuted($query
                ->whereIn('visibility', [EventVisibility::Public->value, EventVisibility::Searchable->value])
                ->whereNull('organizer_id')
                ->where(fn (Builder $owners) => $owners
                    ->whereIn('user_id', $friendIds)
                    ->orWhereIn('user_id', Follow::query()
                        ->select('followed_id')
                        ->where('follower_id', $viewerId)
                        ->where('status', FollowStatus::Accepted)))));
    }

    /**
     * The conditions of connected(): visible(), or forwarded by a friend.
     *
     * @param  Builder<Event>  $query
     */
    private function whereConnected(Builder $query): void
    {
        $query->where(fn (Builder $query) => $this->whereVisible($query))
            ->orWhere(fn (Builder $query) => $this->whereFriendForwarded($query));
    }

    /**
     * The conditions of listed().
     *
     * @param  Builder<Event>  $query
     */
    private function whereListed(Builder $query): void
    {
        if ($this->listsForwards()) {
            $this->whereConnected($query);
        } else {
            $this->whereVisible($query);
        }
    }

    /**
     * Whether the viewer's list shows friends' forwards (Settings → Events,
     * on unless they turned it off).
     */
    private function listsForwards(): bool
    {
        return $this->viewer->eventListSettings()['forwards_in_list'];
    }

    /**
     * A public or searchable event that one of the viewer's friends
     * forwards, unless it is hosted by a person or an organizer the viewer
     * muted (an attendee row still wins). A private event never travels this way,
     * even though an answer to one may "forward" (EventAttendee::scopeForwarding).
     *
     * @param  Builder<Event>  $query
     */
    private function whereFriendForwarded(Builder $query): void
    {
        $viewerId = $this->viewer->id;

        $query->whereIn('visibility', [EventVisibility::Public->value, EventVisibility::Searchable->value])
            ->where(fn (Builder $query) => $this->whereForwardedBy($query, $this->friendIds()))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $this->whereNoMutedHost($query))
                ->orWhereHas('attendees', fn (Builder $attendees) => $attendees->where('user_id', $viewerId)));
    }

    /**
     * The conditions of reachable(): connected(), or open to everyone and
     * not hosted by a person or an organizer the viewer muted. Muting a
     * person does not hide their organizer's events, nor the other way
     * round.
     *
     * @param  Builder<Event>  $query
     */
    private function whereReachable(Builder $query): void
    {
        $query->where(fn (Builder $query) => $this->whereConnected($query))
            ->orWhere(fn (Builder $query) => $query
                ->whereIn('visibility', EventVisibility::openToAllValues())
                ->where(fn (Builder $query) => $this->whereNoMutedHost($query)));
    }

    /**
     * Leaves out an event whose host the viewer muted: its organizer for an
     * organizer's event, otherwise the person who made it (wholly, or for
     * one of the event's categories).
     *
     * @param  Builder<Event>  $query
     */
    private function whereNoMutedHost(Builder $query): void
    {
        $query->where(fn (Builder $query) => $this->whereOrganizerNotMuted($query->whereNotNull('organizer_id')))
            ->orWhere(fn (Builder $query) => $this->whereHostNotMuted($query->whereNull('organizer_id')));
    }

    /**
     * Leaves out an event of an organizer the viewer muted. Only for events
     * with an organizer: a NOT IN on an empty organizer_id matches nothing.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    private function whereOrganizerNotMuted(Builder $query): Builder
    {
        return $query->whereNotIn('organizer_id', DB::table('organizer_mutes')
            ->select('organizer_id')
            ->where('user_id', $this->viewer->id));
    }

    /**
     * Leaves out an event whose host the viewer muted: wholly, or for one
     * of the event's categories.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    private function whereHostNotMuted(Builder $query): Builder
    {
        $viewerId = $this->viewer->id;

        return $query
            ->whereNotIn('user_id', ContactTagPreference::query()
                ->select('contact_user_id')
                ->where('user_id', $viewerId)
                ->whereNull('tag_id'))
            ->whereNotExists(fn (QueryBuilder $muted) => $muted
                ->select(DB::raw(1))
                ->from('contact_tag_preferences')
                ->join('event_tag', 'event_tag.tag_id', '=', 'contact_tag_preferences.tag_id')
                ->whereColumn('event_tag.event_id', 'events.id')
                ->whereColumn('contact_tag_preferences.contact_user_id', 'events.user_id')
                ->where('contact_tag_preferences.user_id', $viewerId));
    }

    /**
     * Events that one of $userIds forwards: a forward row, or an answer
     * that forwards (EventAttendee::scopeForwarding).
     *
     * @param  Builder<Event>  $query
     * @param  array<int, int>  $userIds
     */
    private function whereForwardedBy(Builder $query, array $userIds): void
    {
        $query->whereIn('events.id', DB::table('event_forwards')->select('event_id')->whereIn('user_id', $userIds))
            ->orWhereIn('events.id', EventAttendee::query()->forwarding()->select('event_id')->whereIn('user_id', $userIds));
    }

    /**
     * One person's events that the viewer may see, for their profile: the
     * ones connected to the viewer, and those open to everyone. They include
     * those the person hosts as a spokesperson, for the organizers they
     * chose to be listed on (an unlisted spokesperson stays unnamed).
     *
     * @return Builder<Event>
     */
    public function ofOwner(User $owner): Builder
    {
        $listedOrganizerIds = $owner->organizers()->wherePivot('listed', true)->pluck('organizers.id');

        return $this->base()
            ->where('user_id', $owner->id)
            ->where(fn (Builder $query) => $query
                ->whereNull('organizer_id')
                ->orWhereIn('organizer_id', $listedOrganizerIds))
            ->where(fn (Builder $query) => $query
                ->whereIn('events.id', $this->connected()->select('events.id'))
                ->orWhereIn('visibility', EventVisibility::openToAllValues()));
    }

    /**
     * The events a person forwards (by button or by an answer friends may
     * see) that the viewer may reach, for their profile. Only a friend's
     * forwards reach the viewer, so the profile asks for a friend's (or the
     * viewer's own). Events they host themselves, also as a spokesperson,
     * are left out: the profile lists those as hosted.
     *
     * @return Builder<Event>
     */
    public function forwardedBy(User $forwarder): Builder
    {
        return $this->reachable()
            ->where(fn (Builder $query) => $this->whereForwardedBy($query, [$forwarder->id]))
            ->where('user_id', '!=', $forwarder->id);
    }

    /**
     * An organizer's events that the viewer may see, for its page.
     *
     * @return Builder<Event>
     */
    public function ofOrganizer(Organizer $organizer): Builder
    {
        return $this->base()
            ->where('organizer_id', $organizer->id)
            ->where(fn (Builder $query) => $query
                ->whereIn('events.id', $this->connected()->select('events.id'))
                ->orWhereIn('visibility', EventVisibility::openToAllValues()));
    }

    /**
     * @param  Builder<Event>  $query
     * @param  array<int, string>  $slugs
     * @return Builder<Event>
     */
    public function withAnyTag(Builder $query, array $slugs): Builder
    {
        return $query->when($slugs !== [], fn (Builder $query) => $query
            ->whereHas('tags', fn (Builder $tags) => $tags->whereIn('slug', $slugs)));
    }

    /**
     * Narrows to events happening on any day from $from to $until (YYYY-MM-DD
     * in the viewer's time zone, either left open with null). An event counts
     * on every day it runs, so a weekend away that started on Friday still
     * shows on Saturday.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public function happeningBetween(Builder $query, ?string $from, ?string $until): Builder
    {
        $timezone = $this->timeZone();

        if ($from !== null) {
            $start = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc();

            // One that ends at midnight is over before the day starts.
            $query->where(fn (Builder $query) => $query
                ->where('starts_at', '>=', $start)
                ->orWhere('ends_at', '>', $start));
        }

        if ($until !== null) {
            $query->where('starts_at', '<', CarbonImmutable::parse($until, $timezone)->addDay()->startOfDay()->utc());
        }

        return $query;
    }

    /**
     * Orders the list: the most recently added first when $newestAdded
     * (the filter's "Recently added"), otherwise by start, or nearest-first
     * with a near point, events without coordinates last. The distance
     * ordering uses an equirectangular approximation (plain arithmetic, so
     * it runs on SQLite and MySQL alike); the exact distance shown to the
     * user is computed afterwards for the rows on the page.
     *
     * @param  Builder<Event>  $query
     * @param  array{0: float, 1: float}|null  $nearPoint
     * @return Builder<Event>
     */
    public function ordered(Builder $query, ?array $nearPoint, bool $newestAdded = false): Builder
    {
        if ($newestAdded) {
            return $query->orderByDesc('created_at')->orderByDesc('id');
        }

        if ($nearPoint === null) {
            return $query->orderBy('starts_at')->orderBy('id');
        }

        [$lat, $lng] = $nearPoint;
        $lngScale = cos(deg2rad($lat));

        return $query
            ->orderByRaw('CASE WHEN latitude IS NULL OR longitude IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw(
                '((latitude - ?) * (latitude - ?)) + ((longitude - ?) * ? * (longitude - ?) * ?)',
                [$lat, $lat, $lng, $lngScale, $lng, $lngScale]
            )
            ->orderBy('starts_at')
            ->orderBy('id');
    }

    /**
     * Narrows to events within $km of the near point, by the same
     * equirectangular approximation as ordered(), behind a bounding box the
     * indexes can use. Events without coordinates drop out.
     *
     * @param  Builder<Event>  $query
     * @param  array{0: float, 1: float}  $nearPoint
     * @return Builder<Event>
     */
    public function withinKm(Builder $query, array $nearPoint, int $km): Builder
    {
        [$lat, $lng] = $nearPoint;
        $degrees = $km / self::KM_PER_DEGREE;
        $lngScale = cos(deg2rad($lat));

        $query->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereBetween('latitude', [$lat - $degrees, $lat + $degrees]);

        // Near the poles or across the date line a longitude box would cut
        // off what is in fact near: the distance check below still holds.
        if ($lngScale > 0.01 && abs($lng) + $degrees / $lngScale < 180) {
            $query->whereBetween('longitude', [$lng - $degrees / $lngScale, $lng + $degrees / $lngScale]);
        }

        return $query->whereRaw(
            '((latitude - ?) * (latitude - ?)) + ((longitude - ?) * ? * (longitude - ?) * ?) <= ?',
            [$lat, $lat, $lng, $lngScale, $lng, $lngScale, $degrees * $degrees]
        );
    }

    /**
     * @return Builder<Event>
     */
    private function base(): Builder
    {
        $viewerId = $this->viewer->id;

        return Event::query()
            ->where('is_deleted', false)
            ->with(['owner', 'organizer', 'tags', 'images', 'attendees' => fn ($attendees) => $attendees->where('user_id', $viewerId)])
            ->withCount([
                'attendees as attending_count' => fn ($attendees) => $attendees->where('status', AttendanceStatus::Attending),
                'attendees as interested_count' => fn ($attendees) => $attendees->where('status', AttendanceStatus::Interested),
            ]);
    }
}
