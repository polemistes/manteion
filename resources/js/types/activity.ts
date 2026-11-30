import type {
    AttendanceStatus,
    AttendanceVisibility,
    EventCover,
} from '@/events';

/** App\Enums\NotificationCategory: what a push setting switches on or off. */
/** What an administrator can ask to be emailed about (App\Enums\AdminAlert). */
export type AdminAlertKind =
    | 'new_user'
    | 'account_deleted'
    | 'account_suspended'
    | 'message_sent'
    | 'event_created'
    | 'leaflet_published'
    | 'report_filed'
    | 'problem_reported';

export type NotificationCategory =
    | 'direct_messages'
    | 'group_messages'
    | 'video_calls'
    | 'event_invites'
    | 'event_comments'
    | 'followed_events'
    | 'friend_requests'
    | 'followers'
    | 'organizer_invites'
    | 'leaflet_responses';

/** The notification class basename behind an activity item. */
export type ActivityType =
    | 'InvitedToEvent'
    | 'FollowedUserPublishedEvent'
    | 'NewEventComment'
    | 'FriendRequestReceived'
    | 'FriendRequestAccepted'
    | 'NewFollower'
    | 'FollowRequestApproved'
    | 'NewLeafletResponse'
    | 'SpokespersonInvited'
    | 'OrganizerHandedOver';

export type ActivityActor = {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
};

export type ActivitySubjectType = 'event' | 'leaflet' | 'user' | 'organizer';

/** The event an item is about, while it exists and the user may see it. */
export type ActivityEvent = {
    starts_at: string;
    ends_at: string | null;
    local_timezone: string | null;
    cover: EventCover | null;
    host_name: string;
    is_host: boolean;
    is_over: boolean;
    my_status: AttendanceStatus | null;
    my_attendance_visibility: AttendanceVisibility | null;
};

/**
 * What the Activity page needs to answer an item in place. The page's
 * prop carries it; a live broadcast does not, so the page reloads to get
 * it.
 */
export type ActivityContext = {
    event: ActivityEvent | null;
    /** The friend, follow or spokesperson request the item brought, until withdrawn. */
    request: { id: number; status: 'pending' | 'accepted' | 'declined' } | null;
    /** New followers only: whether the user follows them back. */
    following_actor: 'pending' | 'accepted' | null;
};

/**
 * One entry on the Activity page: a database notification, as the page's
 * `notifications` prop lists it and as its broadcast arrives live (see
 * onActivity in @/realtime/activity).
 */
export type ActivityItem = {
    /** The notification's UUID. */
    id: string;
    type: ActivityType;
    category: NotificationCategory;
    /** Null when the person who caused it no longer exists. */
    actor: ActivityActor | null;
    subject_type: ActivitySubjectType;
    subject_id: number;
    subject_title: string;
    /** The comment or response text, for NewEventComment and NewLeafletResponse. */
    excerpt: string | null;
    /** NewFollower only: true for a follow request, false for a follow. */
    pending: boolean | null;
    /** OrganizerHandedOver only: what the user was given when a spokesperson left. */
    handover: {
        made_main: boolean;
        events: number;
        leaflets: number;
        templates: number;
    } | null;
    url: string;
    /** Whether it was unread when the page loaded (or arrived live). */
    unread: boolean;
    created_at: string;
    context?: ActivityContext;
};

export type EventActivityKind =
    'comment' | 'attendance' | 'invitation' | 'updated' | 'deleted';

/**
 * `.event.activity` on the `events.{id}` channel: something on an event page
 * changed, so whoever is looking at it can reload the affected props.
 */
export type EventActivity = {
    event_id: number;
    kind: EventActivityKind;
};
