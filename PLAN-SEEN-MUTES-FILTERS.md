# Plan: Seen button, flyer mutes, the name "flyer", event filters, forwarding and guest lists

Written 2026-12-03 for one Opus session working alone. Six parts, smallest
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

### Tests of behaviour that is removed

CLAUDE.md says no test is deleted without approval. The owner gave it on
2026-12-03 for exactly these: the tests of automatic read receipts and of
the double-click mark, which Part 3 removes. They are the automatic-receipt
cases in `ChatBroadcastEventsTest`, `ConversationListTest`,
`PrivacySettingsTest` and `SettingsPagesTest`, and the parts of
`MessageSeenTest` about the setting. The approval covers nothing else: any
other test that seems to be in the way is rewritten, or goes to the owner.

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

Confirmed by the owner on 2026-12-03: marking a message as seen becomes a
deliberate button instead of a double click, and the automatic "Seen" goes
altogether, with its privacy setting.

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
unchanged); the typing-indicator cases stay. The tests of the removed
behaviour are deleted, as approved above.

## Part 4 — A public event is open to everyone, for now

Today there are three tiers: private (invited people only), public (the
host's friends and followers, and nobody else: a stranger with the link gets
a 403), and searchable (anyone; reached with "Make searchable for everyone"
on the event page, stamped `searchable_paid_at`, built as the future paid
tier). The owner's decision (2026-12-03): the split between public and
searchable is for later. For now a public event is open to everyone, as a
searchable one is.

- One switch, so the later split is a one-line change: a config value
  (e.g. `config('events.public_open_to_all')`, default true, env override)
  read in one helper (e.g. `EventVisibility::openToAll()` returning the
  tiers anyone may see). No data migration; the three enum values, the
  column and `EventSearchabilityController` with its route stay.
- Every rule that asks "is it searchable?" asks the helper instead. Find
  them with `grep -rn Searchable app`: `Event::isVisibleTo()`,
  `EventFeedQuery::searchable()`, `ofOwner()`, `ofOrganizer()`, and whatever
  else reads the tier (policies for commenting and answering, private
  images, the calendar file, moderation). With the switch on, a public event
  behaves exactly as a searchable one does today everywhere.
- The feed (`EventFeedQuery::visible()`) is unchanged: strangers' public
  events do not flow into anyone's list. They are found in search, on the
  host's profile or organizer page, by link, and through forwards (Part 5).
- With the switch on, hide "Make searchable for everyone" and the texts
  about searchability, and reword what describes public, in both languages
  (today: "Your friends and followers are told and can answer"; it must now
  say that anyone can find it, and that friends and followers are told).
- Tests: with the switch on, a stranger opens a public event, finds it in
  search and on the profile, and it stays out of their feed; with it off,
  today's behaviour (keep the existing tests running in that state rather
  than deleting them). Private is untouched in both.

## Part 5 — Event filters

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
from a filter button on small screens.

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

### "Hosted by friends" and "Forwarded by friends" (owner's decision)

Two separate choices in the form's section about people (rename its heading
from "Organizers" to "People" / "Folk"):

- **Hosted by friends** ("Arrangert av venner"): the existing `Friends`
  chip, token `friends` in `owner_filter[]`, renamed. Meaning unchanged:
  events a friend hosts.
- **Forwarded by friends** ("Videresendt av venner"): new token `forwarded`
  in `owner_filter[]`. Events at least one friend has forwarded (next
  section).

The tokens are OR'ed as today, so both pressed gives the union. `People I
follow`, single people and groups keep meaning hosting, exactly as now. One
addition: `Organizers I follow` (token `organizers`: `organizer_id` among the
organizers the viewer follows). Numeric ids and unknown values behave as now.
The calendar shares the filter, as it shares `owner_filter` today.

### Forwarding an event (owner's decision)

A person forwards an event to their friends in one of two ways:

1. By answering it with the answer shown: any answer (`attending`,
   `interested`, `not_attending`; never `no_response`) whose
   `attendance_visibility` is `everyone` or `friends`. This is automatic.
2. By pressing a new **Forward** button, without having to answer.

Forwarding is derived, not copied: "U forwards E" is true when U has a
forward row for E or an answer as in point 1. Nothing is written when
someone answers, so changing the answer or who sees it needs no syncing.

Data and server
- Migration: `event_forwards` (`event_id`, `user_id`, `created_at`, unique
  pair, both foreign keys cascade). `Event::forwardedBy()` /
  `User::forwardedEvents()` (belongsToMany); no model of its own unless a
  sibling convention requires one.
- `EventForwardController` with `store` and `destroy`
  (`PUT`/`DELETE events/{event}/forward`). Allowed when the user may view
  the event, does not host it, and the event is public or searchable and not
  deleted. A private event cannot be forwarded with the button.
- Put "forwarded by one of these users" in one place usable in SQL
  (`EventFeedQuery`), combining the forward rows and the answer rule; keep
  the answer rule beside `EventAttendee::isVisibleGiven()`.
- Forwarding never shows an event to someone who may not see it. With the
  `forwarded` token the base widens from `visible()` to what
  `Event::isVisibleTo()` allows: `visible()` plus the events open to
  everyone (Part 4's helper: public and searchable for now). Add
  `EventFeedQuery::reachable()` for that. Never a private event the viewer
  is not invited to. So a forward can bring a stranger's public event into
  the list, and nothing the viewer could not have opened anyway.
- Mutes hold in the widened part too: an open event hosted by a person
  the viewer muted (wholly, or for one of its categories) stays out unless
  the viewer has an attendee row. Extract the mute conditions of `visible()`
  into one private method and use it in both. A muted friend's forwards
  still count: the mute is about what they host and post.
- Forwarding sends nothing: no push, no Activity entry, no badge. It only
  feeds the filter. (This plan's choice; report it.)
- All of it in SQL through `EventFeedQuery` (rule: "Event lists must stay in
  SQL"); move `applyContactFilters` out of the controller into the service
  if that keeps it readable. Mind the query count on a page.
- `PersonalDataExport`: the user's forwards are their own data; add them.

The Forward button
- On the event page beside the answer control (`RsvpControl`, both places
  it is rendered in `events/Show.vue`). On `EventCard.vue` beside the answer
  control too, as an icon button with a spoken label, if it fits at 360 px
  without wrapping; otherwise the event page only, and say so in the report.
- Not shown to the host, nor on a private event.
- A toggle: "Forward" → "Forwarded" (pressed); pressing again takes the
  forward back.
- When the person's answer is shown to friends, the event is forwarded
  already: the button shows as pressed, and pressing it opens the existing
  `AttendanceVisibilityDialog`, where hiding the answer is what stops it.
- The event page gets a `forward` prop (may forward, has a forward row,
  forwarded by answer); `summarizeEvents` the same for cards if the button
  goes there.
- A short hint with the button (title or the dialog text): friends find the
  event under "Forwarded by friends".
- Add a sentence to `AttendanceVisibilityDialog.vue` under the choices: when
  friends can see your answer, the event is also forwarded to them. No change
  to defaults.

What the card says (owner's decision). No line about why an event is in the
list, and nothing about which answer a friend gave. One exception: an event
the viewer would not have had in their list without a forward, that is, one
outside `visible()` that came in through the widened part. Its card says
"Forwarded by one of your friends" / "Forwarded by 3 of your friends"
("Videresendt av én av vennene dine" / "Videresendt av 3 av vennene dine";
vue-i18n plurals, see `.ai/rules/js-lang.md`).

- `summarizeEvents` adds `forwarded_by_count` for those events only (null
  for every event that is in `visible()`, and whenever the `forwarded` token
  is off): the number of the viewer's friends forwarding it, by button or by
  shown answer. Worked out for the whole page in a fixed number of queries.
- The line is a button above the card's stretched link. Pressing it opens a
  popup listing the forwarders, each a row linking to their profile: names
  only, not how they forwarded or what they answered.
- The list is fetched when the popup opens (`GET events/{event}/forwarders`,
  JSON, authorising `view` on the event): the viewer's friends who forward
  it, under the same rule as the filter. Build it like Part 6's guest list
  popup and share what can be shared.
- The calendar rows need no line.

### Tests (extend `EventListFilterTest`, `EventCalendarTest`)

- `friends` still means hosted by a friend and nothing more; `forwarded`
  alone does not include an event a friend merely hosts; both give the
  union; `People I follow`, a group and a single person still mean hosting;
  `organizers` works.
- `forwarded` brings in: a stranger's public or searchable event a friend
  answered visibly or forwarded with the button; an event already in the
  feed that a friend forwarded. It does not bring in: a private event the
  viewer is not invited to; an event only a followed non-friend forwarded;
  and, with Part 4's switch off, a stranger's public event.
- All three answers forward; `no_response` does not. Visibility `everyone`
  and `friends` forward; `none` does not, unless the button was pressed.
- The button: forward, take back; refused for the host, for a private event,
  for an event the user may not see; nothing is notified.
- Mutes hold in the widened set; an invitation still wins over a mute.
- `forwarded_by_count`: the number for an event that is only there through
  a forward; null for one already in the feed that a friend also forwarded;
  null with the filter off.
- The forwarders endpoint: friends only, by button and by shown answer, no
  answer set to `none`, nothing about the answer in the response; 403 for an
  event the user may not see.
- The event page's `forward` prop in each state.
- `within_km`: inside, outside, no coordinates, ignored without a near point.
- Category narrowing is client logic: cover the helper with whatever unit
  test set-up the project has for TypeScript, else leave it to the review in
  the browser and say so.
- The `mine` chips still work (`invited`, `going`, `hosting`), and a text
  search still combines with every filter.
- Pagination and query-count tests still pass.

## Part 6 — The guest list from an event card

On `EventCard.vue` the foot shows faces and "x going" / "y maybe". Today a
click there opens the event, like the rest of the card. The owner wants a
popup with the people instead.

- The faces and "x going" open the list on Going; "y maybe" opens it on
  Maybe. They become buttons above the card's stretched link (as the card's
  other controls are); the rest of the card still opens the event. With a
  count of zero there is nothing to press.
- The popup is an `AppDialog` with the two lists (Going, Maybe), each person
  a row linking to their profile. Reuse the full guest list inside
  `GuestFaces.vue` by extracting it into a shared component if that comes
  naturally; the event page must look and behave as before.
- The people are fetched when the popup opens: a JSON endpoint
  (`GET events/{event}/guests`, authorising `view` on the event), made the
  way the project's other JSON calls from components are made. Show a
  skeleton while it loads.
- Who is listed follows the event page exactly: the host sees everyone;
  others see themselves and those whose `attendance_visibility` lets them
  (`isVisibleGiven`). The counts on the card include answers the viewer may
  not see, so the endpoint also returns how many are left out per list, and
  the popup ends the list with just "and 3 more" ("og 3 til"), with no
  explanation (owner's wording: people know why they are not named).
- Do not mount a dialog per card up front; a page shows thirty cards.
- It works wherever `EventCard` is used (list, calendar day, profiles,
  organizer pages).

Tests: the endpoint for host, friend, stranger; `friends` and `none`
visibility; the left-out numbers; 403 for an event the user may not see; a
deleted event.

## Left out on purpose

A filter bar of dropdown chips and filtering on the kind of answer friends
gave (the owner chose the smaller changes above), a "Not answered" chip,
notifying friends of a forward, forwarding to chosen people, time of day and
weekday filters, saved filters, ordering by popularity, past events as a
preset, renaming the `/leaflets` address or any identifier.

## Rules to record

- Public is open to everyone for now (owner's decision 2026-12-03): the one
  switch and helper, that the feed is unchanged, and that the paid
  searchable tier is kept for later.
- Seen on a message is only ever deliberate; there are no automatic read
  receipts and no setting for them; a Seen mark notifies nobody.
- English text says "flyer"; code, tables and addresses say "leaflet".
- Flyer mutes: where they live and what they leave alone.
- Forwarding (owner's decision 2026-12-03): a shown answer forwards by
  itself, the Forward button does it without an answer; derived, never
  copied; it never widens who may see an event; it notifies nobody;
  `reachable()` and why mutes apply there. "Hosted by friends" and
  "Forwarded by friends" are separate filters.
- The guest list from a card follows the event page's visibility rule and
  ends with a plain "and 3 more" for those it leaves out, unexplained.
- Where the event filters sit (owner's decision 2026-12-03): top of the
  right-hand column with the search field inside, folded; a filter button
  beside the search field on small screens; only the chips Invitations,
  Going and Hosting.

## Final report

What was built per part, the choices made where the plan left room, anything
not done, test and check results as they actually came out, and that nothing
was deployed. This file can be removed once the owner has read the report.
