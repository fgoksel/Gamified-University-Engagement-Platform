<script setup>
import { morphTitle } from "../../morph.js";
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import {
    CalendarCheck,
    CalendarClock,
    CalendarPlus,
    CheckCircle2,
    Compass,
    Hourglass,
    IdCard,
    MapPin,
    QrCode,
    Radio,
    Trophy,
} from "@lucide/vue";
import { badgeIcon } from "../../badgeIcons.js";
import {
    categoryDot,
    categoryLabel,
    categorySoft,
} from "../../categoryColors.js";
import { inFullWords, inWords } from "../../timeWords.js";

// The one next step at the top of the student's Home (Sprint 5, U1). The server picks the kind
// (StudentHome::now): check-in open, just checked in, happening now, soon, a deadline near,
// events to try, or nothing. Every kind has one main button.
const props = defineProps({
    now: { type: Object, required: true },
});

const event = computed(() => props.now.event ?? null);

const look = computed(
    () =>
        ({
            checkin: { icon: QrCode, tone: "bg-success-soft text-success-fg" },
            checked_in: {
                icon: CheckCircle2,
                tone: "bg-success-soft text-success-fg",
            },
            running: { icon: Radio, tone: "bg-info-soft text-info-fg" },
            soon: { icon: CalendarClock, tone: "bg-info-soft text-info-fg" },
            deadline: {
                icon: Hourglass,
                tone: "bg-warning-soft text-warning-fg",
            },
            explore: { icon: Compass, tone: "bg-info-soft text-info-fg" },
        })[props.now.kind] ?? {
            icon: CalendarCheck,
            tone: "bg-surface-muted text-fg-muted",
        },
);

const primary =
    "inline-flex min-h-11 items-center justify-center gap-2 rounded-control bg-primary px-4 py-2 text-sm font-semibold text-on-primary shadow-card hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring";
const secondary =
    "inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line bg-surface px-4 py-2 text-sm font-medium text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring";
</script>

<template>
    <section
        aria-labelledby="home-now"
        class="relative overflow-hidden rounded-card border border-line bg-surface p-5 shadow-card sm:p-6"
        :data-test="`now-${now.kind}`"
    >
        <div class="flex items-start gap-4">
            <span
                class="flex size-12 shrink-0 items-center justify-center rounded-card"
                :class="look.tone"
                aria-hidden="true"
            >
                <component :is="look.icon" class="size-6" :stroke-width="2" />
            </span>

            <div class="min-w-0 flex-1">
                <!-- Check-in is open: scan now -->
                <template v-if="now.kind === 'checkin'">
                    <h2 id="home-now" class="text-lg font-semibold text-fg">
                        {{
                            $t("home.now.checkin_title", { event: event.title })
                        }}
                    </h2>
                    <p class="mt-1 text-sm text-fg-muted">
                        {{
                            $t("home.now.checkin_text", {
                                points: event.points,
                            })
                        }}
                    </p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <Link
                            href="/scan"
                            :class="primary"
                            data-test="now-scan"
                        >
                            <QrCode class="size-5" aria-hidden="true" />
                            {{ $t("home.now.scan_the_code") }}
                        </Link>
                        <Link href="/passport" :class="secondary">
                            <IdCard class="size-5" aria-hidden="true" />
                            {{ $t("home.now.show_my_passport") }}
                        </Link>
                    </div>
                </template>

                <!-- Credited a moment ago -->
                <template v-else-if="now.kind === 'checked_in'">
                    <h2 id="home-now" class="text-lg font-semibold text-fg">
                        {{
                            $t("home.now.checked_in_title", {
                                event: event.title,
                            })
                        }}
                    </h2>
                    <p class="mt-1 text-sm text-fg-muted">
                        {{
                            $t("home.now.checked_in_text", {
                                points: event.points,
                            })
                        }}
                    </p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <Link href="/leaderboards" :class="primary">
                            <Trophy class="size-5" aria-hidden="true" />
                            {{ $t("home.now.see_your_rankings") }}
                        </Link>
                    </div>
                </template>

                <!-- An event with a place: on now, or within a day -->
                <template
                    v-else-if="now.kind === 'running' || now.kind === 'soon'"
                >
                    <h2 id="home-now" class="text-lg font-semibold text-fg">
                        <template v-if="now.kind === 'running'">
                            {{
                                $t("home.now.running_title", {
                                    event: event.title,
                                })
                            }}
                        </template>
                        <template v-else-if="event.today">
                            {{
                                $t("home.now.today_title", {
                                    event: event.title,
                                    time: event.start_time,
                                })
                            }}
                        </template>
                        <template v-else-if="event.tomorrow">
                            {{
                                $t("home.now.tomorrow_title", {
                                    event: event.title,
                                    time: event.start_time,
                                })
                            }}
                        </template>
                        <template v-else>
                            {{
                                $t("home.now.soon_title", {
                                    event: event.title,
                                    time: inWords(event.starts_in),
                                })
                            }}
                        </template>
                    </h2>
                    <ul
                        class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-fg"
                    >
                        <li class="flex items-center gap-1.5">
                            <CalendarClock
                                class="size-4 text-fg-muted"
                                aria-hidden="true"
                            />
                            <span>
                                <span class="sr-only">{{
                                    $t("home.when")
                                }}</span>
                                {{ event.when }}
                            </span>
                        </li>
                        <li
                            v-if="event.location"
                            class="flex items-center gap-1.5"
                        >
                            <MapPin
                                class="size-4 text-fg-muted"
                                aria-hidden="true"
                            />
                            <span>
                                <span class="sr-only">{{
                                    $t("home.where")
                                }}</span>
                                {{ event.location }}
                            </span>
                        </li>
                        <li class="flex items-center gap-1.5">
                            <Trophy
                                class="size-4 text-fg-muted"
                                aria-hidden="true"
                            />
                            {{ $t("home.points_2", { points: event.points }) }}
                        </li>
                    </ul>
                    <p
                        v-if="now.kind === 'running'"
                        class="mt-2 text-sm text-fg-muted"
                    >
                        <span aria-hidden="true">{{
                            $t("home.now.ends_in", {
                                time: inWords(event.ends_in),
                            })
                        }}</span>
                        <span class="sr-only">{{
                            $t("home.now.ends_in", {
                                time: inFullWords(event.ends_in),
                            })
                        }}</span>
                    </p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <Link
                            v-if="now.kind === 'running'"
                            href="/passport"
                            :class="primary"
                        >
                            <IdCard class="size-5" aria-hidden="true" />
                            {{ $t("home.now.show_my_passport") }}
                        </Link>
                        <Link
                            :href="`/events/${event.id}`"
                            prefetch
                            :class="
                                now.kind === 'running' ? secondary : primary
                            "
                        >
                            {{ $t("home.now.event_details") }}
                        </Link>
                        <a
                            v-if="now.kind === 'soon'"
                            :href="`/events/${event.id}/calendar`"
                            :class="secondary"
                            data-test="now-calendar"
                        >
                            <CalendarPlus class="size-5" aria-hidden="true" />
                            {{ $t("home.now.add_to_calendar") }}
                        </a>
                    </div>
                </template>

                <!-- Applications close soon at an event the student may join -->
                <template v-else-if="now.kind === 'deadline'">
                    <h2 id="home-now" class="text-lg font-semibold text-fg">
                        <span aria-hidden="true">{{
                            $t("home.now.deadline_title", {
                                time: inWords(event.closes_in),
                            })
                        }}</span>
                        <span class="sr-only">{{
                            $t("home.now.deadline_title", {
                                time: inFullWords(event.closes_in),
                            })
                        }}</span>
                    </h2>
                    <p class="mt-1 font-medium text-fg">{{ event.title }}</p>
                    <ul
                        class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-fg-muted"
                    >
                        <li>{{ event.when }}</li>
                        <li class="font-medium text-fg">
                            {{
                                $t("home.now.plus_points", {
                                    points: event.points,
                                })
                            }}
                        </li>
                    </ul>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <Link
                            :href="`/events/${event.id}`"
                            prefetch
                            :class="primary"
                        >
                            {{ $t("home.now.see_and_apply") }}
                        </Link>
                    </div>
                </template>

                <!-- Events to try, those of empty categories first (N7) -->
                <template v-else-if="now.kind === 'explore'">
                    <h2 id="home-now" class="text-lg font-semibold text-fg">
                        {{
                            now.categories.length
                                ? $t("home.now.explore_title")
                                : $t("home.now.open_title")
                        }}
                    </h2>
                    <p
                        v-if="now.categories.length"
                        class="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-fg-muted"
                    >
                        {{ $t("home.now.explore_text") }}
                        <span
                            v-for="slug in now.categories"
                            :key="slug"
                            class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="categorySoft[slug]"
                        >
                            <span
                                class="size-2 rounded-full"
                                :class="categoryDot[slug]"
                                aria-hidden="true"
                            />
                            {{ categoryLabel[slug] }}
                        </span>
                    </p>
                    <ul class="mt-3 divide-y divide-line">
                        <li
                            v-for="item in now.events"
                            :key="item.id"
                            class="flex items-center justify-between gap-3 py-2"
                        >
                            <span class="min-w-0">
                                <Link
                                    :href="`/events/${item.id}`"
                                    prefetch
                                    class="inline-flex min-h-11 items-center font-medium text-fg hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                                    @click="morphTitle"
                                >
                                    {{ item.title }}
                                </Link>
                                <span class="block text-sm text-fg-muted">
                                    {{ item.when }}
                                </span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2">
                                <component
                                    :is="badgeIcon(item.badge.icon)"
                                    v-if="item.badge"
                                    class="size-4 text-medal-gold-fg"
                                    aria-hidden="true"
                                />
                                <span
                                    v-if="item.category"
                                    class="size-2.5 rounded-full"
                                    :class="categoryDot[item.category]"
                                    aria-hidden="true"
                                />
                                <span
                                    class="text-sm font-semibold text-fg tabular-nums"
                                >
                                    {{
                                        $t("home.now.plus_points", {
                                            points: item.points,
                                        })
                                    }}
                                </span>
                            </span>
                        </li>
                    </ul>
                    <div class="mt-3 flex flex-wrap gap-3">
                        <Link
                            :href="
                                now.categories.length
                                    ? `/events?category=${now.categories[0]}`
                                    : '/events'
                            "
                            :class="primary"
                        >
                            {{ $t("home.now.find_more_events") }}
                        </Link>
                    </div>
                </template>

                <!-- Nothing to do -->
                <template v-else>
                    <h2 id="home-now" class="text-lg font-semibold text-fg">
                        {{ $t("home.now.empty_title") }}
                    </h2>
                    <p class="mt-1 text-sm text-fg-muted">
                        {{ $t("home.new_events_show_up_here") }}
                    </p>
                    <div class="mt-4">
                        <Link href="/events" :class="secondary">
                            {{ $t("home.now.browse_events") }}
                        </Link>
                    </div>
                </template>
            </div>
        </div>
    </section>
</template>
