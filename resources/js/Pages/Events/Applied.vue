<script setup>
import { morphTitle } from "../../morph.js";
import { computed, ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import {
    Award,
    Calendar,
    CalendarCheck,
    CheckCircle2,
    Clock,
    IdCard,
    RotateCcw,
    Sparkles,
    Tag,
    Users,
    XCircle,
} from "@lucide/vue";
import EmptyState from "../../Components/EmptyState.vue";
import ListControls from "../../Components/Events/ListControls.vue";
import StatusChip from "../../Components/StatusChip.vue";
import Modal from "../../Components/Topics/Modal.vue";
import Btn from "../../Components/Topics/Btn.vue";
import {
    categoryDot,
    categoryLabel,
    categorySoft,
} from "../../categoryColors.js";
import {
    actionWords,
    applyLabels,
    leaveText,
    myStatus,
} from "../../eventWords.js";
import { dateLocale, t } from "../../i18n.js";

// Student: events I applied to (UC-2.3, Task #50)
defineOptions({ layout: { title: t("events.applied.my_events") } });

const props = defineProps({
    applications: {
        type: Array,
        default: () => [],
    },
    // Search by title and sort (Task #121): the address holds both.
    q: { type: String, default: "" },
    sort: { type: String, default: "applied" },
    // Whether the student has applied to anything: a search can match nothing.
    hasApplications: { type: Boolean, default: false },
});

const sorts = [
    { value: "applied", label: t("events.list_controls.sort_applied") },
    { value: "date_asc", label: t("events.list_controls.sort_date_asc") },
    { value: "date_desc", label: t("events.list_controls.sort_date_desc") },
    { value: "title_asc", label: t("events.list_controls.sort_title_asc") },
    { value: "title_desc", label: t("events.list_controls.sort_title_desc") },
];

const currentTab = ref("all"); // 'all' | 'active' | 'history'
const withdrawingApp = ref(null);
const isWithdrawing = ref(false);
const reapplyingId = ref(null);

const activeStatuses = ["accepted", "waitlisted", "pending"];
const historyStatuses = ["withdrawn", "rejected"];

const counts = computed(() => {
    let active = 0;
    let history = 0;
    for (const app of props.applications) {
        if (app.is_credited || historyStatuses.includes(app.status)) {
            history++;
        } else if (activeStatuses.includes(app.status)) {
            active++;
        }
    }
    return {
        all: props.applications.length,
        active,
        history,
    };
});

const filteredApplications = computed(() => {
    if (currentTab.value === "active") {
        return props.applications.filter(
            (app) => !app.is_credited && activeStatuses.includes(app.status),
        );
    }
    if (currentTab.value === "history") {
        return props.applications.filter(
            (app) => app.is_credited || historyStatuses.includes(app.status),
        );
    }
    return props.applications;
});

// Icon next to the student's status
const statusIcon = {
    accepted: CheckCircle2,
    waitlisted: Users,
    pending: Clock,
    withdrawn: RotateCcw,
    rejected: XCircle,
};

// "3 Nov, 14:00" for the short sentences under each event
function shortDateTime(isoString) {
    if (!isoString) return "";
    const date = new Date(isoString);
    const day = date.toLocaleDateString(dateLocale, {
        day: "numeric",
        month: "short",
    });
    const time = date.toLocaleTimeString(dateLocale, {
        hour: "2-digit",
        minute: "2-digit",
    });
    return `${day}, ${time}`;
}

function formatDateTime(isoString) {
    if (!isoString) return "";
    return new Date(isoString).toLocaleString(dateLocale, {
        year: "numeric",
        month: "short",
        day: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    });
}

// Sprint 5 (U6): a timeline instead of a stack of forms. The events are grouped by when they
// happen (on now, the next 7 days, later, past); inside a group the chosen order stays.
const WEEK = 7 * 24 * 60 * 60 * 1000;
const groups = computed(() => {
    const nowMs = Date.now();
    const buckets = { now: [], week: [], later: [], past: [] };

    for (const app of filteredApplications.value) {
        const starts = Date.parse(app.event.event_starts_at);
        const ends = Date.parse(app.event.event_ends_at);

        if (ends < nowMs) buckets.past.push(app);
        else if (starts <= nowMs) buckets.now.push(app);
        else if (starts - nowMs <= WEEK) buckets.week.push(app);
        else buckets.later.push(app);
    }

    return [
        {
            key: "now",
            label: t("events.applied.group_now"),
            items: buckets.now,
        },
        {
            key: "week",
            label: t("events.applied.group_week"),
            items: buckets.week,
        },
        {
            key: "later",
            label: t("events.applied.group_later"),
            items: buckets.later,
        },
        {
            key: "past",
            label: t("events.applied.group_past"),
            items: buckets.past,
        },
    ].filter((group) => group.items.length > 0);
});

// The date block and the time range of a row, in the page's language.
function dateParts(isoString) {
    const date = new Date(isoString);
    return {
        month: date.toLocaleDateString(dateLocale, { month: "short" }),
        day: date.toLocaleDateString(dateLocale, { day: "numeric" }),
        weekday: date.toLocaleDateString(dateLocale, { weekday: "short" }),
    };
}
function timeOf(isoString) {
    return new Date(isoString).toLocaleTimeString(dateLocale, {
        hour: "2-digit",
        minute: "2-digit",
    });
}

function promptWithdrawal(app) {
    withdrawingApp.value = app;
}

function cancelWithdrawal() {
    if (!isWithdrawing.value) {
        withdrawingApp.value = null;
    }
}

function confirmWithdrawal() {
    if (!withdrawingApp.value || isWithdrawing.value) return;

    isWithdrawing.value = true;
    router.post(
        `/events/${withdrawingApp.value.event.id}/withdraw`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                isWithdrawing.value = false;
                withdrawingApp.value = null;
            },
        },
    );
}

function reapply(app) {
    if (reapplyingId.value) return;

    reapplyingId.value = app.id;
    router.post(
        `/events/${app.event.id}/apply`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                reapplyingId.value = null;
            },
        },
    );
}
</script>

<template>
    <div class="space-y-6">
        <!-- Subtitle & Browse shortcut -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <p class="text-sm text-fg-muted">
                {{
                    $t("events.applied.track_your_event_applications_waitlist")
                }}
            </p>
            <div class="flex flex-wrap gap-2">
                <!-- One tap to the passport from My events (Task #93) -->
                <Link
                    href="/passport"
                    class="inline-flex min-h-11 items-center gap-2 rounded-control border border-line bg-surface px-3 py-2 text-sm font-medium text-fg hover:bg-surface-muted transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <IdCard class="size-4" />
                    {{ $t("events.applied.my_qr_passport") }}
                </Link>
                <Link
                    href="/events"
                    class="inline-flex min-h-11 items-center gap-2 rounded-control border border-line bg-surface px-3 py-2 text-sm font-medium text-fg hover:bg-surface-muted transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <Calendar class="size-4" />
                    {{ $t("events.applied.browse_events") }}
                </Link>
            </div>
        </div>

        <ListControls
            v-if="hasApplications"
            path="/my-events"
            :search="q"
            :sort="sort"
            :sort-chosen="sort !== 'applied'"
            :sorts="sorts"
        />

        <!-- Filter tabs -->
        <div
            v-if="hasApplications"
            class="flex border-b border-line gap-4 text-sm font-medium"
        >
            <button
                type="button"
                class="min-h-11 pb-3 border-b-2 transition"
                :class="
                    currentTab === 'all'
                        ? 'border-primary text-link font-semibold'
                        : 'border-transparent text-fg-muted hover:text-fg'
                "
                @click="currentTab = 'all'"
            >
                {{ $t("events.applied.tab_all", { count: counts.all }) }}
            </button>
            <button
                type="button"
                class="min-h-11 pb-3 border-b-2 transition"
                :class="
                    currentTab === 'active'
                        ? 'border-primary text-link font-semibold'
                        : 'border-transparent text-fg-muted hover:text-fg'
                "
                @click="currentTab = 'active'"
            >
                {{ $t("events.applied.tab_active", { count: counts.active }) }}
            </button>
            <button
                type="button"
                class="min-h-11 pb-3 border-b-2 transition"
                :class="
                    currentTab === 'history'
                        ? 'border-primary text-link font-semibold'
                        : 'border-transparent text-fg-muted hover:text-fg'
                "
                @click="currentTab = 'history'"
            >
                {{
                    $t("events.applied.tab_history", { count: counts.history })
                }}
            </button>
        </div>

        <!-- Empty state: No applications at all -->
        <div v-if="!hasApplications" class="space-y-4">
            <EmptyState
                :icon="CalendarCheck"
                :title="$t('events.applied.you_have_not_applied')"
            >
                {{ $t("events.applied.events_you_apply_to_will") }}
                <template #action>
                    <Link
                        href="/events"
                        class="inline-flex min-h-11 items-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >{{ $t("events.applied.find_events_to_join") }}</Link
                    >
                </template>
            </EmptyState>
        </div>

        <!-- Empty state: Tab has 0 applications -->
        <div
            v-else-if="filteredApplications.length === 0"
            class="rounded-card border border-line bg-surface p-8 text-center text-sm text-fg-muted"
        >
            <template v-if="q">
                {{ $t("events.list_controls.no_match") }}
                <Link
                    href="/my-events"
                    :data="sort !== 'applied' ? { sort } : {}"
                    preserve-scroll
                    class="text-link underline-offset-2 hover:underline"
                >
                    {{ $t("events.list_controls.clear_search") }}
                </Link>
            </template>
            <template v-else>
                {{ $t("events.applied.no_events_found") }}
            </template>
        </div>

        <!-- The timeline (Sprint 5, U6): one compact row per event, grouped by when it happens -->
        <div v-else class="space-y-6">
            <section
                v-for="group in groups"
                :key="group.key"
                :aria-labelledby="`group-${group.key}`"
                :data-test="`group-${group.key}`"
            >
                <h2
                    :id="`group-${group.key}`"
                    class="mb-2 text-sm font-semibold text-fg-muted"
                >
                    {{ group.label }}
                </h2>
                <ul class="space-y-3">
                    <li
                        v-for="app in group.items"
                        :key="app.id"
                        class="flex flex-wrap gap-4 rounded-card border border-line bg-surface p-4 shadow-card sm:flex-nowrap"
                        :class="group.key === 'past' ? 'opacity-90' : ''"
                    >
                        <!-- Date block in the category's soft colour -->
                        <div
                            class="flex w-14 shrink-0 flex-col items-center self-start rounded-control px-1 py-2 text-center"
                            :class="
                                categorySoft[app.event.category] ??
                                'bg-surface-muted text-fg'
                            "
                            aria-hidden="true"
                        >
                            <span class="text-xs font-semibold uppercase">{{
                                dateParts(app.event.event_starts_at).month
                            }}</span>
                            <span
                                class="text-2xl leading-tight font-bold tabular-nums"
                                >{{
                                    dateParts(app.event.event_starts_at).day
                                }}</span
                            >
                            <span class="text-xs">{{
                                dateParts(app.event.event_starts_at).weekday
                            }}</span>
                        </div>

                        <div class="min-w-0 flex-1">
                            <!-- Where the student stands, first -->
                            <div class="flex flex-wrap items-center gap-2">
                                <StatusChip
                                    v-if="app.is_credited"
                                    tone="success"
                                    :icon="Sparkles"
                                >
                                    {{
                                        $t("events.applied.points_credited", {
                                            points: app.event.points_value,
                                        })
                                    }}
                                </StatusChip>
                                <StatusChip
                                    v-if="myStatus(app)"
                                    :tone="myStatus(app).tone"
                                    :icon="statusIcon[app.status]"
                                >
                                    {{ myStatus(app).text }}
                                </StatusChip>
                                <StatusChip
                                    v-if="app.event.status === 'on_hold'"
                                    tone="warning"
                                >
                                    {{ $t("events.applied.on_hold") }}
                                </StatusChip>
                                <StatusChip
                                    v-else-if="app.event.status === 'cancelled'"
                                    tone="danger"
                                >
                                    {{ $t("events.applied.cancelled") }}
                                </StatusChip>
                            </div>

                            <h3 class="mt-1 font-semibold text-fg">
                                <Link
                                    :href="`/events/${app.event.id}`"
                                    prefetch
                                    class="hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                                    @click="morphTitle"
                                >
                                    {{ app.event.title }}
                                </Link>
                            </h3>
                            <p
                                class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-fg-muted"
                            >
                                <span>
                                    {{ timeOf(app.event.event_starts_at) }}–{{
                                        timeOf(app.event.event_ends_at)
                                    }}
                                </span>
                                <span v-if="app.event.location">{{
                                    app.event.location
                                }}</span>
                                <span
                                    v-if="app.event.category"
                                    class="inline-flex items-center gap-1.5"
                                >
                                    <span
                                        class="size-2 rounded-full"
                                        :class="categoryDot[app.event.category]"
                                        aria-hidden="true"
                                    />
                                    {{ categoryLabel[app.event.category] }}
                                </span>
                                <span
                                    v-if="!app.is_credited"
                                    class="font-medium text-fg"
                                >
                                    {{
                                        $t("events.applied.reward_points", {
                                            points: app.event.points_value,
                                        })
                                    }}
                                </span>
                            </p>

                            <p class="mt-1 text-xs text-fg-muted">
                                <span v-if="app.withdrawn_at">
                                    {{
                                        $t("events.applied.withdrawn_on", {
                                            date: shortDateTime(
                                                app.withdrawn_at,
                                            ),
                                        })
                                    }}
                                </span>
                                <span v-else-if="app.status === 'waitlisted'">
                                    {{
                                        $t(
                                            "events.applied.applied_waitlisted",
                                            {
                                                date: shortDateTime(
                                                    app.applied_at,
                                                ),
                                            },
                                        )
                                    }}
                                </span>
                                <span v-else-if="app.status === 'pending'">
                                    {{
                                        $t("events.applied.applied_pending", {
                                            date: shortDateTime(app.applied_at),
                                        })
                                    }}
                                </span>
                                <span v-else-if="app.status === 'accepted'">
                                    {{
                                        $t("events.applied.applied_accepted", {
                                            date: shortDateTime(app.applied_at),
                                        })
                                    }}
                                </span>
                                <span v-else-if="app.status === 'rejected'">
                                    {{
                                        $t(
                                            "events.applied.application_was_not_selected",
                                        )
                                    }}
                                </span>
                            </p>
                        </div>

                        <div
                            v-if="app.can_withdraw || app.can_reapply"
                            class="flex w-full items-center justify-end gap-2 sm:w-auto sm:self-center"
                        >
                            <!-- Leave event: the same words as on the event cards (Task #94) -->
                            <Btn
                                v-if="app.can_withdraw"
                                @click="promptWithdrawal(app)"
                            >
                                {{ actionWords.leave }}
                            </Btn>
                            <button
                                v-if="app.can_reapply"
                                type="button"
                                :disabled="reapplyingId === app.id"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-control bg-primary px-3 py-1.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:opacity-50"
                                @click="reapply(app)"
                            >
                                <RotateCcw class="size-4" />
                                {{
                                    reapplyingId === app.id
                                        ? $t("events.applied.sending")
                                        : applyLabels.again
                                }}
                            </button>
                        </div>
                    </li>
                </ul>
            </section>
        </div>

        <!-- Leave event dialog: the same as on the event cards (ApplyAction) -->
        <Modal
            v-if="withdrawingApp"
            :title="actionWords.leaveTitle"
            :busy="isWithdrawing"
            @close="cancelWithdrawal"
        >
            <p class="text-sm text-fg">
                {{
                    leaveText({
                        my_status: withdrawingApp.status,
                        application_type: withdrawingApp.event.application_type,
                    })
                }}
            </p>
            <template #footer>
                <Btn :disabled="isWithdrawing" @click="cancelWithdrawal">
                    {{ actionWords.stay }}
                </Btn>
                <Btn
                    variant="danger"
                    :loading="isWithdrawing"
                    @click="confirmWithdrawal"
                >
                    {{ actionWords.leave }}
                </Btn>
            </template>
        </Modal>
    </div>
</template>
