---
paths:
  - resources/js/components/events/EventMapCard.vue
  - resources/js/components/LocationPicker.vue
  - resources/js/pages/events/Show.vue
  - 'resources/js/components/events/**'
  - resources/js/components/events/InviteDialog.vue
  - resources/js/pages/events/Index.vue
  - 'resources/js/components/**'
  - resources/js/pages/events/All.vue
---

# Maps

## Leaflet must not start in a hidden box
Leaflet started in a display:none box lays out its tiles for a 0×0 map, and they show broken when the box appears (a phone rotated past 640px, a resized window). EventMapCard starts the map only once its box has a size and re-measures on resize (ResizeObserver), so a copy hidden at one breakpoint is harmless (the event page has one in the column and one in the xl aside). LocationPicker assumes it is visible; give any new map EventMapCard's treatment.

## The form's map must not take the page's scrolling
LocationPicker sits in a long form. A plain mouse wheel over it scrolls the page: the box around the map stops the wheel event on its way down (`@wheel.capture`, stopPropagation) unless Ctrl or ⌘ is held, and shows "Hold Ctrl and scroll to zoom". Leaflet's own wheel handler stays enabled on purpose: it is what prevents the browser from zooming the whole page on Ctrl + wheel, and enabling it in answer to the event came too late for the first one. On touch screens (pointer: coarse) dragging is off, so one finger scrolls the page and two fingers pinch and move the map; a tap still places the pin. An event's place is shown whenever it has a pin, named or not (Show.vue: placeTitle falls back to the town, then "Marked on the map"); a picked search result fills an empty Place name.

## One "Where" field: the name is the host's, the pin comes from three ways, nothing is searched until asked
Since 2026-11-22 LocationPicker owns the whole "Where" block of the event form (owner's decision after asking how places unknown to OpenStreetMap, like "My place", would work). The name (`place`, v-model:name) is free text and is never replaced. The pin is set by "Find “name” on the map", by "Search for an address" (the name stays), or by "Mark it on the map" (tap, drag to adjust). The map box only exists once there is a pin or the host asked for it, and Leaflet starts when the box is on the page (watch on mapOpen), never in a hidden one. Nothing typed in the name is sent to Nominatim until one of the search actions is pressed: do not turn it into search-as-you-type (a private name like "Alice's flat" would leave the browser). A result picked with an empty name fills the name. This supersedes the older note that a picked result fills an empty Place field in EventForm.

## A host is not going until they say so
Owner's decision 2026-11-22: the host of an event answers like everyone else (also when it is hosted as an organizer). Never add the host to "Going" for display or count: the only truth is their event_attendees row, made by EventAttendanceController like anyone's. GuestFaces lists them (first, with the HOST tag) only if they answered; EventCard and the event page show the host the same answer control, beside Invite. Hosts of events made before that date have no answer and were left that way on purpose. The event form is in the order a host knows things (name, when, where, then description, cover, categories, visibility); the description is optional and stored as '' (the column is NOT NULL), and a new event redirects to events.show#invite, which opens the invite dialog and then drops the fragment.

## An invite list is a group of friends, not a new kind of list
The owner asked for invite lists "based on an event's guests or made from scratch" (2026-11-22). They are the friend groups People already has (ContactGroup of type friend): the event page sends the inviter's groups as `inviteGroups` and InviteDialog offers each as a chip that ticks every member who can still be invited; a host makes one from an event with "Save guests as a group" (EventGuestGroupController, POST events/{event}/guest-group, Event::friendGuestIdsOf). A friend group holds friends only, so guests who are not the host's friends are left out, and an organizer's followers cannot be listed this way. Do not add a second list type beside groups. StoreEventInvitationRequest lets a spokesperson invite the hosting organizer's followers as well as their own friends, matching the candidates the dialog shows.

## Where the event filters sit
Owner's decisions 2026-12-03: no filter bar, no week kicker or lede over the list, no "Coming up for you". On xl the right-hand column is the month (MiniMonth) on top, then EventFilterPanel titled "Event filters" (kicker caps): the search field, the page's chips in its slot (EventQuickChips: Invitations, Going, Hosting), then a folded "More filters…" row holding EventFiltersForm; it opens by itself on load when a form filter is on. The aside is pushed down by xl:pt-10 (a section heading's height) and the feed's first heading has no top margin on xl, so the first card's top lines up with the month's; keep the two in step if SectionHeader changes. Below xl the search field has a FilterButton beside it that opens EventFilterSheet, with the chips under it. The form's order: From/To (no date presets: the owner dropped them), Order (By date / Recently added = `sort=added`, newest created first, shown as one plain list; it overrides the distance order), "Events that are …" (Hosted by friends, Forwarded by friends, Hosted by those I follow = the `followed` token, people and organizers alike), categories, groups, and last "Location": the address or place search first, then Near me and the distance. There is no list of single people (cut by the owner); `following`/`organizers`/person ids still work in a URL. The calendar folds its panel the same way under the day agenda, without search or chips. New filter options go inside EventFiltersForm, never as new chips.

## A text button that should wrap needs shrink min-w-0
resources/css/app.css gives every button flex-shrink: 0 on purpose, so buttons never squash. A button whose text should wrap inside a flex row (e.g. the card's "Forwarded by 3 of your friends") overflows its padding unless it carries `min-w-0 shrink`.

## A picked place is stored, "Near me" never is
Owner's decision 2026-12-06 (privacy). A place chosen by search for the everyone list is stored with the account (label and a point rounded to 3 decimals, about 100 m) until cleared in the list or in Settings → Events, and the privacy notice says so. "Near me" stores only the choice where=near_me: the device's position is asked for on each visit and sent as near_lat/near_lng, used for that request and never written. A refused position on a visit shows anywhere for that visit (toast); refused while choosing in the dialog, nothing changes.
