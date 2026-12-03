<script setup lang="ts">
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppDialog from '@/components/ui/AppDialog.vue';
import { toastError } from '@/lib/toast';
import { requestJson } from '@/realtime';
import { forwarders as eventForwarders } from '@/routes/events';
import PeopleRows from './PeopleRows.vue';
import type { ListedPerson } from './PeopleRows.vue';

/**
 * The friends who forwarded an event, which a card's "Forwarded by 3 of
 * your friends" opens: fetched when it opens (GET events/{event}/forwarders),
 * names only, never how or what they answered. Mounted by the card the
 * first time it is asked for, like the guest list.
 */
const props = defineProps<{
    eventId: number;
}>();

const open = defineModel<boolean>('open', { default: false });

const { t } = useI18n();

const people = ref<ListedPerson[] | null>(null);

async function load(): Promise<void> {
    people.value = null;

    try {
        const list = await requestJson<{ people: ListedPerson[] }>(
            eventForwarders(props.eventId),
        );
        people.value = list?.people ?? [];
    } catch {
        open.value = false;
        toastError(t('ui.somethingWentWrong'));
    }
}

watch(
    open,
    (isOpen) => {
        if (isOpen) {
            void load();
        }
    },
    { immediate: true },
);
</script>

<template>
    <AppDialog
        v-model:open="open"
        :title="t('events.forward.dialogTitle')"
        :description="t('events.forward.dialogHint')"
    >
        <PeopleRows :people="people" :empty="t('events.forward.dialogEmpty')" />
    </AppDialog>
</template>
