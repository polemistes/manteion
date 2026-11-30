<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Send } from '@lucide/vue';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppDialog from '@/components/ui/AppDialog.vue';
import Button from '@/components/ui/Button.vue';
import TextArea from '@/components/ui/TextArea.vue';
import { toast, toastError } from '@/lib/toast';
import { store } from '@/routes/problem-reports';
import { problemReportOpen as open } from './problemReportState';

/**
 * "Report a problem": a tester tells staff what went wrong. The page they
 * were on goes with it; the server adds a short device label. Staff read it
 * on the moderation page.
 */
const { t } = useI18n();

const body = ref('');
const error = ref<string | undefined>(undefined);
const sending = ref(false);

// Unsent words stay for the next opening; an old error does not.
watch(open, (isOpen) => {
    if (isOpen) {
        error.value = undefined;
    }
});

function send(): void {
    if (body.value.trim() === '') {
        error.value = t('problemReport.empty');

        return;
    }

    sending.value = true;
    router.post(
        store().url,
        { body: body.value.trim(), page_url: window.location.href },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                open.value = false;
                body.value = '';
                toast({ title: t('problemReport.sent') });
            },
            onError: (errors) => {
                if (errors.body) {
                    error.value = errors.body;
                } else {
                    toastError(t('ui.somethingWentWrong'));
                }
            },
            onFinish: () => {
                sending.value = false;
            },
        },
    );
}
</script>

<template>
    <AppDialog
        v-model:open="open"
        :title="t('problemReport.title')"
        :description="t('problemReport.description')"
    >
        <form id="problem-report" @submit.prevent="send">
            <TextArea
                v-model="body"
                :label="t('problemReport.label')"
                :placeholder="t('problemReport.placeholder')"
                :error="error"
            />
        </form>
        <template #actions>
            <Button
                type="submit"
                form="problem-report"
                variant="primary"
                :icon="Send"
                :disabled="sending"
            >
                {{ t('problemReport.send') }}
            </Button>
            <Button variant="ghost" @click="open = false">
                {{ t('ui.cancel') }}
            </Button>
        </template>
    </AppDialog>
</template>
