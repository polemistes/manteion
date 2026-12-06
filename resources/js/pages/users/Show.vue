<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BellOff,
    Check,
    ChevronDown,
    Ellipsis,
    MessageCircle,
    Pencil,
    UserCheck,
    UserMinus,
    UserPlus,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import MuteDialog from '@/components/people/MuteDialog.vue';
import { messagePerson, muteSummary } from '@/components/people/people';
import PageContainer from '@/components/shell/PageContainer.vue';
import PageHeader from '@/components/shell/PageHeader.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Button from '@/components/ui/Button.vue';
import DateBadge from '@/components/ui/DateBadge.vue';
import Menu from '@/components/ui/Menu.vue';
import MenuItem from '@/components/ui/MenuItem.vue';
import MenuSeparator from '@/components/ui/MenuSeparator.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import Tag from '@/components/ui/Tag.vue';
import { confirmAction } from '@/composables/useConfirm';
import type {
    AttendanceStatus,
    CategoryOption,
    EventCover,
    OrganizerSummary,
    TagOption,
} from '@/events';
import { useDates } from '@/lib/dates';
import { toast, toastError } from '@/lib/toast';
import { index as contactsIndex } from '@/routes/contacts';
import { show as eventsShow } from '@/routes/events';
import {
    destroy as destroyFollow,
    store as storeFollow,
} from '@/routes/follows';
import {
    destroy as destroyFriendship,
    store as storeFriendship,
    update as answerFriendship,
} from '@/routes/friendships';
import { show as organizersShow } from '@/routes/organizers';
import { account } from '@/routes/settings';
import { show as usersShow } from '@/routes/users';

/**
 * Someone's profile: who they are, how you know each other (and changing
 * that), their friends when they show them, the organizers they speak for,
 * and last what they host and (for a friend) forward that you may see.
 */
interface ProfileEvent {
    id: number;
    name: string;
    starts_at: string;
    ends_at: string | null;
    local_timezone: string | null;
    place: string | null;
    city: string | null;
    cover: EventCover | null;
    my_status: AttendanceStatus | null;
}

const props = defineProps<{
    profile: {
        id: number;
        name: string;
        username: string;
        bio: string | null;
        avatar_url: string | null;
    };
    is_self: boolean;
    friend_status: 'none' | 'request_sent' | 'request_received' | 'friends';
    friendship_id: number | null;
    follow_status: 'none' | 'pending' | 'following';
    follow_id: number | null;
    /** What the viewer mutes of this person's; null on their own profile. */
    mute: { all: boolean; tag_ids: number[]; leaflets: boolean } | null;
    categories: CategoryOption[];
    friends: {
        id: number;
        name: string;
        username: string;
        avatar_url: string | null;
    }[];
    mutual_count: number | null;
    /** The organizers they speak for and chose to be listed on. */
    organizers: OrganizerSummary[];
    /** What they host, coming up, also as a spokesperson (organizer). */
    events: (ProfileEvent & { organizer: string | null })[];
    /** What they forward, coming up: a friend's only. */
    forwarded: (ProfileEvent & { host: string; hosted_by_viewer: boolean })[];
}>();

const { t, te } = useI18n();
const dates = useDates();

const busy = ref(false);

function visit(done: string) {
    busy.value = true;

    return {
        preserveScroll: true,
        onSuccess: () => toast({ title: done, icon: Check }),
        onError: () => toastError(t('settings.saveFailed')),
        onFinish: () => {
            busy.value = false;
        },
    };
}

const name = computed(() => props.profile.name);

function addFriend(): void {
    router.post(
        storeFriendship().url,
        { user_id: props.profile.id },
        visit(t('people.find.requestSent', { name: name.value })),
    );
}

function cancelFriendRequest(): void {
    if (props.friendship_id) {
        router.delete(
            destroyFriendship(props.friendship_id).url,
            visit(t('people.find.requestCancelled')),
        );
    }
}

function answer(accept: boolean): void {
    if (props.friendship_id) {
        router.patch(
            answerFriendship(props.friendship_id).url,
            { action: accept ? 'accept' : 'decline' },
            visit(
                accept
                    ? t('notifications.savedAccepted', { name: name.value })
                    : t('notifications.savedDeclined'),
            ),
        );
    }
}

async function unfriend(): Promise<void> {
    const confirmed = await confirmAction({
        title: t('people.confirm.unfriendTitle', { name: name.value }),
        message: t('people.confirm.unfriendBody', { name: name.value }),
        confirmLabel: t('people.menu.unfriend'),
    });

    if (confirmed && props.friendship_id) {
        router.delete(
            destroyFriendship(props.friendship_id).url,
            visit(t('people.profile.unfriended', { name: name.value })),
        );
    }
}

function follow(): void {
    router.post(
        storeFollow().url,
        { user_id: props.profile.id },
        visit(t('people.find.followed', { name: name.value })),
    );
}

async function stopFollowing(): Promise<void> {
    if (!props.follow_id) {
        return;
    }

    if (props.follow_status === 'following') {
        const confirmed = await confirmAction({
            title: t('people.confirm.unfollowTitle', { name: name.value }),
            message: t('people.confirm.unfollowBody', { name: name.value }),
            confirmLabel: t('people.menu.unfollow'),
        });

        if (!confirmed) {
            return;
        }
    }

    router.delete(
        destroyFollow(props.follow_id).url,
        visit(
            props.follow_status === 'pending'
                ? t('people.find.requestCancelled')
                : t('people.find.unfollowed', { name: name.value }),
        ),
    );
}

// Muting keeps some or all of someone's events out of your lists: a
// friend's, which reach you without a follow, or anyone else's. They are
// not told.
const muteOpen = ref(false);

const mutedHint = computed((): string | undefined => {
    if (!props.mute) {
        return undefined;
    }

    const tags = new Map<number, TagOption>();

    for (const category of props.categories) {
        tags.set(category.id, category);
        category.children.forEach((child) => tags.set(child.id, child));
    }

    const categoryNames = props.mute.tag_ids
        .map((id) => tags.get(id))
        .filter((tag): tag is TagOption => tag !== undefined)
        .map((tag) =>
            te(`categories.${tag.slug}`)
                ? t(`categories.${tag.slug}`)
                : tag.name,
        );

    return (
        muteSummary(t, {
            all: props.mute.all,
            leaflets: props.mute.leaflets,
            categoryNames,
        }) ?? undefined
    );
});

const SHOWN_FRIENDS = 12;
const allFriends = ref(false);
const shownFriends = computed(() =>
    allFriends.value ? props.friends : props.friends.slice(0, SHOWN_FRIENDS),
);

const eventSections = computed(() =>
    [
        {
            key: 'hosted',
            title: t('people.profile.hostedEvents'),
            events: props.events.map((event) => ({
                ...event,
                note: event.organizer
                    ? t('people.profile.asOrganizer', {
                          name: event.organizer,
                      })
                    : null,
            })),
        },
        {
            key: 'forwarded',
            title: t('people.profile.forwardedEvents'),
            events: props.forwarded.map((event) => ({
                ...event,
                note: event.hosted_by_viewer
                    ? t('people.profile.hostedByYou')
                    : t('people.profile.hostedBy', { name: event.host }),
            })),
        },
    ].filter((section) => section.events.length),
);

function eventStatus(status: AttendanceStatus | null): string | null {
    if (status === 'attending') {
        return t('events.rsvp.going');
    }

    if (status === 'interested') {
        return t('events.rsvp.maybe');
    }

    return status === 'no_response' ? t('events.calendar.invited') : null;
}
</script>

<template>
    <PageHeader
        :title="props.profile.name"
        :back="contactsIndex().url"
        :back-label="t('people.title')"
        header-hidden
    />

    <PageContainer class="pt-6 pb-16 sm:pt-7">
        <Link
            :href="contactsIndex().url"
            class="mb-5 -ml-3 hidden h-9 items-center gap-1.5 rounded-full px-3 text-label font-semibold text-ink-muted hover:bg-surface-2 hover:text-ink sm:inline-flex"
        >
            <ArrowLeft :size="16" :stroke-width="2" aria-hidden="true" />
            {{ t('people.title') }}
        </Link>
        <section
            class="flex flex-col items-center text-center sm:flex-row sm:items-start sm:gap-7 sm:text-left"
        >
            <Avatar
                :name="props.profile.name"
                :src="props.profile.avatar_url"
                :size="104"
            />
            <div class="mt-4 min-w-0 flex-1 sm:mt-1">
                <h1
                    class="font-display text-title-1 text-pretty lg:text-display"
                >
                    {{ props.profile.name }}
                </h1>
                <p class="mt-1 text-meta text-ink-muted">
                    {{ '@' + props.profile.username
                    }}<template v-if="props.mutual_count">
                        · {{ t('people.mutual', props.mutual_count) }}
                    </template>
                </p>
                <p
                    v-if="props.profile.bio"
                    class="mt-3 font-display text-reading text-ink"
                >
                    {{ props.profile.bio }}
                </p>

                <div
                    class="mt-5 flex flex-wrap justify-center gap-2 sm:justify-start"
                >
                    <Button
                        v-if="props.is_self"
                        :as="Link"
                        :href="account().url"
                        :icon="Pencil"
                    >
                        {{ t('settings.overview.editAccount') }}
                    </Button>

                    <template v-else>
                        <Button
                            v-if="props.friend_status === 'none'"
                            variant="primary"
                            :icon="UserPlus"
                            :disabled="busy"
                            @click="addFriend"
                        >
                            {{ t('people.find.addFriend') }}
                        </Button>
                        <template
                            v-else-if="
                                props.friend_status === 'request_received'
                            "
                        >
                            <Button
                                variant="primary"
                                :disabled="busy"
                                @click="answer(true)"
                            >
                                {{ t('people.profile.acceptRequest') }}
                            </Button>
                            <Button :disabled="busy" @click="answer(false)">
                                {{ t('people.requests.decline') }}
                            </Button>
                        </template>
                        <Button
                            v-else-if="props.friend_status === 'request_sent'"
                            :disabled="busy"
                            @click="cancelFriendRequest"
                        >
                            {{ t('people.profile.cancelRequest') }}
                        </Button>
                        <Menu v-else align="start">
                            <template #trigger>
                                <Button :icon="UserCheck">
                                    {{ t('people.find.friends') }}
                                    <ChevronDown
                                        :size="16"
                                        :stroke-width="2"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </template>
                            <!-- A friend's events reach you without a
                                 follow; muting keeps them out. -->
                            <MenuItem
                                :icon="BellOff"
                                :hint="mutedHint"
                                @select="muteOpen = true"
                            >
                                {{ t('people.menu.mute') }}
                            </MenuItem>
                            <MenuSeparator />
                            <MenuItem
                                :icon="UserMinus"
                                danger
                                @select="unfriend"
                            >
                                {{ t('people.menu.unfriend') }}
                            </MenuItem>
                        </Menu>

                        <Button
                            v-if="props.friend_status === 'friends'"
                            :icon="MessageCircle"
                            @click="messagePerson(props.profile)"
                        >
                            {{ t('people.profile.message') }}
                        </Button>

                        <template v-if="props.friend_status !== 'friends'">
                            <Button
                                v-if="props.follow_status === 'none'"
                                :disabled="busy"
                                @click="follow"
                            >
                                {{ t('people.find.follow') }}
                            </Button>
                            <Button
                                v-else
                                variant="ghost"
                                :disabled="busy"
                                @click="stopFollowing"
                            >
                                {{
                                    props.follow_status === 'pending'
                                        ? t(
                                              'people.profile.cancelFollowRequest',
                                          )
                                        : t('people.find.following')
                                }}
                            </Button>
                            <!-- Anyone may be muted, not only friends: a
                                 stranger's public events reach the list
                                 From everyone. -->
                            <Menu align="start">
                                <template #trigger>
                                    <Button
                                        :icon="Ellipsis"
                                        :aria-label="t('ui.more')"
                                    >
                                        <ChevronDown
                                            :size="16"
                                            :stroke-width="2"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                </template>
                                <MenuItem
                                    :icon="BellOff"
                                    :hint="mutedHint"
                                    @select="muteOpen = true"
                                >
                                    {{ t('people.menu.mute') }}
                                </MenuItem>
                            </Menu>
                        </template>
                    </template>
                </div>
            </div>
        </section>

        <template v-if="props.friends.length">
            <SectionHeader
                :title="t('people.tabs.friends')"
                :meta="String(props.friends.length)"
            />
            <ul
                class="grid grid-cols-[repeat(auto-fill,minmax(9rem,1fr))] gap-x-3 gap-y-5"
            >
                <li v-for="friend in shownFriends" :key="friend.id">
                    <Link
                        :href="usersShow(friend.id).url"
                        class="flex flex-col items-center gap-2 rounded-md p-1 text-center hover:bg-surface-2/55"
                    >
                        <Avatar
                            :name="friend.name"
                            :src="friend.avatar_url"
                            :size="56"
                            decorative
                        />
                        <span
                            class="line-clamp-2 text-meta font-medium text-ink"
                            >{{ friend.name }}</span
                        >
                    </Link>
                </li>
            </ul>
            <p
                v-if="!allFriends && props.friends.length > SHOWN_FRIENDS"
                class="mt-4 text-center"
            >
                <button
                    type="button"
                    class="min-h-11 text-label font-semibold text-ink underline underline-offset-2"
                    @click="allFriends = true"
                >
                    {{ t('people.showAll', { n: props.friends.length }) }}
                </button>
            </p>
        </template>

        <template v-if="props.organizers.length">
            <SectionHeader
                :title="t('people.profile.speaksFor')"
                :meta="String(props.organizers.length)"
            />
            <ul
                class="grid grid-cols-[repeat(auto-fill,minmax(9rem,1fr))] gap-x-3 gap-y-5"
            >
                <li v-for="organizer in props.organizers" :key="organizer.id">
                    <Link
                        :href="organizersShow(organizer.id).url"
                        class="flex flex-col items-center gap-2 rounded-md p-1 text-center hover:bg-surface-2/55"
                    >
                        <Avatar
                            :name="organizer.name"
                            :src="organizer.avatar_url"
                            :size="56"
                            decorative
                        />
                        <span
                            class="line-clamp-2 text-meta font-medium text-ink"
                            >{{ organizer.name }}</span
                        >
                    </Link>
                </li>
            </ul>
        </template>

        <template v-for="section in eventSections" :key="section.key">
            <SectionHeader :title="section.title" />
            <ul
                class="overflow-hidden rounded-lg border border-line bg-surface"
            >
                <li
                    v-for="event in section.events"
                    :key="event.id"
                    class="group/row relative"
                >
                    <span
                        class="pointer-events-none absolute top-0 right-0 left-[76px] h-px bg-line group-first/row:hidden"
                        aria-hidden="true"
                    />
                    <Link
                        :href="eventsShow(event.id).url"
                        class="flex items-center gap-4 px-4 py-3 transition-colors duration-120 hover:bg-surface-2/55"
                    >
                        <DateBadge :date="event.starts_at" size="sm" />
                        <span class="min-w-0 flex-1">
                            <span class="line-clamp-2 font-semibold text-ink">{{
                                event.name
                            }}</span>
                            <span
                                class="block truncate text-meta text-ink-muted"
                                >{{
                                    [
                                        dates.span(
                                            event.starts_at,
                                            event.ends_at,
                                        ),
                                        dates.elsewhere(
                                            event.starts_at,
                                            event.ends_at,
                                            event.local_timezone,
                                        ),
                                        event.place ?? event.city,
                                        event.note,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}</span
                            >
                        </span>
                        <Tag
                            v-if="eventStatus(event.my_status)"
                            :tone="
                                event.my_status === 'attending'
                                    ? 'going'
                                    : 'host'
                            "
                        >
                            {{ eventStatus(event.my_status) }}
                        </Tag>
                    </Link>
                </li>
            </ul>
        </template>

        <p
            v-if="
                !props.is_self &&
                !props.events.length &&
                !props.forwarded.length &&
                !props.friends.length &&
                !props.organizers.length
            "
            class="mt-10 text-center font-display text-input text-ink-muted italic"
        >
            {{ t('people.profile.nothingToShow', { name: name }) }}
        </p>
    </PageContainer>

    <MuteDialog
        v-if="props.mute"
        v-model:open="muteOpen"
        :person="props.profile"
        :categories="props.categories"
        :tag-ids="props.mute.tag_ids"
        :mute-all="props.mute.all"
        :leaflets-muted="props.mute.leaflets"
        :reload="['mute']"
    />
</template>
