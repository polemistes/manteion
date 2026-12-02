<script setup lang="ts">
import { useI18n } from 'vue-i18n';

/**
 * The stamp that says Manteion is in alpha testing: beside the name, and in
 * every phone top bar, so it is on screen at all times. Never dismissible,
 * unlike the alpha notice: the site looks finished, and it is not. Outlined
 * in ink, not terracotta (that means "you" or "now"); `floating` sits on a
 * picture like the floating buttons beside it.
 */
const props = withDefaults(defineProps<{ floating?: boolean }>(), {
    floating: false,
});

const { t } = useI18n();
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center rounded-xs border font-sans text-kicker whitespace-nowrap uppercase"
        :class="
            props.floating
                ? 'h-6 border-transparent bg-surface/92 px-2 text-ink shadow-sm'
                : 'h-5 border-ink-muted px-[6px] text-ink-muted'
        "
        :title="t('ui.testVersion')"
    >
        <span aria-hidden="true">{{ t('ui.testTag') }}</span>
        <span class="sr-only">{{ t('ui.testVersion') }}</span>
    </span>
</template>
