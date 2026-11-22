---
paths:
  - app/Http/Controllers/EventController.php
---

# Controllers

## Event lists must stay in SQL via EventFeedQuery
The events index and search build one paginated query through App\Services\EventFeedQuery (visibility union, tag/owner/group/date filters, nearest-first ordering). Do not reintroduce collection filtering after ->get(): the earlier version loaded every event the viewer had ever seen and filtered in PHP, and the search tag filter ran after the SQL limit and dropped matches. Pages send `events` (summaries) plus a separate `pagination` prop, rendered by resources/js/components/Pagination.vue.

## An event's host can be changed when it is edited; whoever moves it becomes its user_id
Owner asked for it 2026-11-22. The edit form sends `organizer_id` (empty = the editor themself); left out of the request, the host is kept. A host may move the event to themself or to an organizer they speak for (403 otherwise). On a change the editor becomes `user_id`, also when they were not its maker: an organizer's event names that person as its spokesperson, and OrganizerDepartures and the cascade on events.user_id assume the user_id of an organizer's event speaks for it. `followers_notified_at` is reset and NotifyFollowersOfEvent is dispatched for a public event that is not over, so the new host's followers hear of it once (my choice, not the owner's). Comments already made as the old organizer keep its name.
