<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Forward } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { toast, toastError } from '@/lib/toast';
import {
    destroy as unforwardEvent,
    store as forwardEvent,
} from '@/routes/events/forward';

/**
 * Forward / Forwarded beside the answer: forwards an open event to the
 * viewer's friends, who find it under "Forwarded by friends", and takes it
 * back. An answer friends may see forwards it already, so it shows pressed
 * then too (`forwarded` is the page's sum of both); pressing it off stops
 * the forward and leaves the answer as it is (`answered` only words the
 * toast).
 */
const props = withDefaults(
    defineProps<{
        eventId: number;
        forwarded: boolean;
        answered?: boolean;
        /** In the phone's answer bar: the icon alone, with a spoken label. */
        iconOnly?: boolean;
    }>(),
    { answered: false, iconOnly: false },
);

const { t } = useI18n();

const pressed = ref(props.forwarded);

watch(
    () => props.forwarded,
    (value) => {
        pressed.value = value;
    },
);

const label = computed(() =>
    pressed.value ? t('events.forward.forwarded') : t('events.forward.forward'),
);

function press(): void {
    const on = !pressed.value;

    pressed.value = on;

    const options = {
        preserveScroll: true,
        preserveState: true,
        only: ['forward'],
        onSuccess: () => {
            toast(
                on
                    ? {
                          title: t('events.forward.done'),
                          description: t('events.forward.hint'),
                          icon: Forward,
                      }
                    : {
                          title: t('events.forward.undone'),
                          description: props.answered
                              ? t('events.forward.undoneAnswerStays')
                              : undefined,
                          icon: Forward,
                      },
            );
        },
        onError: () => {
            pressed.value = !on;
            toastError(t('settings.saveFailed'));
        },
    };

    if (on) {
        router.put(forwardEvent(props.eventId).url, {}, options);
    } else {
        router.delete(unforwardEvent(props.eventId).url, options);
    }
}
</script>

<template>
    <button
        type="button"
        class="inline-flex h-11 shrink-0 items-center justify-center gap-1.5 rounded-full text-label font-semibold ring-1 transition-[background-color,color,box-shadow] duration-200 ring-inset active:scale-[.98]"
        :class="[
            props.iconOnly ? 'w-11' : 'px-4',
            pressed
                ? 'bg-ink text-on-ink ring-ink'
                : 'bg-surface text-ink ring-line-strong hover:bg-surface-2',
        ]"
        :aria-pressed="pressed"
        :aria-label="props.iconOnly ? t('events.forward.forward') : undefined"
        :title="t('events.forward.hint')"
        @click="press"
    >
        <Forward :size="16" :stroke-width="2" aria-hidden="true" />
        <span v-if="!props.iconOnly">{{ label }}</span>
    </button>
</template>
