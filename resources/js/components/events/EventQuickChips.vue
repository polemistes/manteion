<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import FilterChip from '@/components/ui/FilterChip.vue';

/**
 * The viewer's own events: Invitations, Going, Hosting. One is pressed at
 * a time; pressing the pressed one again lets go (the page decides that).
 */
const props = defineProps<{
    mine: string;
    invitations: number;
}>();

const emit = defineEmits<{ pick: [value: string] }>();

const { t } = useI18n();
</script>

<template>
    <div
        class="flex flex-wrap gap-2"
        role="group"
        :aria-label="t('events.index.quick')"
    >
        <FilterChip
            :pressed="props.mine === 'invited'"
            :badge="props.invitations"
            @update:pressed="emit('pick', 'invited')"
        >
            {{ t('events.index.invitations') }}
        </FilterChip>
        <FilterChip
            :pressed="props.mine === 'going'"
            @update:pressed="emit('pick', 'going')"
        >
            {{ t('events.index.going') }}
        </FilterChip>
        <FilterChip
            :pressed="props.mine === 'hosting'"
            @update:pressed="emit('pick', 'hosting')"
        >
            {{ t('events.index.hosting') }}
        </FilterChip>
    </div>
</template>
