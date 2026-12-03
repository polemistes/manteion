<script setup lang="ts">
import { LocateFixed, MapPin } from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import Button from '@/components/ui/Button.vue';
import FilterChip from '@/components/ui/FilterChip.vue';
import SearchField from '@/components/ui/SearchField.vue';
import Switch from '@/components/ui/Switch.vue';
import TextField from '@/components/ui/TextField.vue';
import { useNominatimSearch } from '@/composables/useNominatimSearch';
import type { NominatimResult } from '@/composables/useNominatimSearch';
import type { CategoryOption, GroupOption, TagOption } from '@/events';
import {
    isCategoryPicked,
    toggleCategory,
    toggleSubcategory,
} from '@/lib/categories';
import type { CategoryKeys } from '@/lib/categories';
import { useDates } from '@/lib/dates';

export interface EventFilterState {
    tags: string[];
    owner_filter: string[];
    group_id: string;
    start_date: string;
    end_date: string;
    near_lat: number | null;
    near_lng: number | null;
    near_label: string | null;
    /** Only with a near point: how far out to look. */
    within_km: number | null;
    /** '' by start (or distance), 'added' the most recently added first. */
    sort: string;
}

/**
 * The full set of event filters: dates, the order, who hosts or forwards it,
 * categories, contact groups, and location (a place or near me, and how
 * far). Used in the Filters
 * sheet (applied with "Show events") and in the desktop aside (applied as
 * you change them).
 */
const props = withDefaults(
    defineProps<{
        categories: CategoryOption[];
        friendGroups: GroupOption[];
        followingGroups: GroupOption[];
        /** In a narrow aside: the date fields stack. */
        compact?: boolean;
        /** The calendar picks its own dates and has no order of its own. */
        withPlaceAndDates?: boolean;
    }>(),
    { compact: false, withPlaceAndDates: true },
);

const model = defineModel<EventFilterState>({ required: true });

const { t, te, locale } = useI18n();
const dates = useDates();

function patch(changes: Partial<EventFilterState>): void {
    model.value = { ...model.value, ...changes };
}

// Near me: the device's location, or a place searched for.
const locating = ref(false);
const locationError = ref<string | null>(null);
const placeQuery = ref('');
const {
    results: placeResults,
    search: searchPlaces,
    clearResults,
} = useNominatimSearch(() => locale.value);

const nearOn = computed({
    get: () => model.value.near_lat !== null,
    set: (on: boolean) => {
        if (!on) {
            patch({
                near_lat: null,
                near_lng: null,
                near_label: null,
                within_km: null,
            });

            return;
        }

        useLocation();
    },
});

function useLocation(): void {
    locationError.value = null;

    if (!navigator.geolocation) {
        locationError.value = t('events.index.locationFailed');

        return;
    }

    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        (position) => {
            locating.value = false;
            patch({
                near_lat: Number(position.coords.latitude.toFixed(5)),
                near_lng: Number(position.coords.longitude.toFixed(5)),
                near_label: null,
            });
        },
        () => {
            locating.value = false;
            locationError.value = t('events.index.locationFailed');
        },
        { enableHighAccuracy: false, timeout: 10_000, maximumAge: 300_000 },
    );
}

function onPlaceInput(value: string): void {
    placeQuery.value = value;
    searchPlaces(value);
}

function pickPlace(result: NominatimResult): void {
    patch({
        near_lat: Number(Number(result.lat).toFixed(5)),
        near_lng: Number(Number(result.lon).toFixed(5)),
        near_label: result.display_name.split(',')[0],
    });
    placeQuery.value = '';
    clearResults();
}

/** The radii the server offers (EventFeedQuery::RADII_KM). */
const RADII_KM = [5, 10, 25, 50, 100];
const radiusId = useId();

// Dates: a from/to range.
const today = computed(() => dates.todayKey());

// Categories: a main category stands for everything under it; picking
// some of its subcategories narrows it to those (see lib/categories).
function categoryKeys(category: CategoryOption): CategoryKeys<string> {
    return {
        key: category.slug,
        children: category.children.map((child) => child.slug),
    };
}

function isPicked(category: CategoryOption): boolean {
    return isCategoryPicked(model.value.tags, categoryKeys(category));
}

function setCategory(category: CategoryOption, on: boolean): void {
    patch({
        tags: toggleCategory(model.value.tags, categoryKeys(category), on),
    });
}

function setSubcategory(
    category: CategoryOption,
    child: TagOption,
    on: boolean,
): void {
    patch({
        tags: toggleSubcategory(
            model.value.tags,
            categoryKeys(category),
            child.slug,
            on,
        ),
    });
}

const pickedCategories = computed(() =>
    props.categories.filter(
        (category) => category.children.length && isPicked(category),
    ),
);

function categoryLabel(tag: TagOption): string {
    const key = `categories.${tag.slug}`;

    return te(key) ? t(key) : tag.name;
}

// Who: hosted by friends, forwarded by friends, hosted by people or
// organizers I follow. The tokens add up. `following` and `organizers`
// (the two halves of `followed`) may still come in from an older link.
const FOLLOWED_TOKENS = ['followed', 'following', 'organizers'];

function hasOwner(token: string): boolean {
    return model.value.owner_filter.includes(token);
}

function toggleOwner(token: string, on: boolean): void {
    patch({
        owner_filter: on
            ? [...new Set([...model.value.owner_filter, token])]
            : model.value.owner_filter.filter((item) => item !== token),
    });
}

const followedOn = computed(() =>
    model.value.owner_filter.some((token) => FOLLOWED_TOKENS.includes(token)),
);

function setFollowed(on: boolean): void {
    const others = model.value.owner_filter.filter(
        (token) => !FOLLOWED_TOKENS.includes(token),
    );

    patch({ owner_filter: on ? [...others, 'followed'] : others });
}

const whoId = useId();
const orderId = useId();

const groups = computed(() => [
    ...props.friendGroups,
    ...props.followingGroups,
]);
</script>

<template>
    <div class="flex flex-col gap-6">
        <!-- From and To. From today is the default: the field stays empty
             for it. -->
        <section v-if="props.withPlaceAndDates">
            <div
                class="grid gap-3"
                :class="props.compact ? 'grid-cols-1' : 'grid-cols-2'"
            >
                <TextField
                    type="date"
                    :label="t('events.filters.from')"
                    :model-value="
                        model.start_date === today ? '' : model.start_date
                    "
                    @update:model-value="
                        patch({ start_date: String($event ?? '') || today })
                    "
                />
                <TextField
                    type="date"
                    :label="t('events.filters.to')"
                    :model-value="model.end_date"
                    :min="model.start_date || undefined"
                    @update:model-value="
                        patch({ end_date: String($event ?? '') })
                    "
                />
            </div>
        </section>

        <section v-if="props.withPlaceAndDates">
            <h3 :id="orderId" class="mb-2.5 font-semibold text-ink">
                {{ t('events.filters.order') }}
            </h3>
            <div
                class="flex flex-wrap gap-2"
                role="group"
                :aria-labelledby="orderId"
            >
                <FilterChip
                    small
                    :pressed="model.sort === ''"
                    @update:pressed="patch({ sort: '' })"
                >
                    {{ t('events.filters.byDate') }}
                </FilterChip>
                <FilterChip
                    small
                    :pressed="model.sort === 'added'"
                    @update:pressed="patch({ sort: $event ? 'added' : '' })"
                >
                    {{ t('events.filters.recentlyAdded') }}
                </FilterChip>
            </div>
        </section>

        <section>
            <h3 :id="whoId" class="mb-2.5 font-semibold text-ink">
                {{ t('events.filters.eventsThatAre') }}
            </h3>
            <div
                class="flex flex-wrap gap-2"
                role="group"
                :aria-labelledby="whoId"
            >
                <FilterChip
                    small
                    :pressed="hasOwner('friends')"
                    @update:pressed="toggleOwner('friends', $event)"
                >
                    {{ t('events.filters.friends') }}
                </FilterChip>
                <FilterChip
                    small
                    :pressed="hasOwner('forwarded')"
                    @update:pressed="toggleOwner('forwarded', $event)"
                >
                    {{ t('events.filters.forwarded') }}
                </FilterChip>
                <FilterChip
                    small
                    :pressed="followedOn"
                    @update:pressed="setFollowed($event)"
                >
                    {{ t('events.filters.followed') }}
                </FilterChip>
            </div>
        </section>

        <section>
            <h3 class="mb-2.5 font-semibold text-ink">
                {{ t('events.filters.categories') }}
            </h3>
            <div class="flex flex-wrap gap-2">
                <FilterChip
                    v-for="category in props.categories"
                    :key="category.id"
                    small
                    :pressed="isPicked(category)"
                    @update:pressed="setCategory(category, $event)"
                >
                    {{ categoryLabel(category) }}
                </FilterChip>
            </div>
            <!-- A picked category offers its subcategories, to narrow it. -->
            <div
                v-for="category in pickedCategories"
                :key="category.id"
                class="mt-3 rounded-md bg-surface-2 px-3.5 py-3"
            >
                <p class="mb-2 text-meta font-semibold text-ink-muted">
                    {{
                        t('events.filters.onlySome', {
                            category: categoryLabel(category),
                        })
                    }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <FilterChip
                        v-for="child in category.children"
                        :key="child.id"
                        small
                        :pressed="model.tags.includes(child.slug)"
                        @update:pressed="
                            setSubcategory(category, child, $event)
                        "
                    >
                        {{ categoryLabel(child) }}
                    </FilterChip>
                </div>
            </div>
        </section>

        <section v-if="groups.length">
            <h3 class="mb-2.5 font-semibold text-ink">
                {{ t('events.filters.groups') }}
            </h3>
            <div class="flex flex-wrap gap-2">
                <FilterChip
                    small
                    :pressed="model.group_id === ''"
                    @update:pressed="patch({ group_id: '' })"
                >
                    {{ t('events.filters.anyGroup') }}
                </FilterChip>
                <FilterChip
                    v-for="group in groups"
                    :key="group.id"
                    small
                    :pressed="model.group_id === String(group.id)"
                    @update:pressed="
                        patch({ group_id: $event ? String(group.id) : '' })
                    "
                >
                    {{ group.name }}
                </FilterChip>
            </div>
        </section>

        <section v-if="props.withPlaceAndDates">
            <h3 class="mb-2.5 font-semibold text-ink">
                {{ t('events.filters.location') }}
            </h3>
            <div class="flex flex-col gap-2">
                <SearchField
                    :model-value="placeQuery"
                    :label="t('events.filters.placeSearch')"
                    :placeholder="t('events.filters.placeSearchPlaceholder')"
                    @update:model-value="onPlaceInput"
                />
                <ul
                    v-if="placeResults.length"
                    class="overflow-hidden rounded-md bg-surface ring-1 ring-line"
                >
                    <li
                        v-for="result in placeResults"
                        :key="result.display_name"
                    >
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center gap-2.5 px-3.5 py-2 text-left text-label hover:bg-surface-2"
                            @click="pickPlace(result)"
                        >
                            <MapPin
                                :size="16"
                                :stroke-width="2"
                                class="shrink-0 text-ink-subtle"
                                aria-hidden="true"
                            />
                            <span class="line-clamp-2">{{
                                result.display_name
                            }}</span>
                        </button>
                    </li>
                </ul>
            </div>
            <div class="mt-4 flex items-start gap-3.5">
                <div class="min-w-0 flex-1">
                    <h4 class="font-semibold text-ink">
                        {{ t('events.filters.nearMe') }}
                    </h4>
                    <p class="mt-0.5 text-meta text-ink-muted">
                        <template v-if="locating">{{
                            t('events.index.locating')
                        }}</template>
                        <template v-else-if="model.near_lat !== null">{{
                            t('events.filters.near', {
                                place:
                                    model.near_label ??
                                    t('events.filters.myLocation'),
                            })
                        }}</template>
                        <template v-else>{{
                            t('events.filters.nearMeHint')
                        }}</template>
                    </p>
                </div>
                <Switch v-model="nearOn" :label="t('events.filters.nearMe')" />
            </div>
            <p
                v-if="locationError"
                class="mt-2 text-meta font-medium text-danger"
            >
                {{ locationError }}
            </p>
            <Button
                size="sm"
                :icon="LocateFixed"
                class="mt-3"
                :disabled="locating"
                @click="useLocation"
            >
                {{ t('events.filters.useLocation') }}
            </Button>
            <div v-if="model.near_lat !== null" class="mt-4">
                <p
                    :id="`${radiusId}-label`"
                    class="mb-2 text-meta font-semibold text-ink-muted"
                >
                    {{ t('events.filters.distance') }}
                </p>
                <div
                    class="flex flex-wrap gap-2"
                    role="group"
                    :aria-labelledby="`${radiusId}-label`"
                >
                    <FilterChip
                        small
                        :pressed="model.within_km === null"
                        @update:pressed="patch({ within_km: null })"
                    >
                        {{ t('events.filters.anyDistance') }}
                    </FilterChip>
                    <FilterChip
                        v-for="km in RADII_KM"
                        :key="km"
                        small
                        :pressed="model.within_km === km"
                        @update:pressed="
                            patch({ within_km: $event ? km : null })
                        "
                    >
                        {{ t('events.filters.withinKm', { n: km }) }}
                    </FilterChip>
                </div>
            </div>
        </section>
    </div>
</template>
