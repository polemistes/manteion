# Plan: Seen button, flyer mutes, the name "flyer", and more event filters

Written 2026-12-03 for one Opus session working alone. Four parts, smallest
first. Each part is one or more commits of its own; nothing is deployed.

## How to work

- Work alone: no subagents, no workflows.
- All project instructions apply as usual (CLAUDE.md, `.ai/rules`, the
  owner's standing instructions). This plan adds to them and overrides none.
- Where the plan leaves a small design choice open, make it and list it in
  the final report. Anything that would change what the owner asked for, or
  that the project rules reserve for the owner, goes to the owner.
- Read `.ai/rules/index.md` and every rule file matching what you touch before
  editing. Activate the project skills for the domain (Pest, Inertia Vue,
  Wayfinder, Tailwind, Laravel best practices).
- Every change is tested (Pest feature tests, factories, named users where
  order is asserted). Run only the affected tests while working.
- Commit after each part. Before the last commit: `vendor/bin/pint --dirty
  --format agent`, `composer ci:check`, then `npm run build` and commit the
  built assets separately ("Build the assets"), as earlier commits do.
- Do not deploy and do not push.
- Look at every changed screen in the UI review sandbox (see the memory note
  "UI review sandbox") at 360 px and at 1440 px, in both skins and in both
  languages, before calling a part done.
- Every new string goes into both `resources/js/lang/en` and `nb` (and
  `lang/en`, `lang/nb` for server text). British English.
- At the end, record the durable decisions with the Boost `record-rule` tool
  (listed under "Rules to record").

### Tests of behaviour that is removed: needs the owner's yes

CLAUDE.md says no test is deleted without approval. Part 3 removes two
behaviours that have tests: automatic read receipts and the double-click
mark. The tests concerned are the automatic-receipt cases in
`ChatBroadcastEventsTest`, `ConversationListTest`, `PrivacySettingsTest` and
`SettingsPagesTest`, and the parts of `MessageSeenTest` about the setting.
Before deleting any of them, check that the owner has said yes to exactly
this in the conversation that started the session. If not, ask once, and do
the rest of the plan meanwhile. Rewriting a test to assert the new behaviour
is ordinary work and needs no approval. No other test is deleted.

## Part 1 — "Flyer" instead of "leaflet" (English text only)

Rename what people read in English: Leaflet → Flyer, leaflets → flyers.

- `resources/js/lang/en/*.json` (about 33 lines, mostly `leaflets.json`, also
  nav, notifications, settings, people, privacyNotice, moderation), and
  `lang/en/*.php` (push and mail text).
- Norwegian stays "flyveblad".
- Code, classes, tables, route names and the `/leaflets` address stay as they
  are. Do not rename identifiers.
- Check `grep -rni leaflet resources/js/lang/en lang/en` returns nothing that
  a person reads. Update tests that assert the English wording.

## Part 2 — Mute a contact's flyers

Today a friend or followed person can be muted for events only
(`ContactTagPreference`, `MuteDialog.vue`). Add the same for flyers. Flyers
have no categories, so it is one switch per contact.

Server
- Migration: table `contact_leaflet_mutes` (`user_id`, `contact_user_id`,
  timestamps, unique pair, both foreign keys cascade on delete).
- `User::leafletMutedContacts()` (belongsToMany on that table). No model of
  its own unless a sibling convention requires one.
- `ContactLeafletMuteController` with `store` and `destroy`
  (`PUT`/`DELETE contacts/{contact}/leaflet-mute`, beside the tag-preference
  route). Authorise as `UpdateContactTagPreferenceRequest` does: the contact
  is a friend or someone the user follows.
- `LeafletFeedQuery::visible()`: the two branches for a person's flyers (as
  friend, as follower) leave out authors the viewer muted. Untouched: the
  viewer's own, official ones, and organizers' flyers.
- A muted person's flyer still opens from a direct link, and
  `NewLeafletResponse` is unchanged (a reply to your own flyer always reaches
  you).
- `UserProfileController`: the `mute` prop gains `leaflets: bool`.
  `ContactsController`: the muted summary covers flyers too.
- `PersonalDataExport`: mutes are the user's own data. If event mutes are not
  in the export yet, add both kinds; keep `DataExportTest` green.

Client
- `MuteDialog.vue`: title becomes "Mute {name}"; two sections, "Events" (as
  now) and "Flyers" (one `SwitchRow`: "Hide {name}'s flyers", saved at once).
- People page and profile: wherever "Muted: …" / "All muted" is shown, show
  the flyer mute as well.

The standing rule holds: nothing may let the muted person tell
(`.ai/rules/http-controllers.md`, "Friends count as followers").

Tests: muted friend's and muted followed person's flyers leave the feed;
official and own flyers stay; direct link still opens; only a friend or
follower can be muted; unmuting restores; profile and contacts props.

## Part 3 — "Seen" as a button among the reactions

How the owner's request was read (confirm with the owner if the starting
conversation does not already settle it): marking a message as seen becomes
a deliberate button instead of a double click, and the automatic "Seen" with
its privacy setting goes, because the button replaces it.

What changes for the reader
- Remove the double click / double tap in `ChatBubble.vue` (`tryMarkSeen`,
  the tap timing in `onPointerUp`, `@dblclick`) and the "Let {name} know
  you've seen this" items in the bubble's "…" menu and in the phone action
  sheet (`messages/Show.vue`, around the `actOnSheet(markSeen)` button).
- Add a "Seen" button (double-check icon and the word, "Seen" / "Sett") in
  the row of quick reactions: the hover toolbar in `ChatBubble.vue` and the
  reaction row of the phone action sheet. Only on someone else's message that
  is not deleted and not pending. 44 px touch target; the phone row must fit
  360 px with the five emoji, the picker button and Seen.
- It is a toggle, shown pressed when the reader has marked the message:
  pressing again takes the mark back. Add `MessageSeenController::destroy`
  (`DELETE …/seen`), same authorisation as `store`, also broadcasting
  `MessageUpdated` to the others.
- A reaction and a Seen mark are independent (the mark keeps its own table,
  `message_seen_marks`); the one-reaction-per-person rule is untouched.
- Drop the "{name} will see that you've seen it" toast. Instead the reader
  sees their own mark where the others see it (today their own is filtered
  out of the line under the bubble).

What the sender gets
- No push, no Activity entry, no badge, no sound, no unread count, and the
  conversation does not move in the list. Verify each (the code already sends
  none; check that the client treats `MessageUpdated` as a quiet update) and
  pin it with tests using `Notification::fake()` and the conversation list.
- When they open the conversation, or have it open, the message shows "Seen"
  (direct chat) or the faces (group), as the deliberate marks do today.

What goes
- Automatic read receipts entirely: `users.share_read_receipts` (migration
  dropping the column), its switch on `settings/Privacy.vue`, the request
  rule, `PrivacyController`, `types/auth.ts`, the factory default, the
  settings strings in both languages, `PersonalDataExport`.
- `App\Events\ConversationRead`, `ConversationParticipant::
  readReceiptChannelsFor()`, the two dispatches (`ConversationController::
  show`, `ConversationReadController::store`), the `conversation.read`
  listener in `resources/js/realtime/conversation.ts`, `last_read_at` in the
  `participants` prop, and `readTimes` / `seenBy` in `messages/Show.vue` with
  the `seenBy` prop of `ChatBubble`. `seenAs` stays (caption or faces).
  Confirm with grep that nothing else listens before deleting.
- Marking a conversation read for the user's own badges
  (`markRead`, `BadgesUpdated`) stays exactly as it is.
- Mentions of read receipts in the privacy notice text, if any.

Tests: `MessageSeenTest` asserts the new behaviour (mark, take back, own
message refused, outsider refused, nothing notified, list order and unread
unchanged); the typing-indicator cases stay. For the tests of the removed
behaviour, see "needs the owner's yes" above.

## Part 4 — Event filters

### Why

The filters that exist (dates, distance order, categories with
subcategories, hosts, groups) sit behind one "Filters" chip on phones and at
the bottom of the right-hand column on wide screens, so the owner took the
category filter for removed. The owner's decision (2026-12-03): no new
filter bar. The existing panel moves up, takes the search field in, and is
folded; the new options go inside the existing form.

### Where the filters sit (owner's decision)

List page, wide screens (`xl`, where the right-hand column shows):

- The Filters panel moves to the top of the column, above the mini month
  and "Coming up".
- The search field leaves the main column and becomes the first thing in
  that panel. It is always visible.
- Everything else in the panel is folded under the search field: one row
  "Filters" with the number of active filters and a chevron. Unfolded, it
  shows `EventFiltersForm` (compact, applied as you change it, as now) and
  "Clear all".
- Folded by default. It opens by itself when the page loads with a filter
  from the form active, and keeps its state across the visits that filtering
  makes (`preserveState`). (The opening on load is this plan's choice, so an
  active filter is never hidden; report it.)

List page, below `xl` (no right-hand column): the search field stays at the
top of the main column, with a filter button beside it (sliders icon, the
count of active filters) that opens the existing `EventFilterSheet`. Same
search state as on wide screens; only one of the two fields is shown.

The chip row keeps only `Invitations` (with its badge), `Going` and
`Hosting`. `All`, `This weekend`, `Near me` and the `Filters` chip leave the
row. Pressing a pressed chip releases it, as now. "This weekend" and "Near
me" remain inside the form (date presets, the near-me switch). Clearing
everything is "Clear all" in the panel and the sheet, and the button of the
empty state. Remove what the shorter row leaves unused (`isAll`,
`toggleWeekend`, `toggleNear`, `usePressedChipInView` if nothing else needs
them) and their strings.

Calendar page: its filter panel in the right-hand column is folded the same
way, and stays where it is, under the day agenda (this plan's choice: the
agenda belongs to the day picked in the grid). It has no search field. If it
has the same chip row, it keeps the same three chips and opens its sheet
from a filter button on small screens. It carries `their` like the other
shared filters.

`EventFiltersForm.vue` stays one component and gains the options below.
Keep the query string minimal as `queryFromState` does; update
`activeFilterCount`, `emptyState`, `stateFromFilters`.

### When

Presets: Any time · Today · Tomorrow (new) · This weekend · Next 7 days ·
Next 30 days (new) · a from/to range. Client only.

### Where

- As now: my location or a searched place, which orders nearest first.
- New: a radius, `within_km` ∈ 5, 10, 25, 50, 100 (chips; "Any distance" is
  the default). Only with a near point. In SQL in `EventFeedQuery`
  (`withinKm($query, $nearPoint, $km)`): a bounding box plus the same
  equirectangular arithmetic as `ordered()`, so it runs on SQLite and MySQL.
  Events without coordinates drop out while a radius is set.

### Categories

Same data and same `tags[]` parameter. Restore the narrowing the old
`CategoryFilterList.vue` had (`git show 48191f2^:resources/js/components/
CategoryFilterList.vue`; `MuteDialog.vue` still works this way): a main
category alone means everything under it; choosing subcategories replaces the
main one with just those; un-choosing the last falls back to the main one.
Share the logic between the filter and `MuteDialog` if that comes naturally.

### People: who × what they are doing

Two rows of chips.

Who: `Friends` · `People I follow` · `Organizers I follow` (new) · the
viewer's groups · single people (searchable list, as now).

They are: `Hosting` · `Going` · `Interested` · `Can't go`.

- Pressing a Who chip with nothing pressed under "They are" presses Hosting
  (today's behaviour). Pressing a "They are" chip with no Who presses
  Friends. Clearing the last chip of either row clears both.
- Parameters: `owner_filter[]` (tokens `friends`, `following`, `organizers`,
  numeric user ids) and `group_id` as today; new `their[]` ∈ `hosting`,
  `going`, `interested`, `not_going`. `owner_filter` without `their` means
  hosting, so old addresses keep working. Unknown values are ignored.
- The people set P: the union of the tokens' people, cut down to the group's
  members when a group is given; with only a group, its members; with
  neither but an answer in `their`, the viewer's friends. Numeric ids count
  only if they are a friend or someone the viewer follows.
- An event matches when any chosen relation holds for someone in P:
  - hosting: `events.user_id` ∈ P (unchanged), or, for the `organizers`
    token, `organizer_id` among the organizers the viewer follows;
  - going / interested / not_going: an `event_attendees` row of someone in P
    with that status (`attending` / `interested` / `not_attending`; never
    `no_response`) that the viewer may see.
- Whether the viewer may see an answer is exactly the rule of the event page
  and of `goingFaces()`: `attendance_visibility` is `everyone`, or `friends`
  and the attendee is the viewer's friend, or the viewer hosts the event.
  `none` never. Put the rule in one place usable in SQL (a scope on
  `EventAttendee`, e.g. `visibleTo(User $viewer)`) and keep
  `isVisibleGiven()` in step with it.
- Which events: with only `hosting`, the base stays `visible()`. With an
  answer relation, the base widens to what `Event::isVisibleTo()` allows:
  `visible()` plus searchable events. Add `EventFeedQuery::reachable()` for
  that. Never a private event the viewer is not invited to, never a
  stranger's public (not searchable) event.
- Mutes hold in the widened part too: a searchable event hosted by a person
  the viewer muted (wholly, or for one of its categories) stays out unless
  the viewer has an attendee row. Extract the mute conditions of `visible()`
  into one private method and use it in both. A muted friend's own answers
  still count: the mute is about what they host and post.
- All of it in SQL through `EventFeedQuery` (rule: "Event lists must stay in
  SQL"); move `applyContactFilters` out of the controller into the service
  if that keeps it readable. Mind the query count on a page.

The card must say why an event is there. When an answer relation is active,
`summarizeEvents` adds `people_answers` (up to four of the matching people
per event, friends first, each with `status`, plus the total), from one query
for the page. `EventCard.vue` shows it as one quiet line: "Kari is going",
"Kari and Ola are interested", "Kari and 2 others are going", "Ola can't go"
(vue-i18n plurals; see `.ai/rules/js-lang.md`). The calendar rows need no
line.

Because answers now travel further, add a sentence to
`AttendanceVisibilityDialog.vue` under the choices: friends who may see your
answer can also find the event through it. No change to defaults.

### Tests (extend `EventListFilterTest`, `EventCalendarTest`)

- A friend's answer brings in: a searchable event of a stranger; an event
  already in the feed. It does not bring in: a private event the viewer is
  not invited to; a stranger's public event.
- Answer visibility: `everyone` shows; `friends` shows for a friend and not
  for a mere follower; `none` never; `no_response` never; the host sees all.
- `not_going` appears only when asked for; `going` does not include it.
- Who: friends, following, a group, a single person, a numeric id of a
  stranger ignored; `owner_filter` alone still means hosting; `organizers`.
- Mutes hold in the widened set; an invitation still wins over a mute.
- `people_answers` on the card: who, status, total, friends first, nothing
  the viewer may not see.
- `within_km`: inside, outside, no coordinates, ignored without a near point.
- Category narrowing is client logic: cover the helper with whatever unit
  test set-up the project has for TypeScript, else leave it to the review in
  the browser and say so.
- The `mine` chips still work (`invited`, `going`, `hosting`), and a text
  search still combines with every filter.
- Pagination and query-count tests still pass.

## Left out on purpose

A filter bar of dropdown chips (the owner chose the smaller change above), a
"Not answered" chip, time of day and weekday filters, saved filters, ordering
by popularity, past events as a preset, renaming the `/leaflets` address or
any identifier.

## Rules to record

- Seen on a message is only ever deliberate; there are no automatic read
  receipts and no setting for them; a Seen mark notifies nobody.
- English text says "flyer"; code, tables and addresses say "leaflet".
- Flyer mutes: where they live and what they leave alone.
- The People filter: who × relation, the answer-visibility rule in one
  place, `reachable()` and why mutes apply there.
- Where the event filters sit (owner's decision 2026-12-03): top of the
  right-hand column with the search field inside, folded; a filter button
  beside the search field on small screens; only the chips Invitations,
  Going and Hosting.

## Final report

What was built per part, the choices made where the plan left room, anything
not done, test and check results as they actually came out, and that nothing
was deployed. This file can be removed once the owner has read the report.
