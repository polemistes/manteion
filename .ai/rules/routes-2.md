---
paths:
  - routes/web.php
---

# Routes 2

## /app/ belongs to Reverb
Apache proxies /app/ to Reverb's WebSocket server (deploy/apache/manteion.no-ssl.conf), so no page may live at /app or under it; the Android download page is /android for that reason. /.well-known/assetlinks.json is served by Laravel (AndroidAssetLinksController) from ANDROID_APP_CERT_SHA256 and 404s without it.

## /icons/ is Apache's unless the site takes it back
Arch's httpd.conf includes conf/extra/httpd-autoindex.conf, whose `Alias /icons/ "/usr/share/httpd/icons/"` applies to every site: public/icons (home-screen icons, the push icon and badge, the apple-touch icon) answered 404 on www.manteion.no from the move to this server (2026-10-06) until it was noticed on 2026-11-22. deploy/apache/manteion.no-ssl.conf therefore carries its own `Alias /icons/ /home/manteion/app/public/icons/` (a site's alias is matched before the server-wide one). After changing anything under public/icons, check one address from outside: a 404 page titled "Object not found!" is Apache's alias, not Laravel.

## The events list lives at /, one address for everyone
Owner's decision 2026-12-06. GET / is EventController@index, named events.index: the contacts list for a signed-in person, the Welcome page for a guest (no redirect). There is no `home` route; import `index as home` from @/routes/events. /events redirects to / and /events/search to /events/all, both keeping the query string (302). The address is also written down outside the routes: config/fortify.php `home`, public/manifest.webmanifest `start_url`, useNavigation.ts (events: ['/', '/events']; the '/' prefix matches only exactly), ProfileController::destroy. Keep them in step if it moves.
