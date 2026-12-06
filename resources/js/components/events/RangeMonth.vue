<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    monthGrid,
    monthOffset,
    narrowWeekdays,
} from '@/components/events/monthGrid';
import IconButton from '@/components/ui/IconButton.vue';
import { useDates } from '@/lib/dates';

export interface DayRange {
    start: string;
    end: string | null;
}

/**
 * A month to pick a range of days in: the first tap sets the start, the
 * second the end (the same day twice is one day), a third starts over.
 * Days before today cannot be picked. The grid is MiniMonth's.
 */
const props = defineProps<{
    min: string;
}>();

const range = defineModel<DayRange | null>({ default: null });

const { t } = useI18n();
const dates = useDates();

const month = ref((range.value?.start ?? props.min).slice(0, 7));
const weeks = computed(() => monthGrid(month.value));
const weekdayNames = computed(() => narrowWeekdays(dates.intlLocale.value));
const title = computed(() => dates.monthYear(`${month.value}-15T12:00:00Z`));
const canGoBack = computed(() => month.value > props.min.slice(0, 7));

function move(offset: number): void {
    month.value = monthOffset(month.value, offset).slice(0, 7);
}

function pick(day: string): void {
    const current = range.value;

    if (!current || current.end !== null || day < current.start) {
        range.value = { start: day, end: null };

        return;
    }

    range.value = { start: current.start, end: day };
}

function isEnd(day: string): boolean {
    return (
        day === range.value?.start ||
        (range.value?.end !== null && day === range.value?.end)
    );
}

function isBetween(day: string): boolean {
    const current = range.value;

    return (
        !!current &&
        current.end !== null &&
        day > current.start &&
        day < current.end
    );
}
</script>

<template>
    <section>
        <div class="mb-2 flex items-center gap-1">
            <h3 class="min-w-0 flex-1 font-display text-title-4 capitalize">
                {{ title }}
            </h3>
            <IconButton
                :icon="ChevronLeft"
                :label="t('events.all.when.previousMonth')"
                size="sm"
                :disabled="!canGoBack"
                @click="move(-1)"
            />
            <IconButton
                :icon="ChevronRight"
                :label="t('events.all.when.nextMonth')"
                size="sm"
                @click="move(1)"
            />
        </div>
        <table class="w-full table-fixed text-center text-meta tabular-nums">
            <thead>
                <tr class="text-kicker text-ink-subtle">
                    <th class="w-8 py-1 font-semibold" scope="col">
                        <span class="sr-only">{{
                            t('events.calendar.weekNumberLabel')
                        }}</span
                        ><span aria-hidden="true">{{
                            t('events.calendar.weekShort')
                        }}</span>
                    </th>
                    <th
                        v-for="(name, index) in weekdayNames"
                        :key="index"
                        class="py-1 font-semibold"
                        scope="col"
                    >
                        {{ name }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="week in weeks" :key="week.week">
                    <td class="py-0.5 text-caption text-ink-subtle">
                        {{ week.week }}
                    </td>
                    <td
                        v-for="day in week.days"
                        :key="day.key"
                        class="py-0.5"
                        :class="isBetween(day.key) ? 'bg-recess' : ''"
                    >
                        <button
                            type="button"
                            class="relative mx-auto grid size-9 place-items-center rounded-full text-label transition-colors duration-120 disabled:text-ink-subtle disabled:opacity-45"
                            :class="[
                                isEnd(day.key)
                                    ? 'bg-ink font-semibold text-on-ink'
                                    : day.key === dates.todayKey()
                                      ? 'font-semibold text-accent hover:bg-surface-2'
                                      : day.inMonth
                                        ? 'text-ink hover:bg-surface-2'
                                        : 'text-ink-subtle hover:bg-surface-2',
                            ]"
                            :disabled="day.key < props.min"
                            :aria-pressed="isEnd(day.key) || isBetween(day.key)"
                            :aria-label="dates.longDate(`${day.key}T12:00:00Z`)"
                            @click="pick(day.key)"
                        >
                            {{ day.day }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </section>
</template>
