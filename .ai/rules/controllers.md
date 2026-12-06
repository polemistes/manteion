---
paths:
  - app/Http/Controllers/EventController.php
  - app/Http/Controllers/MessageSeenController.php
  - app/Http/Controllers/EventGuestController.php
  - app/Http/Controllers/UserProfileController.php
  - app/Http/Controllers/EventForwardController.php
  - app/Http/Controllers/EventAttendanceController.php
---

# Controllers

## Event lists must stay in SQL via EventFeedQuery
The events index and search build one paginated query through App\Services\EventFeedQuery (visibility union, tag/owner/group/date filters, nearest-first ordering). Do not reintroduce collection filtering after ->get(): the earlier version loaded every event the viewer had ever seen and filtered in PHP, and the search tag filter ran after the SQL limit and dropped matches. Pages send `events` (summaries) plus a separate `pagination` prop, rendered by resources/js/components/Pagination.vue.

## An event's host can be changed when it is edited; whoever moves it becomes its user_id
Owner asked for it 2026-11-22. The edit form sends `organizer_id` (empty = the editor themself); left out of the request, the host is kept. A host may move the event to themself or to an organizer they speak for (403 otherwise). On a change the editor becomes `user_id`, also when they were not its maker: an organizer's event names that person as its spokesperson, and OrganizerDepartures and the cascade on events.user_id assume the user_id of an organizer's event speaks for it. `followers_notified_at` is reset and NotifyFollowersOfEvent is dispatched for a public event that is not over, so the new host's followers hear of it once (my choice, not the owner's). Comments already made as the old organizer keep its name.

## Seen on a message is only ever deliberate
Owner's decision 2026-12-03: there are no automatic read receipts and no setting for them (share_read_receipts and the ConversationRead broadcast are gone). A Seen mark is set and taken back with the Seen button (POST/DELETE messages/{conversation}/messages/{message}/seen); it notifies nobody, changes no unread count or list order, and only reaches the others quietly as MessageUpdated. Opening or reading a conversation tells no one anything.

## The card's guest list follows the event page's rule
GET events/{event}/guests returns the same people the event page shows the viewer (Event::attendeesVisibleTo: all for a host, else themself plus answers visible to them), host first, and ends each list with a plain count ("and 3 more", or "{n} people" when nobody is named) for those it leaves out, never saying why. 404 for a deleted event. The forwarders popup (EventForwarderController) uses the same PeopleRows component.

## A profile ends with Hosted events and Forwarded events
Owner's decisions 2026-12-03: users/Show lists, after Friends and Speaks for, "Hosted events" (EventFeedQuery::ofOwner: their own, plus those they host as spokesperson of an organizer they are listed on; an unlisted spokesperson stays unnamed) and "Forwarded events" (EventFeedQuery::forwardedBy, upcoming, without anything they host). Forwards only reach friends, so the forwarded list is sent for a friend's profile or your own, never to someone who only follows them. A forwarded row names its host, "hosted by you" when the viewer hosts it personally (hosted_by_viewer).

## Forwarded is a real switch: an answer forwards unless the forward was taken back
Owner asked 2026-12-06 that unforwarding be possible (before, with an answer friends may see, the button only opened "who can see my answer"). This amends "Forwarding an event: derived, never widening, silent": an answer friends may see still forwards by itself, but DELETE events/{event}/forward now also sets event_attendees.forward_withheld on the user's answer (left otherwise untouched), and EventAttendee::scopeForwarding/forwards() leave such answers out; PUT lifts it again. The page gets forward.withheld and adds it to its own sum (Show.vue `forwarded`); the answer's reload list includes `forward`. The flag lives on the answer row, so it goes when an uninvited person's answer is removed (the row is deleted): a new answer forwards again (my choice, not the owner's).

## An answer can be taken back; a row without an answer always means an open invitation
Owner asked 2026-12-06 that an answer can be turned off. The chosen pill pressed again (RsvpControl is a reka ToggleGroup, not a radio group) or "Remove my answer" in a card's pill menu sends status no_response. For an invited guest the row goes back to no_response (invitation open again, counted as needing an answer); for anyone else the row is deleted, and no_response never creates a row, because a no_response row is shown as "Invited" in guest lists, calendars and filters. If the answer was the last thing that let them see the event, they are redirected to events.index instead of back to a 403.

## The everyone list's limits: Where and When in view, order apart, a GET never writes
Owner's decisions 2026-12-06. On /events/all, Where (anywhere / a place / Near me, with a distance) and When (today, weekend, week, month, any, dates) are always in view, and the order (By time, Nearest, Recently added) is a separate choice that changes neither. Nearest without a point falls back to By time. Saved on the account (users.event_list_settings, User::eventListSettings()): where, a picked place (rounded to 3 decimals), distance, categories, forwards_in_list. Not saved: when, order, the search text. Saving goes through PUT events/all/preferences (EventListSettingsController), never through a GET; the URL may override where=anywhere, within_km and tags for one visit. A where change drops the stored place; a new point starts at 25 km.
