# Running Manteion on the server

Manteion runs at **https://www.manteion.no** on the Arch Linux server (its own name is aldebaran.no), next to Nextcloud and Varians. Four processes make it work:

| | |
|---|---|
| Apache | holds ports 80 and 443 for every site; serves Manteion's built files from `public/`, hands PHP to Manteion's PHP-FPM pool, and passes the WebSocket connections (`/app/…`) on to Reverb |
| PHP-FPM, pool `manteion` | runs Laravel for each request, as the manteion user (the current PHP, 8.5; Nextcloud keeps php-legacy) |
| `manteion-queue` | sends web push, mail and link previews in the background |
| `manteion-reverb` | the WebSocket server for live messages, badges and activity; listens only on the server itself (127.0.0.1:8080) |

The data is one SQLite file and a folder of uploaded pictures:

```
/home/manteion/
  app -> releases/<newest>     the current release
  releases/<time>-<commit>/    the last five releases, as deployed
  storage/                     uploads (app/public), logs, Laravel's caches; shared by all releases
  database/manteion.sqlite     the database
  backups/<date>/              nightly: the database and the uploads, two weeks
  backups/before-deploy/       the database before each of the last ten deploys, at most two weeks old
  manteion.env                 the settings (never in git)
```

## Reaching the server over SSH

At home, SSH goes straight to the server on port 22. From anywhere else, port 22 doesn't get through, so the router forwards port 2222 to the server's port 22 instead (the server itself still listens on 22 only). On the development machine, `~/.ssh/config` picks the port, so that `ssh proteus@manteion.no` and `deploy/push.sh` work in both places. All the server's names reach the same machine, with the same key:

```
# Home is where the server's web port answers on its own address; elsewhere,
# go through 2222. (Port 80 rather than 22 for the probe: the firewall allows
# only six new port-22 connections per 30 seconds, and a probe there would
# count as one.)
Match host manteion.no,varians.eu,aldebaran.no !exec "timeout 1 bash -c '</dev/tcp/192.168.0.141/80' 2>/dev/null"
    Port 2222

Host manteion.no varians.eu aldebaran.no
    # One server, one key, whichever name and port it is reached by.
    HostKeyAlias aldebaran.no
    # Commands that follow each other (a deploy runs several) share one
    # connection, kept open for ten minutes after the last one.
    ControlMaster auto
    ControlPath ~/.ssh/cm-%C
    ControlPersist 10m
```

The firewall's limit on port 22 means at most six fresh connections per 30 seconds from one address; a seventh hangs until the half minute is over. With the shared connection above, a deploy uses one.

## Setting up, once

As root (with `sudo`), except where it says otherwise.

1. **The address.** At domene.shop, `manteion.no` and `www.manteion.no` point to the server: A records with the value `91.149.51.130`, and no AAAA records (the server has no IPv6 address, so an AAAA record would send IPv6 visitors somewhere else). Check from anywhere with `getent ahosts manteion.no www.manteion.no`.

2. **PHP.** `pacman -S --needed php php-fpm php-gd php-sqlite composer`

   This is the current PHP, installed next to php-legacy. They are separate packages with their own settings (`/etc/php` and `/etc/php-legacy`) and their own services, so Nextcloud is not affected. Then turn on the extensions Manteion uses: in `/etc/php/php.ini`, remove the `;` in front of `extension=curl`, `extension=gd`, `extension=iconv`, `extension=pdo_sqlite` and `extension=zip`. `php -m` lists what is on.

3. **The manteion user and its folders.** Manteion runs as its own user, which owns its files and nothing else. Apache (user `http`) may enter the folder to read the public files; other users may not.

   ```sh
   useradd --system --create-home --home-dir /home/manteion --shell /usr/bin/nologin manteion
   chgrp http /home/manteion && chmod 750 /home/manteion
   sudo -u manteion mkdir -p /home/manteion/{releases,database,backups} /home/manteion/storage/{app/public,app/private,framework/cache/data,framework/sessions,framework/views,logs}
   sudo -u manteion chmod 700 /home/manteion/database /home/manteion/backups
   ```

4. **The deploy rule.** `visudo -f /etc/sudoers.d/manteion`, with the contents of `sudoers-manteion`. It lets proteus act as manteion, reload PHP and restart Manteion's two services without a password, and nothing more. From here on, the remaining app-level steps can be done over SSH as proteus.

5. **The settings.** From the development machine, copy the example over: `scp deploy/manteion.env.example proteus@manteion.no:` (mind the colon at the end). Then, on the server, put it in place, owned by manteion with mode 600 (it will hold the keys), and fill it in:

   ```sh
   install -o manteion -g manteion -m 600 /home/proteus/manteion.env.example /home/manteion/manteion.env
   rm /home/proteus/manteion.env.example
   nano /home/manteion/manteion.env
   ```

   The comments in the file say where each value comes from: some from the current site's `.env` on domene.shop, the Reverb ones made with `openssl rand`.

6. **The data.** Either bring the current site over (see below), or start empty:

   ```sh
   sudo -u manteion touch /home/manteion/database/manteion.sqlite
   sudo -u manteion chmod 600 /home/manteion/database/manteion.sqlite
   sudo -u manteion sqlite3 /home/manteion/database/manteion.sqlite 'PRAGMA journal_mode=WAL;'
   ```

   The last line switches SQLite to its write-ahead log, so that pages can read while the queue worker writes. It is stored in the file, so it is done once.

7. **The first release.** On the development machine: `deploy/push.sh`. It copies the commit over as a new release, installs it, migrates the database and makes the release current. The services are not installed yet, so it stops there.

8. **PHP-FPM.** Start the current PHP's FPM with Manteion's pool:

   ```sh
   cp /home/manteion/app/deploy/php-fpm/manteion.conf /etc/php/php-fpm.d/
   systemctl enable --now php-fpm
   ```

   The `www` pool that comes with the package is not used; it can stay.

9. **The services.**

   ```sh
   cp /home/manteion/app/deploy/systemd/manteion-{queue,reverb}.service /etc/systemd/system/
   systemctl daemon-reload
   systemctl enable --now manteion-queue manteion-reverb
   ```

10. **Apache and the certificate.** Apache's service on Arch is fenced off from `/home` (`ProtectHome=yes`), yet it serves Manteion's built files straight from `/home/manteion/app/public`. A small override lets it read that one folder, and nothing else in `/home`:

    ```sh
    mkdir -p /etc/systemd/system/httpd.service.d
    cp /home/manteion/app/deploy/systemd/httpd-manteion.conf /etc/systemd/system/httpd.service.d/manteion.conf
    systemctl daemon-reload && systemctl restart httpd
    ```

    Then copy the port 80 site, check, and reload:

    ```sh
    cp /home/manteion/app/deploy/apache/manteion.no.conf /etc/httpd/conf/conf.d/
    apachectl configtest && systemctl reload httpd
    certbot certonly --apache -d manteion.no -d www.manteion.no --deploy-hook "systemctl reload httpd"
    ```

    Only now the port 443 site. It points at the certificate's files, so with it in place before the certificate exists Apache refuses its configuration, and certbot refuses to run against a broken one. (If that has happened: move the file out of `conf.d/`, run the `certbot` line, move it back.)

    ```sh
    cp /home/manteion/app/deploy/apache/manteion.no-ssl.conf /etc/httpd/conf/conf.d/
    apachectl configtest && systemctl reload httpd
    ```

    The site also asks for HTTP/2 and compression, which make a big difference over the 5G line (one connection for the many small built files, and text at a third of its size). Switch the two modules on in `/etc/httpd/conf/httpd.conf`, by removing the `#` in front of `LoadModule deflate_module modules/mod_deflate.so` and `LoadModule http2_module modules/mod_http2.so`, then `apachectl configtest && systemctl reload httpd`. Until then the site works without them.

    The site's file also sets `KeepAliveTimeout 300`: Apache otherwise closes a connection after 5 quiet seconds, and a phone then has to set up a new encrypted connection before nearly every tap (two round trips over the mobile network, a few tenths of a second). It is a setting of this site alone; the other sites keep Apache's 5 seconds.

    manteion.no sends everyone on to www.manteion.no, the address the site has always had, so it keeps one address. certbot's timer renews the certificate and reloads Apache. The modules the site uses (`proxy`, `proxy_http`, `proxy_fcgi`, `rewrite`, `headers`, `ssl`) are already on for the other sites.

11. **Backups.**

    ```sh
    cp /home/manteion/app/deploy/systemd/manteion-backup.{service,timer} /etc/systemd/system/
    systemctl daemon-reload
    systemctl enable --now manteion-backup.timer
    ```

    The backups are on the same disk as the data, so copy `/home/manteion/backups` to another machine as well.

12. **Check.** https://www.manteion.no should show the front page, and the browser's console should show no WebSocket errors once you are logged in. The test push in Settings → Notifications checks the queue worker and push in one go.

## Bringing the current site over

The site on domene.shop keeps its data in one SQLite file (`~/app/database/database.sqlite`) and its pictures in `~/app/storage/app/public`. Do this between steps 5 and 7, from the development machine. The domene.shop user is `manteion`; the server side needs no password (the deploy rule).

```sh
# Stop changes on the old site, and let SQLite write a complete copy of the
# database (a plain file copy could miss changes still in its journal).
ssh manteion@login.domeneshop.no 'cd app && php artisan down && php -r '"'"'(new PDO("sqlite:database/database.sqlite"))->exec("VACUUM INTO \"database/export.sqlite\"");'"'"' && ls -l database/export.sqlite'

# Fetch the copy and the pictures.
scp manteion@login.domeneshop.no:app/database/export.sqlite /tmp/manteion.sqlite
rsync -a manteion@login.domeneshop.no:app/storage/app/public/ /tmp/manteion-uploads/

# Put them on the server, as the manteion user, and switch the database to
# its write-ahead log.
ssh proteus@manteion.no 'sudo -n -u manteion tee /home/manteion/database/manteion.sqlite >/dev/null && sudo -n -u manteion chmod 600 /home/manteion/database/manteion.sqlite' < /tmp/manteion.sqlite
rsync -a --rsync-path='sudo -n -u manteion rsync' /tmp/manteion-uploads/ proteus@manteion.no:/home/manteion/storage/app/public/
ssh proteus@manteion.no "sudo -n -u manteion sqlite3 /home/manteion/database/manteion.sqlite 'PRAGMA journal_mode=WAL;'"

# The copies on this machine are no longer needed.
rm -rf /tmp/manteion.sqlite /tmp/manteion-uploads
```

The first release (step 7) migrates the copy to the new version. It keeps the accounts, friendships, follows, events, messages, leaflets and pictures. It clears the old activity notifications and resets everyone's notification settings to the new defaults.

Then, once the release is current, clear what belonged to the old version: its logins, its cache and its queue.

```sh
ssh proteus@manteion.no "sudo -n -u manteion sqlite3 /home/manteion/database/manteion.sqlite 'DELETE FROM sessions; DELETE FROM cache; DELETE FROM cache_locks; DELETE FROM jobs;'"
```

The push subscriptions can stay if `manteion.env` has the old site's VAPID keys: the site keeps its address and its keys, so the browsers' subscriptions stay valid and the testers keep getting push without doing anything (each device shows as "Unknown device" in Settings → Notifications until its browser reports itself again). With new keys, the old subscriptions are dead; delete them too (`DELETE FROM push_subscriptions;`), and the testers turn push on again on each device.

Since the names point to this server, the old site gets no more visitors. It is not kept as a fallback: once the import is checked, the web hotel copy can be removed and the hotel given up. The code lives on GitHub (`main`), the data in `/home/manteion` and its backups.

The testers keep the address and log in again with the same username and password. An app on the home screen keeps working: it belongs to the address.

## Deploying a new version

On the development machine, with everything committed: `deploy/push.sh`. It copies the commit over as a new release, installs it, saves a copy of the database, migrates it (the site shows a maintenance page for those seconds), switches `app` to the new release, reloads PHP and restarts the queue worker and Reverb. Open pages reconnect by themselves.

To go back to an earlier release:

```sh
ssh proteus@manteion.no "sudo -n -u manteion ln -sfn /home/manteion/releases/<earlier> /home/manteion/app && sudo -n systemctl reload php-fpm && sudo -n systemctl restart manteion-queue manteion-reverb"
```

Migrations are not undone by going back. If one has to be, restore the copy taken before that deploy, from `backups/before-deploy/`, as below.

## Pushes to the Android app

Browsers get pushes with the VAPID keys; the Android app gets them through Firebase Cloud Messaging, which needs the Firebase project's service-account key on the server. It stays outside the releases, beside `manteion.env`, readable by manteion alone. From the development machine, with the key downloaded from the Firebase console:

```sh
# Copy the key over as the manteion user, readable by it alone.
ssh proteus@manteion.no "sudo -n -u manteion sh -c 'umask 077 && cat > /home/manteion/firebase-service-account.json'" < ~/Downloads/<the key>.json
```

`manteion.env` names it in `FCM_CREDENTIALS` (as in `manteion.env.example`); the project id is read from the key. The queue worker reads the settings when it starts, so the next deploy (or `sudo systemctl restart manteion-queue manteion-reverb`) puts them to use. Then delete the downloaded key from the development machine. Without the key, the app works but gets no pushes, and Settings → Notifications in the app says so.

## The Android app

The app (`android/`, built with Capacitor) shows the live site and gets its own notifications through Firebase Cloud Messaging. Three things need you, once each; the rest is in the repository.

**A Firebase project.** In the [Firebase console](https://console.firebase.google.com), signed in with your Google account: *Add project*, name it Manteion, and leave Google Analytics off (push doesn't need it, and the app has no Analytics library). Then:

1. *Add app* → Android, package name `no.manteion.app`, and download `google-services.json`. It tells the app which project it belongs to. Put it in `android/app/` (git ignores it) and give it to GitHub for the builds:

   ```sh
   gh secret set GOOGLE_SERVICES_JSON < android/app/google-services.json
   ```

2. *Project settings → Cloud Messaging*: check that "Firebase Cloud Messaging API (V1)" says Enabled.
3. *Project settings → Service accounts → Generate new private key*. This file lets the server send the pushes: copy it to the server as described under "Pushes to the Android app" above, and delete the download.

**A signing key.** Android only installs an update over the app when it is signed with the same key, so the key must never be lost: keep the file and its password in your password manager, with a backup. Make it once, outside the repository (keytool comes with Android Studio):

```sh
/opt/android-studio/jbr/bin/keytool -genkeypair -v -keystore ~/manteion-release.jks \
    -alias manteion -keyalg RSA -keysize 2048 -validity 10000
```

and give it to GitHub, which signs the releases:

```sh
base64 -w0 ~/manteion-release.jks | gh secret set MANTEION_KEYSTORE_BASE64
gh secret set MANTEION_KEYSTORE_PASSWORD
gh secret set MANTEION_KEY_PASSWORD
```

(the last one is the same password, unless keytool was given a separate one for the key).

The key's fingerprint also tells Android that the app may open links to the site itself (a password-reset email, say). Read it with

```sh
/opt/android-studio/jbr/bin/keytool -list -v -keystore ~/manteion-release.jks | grep SHA256
```

and put the `AB:CD:…` part in `ANDROID_APP_CERT_SHA256` in `/home/manteion/manteion.env`; the site then serves `/.well-known/assetlinks.json`. Android checks it when the app is installed, so it takes effect from the next install or update.

**Releasing a version.** Raise `versionCode` (by one) and `versionName` in `android/app/build.gradle`, commit, and push a tag with that name:

```sh
git tag android-v1.1 && git push origin android-v1.1
```

The mobile-android workflow builds the signed app and publishes it as a GitHub release; https://www.manteion.no/android links to the newest one, and installed apps offer it within a day. Only the app's own files need a release (`android/`, `resources/native-shell/`, `capacitor.config.ts`): changes to the site reach the app with the next deploy, as they reach everyone.

**Building on this machine.** Gradle 8 needs Java 21, not the Java 25 that comes with Android Studio. A Temurin 21 lives in `~/.jdks`; in Android Studio pick it under *Settings → Build Tools → Gradle → Gradle JDK*. From a terminal:

```sh
npx cap sync android
cd android
J=~/.jdks/jdk-21.0.12.1+1
JAVA_HOME=$J ./gradlew -Dorg.gradle.java.home=$J assembleDebug
```

`MANTEION_APP_URL=http://10.0.2.2:8000 npx cap sync android` points a debug build at `php artisan serve` on this machine, for the Android emulator; sync again without it before building anything else.

## Looking after it

| | |
|---|---|
| `systemctl status php-fpm manteion-queue manteion-reverb` | is it running |
| `sudo -u manteion tail -n 50 /home/manteion/storage/logs/laravel-$(date +%F).log` | the application's log |
| `journalctl -u manteion-queue -u manteion-reverb -e` | the queue worker and Reverb |
| `/var/log/httpd/manteion.no-*_log` | Apache's log of the site |
| `systemctl list-timers manteion-backup.timer` | when the last and next backups ran |

To restore a backup, put the site in maintenance mode and stop the two services, so that nothing writes meanwhile; restore; then start it all again:

```sh
sudo -u manteion php /home/manteion/app/artisan down
systemctl stop manteion-queue manteion-reverb
sudo -u manteion sqlite3 /home/manteion/database/manteion.sqlite ".restore '/home/manteion/backups/<date>/manteion.sqlite'"
sudo -u manteion rsync -a --delete /home/manteion/backups/<date>/uploads/ /home/manteion/storage/app/public/
sudo -u manteion rsync -a --delete /home/manteion/backups/<date>/private/ /home/manteion/storage/app/private/
systemctl start manteion-queue manteion-reverb
sudo -u manteion php /home/manteion/app/artisan up
```

Use sqlite3's `.restore` rather than copying the file over: the database keeps a write-ahead log beside it, which a plain copy would leave behind and mismatched.

`/home/manteion` is closed to other users, so run commands as manteion with absolute paths (`sudo -u manteion php /home/manteion/app/artisan …`), rather than after a `cd` into it.
