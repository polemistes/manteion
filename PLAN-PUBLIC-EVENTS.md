# Plan: two event lists — your own, and public events

Written 2026-12-06 for one session working alone, after a design talk with
the owner. Six parts, in order. Each part is one or more commits of its own;
nothing is deployed.

## Why

The owner: "Now it is almost impossible to see anything you have not
specifically asked for." Public events have been open to everyone since
2026-12-03, but the only way to them is a link at the bottom of the list
("Find public events", `events/Search`). Most people will want to see what
is on beyond their own circle, without the app deciding it for them.

## How to work

- Work alone. No workflows. A single subagent only where it improves the
  result (an independent review at the end, say), and it must save its work
  as it goes.
- All project instructions apply as usual (CLAUDE.md, `.ai/rules`, the
  owner's standing instructions). This plan adds to them and overrides none.
- Read `.ai/rules/index.md` and every rule file matching what you touch
  before editing. Activate the project skills for the domain (Pest, Inertia
  Vue, Wayfinder, Tailwind, Laravel best practices).
- Where the plan leaves a small design choice open, make it and list it in
  the final report. Anything that would change what the owner decided (next
  section) goes to the owner.
- Every change is tested (Pest feature tests, factories, named users where
  order is asserted). Run only the affected tests while working.
- Commit after each part. Before the last commit: `vendor/bin/pint --dirty
  --format agent`, `composer ci:check`, then `npm run build` and commit the
  built assets separately ("Build the assets"), as earlier commits do.
- Do not deploy and do not push.
- Look at every changed screen in the UI review sandbox (memory note "UI
  review sandbox") at 360 px and at 1440 px, in both skins and both
  languages, before calling a part done. The development database has no
  upcoming public events: make test data in the sandbox copy only, never in
  the development database.
- Every new string goes into both `resources/js/lang/en` and `nb` (and
  `lang/en`, `lang/nb` for server text). British English.
- No test is deleted without the owner's yes. Nothing here should need it:
  rewriting a test to assert the new behaviour is ordinary work. If a
  deletion does seem needed, ask once and carry on with the rest.

## What the owner decided (2026-12-06)

These are settled. Do not reopen them.

1. **Two lists on Events.** The own list (what is connected to you) and a
   list of public events.
2. **The user chooses what they see, not the app.** The owner calls this the
   primary reason for building Manteion. Lists are ordered only in ways the
   user picked and narrowed only by their own filters and mutes. Nothing is
   ranked, promoted or suggested by the app, and prominence is never sold.
   An order by popularity would fit the principle (the user picks it, and it
   counts real answers), but it is not built now.
3. **Public events stay free to show to everyone for the foreseeable
   future.** The difference between a connected public event and one with no
   connection to you stays in the code and out of the interface. When
   reaching unconnected people becomes paid, it is a choice on the event
   form; the lists look the same and some events simply stop showing.
   `config('events.public_open_to_all')` stays on. Do not touch the event
   form.
4. **A friend's forward is a connection.** A public event that a friend
   forwards belongs in your own list by default, and stays visible to you
   when payment starts, also when the host has not paid. Anyone who can see
   an event may forward it, so a forward travels on from friend to friend.
5. **The public list has two limits, always in view, and an order.**
   - Where: "within x km of y". y is your position, a place you search for,
     or anywhere.
   - When: a menu — Today, This weekend, Next 7 days, Next 30 days, Any
     time — ending with "Choose dates…", which opens a calendar where a
     range is easy to make. No slider.
   - Order: by time, nearest, or recently added.
   - Categories as chips.
6. **Accepted as proposed** ("This is great"):
   - Defaults are Anywhere and Any time, ordered by time, so nobody starts
     with an empty list. A place, once picked, starts at 25 km.
   - The place and the categories are remembered, because they are about
     the person. When and the order start afresh on each visit.
   - A picked place is stored on the account. "Near me" is never stored on
     the server: the device is asked each time.
   - Where the list ends: a line such as "Nothing more within 25 km in the
     next 7 days", with two buttons, "Widen the area" and "Look further
     ahead". Never a dead end.
   - No hidden linkage: choosing "Nearest" does not change When by itself.
   - Your own list flows into public events where it ends. That section is
     the top of the public list as the user has set it up, never a
     selection, and it can be switched off on the section itself.
   - No new marking on cards.

Proposed earlier in the talk and not objected to:

- The public list holds every public event you may see, not only those
  from strangers. Someone asking what is on in town on Saturday wants the
  whole answer.
- The calendar stays personal. Answering a public event already puts it in
  your own list and calendar.
- Nothing from the public list ever notifies anyone.
- It must be possible to hide a host's events: people and organizers alike.

Everything else below is this plan's choice, not the owner's. Change it if
it turns out wrong in the sandbox, and say so in the report.

## How it stands in the code (checked 2026-12-06)

- `EventFeedQuery::visible()` is the own list: your own events, those you
  have an attendee row for, your organizers' events, followed organizers'
  public events, and friends' and followed people's public events, minus
  muted people. **Friends' forwards are not in it.** They only show with the
  `forwarded` filter pressed (`hostedOrForwarded([])` returns `visible()`).
- `reachable()` is `visible()` plus events open to all
  (`EventVisibility::openToAll()`), with person mutes applied.
- `searchable()`, which the public page uses, is the open-to-all events
  with **no mutes applied**.
- `EventController@search` → `events/Search.vue`: a search field, top-level
  category chips, and a "Near me" chip that only orders (device position
  only, no radius, no place search). From today on, no date limit, no
  "recently added", no day headings.
- `EventFeedQuery::ordered()`: a near point by itself means nearest-first;
  `sort=added` overrides it. `withinKm()` drops events without coordinates.
- No place is stored for a user. The near point lives in the URL only, at
  5 decimals.
- Mutes are `ContactTagPreference` rows (a person, wholly or per category).
  Only a friend or a followed person can be muted
  (`UpdateContactTagPreferenceRequest::authorize`). Organizers cannot be
  muted at all, and muting a spokesperson deliberately does not hide their
  organizer's events.
- `Event::isVisibleTo()` and `isForwardableBy()` decide what a person may
  open and forward. The card's "Forwarded by 3 of your friends"
  (`forwarded_by_count`) is only computed with the `forwarded` filter on.
- An event is tagged with its categories' parents too
  (`EventStartingPoints::tagIdsWithParents`), so a main category's slug
  finds events tagged with a subcategory.
- The privacy notice already says a "Near me" position is sent with the
  search and not saved (`privacyNotice.json`, `places`).
- Two rules were recorded today in `.ai/rules/http-controllers.md`: "The
  user chooses what they see…" and "Decided, not built yet: a friend's
  forward makes a public event a connected one".

## Part 1 — A friend's forward is a connection

Server, and the card's forwarded line.

- A **public or searchable** event that one of the viewer's friends forwards
  (`EventFeedQuery::whereForwardedBy`, friends only) is connected to the
  viewer:
  - it is in the own list and the calendar by default;
  - `Event::isVisibleTo()` lets the viewer open it, also with the switch
    off; `isForwardableBy()` then lets them forward it on, with no further
    change.
- **A private event never travels through a forward.** An answer that
  friends may see also "forwards" (`EventAttendee::scopeForwarding`), and a
  private event has such answers too. Limit the new condition to public and
  searchable events, and test it.
- Mutes hold as before: a forwarded event from a muted person stays out of
  the lists; an attendee row still wins.
- The `forwarded` filter keeps narrowing to what friends forward.
  `hostedOrForwarded()` can become simpler now that forwards are inside the
  connected set.
- "Forwarded by N of your friends" is for events that are in the list only
  through a forward. It must now be worked out for every page of the list
  and calendar, not only with the filter on. Keep it to a fixed number of
  queries per page.
- Part 5 adds a switch that leaves forwards out of the own list. Build this
  part so that the switch only changes what the own list and calendar show,
  never what the person may open: keep "connected" (with forwards) apart
  from "the own list".
- Forwarding still notifies nobody.

Tests (extend `EventForwardTest`, `EventListFilterTest`, `EventCalendarTest`,
`PublicEventsOpenToAllTest`): a forwarded public event is in the default
list with its forwarded line; a private one is not; a muted host's is not;
an attendee row wins; with the switch off, a friend's forward lets the
viewer open the event and forward it on, and their own friend then sees it;
a stranger's unforwarded public event stays closed.

## Part 2 — The public list as the second tab

- Address `/events/public`, route name `events.public`, page
  `events/Public.vue`. `/events/search` redirects there and keeps its query
  string. Both routes sit before `/events/{event}` in `routes/web.php`.
- The query is **the public events the viewer may see**: `reachable()`
  narrowed to public and searchable events. With the switch on that is every
  public event minus muted hosts; with it off, searchable events from anyone
  plus connected public ones. Test both. Drop `searchable()` if nothing else
  uses it.
- Two tabs on both pages: **Mine** and **Public** (nb: "Mine" and
  "Offentlige"). They are links. The own list stays the page the Events tab
  opens (`lib/quickTabs.ts` and `QuickTabsTest` unchanged). They must not be
  mistaken for the List/Calendar switch beside them: judge the placement in
  the sandbox at 360 px. The public page is a root page now: no back button.
- The public list gets the own list's day headings when it is ordered by
  time. Move the sectioning out of `events/Index.vue` into something both
  pages use; do not copy it.
- The calendar stays personal: no List/Calendar switch on the public tab.
- Point the own list's "Find public events" and "Search public events for
  …" links at the new route.

## Part 3 — What is remembered

- On the account, following the `notification_settings` precedent (one JSON
  column and a method that fills in defaults), unless a sibling convention
  says columns:
  - Where, in one of three states: **Anywhere** (the default); **a picked
    place** (label, latitude, longitude, rounded to 3 decimals); **Near me**
    (only the choice itself, never coordinates).
  - The distance: one of `EventFeedQuery::RADII_KM`, or none.
  - The categories picked on the public list (tag slugs).
  - Two switches for Part 5, both on by default: forwards in my list, and
    public events where my list ends.
- One endpoint saves them (for example `PUT events/public/preferences`),
  validated, and redirects back to the public list. **A GET never writes**:
  the tab pages are read ahead.
- `PersonalDataExport`: add all of it under the account's settings.
- Privacy notice, both languages: say that a place chosen for public events
  and the category choices are saved with the account, and keep the
  sentence that a "Near me" position is not. Check that the notice stays
  true after Part 4.

## Part 4 — Where, When and Order

```
[ Mine ][ Public ]
[ search …………………… ]
[ Near Oslo · 25 km ▾ ]  [ Any time ▾ ]
[Music] [Food] [Outdoors] [Sport] →
Order: By time ▾
```

**Where** (a menu; a sheet or dialog on a phone)
- Near me · another place (search with `useNominatimSearch`; mind the rule
  that nothing is searched until asked) · Anywhere.
- With a point: the distance steps 5, 10, 25, 50, 100 km and "Any
  distance". A newly picked point starts at 25 km.
- A choice here is saved (Part 3) and the list reloads.
- Near me: the page asks the device, as today, and sends the position with
  the request at 3 decimals. While waiting, a skeleton, not a list from
  everywhere. If the device says no: a toast, and what happens to the list
  for that visit is your choice.
- An event without coordinates drops out under a distance limit. That is
  accepted: "Anywhere" or "Any distance" shows it.

**When** (a menu)
- Today · This weekend · Next 7 days · Next 30 days · Any time · Choose
  dates…
- nb: I dag · I helgen · Neste 7 dager · Neste 30 dager · Når som helst ·
  Velg datoer …
- The server works the days out in the viewer's time zone
  (`EventFeedQuery::timeZone()`, `happeningBetween()`; see the rule "Event
  days are the viewer's days"). Send the choice by name (`when=today`,
  `weekend`, `week`, `month`), not as dates, so a reload the next day is
  still right. "This weekend" is the coming Friday to Sunday; from Saturday
  on, what is left of it. "Any time" means from today on, as now.
- Choose dates…: a month grid where the first tap sets the start and the
  second the end; the same day twice is one day. It sends `start_date` and
  `end_date`. Reuse `MiniMonth`'s grid if it can be made selectable without
  harming the own list's.
- Not saved: it starts at Any time on each visit.

**Order**
- By time (the default, with day headings) · Nearest · Recently added.
- It is its own parameter here. A place with "By time" means by time within
  the distance. (`ordered()` ties a near point to nearest-first today; the
  own list keeps that.)
- "Nearest" needs a point. Without one, disable it with a hint or let it
  open Where: your choice.
- Choosing an order never changes Where or When.
- Not saved.

**Categories**: the chip row as today, top-level only, saved (Part 3).

**Where the list ends** (last page, or no events at all, with a Where or
When limit on): one line saying what was looked for, and two buttons.
- "Widen the area": the next distance step; after 100 km, any distance. It
  counts as a Where choice and is saved.
- "Look further ahead": Today or This weekend → Next 7 days → Next 30 days
  → Any time. No such button for chosen dates.

The two menu buttons must fit side by side at 360 px with a long place name
("Near Kristiansund · 100 km"): truncate the name, or stack them.

Tests: each `when` value on both sides of a week's end and around midnight
in the viewer's zone; the order as its own parameter; a distance with "By
time"; stored choices applied when the URL carries none; Near me without
coordinates returns no list from everywhere; the preferences endpoint's
validation.

## Part 5 — Public events where your own list ends, and Settings → Events

- On the last page of the own list, when it is not narrowed (no chip, no
  search, no filter): a section **Public events**.
  - The first five of the public list as the person has set it up: their
    stored Where and categories, any time, by time. Leave out what the own
    list already holds, so nothing shows twice.
  - Under the heading, the setup in words ("Near Oslo · 25 km", or
    "Anywhere"), so it is plain why these are shown.
  - "See all public events" opens the Public tab. "Hide" switches the
    section off, with a toast saying where to switch it on again.
  - It replaces the end note and its links. With the section off or empty,
    the end note stays, pointing at the Public tab.
  - Load it only when it is needed, with a skeleton. It is not part of the
    one-minute poll.
- A new person with an empty own list sees the empty state and the section
  right under it.
- Near me is not stored, so the server cannot fill the section for it. The
  own list must never cause a location prompt by itself: ask the device
  only when permission is already granted, and otherwise show the heading
  with the link alone. Check how the Android app's web view behaves here
  (`.ai/rules/android.md`).
- **Settings → Events**, built like its sibling settings pages (and
  `SettingsPagesTest`):
  - "Events my friends forward": shown in my list, on by default (Part 1).
  - "Public events where my list ends": on by default.
  - "My place": what is stored, and a way to clear it.

## Part 6 — Hiding a host

- **People**: anyone but oneself can be muted, not only friends and
  followed people. The mute dialog on a profile is offered for anyone.
- **Organizers**: a new table `organizer_mutes`, made like
  `contact_leaflet_mutes` (a pair, unique, both keys cascading), with
  `User::mutedOrganizers()` and `PUT`/`DELETE organizers/{organizer}/mute`
  beside the follow routes. One switch per organizer, no categories.
- A muted organizer's events are left out of the public list, the section in
  the own list, and the own list itself, also when the person follows it.
  An attendee row still wins, and a spokesperson always sees their own
  organizer's events. A follower who muted the organizer is not notified of
  its events (`NotifyFollowersOfEvent`).
- Muting a person still does not hide their organizer's events, and the
  other way round.
- Where it is offered: "Hide events from {host}" in the event page's menu
  for someone who is not its host, and on the host's own page. On the card
  only if it fits at 360 px without crowding the answer pills.
- Settings → Events lists the hidden hosts, each with "Show again".
- `PersonalDataExport::mutes()` includes organizer mutes.

## Left out on purpose

- Payment. The switch stays on, the event form is untouched.
- An order by popularity.
- The own list's filters and their layout (rule "Where the event filters
  sit"). A near point there still means nearest-first.
- A calendar or a map of public events.
- Any notification about a public event.
- Subcategories on the public list.
- Reading the public list ahead in `lib/quickTabs.ts`. It marks nothing as
  seen, so the rule allows it; add it only if it is cheap, and keep
  `QuickTabsTest` in step.

## Rules to record

With the Boost `record-rule` tool, at the end:

- Rewrite "Decided, not built yet: a friend's forward…" as built, and bring
  "Forwarding an event: derived, never widening, silent" in line with it:
  a forward of a public event now does widen, friend to friend; a private
  event never; it still notifies nobody.
- The two lists: what each holds, that the public list is `reachable()`
  narrowed to public events and so follows the switch by itself, and that
  the calendar is personal.
- The public list's limits: Where and When always in view, the order a
  separate choice that changes neither; what is saved (place, distance,
  categories) and what is not (when, order); a GET never writes.
- A picked place is stored, "Near me" never is, and the own list never
  prompts for location.
- The section where the own list ends is the top of the public list as the
  person set it up, never a selection.
- Organizer mutes: where they live, what they hide, and what still wins.

## Final report

What was built per part, the choices made where the plan left room,
anything not done, test and check results as they actually came out, and
that nothing was deployed. This file can be removed once the owner has read
the report.
