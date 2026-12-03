---
paths:
  - resources/js/lib/quickTabs.ts
---

# Lib

## Only pages that mark nothing as seen may be read ahead
lib/quickTabs.ts prefetches the five tab pages (events, leaflets, messages, contacts, settings) and a tap shows that copy, so the server never hears of the visit itself. That is only right for pages whose controller marks nothing read: Activity, an event, a leaflet, a conversation, a profile and an organizer all skip their markRead on a prefetch (ActivityFeed::seenByUser, ConversationController@show), so a cached copy of one would leave its badge standing. Never add those to tabUrls() or give their links `prefetch`; tests/Feature/QuickTabsTest.php holds the list. A new tab page that marks something on view must stay out too. Copies are dropped on anything that may have changed them (non-GET visits, requestJson non-GETs via onServerChange, messages, notifications, badge changes, 30 s away); a new way of changing server state from the page that goes through neither the router nor requestJson must drop them too (as onServerChange does). Measured 2026-12-03 on a simulated phone (4x CPU, 70 ms delay): tab switch 150-450 ms before, 90-230 ms (render only) after.
