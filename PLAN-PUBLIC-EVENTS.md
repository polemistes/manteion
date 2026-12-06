# Plan: two event lists — from contacts, and from everyone

Written 2026-12-06 for one session working alone, after a design talk with
the owner. Seven parts, in order (0 to 6). Each part is one or more commits
of its own; nothing is deployed.

Names used below: **the contacts list** is the first tab (today's list);
**the everyone list** is the second tab (today's "Public events" page).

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

1. **Two lists on Events, as two tabs.** The first holds what is connected
   to you; the second holds events from everyone. The owner's names for the
   tabs are "something like 'Of contacts' and 'Of all'".
2. **No unconnected events in the first tab.** An earlier idea, a section of
   public events where the first list ends, was dropped by the owner: two
   tabs are enough to keep apart, and mixing them confuses.
3. **The user chooses what they see, not the app.** The owner calls this the
   primary reason for building Manteion. Lists are ordered only in ways the
   user picked and narrowed only by their own filters and mutes. Nothing is
   ranked, promoted or suggested by the app, and prominence is never sold.
   An order by popularity would fit the principle (the user picks it, and it
   counts real answers), but it is not built now.
4. **Public events stay free to show to everyone for the foreseeable
   future.** The difference between a connected public event and one with no
   connection to you stays in the code and out of the interface. When
   reaching unconnected people becomes paid, it is a choice on the event
   form; the lists look the same and some events simply stop showing.
   `config('events.public_open_to_all')` stays on. Do not touch the event
   form.
5. **A friend's forward is a connection.** A public event that a friend
   forwards belongs in the contacts list by default, and stays visible to
   you when payment starts, also when the host has not paid. Anyone who can
   see an event may forward it, so a forward travels on from friend to
   friend.
6. **The everyone list has two limits, always in view, and an order.**
   - Where: "within x km of y". y is your position, a place you search for,
     or anywhere.
   - When: a menu — Today, This weekend, Next 7 days, Next 30 days, Any
     time — ending with "Choose dates…", which opens a calendar where a
     range is easy to make. No slider.
   - Order: by time, nearest, or recently added.
   - Categories as chips.
7. **Accepted as proposed** ("This is great"):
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
   - No new marking on cards.
8. **The list moves to `/`**, so that opening www.manteion.no needs no
   redirect. The owner asked whether anything spoke against it; nothing
   does (Part 0).

Proposed earlier in the talk and not objected to:

- The calendar stays personal. Answering an event already puts it in the
  contacts list and the calendar.
- Nothing from the everyone list ever notifies anyone.
- It must be possible to hide a host's events: people and organizers alike.

Everything else below is this plan's choice, not the owner's. Change it if
it turns out wrong in the sandbox, and say so in the report. Two of those
choices shape the rest:

- **The tabs are worded "From contacts" and "From everyone"** (nb: "Fra
  kontakter" and "Fra alle"), read on from the page's title, "Events".
  Plain "Contacts" would be mistaken for the Contacts tab of the app.
- **The everyone list is everything the viewer may see**
  (`EventFeedQuery::reachable()`), private events they are invited to
  included. The contacts list is then always a part of it, which is what
  the names promise, and someone asking what is on this weekend gets the
  whole answer in one place.

## How it stands in the code (checked 2026-12-06)

- `/` redirects a signed-in person to `events.index` (`/events`) and shows
  `Welcome` to a guest (`routes/web.php`, route `home`). The Android app
  opens `https://www.manteion.no` on every start and already claims `/` as
  an App Link, so each start pays that redirect today.
- `/events` is also written in `config/fortify.php` (`home`),
  `public/manifest.webmanifest` (`start_url`) and
  `resources/js/components/shell/useNavigation.ts` (which tab is lit), and
  as a literal in about 90 test lines.
- `EventFeedQuery::visible()` is today's list: your own events, those you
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

## Part 0 — The list lives at `/`

- `/` shows the contacts list to a signed-in person, with no redirect, and
  `Welcome` to a guest, as now. The signed-in side must run with everything
  the `auth` group gives the list today.
- `/events` redirects to `/` and keeps its query string: old links,
  bookmarks and the installed app's links still land.
- Every link inside the app goes straight to `/`. Choose the route naming
  that changes least and say which: `events.index` is imported all over the
  frontend, `home` is used by the guest pages and after an account is
  deleted.
- Follow it through: Fortify's `home`, the web manifest's `start_url`, and
  the Events tab being lit on `/` as well as under `/events`
  (`useNavigation.ts`). `lib/quickTabs.ts` follows the route by itself;
  keep `QuickTabsTest` in step.
- The Android app needs no new release: it already opens the root and
  claims `/`.
- The calendar, the event pages and the rest stay under `/events/…`.

Tests: a guest at `/` gets `Welcome`; a signed-in person gets the list with
no redirect; `/events` redirects and keeps its query; signing in lands on
`/`. Rewrite the tests that ask for `/events` as the list.

## Part 1 — A friend's forward is a connection

Server, and the card's forwarded line.

- A **public or searchable** event that one of the viewer's friends forwards
  (`EventFeedQuery::whereForwardedBy`, friends only) is connected to the
  viewer:
  - it is in the contacts list and the calendar by default;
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
- Part 5 adds a switch that leaves forwards out of the contacts list. Build
  this part so that the switch only changes what that list and the calendar
  show, never what the person may open: keep "connected" (with forwards)
  apart from "the contacts list".
- Forwarding still notifies nobody.

Tests (extend `EventForwardTest`, `EventListFilterTest`, `EventCalendarTest`,
`PublicEventsOpenToAllTest`): a forwarded public event is in the default
list with its forwarded line; a private one is not; a muted host's is not;
an attendee row wins; with the switch off, a friend's forward lets the
viewer open the event and forward it on, and their own friend then sees it;
a stranger's unforwarded public event stays closed.

## Part 2 — The everyone list as the second tab

- Address `/events/all`, route name `events.all`, page `events/All.vue`.
  `/events/search` redirects there and keeps its query string. Both routes
  sit before `/events/{event}` in `routes/web.php`.
- The query is `reachable()`: everything the viewer may see, mutes applied.
  With the switch on that is the contacts list plus every public event;
  with it off, the contacts list plus searchable events from anyone. Test
  both. Drop `searchable()` if nothing else uses it.
- Two tabs on both pages: **From contacts** and **From everyone**. They are
  links. The contacts list stays the page the Events tab opens. They must
  not be mistaken for the List/Calendar switch beside them: judge the
  placement in the sandbox at 360 px. The everyone list is a root page now:
  no back button.
- The everyone list gets the contacts list's day headings when it is
  ordered by time. Move the sectioning out of `events/Index.vue` into
  something both pages use; do not copy it.
- The calendar stays personal: no List/Calendar switch on the second tab.
- The contacts list keeps pointing to the other tab where it ends and when
  it is empty (today's "Find public events" and "Search public events for
  …" links, reworded to match the tab's name). A new person with no
  contacts must see at once where the events are. It never shows
  unconnected events itself.

## Part 3 — What is remembered

- On the account, following the `notification_settings` precedent (one JSON
  column and a method that fills in defaults), unless a sibling convention
  says columns:
  - Where, in one of three states: **Anywhere** (the default); **a picked
    place** (label, latitude, longitude, rounded to 3 decimals); **Near me**
    (only the choice itself, never coordinates).
  - The distance: one of `EventFeedQuery::RADII_KM`, or none.
  - The categories picked on the everyone list (tag slugs).
  - One switch for Part 5, on by default: friends' forwards in the contacts
    list.
- One endpoint saves them (for example `PUT events/all/preferences`),
  validated, and redirects back to the everyone list. **A GET never
  writes**: the tab pages are read ahead.
- `PersonalDataExport`: add all of it under the account's settings.
- Privacy notice, both languages: say that a place chosen for the everyone
  list and the category choices are saved with the account, and keep the
  sentence that a "Near me" position is not. Check that the notice stays
  true after Part 4.

## Part 4 — Where, When and Order

```
[ From contacts ][ From everyone ]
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
  harming the contacts list's.
- Not saved: it starts at Any time on each visit.

**Order**
- By time (the default, with day headings) · Nearest · Recently added.
- It is its own parameter here. A place with "By time" means by time within
  the distance. (`ordered()` ties a near point to nearest-first today; the
  contacts list keeps that.)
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

## Part 5 — Settings → Events

Built like its sibling settings pages (and `SettingsPagesTest`):

- "Events my friends forward": shown in the contacts list, on by default
  (Part 1). Off, they leave that list and the calendar; the person can
  still open them, and the "Forwarded by friends" filter still finds them.
- "My place": what is stored for the everyone list, and a way to clear it.
- Part 6 adds the hidden hosts here.

## Part 6 — Hiding a host

- **People**: anyone but oneself can be muted, not only friends and
  followed people. The mute dialog on a profile is offered for anyone.
- **Organizers**: a new table `organizer_mutes`, made like
  `contact_leaflet_mutes` (a pair, unique, both keys cascading), with
  `User::mutedOrganizers()` and `PUT`/`DELETE organizers/{organizer}/mute`
  beside the follow routes. One switch per organizer, no categories.
- A muted organizer's events are left out of both lists, also when the
  person follows it. An attendee row still wins, and a spokesperson always
  sees their own organizer's events. A follower who muted the organizer is
  not notified of its events (`NotifyFollowersOfEvent`).
- Muting a person still does not hide their organizer's events, and the
  other way round.
- Where it is offered: "Hide events from {host}" in the event page's menu
  for someone who is not its host, and on the host's own page. On the card
  only if it fits at 360 px without crowding the answer pills.
- Settings → Events lists the hidden hosts, each with "Show again".
- `PersonalDataExport::mutes()` includes organizer mutes.

## Left out on purpose

- Any unconnected event in the contacts list (the owner's decision).
- Payment. The switch stays on, the event form is untouched.
- An order by popularity.
- The contacts list's filters and their layout (rule "Where the event
  filters sit"). A near point there still means nearest-first.
- A calendar or a map of everyone's events.
- Any notification about an event that is only in the everyone list.
- Subcategories on the everyone list.
- Reading the everyone list ahead in `lib/quickTabs.ts`. It marks nothing as
  seen, so the rule allows it; add it only if it is cheap, and keep
  `QuickTabsTest` in step.

## Rules to record

With the Boost `record-rule` tool, at the end:

- The list lives at `/`: one address, the list for a signed-in person and
  `Welcome` for a guest; `/events` redirects; where the address is written
  down outside the routes.
- Rewrite "Decided, not built yet: a friend's forward…" as built, and bring
  "Forwarding an event: derived, never widening, silent" in line with it:
  a forward of a public event now does widen, friend to friend; a private
  event never; it still notifies nobody.
- The two lists: what each holds, that the first never shows an unconnected
  event (owner's decision), that the second is `reachable()` and so follows
  the switch by itself, and that the calendar is personal.
- The everyone list's limits: Where and When always in view, the order a
  separate choice that changes neither; what is saved (place, distance,
  categories) and what is not (when, order); a GET never writes.
- A picked place is stored, "Near me" never is.
- Organizer mutes: where they live, what they hide, and what still wins.

## Final report

What was built per part, the choices made where the plan left room,
anything not done, test and check results as they actually came out, and
that nothing was deployed. This file can be removed once the owner has read
the report.
