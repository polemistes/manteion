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
 * back. An answer friends may see forwards it already: then it shows
 * pressed, and pressing it asks who may see the answer instead (`answer`),
 * since hiding the answer is what stops that forward.
 */
const props = withDefaults(
    defineProps<{
        eventId: number;
        byButton: boolean;
        byAnswer: boolean;
        /** In the phone's answer bar: the icon alone, with a spoken label. */
        iconOnly?: boolean;
    }>(),
    { iconOnly: false },
);

const emit = defineEmits<{ answer: [] }>();

const { t } = useI18n();

const byButton = ref(props.byButton);

watch(
    () => props.byButton,
    (value) => {
        byButton.value = value;
    },
);

const pressed = computed(() => byButton.value || props.byAnswer);
const label = computed(() =>
    pressed.value ? t('events.forward.forwarded') : t('events.forward.forward'),
);

function send(on: boolean, tell: boolean): void {
    byButton.value = on;

    const options = {
        preserveScroll: true,
        preserveState: true,
        only: ['forward'],
        onSuccess: () => {
            if (on && tell) {
                toast({
                    title: t('events.forward.done'),
                    description: t('events.forward.hint'),
                    icon: Forward,
                });
            }
        },
        onError: () => {
            byButton.value = !on;
            toastError(t('settings.saveFailed'));
        },
    };

    if (on) {
        router.put(forwardEvent(props.eventId).url, {}, options);
    } else {
        router.delete(unforwardEvent(props.eventId).url, options);
    }
}

function press(): void {
    if (props.byAnswer) {
        // A press means "stop forwarding": the button's own forward goes at
        // once, the answer's through who may see it.
        if (byButton.value) {
            send(false, false);
        }

        emit('answer');

        return;
    }

    send(!byButton.value, true);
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
