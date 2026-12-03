<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import Avatar from '@/components/ui/Avatar.vue';
import ListRow from '@/components/ui/ListRow.vue';
import Skeleton from '@/components/ui/Skeleton.vue';
import Tag from '@/components/ui/Tag.vue';
import { show as usersShow } from '@/routes/users';

export interface ListedPerson {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
}

/**
 * People as a card of rows, each a link to their profile: the guest list
 * (event page and cards) and who forwarded an event. `people` null means
 * still loading (pulsing rows); `more` ends the list with a plain "and 3
 * more" for those the viewer may not see, unexplained.
 */
const props = withDefaults(
    defineProps<{
        people: ListedPerson[] | null;
        hostId?: number | null;
        more?: number;
        empty?: string;
    }>(),
    { hostId: null, more: 0, empty: undefined },
);

const { t } = useI18n();
</script>

<template>
    <div class="overflow-hidden rounded-lg border border-line">
        <template v-if="props.people === null">
            <div
                v-for="row in 3"
                :key="row"
                class="flex min-h-15 items-center gap-3.5 px-4 py-3"
            >
                <Skeleton class="size-11 shrink-0 rounded-full" />
                <div class="min-w-0 flex-1">
                    <Skeleton class="h-4 w-2/5 rounded-xs" />
                    <Skeleton class="mt-2 h-3 w-1/4 rounded-xs" />
                </div>
            </div>
        </template>
        <template v-else>
            <ListRow
                v-for="person in props.people"
                :key="person.id"
                :as="Link"
                :href="usersShow(person.id).url"
                interactive
                :title="person.name"
                :sub="`@${person.username}`"
                :inset="74"
            >
                <template #leading>
                    <Avatar
                        :name="person.name"
                        :src="person.avatar_url"
                        :size="44"
                        decorative
                    />
                </template>
                <template v-if="person.id === props.hostId" #trailing>
                    <Tag tone="host">{{ t('events.show.hostTag') }}</Tag>
                </template>
            </ListRow>
            <p
                v-if="props.more > 0"
                class="px-4 py-3.5 text-ink-muted"
                :class="props.people.length ? 'border-t border-line' : ''"
            >
                {{
                    props.people.length
                        ? t('events.show.andMore', { n: props.more })
                        : t('events.show.moreHidden', props.more)
                }}
            </p>
            <p
                v-else-if="!props.people.length"
                class="px-4 py-6 text-center text-ink-muted"
            >
                {{ props.empty ?? t('events.show.noOne') }}
            </p>
        </template>
    </div>
</template>
