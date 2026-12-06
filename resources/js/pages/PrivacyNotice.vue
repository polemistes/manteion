<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { noonOf } from '@/components/events/calendar';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import TestTag from '@/components/shell/TestTag.vue';
import Mark from '@/components/ui/Mark.vue';
import { useDates } from '@/lib/dates';
// The front address: the welcome page for a guest, the events list once
// signed in.
import { index as home } from '@/routes/events';

/**
 * The privacy notice, open to everyone. The texts are in
 * lang/{locale}/privacyNotice.json; this lists their order. The controller,
 * the address and the date come from config app.privacy.
 */
const props = defineProps<{
    controller: string;
    email: string;
    updated: string;
}>();

const { t } = useI18n();
const dates = useDates();

/** Each section: a heading, then paragraphs and/or a list, in this order. */
const sections: {
    key: string;
    paragraphs?: string[];
    items?: string[];
    after?: string[];
}[] = [
    { key: 'controller', paragraphs: ['who', 'contact'] },
    {
        key: 'stored',
        items: ['account', 'content', 'places', 'devices', 'reports', 'logs'],
    },
    { key: 'purposes', items: ['service', 'security', 'nothingElse'] },
    {
        key: 'access',
        items: ['users', 'moderators', 'administrators', 'alerts'],
    },
    {
        key: 'services',
        paragraphs: ['intro'],
        items: [
            'resend',
            'fcm',
            'webPush',
            'osm',
            'stun',
            'github',
            'fetching',
        ],
        after: ['transfers'],
    },
    {
        key: 'retention',
        items: ['where', 'account', 'backups', 'sessions', 'test'],
    },
    { key: 'cookies', paragraphs: ['cookies', 'storage'] },
    {
        key: 'rights',
        paragraphs: ['intro'],
        items: ['access', 'rectify', 'erase', 'object', 'complain'],
        after: ['contact'],
    },
    { key: 'changes', paragraphs: ['body'] },
];
</script>

<template>
    <Head :title="t('privacyNotice.title')" />

    <div class="min-h-dvh bg-canvas text-ink">
        <div
            class="mx-auto max-w-[44rem] px-4 pt-[calc(12px+env(safe-area-inset-top))] pb-[calc(48px+env(safe-area-inset-bottom))] sm:px-8"
        >
            <header class="flex items-center justify-between gap-3 py-2">
                <div class="flex min-w-0 items-end gap-2.5">
                    <Link
                        :href="home().url"
                        class="flex shrink-0 items-end gap-2.5"
                    >
                        <Mark class="h-14 w-auto" />
                        <span
                            class="font-display text-title-2 font-medium whitespace-nowrap"
                            >Manteion</span
                        >
                    </Link>
                    <TestTag class="mb-0.5" />
                </div>
                <LanguageSwitcher />
            </header>

            <main class="mt-8">
                <h1
                    class="font-display text-[2.25rem] leading-[1.1] font-medium tracking-[-0.01em] sm:text-[2.75rem]"
                >
                    {{ t('privacyNotice.title') }}
                </h1>
                <p class="mt-2 text-meta text-ink-muted">
                    {{
                        t('privacyNotice.updated', {
                            date: dates.fullDate(noonOf(props.updated)),
                        })
                    }}
                </p>
                <p class="mt-4 font-display text-reading text-ink-muted">
                    {{ t('privacyNotice.lede') }}
                </p>

                <section
                    v-for="section in sections"
                    :key="section.key"
                    class="mt-9"
                >
                    <h2 class="font-display text-title-3">
                        {{ t(`privacyNotice.${section.key}.heading`) }}
                    </h2>
                    <i18n-t
                        v-for="paragraph in section.paragraphs ?? []"
                        :key="paragraph"
                        :keypath="`privacyNotice.${section.key}.${paragraph}`"
                        tag="p"
                        scope="global"
                        class="mt-3 text-body"
                    >
                        <template #name>{{ props.controller }}</template>
                        <template #email>
                            <a
                                :href="`mailto:${props.email}`"
                                class="font-semibold underline underline-offset-2"
                                >{{ props.email }}</a
                            >
                        </template>
                    </i18n-t>
                    <ul
                        v-if="section.items"
                        class="mt-3 list-disc space-y-2 pl-5 text-body"
                    >
                        <i18n-t
                            v-for="item in section.items"
                            :key="item"
                            :keypath="`privacyNotice.${section.key}.${item}`"
                            tag="li"
                            scope="global"
                        >
                            <template #link>
                                <a
                                    href="https://www.datatilsynet.no"
                                    class="font-semibold underline underline-offset-2"
                                    >datatilsynet.no</a
                                >
                            </template>
                        </i18n-t>
                    </ul>
                    <i18n-t
                        v-for="paragraph in section.after ?? []"
                        :key="paragraph"
                        :keypath="`privacyNotice.${section.key}.${paragraph}`"
                        tag="p"
                        scope="global"
                        class="mt-3 text-body"
                    >
                        <template #email>
                            <a
                                :href="`mailto:${props.email}`"
                                class="font-semibold underline underline-offset-2"
                                >{{ props.email }}</a
                            >
                        </template>
                    </i18n-t>
                </section>
            </main>
        </div>
    </div>
</template>
