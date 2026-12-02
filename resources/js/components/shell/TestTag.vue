<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import workInProgressUrl from '@/../images/work-in-progress.png';
import AppDialog from '@/components/ui/AppDialog.vue';
import Button from '@/components/ui/Button.vue';
import FlaticonCredit from './FlaticonCredit.vue';
import { openProblemReport } from './problemReportState';

/**
 * The road-works sign that says Manteion is in alpha testing: beside the
 * name, and in every phone top bar, so it is on screen at all times. Pressing
 * it explains what that means. Never dismissible, unlike the alpha notice:
 * the site looks finished, and it is not. `floating` sits on a picture like
 * the floating buttons beside it. A button, so never put it inside a link.
 *
 * The sign is Umeicon's free "Work in progress" icon from Flaticon (the
 * owner's choice, 2026-12-02; not drawn by us). Its licence asks for a
 * credit, FlaticonCredit: in the dialog here and on the Android app page.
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
                class="relative inline-grid shrink-0 place-items-center"
                :class="
                    props.floating
                        ? 'size-11 rounded-full bg-surface/92 shadow-sm'
                        : 'size-7 after:absolute after:-inset-2'
                "
                :aria-label="t('ui.alphaInfo')"
                :title="t('ui.alphaInfo')"
                v-bind="$attrs"
            >
                <img
                    :src="workInProgressUrl"
                    alt=""
                    class="pointer-events-none select-none"
                    :class="props.floating ? 'size-[26px]' : 'size-7'"
                    draggable="false"
                />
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
            <FlaticonCredit class="mt-4" />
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
