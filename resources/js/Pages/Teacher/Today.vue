<script setup>
import { computed, ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import {
    ArrowRight,
    CalendarClock,
    CalendarDays,
    CalendarPlus,
    ClipboardList,
    FilePen,
    MapPin,
    Plus,
    QrCode,
    ScanLine,
    Trophy,
    Upload,
    UserCheck,
    Users,
} from "@lucide/vue";
import BoardBoxes from "../../Components/Leaderboards/BoardBoxes.vue";
import EmptyState from "../../Components/EmptyState.vue";
import { categoryDot } from "../../categoryColors.js";
import { t, tc } from "../../i18n.js";

// A teacher's Home (Sprint 5, U2): the day's work first. Today's events with one tap to start
// check-in, applicants who wait for a decision, points still to give, drafts, the next events and
// the last event's turnout. The leaderboards follow. Every list comes from the server
// (OrganiserToday), with the same events and rights as "Organized by me".
defineOptions({ layout: { title: t("today.title") } });

const props = defineProps({
    name: { type: String, default: "" },
    today: { type: Array, default: () => [] },
    decide: { type: Array, default: () => [] },
    drafts: { type: Object, default: () => ({ count: 0, items: [] }) },
    points_due: { type: Array, default: () => [] },
    upcoming: { type: Array, default: () => [] },
    turnout: { type: Object, default: null },
    isStudent: { type: Boolean, default: false },
    leaderboards: { type: Array, default: () => [] },
    highlightLimit: { type: Number, default: 5 },
});

const firstName = computed(() => props.name.split(" ")[0] ?? "");
const starting = ref(null);

// One tap: open check-in and go to the full-screen code (the same action as the event card).
function startCheckin(event) {
    starting.value = event.id;
    router.post(
        `/events/${event.id}/checkin/screen`,
        {},
        { onFinish: () => (starting.value = null) },
    );
}

function share(part, whole) {
    if (!whole) return 0;
    return Math.min(100, Math.round((part / whole) * 100));
}

const nothingDue = computed(
    () =>
        props.decide.length === 0 &&
        props.points_due.length === 0 &&
        props.drafts.count === 0,
);

const card =
    "rounded-card border border-line bg-surface p-5 shadow-card sm:p-6";
const primary =
    "inline-flex min-h-11 items-center justify-center gap-2 rounded-control bg-primary px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:opacity-60";
const secondary =
    "inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line bg-surface px-4 py-2 text-sm font-medium text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring";
const link =
    "inline-flex min-h-11 items-center gap-1 rounded-control text-sm font-medium text-link hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring";
</script>

<template>
    <div class="space-y-6">
        <!-- Greeting and the two things a teacher starts most often -->
        <header
            class="flex flex-wrap items-center justify-between gap-4 rounded-card border border-line bg-linear-to-br from-band-from to-band-to px-5 py-4 shadow-card sm:px-6"
        >
            <div>
                <h2 class="text-xl font-semibold text-fg sm:text-2xl">
                    {{
                        firstName
                            ? $t("home.hello_name", { name: firstName })
                            : $t("home.hello")
                    }}
                </h2>
                <p class="mt-1 text-sm text-fg-muted">
                    {{ $t("today.intro") }}
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                <Link href="/events/create" :class="primary">
                    <Plus class="size-5" aria-hidden="true" />
                    {{ $t("today.new_event") }}
                </Link>
                <Link href="/my-events" prefetch :class="secondary">
                    <ClipboardList class="size-5" aria-hidden="true" />
                    {{ $t("today.all_my_events") }}
                </Link>
            </div>
        </header>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <div class="space-y-6">
                <!-- Today: running now or later today -->
                <section
                    aria-labelledby="today-events"
                    :class="card"
                    data-test="today"
                >
                    <h2
                        id="today-events"
                        class="flex items-center gap-2 text-base font-semibold text-fg"
                    >
                        <CalendarClock
                            class="size-5 text-link"
                            aria-hidden="true"
                        />
                        {{ $t("today.today") }}
                    </h2>

                    <ul v-if="today.length" class="mt-4 space-y-4">
                        <li
                            v-for="event in today"
                            :key="event.id"
                            class="rounded-control border border-line p-4"
                            :data-test="`today-${event.id}`"
                        >
                            <div
                                class="flex flex-wrap items-start justify-between gap-2"
                            >
                                <div class="min-w-0">
                                    <p class="flex items-center gap-2">
                                        <span
                                            v-if="event.category"
                                            class="size-2.5 shrink-0 rounded-full"
                                            :class="categoryDot[event.category]"
                                            aria-hidden="true"
                                        />
                                        <Link
                                            :href="`/events/${event.id}`"
                                            prefetch
                                            class="font-semibold text-fg hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                                        >
                                            {{ event.title }}
                                        </Link>
                                    </p>
                                    <p
                                        class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-fg-muted"
                                    >
                                        <span class="flex items-center gap-1.5">
                                            <CalendarDays
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            {{ event.when }}
                                        </span>
                                        <span
                                            v-if="event.location"
                                            class="flex items-center gap-1.5"
                                        >
                                            <MapPin
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            {{ event.location }}
                                        </span>
                                    </p>
                                </div>
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                    :class="
                                        event.running
                                            ? 'bg-success-soft text-success-fg'
                                            : 'bg-info-soft text-info-fg'
                                    "
                                >
                                    {{
                                        event.running
                                            ? $t("today.running")
                                            : $t("today.later_today")
                                    }}
                                </span>
                            </div>

                            <!-- Turnout so far: checked in of accepted -->
                            <div class="mt-3">
                                <p
                                    class="flex items-center justify-between text-sm"
                                >
                                    <span class="text-fg-muted">{{
                                        $t("today.checked_in")
                                    }}</span>
                                    <span
                                        class="font-semibold text-fg tabular-nums"
                                    >
                                        {{
                                            $t("today.of_accepted", {
                                                count: event.checked_in,
                                                total: event.accepted,
                                            })
                                        }}
                                    </span>
                                </p>
                                <span
                                    class="mt-1.5 block h-2 overflow-hidden rounded-full bg-surface-muted"
                                    aria-hidden="true"
                                >
                                    <span
                                        class="block h-full rounded-full bg-success"
                                        :style="{
                                            width: `${share(event.checked_in, event.accepted)}%`,
                                        }"
                                    />
                                </span>
                            </div>

                            <div class="mt-4 flex flex-wrap gap-3">
                                <button
                                    v-if="event.can_qr"
                                    type="button"
                                    :class="primary"
                                    :disabled="starting === event.id"
                                    :data-test="`today-start-${event.id}`"
                                    @click="startCheckin(event)"
                                >
                                    <QrCode class="size-5" aria-hidden="true" />
                                    {{
                                        event.checkin_open
                                            ? $t("today.show_the_code")
                                            : $t("today.start_checkin")
                                    }}
                                </button>
                                <Link
                                    v-if="event.can_scan"
                                    :href="`/events/${event.id}/scan`"
                                    :class="secondary"
                                >
                                    <ScanLine
                                        class="size-5"
                                        aria-hidden="true"
                                    />
                                    {{ $t("today.scan_passports") }}
                                </Link>
                            </div>
                        </li>
                    </ul>
                    <EmptyState
                        v-else
                        class="mt-4"
                        :icon="CalendarPlus"
                        :title="$t('today.no_events_today')"
                    >
                        {{ $t("today.no_events_today_text") }}
                        <template #action>
                            <Link
                                href="/events/create"
                                class="inline-flex min-h-11 items-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >{{ $t("empty.new_event") }}</Link
                            >
                        </template>
                    </EmptyState>
                </section>

                <!-- Applicants waiting for the organiser's choice -->
                <section
                    v-if="decide.length"
                    aria-labelledby="today-decide"
                    :class="card"
                    data-test="decide"
                >
                    <h2
                        id="today-decide"
                        class="flex items-center gap-2 text-base font-semibold text-fg"
                    >
                        <UserCheck
                            class="size-5 text-warning-fg"
                            aria-hidden="true"
                        />
                        {{ $t("today.needs_your_choice") }}
                    </h2>
                    <ul class="mt-3 divide-y divide-line">
                        <li
                            v-for="event in decide"
                            :key="event.id"
                            class="flex flex-wrap items-center justify-between gap-3 py-3"
                        >
                            <span class="min-w-0">
                                <span class="block font-medium text-fg">{{
                                    event.title
                                }}</span>
                                <span class="block text-sm text-fg-muted">
                                    {{ event.when }} ·
                                    {{
                                        tc(
                                            "today.waiting_applicants",
                                            event.pending,
                                        )
                                    }}
                                </span>
                            </span>
                            <Link
                                :href="`/events/${event.id}/applicants`"
                                :class="secondary"
                            >
                                {{ $t("today.choose_students") }}
                            </Link>
                        </li>
                    </ul>
                </section>

                <!-- Points still to give before their deadline -->
                <section
                    v-if="points_due.length"
                    aria-labelledby="today-points"
                    :class="card"
                    data-test="points-due"
                >
                    <h2
                        id="today-points"
                        class="flex items-center gap-2 text-base font-semibold text-fg"
                    >
                        <Trophy
                            class="size-5 text-medal-gold-fg"
                            aria-hidden="true"
                        />
                        {{ $t("today.points_to_give") }}
                    </h2>
                    <ul class="mt-3 divide-y divide-line">
                        <li
                            v-for="event in points_due"
                            :key="event.id"
                            class="flex flex-wrap items-center justify-between gap-3 py-3"
                        >
                            <span class="min-w-0">
                                <span class="block font-medium text-fg">{{
                                    event.title
                                }}</span>
                                <span class="block text-sm text-fg-muted">
                                    {{
                                        $t("today.points_until", {
                                            until: event.until,
                                            count: event.credited,
                                            total: event.accepted,
                                        })
                                    }}
                                </span>
                            </span>
                            <Link
                                :href="`/events/${event.id}/points-import`"
                                :class="secondary"
                            >
                                <Upload class="size-5" aria-hidden="true" />
                                {{ $t("today.give_points") }}
                            </Link>
                        </li>
                    </ul>
                </section>

                <p
                    v-if="nothingDue && today.length === 0"
                    class="text-sm text-fg-muted"
                >
                    {{ $t("today.nothing_due") }}
                </p>
            </div>

            <div class="space-y-6">
                <!-- The last event's turnout -->
                <section
                    v-if="turnout"
                    aria-labelledby="today-turnout"
                    :class="card"
                    data-test="turnout"
                >
                    <h2
                        id="today-turnout"
                        class="text-base font-semibold text-fg"
                    >
                        {{ $t("today.last_turnout") }}
                    </h2>
                    <p class="mt-1 text-sm text-fg-muted">
                        {{ turnout.title }} · {{ turnout.when }}
                    </p>
                    <p class="mt-3 flex items-baseline gap-2">
                        <span
                            class="text-4xl leading-none font-bold text-link tabular-nums"
                        >
                            {{
                                $t("today.percent", {
                                    percent: share(
                                        turnout.checked_in,
                                        turnout.accepted,
                                    ),
                                })
                            }}
                        </span>
                        <span class="text-sm text-fg">
                            {{
                                $t("today.of_accepted_checked_in", {
                                    count: turnout.checked_in,
                                    total: turnout.accepted,
                                })
                            }}
                        </span>
                    </p>
                    <span
                        class="mt-3 block h-2 overflow-hidden rounded-full bg-surface-muted"
                        aria-hidden="true"
                    >
                        <span
                            class="block h-full rounded-full bg-success"
                            :style="{
                                width: `${share(turnout.checked_in, turnout.accepted)}%`,
                            }"
                        />
                    </span>
                </section>

                <!-- Drafts to finish and publish -->
                <section
                    v-if="drafts.count"
                    aria-labelledby="today-drafts"
                    :class="card"
                    data-test="drafts"
                >
                    <h2
                        id="today-drafts"
                        class="flex items-center gap-2 text-base font-semibold text-fg"
                    >
                        <FilePen
                            class="size-5 text-fg-muted"
                            aria-hidden="true"
                        />
                        {{ tc("today.drafts", drafts.count) }}
                    </h2>
                    <ul class="mt-2 divide-y divide-line">
                        <li
                            v-for="event in drafts.items"
                            :key="event.id"
                            class="flex items-center justify-between gap-3 py-2"
                        >
                            <span class="min-w-0">
                                <span
                                    class="block truncate font-medium text-fg"
                                    >{{ event.title }}</span
                                >
                                <span class="block text-sm text-fg-muted">{{
                                    event.when
                                }}</span>
                            </span>
                            <Link
                                :href="`/events/${event.id}/edit`"
                                :class="link"
                            >
                                {{ $t("today.finish_draft") }}
                            </Link>
                        </li>
                    </ul>
                    <Link href="/my-events?filter=drafts" :class="link">
                        {{ $t("today.all_drafts") }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </Link>
                </section>

                <!-- The next events after today -->
                <section
                    aria-labelledby="today-upcoming"
                    :class="card"
                    data-test="upcoming"
                >
                    <h2
                        id="today-upcoming"
                        class="text-base font-semibold text-fg"
                    >
                        {{ $t("today.coming_up") }}
                    </h2>
                    <ul
                        v-if="upcoming.length"
                        class="mt-2 divide-y divide-line"
                    >
                        <li
                            v-for="event in upcoming"
                            :key="event.id"
                            class="py-2"
                        >
                            <Link
                                :href="`/events/${event.id}`"
                                prefetch
                                class="inline-flex min-h-11 items-center font-medium text-fg hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                            >
                                {{ event.title }}
                            </Link>
                            <span
                                class="flex flex-wrap gap-x-4 text-sm text-fg-muted"
                            >
                                <span>{{ event.when }}</span>
                                <span class="flex items-center gap-1">
                                    <Users class="size-4" aria-hidden="true" />
                                    {{
                                        $t("today.places_taken", {
                                            count: event.accepted,
                                            total: event.capacity,
                                        })
                                    }}
                                </span>
                                <span v-if="event.waiting">{{
                                    tc("today.waiting", event.waiting)
                                }}</span>
                            </span>
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-sm text-fg-muted">
                        {{ $t("today.nothing_coming_up") }}
                    </p>
                </section>
            </div>
        </div>

        <!-- The teacher's leaderboards, as before -->
        <section aria-labelledby="today-boards" class="space-y-3">
            <h2 id="today-boards" class="text-base font-semibold text-fg">
                {{ $t("leaderboards.own.leaderboards") }}
            </h2>
            <BoardBoxes
                :leaderboards="leaderboards"
                :is-student="isStudent"
                mode="link"
                :hint="tc('leaderboards.own.highlight_hint', highlightLimit)"
            />
            <Link href="/leaderboards" :class="link">
                {{ $t("home.see_the_leaderboards") }}
                <ArrowRight class="size-4" aria-hidden="true" />
            </Link>
        </section>
    </div>
</template>
