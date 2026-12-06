<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import AlphaNotice from '@/components/shell/AlphaNotice.vue';
import TestTag from '@/components/shell/TestTag.vue';
import Mark from '@/components/ui/Mark.vue';
import Toaster from '@/components/ui/Toaster.vue';
import { privacyNotice } from '@/routes';
// The front address: the welcome page for a guest, the events list once
// signed in.
import { index as home } from '@/routes/events';

/** Sign-in, registration and password pages: one calm card on paper. */
const { t } = useI18n();
const page = usePage();
</script>

<template>
    <div
        class="flex min-h-dvh flex-col items-center bg-canvas px-4 pt-[calc(24px+env(safe-area-inset-top))] pb-[calc(32px+env(safe-area-inset-bottom))] text-ink sm:justify-center sm:py-12"
    >
        <div class="flex w-full max-w-[400px] flex-col gap-5">
            <div class="flex items-center justify-between gap-3">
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
                <!-- The column is 400px wide: the full language names
                     and the name with its tag do not fit side by side. -->
                <LanguageSwitcher compact />
            </div>

            <!-- Registration says it in the form, where it cannot be hidden. -->
            <AlphaNotice v-if="page.component !== 'auth/Register'" />

            <div class="rounded-xl border border-line bg-surface p-5 sm:p-7">
                <slot />
            </div>

            <Link
                :href="privacyNotice().url"
                class="self-center text-meta text-ink-muted underline underline-offset-4"
                >{{ t('privacyNotice.link') }}</Link
            >
        </div>
        <Toaster />
    </div>
</template>
