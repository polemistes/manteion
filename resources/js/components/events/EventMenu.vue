<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    CalendarPlus,
    Ellipsis,
    Eye,
    EyeOff,
    Flag,
    LayoutTemplate,
    Pencil,
    Search,
    Trash,
    UserPlus,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import IconButton from '@/components/ui/IconButton.vue';
import Menu from '@/components/ui/Menu.vue';
import MenuItem from '@/components/ui/MenuItem.vue';
import MenuSeparator from '@/components/ui/MenuSeparator.vue';
import { create as createEvent, edit as editEvent } from '@/routes/events';
import eventTemplate from '@/routes/events/template';

/**
 * The "⋯" menu of an event's page: edit, invite, keep the guests as a
 * group, start a new event from it or save it as a template (its hosts), make searchable, hide
 * the host's events (anyone else), report and delete, each only for those who may. The page shows it in three
 * places (the phone's top bar, over the cover on a phone, and beside Share
 * from 640), so the items live here once; `floating` draws the button for
 * sitting on a picture. Renders nothing when there is nothing to offer.
 */
const props = withDefaults(
    defineProps<{
        event: {
            id: number;
            visibility: 'private' | 'public' | 'searchable';
            is_owner: boolean;
            is_searchable_paid: boolean;
            can_invite: boolean;
            can_delete: boolean;
            can_report: boolean;
            /** How many guests a host could keep as a group of friends. */
            friend_guest_count: number;
            /** Whether the viewer hides the host's events; null for a host. */
            host_hidden: boolean | null;
            owner: { name: string };
            organizer: { name: string } | null;
        };
        floating?: boolean;
    }>(),
    { floating: false },
);

const emit = defineEmits<{
    invite: [];
    saveGuests: [];
    searchable: [];
    report: [];
    hideHost: [hide: boolean];
    delete: [];
}>();

const { t } = useI18n();
const page = usePage();

// Not while public events are open to everyone anyway (config/events.php).
const canMakeSearchable = computed(
    () =>
        !page.props.publicEventsOpenToAll &&
        props.event.is_owner &&
        props.event.visibility === 'public' &&
        !props.event.is_searchable_paid,
);

// The organizer it is for, else the person who made it.
const hostName = computed(
    () => props.event.organizer?.name ?? props.event.owner.name,
);

const hasItems = computed(
    () =>
        props.event.host_hidden !== null ||
        props.event.is_owner ||
        props.event.can_invite ||
        props.event.can_delete ||
        props.event.can_report,
);
</script>

<template>
    <Menu v-if="hasItems">
        <template #trigger>
            <IconButton
                :icon="Ellipsis"
                :label="t('events.show.more')"
                :variant="props.floating ? 'floating' : undefined"
            />
        </template>
        <MenuItem
            v-if="props.event.is_owner"
            :icon="Pencil"
            @select="router.visit(editEvent(props.event.id).url)"
            >{{ t('events.show.edit') }}</MenuItem
        >
        <MenuItem
            v-if="props.event.can_invite"
            :icon="UserPlus"
            @select="emit('invite')"
            >{{ t('events.show.invite') }}</MenuItem
        >
        <MenuItem
            v-if="props.event.is_owner && props.event.friend_guest_count > 0"
            :icon="Users"
            @select="emit('saveGuests')"
            >{{ t('events.show.saveGuests') }}</MenuItem
        >
        <template v-if="props.event.is_owner">
            <MenuItem
                :icon="CalendarPlus"
                @select="
                    router.visit(
                        createEvent({ query: { from: props.event.id } }).url,
                    )
                "
                >{{ t('events.show.newFromThis') }}</MenuItem
            >
            <MenuItem
                :icon="LayoutTemplate"
                @select="router.post(eventTemplate.store(props.event.id).url)"
                >{{ t('events.show.saveAsTemplate') }}</MenuItem
            >
        </template>
        <MenuItem
            v-if="canMakeSearchable"
            :icon="Search"
            @select="emit('searchable')"
            >{{ t('events.show.makeSearchable') }}</MenuItem
        >
        <MenuItem
            v-if="props.event.host_hidden !== null"
            :icon="props.event.host_hidden ? Eye : EyeOff"
            wrap
            @select="emit('hideHost', !props.event.host_hidden)"
            >{{
                props.event.host_hidden
                    ? t('events.show.showHost', { name: hostName })
                    : t('events.show.hideHost', { name: hostName })
            }}</MenuItem
        >
        <MenuItem
            v-if="props.event.can_report"
            :icon="Flag"
            @select="emit('report')"
            >{{ t('events.show.report') }}</MenuItem
        >
        <template v-if="props.event.can_delete">
            <MenuSeparator />
            <MenuItem :icon="Trash" danger @select="emit('delete')">{{
                t('events.show.delete')
            }}</MenuItem>
        </template>
    </Menu>
</template>
