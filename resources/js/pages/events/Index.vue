<script setup lang="ts">
import { Link, router, usePoll } from '@inertiajs/vue3';
import {
    CalendarDays,
    CalendarPlus,
    List,
    Plus,
    SlidersHorizontal,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import EventCard from '@/components/events/EventCard.vue';
import EventFilterPanel from '@/components/events/EventFilterPanel.vue';
import type { EventFilterState } from '@/components/events/EventFiltersForm.vue';
import EventFilterSheet from '@/components/events/EventFilterSheet.vue';
import EventListTabs from '@/components/events/EventListTabs.vue';
import EventQuickChips from '@/components/events/EventQuickChips.vue';
import { useFeedSections } from '@/components/events/feedSections';
import type { FeedSection } from '@/components/events/feedSections';
import FilterButton from '@/components/events/FilterButton.vue';
import {
    activeFilterCount,
    emptyState,
    queryFromState,
    stateFromFilters,
} from '@/components/events/filters';
import MiniMonth from '@/components/events/MiniMonth.vue';
import Pagination from '@/components/Pagination.vue';
import type { PaginationSummary } from '@/components/Pagination.vue';
import PageContainer from '@/components/shell/PageContainer.vue';
import PageHeader from '@/components/shell/PageHeader.vue';
import Button from '@/components/ui/Button.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import IconButton from '@/components/ui/IconButton.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import SegmentedLinks from '@/components/ui/SegmentedLinks.vue';
import type {
    CategoryOption,
    EventFilterValues,
    EventSummary,
    GroupOption,
} from '@/events';
import { useDates } from '@/lib/dates';
import {
    all as eventsAll,
    calendar as eventsCalendar,
    create as eventsCreate,
    index as eventsIndex,
} from '@/routes/events';

const props = defineProps<{
    events: EventSummary[];
    pagination: PaginationSummary;
    invitations: EventSummary[];
    calendarDays: { month: string; days: string[] };
    categories: CategoryOption[];
    friendGroups: GroupOption[];
    followingGroups: GroupOption[];
    filters: EventFilterValues & { near_label?: string; q?: string };
}>();

const { t } = useI18n();
const dates = useDates();

const today = computed(() => dates.todayKey());
const state = computed(() => stateFromFilters(props.filters, today.value));
const mine = computed(() => props.filters.mine ?? '');
const query = ref(props.filters.q ?? '');

// Quiet freshness: new events and answers arrive within a minute.
usePoll(60_000, { only: ['events', 'pagination', 'invitations'] });

function visit(
    next: EventFilterState,
    nextMine = mine.value,
    q = query.value,
): void {
    router.get(
        eventsIndex().url,
        queryFromState(next, today.value, {
            mine: nextMine || undefined,
            q: q.trim() || undefined,
        }),
        { preserveState: true, replace: true },
    );
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(query, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit(state.value, mine.value, value), 400);
});

// The chips: the viewer's own events. A pressed chip pressed again lets go.
const isNear = computed(() => state.value.near_lat !== null);

function setMine(value: string): void {
    visit(state.value, mine.value === value ? '' : value);
}

function clearAll(): void {
    query.value = '';
    visit(emptyState(today.value), '', '');
}

const filtersOpen = ref(false);
const filterCount = computed(() => activeFilterCount(state.value, today.value));
const asideState = computed({
    get: () => state.value,
    set: (next: EventFilterState) => visit(next),
});

// Sections: waiting for an answer, today, tomorrow, this week, next week,
// then by month.
const invitationIds = computed(
    () => new Set(props.invitations.map((event) => event.id)),
);

const waiting = computed(() =>
    mine.value || query.value ? [] : props.invitations,
);

const sectionsOf = useFeedSections();

const sections = computed<FeedSection[]>(() => {
    const events = props.events.filter(
        (event) => !waiting.value.length || !invitationIds.value.has(event.id),
    );

    // Sorted by distance or by when they were added, or narrowed by a
    // search: one plain list.
    if (isNear.value || state.value.sort || query.value.trim()) {
        return events.length ? [{ key: 'all', title: null, events }] : [];
    }

    return sectionsOf(events);
});

const hasNarrowing = computed(
    () =>
        mine.value !== '' || filterCount.value > 0 || query.value.trim() !== '',
);

const views = computed(() => [
    {
        href: eventsIndex().url,
        label: t('events.index.list'),
        icon: List,
        active: true,
    },
    {
        // The calendar keeps the filters it shares with the list.
        href: eventsCalendar({
            query: {
                tags: state.value.tags,
                owner_filter: state.value.owner_filter,
                group_id: state.value.group_id || undefined,
                mine: mine.value || undefined,
            },
        }).url,
        label: t('events.index.calendar'),
        icon: CalendarDays,
        active: false,
    },
]);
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
            <SegmentedLinks :links="views" :label="t('events.index.views')" />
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
        <EventListTabs active="contacts" class="mb-4" />

        <div
            class="xl:grid xl:grid-cols-[minmax(0,1fr)_var(--spacing-aside)] xl:gap-10"
        >
            <div class="min-w-0">
                <!-- Below xl: the search field with the filter button
                     beside it, the chips under it; on wide screens all of
                     it lives in the "Event filters" box under the
                     calendar in the right-hand column. -->
                <div class="flex items-center gap-2 xl:hidden">
                    <SearchField
                        v-model="query"
                        :label="t('events.index.search')"
                        class="min-w-0 flex-1 sm:max-w-[26rem]"
                    />
                    <FilterButton
                        :count="filterCount"
                        @click="filtersOpen = true"
                    />
                    <SegmentedLinks
                        class="sm:hidden"
                        :links="
                            views.map((view) => ({ ...view, iconOnly: true }))
                        "
                        :label="t('events.index.views')"
                    />
                </div>

                <EventQuickChips
                    class="mt-3 xl:hidden"
                    :mine="mine"
                    :invitations="props.invitations.length"
                    @pick="setMine"
                />

                <!-- On xl the first card's top lines up with the calendar's:
                     the first section's heading starts at the top, and the
                     aside is pushed down by the heading's height (pt-10). -->
                <div class="@container xl:[&>div:first-child]:mt-0">
                    <template v-if="waiting.length">
                        <SectionHeader
                            :title="t('events.index.waiting')"
                            :count="waiting.length"
                        />
                        <ul class="flex flex-col gap-3">
                            <li
                                v-for="event in waiting"
                                :key="`invite-${event.id}`"
                            >
                                <EventCard :event="event" />
                            </li>
                        </ul>
                    </template>

                    <template v-for="section in sections" :key="section.key">
                        <SectionHeader
                            v-if="section.title"
                            :title="section.title"
                            :meta="section.meta"
                        />
                        <ul
                            class="flex flex-col gap-3"
                            :class="
                                section.title
                                    ? ''
                                    : waiting.length
                                      ? 'mt-6'
                                      : 'mt-6 xl:mt-10'
                            "
                        >
                            <li v-for="event in section.events" :key="event.id">
                                <EventCard :event="event" />
                            </li>
                        </ul>
                    </template>
                </div>

                <template v-if="!waiting.length && !sections.length">
                    <EmptyState
                        v-if="hasNarrowing"
                        :icon="SlidersHorizontal"
                        :title="t('events.index.noMatchesTitle')"
                        :body="t('events.index.noMatchesBody')"
                    >
                        <Button @click="clearAll">
                            {{ t('events.index.clearFilters') }}
                        </Button>
                    </EmptyState>
                    <EmptyState
                        v-else
                        :icon="CalendarPlus"
                        :title="t('events.index.emptyTitle')"
                        :body="t('events.index.emptyBody')"
                    >
                        <div class="flex flex-wrap justify-center gap-2">
                            <Button
                                :as="Link"
                                :href="eventsCreate().url"
                                :icon="Plus"
                                variant="primary"
                            >
                                {{ t('events.index.createEvent') }}
                            </Button>
                            <Button :as="Link" :href="eventsAll().url">
                                {{ t('events.all.browse') }}
                            </Button>
                        </div>
                    </EmptyState>
                </template>

                <Pagination
                    :pagination="props.pagination"
                    :only="['events', 'pagination']"
                />

                <p v-if="query.trim()" class="mt-6 text-center">
                    <Link
                        :href="eventsAll({ query: { q: query.trim() } }).url"
                        class="relative text-label font-semibold text-ink underline underline-offset-2 after:absolute after:-inset-x-1 after:-inset-y-3"
                    >
                        {{ t('events.all.fromFeed', { query: query.trim() }) }}
                    </Link>
                </p>

                <div
                    v-if="
                        sections.length &&
                        !query.trim() &&
                        props.pagination.current_page ===
                            props.pagination.last_page
                    "
                    class="mt-10 flex flex-col items-center gap-2 text-center"
                >
                    <p class="font-display text-input text-ink-muted italic">
                        {{ t('events.index.endNote') }}
                    </p>
                    <p class="flex flex-wrap justify-center gap-x-5 gap-y-6">
                        <Link
                            :href="eventsCalendar().url"
                            class="relative text-label font-semibold text-ink underline underline-offset-2 after:absolute after:-inset-x-1 after:-inset-y-3"
                        >
                            {{ t('events.index.seeCalendar') }}
                        </Link>
                        <Link
                            :href="eventsAll().url"
                            class="relative text-label font-semibold text-ink underline underline-offset-2 after:absolute after:-inset-x-1 after:-inset-y-3"
                        >
                            {{ t('events.all.browse') }}
                        </Link>
                    </p>
                </div>
            </div>

            <aside class="hidden xl:block xl:pt-10">
                <div class="flex flex-col gap-4">
                    <MiniMonth
                        :month="props.calendarDays.month"
                        :days="props.calendarDays.days"
                    />
                    <EventFilterPanel
                        v-model="asideState"
                        v-model:query="query"
                        :count="filterCount"
                        :categories="props.categories"
                        :friend-groups="props.friendGroups"
                        :following-groups="props.followingGroups"
                        @clear="clearAll"
                    >
                        <EventQuickChips
                            :mine="mine"
                            :invitations="props.invitations.length"
                            @pick="setMine"
                        />
                    </EventFilterPanel>
                </div>
            </aside>
        </div>
    </PageContainer>

    <EventFilterSheet
        v-model:open="filtersOpen"
        :state="state"
        :categories="props.categories"
        :friend-groups="props.friendGroups"
        :following-groups="props.followingGroups"
        @apply="visit"
    />
</template>
