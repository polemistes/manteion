<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Earth, Navigation, Plus, SearchX } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import EventCard from '@/components/events/EventCard.vue';
import EventListTabs from '@/components/events/EventListTabs.vue';
import { useFeedSections } from '@/components/events/feedSections';
import type { FeedSection } from '@/components/events/feedSections';
import Pagination from '@/components/Pagination.vue';
import type { PaginationSummary } from '@/components/Pagination.vue';
import PageContainer from '@/components/shell/PageContainer.vue';
import PageHeader from '@/components/shell/PageHeader.vue';
import Button from '@/components/ui/Button.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FilterChip from '@/components/ui/FilterChip.vue';
import IconButton from '@/components/ui/IconButton.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import type { CategoryOption, EventSummary, TagOption } from '@/events';
import { toastError } from '@/lib/toast';
import { all as eventsAll, create as eventsCreate } from '@/routes/events';

/**
 * The everyone list, the second tab on Events: every event the viewer may
 * see, their mutes applied. Nothing is ranked by the app: the order and
 * the limits are the viewer's own.
 */
const props = defineProps<{
    categories: CategoryOption[];
    events: EventSummary[];
    pagination: PaginationSummary;
    filters: {
        q?: string;
        tags?: string[];
        near_lat?: string;
        near_lng?: string;
    };
}>();

const { t, te } = useI18n();
const page = usePage();

const query = ref(props.filters.q ?? '');
const tags = computed(() => props.filters.tags ?? []);
const near = computed(() =>
    props.filters.near_lat && props.filters.near_lng
        ? { lat: props.filters.near_lat, lng: props.filters.near_lng }
        : null,
);

function visit(
    changes: {
        q?: string;
        tags?: string[];
        near?: { lat: string; lng: string } | null;
    } = {},
): void {
    const nextNear = changes.near === undefined ? near.value : changes.near;

    router.get(
        eventsAll().url,
        {
            q: (changes.q ?? query.value).trim() || undefined,
            tags: changes.tags ?? tags.value,
            near_lat: nextNear?.lat,
            near_lng: nextNear?.lng,
        },
        { preserveState: true, replace: true },
    );
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(query, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit({ q: value }), 400);
});

function categoryLabel(tag: TagOption): string {
    const key = `categories.${tag.slug}`;

    return te(key) ? t(key) : tag.name;
}

function toggleTag(slug: string, on: boolean): void {
    visit({
        tags: on
            ? [...new Set([...tags.value, slug])]
            : tags.value.filter((tag) => tag !== slug),
    });
}

const locating = ref(false);

function toggleNear(on: boolean): void {
    if (!on) {
        visit({ near: null });

        return;
    }

    if (!navigator.geolocation) {
        toastError(t('events.index.locationFailed'));

        return;
    }

    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        (position) => {
            locating.value = false;
            visit({
                near: {
                    lat: position.coords.latitude.toFixed(3),
                    lng: position.coords.longitude.toFixed(3),
                },
            });
        },
        () => {
            locating.value = false;
            toastError(t('events.index.locationFailed'));
        },
        { timeout: 10_000, maximumAge: 300_000 },
    );
}

const sectionsOf = useFeedSections();

// Ordered by time: the day headings of the contacts list. Nearest first
// or narrowed by a search: one plain list.
const sections = computed<FeedSection[]>(() => {
    if (!props.events.length) {
        return [];
    }

    if (near.value || query.value.trim()) {
        return [{ key: 'all', title: null, events: props.events }];
    }

    return sectionsOf(props.events);
});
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

                <div
                    class="-mx-4 mt-3 scrollbar-none flex gap-2 overflow-x-auto fade-end px-4 pb-1 sm:mx-0 sm:flex-wrap sm:[mask-image:none] sm:px-0"
                    role="group"
                    :aria-label="t('events.all.narrow')"
                >
                    <FilterChip
                        :icon="Navigation"
                        :pressed="near !== null"
                        :disabled="locating"
                        @update:pressed="toggleNear"
                    >
                        {{
                            locating
                                ? t('events.index.locating')
                                : t('events.index.nearMe')
                        }}
                    </FilterChip>
                    <FilterChip
                        v-for="category in props.categories"
                        :key="category.id"
                        :pressed="tags.includes(category.slug)"
                        @update:pressed="toggleTag(category.slug, $event)"
                    >
                        {{ categoryLabel(category) }}
                    </FilterChip>
                </div>

                <div class="@container">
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

                <template v-if="!sections.length">
                    <EmptyState
                        v-if="props.filters.q || tags.length"
                        :icon="SearchX"
                        :title="t('events.all.noResultsTitle')"
                        :body="
                            props.filters.q
                                ? t('events.all.noResults', {
                                      query: props.filters.q,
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
                    :pagination="props.pagination"
                    :only="['events', 'pagination']"
                />
            </div>
        </div>
    </PageContainer>
</template>
