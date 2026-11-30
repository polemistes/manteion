<script setup lang="ts">
import { useI18n } from 'vue-i18n';

/**
 * The stamp beside the name that says this is a test version. Always shown
 * and never dismissible, unlike the alpha notice: the site looks finished,
 * and it is not. Outlined in ink, not terracotta (that means "you" or "now").
 */
const { t } = useI18n();
</script>

<template>
    <span
        class="inline-flex h-5 shrink-0 items-center rounded-xs border border-ink-muted px-[6px] font-sans text-kicker whitespace-nowrap text-ink-muted uppercase"
        :title="t('ui.testVersion')"
    >
        <span aria-hidden="true">{{ t('ui.testTag') }}</span>
        <span class="sr-only">{{ t('ui.testVersion') }}</span>
    </span>
</template>
