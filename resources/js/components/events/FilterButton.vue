<script setup lang="ts">
import { SlidersHorizontal } from '@lucide/vue';
import { useI18n } from 'vue-i18n';

/**
 * The round button beside the search field on phones and tablets that
 * opens the filter sheet, with the number of filters on.
 */
const props = defineProps<{ count: number }>();

const { t } = useI18n();
</script>

<template>
    <button
        type="button"
        class="relative grid size-11 shrink-0 place-items-center rounded-full bg-surface text-ink ring-1 ring-line-strong ring-inset hover:bg-surface-2"
        :aria-label="
            props.count
                ? t('events.filters.buttonActive', props.count)
                : t('events.filters.title')
        "
    >
        <SlidersHorizontal :size="18" :stroke-width="1.9" aria-hidden="true" />
        <span
            v-if="props.count"
            class="absolute -top-1 -right-1 inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-ink px-[5px] text-kicker leading-[18px] tracking-normal text-on-ink tabular-nums ring-2 ring-canvas"
            aria-hidden="true"
            >{{ props.count }}</span
        >
    </button>
</template>
