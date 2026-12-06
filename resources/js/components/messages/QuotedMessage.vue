<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { MessageQuote } from '@/types';

/**
 * The message an answer answers, in small: who wrote it, the start of its
 * text (or "Photo"), and its first picture. Inside a bubble it sits over
 * the answer; over the composer (`replying`) it says who is being answered.
 * The background and the corners are the parent's to give.
 */
const props = withDefaults(
    defineProps<{ quote: MessageQuote; replying?: boolean }>(),
    { replying: false },
);

const { t } = useI18n();
const page = usePage();

const mine = computed(() => props.quote.sender.id === page.props.auth.user.id);

const heading = computed(() => {
    if (props.replying) {
        return mine.value
            ? t('messages.show.replyingToYourself')
            : t('messages.show.replyingTo', { name: props.quote.sender.name });
    }

    return mine.value ? t('messages.show.quoteYou') : props.quote.sender.name;
});

const text = computed(() => {
    if (props.quote.is_deleted) {
        return props.quote.body || t('messages.show.deleted');
    }

    return (
        props.quote.body ||
        t('messages.show.quotePhotos', Math.max(1, props.quote.picture_count))
    );
});
</script>

<template>
    <div
        class="flex min-w-0 items-center gap-2 border-l-2 border-ink-muted py-1.5 pr-1.5 pl-2.5 text-left"
    >
        <div class="min-w-0 flex-1">
            <p class="truncate text-caption font-semibold text-ink">
                {{ heading }}
            </p>
            <p
                class="line-clamp-2 text-meta [overflow-wrap:anywhere] text-ink-muted"
                :class="props.quote.is_deleted ? 'italic' : ''"
            >
                {{ text }}
            </p>
        </div>
        <img
            v-if="props.quote.thumb_url"
            :src="props.quote.thumb_url"
            alt=""
            class="size-9 shrink-0 rounded-sm object-cover"
        />
    </div>
</template>
