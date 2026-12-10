<script setup>
import { computed } from "vue";
import { Head, Link } from "@inertiajs/vue3";
import {
    ArrowLeft,
    Building2,
    CalendarClock,
    CalendarPlus,
    ChevronRight,
    Clock,
    FolderTree,
    ListChecks,
    MapPin,
    Navigation,
    QrCode,
    Sparkles,
    Trophy,
    Users,
} from "@lucide/vue";
import { badgeIcon } from "../../badgeIcons.js";
import ApplyAction from "../../Components/Events/ApplyAction.vue";
import CheckinBanner from "../../Components/Events/CheckinBanner.vue";
import EventAccessPanel from "../../Components/Events/EventAccessPanel.vue";
import StatusChip from "../../Components/StatusChip.vue";
import { categoryDot, categoryLabel } from "../../categoryColors.js";
import { eventStatusLabel, eventStatusTone } from "../../eventStatus.js";
import { usePowers } from "../../composables/usePowers.js";
import { applicationType, myStatus, places } from "../../eventWords.js";
import { t } from "../../i18n.js";
import { pageTitle } from "../../pageTitle.js";

// One event's detail page, also reached by its direct URL (Task #40),
// with the Apply button (Task #49).
// The server only sends it when EventPolicy::view allows it.
defineOptions({ layout: { title: t("events.show.event") } });

const props = defineProps({
    event: { type: Object, required: true },
    // Where the event sits in the tree, from the top down: [{ id, title }] (Task #75)
    path: { type: Array, default: () => [] },
    // Everyone who can manage it, with where the right comes from; null for people who
    // only apply and may not see who has access (Task #75)
    managers: { type: Array, default: null },
});

// The student's own status in plain words (Task #94)
const status = computed(() => myStatus(props.event));

// People who earn points always get the action area (Apply, Undo, Leave event, Apply again),
// except after a rejection, when there is nothing left to do (Task #171: not the account type).
const { earnsPoints } = usePowers();

// Sprint 5 (U17): directions to the event's place in the phone's own maps app.
const mapsUrl = computed(() => {
    if (!props.event.location) {
        return null;
    }

    const url = new URL("https://www.google.com/maps/search/");
    url.searchParams.set("api", "1");
    url.searchParams.set("query", props.event.location);

    return url.toString();
});
const showActions = computed(
    () =>
        earnsPoints.value &&
        (props.event.can_apply ||
            (props.event.my_status && props.event.my_status !== "rejected")),
);
</script>

<template>
    <div class="mx-auto max-w-3xl space-y-6">
        <Head :title="pageTitle(event.title, $t('app.name'))" />
        <Link
            href="/events"
            class="inline-flex items-center gap-1 text-sm text-fg-muted hover:text-fg"
        >
            <ArrowLeft class="size-4" /> {{ $t("events.show.all_events") }}
        </Link>

        <!-- Task #82: while the organiser shows the attendance code, an accepted student is told to scan it.
             Check-in also works on a completed event, until its points end date. -->
        <CheckinBanner
            v-if="
                event.my_status === 'accepted' &&
                event.qr_enabled &&
                ['published', 'completed'].includes(event.status)
            "
            :event-id="event.id"
            :points="event.points"
        />

        <article
            class="rounded-card border border-line bg-surface p-5 shadow-card sm:p-8"
        >
            <div class="flex flex-wrap items-center gap-2 text-xs font-medium">
                <span
                    v-if="event.tag || event.category"
                    class="inline-flex items-center gap-1.5 rounded-full bg-surface-muted px-2.5 py-0.5 text-fg-muted"
                >
                    <span
                        v-if="event.category"
                        class="size-2 rounded-full"
                        :class="categoryDot[event.category]"
                    />
                    {{ event.tag ?? categoryLabel[event.category] }}
                </span>
                <StatusChip
                    v-if="event.is_surprise"
                    tone="info"
                    :icon="Sparkles"
                >
                    {{ $t("events.show.surprise_event") }}
                </StatusChip>
                <StatusChip
                    v-if="event.status !== 'published'"
                    :tone="eventStatusTone[event.status] ?? 'neutral'"
                    class="capitalize"
                >
                    {{ eventStatusLabel[event.status] }}
                </StatusChip>
                <StatusChip
                    v-else-if="!event.is_open && !event.is_surprise"
                    tone="neutral"
                >
                    {{ $t("events.show.applications_closed") }}
                </StatusChip>
            </div>

            <!-- The clicked title grows into this heading (Sprint 5, U30). -->
            <h2 class="morph-event-title mt-3 text-2xl font-semibold text-fg">
                {{ event.title }}
            </h2>

            <p v-if="status" class="mt-2">
                <StatusChip :tone="status.tone">{{ status.text }}</StatusChip>
            </p>

            <!-- What the student gets, and the event in their calendar (Sprint 5, U13 and U17) -->
            <div class="mt-4 flex flex-wrap items-center gap-2">
                <span
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-medal-gold-soft px-3 text-sm font-semibold text-medal-gold-fg"
                    data-test="reward"
                >
                    <Trophy class="size-4" aria-hidden="true" />
                    {{
                        $t("events.show.reward_points", {
                            points: event.points,
                        })
                    }}
                </span>
                <span
                    v-if="event.badge"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-medal-gold bg-surface px-3 text-sm font-medium text-medal-gold-fg"
                    data-test="reward-badge"
                >
                    <component
                        :is="badgeIcon(event.badge.icon)"
                        class="size-4"
                        aria-hidden="true"
                    />
                    {{
                        $t("events.show.and_the_badge", {
                            badge: event.badge.name,
                        })
                    }}
                </span>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
                <a
                    :href="`/events/${event.id}/calendar`"
                    class="inline-flex min-h-11 items-center gap-2 rounded-control border border-line bg-surface px-3 text-sm font-medium text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    data-test="add-to-calendar"
                >
                    <CalendarPlus class="size-4" aria-hidden="true" />
                    {{ $t("events.show.add_to_calendar") }}
                </a>
                <a
                    v-if="mapsUrl"
                    :href="mapsUrl"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex min-h-11 items-center gap-2 rounded-control border border-line bg-surface px-3 text-sm font-medium text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    data-test="open-in-maps"
                >
                    <Navigation class="size-4" aria-hidden="true" />
                    {{ $t("events.show.open_in_maps") }}
                </a>
            </div>

            <p class="mt-4 text-sm whitespace-pre-line text-fg">
                {{ event.description }}
            </p>

            <!-- Each item is a dt with its dd's straight inside one div, the shape a screen
                 reader reads as "label: value" (Task #61, WCAG 1.3.1). The icon sits in the dt
                 and the values are indented by its width, so the page looks the same. -->
            <dl class="mt-6 grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="flex items-start gap-2 text-fg-muted">
                        <CalendarClock class="mt-0.5 size-4 shrink-0" />
                        {{ $t("events.show.when") }}
                    </dt>
                    <dd class="pl-6 text-fg">
                        {{ event.when }}
                    </dd>
                </div>
                <div v-if="!event.is_surprise">
                    <dt class="flex items-start gap-2 text-fg-muted">
                        <Clock class="mt-0.5 size-4 shrink-0" />
                        {{ $t("events.show.applications_close") }}
                    </dt>
                    <dd class="pl-6 text-fg">
                        {{ event.applications_close_full }}
                    </dd>
                </div>
                <div v-if="event.location">
                    <dt class="flex items-start gap-2 text-fg-muted">
                        <MapPin class="mt-0.5 size-4 shrink-0" />
                        {{ $t("events.show.location") }}
                    </dt>
                    <dd class="pl-6 text-fg">
                        {{ event.location }}
                    </dd>
                </div>
                <div>
                    <dt class="flex items-start gap-2 text-fg-muted">
                        <Building2 class="mt-0.5 size-4 shrink-0" />
                        {{ $t("events.show.organised") }}
                    </dt>
                    <dd class="pl-6 text-fg">
                        {{ event.owning_topic }}
                    </dd>
                    <dd v-if="event.audience_topic" class="pl-6 text-fg-muted">
                        {{
                            $t("events.show.open_to", {
                                area: event.audience_topic,
                            })
                        }}
                    </dd>
                    <dd v-else class="pl-6 text-fg-muted">
                        {{ $t("events.show.invited_students_only") }}
                    </dd>
                </div>
                <div v-if="path.length" class="sm:col-span-2">
                    <dt class="flex items-start gap-2 text-fg-muted">
                        <FolderTree class="mt-0.5 size-4 shrink-0" />
                        {{ $t("events.show.path_in_the_tree") }}
                    </dt>
                    <dd class="pl-6 text-fg">
                        <ol
                            class="flex flex-wrap items-center gap-x-1 gap-y-1"
                            data-test="event-path"
                        >
                            <li
                                v-for="(node, index) in path"
                                :key="index"
                                class="flex items-center gap-1"
                            >
                                <ChevronRight
                                    v-if="index > 0"
                                    class="size-3.5 shrink-0 text-fg-muted"
                                    aria-hidden="true"
                                />
                                <span
                                    :class="
                                        index === path.length - 1
                                            ? 'font-medium'
                                            : 'text-fg-muted'
                                    "
                                    :aria-current="
                                        index === path.length - 1
                                            ? 'location'
                                            : undefined
                                    "
                                    >{{ node.title }}</span
                                >
                            </li>
                        </ol>
                    </dd>
                </div>
                <div v-if="!event.is_surprise">
                    <dt class="flex items-start gap-2 text-fg-muted">
                        <Users class="mt-0.5 size-4 shrink-0" />
                        {{ $t("events.show.places") }}
                    </dt>
                    <dd class="pl-6 text-fg">
                        {{ places(event) }}
                    </dd>
                </div>
                <div v-if="!event.is_surprise">
                    <dt class="flex items-start gap-2 text-fg-muted">
                        <ListChecks class="mt-0.5 size-4 shrink-0" />
                        {{ $t("events.show.how_places_are_given") }}
                    </dt>
                    <dd class="pl-6 text-fg">
                        {{ applicationType(event) }}
                    </dd>
                </div>
                <div>
                    <dt class="flex items-start gap-2 text-fg-muted">
                        <Trophy class="mt-0.5 size-4 shrink-0" />
                        {{ $t("events.show.points") }}
                    </dt>
                    <dd class="pl-6 text-fg">
                        {{
                            $t("events.show.points_given_until", {
                                points: event.points,
                                date: event.completion_deadline,
                            })
                        }}
                    </dd>
                </div>
                <div v-if="event.qr_enabled">
                    <dt class="flex items-start gap-2 text-fg-muted">
                        <QrCode class="mt-0.5 size-4 shrink-0" />
                        {{ $t("events.show.attendance") }}
                    </dt>
                    <dd class="pl-6 text-fg">
                        {{ $t("events.show.confirmed_with_a_qr_code") }}
                    </dd>
                </div>
            </dl>

            <!-- On a phone the action stays in reach above the bottom bar (Sprint 5, U5) -->
            <div
                v-if="showActions"
                class="sticky bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-20 -mx-5 mt-6 flex justify-end border-t border-line bg-surface px-5 py-4 sm:-mx-8 sm:px-8 lg:static lg:mx-0 lg:px-0 lg:pt-6 lg:pb-0"
                data-test="action-bar"
            >
                <ApplyAction :event="event" />
            </div>
        </article>

        <!-- Task #75: who can manage this event and where their right comes from -->
        <EventAccessPanel v-if="managers" :managers="managers" />
    </div>
</template>
