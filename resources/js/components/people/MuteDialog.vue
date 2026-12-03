<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppDialog from '@/components/ui/AppDialog.vue';
import Button from '@/components/ui/Button.vue';
import FilterChip from '@/components/ui/FilterChip.vue';
import SwitchRow from '@/components/ui/SwitchRow.vue';
import type { CategoryOption, TagOption } from '@/events';
import {
    isCategoryPicked,
    toggleCategory,
    toggleSubcategory,
} from '@/lib/categories';
import type { CategoryKeys } from '@/lib/categories';
import { toastError } from '@/lib/toast';
import {
    destroy as unmuteLeaflets,
    store as muteLeaflets,
} from '@/routes/contacts/leaflet-mute';
import { update as updateTagPreferences } from '@/routes/contacts/tag-preferences';
import type { Person } from './people';

/**
 * What of someone's stays out of your feeds. Events: all of them, or some
 * kinds; a main category hides everything under it, picking some of its
 * subcategories narrows it to those, and invitations always show. Flyers:
 * all or none. Each change saves at once; the person is never told.
 */
const props = withDefaults(
    defineProps<{
        person: Person | null;
        categories: CategoryOption[];
        tagIds: number[];
        muteAll: boolean;
        leafletsMuted: boolean;
        /** The page props that show what is muted, reloaded after each save. */
        reload?: string[];
    }>(),
    { reload: () => ['friends', 'following'] },
);

const open = defineModel<boolean>('open', { default: false });

const { t, te } = useI18n();

const muted = ref<number[]>([...props.tagIds]);
const all = ref(props.muteAll);
const leaflets = ref(props.leafletsMuted);

watch(open, (isOpen) => {
    if (isOpen) {
        muted.value = [...props.tagIds];
        all.value = props.muteAll;
        leaflets.value = props.leafletsMuted;
    }
});

function label(tag: TagOption): string {
    const key = `categories.${tag.slug}`;

    return te(key) ? t(key) : tag.name;
}

function save(): void {
    if (!props.person) {
        return;
    }

    router.put(
        updateTagPreferences(props.person.id).url,
        { tag_ids: muted.value, mute_all: all.value },
        {
            preserveScroll: true,
            preserveState: true,
            only: props.reload,
            onError: () => toastError(t('settings.saveFailed')),
        },
    );
}

function setLeaflets(on: boolean): void {
    if (!props.person) {
        return;
    }

    leaflets.value = on;

    const options = {
        preserveScroll: true,
        preserveState: true,
        only: props.reload,
        onError: () => toastError(t('settings.saveFailed')),
    };

    if (on) {
        router.put(muteLeaflets(props.person.id).url, {}, options);
    } else {
        router.delete(unmuteLeaflets(props.person.id).url, options);
    }
}

function setAll(on: boolean): void {
    all.value = on;
    muted.value = [];
    save();
}

function keys(category: CategoryOption): CategoryKeys<number> {
    return {
        key: category.id,
        children: category.children.map((child) => child.id),
    };
}

function isMuted(category: CategoryOption): boolean {
    return isCategoryPicked(muted.value, keys(category));
}

function setCategory(category: CategoryOption, on: boolean): void {
    muted.value = toggleCategory(muted.value, keys(category), on);
    save();
}

function setChild(
    category: CategoryOption,
    child: TagOption,
    on: boolean,
): void {
    muted.value = toggleSubcategory(muted.value, keys(category), child.id, on);
    save();
}

const mutedCategories = computed(() => props.categories.filter(isMuted));
</script>

<template>
    <AppDialog
        v-model:open="open"
        :title="t('people.mute.title', { name: props.person?.name ?? '' })"
        :description="
            t('people.mute.description', { name: props.person?.name ?? '' })
        "
        size="lg"
    >
        <h3 class="mb-2.5 text-label font-semibold text-ink">
            {{ t('people.mute.events') }}
        </h3>
        <div
            class="-mx-4 overflow-hidden border-y border-line sm:mx-0 sm:rounded-lg sm:border"
        >
            <SwitchRow
                :model-value="all"
                :title="
                    t('people.mute.all', { name: props.person?.name ?? '' })
                "
                :description="t('people.mute.allHint')"
                @update:model-value="setAll"
            />
        </div>

        <section v-if="!all" class="mt-5">
            <h3 class="mb-2.5 text-label font-semibold text-ink">
                {{ t('people.mute.someKinds') }}
            </h3>
            <div class="flex flex-wrap gap-2">
                <FilterChip
                    v-for="category in props.categories"
                    :key="category.id"
                    small
                    :pressed="isMuted(category)"
                    @update:pressed="setCategory(category, $event)"
                >
                    {{ label(category) }}
                </FilterChip>
            </div>

            <div
                v-for="category in mutedCategories"
                v-show="category.children.length"
                :key="category.id"
                class="mt-3 rounded-md bg-surface-2 px-3.5 py-3"
            >
                <p class="mb-2 text-meta font-semibold text-ink-muted">
                    {{
                        t('people.mute.onlySome', { category: label(category) })
                    }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <FilterChip
                        v-for="child in category.children"
                        :key="child.id"
                        small
                        :pressed="muted.includes(child.id)"
                        @update:pressed="setChild(category, child, $event)"
                    >
                        {{ label(child) }}
                    </FilterChip>
                </div>
            </div>
        </section>

        <section class="mt-6">
            <h3 class="mb-2.5 text-label font-semibold text-ink">
                {{ t('people.mute.leaflets') }}
            </h3>
            <div
                class="-mx-4 overflow-hidden border-y border-line sm:mx-0 sm:rounded-lg sm:border"
            >
                <SwitchRow
                    :model-value="leaflets"
                    :title="
                        t('people.mute.leafletsAll', {
                            name: props.person?.name ?? '',
                        })
                    "
                    :description="t('people.mute.leafletsHint')"
                    @update:model-value="setLeaflets"
                />
            </div>
        </section>

        <template #actions>
            <Button variant="primary" @click="open = false">
                {{ t('people.done') }}
            </Button>
        </template>
    </AppDialog>
</template>
