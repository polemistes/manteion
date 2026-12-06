<?php

namespace App\Http\Controllers;

use App\Enums\AdminAlert;
use App\Enums\AttendanceStatus;
use App\Enums\AttendeeSource;
use App\Enums\ContactGroupType;
use App\Enums\EventVisibility;
use App\Enums\FollowStatus;
use App\Enums\ReportStatus;
use App\Events\EventActivity;
use App\Http\Controllers\Concerns\DecidesEventTimeZone;
use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Jobs\NotifyFollowersOfEvent;
use App\Models\ContactGroup;
use App\Models\ContactTagPreference;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\EventComment;
use App\Models\EventImage;
use App\Models\EventTemplate;
use App\Models\Organizer;
use App\Models\Reaction;
use App\Models\Tag;
use App\Models\User;
use App\Services\ActivityFeed;
use App\Services\AdminAlerts;
use App\Services\EventFeedQuery;
use App\Services\EventStartingPoints;
use App\Services\ImageProcessor;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class EventController extends Controller
{
    use DecidesEventTimeZone;

    public function __construct(private ImageProcessor $imageProcessor, private EventStartingPoints $startingPoints) {}

    public const PER_PAGE = 30;

    /** @var list<string> */
    public const CALENDAR_VIEWS = ['month', 'week', 'day'];

    public const CALENDAR_MAX_EVENTS = 500;

    /**
     * The front address (/): the events list for a signed-in person, the
     * welcome page for a guest.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user === null) {
            return Inertia::render('Welcome');
        }

        $feed = new EventFeedQuery($user);
        $nearPoint = $this->nearPointFrom($request);
        $followedIds = $this->followedIds($user);

        $query = $this->applyContactFilters($feed->withAnyTag($feed->hostedOrForwarded($request->array('owner_filter'), $followedIds), $request->array('tags')), $request, $user);

        $term = trim((string) $request->string('q'));
        if ($term !== '') {
            $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$term}%")
                ->orWhere('place', 'like', "%{$term}%"));
        }

        $startDateFilter = $request->has('start_date') ? $this->dateFrom($request, 'start_date') : $this->today($user);
        $endDateFilter = $this->dateFrom($request, 'end_date');
        $feed->happeningBetween($query, $startDateFilter ?: null, $endDateFilter ?: null);

        $radius = $this->radiusFrom($request, $nearPoint);
        if ($radius !== null) {
            $feed->withinKm($query, $nearPoint, $radius);
        }

        $sort = $request->string('sort')->toString() === 'added' ? 'added' : null;
        $events = $feed->ordered($query, $nearPoint, $sort === 'added')->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('events/Index', [
            'events' => $this->summarizeEvents($events->getCollection(), $user, $nearPoint, $this->forwardedCounts($feed, $events->getCollection())),
            'pagination' => $this->summarizePagination($events),
            'invitations' => fn () => $this->summarizeEvents($this->pendingInvitationsFor($user, $feed), $user),
            'calendarDays' => fn () => $this->eventDaysThisMonth($feed),
            ...$this->filterPanelProps($user),
            'filters' => [
                ...$request->only(['tags', 'owner_filter', 'group_id', 'near_lat', 'near_lng', 'near_label', 'mine', 'q']),
                'within_km' => $radius,
                'sort' => $sort,
                'start_date' => $startDateFilter,
                'end_date' => $endDateFilter,
            ],
        ]);
    }

    /**
     * The same events as the list, laid out by date: every event running on
     * a day of the month grid (whole weeks), the week or the day, with days
     * in the display time zone.
     */
    public function calendar(Request $request): Response
    {
        $user = $request->user();
        $feed = new EventFeedQuery($user);
        $followedIds = $this->followedIds($user);

        $view = in_array($request->string('view')->toString(), self::CALENDAR_VIEWS, true)
            ? $request->string('view')->toString()
            : 'month';
        $today = $this->today($user);
        $anchor = CarbonImmutable::parse($this->dateFrom($request, 'date') ?: $today);

        [$firstDay, $lastDay] = match ($view) {
            'month' => [
                $anchor->startOfMonth()->startOfWeek(CarbonInterface::MONDAY),
                $anchor->endOfMonth()->endOfWeek(CarbonInterface::SUNDAY),
            ],
            'week' => [$anchor->startOfWeek(CarbonInterface::MONDAY), $anchor->endOfWeek(CarbonInterface::SUNDAY)],
            default => [$anchor, $anchor],
        };

        $query = $this->applyContactFilters($feed->withAnyTag($feed->hostedOrForwarded($request->array('owner_filter'), $followedIds), $request->array('tags')), $request, $user);

        $events = $feed->happeningBetween($query, $firstDay->toDateString(), $lastDay->toDateString())
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(self::CALENDAR_MAX_EVENTS)
            ->get();

        return Inertia::render('events/Calendar', [
            'events' => $this->summarizeEvents($events, $user, forwardedCounts: $this->forwardedCounts($feed, $events)),
            'calendar' => [
                'view' => $view,
                'date' => $anchor->toDateString(),
                'today' => $today,
            ],
            ...$this->filterPanelProps($user),
            'filters' => $request->only(['tags', 'owner_filter', 'group_id', 'mine']),
        ]);
    }

    /** The everyone list's "When" choices, sent by name. */
    public const WHEN_CHOICES = ['today', 'weekend', 'week', 'month', 'any', 'dates'];

    /** The everyone list's orders. */
    public const ORDERS = ['time', 'nearest', 'added'];

    /**
     * The everyone list, the second tab: every event the viewer may see
     * (EventFeedQuery::reachable(), their mutes applied), so the contacts
     * list is always a part of it. Nothing here is ranked by the app: it is
     * narrowed by Where (a place, Near me or anywhere, with a distance) and
     * When, and ordered as the viewer chose; none of the three changes
     * another. Where, the distance and the categories come from what the
     * viewer saved (User::eventListSettings) unless the address carries
     * them; When and the order start afresh on each visit.
     */
    public function all(Request $request): Response
    {
        $viewer = $request->user();
        $feed = new EventFeedQuery($viewer);
        $settings = $viewer->eventListSettings();
        $term = trim((string) $request->string('q'));

        [$where, $nearPoint] = $this->everyoneWhere($request, $settings);
        $withinKm = $this->everyoneDistance($request, $settings);
        $tags = $request->has('tags') ? array_values(array_filter($request->array('tags'), 'is_string')) : $settings['tags'];
        [$when, $from, $until] = $this->everyoneWhen($request, $viewer);
        $order = in_array($request->string('order')->toString(), self::ORDERS, true) ? $request->string('order')->toString() : 'time';

        // "Near me" with no position yet: the page asks the device and
        // comes back. Never a list from everywhere in the meantime.
        $awaitingPosition = $where === 'near_me' && $nearPoint === null;

        // Nearest needs a point to measure from; without one the list is
        // by time, and says so.
        if ($order === 'nearest' && $nearPoint === null && ! $awaitingPosition) {
            $order = 'time';
        }

        $events = null;

        if (! $awaitingPosition) {
            $query = $feed->withAnyTag($feed->reachable(), $tags)
                ->when($term !== '', fn (Builder $query) => $query->where(
                    fn (Builder $query) => $query->where('name', 'like', "%{$term}%")->orWhere('place', 'like', "%{$term}%")
                ));
            $feed->happeningBetween($query, $from, $until);

            if ($nearPoint !== null && $withinKm !== null) {
                $feed->withinKm($query, $nearPoint, $withinKm);
            }

            $events = $feed->ordered(
                $query,
                $order === 'nearest' ? $nearPoint : null,
                $order === 'added',
            )->paginate(self::PER_PAGE)->withQueryString();
        }

        return Inertia::render('events/All', [
            'categories' => Tag::categoriesTree(),
            'events' => $events === null ? [] : $this->summarizeEvents($events->getCollection(), $viewer, $nearPoint, $this->forwardedCounts($feed, $events->getCollection())),
            'pagination' => $events === null
                ? ['current_page' => 1, 'last_page' => 1, 'total' => 0, 'previous_url' => null, 'next_url' => null]
                : $this->summarizePagination($events),
            'awaitingPosition' => $awaitingPosition,
            'radii' => EventFeedQuery::RADII_KM,
            'choices' => [
                'q' => $term,
                'where' => $where,
                'place_label' => $where === 'place' ? $settings['place']['label'] ?? null : null,
                'near_lat' => $where === 'place' ? null : $nearPoint[0] ?? null,
                'near_lng' => $where === 'place' ? null : $nearPoint[1] ?? null,
                'within_km' => $nearPoint === null && ! $awaitingPosition ? null : $withinKm,
                'tags' => $tags,
                'when' => $when,
                'from' => $from,
                'until' => $until,
                'order' => $order,
            ],
        ]);
    }

    /**
     * Where the everyone list looks: `anywhere`, a saved `place`,
     * `near_me` (the device's position, sent with the request and never
     * stored), or `point` (a position in a link, from the old public
     * events page). `where=anywhere` in the address sets the saved choice
     * aside for one visit, as when the device will not tell where it is.
     *
     * @param  array{where: string, place: array{label: string, latitude: float, longitude: float}|null, within_km: int|null, tags: list<string>, forwards_in_list: bool}  $settings
     * @return array{0: string, 1: array{0: float, 1: float}|null}
     */
    private function everyoneWhere(Request $request, array $settings): array
    {
        $sent = $this->nearPointFrom($request);
        $sent = $sent === null ? null : [round($sent[0], 3), round($sent[1], 3)];

        if ($request->string('where')->toString() === 'anywhere') {
            return ['anywhere', null];
        }

        if ($sent !== null) {
            return [$settings['where'] === 'near_me' ? 'near_me' : 'point', $sent];
        }

        return match ($settings['where']) {
            'place' => ['place', [$settings['place']['latitude'] ?? 0.0, $settings['place']['longitude'] ?? 0.0]],
            'near_me' => ['near_me', null],
            default => ['anywhere', null],
        };
    }

    /**
     * The distance from the point: one of EventFeedQuery::RADII_KM from the
     * address (`within_km`, or `any`), else the saved one; null is any
     * distance.
     *
     * @param  array{where: string, place: array{label: string, latitude: float, longitude: float}|null, within_km: int|null, tags: list<string>, forwards_in_list: bool}  $settings
     */
    private function everyoneDistance(Request $request, array $settings): ?int
    {
        if (! $request->has('within_km')) {
            return $settings['within_km'];
        }

        $km = $request->integer('within_km');

        return in_array($km, EventFeedQuery::RADII_KM, true) ? $km : null;
    }

    /**
     * The everyone list's When as days in the viewer's time zone, worked
     * out on each request so a page reloaded the next day is still right:
     * `today`; `weekend`, the coming Friday to Sunday (from Saturday on,
     * what is left of it); `week` and `month`, the next 7 and 30 days from
     * today; `any`, today on; or `dates`, the days chosen (start_date,
     * end_date; one day when only the start is given).
     *
     * @return array{0: string, 1: string, 2: string|null}
     */
    private function everyoneWhen(Request $request, User $viewer): array
    {
        $today = CarbonImmutable::now($viewer->displayTimeZone())->startOfDay();
        $start = $this->dateFrom($request, 'start_date');
        $when = $request->string('when')->toString();

        if ($start !== '' && ($when === 'dates' || $when === '')) {
            $end = $this->dateFrom($request, 'end_date');
            $end = $end === '' || $end < $start ? $start : $end;

            return ['dates', $start, $end];
        }

        return match ($when) {
            'today' => ['today', $today->toDateString(), $today->toDateString()],
            'weekend' => ['weekend', $today->max($today->startOfWeek(CarbonInterface::MONDAY)->addDays(4))->toDateString(), $today->endOfWeek(CarbonInterface::SUNDAY)->toDateString()],
            'week' => ['week', $today->toDateString(), $today->addDays(6)->toDateString()],
            'month' => ['month', $today->toDateString(), $today->addDays(29)->toDateString()],
            default => ['any', $today->toDateString(), null],
        };
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Event::class);

        $user = $request->user();

        return Inertia::render('events/Create', [
            'categories' => Tag::categoriesTree(),
            // The organizers the user may host it as.
            'organizers' => $user->organizers()->get()->map(fn (Organizer $organizer) => $organizer->summary())->values()->all(),
            'templates' => EventTemplate::query()->usableBy($user)->with('organizer')->orderBy('name')->get()
                ->map(fn (EventTemplate $template) => $template->summary())->values()->all(),
            'startFrom' => $this->startingPointFrom($request),
        ]);
    }

    /**
     * What the new event starts from, when the address names one: a
     * template (`?template=`) the user may use, or an event (`?from=`)
     * they host.
     *
     * @return array<string, mixed>|null
     */
    private function startingPointFrom(Request $request): ?array
    {
        $start = null;

        if ($request->filled('template')) {
            $template = EventTemplate::query()->findOrFail($request->integer('template'));
            Gate::authorize('view', $template);

            $start = $this->startingPoints->fromTemplate($template);
        } elseif ($request->filled('from')) {
            $event = Event::query()->findOrFail($request->integer('from'));
            Gate::authorize('update', $event);

            $start = $this->startingPoints->fromEvent($event);
        }

        // Someone who made an event for an organizer they have since left
        // hosts the new one themself.
        if ($start !== null && ! $request->user()->organizerIds()->contains($start['values']['organizer_id'])) {
            $start['values']['organizer_id'] = null;
        }

        return $start;
    }

    public function store(StoreEventRequest $request): RedirectResponse
    {
        // Hosted by one of the user's organizers, or by themself.
        $organizerId = $request->validated('organizer_id');
        abort_if($organizerId !== null && ! $request->user()->organizerIds()->contains((int) $organizerId), 403);

        $event = $request->user()->events()->create([
            ...$request->safe()->only([
                'name', 'place', 'latitude', 'longitude', 'city', 'country', 'country_code', 'description', 'starts_at', 'ends_at', 'visibility', 'allow_invitee_invites', 'allow_invitee_comments',
            ]),
            'description' => $request->validated('description') ?? '',
            'organizer_id' => $organizerId === null ? null : (int) $organizerId,
            ...$this->timeZoneFrom($request, null, null),
        ]);

        $this->syncTags($event, $request->input('tag_ids', []));
        $this->copyCoverTo($event, $request);
        $this->storeImage($event, $request->file('image'), $request->input('image_fit'), $request->exists('image_fit'));

        if ($event->visibility !== EventVisibility::Private) {
            NotifyFollowersOfEvent::dispatch($event);
        }

        AdminAlerts::send(AdminAlert::EventCreated, $request->user(), [
            'host' => $event->hostName(),
            'event' => $event->name,
            'visibility' => $event->visibility->value,
            'starts' => $event->starts_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
        ], route('events.show', $event));

        // Straight to inviting: the page opens its invite dialog for #invite.
        return redirect()->to(route('events.show', $event).'#invite');
    }

    /**
     * Whether $viewer muted the event's host: its organizer, or for a
     * person's own event, all of that person's events.
     */
    private function hidesHost(User $viewer, Event $event): bool
    {
        if ($event->organizer_id !== null) {
            return $viewer->mutedOrganizers()->whereKey($event->organizer_id)->exists();
        }

        return ContactTagPreference::query()
            ->where('user_id', $viewer->id)
            ->where('contact_user_id', $event->user_id)
            ->whereNull('tag_id')
            ->exists();
    }

    public function show(Request $request, Event $event): Response
    {
        Gate::authorize('view', $event);

        $viewer = $request->user();
        $event->load(['owner', 'organizer', 'tags', 'images', 'comments.user', 'comments.organizer', 'comments.reactions', 'comments.pictures', 'attendees.user', 'attendees.invitedBy']);

        // Opening the event means its invitation, comments and so on have
        // been seen.
        if (ActivityFeed::seenByUser($request)) {
            ActivityFeed::markRead($viewer, 'event', $event->id);
        }

        $isOwner = $event->isHostedBy($viewer);
        $attendee = $event->attendeeFor($viewer);
        $canInvite = Gate::allows('invite', $event);

        $visibleAttendees = $event->attendeesVisibleTo($viewer);

        // The comment policy reads the comment's event; hand it this loaded
        // instance so no comment re-fetches the event and its attendees.
        $event->comments->each(fn (EventComment $comment) => $comment->setRelation('event', $event));

        return Inertia::render('events/Show', [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'place' => $event->place,
                'latitude' => $event->latitude,
                'longitude' => $event->longitude,
                'city' => $event->city,
                'country' => $event->country,
                'country_code' => $event->country_code === null ? null : strtoupper($event->country_code),
                'description' => $event->description,
                'starts_at' => $event->starts_at->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
                'timezone' => $event->localTimeZone(),
                'local_timezone' => $event->shownLocalTimeZone(),
                'visibility' => $event->visibility->value,
                'allow_invitee_invites' => $event->allow_invitee_invites,
                'allow_invitee_comments' => $event->allow_invitee_comments,
                'is_searchable_paid' => $event->searchable_paid_at !== null,
                'owner' => ['id' => $event->owner->id, 'name' => $event->owner->name, 'username' => $event->owner->username, 'avatar_url' => $event->owner->avatar_url],
                'organizer' => $event->organizer?->summary(),
                'tags' => $event->tags->map(fn (Tag $tag) => ['id' => $tag->id, 'name' => $tag->name, 'slug' => $tag->slug])->values(),
                'images' => $event->images->map(fn (EventImage $image) => $image->presentation())->values(),
                'is_owner' => $isOwner,
                'is_deleted' => $event->is_deleted,
                'can_invite' => $canInvite,
                'can_comment' => Gate::allows('comment', $event),
                'can_comment_as_organizer' => $event->organizer_id !== null && $viewer->organizerIds()->contains($event->organizer_id),
                'can_delete' => Gate::allows('delete', $event),
                'can_report' => ! $event->is_deleted && Gate::allows('view', $event) && ! $isOwner,
                // Whether the viewer hides the host's events (its organizer,
                // or the person, wholly); null for a host, who cannot.
                'host_hidden' => $isOwner ? null : $this->hidesHost($viewer, $event),
                // How many of the guests a host could keep as a group of
                // friends (EventGuestGroupController).
                'friend_guest_count' => $isOwner ? $event->friendGuestIdsOf($viewer)->count() : 0,
            ],
            'myAttendance' => $attendee === null ? null : [
                'status' => $attendee->status->value,
                'attendance_visibility' => $attendee->attendance_visibility->value,
            ],
            // The Forward button: whether it may forward, whether the
            // viewer pressed it, whether their answer forwards already
            // (the button shows pressed then too), and whether they took
            // the forward back, so that an answer no longer forwards.
            'forward' => [
                'can' => $event->isForwardableBy($viewer),
                'by_button' => $viewer->forwardedEvents()->whereKey($event->id)->exists(),
                'by_answer' => $attendee?->forwards() ?? false,
                'withheld' => $attendee->forward_withheld ?? false,
            ],
            'invitation' => $this->pendingInvitation($attendee),
            'attendees' => $visibleAttendees
                ->map(fn (EventAttendee $attendee) => [
                    'id' => $attendee->id,
                    'user' => ['id' => $attendee->user->id, 'name' => $attendee->user->name, 'username' => $attendee->user->username, 'avatar_url' => $attendee->user->avatar_url],
                    'status' => $attendee->status->value,
                ])->values(),
            'comments' => $event->comments->map(fn (EventComment $comment) => [
                'id' => $comment->id,
                'body' => $comment->body,
                'pictures' => $comment->picturesPresentation(),
                'is_deleted' => $comment->is_deleted,
                'created_at' => $comment->created_at->toIso8601String(),
                'user' => ['id' => $comment->user->id, 'name' => $comment->user->name, 'username' => $comment->user->username, 'avatar_url' => $comment->user->avatar_url],
                'organizer' => $comment->organizer?->summary(),
                'is_host' => $event->isHostedBy($comment->user),
                'can_delete' => $viewer->can('delete', $comment),
                // The viewer has already been authorised to view the event,
                // and with it every comment on it.
                'can_report' => ! $comment->is_deleted && $comment->user_id !== $viewer->id,
                'reactions' => Reaction::summarize($comment->reactions, $viewer),
            ])->values(),
            // Only for someone who may invite, and without only the guests
            // they can see: leaving out a hidden one would give it away.
            // Inviting someone already invited changes nothing.
            'inviteCandidates' => ! $canInvite ? [] : $this->inviteCandidates($event, $viewer)
                ->reject(fn (User $person) => $visibleAttendees->contains('user_id', $person->id))
                ->map(fn (User $person) => ['id' => $person->id, 'name' => $person->name, 'username' => $person->username, 'avatar_url' => $person->avatar_url])
                ->values(),
            // The inviter's groups of friends, each invited all at once.
            'inviteGroups' => ! $canInvite ? [] : $viewer->contactGroups()->ofType(ContactGroupType::Friend)->with('members:id')->orderBy('name')->get()
                ->map(fn (ContactGroup $group) => ['id' => $group->id, 'name' => $group->name, 'member_ids' => $group->members->pluck('id')->values()])
                ->values(),
        ]);
    }

    /**
     * Whom an inviter may pick: their friends, and for a spokesperson of
     * the hosting organizer also the organizer's followers, who asked to
     * hear from it.
     *
     * @return Collection<int, User>
     */
    private function inviteCandidates(Event $event, User $viewer): Collection
    {
        $candidates = $viewer->friends();

        if ($event->organizer !== null && $viewer->organizerIds()->contains($event->organizer_id)) {
            $candidates = $candidates
                ->concat($event->organizer->followers()->get())
                ->unique('id');
        }

        return $candidates->reject(fn (User $person) => $person->id === $viewer->id)
            ->sortBy(fn (User $person) => mb_strtolower($person->name))
            ->values();
    }

    public function edit(Request $request, Event $event): Response
    {
        Gate::authorize('update', $event);

        $user = $request->user();

        $event->load(['tags', 'images', 'organizer']);

        return Inertia::render('events/Edit', [
            'event' => [
                'id' => $event->id,
                'organizer_id' => $event->organizer_id,
                'name' => $event->name,
                'place' => $event->place,
                'latitude' => $event->latitude,
                'longitude' => $event->longitude,
                'city' => $event->city,
                'country' => $event->country,
                'country_code' => $event->country_code === null ? null : strtoupper($event->country_code),
                'description' => $event->description,
                'starts_at' => $event->starts_at->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
                'timezone' => $event->localTimeZone(),
                'timezone_mode' => $event->timezone_mode->value,
                'visibility' => $event->visibility->value,
                'is_searchable' => $event->visibility === EventVisibility::Searchable,
                'allow_invitee_invites' => $event->allow_invitee_invites,
                'allow_invitee_comments' => $event->allow_invitee_comments,
                'tag_ids' => $event->tags->pluck('id')->values(),
                'image' => $event->images->first()?->presentation(),
            ],
            'categories' => Tag::categoriesTree(),
            // Whom the editor may hand the event to: their organizers, with
            // the one hosting it now.
            'organizers' => $user->organizers()->get()
                ->when($event->organizer !== null, fn (Collection $organizers) => $organizers->push($event->organizer))
                ->unique('id')
                ->map(fn (Organizer $organizer) => $organizer->summary())->values()->all(),
        ]);
    }

    public function update(UpdateEventRequest $request, Event $event): RedirectResponse
    {
        $editor = $request->user();

        // A new host, when the form names one: one of the editor's
        // organizers, or (empty) the editor.
        $organizerId = $request->exists('organizer_id') ? $request->validated('organizer_id') : $event->organizer_id;
        $organizerId = $organizerId === null ? null : (int) $organizerId;
        $hostChanged = $organizerId !== $event->organizer_id;
        abort_if($hostChanged && $organizerId !== null && ! $editor->organizerIds()->contains($organizerId), 403);

        $visibility = EventVisibility::from($request->string('visibility')->value());

        // The searchable tier, once bought, survives visibility edits: making
        // the event private hides it, and making it public again restores it.
        if ($event->searchable_paid_at !== null && $visibility === EventVisibility::Public) {
            $visibility = EventVisibility::Searchable;
        }

        $wasPrivate = $event->visibility === EventVisibility::Private;

        $event->update([
            ...$request->safe()->only(['name', 'place', 'latitude', 'longitude', 'city', 'country', 'country_code', 'description', 'starts_at', 'ends_at', 'allow_invitee_invites', 'allow_invitee_comments']),
            'description' => $request->validated('description') ?? '',
            'visibility' => $visibility,
            ...$this->timeZoneFrom($request, $event->timezone_mode, $event->localTimeZone()),
            // Whoever moves an event to another host stands for it from
            // then on (an organizer's event names its spokesperson), and
            // the new host's followers have not heard of it.
            ...($hostChanged ? ['organizer_id' => $organizerId, 'user_id' => $editor->id, 'followers_notified_at' => null] : []),
        ]);

        $this->syncTags($event, $request->input('tag_ids', []));
        $this->storeImage($event, $request->file('image'), $request->input('image_fit'), $request->exists('image_fit'));

        $isNewToFollowers = $wasPrivate || ($hostChanged && ! $event->isOver());

        if ($isNewToFollowers && $visibility !== EventVisibility::Private && $event->followers_notified_at === null) {
            NotifyFollowersOfEvent::dispatch($event);
        }

        broadcast(new EventActivity($event->id, 'updated'))->toOthers();

        return redirect()->route('events.show', $event);
    }

    public function destroy(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('delete', $event);

        if ($request->user()->isStaff() && $request->boolean('leave_placeholder')) {
            $event->update(['description' => __('messages.moderation.deleted_placeholder'), 'is_deleted' => true]);

            $event->reports()->where('status', ReportStatus::Pending)->update([
                'status' => ReportStatus::Resolved,
                'resolved_by' => $request->user()->id,
                'resolved_at' => now(),
            ]);

            ActivityFeed::withdrawAbout('event', $event->id);
            broadcast(new EventActivity($event->id, 'deleted'))->toOthers();

            return redirect()->route('events.index');
        }

        $event->deleteForGood($request->user());

        return redirect()->route('events.index');
    }

    /**
     * The card shape of each event, from the viewer's side: their answer and
     * invitation, the cover's size and shape, and up to four faces of people
     * going (friends first, only those whose answer the viewer may see).
     *
     * @param  Collection<int, Event>  $events
     * @param  array{0: float, 1: float}|null  $nearPoint
     * @param  array<int, int>  $forwardedCounts  event id => friends forwarding it, for events only there through a forward
     * @return array<int, array<string, mixed>>
     */
    private function summarizeEvents(Collection $events, User $viewer, ?array $nearPoint = null, array $forwardedCounts = []): array
    {
        $faces = $this->goingFaces($events, $viewer);

        return $events->map(function (Event $event) use ($viewer, $nearPoint, $faces, $forwardedCounts) {
            $attendee = $event->attendeeFor($viewer);

            return [
                'id' => $event->id,
                'name' => $event->name,
                'description' => Str::limit(preg_replace('/\s+/', ' ', $event->description) ?? '', 220),
                'place' => $event->place,
                'city' => $event->city,
                'country' => $event->country,
                'country_code' => $event->country_code === null ? null : strtoupper($event->country_code),
                'latitude' => $event->latitude,
                'longitude' => $event->longitude,
                'starts_at' => $event->starts_at->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
                'timezone' => $event->localTimeZone(),
                'local_timezone' => $event->shownLocalTimeZone(),
                'visibility' => $event->visibility->value,
                'owner' => ['id' => $event->owner->id, 'name' => $event->owner->name, 'username' => $event->owner->username, 'avatar_url' => $event->owner->avatar_url],
                'organizer' => $event->organizer?->summary(),
                'is_host' => $event->isHostedBy($viewer),
                'tags' => $event->tags->map(fn (Tag $tag) => ['id' => $tag->id, 'name' => $tag->name, 'slug' => $tag->slug])->values()->all(),
                'my_status' => $attendee?->status->value,
                'my_attendance_visibility' => $attendee?->attendance_visibility->value,
                'invitation' => $this->pendingInvitation($attendee),
                'cover' => $event->images->first()?->presentation(),
                'attending_count' => $event->attending_count,
                'interested_count' => $event->interested_count,
                'going' => $faces[$event->id] ?? [],
                'forwarded_by_count' => $forwardedCounts[$event->id] ?? null,
                'distance_km' => $nearPoint !== null && $event->latitude !== null && $event->longitude !== null
                    ? round($this->haversineKm($nearPoint[0], $nearPoint[1], $event->latitude, $event->longitude), 1)
                    : null,
            ];
        })->values()->all();
    }

    /**
     * Who invited the viewer, while the invitation is still unanswered.
     *
     * @return array{by: array{id: int, name: string, avatar_url: string|null}|null, at: string}|null
     */
    private function pendingInvitation(?EventAttendee $attendee): ?array
    {
        if ($attendee === null || $attendee->source !== AttendeeSource::Invited || $attendee->status !== AttendanceStatus::NoResponse) {
            return null;
        }

        $by = $attendee->invitedBy;

        return [
            'by' => $by === null ? null : ['id' => $by->id, 'name' => $by->name, 'avatar_url' => $by->avatar_url],
            'at' => ($attendee->created_at ?? now())->toIso8601String(),
        ];
    }

    /**
     * Up to four people going to each event that the viewer may see as
     * going, friends first. One query for the whole page.
     *
     * @param  Collection<int, Event>  $events
     * @return array<int, list<array{id: int, name: string, avatar_url: string|null}>>
     */
    private function goingFaces(Collection $events, User $viewer): array
    {
        if ($events->isEmpty()) {
            return [];
        }

        $friendIds = $viewer->friendIds();
        $hostedIds = $events->filter(fn (Event $event) => $event->isHostedBy($viewer))->pluck('id')->flip();

        return EventAttendee::query()
            ->whereIn('event_id', $events->pluck('id')->all())
            ->where('status', AttendanceStatus::Attending)
            ->with('user:id,name,avatar_path')
            ->orderBy('id')
            ->get()
            ->groupBy('event_id')
            ->map(fn (Collection $attendees, int $eventId) => array_values($attendees
                ->filter(fn (EventAttendee $attendee) => $hostedIds->has($eventId)
                    || $attendee->user_id === $viewer->id
                    || $attendee->isVisibleGiven($friendIds))
                ->sortBy(fn (EventAttendee $attendee) => $friendIds->contains($attendee->user_id) ? 0 : 1)
                ->take(4)
                ->map(fn (EventAttendee $attendee) => [
                    'id' => $attendee->user->id,
                    'name' => $attendee->user->name,
                    'avatar_url' => $attendee->user->avatar_url,
                ])
                ->all()))
            ->all();
    }

    /**
     * Upcoming events the user was invited to and hasn't answered, soonest
     * first: the feed's "Waiting for your answer".
     *
     * @return Collection<int, Event>
     */
    private function pendingInvitationsFor(User $user, EventFeedQuery $feed): Collection
    {
        return $feed->visible()
            ->whereHas('attendees', fn (Builder $query) => $query
                ->where('user_id', $user->id)
                ->where('source', AttendeeSource::Invited)
                ->where('status', AttendanceStatus::NoResponse))
            ->where('starts_at', '>=', CarbonImmutable::parse($this->today($user), $user->displayTimeZone())->utc())
            ->orderBy('starts_at')
            ->limit(10)
            ->get();
    }

    /**
     * The days of this month (in the display time zone) with an event the
     * user can see, for the month in the feed's aside. An event marks every
     * day it runs.
     *
     * @return array{month: string, days: list<string>}
     */
    private function eventDaysThisMonth(EventFeedQuery $feed): array
    {
        $timezone = $feed->timeZone();
        $first = CarbonImmutable::now($timezone)->startOfMonth();
        $last = $first->endOfMonth()->startOfDay();
        $days = [];

        $feed->happeningBetween($feed->listed(), $first->toDateString(), $last->toDateString())
            ->toBase()
            ->select(['events.starts_at', 'events.ends_at'])
            ->get()
            ->each(function (object $row) use (&$days, $timezone, $first, $last): void {
                $localDay = fn (string $value) => CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone)->startOfDay();
                $startDay = $localDay($row->starts_at);
                // One that ends at midnight ends on the day before.
                $endDay = $row->ends_at === null
                    ? $startDay
                    : CarbonImmutable::parse($row->ends_at, 'UTC')->subSecond()->setTimezone($timezone)->startOfDay()->max($startDay);
                $end = $endDay->min($last);

                for ($day = $startDay->max($first); $day <= $end; $day = $day->addDay()) {
                    $days[$day->toDateString()] = true;
                }
            });

        $days = array_keys($days);
        sort($days);

        return ['month' => $first->format('Y-m'), 'days' => $days];
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function nearPointFrom(Request $request): ?array
    {
        if (! $request->filled('near_lat') || ! $request->filled('near_lng')) {
            return null;
        }

        $lat = $request->float('near_lat');
        $lng = $request->float('near_lng');

        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return null;
        }

        return [$lat, $lng];
    }

    /**
     * How many friends forward each event that is in the list only through
     * a forward, for the card's "Forwarded by 3 of your friends".
     *
     * @param  Collection<int, Event>  $events
     * @return array<int, int>
     */
    private function forwardedCounts(EventFeedQuery $feed, Collection $events): array
    {
        return $feed->forwardedOnlyCounts($events->pluck('id')->map(fn (mixed $id) => (int) $id)->values()->all());
    }

    /**
     * The radius asked for, when it is one the filter offers and there is a
     * near point to measure from.
     *
     * @param  array{0: float, 1: float}|null  $nearPoint
     */
    private function radiusFrom(Request $request, ?array $nearPoint): ?int
    {
        $km = $request->integer('within_km');

        return $nearPoint !== null && in_array($km, EventFeedQuery::RADII_KM, true) ? $km : null;
    }

    /**
     * @return Collection<int, int>
     */
    private function followedIds(User $user): Collection
    {
        return $user->following()->wherePivot('status', FollowStatus::Accepted->value)->pluck('users.id');
    }

    /**
     * Narrows a feed query by the viewer's relationship to the event and by
     * contact group, as the list and calendar pages share. Hosts and
     * forwards (owner_filter) are EventFeedQuery::hostedOrForwarded().
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    private function applyContactFilters(Builder $query, Request $request, User $user): Builder
    {
        // The viewer's own relationship to the event: invited and not yet
        // answered, going (or maybe), or hosting.
        match ($request->string('mine')->toString()) {
            'invited' => $query->whereHas('attendees', fn (Builder $attendees) => $attendees
                ->where('user_id', $user->id)
                ->where('source', AttendeeSource::Invited)
                ->where('status', AttendanceStatus::NoResponse)),
            'going' => $query->whereHas('attendees', fn (Builder $attendees) => $attendees
                ->where('user_id', $user->id)
                ->whereIn('status', [AttendanceStatus::Attending, AttendanceStatus::Interested])),
            'hosting' => $query->where(fn (Builder $hosting) => $hosting
                ->where('user_id', $user->id)
                ->orWhereIn('organizer_id', $user->organizerIds()->all())),
            default => null,
        };

        if ($request->filled('group_id')) {
            $group = ContactGroup::query()->find($request->integer('group_id'));

            if ($group !== null && $user->is($group->owner)) {
                $query->whereIn('user_id', DB::table('contact_group_members')
                    ->select('member_user_id')
                    ->where('contact_group_id', $group->id));
            }
        }

        return $query;
    }

    /**
     * The options the filter panel offers: categories and groups.
     *
     * @return array<string, mixed>
     */
    private function filterPanelProps(User $user): array
    {
        return [
            'categories' => Tag::categoriesTree(),
            'friendGroups' => $user->contactGroups()->ofType(ContactGroupType::Friend)->get(['id', 'name']),
            'followingGroups' => $user->contactGroups()->ofType(ContactGroupType::Following)->get(['id', 'name']),
        ];
    }

    /**
     * A `YYYY-MM-DD` value from the query string, or '' when absent or
     * malformed — a bad date narrows nothing rather than erroring.
     */
    private function dateFrom(Request $request, string $key): string
    {
        $value = $request->string($key)->toString();

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            return '';
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : '';
    }

    /** Today's date (YYYY-MM-DD) where the viewer is. */
    private function today(User $viewer): string
    {
        return CarbonImmutable::now($viewer->displayTimeZone())->toDateString();
    }

    /**
     * @param  LengthAwarePaginator<int, Event>  $events
     * @return array{current_page: int, last_page: int, total: int, previous_url: string|null, next_url: string|null}
     */
    private function summarizePagination(LengthAwarePaginator $events): array
    {
        return [
            'current_page' => $events->currentPage(),
            'last_page' => $events->lastPage(),
            'total' => $events->total(),
            'previous_url' => $events->previousPageUrl(),
            'next_url' => $events->nextPageUrl(),
        ];
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;

        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);

        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lngDelta / 2) ** 2;

        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * @param  array<int>  $tagIds
     */
    private function syncTags(Event $event, array $tagIds): void
    {
        $event->tags()->sync(EventStartingPoints::tagIdsWithParents($tagIds));
    }

    /**
     * Gives a new event a copy of the cover of what it was started from
     * (`cover_from`: a template or an earlier event), unless the host
     * uploaded another. The "fill the frame / show it whole" choice is the
     * source's until storeImage() applies the form's.
     */
    private function copyCoverTo(Event $event, StoreEventRequest $request): void
    {
        $coverFrom = $request->validated('cover_from');

        if ($coverFrom === null || $request->file('image') !== null) {
            return;
        }

        $cover = $this->startingPoints->coverNamed($coverFrom, $request->user());
        $path = $cover === null ? null : $this->startingPoints->copyCover($cover['path'], "events/{$event->id}");

        if ($path !== null) {
            $event->images()->create([
                'path' => $path,
                'position' => 0,
                'width' => $cover['width'],
                'height' => $cover['height'],
                'fit' => $cover['fit'],
            ]);
        }
    }

    /**
     * Replaces the event's image with an upload, or, without one, applies a
     * changed "fill the frame / show it whole" choice to the current image
     * (only when the form sent one). `$fit` is 'cover', 'contain', or null
     * to let the image's shape decide.
     */
    private function storeImage(Event $event, ?UploadedFile $file, ?string $fit, bool $fitSent = true): void
    {
        $fit = in_array($fit, ['cover', 'contain'], true) ? $fit : null;

        if ($file === null) {
            if ($fitSent) {
                $event->images()->update(['fit' => $fit]);
            }

            return;
        }

        foreach ($event->images as $existingImage) {
            $existingImage->deleteFile();
            $existingImage->delete();
        }

        $stored = $this->imageProcessor->storeWithSize($file, "events/{$event->id}", ImageProcessor::EVENT_MAX_EDGE, ImageProcessor::PRIVATE_DISK);

        $event->images()->create([
            'path' => $stored['path'],
            'position' => 0,
            'width' => $stored['width'],
            'height' => $stored['height'],
            'fit' => $fit,
        ]);
    }
}
