<script setup lang="ts">
import { ChevronDown, SlidersHorizontal } from '@lucide/vue';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Button from '@/components/ui/Button.vue';
import SearchField from '@/components/ui/SearchField.vue';
import type { CategoryOption, ContactOption, GroupOption } from '@/events';
import EventFiltersForm from './EventFiltersForm.vue';
import type { EventFilterState } from './EventFiltersForm.vue';

/**
 * The filters in the right-hand column on wide screens: the search field
 * (the list's only; always shown), then everything else folded under one
 * "Filters" row with the number on. Unfolded, the form applies as it
 * changes. It starts open when a filter is on, so an active filter is
 * never hidden, and keeps its state across the visits filtering makes.
 */
const props = withDefaults(
    defineProps<{
        count: number;
        categories: CategoryOption[];
        friends: ContactOption[];
        following: ContactOption[];
        friendGroups: GroupOption[];
        followingGroups: GroupOption[];
        withSearch?: boolean;
        withPlaceAndDates?: boolean;
    }>(),
    { withSearch: true, withPlaceAndDates: true },
);

const model = defineModel<EventFilterState>({ required: true });
const query = defineModel<string>('query', { default: '' });

const emit = defineEmits<{ clear: [] }>();

const { t } = useI18n();

const open = ref(props.count > 0);
</script>

<template>
    <section class="rounded-lg border border-line bg-surface p-4">
        <SearchField
            v-if="props.withSearch"
            v-model="query"
            :label="t('events.index.search')"
            class="mb-2"
        />
        <button
            type="button"
            class="-mx-1 flex min-h-11 w-[calc(100%+0.5rem)] items-center gap-2.5 rounded-md px-1 text-left hover:bg-surface-2/55"
            :aria-expanded="open"
            @click="open = !open"
        >
            <SlidersHorizontal
                :size="18"
                :stroke-width="1.9"
                class="text-ink-muted"
                aria-hidden="true"
            />
            <span class="font-semibold text-ink">{{
                t('events.filters.title')
            }}</span>
            <span
                v-if="props.count"
                class="inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-surface-3 px-[5px] text-kicker leading-[18px] tracking-normal text-ink tabular-nums"
                :aria-label="t('events.filters.active', props.count)"
                >{{ props.count }}</span
            >
            <ChevronDown
                :size="18"
                :stroke-width="1.9"
                class="ml-auto text-ink-muted transition-transform duration-200"
                :class="open ? 'rotate-180' : ''"
                aria-hidden="true"
            />
        </button>
        <div v-if="open" class="mt-3">
            <EventFiltersForm
                v-model="model"
                compact
                :with-place-and-dates="props.withPlaceAndDates"
                :categories="props.categories"
                :friends="props.friends"
                :following="props.following"
                :friend-groups="props.friendGroups"
                :following-groups="props.followingGroups"
            />
            <Button
                v-if="props.count || query"
                variant="ghost"
                size="sm"
                class="mt-4"
                @click="emit('clear')"
            >
                {{ t('events.filters.clear') }}
            </Button>
        </div>
    </section>
</template>
