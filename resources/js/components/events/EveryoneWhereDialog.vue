<script setup lang="ts">
import { Earth, MapPin, Navigation } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppDialog from '@/components/ui/AppDialog.vue';
import Button from '@/components/ui/Button.vue';
import FilterChip from '@/components/ui/FilterChip.vue';
import SearchField from '@/components/ui/SearchField.vue';
import {
    MIN_QUERY_LENGTH,
    useNominatimSearch,
} from '@/composables/useNominatimSearch';
import type { NominatimResult } from '@/composables/useNominatimSearch';

export interface PickedPlace {
    label: string;
    latitude: number;
    longitude: number;
}

/**
 * Where the everyone list looks: near the device (asked each time, never
 * saved), near a place searched for, or anywhere; with a point, how far.
 * Nothing typed is sent to the place search until it is asked for.
 */
const props = defineProps<{
    where: string;
    placeLabel: string | null;
    withinKm: number | null;
    radii: number[];
    locating: boolean;
}>();

const emit = defineEmits<{
    nearMe: [];
    place: [place: PickedPlace];
    anywhere: [];
    distance: [km: number | null];
}>();

const open = defineModel<boolean>('open', { default: false });

const { t, locale } = useI18n();

const placeQuery = ref('');
const asked = ref(false);
const { results, searching, error, searchNow, clearResults } =
    useNominatimSearch(() => locale.value);

const hasPoint = computed(() => props.where !== 'anywhere');

function search(): void {
    if (placeQuery.value.trim().length < MIN_QUERY_LENGTH) {
        return;
    }

    asked.value = true;
    searchNow(placeQuery.value);
}

function pick(result: NominatimResult): void {
    emit('place', {
        label: (result.name || result.display_name.split(',')[0]).trim(),
        latitude: Number(Number(result.lat).toFixed(3)),
        longitude: Number(Number(result.lon).toFixed(3)),
    });
    placeQuery.value = '';
    asked.value = false;
    clearResults();
}

function anywhere(): void {
    emit('anywhere');
    open.value = false;
}

const optionClass =
    'flex min-h-14 w-full items-center gap-3 rounded-md px-3 py-2.5 text-left ring-1 ring-inset transition-colors duration-120';

function optionState(on: boolean): string {
    return on ? 'bg-surface-2 ring-ink' : 'ring-line-strong hover:bg-surface-2';
}
</script>

<template>
    <AppDialog v-model:open="open" :title="t('events.all.where.label')">
        <div class="flex flex-col gap-3">
            <button
                type="button"
                :class="[optionClass, optionState(props.where === 'near_me')]"
                :aria-pressed="props.where === 'near_me'"
                :disabled="props.locating"
                @click="emit('nearMe')"
            >
                <Navigation
                    :size="20"
                    :stroke-width="1.9"
                    class="shrink-0 text-ink-muted"
                    aria-hidden="true"
                />
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold text-ink">{{
                        props.locating
                            ? t('events.all.where.locating')
                            : t('events.all.where.nearMe')
                    }}</span>
                    <span class="block text-meta text-ink-muted">{{
                        t('events.all.where.nearMeHint')
                    }}</span>
                </span>
            </button>

            <div
                class="rounded-md p-3 ring-1 ring-inset"
                :class="
                    props.where === 'place'
                        ? 'bg-surface-2 ring-ink'
                        : 'ring-line-strong'
                "
            >
                <p class="mb-2 flex items-center gap-3 font-semibold text-ink">
                    <MapPin
                        :size="20"
                        :stroke-width="1.9"
                        class="shrink-0 text-ink-muted"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 truncate">{{
                        props.where === 'place' && props.placeLabel
                            ? t('events.all.where.near', {
                                  place: props.placeLabel,
                              })
                            : t('events.all.where.anotherPlace')
                    }}</span>
                </p>
                <form class="flex gap-2" @submit.prevent="search">
                    <SearchField
                        v-model="placeQuery"
                        :label="t('events.all.where.search')"
                        :placeholder="t('events.all.where.search')"
                        class="min-w-0 flex-1"
                    />
                    <Button
                        type="submit"
                        :disabled="placeQuery.trim().length < 3"
                    >
                        {{ t('events.all.where.searchButton') }}
                    </Button>
                </form>
                <p
                    v-if="asked && searching"
                    class="mt-2 text-meta text-ink-muted"
                >
                    {{ t('events.all.where.searching') }}
                </p>
                <p
                    v-else-if="asked && error"
                    class="mt-2 text-meta font-medium text-danger"
                >
                    {{ t('events.all.where.searchFailed') }}
                </p>
                <p
                    v-else-if="asked && !results.length"
                    class="mt-2 text-meta text-ink-muted"
                >
                    {{ t('events.all.where.noPlaces') }}
                </p>
                <ul
                    v-else-if="results.length"
                    class="mt-2 overflow-hidden rounded-md bg-surface ring-1 ring-line"
                >
                    <li v-for="result in results" :key="result.display_name">
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center gap-2.5 px-3.5 py-2 text-left text-label hover:bg-surface-2"
                            @click="pick(result)"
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

            <button
                type="button"
                :class="[optionClass, optionState(props.where === 'anywhere')]"
                :aria-pressed="props.where === 'anywhere'"
                @click="anywhere"
            >
                <Earth
                    :size="20"
                    :stroke-width="1.9"
                    class="shrink-0 text-ink-muted"
                    aria-hidden="true"
                />
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold text-ink">{{
                        t('events.all.where.anywhere')
                    }}</span>
                    <span class="block text-meta text-ink-muted">{{
                        t('events.all.where.anywhereHint')
                    }}</span>
                </span>
            </button>

            <section v-if="hasPoint" class="mt-1">
                <h3 class="mb-2 text-meta font-semibold text-ink-muted">
                    {{ t('events.all.where.distance') }}
                </h3>
                <div class="flex flex-wrap gap-2">
                    <FilterChip
                        v-for="km in props.radii"
                        :key="km"
                        small
                        :pressed="props.withinKm === km"
                        @update:pressed="emit('distance', km)"
                    >
                        {{ t('events.all.where.km', { n: km }) }}
                    </FilterChip>
                    <FilterChip
                        small
                        :pressed="props.withinKm === null"
                        @update:pressed="emit('distance', null)"
                    >
                        {{ t('events.all.where.anyDistanceOption') }}
                    </FilterChip>
                </div>
            </section>
        </div>

        <template #actions>
            <Button variant="primary" @click="open = false">
                {{ t('events.all.where.done') }}
            </Button>
        </template>
    </AppDialog>
</template>
