<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppDialog from '@/components/ui/AppDialog.vue';
import SegmentedControl from '@/components/ui/SegmentedControl.vue';
import { toastError } from '@/lib/toast';
import { requestJson } from '@/realtime';
import { guests as eventGuests } from '@/routes/events';
import PeopleRows from './PeopleRows.vue';
import type { ListedPerson } from './PeopleRows.vue';

type Tab = 'going' | 'maybe';

interface GuestList {
    host_id: number;
    going: { people: ListedPerson[]; more: number };
    maybe: { people: ListedPerson[]; more: number };
}

/**
 * The guest list a card opens: Going and Maybe, fetched when it opens
 * (GET events/{event}/guests), with the same people the event page would
 * show and a plain "and 3 more" for the rest. The card mounts it only once
 * it is first asked for, so a page of cards holds no dialogs.
 */
const props = defineProps<{
    eventId: number;
    tab: Tab;
    goingCount: number;
    maybeCount: number;
}>();

const open = defineModel<boolean>('open', { default: false });

const { t } = useI18n();

const current = ref<Tab>(props.tab);
const list = ref<GuestList | null>(null);

async function load(): Promise<void> {
    list.value = null;

    try {
        list.value = await requestJson<GuestList>(eventGuests(props.eventId));
    } catch {
        open.value = false;
        toastError(t('ui.somethingWentWrong'));
    }
}

watch(
    open,
    (isOpen) => {
        if (isOpen) {
            current.value = props.tab;
            void load();
        }
    },
    { immediate: true },
);

const segments = computed(() => [
    {
        value: 'going',
        label: t('events.show.going'),
        count: list.value
            ? list.value.going.people.length + list.value.going.more
            : props.goingCount,
    },
    {
        value: 'maybe',
        label: t('events.show.maybe'),
        count: list.value
            ? list.value.maybe.people.length + list.value.maybe.more
            : props.maybeCount,
    },
]);
</script>

<template>
    <AppDialog
        v-model:open="open"
        :title="t('events.show.guestList')"
        size="lg"
    >
        <SegmentedControl
            v-model="current"
            :segments="segments"
            :label="t('events.show.guestList')"
            class="mb-4"
        />
        <PeopleRows
            :people="list ? list[current].people : null"
            :host-id="list?.host_id ?? null"
            :more="list ? list[current].more : 0"
        />
    </AppDialog>
</template>
