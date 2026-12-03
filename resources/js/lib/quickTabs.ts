import type { Page, SharedPageProps } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { watch } from 'vue';
import { onActivity, onIncomingMessage, useBadges } from '@/realtime';
import { onServerChange } from '@/realtime/http';
import { index as contactsIndex } from '@/routes/contacts';
import { index as eventsIndex } from '@/routes/events';
import { index as leafletsIndex } from '@/routes/leaflets';
import { index as messagesIndex } from '@/routes/messages';
import { index as settingsIndex } from '@/routes/settings';

/*
 * A tap on a tab should show the tab, not start a wait. So the five tab
 * pages are read ahead while the person looks at something else, and a tap
 * shows the copy at once; a copy that is not brand new is then read again
 * quietly, and the page follows. Their code, and that of the screens opened
 * from them, is fetched in the background too, so a first visit does not
 * begin by downloading it.
 *
 * Only the tab pages: they are lists that only show. Opening an event, a
 * conversation, a profile or Activity marks things read on the server,
 * which a page read ahead does not (ActivityFeed::seenByUser), so those are
 * always asked for when they are opened.
 */

/** How long a page read ahead may be shown (and then refreshed). */
const KEPT_MS = 5 * 60_000;

/** A copy younger than this is shown as it is. */
const FRESH_MS = 10_000;

/** After arriving on a page, its own requests go first. */
const SETTLE_MS = 600;

/** After something changed, wait for the burst to end before reading again. */
const CHANGE_SETTLE_MS = 3_000;

/** Read again because of changes at most this often. */
const CHANGE_INTERVAL_MS = 30_000;

/** Back in front after this long away: what was read ahead is too old. */
const AWAY_MS = 30_000;

/** The screens most often opened next, in the order their code is fetched. */
const SCREENS = [
    'events/Index',
    'messages/Index',
    'leaflets/Index',
    'contacts/Index',
    'settings/Index',
    'events/Show',
    'messages/Show',
    'notifications/Index',
    'users/Show',
    'leaflets/Show',
];

let started = false;
let signedIn = false;
let screensAsked = false;
// Bumped whenever something may have changed on the server: what was asked
// for before then counts as old, even when its answer arrives afterwards.
let changes = 0;
const askedDuring = new Map<string, number>();
const readAt = new Map<string, number>();
let changing = 0;
let timer: ReturnType<typeof setTimeout> | undefined;
let lastChangeRead = 0;
let hiddenAt = 0;

function tabUrls(): string[] {
    return [
        eventsIndex().url,
        leafletsIndex().url,
        messagesIndex().url,
        contactsIndex().url,
        settingsIndex().url,
    ];
}

function pathOf(url: URL | string): string {
    const parsed = new URL(String(url), window.location.href);

    return parsed.pathname + parsed.search;
}

function isSignedIn(page: Page): boolean {
    const auth = page.props.auth as SharedPageProps['auth'] | undefined;

    return Boolean(auth?.user);
}

/** The person asked their browser to use little data. */
function savesData(): boolean {
    return (
        (navigator as Navigator & { connection?: { saveData?: boolean } })
            .connection?.saveData === true
    );
}

function read(url: string): void {
    const options = { method: 'get' } as const;

    if (
        pathOf(url) === pathOf(window.location.href) ||
        router.getCached(url, options) ||
        router.getPrefetching(url, options)
    ) {
        return;
    }

    router.prefetch(url, options, { cacheFor: KEPT_MS });
}

function readAhead(): void {
    if (
        !signedIn ||
        changing > 0 ||
        document.visibilityState !== 'visible' ||
        navigator.onLine === false ||
        savesData()
    ) {
        return;
    }

    tabUrls().forEach(read);
}

function schedule(delay: number): void {
    clearTimeout(timer);
    timer = setTimeout(readAhead, delay);
}

/** What was read ahead may no longer be how things are. */
function forget(): void {
    changes++;
    readAt.clear();
    router.flushAll();

    const wait = Math.max(
        CHANGE_SETTLE_MS,
        lastChangeRead + CHANGE_INTERVAL_MS - Date.now(),
    );

    clearTimeout(timer);
    timer = setTimeout(() => {
        lastChangeRead = Date.now();
        readAhead();
    }, wait);
}

function idle(): Promise<void> {
    return new Promise((resolve) => {
        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(() => resolve(), { timeout: 3_000 });
        } else {
            setTimeout(resolve, 300);
        }
    });
}

/** Fetches the screens' code one at a time, whenever the page has nothing to do. */
async function loadScreens(): Promise<void> {
    if (screensAsked) {
        return;
    }

    screensAsked = true;

    for (const name of SCREENS) {
        await idle();

        if (savesData() || navigator.onLine === false) {
            return;
        }

        try {
            await router.resolveComponent(name);
        } catch {
            // Offline, or a deploy replaced the files: the visit itself
            // deals with that.
            return;
        }
    }
}

/**
 * Starts reading the tab pages ahead. Call once, on the client, with the
 * initial page (app.ts).
 */
export function setupQuickTabs(initialPage: Page): void {
    if (typeof window === 'undefined' || started) {
        return;
    }

    started = true;
    signedIn = isSignedIn(initialPage);

    router.on('prefetching', (event) => {
        askedDuring.set(pathOf(event.detail.visit.url), changes);
    });

    router.on('prefetched', (event) => {
        const path = pathOf(event.detail.visit.url);

        if (askedDuring.get(path) === changes) {
            readAt.set(path, Date.now());
        } else {
            readAt.delete(path);
        }
    });

    router.on('start', (event) => {
        const visit = event.detail.visit;

        // A form on its way: what was read before it is old from now on,
        // and nothing is read ahead beside it, so its answer (errors and
        // all) is not taken by another request.
        if (visit.method !== 'get' && !visit.prefetch) {
            changing++;
            forget();
            clearTimeout(timer);
        }
    });

    router.on('finish', (event) => {
        const visit = event.detail.visit;

        if (visit.method !== 'get' && !visit.prefetch) {
            changing = Math.max(0, changing - 1);
            forget();
        }
    });

    router.on('navigate', (event) => {
        const { page, cached } = event.detail;
        const wasSignedIn = signedIn;

        signedIn = isSignedIn(page);

        if (wasSignedIn && !signedIn) {
            forget();
            clearTimeout(timer);

            return;
        }

        // Shown from a copy read ahead: unless that was a moment ago, ask
        // again without anything on screen saying so.
        if (cached) {
            const at = readAt.get(pathOf(page.url));

            if (at === undefined || Date.now() - at > FRESH_MS) {
                router.reload();
            }
        }

        if (signedIn) {
            schedule(SETTLE_MS);
            void loadScreens();
        }
    });

    // A finger on a link to a tab page: ask now (unless a copy is there)
    // rather than when it lifts.
    document.addEventListener(
        'pointerdown',
        (event) => {
            if (!signedIn || !(event.target instanceof Element)) {
                return;
            }

            const link = event.target.closest('a[href]');

            if (
                !(link instanceof HTMLAnchorElement) ||
                link.origin !== window.location.origin
            ) {
                return;
            }

            const path = link.pathname + link.search;

            if (tabUrls().includes(path)) {
                read(path);
            }
        },
        { capture: true, passive: true },
    );

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState !== 'visible') {
            hiddenAt = Date.now();
            clearTimeout(timer);

            return;
        }

        if (hiddenAt > 0 && Date.now() - hiddenAt > AWAY_MS) {
            forget();
        }

        schedule(SETTLE_MS);
    });

    window.addEventListener('online', () => schedule(SETTLE_MS));

    // Whatever changes a list or a count: the person's own doing outside
    // Inertia (an answer, a follow, a setting), a message, a notification.
    onServerChange(forget);
    onIncomingMessage(forget);
    onActivity(forget);
    watch(useBadges().badges, forget);

    if (signedIn) {
        schedule(SETTLE_MS);
        void loadScreens();
    }
}
