<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { all as eventsAll, index as eventsIndex } from '@/routes/events';

/**
 * The two event lists, as tabs under the page's title ("Events"): what is
 * connected to the viewer, and events from everyone. They are links, drawn
 * as underlined tabs so they are not mistaken for the List / Calendar
 * switch, which is a segmented pill.
 */
const props = defineProps<{
    active: 'contacts' | 'everyone';
}>();

const { t } = useI18n();

const tabs = [
    {
        key: 'contacts',
        href: eventsIndex().url,
        label: t('events.tabs.contacts'),
    },
    {
        key: 'everyone',
        href: eventsAll().url,
        label: t('events.tabs.everyone'),
    },
] as const;
</script>

<template>
    <nav
        :aria-label="t('events.tabs.label')"
        class="-mx-4 flex border-b border-line px-4 sm:mx-0 sm:gap-7 sm:px-0"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            :aria-current="props.active === tab.key ? 'page' : undefined"
            class="relative -mb-px flex h-11 min-w-0 flex-1 items-center justify-center border-b-2 px-1 text-label font-semibold transition-colors duration-200 sm:flex-none sm:justify-start"
            :class="
                props.active === tab.key
                    ? 'border-accent text-ink'
                    : 'border-transparent text-ink-muted hover:text-ink'
            "
        >
            <span class="truncate">{{ tab.label }}</span>
        </Link>
    </nav>
</template>
