<script setup>
import { computed } from "vue";
import { Link, router } from "@inertiajs/vue3";
import {
    Building2,
    CalendarClock,
    Copy,
    EyeOff,
    MapPin,
    PauseCircle,
    Pencil,
    Printer,
    QrCode,
    RotateCcw,
    ScanLine,
    Send,
    Trash2,
    Upload,
    Users,
    XCircle,
} from "@lucide/vue";
import MoreMenu from "../MoreMenu.vue";
import StatusChip from "../StatusChip.vue";
import { eventStatusTone } from "../../eventStatus.js";
import { categoryDot, categoryLabel } from "../../categoryColors.js";
import { t } from "../../i18n.js";

// One event on "Organized by me" (Task #37) with the actions its status allows.
const props = defineProps({
    event: { type: Object, required: true },
});

const emit = defineEmits(["cancel", "delete", "restore"]);

const statusLabel = {
    draft: t("events.organized_card.draft"),
    published: t("events.organized_card.published"),
    on_hold: t("events.organized_card.on_hold"),
    completed: t("events.organized_card.completed"),
    cancelled: t("events.organized_card.cancelled"),
};

const isOpen = computed(() =>
    ["draft", "published", "on_hold"].includes(props.event.status),
);

function post(action) {
    router.post(
        `/events/${props.event.id}/${action}`,
        {},
        { preserveScroll: true },
    );
}

// Sprint 5 (U3): one main action that follows the event's moment, two more beside it, the rest
// under "More". Put on hold, Cancel and Delete are only under More and keep their dialogs.
// Every action still follows the person's rights (can_*), as before.
const live = computed(() =>
    ["published", "completed"].includes(props.event.status),
);

const moment = computed(() => {
    const e = props.event;
    if (e.status === "draft") return "draft";
    if (e.status === "on_hold") return "on_hold";
    if (e.status === "cancelled") return "cancelled";
    if (e.status === "completed" || e.ended) return "after";
    return e.running ? "running" : "before";
});

const ORDER = {
    draft: ["publish", "edit", "duplicate", "delete"],
    before: [
        "applicants",
        "edit",
        "attendance_qr",
        "slips",
        "scan",
        "import",
        "duplicate",
        "hold",
        "cancel",
        "delete",
    ],
    running: [
        "attendance_qr",
        "scan",
        "applicants",
        "slips",
        "import",
        "edit",
        "duplicate",
        "hold",
        "cancel",
        "delete",
    ],
    after: [
        "import",
        "applicants",
        "attendance_qr",
        "scan",
        "slips",
        "edit",
        "duplicate",
    ],
    on_hold: ["restore", "edit", "duplicate", "cancel", "delete"],
    cancelled: ["duplicate"],
};

const actions = computed(() => {
    const e = props.event;
    const all = {
        publish: e.can_manage &&
            e.status === "draft" && {
                label: t("events.organized_card.publish"),
                icon: Send,
                run: () => post("publish"),
            },
        applicants: e.can_review &&
            live.value && {
                label: t("events.organized_card.applicants"),
                icon: Users,
                href: `/events/${e.id}/applicants`,
            },
        // Task #81: opens check-in and shows the live code full-screen. A completed event takes
        // check-ins until its points end date, like the import.
        attendance_qr: e.can_qr &&
            e.qr_enabled &&
            live.value && {
                label: t("events.organized_card.show_attendance_qr"),
                icon: QrCode,
                run: () => post("checkin/screen"),
                test: "attendance-qr",
            },
        scan: e.can_credit &&
            !e.is_hidden &&
            live.value && {
                label: t("events.organized_card.scan_attendance"),
                icon: ScanLine,
                href: `/events/${e.id}/scan`,
            },
        // Task #85: a completed event takes points until its points end date.
        import: e.can_credit &&
            live.value && {
                label: t("events.organized_card.give_points_by_import"),
                icon: Upload,
                href: `/events/${e.id}/points-import`,
            },
        // Task #84: printed slips for an event with no screen, and their log afterwards.
        slips: e.can_qr &&
            e.qr_enabled &&
            live.value && {
                label: t("events.organized_card.qr_codes"),
                icon: Printer,
                href: `/events/${e.id}/qr-codes`,
            },
        edit: e.can_edit && {
            label: t("common.edit"),
            icon: Pencil,
            href: `/events/${e.id}/edit`,
            test: "edit",
        },
        // Sprint 5 (U8): a new draft from this event, for a weekly lab.
        duplicate: e.can_duplicate && {
            label: t("events.organized_card.duplicate"),
            icon: Copy,
            href: `/events/create?from=${e.id}`,
            test: "duplicate",
        },
        restore: e.can_manage &&
            e.status === "on_hold" && {
                label: t("events.organized_card.restore"),
                icon: RotateCcw,
                run: () => emit("restore", e),
                test: "restore",
            },
        hold: e.can_manage &&
            e.status === "published" && {
                label: t("events.organized_card.put_on_hold"),
                icon: PauseCircle,
                run: () => post("hold"),
                danger: true,
            },
        cancel: e.can_manage &&
            isOpen.value && {
                label: t("events.organized_card.cancel_event"),
                icon: XCircle,
                run: () => emit("cancel", e),
                danger: true,
            },
        delete: e.can_manage &&
            e.can_delete && {
                label: t("common.delete"),
                icon: Trash2,
                run: () => emit("delete", e),
                danger: true,
                test: "delete",
            },
    };

    const available = ORDER[moment.value]
        .filter((key) => all[key])
        .map((key) => ({ key, ...all[key] }));
    const safe = available.filter((action) => !action.danger);

    return {
        main: safe[0] ?? null,
        side: safe.slice(1, 3),
        more: [
            ...safe.slice(3),
            ...available.filter((action) => action.danger),
        ],
    };
});

const mainClass =
    "inline-flex min-h-11 items-center justify-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring";
const sideClass =
    "inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line bg-surface px-3 text-sm font-medium text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring";
</script>

<template>
    <article
        class="rounded-card border border-line bg-surface p-5 shadow-card sm:p-6"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <StatusChip :tone="eventStatusTone[event.status]">
                        {{ statusLabel[event.status] }}
                    </StatusChip>
                    <StatusChip
                        v-if="event.is_hidden"
                        tone="info"
                        :icon="EyeOff"
                    >
                        {{ $t("events.organized_card.surprise_event") }}
                    </StatusChip>
                </div>
                <h2 class="mt-2 text-lg font-semibold text-fg">
                    {{ event.title }}
                </h2>
                <p class="mt-1 flex items-center gap-2 text-sm text-fg-muted">
                    <span
                        v-if="event.category"
                        class="size-2.5 shrink-0 rounded-full"
                        :class="categoryDot[event.category]"
                    />
                    <template v-if="event.tag || event.category">
                        {{ event.tag ?? categoryLabel[event.category] }} ·
                    </template>
                    {{
                        $t("events.organized_card.points_text", {
                            points: event.points,
                        })
                    }}
                </p>
            </div>

            <!-- One main action, two beside it, the rest under More (Sprint 5, U3) -->
            <div class="flex flex-wrap items-center gap-2" data-test="actions">
                <template v-if="actions.main">
                    <Link
                        v-if="actions.main.href"
                        :href="actions.main.href"
                        :class="mainClass"
                        :data-test="actions.main.test"
                    >
                        <component
                            :is="actions.main.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                        {{ actions.main.label }}
                    </Link>
                    <button
                        v-else
                        type="button"
                        :class="mainClass"
                        :data-test="actions.main.test"
                        @click="actions.main.run()"
                    >
                        <component
                            :is="actions.main.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                        {{ actions.main.label }}
                    </button>
                </template>
                <template v-for="action in actions.side" :key="action.key">
                    <Link
                        v-if="action.href"
                        :href="action.href"
                        :class="sideClass"
                        :data-test="action.test"
                    >
                        {{ action.label }}
                    </Link>
                    <button
                        v-else
                        type="button"
                        :class="sideClass"
                        :data-test="action.test"
                        @click="action.run()"
                    >
                        {{ action.label }}
                    </button>
                </template>
                <MoreMenu
                    v-if="actions.more.length"
                    :items="actions.more"
                    :label="$t('events.organized_card.more')"
                />
            </div>
        </div>

        <!-- Each item is a dt with its dd's straight inside one div (Task #61, WCAG 1.3.1).
             The dt holds the icon and a label for screen readers; the grid keeps the icon
             left of the values, as before. content-start keeps the values together when a
             neighbouring item is taller. -->
        <dl
            class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-4"
        >
            <div class="grid grid-cols-[auto_1fr] content-start gap-x-2">
                <dt>
                    <CalendarClock
                        class="mt-0.5 size-4 shrink-0 text-fg-muted"
                    />
                    <span class="sr-only">{{
                        $t("events.organized_card.when")
                    }}</span>
                </dt>
                <dd class="col-start-2 text-fg">
                    {{ event.starts }}–{{ event.ends }}
                </dd>
                <dd class="col-start-2 text-fg-muted">
                    {{
                        $t("events.organized_card.applications_close_on", {
                            date: event.applications_close,
                        })
                    }}
                </dd>
            </div>
            <div class="grid grid-cols-[auto_1fr] content-start gap-x-2">
                <dt>
                    <MapPin class="mt-0.5 size-4 shrink-0 text-fg-muted" />
                    <span class="sr-only">{{
                        $t("events.organized_card.location")
                    }}</span>
                </dt>
                <dd v-if="event.location" class="col-start-2 text-fg">
                    {{ event.location }}
                </dd>
                <dd v-else class="col-start-2 text-fg-muted">
                    {{ $t("events.organized_card.no_location_yet") }}
                </dd>
            </div>
            <div class="grid grid-cols-[auto_1fr] content-start gap-x-2">
                <dt>
                    <Building2 class="mt-0.5 size-4 shrink-0 text-fg-muted" />
                    <span class="sr-only">{{
                        $t("events.organized_card.areas")
                    }}</span>
                </dt>
                <dd class="col-start-2 text-fg">
                    {{ event.owning_topic }}
                </dd>
                <dd class="col-start-2 text-fg-muted">
                    {{
                        event.audience_topic
                            ? $t("events.organized_card.open_to_area", {
                                  area: event.audience_topic,
                              })
                            : $t("events.organized_card.invited_students_only")
                    }}
                </dd>
            </div>
            <div class="grid grid-cols-[auto_1fr] content-start gap-x-2">
                <dt>
                    <Users class="mt-0.5 size-4 shrink-0 text-fg-muted" />
                    <span class="sr-only">{{
                        $t("events.organized_card.places")
                    }}</span>
                </dt>
                <dd class="col-start-2 text-fg">
                    {{
                        $t("events.organized_card.places_taken_of", {
                            accepted: event.accepted,
                            capacity: event.capacity,
                        })
                    }}
                </dd>
                <dd class="col-start-2 text-fg-muted">
                    {{
                        $t("events.organized_card.waiting_how", {
                            count: event.waiting,
                            how:
                                event.application_type === "fcfs"
                                    ? $t("events.organized_card.first_come")
                                    : $t("events.organized_card.you_choose"),
                        })
                    }}
                </dd>
            </div>
            <div
                v-if="event.qr_enabled"
                class="grid grid-cols-[auto_1fr] content-start gap-x-2"
            >
                <dt>
                    <QrCode class="mt-0.5 size-4 shrink-0 text-fg-muted" />
                    <span class="sr-only">{{
                        $t("events.organized_card.attendance")
                    }}</span>
                </dt>
                <dd class="col-start-2 text-fg">
                    {{ $t("events.organized_card.qr_attendance") }}
                </dd>
            </div>
        </dl>

        <p
            v-if="event.status === 'cancelled' && event.cancellation_reason"
            class="mt-4 rounded-control bg-surface-muted px-3 py-2 text-sm text-fg-muted"
        >
            {{
                $t("events.organized_card.reason", {
                    reason: event.cancellation_reason,
                })
            }}
        </p>
    </article>
</template>
