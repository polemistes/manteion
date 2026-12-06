<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { MapPin } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useHideHost } from '@/components/events/hideHost';
import type { HiddenHost } from '@/components/events/hideHost';
import SettingsGroup from '@/components/settings/SettingsGroup.vue';
import SettingsLayout from '@/components/settings/SettingsLayout.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Button from '@/components/ui/Button.vue';
import ListRow from '@/components/ui/ListRow.vue';
import SwitchRow from '@/components/ui/SwitchRow.vue';
import { toastError } from '@/lib/toast';
import { all as eventsAll } from '@/routes/events';
import { preferences as savePreferences } from '@/routes/events/all';

interface EventListSettings {
    where: 'anywhere' | 'place' | 'near_me';
    place: { label: string; latitude: number; longitude: number } | null;
    within_km: number | null;
    tags: string[];
    forwards_in_list: boolean;
}

interface HiddenPerson {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
    all: boolean;
    categories: { slug: string; name: string }[];
}

interface HiddenOrganizer {
    id: number;
    name: string;
    handle: string;
    avatar_url: string | null;
}

/**
 * What the two event lists show: whether friends' forwards are in the
 * contacts list, the place the everyone list looks near, and whose events
 * the person hides (people wholly or some kinds, organizers). Each change
 * saves at once.
 */
const props = defineProps<{
    eventListSettings: EventListSettings;
    hiddenHosts: { people: HiddenPerson[]; organizers: HiddenOrganizer[] };
}>();

const { t, te } = useI18n();

const forwards = ref(props.eventListSettings.forwards_in_list);

watch(
    () => props.eventListSettings.forwards_in_list,
    (next) => (forwards.value = next),
);

function save(
    changes: { forwards_in_list?: boolean; where?: 'anywhere' },
    rollback: () => void,
): void {
    router.put(
        savePreferences().url,
        { ...changes },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['eventListSettings'],
            onError: () => {
                rollback();
                toastError(t('settings.saveFailed'));
            },
        },
    );
}

function setForwards(value: boolean): void {
    const previous = forwards.value;

    forwards.value = value;
    save({ forwards_in_list: value }, () => (forwards.value = previous));
}

const placeText = computed(() => {
    const settings = props.eventListSettings;

    if (settings.where === 'near_me') {
        return t('settings.events.place.nearMe');
    }

    if (settings.where === 'place' && settings.place) {
        return t('settings.events.place.saved', {
            place: settings.place.label,
            distance:
                settings.within_km === null
                    ? t('settings.events.place.anyDistance')
                    : t('settings.events.place.km', { n: settings.within_km }),
        });
    }

    return t('settings.events.place.none');
});

function clearPlace(): void {
    save({ where: 'anywhere' }, () => {});
}

const { setHidden } = useHideHost(['hiddenHosts']);

const hasHidden = computed(
    () =>
        props.hiddenHosts.people.length > 0 ||
        props.hiddenHosts.organizers.length > 0,
);

function personHidden(person: HiddenPerson): string {
    if (person.all) {
        return t('settings.events.hidden.all');
    }

    return t('settings.events.hidden.some', {
        categories: person.categories
            .map((category) =>
                te(`categories.${category.slug}`)
                    ? t(`categories.${category.slug}`)
                    : category.name,
            )
            .join(', '),
    });
}

function showAgain(host: HiddenHost, undoable: boolean): void {
    setHidden(host, false, undoable);
}
</script>

<template>
    <SettingsLayout
        section="events"
        :title="t('settings.sections.events')"
        :lede="t('settings.events.lede')"
    >
        <SettingsGroup :label="t('settings.events.contacts')">
            <SwitchRow
                :model-value="forwards"
                :title="t('settings.events.forwards.title')"
                :description="t('settings.events.forwards.description')"
                @update:model-value="setForwards"
            />
        </SettingsGroup>

        <SettingsGroup :label="t('settings.events.everyone')">
            <ListRow :title="t('settings.events.place.title')" :inset="74">
                <template #leading>
                    <span
                        class="grid size-11 shrink-0 place-items-center rounded-full bg-surface-2 text-ink-muted"
                        aria-hidden="true"
                    >
                        <MapPin :size="20" :stroke-width="1.9" />
                    </span>
                </template>
                <p class="mt-0.5 text-meta text-pretty text-ink-muted">
                    {{ placeText }}
                </p>
                <Link
                    v-if="props.eventListSettings.where === 'anywhere'"
                    :href="eventsAll().url"
                    class="relative mt-1.5 inline-block text-label font-semibold text-ink underline underline-offset-2 after:absolute after:-inset-x-1 after:-inset-y-2"
                >
                    {{ t('settings.events.place.choose') }}
                </Link>
                <template
                    v-if="props.eventListSettings.where !== 'anywhere'"
                    #trailing
                >
                    <Button
                        size="sm"
                        :aria-label="t('settings.events.place.clearLabel')"
                        @click="clearPlace"
                    >
                        {{ t('settings.events.place.clear') }}
                    </Button>
                </template>
            </ListRow>
        </SettingsGroup>

        <SettingsGroup :label="t('settings.events.hidden.label')">
            <p
                v-if="!hasHidden"
                class="px-4 py-3.5 text-meta text-pretty text-ink-muted"
            >
                {{ t('settings.events.hidden.none') }}
            </p>
            <ListRow
                v-for="person in props.hiddenHosts.people"
                :key="`person-${person.id}`"
                :title="person.name"
                :sub="personHidden(person)"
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
                <template #trailing>
                    <Button
                        size="sm"
                        :aria-label="
                            t('settings.events.hidden.showAgainLabel', {
                                name: person.name,
                            })
                        "
                        @click="
                            showAgain(
                                {
                                    kind: 'person',
                                    id: person.id,
                                    name: person.name,
                                },
                                person.all,
                            )
                        "
                    >
                        {{ t('settings.events.hidden.showAgain') }}
                    </Button>
                </template>
            </ListRow>
            <ListRow
                v-for="organizer in props.hiddenHosts.organizers"
                :key="`organizer-${organizer.id}`"
                :title="organizer.name"
                :sub="t('settings.events.hidden.organizer')"
                :inset="74"
            >
                <template #leading>
                    <Avatar
                        :name="organizer.name"
                        :src="organizer.avatar_url"
                        :size="44"
                        decorative
                    />
                </template>
                <template #trailing>
                    <Button
                        size="sm"
                        :aria-label="
                            t('settings.events.hidden.showAgainLabel', {
                                name: organizer.name,
                            })
                        "
                        @click="
                            showAgain(
                                {
                                    kind: 'organizer',
                                    id: organizer.id,
                                    name: organizer.name,
                                },
                                true,
                            )
                        "
                    >
                        {{ t('settings.events.hidden.showAgain') }}
                    </Button>
                </template>
            </ListRow>
        </SettingsGroup>
    </SettingsLayout>
</template>
