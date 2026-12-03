<script lang="ts">
/** The form element's id, for submit buttons outside it (the page header's). */
export const EVENT_FORM_ID = 'event-form';
</script>

<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import { Clock, Earth, Lock, UserPlus } from '@lucide/vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import CategoryPicker from '@/components/CategoryPicker.vue';
import ImageCropper from '@/components/ImageCropper.vue';
import LocationPicker from '@/components/LocationPicker.vue';
import type { LocationValue } from '@/components/LocationPicker.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import OptionCards from '@/components/ui/OptionCards.vue';
import SelectField from '@/components/ui/SelectField.vue';
import SwitchRow from '@/components/ui/SwitchRow.vue';
import TextArea from '@/components/ui/TextArea.vue';
import TextField from '@/components/ui/TextField.vue';
import { confirmAction } from '@/composables/useConfirm';
import { useLeaveGuard } from '@/composables/useLeaveGuard';
import type { CategoryOption, EventCover, OrganizerSummary } from '@/events';
import { cityOfTimeZone, sameClock, useDates } from '@/lib/dates';
import { usePlaces } from '@/lib/places';
import { requestJson } from '@/realtime';
import { lookup as lookUpTimeZone } from '@/routes/time-zone';
import DateTimeInputs from './DateTimeInputs.vue';
import EventPreviewCard from './EventPreviewCard.vue';
import TemplateTimeInputs from './TemplateTimeInputs.vue';

export interface EventFormValues {
    name: string;
    place: string | null;
    latitude: number | null;
    longitude: number | null;
    city: string | null;
    country: string | null;
    country_code: string | null;
    description: string;
    starts_at: string | null;
    ends_at: string | null;
    /** The time zone of the place; the viewer's own when left out. */
    timezone?: string | null;
    /** How that zone is decided; from the place when left out. */
    timezone_mode?: 'auto' | 'chosen' | 'none';
    visibility: 'private' | 'public';
    organizer_id?: number | null;
    is_searchable?: boolean;
    allow_invitee_invites: boolean;
    allow_invitee_comments: boolean;
    tag_ids: number[];
    image: EventCover | null;
}

/** Clock times without a day: a template's, or those a new event starts from. */
export interface EventClockTimes {
    starts_time: string | null;
    ends_time: string | null;
    ends_days_later: number;
}

/**
 * The event form shared by Create and Edit, in the order a host knows
 * things: what it is called, when, where; then what is optional (a
 * description, a cover picture, categories), who can see it and what
 * guests may do. On phones the submit button sits in a bar
 * pinned to the bottom; from xl a preview of the event's card sits beside
 * the form. `processing` is true while it is being sent.
 *
 * The times typed are local to the place: the form works in the time zone
 * at the pin (asked of the server when the pin moves), or in the viewer's
 * own while there is no pin. A line under the times says which clock that
 * is, and "Change" lets the host pick another zone, or none (an online
 * event), in which case the event shows no local time.
 *
 * With `template` the form edits an event template instead: the same
 * fields, with clock times and no day in place of the start and end
 * (`times`). On a new event, `times` are the clock times it starts from
 * (a template's, or an earlier event's): filled in, waiting for a day.
 *
 * A form with changes in it asks before it is left (see useLeaveGuard), and
 * when the server refuses it, the first field at fault is brought into
 * view instead of the page jumping to its top.
 */
const props = withDefaults(
    defineProps<{
        form: {
            action: string;
            method: 'get' | 'post' | 'put' | 'patch' | 'delete';
        };
        categories: CategoryOption[];
        values: EventFormValues;
        submitLabel: string;
        processingLabel: string;
        note?: string;
        isNew?: boolean;
        /** The organizers the user may host it as (not for a saved template). */
        organizers?: OrganizerSummary[];
        /** The organizer that already hosts it (a template being edited). */
        organizer?: OrganizerSummary | null;
        /** A cover picture to start with (an imported event's). */
        initialImage?: Blob | null;
        /** The form opens with work in it already (an imported event). */
        startsChanged?: boolean;
        /** The form edits a template, not an event. */
        template?: boolean;
        /** Clock times to open with (see above). */
        times?: EventClockTimes | null;
        /** More to send with the form, as hidden fields. */
        extraFields?: Record<string, string>;
    }>(),
    {
        note: undefined,
        isNew: false,
        organizers: () => [],
        organizer: null,
        initialImage: null,
        startsChanged: false,
        template: false,
        times: null,
        extraFields: () => ({}),
    },
);

const emit = defineEmits<{ removeImage: [] }>();

const processing = defineModel<boolean>('processing', { default: false });

const { t } = useI18n();
const page = usePage();
const { cityAndCountry } = usePlaces();
const dates = useDates();

// Text fields keep their own state (see .ai/rules/js.md).
const name = ref(props.values.name);
const place = ref(props.values.place ?? '');
const description = ref(props.values.description);
const visibility = ref<string>(props.values.visibility);
const allowInvites = ref(props.values.allow_invitee_invites);
const allowComments = ref(props.values.allow_invitee_comments);

// Who hosts: the person themself ('me') or one of their organizers.
const hostId = ref<string>(props.values.organizer_id?.toString() ?? 'me');
const hostOptions = computed(() => [
    { value: 'me', label: t('events.form.hostYou') },
    ...props.organizers.map((organizer) => ({
        value: String(organizer.id),
        label: organizer.name,
    })),
]);
// An event that is moved to another host is shown to other followers.
const hostChanged = computed(
    () =>
        !props.isNew &&
        hostId.value !== (props.values.organizer_id?.toString() ?? 'me'),
);
const chosenOrganizer = computed(
    () =>
        props.organizers.find(
            (organizer) => String(organizer.id) === hostId.value,
        ) ?? null,
);

// What the preview shows, as the fields report it.
const startsAt = ref(props.values.starts_at ?? '');
const endsAt = ref(props.values.ends_at ?? '');
const cover = ref<{ url: string | null; fit: 'cover' | 'contain' }>({
    url: props.values.image?.url ?? null,
    fit:
        props.values.image?.fit ??
        (props.values.image?.shape === 'poster' ? 'contain' : 'cover'),
});
const location = ref<LocationValue>({
    latitude: props.values.latitude,
    longitude: props.values.longitude,
    city: props.values.city,
    country: props.values.country,
    country_code: props.values.country_code,
});

// How the event's time zone is decided, sent as `timezone_mode`: from the
// place ('auto'), by the host ('chosen'), or not at all ('none', for an
// event with no local time, such as an online one).
type TimeZoneMode = 'auto' | 'chosen' | 'none';

const timeZoneMode = ref<TimeZoneMode>(props.values.timezone_mode ?? 'auto');
// The zone the place gives: the one at the pin, or the viewer's own.
const placeTimeZone = ref(
    timeZoneMode.value === 'auto' && props.values.timezone
        ? props.values.timezone
        : dates.timeZone.value,
);
const chosenTimeZone = ref(
    timeZoneMode.value === 'chosen' ? (props.values.timezone ?? '') : '',
);
let timeZoneLookups = 0;

async function findPlaceTimeZone(place: LocationValue): Promise<void> {
    const lookup = ++timeZoneLookups;

    if (place.latitude === null || place.longitude === null) {
        placeTimeZone.value = dates.timeZone.value;

        return;
    }

    try {
        const found = await requestJson<{ timezone: string | null }>(
            lookUpTimeZone({
                query: {
                    latitude: place.latitude,
                    longitude: place.longitude,
                    ...(place.country_code
                        ? { country_code: place.country_code }
                        : {}),
                },
            }),
        );

        // Only the answer for where the pin is now counts.
        if (lookup === timeZoneLookups && found?.timezone) {
            placeTimeZone.value = found.timezone;
        }
    } catch {
        // No answer: the times stay in the zone they were in.
    }
}

function onLocationChange(next: LocationValue): void {
    location.value = next;
    void findPlaceTimeZone(next);
}

// What the form holds, as it would be sent (a picture as its name and
// size), to tell whether anything has changed since it opened.
function contents(): string {
    const form = document.getElementById(EVENT_FORM_ID);

    if (!(form instanceof HTMLFormElement)) {
        return '';
    }

    return JSON.stringify(
        [...new FormData(form).entries()].map(([key, value]) => [
            key,
            typeof value === 'string' ? value : `${value.name}:${value.size}`,
        ]),
    );
}

let opened = '';

onMounted(async () => {
    await nextTick();
    opened = contents();
});

useLeaveGuard({
    when: () =>
        !processing.value &&
        opened !== '' &&
        (props.startsChanged || contents() !== opened),
    ask: () =>
        confirmAction({
            title: t('events.form.leaveTitle'),
            message: t('events.form.leaveMessage'),
            confirmLabel: t('events.form.leaveConfirm'),
            cancelLabel: t('events.form.leaveStay'),
        }),
});

/** Brings the first field the server refused into view. */
async function showFirstError(): Promise<void> {
    await nextTick();

    const first = document
        .getElementById(EVENT_FORM_ID)
        ?.querySelector<HTMLElement>('[aria-invalid="true"], .text-danger');

    if (!first) {
        return;
    }

    first.scrollIntoView({ block: 'center', behavior: 'smooth' });

    // With a keyboard at hand, put the cursor there too; on a touch screen
    // that would only throw the on-screen keyboard over the message.
    if (
        first.matches('input, textarea, select') &&
        window.matchMedia('(pointer: fine)').matches
    ) {
        first.focus({ preventScroll: true });
    }
}

// An event opened with a hand-picked zone, or none, has not asked what
// its place would give: ask when the host goes back to automatic.
let placeTimeZoneKnown = timeZoneMode.value === 'auto';

watch(timeZoneMode, (mode) => {
    if (mode === 'auto' && !placeTimeZoneKnown) {
        placeTimeZoneKnown = true;
        void findPlaceTimeZone(location.value);
    }
});

// The zone the times are typed in, sent as `timezone`. An event with no
// local time is typed, and has its days, on the host's own clock.
const timeZone = computed(() => {
    if (timeZoneMode.value === 'chosen' && chosenTimeZone.value) {
        return chosenTimeZone.value;
    }

    return timeZoneMode.value === 'auto'
        ? placeTimeZone.value
        : dates.timeZone.value;
});

// The line under the times: which clock they are on.
const timeZoneNote = computed(() => {
    if (timeZoneMode.value === 'none') {
        return t('events.form.noLocalTime');
    }

    if (
        sameClock(
            startsAt.value || new Date(),
            timeZone.value,
            dates.timeZone.value,
        )
    ) {
        return t('events.form.yourTimeZone');
    }

    const place =
        (timeZoneMode.value === 'auto' && location.value.city) ||
        cityOfTimeZone(timeZone.value);

    return startsAt.value
        ? t('events.form.localTimeStarts', {
              place,
              when: `${dates.shortDate(startsAt.value)}, ${dates.time(startsAt.value)}`,
          })
        : t('events.form.localTime', { place });
});

// The picker, opened with "Change": automatic, none, or any zone by its
// city. The zones come from the browser, so the list is built on opening.
const timeZonePickerOpen = ref(false);
const timeZoneOptions = ref<{ value: string; label: string }[]>([]);

function timeZoneLabel(zone: string): string {
    const region = zone.includes('/') ? zone.split('/')[0] : null;
    const city = cityOfTimeZone(zone);

    return region ? `${city} (${region.replace(/_/g, ' ')})` : city;
}

function openTimeZonePicker(): void {
    let zones: string[] = [];

    try {
        zones = Intl.supportedValuesOf('timeZone');
    } catch {
        // An old browser: the choices are the zones already in play.
    }

    const known = new Set([
        ...zones,
        placeTimeZone.value,
        dates.timeZone.value,
        ...(chosenTimeZone.value ? [chosenTimeZone.value] : []),
    ]);

    timeZoneOptions.value = [...known]
        .map((zone) => ({ value: zone, label: timeZoneLabel(zone) }))
        .sort((a, b) => a.label.localeCompare(b.label));
    timeZonePickerOpen.value = true;
}

const timeZoneChoices = computed(() => [
    { value: 'auto', label: t('events.form.timeZoneAuto') },
    { value: 'none', label: t('events.form.timeZoneNone') },
    ...timeZoneOptions.value,
]);

const timeZoneChoice = computed({
    get: () =>
        timeZoneMode.value === 'chosen'
            ? chosenTimeZone.value
            : timeZoneMode.value,
    set: (choice: string) => {
        if (choice === 'auto' || choice === 'none') {
            timeZoneMode.value = choice;

            return;
        }

        chosenTimeZone.value = choice;
        timeZoneMode.value = 'chosen';
    },
});

const previewPlace = computed(
    () =>
        place.value.trim() ||
        cityAndCountry(
            location.value.city,
            location.value.country,
            location.value.country_code,
        ) ||
        null,
);

const visibilityOptions = [
    {
        value: 'private',
        title: t('events.form.private'),
        description: t('events.form.privateHint'),
        icon: Lock,
    },
    {
        value: 'public',
        title: t('events.form.public'),
        description: page.props.publicEventsOpenToAll
            ? t('events.form.publicHintOpen')
            : t('events.form.publicHint'),
        icon: Earth,
    },
];
</script>

<template>
    <Form
        :id="EVENT_FORM_ID"
        v-bind="props.form"
        #default="{ errors }"
        class="pb-[calc(116px+env(safe-area-inset-bottom))] sm:pb-0 xl:grid xl:grid-cols-[minmax(0,1fr)_var(--spacing-aside)] xl:items-start xl:gap-12"
        :options="{ preserveScroll: 'errors' }"
        @start="processing = true"
        @finish="processing = false"
        @error="showFirstError"
    >
        <div class="flex min-w-0 flex-col gap-7">
            <input
                v-for="(value, field) in props.extraFields"
                :key="field"
                type="hidden"
                :name="field"
                :value="value"
            />

            <template v-if="props.organizers.length">
                <input
                    type="hidden"
                    name="organizer_id"
                    :value="chosenOrganizer?.id ?? ''"
                />
                <SelectField
                    v-model="hostId"
                    :options="hostOptions"
                    :label="t('events.form.host')"
                    :hint="
                        props.template
                            ? t('events.templates.form.hostHint')
                            : hostChanged
                              ? t('events.form.hostChangedHint')
                              : t('events.form.hostHint')
                    "
                    :error="errors.organizer_id"
                />
            </template>

            <TextField
                v-model="name"
                name="name"
                :label="t('events.form.name')"
                :placeholder="t('events.form.namePlaceholder')"
                :error="errors.name"
                headline
                required
                maxlength="255"
            />

            <div class="flex flex-col gap-5">
                <TemplateTimeInputs
                    v-if="props.template"
                    :starts-time="props.times?.starts_time"
                    :ends-time="props.times?.ends_time"
                    :ends-days-later="props.times?.ends_days_later"
                    :error="errors.starts_time ?? errors.ends_time"
                />
                <template v-else>
                    <DateTimeInputs
                        name="starts_at"
                        :label="t('events.form.starts')"
                        :default-value="props.values.starts_at"
                        :preset-time="props.times?.starts_time"
                        :time-zone="timeZone"
                        :error="errors.starts_at"
                        required
                        @change="startsAt = $event"
                    />
                    <DateTimeInputs
                        name="ends_at"
                        :label="t('events.form.ends')"
                        :default-value="props.values.ends_at"
                        :preset-time="props.times?.ends_time"
                        :preset-days-later="props.times?.ends_days_later"
                        :time-zone="timeZone"
                        :error="errors.ends_at"
                        :after="startsAt"
                        default-time="22:00"
                        optional
                        @change="endsAt = $event"
                    />
                </template>
                <input type="hidden" name="timezone" :value="timeZone" />
                <input
                    type="hidden"
                    name="timezone_mode"
                    :value="timeZoneMode"
                />
                <div class="-mt-3 flex flex-col gap-1.5">
                    <div
                        class="flex items-center gap-1.5 text-meta text-ink-muted"
                    >
                        <Clock
                            :size="16"
                            :stroke-width="2"
                            class="shrink-0"
                            aria-hidden="true"
                        />
                        <p class="min-w-0 flex-1" role="status">
                            {{ timeZoneNote }}
                        </p>
                        <button
                            v-if="!timeZonePickerOpen"
                            type="button"
                            class="min-h-11 shrink-0 font-semibold text-ink underline underline-offset-2"
                            @click="openTimeZonePicker"
                        >
                            {{ t('events.form.changeTimeZone') }}
                        </button>
                    </div>
                    <SelectField
                        v-if="timeZonePickerOpen"
                        v-model="timeZoneChoice"
                        :options="timeZoneChoices"
                        :label="t('events.form.timeZone')"
                        :error="errors.timezone ?? errors.timezone_mode"
                        hide-label
                    />
                </div>
            </div>

            <LocationPicker
                v-model:name="place"
                :label="t('events.form.place')"
                :placeholder="t('events.form.placeNamePlaceholder')"
                :error="errors.place"
                :initial-value="{
                    latitude: props.values.latitude,
                    longitude: props.values.longitude,
                    city: props.values.city,
                    country: props.values.country,
                    country_code: props.values.country_code,
                }"
                @change="onLocationChange"
            />

            <TextArea
                v-model="description"
                name="description"
                :label="t('events.form.description')"
                :placeholder="t('events.form.descriptionPlaceholder')"
                :error="errors.description"
                optional
                maxlength="5000"
            />

            <section class="flex flex-col gap-1.5">
                <h2 class="text-label font-semibold text-ink">
                    {{ t('events.form.coverImage') }}
                    <span class="font-normal text-ink-muted"
                        >({{ t('ui.optional') }})</span
                    >
                </h2>
                <ImageCropper
                    name="image"
                    :aspect-ratio="1.5"
                    :output-width="1200"
                    :output-height="800"
                    :existing-url="props.values.image?.url ?? null"
                    :initial-file="props.initialImage"
                    :initial-fit="
                        props.values.image?.fit ??
                        (props.values.image?.shape === 'poster'
                            ? 'contain'
                            : 'cover')
                    "
                    allow-whole
                    compact
                    :removable="props.values.image !== null"
                    @remove="emit('removeImage')"
                    @preview="cover = $event"
                />
                <p
                    v-if="errors.image"
                    class="text-meta font-medium text-danger"
                >
                    {{ errors.image }}
                </p>
            </section>

            <section>
                <h2 class="mb-2.5 text-label font-semibold text-ink">
                    {{ t('events.form.categories') }}
                </h2>
                <CategoryPicker
                    :categories="props.categories"
                    :initial-selected-ids="props.values.tag_ids"
                />
                <p
                    v-if="errors.tag_ids"
                    class="mt-1.5 text-meta font-medium text-danger"
                >
                    {{ errors.tag_ids }}
                </p>
            </section>

            <section>
                <h2 class="mb-2.5 text-label font-semibold text-ink">
                    {{ t('events.form.whoCanSee') }}
                </h2>
                <OptionCards
                    v-model="visibility"
                    name="visibility"
                    :options="visibilityOptions"
                    :label="t('events.form.whoCanSee')"
                />
                <p
                    v-if="
                        props.values.is_searchable &&
                        !page.props.publicEventsOpenToAll
                    "
                    class="mt-2 text-meta text-ink-muted"
                >
                    {{ t('events.form.searchableNote') }}
                </p>
                <p
                    v-if="errors.visibility"
                    class="mt-1.5 text-meta font-medium text-danger"
                >
                    {{ errors.visibility }}
                </p>
            </section>

            <section>
                <h2 class="mb-2.5 text-label font-semibold text-ink">
                    {{ t('events.form.guestsCan') }}
                </h2>
                <input
                    type="hidden"
                    name="allow_invitee_invites"
                    :value="allowInvites ? '1' : '0'"
                />
                <input
                    type="hidden"
                    name="allow_invitee_comments"
                    :value="allowComments ? '1' : '0'"
                />
                <Card>
                    <SwitchRow
                        v-model="allowInvites"
                        :title="t('events.form.inviteFriends')"
                        :description="t('events.form.inviteFriendsHint')"
                    />
                    <SwitchRow
                        v-model="allowComments"
                        :title="t('events.form.comment')"
                        :description="t('events.form.commentHint')"
                    />
                </Card>
            </section>

            <div
                class="hidden items-center justify-end gap-2 border-t border-line pt-5 sm:flex"
            >
                <p v-if="props.note" class="mr-auto text-meta text-ink-muted">
                    {{ props.note }}
                </p>
                <slot name="cancel" />
                <Button type="submit" variant="primary" :disabled="processing">
                    {{ processing ? props.processingLabel : props.submitLabel }}
                </Button>
            </div>
        </div>

        <aside
            class="hidden xl:sticky xl:top-6 xl:flex xl:flex-col xl:gap-4"
            :aria-label="t('events.form.preview.title')"
        >
            <div>
                <h2 class="text-kicker text-ink-muted uppercase">
                    {{ t('events.form.preview.title') }}
                </h2>
                <p class="mt-1 text-meta text-ink-muted">
                    {{
                        props.template
                            ? t('events.templates.form.previewLede')
                            : t('events.form.preview.lede')
                    }}
                </p>
            </div>
            <EventPreviewCard
                :name="name"
                :starts-at="startsAt || null"
                :ends-at="endsAt || null"
                :place="previewPlace"
                :time-zone="timeZoneMode === 'none' ? null : timeZone"
                :cover="cover.url ? { url: cover.url, fit: cover.fit } : null"
                :visibility="visibility === 'public' ? 'public' : 'private'"
                :is-new="props.isNew && !props.template"
                :organizer="chosenOrganizer ?? props.organizer"
                :no-date-label="
                    props.template
                        ? t('events.templates.form.previewWhen')
                        : undefined
                "
            />
            <section
                v-if="props.isNew && !props.template"
                class="flex gap-3 rounded-lg border border-line bg-surface p-4"
            >
                <span
                    class="grid size-9 shrink-0 place-items-center rounded-full bg-surface-2 text-ink-muted"
                    aria-hidden="true"
                >
                    <UserPlus :size="18" :stroke-width="1.9" />
                </span>
                <div class="min-w-0">
                    <h3 class="font-display text-title-3">
                        {{ t('events.form.next.title') }}
                    </h3>
                    <p class="mt-1 text-meta text-ink-muted">
                        {{ t('events.form.next.body') }}
                    </p>
                </div>
            </section>
        </aside>

        <!-- Phone: the submit bar. -->
        <div
            class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface px-4 pt-3 pb-[calc(12px+env(safe-area-inset-bottom))] sm:hidden keyboard:hidden"
        >
            <Button
                type="submit"
                variant="primary"
                size="lg"
                block
                :disabled="processing"
            >
                {{ processing ? props.processingLabel : props.submitLabel }}
            </Button>
            <p
                v-if="props.note"
                class="mt-1.5 text-center text-caption text-ink-subtle"
            >
                {{ props.note }}
            </p>
        </div>
    </Form>
</template>
