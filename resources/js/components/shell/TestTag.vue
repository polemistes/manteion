<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppDialog from '@/components/ui/AppDialog.vue';
import Button from '@/components/ui/Button.vue';
import { openProblemReport } from './problemReportState';

/**
 * The road-works sign that says Manteion is in alpha testing: beside the
 * name, and in every phone top bar, so it is on screen at all times. Pressing
 * it explains what that means. Never dismissible, unlike the alpha notice:
 * the site looks finished, and it is not. Outlined in ink, not terracotta
 * (that means "you" or "now"); `floating` sits on a picture like the
 * floating buttons beside it. A button, so never put it inside a link.
 */
defineOptions({ inheritAttrs: false });

const props = withDefaults(defineProps<{ floating?: boolean }>(), {
    floating: false,
});

const { t } = useI18n();
const page = usePage();
const open = ref(false);

function reportProblem(): void {
    open.value = false;
    openProblemReport();
}
</script>

<template>
    <AppDialog v-model:open="open" :title="t('welcome.testTitle')">
        <template #trigger>
            <button
                type="button"
                class="relative inline-grid shrink-0 place-items-center transition-colors duration-120"
                :class="
                    props.floating
                        ? 'size-11 rounded-full bg-surface/92 text-ink shadow-sm'
                        : 'size-7 rounded-full text-ink-muted after:absolute after:-inset-2 hover:text-ink'
                "
                :aria-label="t('ui.alphaInfo')"
                :title="t('ui.alphaInfo')"
                v-bind="$attrs"
            >
                <!-- The road-works sign: a worker digging beside a heap,
                     in a warning triangle, drawn like the Lucide icons. -->
                <svg
                    :width="props.floating ? 22 : 24"
                    :height="props.floating ? 22 : 24"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.75"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path
                        d="M21.73 18l-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3z"
                    />
                    <circle
                        cx="10.1"
                        cy="9.4"
                        r="1.25"
                        fill="currentColor"
                        stroke="none"
                    />
                    <path
                        d="M9.5 11.2 8 14.8l-1.1 3.3M8 14.8l1.8 1.3-.2 2M9.3 11.9l2.7 1.6M11 12.2l3.4 5"
                        stroke-width="1.6"
                    />
                    <path
                        d="M13.6 18.6c.7-2 3.1-2.6 4.6 0z"
                        fill="currentColor"
                        stroke-width="1"
                    />
                </svg>
            </button>
        </template>

        <div class="text-body text-ink-muted">
            <p>{{ t('welcome.testIntro') }}</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                <li>{{ t('welcome.testOffline') }}</li>
                <li>{{ t('welcome.testData') }}</li>
                <li>{{ t('welcome.testBreaks') }}</li>
            </ul>
            <p class="mt-2">{{ t('welcome.testOutro') }}</p>
        </div>

        <template #actions>
            <Button variant="primary" @click="open = false">
                {{ t('ui.close') }}
            </Button>
            <Button v-if="page.props.auth.user" @click="reportProblem">
                {{ t('problemReport.menu') }}
            </Button>
        </template>
    </AppDialog>
</template>
