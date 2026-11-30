<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    Check,
    Ellipsis,
    ExternalLink,
    MessageCircle,
    ShieldBan,
    ShieldCheck,
    Trash,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ImageLightbox from '@/components/ImageLightbox.vue';
import Pagination from '@/components/Pagination.vue';
import type { PaginationSummary } from '@/components/Pagination.vue';
import PictureGrid from '@/components/PictureGrid.vue';
import PageContainer from '@/components/shell/PageContainer.vue';
import PageHeader from '@/components/shell/PageHeader.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import Button from '@/components/ui/Button.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import IconButton from '@/components/ui/IconButton.vue';
import Menu from '@/components/ui/Menu.vue';
import MenuItem from '@/components/ui/MenuItem.vue';
import Tag from '@/components/ui/Tag.vue';
import TextArea from '@/components/ui/TextArea.vue';
import { confirmAction } from '@/composables/useConfirm';
import { staffDelete } from '@/composables/useStaffDelete';
import { useDates } from '@/lib/dates';
import { toast, toastError } from '@/lib/toast';
import type { Picture } from '@/pictures';
import { suspend as suspendUser } from '@/routes/admin/users';
import { update as resolveProblemReport } from '@/routes/moderation/problem-reports';
import { update as dismissReport } from '@/routes/moderation/reports';
import { message as messageUser } from '@/routes/moderation/users';
import { index as settingsIndex } from '@/routes/settings';

/**
 * What waits for staff: problems testers reported ("Report a problem"),
 * then the reports of content: what was reported, by whom and why, with
 * the way to it, and deleting it, dismissing the report, writing to either
 * person or suspending the author.
 */
interface ReportedUser {
    id: number;
    name: string;
    username: string;
}

interface Reportable {
    type: 'message' | 'event' | 'comment' | 'leaflet' | 'leaflet_response';
    excerpt: string | null;
    /** The picture on a reported message, while it is there. */
    pictures?: Picture[];
    is_deleted: boolean;
    author: ReportedUser;
    url: string;
    delete_url: string;
}

interface ModerationReport {
    id: number;
    reason: string | null;
    created_at: string;
    reporter: ReportedUser;
    reportable: Reportable;
}

interface ProblemReport {
    id: number;
    body: string;
    page_url: string | null;
    device: string | null;
    created_at: string;
    reporter: ReportedUser;
}

const props = defineProps<{
    problemReports: ProblemReport[];
    reports: ModerationReport[];
    pagination: PaginationSummary;
}>();

const { t } = useI18n();
const dates = useDates();

const options = {
    preserveScroll: true,
    onError: () => toastError(t('settings.saveFailed')),
};

function dismiss(report: ModerationReport): void {
    router.patch(
        dismissReport(report.id).url,
        {},
        {
            ...options,
            onSuccess: () => toast({ title: t('moderation.dismissed') }),
        },
    );
}

function resolveProblem(problem: ProblemReport): void {
    router.patch(
        resolveProblemReport(problem.id).url,
        {},
        {
            ...options,
            onSuccess: () => toast({ title: t('moderation.problemResolved') }),
        },
    );
}

async function deleteContent(report: ModerationReport): Promise<void> {
    // Events and leaflets offer no "leave a placeholder" choice, unlike
    // comments and messages: just confirm and delete.
    if (
        report.reportable.type === 'event' ||
        report.reportable.type === 'leaflet' ||
        report.reportable.type === 'leaflet_response'
    ) {
        const confirmed = await confirmAction({
            title: t('moderation.deleteTitle', {
                type: t(`moderation.type.${report.reportable.type}`),
            }),
            message: t('moderation.deleteBody'),
            confirmLabel: t('moderation.deleteContent'),
        });

        if (confirmed) {
            router.delete(report.reportable.delete_url, options);
        }

        return;
    }

    const choice = await staffDelete({
        message: t('moderation.confirmDeleteContent'),
    });

    if (choice !== null) {
        router.delete(report.reportable.delete_url, {
            ...options,
            data: { leave_placeholder: choice === 'placeholder' },
        });
    }
}

function write(user: ReportedUser): void {
    router.post(messageUser(user.id).url);
}

// Suspending asks for a reason, which other staff see.
// A reported item's pictures full size, at the one tapped.
const viewing = ref<{ pictures: Picture[]; index: number | null }>({
    pictures: [],
    index: null,
});

const suspendFor = ref<ReportedUser | null>(null);
const reason = ref('');
const suspending = ref(false);

const suspendOpen = computed({
    get: () => suspendFor.value !== null,
    set: (isOpen: boolean) => {
        if (!isOpen) {
            suspendFor.value = null;
        }
    },
});

function openSuspend(user: ReportedUser): void {
    reason.value = '';
    suspendFor.value = user;
}

function suspend(): void {
    const user = suspendFor.value;

    if (!user) {
        return;
    }

    suspending.value = true;
    router.post(
        suspendUser(user.id).url,
        { reason: reason.value.trim() || null },
        {
            ...options,
            onSuccess: () => {
                suspendFor.value = null;
                toast({
                    title: t('admin.users.suspendedToast', { name: user.name }),
                    icon: ShieldBan,
                });
            },
            onFinish: () => {
                suspending.value = false;
            },
        },
    );
}
</script>

<template>
    <PageHeader
        :title="t('moderation.title')"
        :lede="t('moderation.lede')"
        :back="settingsIndex().url"
        :back-label="t('settings.title')"
    />

    <PageContainer class="pt-4 pb-16 sm:pt-0">
        <section v-if="props.problemReports.length" class="mb-8">
            <h2 class="mb-3 text-kicker text-ink-muted uppercase">
                {{ t('moderation.problemsTitle') }}
            </h2>
            <ul class="flex flex-col gap-4">
                <li
                    v-for="problem in props.problemReports"
                    :key="problem.id"
                    class="rounded-lg border border-line bg-surface p-4 sm:p-5"
                >
                    <div class="flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-meta text-ink-muted">
                                {{
                                    t('moderation.problemFrom', {
                                        name: problem.reporter.name,
                                        ago: dates.ago(problem.created_at),
                                    })
                                }}
                                <template v-if="problem.device">
                                    · {{ problem.device }}</template
                                >
                            </p>
                            <p
                                v-if="problem.page_url"
                                class="mt-1 text-meta break-all text-ink-muted"
                            >
                                {{
                                    t('moderation.problemPage', {
                                        page: problem.page_url,
                                    })
                                }}
                            </p>
                        </div>
                        <IconButton
                            :icon="MessageCircle"
                            :label="
                                t('moderation.writeTo', {
                                    name: problem.reporter.name,
                                })
                            "
                            @click="write(problem.reporter)"
                        />
                    </div>
                    <p class="mt-3 text-body whitespace-pre-line text-ink">
                        {{ problem.body }}
                    </p>
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <Button
                            size="sm"
                            :icon="Check"
                            @click="resolveProblem(problem)"
                        >
                            {{ t('moderation.problemResolve') }}
                        </Button>
                        <Button
                            v-if="problem.page_url"
                            :as="Link"
                            :href="problem.page_url"
                            variant="ghost"
                            size="sm"
                            :icon="ExternalLink"
                        >
                            {{ t('moderation.viewInContext') }}
                        </Button>
                    </div>
                </li>
            </ul>
        </section>

        <ul v-if="props.reports.length" class="flex flex-col gap-4">
            <li
                v-for="report in props.reports"
                :key="report.id"
                class="rounded-lg border border-line bg-surface p-4 sm:p-5"
            >
                <div class="flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2">
                            <Tag tone="host">{{
                                t(`moderation.type.${report.reportable.type}`)
                            }}</Tag>
                            <span class="text-meta text-ink-muted">{{
                                t('moderation.reportedBy', {
                                    name: report.reporter.name,
                                    ago: dates.ago(report.created_at),
                                })
                            }}</span>
                        </p>
                        <p class="mt-1 text-meta text-ink-muted">
                            {{
                                t('moderation.byAuthor', {
                                    name: report.reportable.author.name,
                                })
                            }}
                        </p>
                    </div>
                    <Menu>
                        <template #trigger>
                            <button
                                type="button"
                                :aria-label="t('moderation.more')"
                                class="grid size-11 shrink-0 place-items-center rounded-full text-ink-muted hover:bg-surface-2 hover:text-ink"
                            >
                                <Ellipsis
                                    :size="20"
                                    :stroke-width="2"
                                    aria-hidden="true"
                                />
                            </button>
                        </template>
                        <MenuItem
                            :icon="MessageCircle"
                            @select="write(report.reporter)"
                        >
                            {{
                                t('moderation.writeTo', {
                                    name: report.reporter.name,
                                })
                            }}
                        </MenuItem>
                        <MenuItem
                            :icon="MessageCircle"
                            @select="write(report.reportable.author)"
                        >
                            {{
                                t('moderation.writeTo', {
                                    name: report.reportable.author.name,
                                })
                            }}
                        </MenuItem>
                        <MenuItem
                            :icon="ShieldBan"
                            danger
                            @select="openSuspend(report.reportable.author)"
                        >
                            {{
                                t('moderation.suspendName', {
                                    name: report.reportable.author.name,
                                })
                            }}
                        </MenuItem>
                    </Menu>
                </div>

                <PictureGrid
                    v-if="report.reportable.pictures?.length"
                    :pictures="report.reportable.pictures"
                    :frame="320"
                    class="mt-3 overflow-hidden rounded-md"
                    @open="
                        viewing = {
                            pictures: report.reportable?.pictures ?? [],
                            index: $event,
                        }
                    "
                />
                <blockquote
                    v-if="
                        report.reportable.excerpt ||
                        !report.reportable.pictures?.length
                    "
                    class="mt-3 rounded-r-sm border-l-2 border-line-strong bg-recess px-3.5 py-2.5 whitespace-pre-line text-ink"
                    :class="
                        report.reportable.excerpt
                            ? ''
                            : 'font-display text-ink-muted italic'
                    "
                >
                    {{
                        report.reportable.excerpt ??
                        t('moderation.alreadyDeleted')
                    }}
                </blockquote>

                <p class="mt-3 text-body text-ink">
                    <span class="font-semibold">{{
                        t('moderation.reason')
                    }}</span>
                    {{ report.reason ?? t('moderation.noReasonGiven') }}
                </p>

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <Button
                        v-if="!report.reportable.is_deleted"
                        variant="danger"
                        size="sm"
                        :icon="Trash"
                        @click="deleteContent(report)"
                    >
                        {{ t('moderation.deleteContent') }}
                    </Button>
                    <Button
                        size="sm"
                        :icon="ShieldCheck"
                        @click="dismiss(report)"
                    >
                        {{ t('moderation.dismiss') }}
                    </Button>
                    <Button
                        :as="Link"
                        :href="report.reportable.url"
                        variant="ghost"
                        size="sm"
                        :icon="ExternalLink"
                    >
                        {{ t('moderation.viewInContext') }}
                    </Button>
                </div>
            </li>
        </ul>
        <EmptyState
            v-else-if="!props.problemReports.length"
            :icon="ShieldCheck"
            :title="t('moderation.noReportsTitle')"
            :body="t('moderation.noReports')"
        />

        <Pagination
            :pagination="props.pagination"
            :only="['reports', 'pagination']"
        />
    </PageContainer>

    <AppDialog
        v-model:open="suspendOpen"
        :title="t('admin.users.suspendTitle', { name: suspendFor?.name ?? '' })"
        :description="t('admin.users.suspendHint')"
    >
        <form id="suspend-author" @submit.prevent="suspend">
            <TextArea
                v-model="reason"
                :label="t('admin.users.reason')"
                :placeholder="t('admin.users.suspendReasonPlaceholder')"
                optional
            />
        </form>
        <template #actions>
            <Button
                type="submit"
                form="suspend-author"
                variant="danger"
                :disabled="suspending"
            >
                {{ t('admin.users.suspend') }}
            </Button>
            <Button variant="ghost" @click="suspendFor = null">
                {{ t('ui.cancel') }}
            </Button>
        </template>
    </AppDialog>

    <ImageLightbox v-model:index="viewing.index" :pictures="viewing.pictures" />
</template>
