<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowUpDown,
    CalendarDays,
    ChevronDown,
    Earth,
    MapPin,
    Navigation,
    Plus,
    SearchX,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { noonOf } from '@/components/events/calendar';
import EventCard from '@/components/events/EventCard.vue';
import EventListTabs from '@/components/events/EventListTabs.vue';
import EveryoneWhereDialog from '@/components/events/EveryoneWhereDialog.vue';
import type { PickedPlace } from '@/components/events/EveryoneWhereDialog.vue';
import { useFeedSections } from '@/components/events/feedSections';
import type { FeedSection } from '@/components/events/feedSections';
import RangeMonth from '@/components/events/RangeMonth.vue';
import type { DayRange } from '@/components/events/RangeMonth.vue';
import Pagination from '@/components/Pagination.vue';
import type { PaginationSummary } from '@/components/Pagination.vue';
import PageContainer from '@/components/shell/PageContainer.vue';
import PageHeader from '@/components/shell/PageHeader.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import Button from '@/components/ui/Button.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FilterChip from '@/components/ui/FilterChip.vue';
import IconButton from '@/components/ui/IconButton.vue';
import Menu from '@/components/ui/Menu.vue';
import MenuItem from '@/components/ui/MenuItem.vue';
import MenuSeparator from '@/components/ui/MenuSeparator.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import Skeleton from '@/components/ui/Skeleton.vue';
import type { CategoryOption, EventSummary, TagOption } from '@/events';
import { useDates } from '@/lib/dates';
import { toastError } from '@/lib/toast';
import { all as eventsAll, create as eventsCreate } from '@/routes/events';
import { preferences as savePreferences } from '@/routes/events/all';

type Where = 'anywhere' | 'place' | 'near_me' | 'point';
type When = 'today' | 'weekend' | 'week' | 'month' | 'any' | 'dates';
type Order = 'time' | 'nearest' | 'added';

/**
 * The everyone list, the second tab on Events: every event the viewer may
 * see, their mutes applied. Nothing is ranked by the app. Two limits are
 * always in view, Where and When, and the order is a choice of its own;
 * none of the three changes another. Where, the distance and the
 * categories are saved on the account (a "Near me" position never is);
 * When and the order start afresh on each visit.
 */
const props = defineProps<{
    categories: CategoryOption[];
    events: EventSummary[];
    pagination: PaginationSummary;
    awaitingPosition: boolean;
    radii: number[];
    choices: {
        q: string;
        where: Where;
        place_label: string | null;
        near_lat: number | null;
        near_lng: number | null;
        within_km: number | null;
        tags: string[];
        when: When;
        from: string;
        until: string | null;
        order: Order;
    };
}>();

const { t, te } = useI18n();
const dates = useDates();
const page = usePage();

const query = ref(props.choices.q);
const hasPoint = computed(() => props.choices.where !== 'anywhere');

/**
 * What the address set aside for this visit only (an old link's
 * categories or distance, or "anywhere" when the device would not say
 * where it is): kept while When, the order or the search change.
 */
function carried(): Record<string, string | string[]> {
    const params = new URL(page.url, 'http://localhost').searchParams;
    const result: Record<string, string | string[]> = {};

    if (params.get('where') === 'anywhere') {
        result.where = 'anywhere';
    }

    if (params.has('within_km')) {
        result.within_km = params.get('within_km') ?? '';
    }

    const tags = [...params.entries()]
        .filter(([key]) => /^tags\[\d*\]$/.test(key))
        .map(([, value]) => value);

    if (tags.length) {
        result.tags = tags;
    }

    return result;
}

/** The list's own query: never what is saved on the account. */
function listQuery(
    changes: Partial<{
        q: string;
        when: When;
        start_date: string;
        end_date: string;
        order: Order;
        near_lat: number | null;
        near_lng: number | null;
    }> = {},
): Record<string, string> {
    const when = changes.when ?? props.choices.when;
    const order = changes.order ?? props.choices.order;
    const nearLat =
        changes.near_lat !== undefined
            ? changes.near_lat
            : props.choices.near_lat;
    const nearLng =
        changes.near_lng !== undefined
            ? changes.near_lng
            : props.choices.near_lng;
    const result: Record<string, string> = {};
    const q = (changes.q ?? query.value).trim();

    if (q) {
        result.q = q;
    }

    if (when === 'dates') {
        result.when = 'dates';
        result.start_date = changes.start_date ?? props.choices.from;
        result.end_date =
            changes.end_date ?? props.choices.until ?? props.choices.from;
    } else if (when !== 'any') {
        result.when = when;
    }

    if (order !== 'time') {
        result.order = order;
    }

    if (nearLat !== null && nearLng !== null) {
        result.near_lat = nearLat.toFixed(3);
        result.near_lng = nearLng.toFixed(3);
    }

    return result;
}

function visit(changes: Parameters<typeof listQuery>[0] = {}): void {
    router.get(
        eventsAll().url,
        { ...carried(), ...listQuery(changes) },
        { preserveState: true, replace: true },
    );
}

/** Saves a Where, distance or category choice and reloads the list. */
function save(
    changes: Record<string, unknown>,
    list: Parameters<typeof listQuery>[0] = {},
): void {
    router.put(
        savePreferences().url,
        { ...changes, list: listQuery(list) },
        { preserveState: true, preserveScroll: true },
    );
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(query, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit({ q: value }), 400);
});

// Where.
const whereOpen = ref(false);
const locating = ref(false);

/**
 * Asks the device where it is. When it will not say, a saved "Near me"
 * shows events from anywhere for this visit; a "Near me" just chosen
 * changes nothing.
 */
function locate(
    found: (lat: number, lng: number) => void,
    anywhereIfRefused = true,
): void {
    const failed = () => {
        locating.value = false;

        if (!anywhereIfRefused) {
            toastError(t('events.all.where.locationRefused'));

            return;
        }

        toastError(t('events.all.where.locationFailed'));
        router.get(
            eventsAll().url,
            {
                ...listQuery({ near_lat: null, near_lng: null }),
                where: 'anywhere',
            },
            { preserveState: true, replace: true },
        );
    };

    if (!navigator.geolocation) {
        failed();

        return;
    }

    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        (position) => {
            locating.value = false;
            found(
                Number(position.coords.latitude.toFixed(3)),
                Number(position.coords.longitude.toFixed(3)),
            );
        },
        failed,
        { timeout: 10_000, maximumAge: 300_000 },
    );
}

function chooseNearMe(): void {
    locate(
        (lat, lng) =>
            save({ where: 'near_me' }, { near_lat: lat, near_lng: lng }),
        false,
    );
}

function choosePlace(place: PickedPlace): void {
    save({ where: 'place', place }, { near_lat: null, near_lng: null });
}

function chooseAnywhere(): void {
    save({ where: 'anywhere' }, { near_lat: null, near_lng: null });
}

function chooseDistance(km: number | null): void {
    save({ within_km: km });
}

// A saved "Near me": the device is asked on each visit.
onMounted(() => {
    if (props.awaitingPosition) {
        locate((lat, lng) => visit({ near_lat: lat, near_lng: lng }));
    }
});

watch(
    () => props.awaitingPosition,
    (awaiting) => {
        if (awaiting && !locating.value) {
            locate((lat, lng) => visit({ near_lat: lat, near_lng: lng }));
        }
    },
);

const whereNear = computed(() => {
    const choices = props.choices;

    if (choices.where === 'anywhere') {
        return t('events.all.where.anywhere');
    }

    if (choices.where === 'near_me') {
        return t('events.all.where.nearMe');
    }

    return choices.where === 'place' && choices.place_label
        ? t('events.all.where.near', { place: choices.place_label })
        : t('events.all.where.point');
});

/** " · 25 km", kept in view when a long place name is cut short. */
const whereDistance = computed(() => {
    if (!hasPoint.value) {
        return '';
    }

    return ` · ${
        props.choices.within_km === null
            ? t('events.all.where.anyDistance')
            : t('events.all.where.km', { n: props.choices.within_km })
    }`;
});

const whereLabel = computed(() => whereNear.value + whereDistance.value);

const whereIcon = computed(() =>
    props.choices.where === 'anywhere'
        ? Earth
        : props.choices.where === 'near_me'
          ? Navigation
          : MapPin,
);

// When.
const WHENS: Exclude<When, 'dates'>[] = [
    'today',
    'weekend',
    'week',
    'month',
    'any',
];

function dayLabel(day: string): string {
    return dates.dayMonth(noonOf(day));
}

const whenLabel = computed(() => {
    const { when, from, until } = props.choices;

    if (when !== 'dates') {
        return t(`events.all.when.${when}`);
    }

    return until === null || until === from
        ? dayLabel(from)
        : `${dayLabel(from)} – ${dayLabel(until)}`;
});

const datesOpen = ref(false);
const range = ref<DayRange | null>(null);

function openDates(): void {
    range.value =
        props.choices.when === 'dates'
            ? { start: props.choices.from, end: props.choices.until }
            : null;
    datesOpen.value = true;
}

function applyDates(): void {
    if (!range.value) {
        return;
    }

    datesOpen.value = false;
    visit({
        when: 'dates',
        start_date: range.value.start,
        end_date: range.value.end ?? range.value.start,
    });
}

// Order.
const ORDERS: Order[] = ['time', 'nearest', 'added'];

// Categories: top level only, saved with the account.
function categoryLabel(tag: TagOption): string {
    const key = `categories.${tag.slug}`;

    return te(key) ? t(key) : tag.name;
}

function toggleTag(slug: string, on: boolean): void {
    const tags = props.choices.tags;

    save({
        tags: on
            ? [...new Set([...tags, slug])]
            : tags.filter((tag) => tag !== slug),
    });
}

// The list: by time with the day headings; nearest, recently added or a
// search as one plain list.
const sectionsOf = useFeedSections();

const sections = computed<FeedSection[]>(() => {
    if (!props.events.length) {
        return [];
    }

    if (props.choices.order !== 'time' || query.value.trim()) {
        return [{ key: 'all', title: null, events: props.events }];
    }

    return sectionsOf(props.events);
});

const waiting = computed(() => props.awaitingPosition || locating.value);

// Where the list ends: what was looked for, and a way further.
const limits = computed(() => {
    const parts: string[] = [];
    const { when, from, until, within_km } = props.choices;

    if (hasPoint.value && within_km !== null) {
        parts.push(t('events.all.end.within', { n: within_km }));
    }

    if (when === 'dates') {
        parts.push(
            until === null || until === from
                ? t('events.all.end.day', { day: dayLabel(from) })
                : t('events.all.end.dates', {
                      from: dayLabel(from),
                      until: dayLabel(until),
                  }),
        );
    } else if (when !== 'any') {
        parts.push(t(`events.all.end.${when}`));
    }

    return parts.join(' ');
});

const isLastPage = computed(
    () => props.pagination.current_page >= props.pagination.last_page,
);

const showEnd = computed(
    () => !waiting.value && limits.value !== '' && isLastPage.value,
);

const widerKm = computed<number | null | undefined>(() => {
    const km = props.choices.within_km;

    if (!hasPoint.value || km === null) {
        return undefined;
    }

    return props.radii.find((step) => step > km) ?? null;
});

const furtherWhen = computed<When | null>(() => {
    switch (props.choices.when) {
        case 'today':
        case 'weekend':
            return 'week';
        case 'week':
            return 'month';
        case 'month':
            return 'any';
        default:
            return null;
    }
});

const limitButtonClass =
    'relative inline-flex h-11 min-w-0 items-center gap-2 rounded-full bg-surface px-3.5 text-label font-semibold text-ink ring-1 ring-line-strong ring-inset transition-colors duration-200 hover:bg-surface-2 after:absolute after:inset-x-0 after:-inset-y-0.5';
</script>

<template>
    <PageHeader :title="t('events.index.title')" width="wide" root>
        <template #phone-actions>
            <IconButton
                :as="Link"
                :href="eventsCreate().url"
                :icon="Plus"
                :label="t('events.index.createEvent')"
                variant="create"
            />
        </template>
        <template #actions>
            <Button
                :as="Link"
                :href="eventsCreate().url"
                :icon="Plus"
                variant="primary"
            >
                {{ t('events.index.createEvent') }}
            </Button>
        </template>
    </PageHeader>

    <PageContainer width="wide" class="sm:pt-0">
        <EventListTabs active="everyone" class="mb-4" />

        <!-- The same column as the contacts list, so the cards keep their
             width when the tab changes. -->
        <div
            class="xl:grid xl:grid-cols-[minmax(0,1fr)_var(--spacing-aside)] xl:gap-10"
        >
            <div class="min-w-0">
                <SearchField
                    v-model="query"
                    :label="t('events.all.label')"
                    :placeholder="t('events.all.placeholder')"
                    class="sm:max-w-[26rem]"
                />

                <!-- Where and When, always in view, and the order beside
                     them. On a phone Where has a row of its own, so a long
                     place name keeps room. -->
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        :class="limitButtonClass"
                        class="w-full sm:w-auto sm:max-w-[24rem]"
                        :aria-label="`${t('events.all.where.label')}: ${whereLabel}`"
                        @click="whereOpen = true"
                    >
                        <component
                            :is="whereIcon"
                            :size="17"
                            :stroke-width="2"
                            class="shrink-0 text-ink-muted"
                            aria-hidden="true"
                        />
                        <span class="flex min-w-0 flex-1 text-left">
                            <span class="min-w-0 truncate">{{
                                whereNear
                            }}</span>
                            <span
                                v-if="whereDistance"
                                class="shrink-0 whitespace-pre"
                                >{{ whereDistance }}</span
                            >
                        </span>
                        <ChevronDown
                            :size="16"
                            :stroke-width="2"
                            class="shrink-0 text-ink-muted"
                            aria-hidden="true"
                        />
                    </button>

                    <Menu align="end">
                        <template #trigger>
                            <button
                                type="button"
                                :class="limitButtonClass"
                                class="max-w-full flex-1 sm:flex-none"
                                :aria-label="`${t('events.all.when.label')}: ${whenLabel}`"
                            >
                                <CalendarDays
                                    :size="17"
                                    :stroke-width="2"
                                    class="shrink-0 text-ink-muted"
                                    aria-hidden="true"
                                />
                                <span
                                    class="min-w-0 flex-1 truncate text-left"
                                    >{{ whenLabel }}</span
                                >
                                <ChevronDown
                                    :size="16"
                                    :stroke-width="2"
                                    class="shrink-0 text-ink-muted"
                                    aria-hidden="true"
                                />
                            </button>
                        </template>
                        <MenuItem
                            v-for="when in WHENS"
                            :key="when"
                            :hint="
                                props.choices.when === when ? '✓' : undefined
                            "
                            @select="visit({ when })"
                        >
                            {{ t(`events.all.when.${when}`) }}
                        </MenuItem>
                        <MenuSeparator />
                        <MenuItem
                            :hint="
                                props.choices.when === 'dates' ? '✓' : undefined
                            "
                            @select="openDates"
                        >
                            {{ t('events.all.when.dates') }}
                        </MenuItem>
                    </Menu>

                    <div
                        class="flex shrink-0 items-center gap-1 text-meta sm:ml-auto"
                    >
                        <span class="text-ink-muted">{{
                            t('events.all.order.label')
                        }}</span>
                        <Menu align="start">
                            <template #trigger>
                                <button
                                    type="button"
                                    class="relative inline-flex h-8 items-center gap-1 rounded-full px-2 font-semibold text-ink after:absolute after:inset-x-0 after:-inset-y-1.5 hover:bg-surface-2"
                                >
                                    <ArrowUpDown
                                        :size="14"
                                        :stroke-width="2"
                                        class="text-ink-muted"
                                        aria-hidden="true"
                                    />
                                    {{
                                        t(
                                            `events.all.order.${props.choices.order}`,
                                        )
                                    }}
                                    <ChevronDown
                                        :size="14"
                                        :stroke-width="2"
                                        class="text-ink-muted"
                                        aria-hidden="true"
                                    />
                                </button>
                            </template>
                            <MenuItem
                                v-for="order in ORDERS"
                                :key="order"
                                :disabled="order === 'nearest' && !hasPoint"
                                :hint="
                                    order === 'nearest' && !hasPoint
                                        ? t('events.all.order.nearestHint')
                                        : props.choices.order === order
                                          ? '✓'
                                          : undefined
                                "
                                @select="visit({ order })"
                            >
                                {{ t(`events.all.order.${order}`) }}
                            </MenuItem>
                        </Menu>
                    </div>
                </div>

                <div
                    class="-mx-4 mt-3 scrollbar-none flex gap-2 overflow-x-auto fade-end px-4 pb-1 sm:mx-0 sm:flex-wrap sm:[mask-image:none] sm:px-0"
                    role="group"
                    :aria-label="t('events.all.narrow')"
                >
                    <FilterChip
                        v-for="category in props.categories"
                        :key="category.id"
                        :pressed="props.choices.tags.includes(category.slug)"
                        @update:pressed="toggleTag(category.slug, $event)"
                    >
                        {{ categoryLabel(category) }}
                    </FilterChip>
                </div>

                <!-- Waiting for the device's position: never a list from
                     everywhere in the meantime. -->
                <div
                    v-if="waiting"
                    class="mt-6 flex flex-col gap-3"
                    :aria-label="t('events.all.where.locating')"
                    aria-busy="true"
                >
                    <Skeleton
                        v-for="index in 3"
                        :key="index"
                        class="h-40 rounded-lg"
                    />
                </div>

                <div v-else class="@container">
                    <template v-for="section in sections" :key="section.key">
                        <SectionHeader
                            v-if="section.title"
                            :title="section.title"
                            :meta="section.meta"
                        />
                        <ul
                            class="flex flex-col gap-3"
                            :class="section.title ? '' : 'mt-6'"
                        >
                            <li v-for="event in section.events" :key="event.id">
                                <EventCard :event="event" />
                            </li>
                        </ul>
                    </template>
                </div>

                <template v-if="!waiting && !sections.length && !showEnd">
                    <EmptyState
                        v-if="props.choices.q || props.choices.tags.length"
                        :icon="SearchX"
                        :title="t('events.all.noResultsTitle')"
                        :body="
                            props.choices.q
                                ? t('events.all.noResults', {
                                      query: props.choices.q,
                                  })
                                : t('events.all.noResultsFiltered')
                        "
                    />
                    <EmptyState
                        v-else
                        :icon="Earth"
                        :title="t('events.all.emptyTitle')"
                        :body="
                            page.props.publicEventsOpenToAll
                                ? t('events.all.emptyBodyOpen')
                                : t('events.all.emptyBody')
                        "
                    />
                </template>

                <Pagination
                    v-if="!waiting"
                    :pagination="props.pagination"
                    :only="['events', 'pagination', 'choices']"
                />

                <!-- Never a dead end: what was looked for, and further. -->
                <div
                    v-if="showEnd"
                    class="mt-10 flex flex-col items-center gap-4 text-center"
                >
                    <p class="font-display text-input text-ink-muted italic">
                        {{
                            sections.length
                                ? t('events.all.end.more', { limits })
                                : t('events.all.end.none', { limits })
                        }}
                    </p>
                    <div
                        v-if="widerKm !== undefined || furtherWhen"
                        class="flex flex-wrap justify-center gap-2"
                    >
                        <Button
                            v-if="widerKm !== undefined"
                            @click="chooseDistance(widerKm)"
                        >
                            {{ t('events.all.end.widen') }}
                        </Button>
                        <Button
                            v-if="furtherWhen"
                            @click="visit({ when: furtherWhen })"
                        >
                            {{ t('events.all.end.further') }}
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    </PageContainer>

    <EveryoneWhereDialog
        v-model:open="whereOpen"
        :where="props.choices.where"
        :place-label="props.choices.place_label"
        :within-km="props.choices.within_km"
        :radii="props.radii"
        :locating="locating"
        @near-me="chooseNearMe"
        @place="choosePlace"
        @anywhere="chooseAnywhere"
        @distance="chooseDistance"
    />

    <AppDialog
        v-model:open="datesOpen"
        :title="t('events.all.when.title')"
        :description="t('events.all.when.hint')"
    >
        <RangeMonth v-model="range" :min="dates.todayKey()" />
        <template #actions>
            <Button variant="primary" :disabled="!range" @click="applyDates">
                {{ t('events.all.when.apply') }}
            </Button>
            <Button @click="datesOpen = false">
                {{ t('events.all.when.cancel') }}
            </Button>
        </template>
    </AppDialog>
</template>
