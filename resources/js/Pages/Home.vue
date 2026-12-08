<script setup>
import { usePowers } from "../composables/usePowers.js";
import ChallengesPanel from "../Components/Leaderboards/ChallengesPanel.vue";
import GoalRing from "../Components/Home/GoalRing.vue";
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import {
    ArrowRight,
    CalendarClock,
    CalendarDays,
    MapPin,
    Sparkles,
    Trophy,
    Users,
} from "@lucide/vue";
import AlertMessage from "../Components/AlertMessage.vue";
import BadgeList from "../Components/Badges/BadgeList.vue";
import FirstSteps from "../Components/Home/FirstSteps.vue";
import NextBadge from "../Components/Home/NextBadge.vue";
import NowCard from "../Components/Home/NowCard.vue";
import BoardBoxes from "../Components/Leaderboards/BoardBoxes.vue";
import YourPoints from "../Components/Leaderboards/YourPoints.vue";
import EmptyState from "../Components/EmptyState.vue";
import StatusChip from "../Components/StatusChip.vue";
import { categoryDot, categoryLabel, categorySoft } from "../categoryColors.js";
import { fewPlacesLeft, places } from "../eventWords.js";
import { t, tc } from "../i18n.js";
import { inFullWords, inWords } from "../timeWords.js";

// The student's home page (Task #92, 26 Oct, section 4): their points in total and per category
// (N7, 9 November), their leaderboards as boxes, starred first (leaderboards redesign,
// 9 November), the next event with a countdown, events open for applications and recent points.
// Each part links to the page that has all of it.
// Sprint 5: the Now card with the one next step comes first (U1), then the first steps of a new
// student (U23); the next badge to earn sits beside the badges (U13).
defineOptions({ layout: { title: t("home.title") } });

const props = defineProps({
    name: { type: String, default: "" },
    // { total, categories: [{ slug, points }], uncategorised }: "Your points" (N7)
    points: { type: Object, required: true },
    isStudent: { type: Boolean, default: true },
    // The boxes of the student's leaderboards, the highlighted ones first
    leaderboards: { type: Array, default: () => [] },
    highlightLimit: { type: Number, default: 5 },
    // The soonest event with a place: { id, title, starts, running, starts_in, ends_in, ... }
    next: { type: Object, default: null },
    open: { type: Array, default: () => [] },
    recent: { type: Array, default: () => [] },
    // The badges the student holds (Task #103, N10): how many, and the latest few
    badges: { type: Object, default: () => ({ total: 0, latest: [] }) },
    // Sprint 5: the Now card (U1), the next badge to earn (U13), first steps (U23)
    now: { type: Object, default: () => ({ kind: "empty" }) },
    next_badge: { type: Object, default: null },
    first_steps: { type: Object, default: null },
    // Sprint 5 (U26): { semester, points, earned } or null without an active semester
    goal: { type: Object, default: null },
    // Sprint 5 (U24, U25): whether the semester recap is switched on (P4)
    recap: { type: Boolean, default: false },
    // Sprint 5 (U27, P5): the running challenges of the student's areas
    challenges: { type: Array, default: () => [] },
});

const page = usePage();
// Task #171: someone who also runs events gets a way to their organiser day.
const { organises } = usePowers();

const firstName = computed(() => props.name.split(" ")[0] ?? "");

// Countdown: the server says how many seconds are left, so the browser's clock and
// time zone do not matter. One tick a minute is enough for "2 d 4 h" or "35 min".
const loadedAt = Date.now();
const clock = ref(loadedAt);
let timer = null;

onMounted(() => {
    timer = setInterval(() => (clock.value = Date.now()), 60_000);
});
onBeforeUnmount(() => clearInterval(timer));

const elapsed = computed(() => Math.floor((clock.value - loadedAt) / 1000));

const running = computed(
    () =>
        props.next !== null &&
        (props.next.running || props.next.starts_in - elapsed.value <= 0),
);
const over = computed(
    () => props.next !== null && props.next.ends_in - elapsed.value <= 0,
);

const countdown = computed(() => {
    if (!props.next || over.value) return null;
    if (running.value) {
        return {
            short: t("home.countdown.happening_now"),
            full: t("home.countdown.happening_now_ends_in", {
                time: inFullWords(props.next.ends_in - elapsed.value),
            }),
        };
    }
    const left = props.next.starts_in - elapsed.value;
    return {
        short: t("home.countdown.starts_in_short", { time: inWords(left) }),
        full: t("home.countdown.starts_in_full", { time: inFullWords(left) }),
    };
});

const linkClass =
    "inline-flex min-h-11 items-center gap-1 rounded-control text-sm font-medium text-link hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring";
</script>

<template>
    <div class="space-y-6">
        <!-- e.g. "You do not have permission to view this page." -->
        <AlertMessage v-if="page.props.flash?.error" type="error">
            {{ page.props.flash.error }}
        </AlertMessage>

        <!-- Welcome band in brand colours (N11, Task #126): the name and the total. Kept slim so the
             Now card below fits in the first screen of a phone (Sprint 5, U1). -->
        <header
            class="relative overflow-hidden rounded-card border border-line bg-linear-to-br from-band-from to-band-to px-5 py-4 shadow-card sm:px-6"
            data-test="welcome"
        >
            <Sparkles
                class="pointer-events-none absolute -top-3 -right-3 size-24 text-link opacity-15"
                :stroke-width="1.25"
                aria-hidden="true"
            />
            <div
                class="flex flex-wrap items-end justify-between gap-x-6 gap-y-1"
            >
                <h2 class="text-xl font-semibold text-fg sm:text-2xl">
                    {{
                        firstName
                            ? $t("home.hello_name", { name: firstName })
                            : $t("home.hello")
                    }}
                </h2>
                <p class="flex items-baseline gap-2">
                    <span
                        class="text-4xl leading-none font-bold text-link tabular-nums"
                        data-test="total"
                    >
                        {{ points.total }}
                    </span>
                    <span class="font-medium text-fg">{{
                        $t("home.points_in_total")
                    }}</span>
                </p>
            </div>
        </header>

        <!-- The one next step (Sprint 5, U1) -->
        <NowCard :now="now" />

        <!-- First steps of a new student (Sprint 5, U23) -->
        <FirstSteps v-if="first_steps" :steps="first_steps" />
        <!-- Task #171: someone who also runs events finds their day at /today -->
        <Link
            v-if="organises"
            href="/today"
            class="flex min-h-11 items-center justify-between gap-3 rounded-card border border-line bg-surface p-4 text-sm font-medium text-fg shadow-card hover:bg-surface-muted"
            data-test="today-link"
        >
            {{ $t("home.today_link") }}
            <span aria-hidden="true">→</span>
        </Link>
        <!-- Sprint 5 (U26): the student's own goal for the semester -->
        <GoalRing v-if="goal" :goal="goal" />
        <ChallengesPanel v-if="challenges.length" :challenges="challenges" />
        <!-- Sprint 5 (U24, U25, P4): the recap and the activity summary -->
        <Link
            v-if="recap"
            href="/recap"
            class="flex min-h-11 items-center justify-between gap-3 rounded-card border border-line bg-surface p-4 text-sm font-medium text-fg shadow-card hover:bg-surface-muted"
            data-test="recap-link"
        >
            {{ $t("recap.home_link") }}
            <span aria-hidden="true">→</span>
        </Link>

        <!-- The student's leaderboards, starred first (leaderboards redesign, 9 November) -->
        <section
            aria-labelledby="home-rankings"
            class="space-y-3"
            data-test="rankings"
        >
            <h3 id="home-rankings" class="text-base font-semibold text-fg">
                {{ $t("leaderboards.page.your_rankings") }}
            </h3>
            <BoardBoxes
                :leaderboards="leaderboards"
                :is-student="isStudent"
                mode="link"
                :hint="tc('leaderboards.own.highlight_hint', highlightLimit)"
            />
            <Link href="/leaderboards" :class="linkClass">
                {{ $t("home.see_the_leaderboards") }}
                <ArrowRight class="size-4" aria-hidden="true" />
            </Link>
        </section>

        <!-- Points per category, so a student sees where they are lacking (N7); an empty category
             links to its events (Sprint 5, U1) -->
        <YourPoints :points="points" :show-total="false" />

        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Next event -->
            <section
                aria-labelledby="home-next"
                class="rounded-card border border-line bg-surface p-5 shadow-card sm:p-6"
                data-test="next"
            >
                <h3 id="home-next" class="text-base font-semibold text-fg">
                    {{ $t("home.your_next_event") }}
                </h3>

                <div v-if="next && !over" class="mt-3">
                    <StatusChip
                        :tone="running ? 'success' : 'info'"
                        :icon="CalendarClock"
                    >
                        <span aria-hidden="true">{{ countdown.short }}</span>
                        <span class="sr-only">{{ countdown.full }}</span>
                    </StatusChip>

                    <h4 class="mt-1 text-lg font-semibold text-fg">
                        <Link
                            :href="`/events/${next.id}`"
                            class="inline-flex min-h-11 items-center rounded-control hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            {{ next.title }}
                        </Link>
                    </h4>

                    <dl class="mt-2 space-y-1 text-sm text-fg">
                        <div class="flex items-start gap-2">
                            <dt class="sr-only">{{ $t("home.when") }}</dt>
                            <CalendarDays
                                class="mt-0.5 size-4 shrink-0 text-fg-muted"
                                aria-hidden="true"
                            />
                            <dd>{{ next.starts }}</dd>
                        </div>
                        <div
                            v-if="next.location"
                            class="flex items-start gap-2"
                        >
                            <dt class="sr-only">{{ $t("home.where") }}</dt>
                            <MapPin
                                class="mt-0.5 size-4 shrink-0 text-fg-muted"
                                aria-hidden="true"
                            />
                            <dd>{{ next.location }}</dd>
                        </div>
                        <div class="flex items-start gap-2">
                            <dt class="sr-only">{{ $t("home.points") }}</dt>
                            <Trophy
                                class="mt-0.5 size-4 shrink-0 text-fg-muted"
                                aria-hidden="true"
                            />
                            <dd>
                                {{
                                    $t("home.points_2", { points: next.points })
                                }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <p v-else class="mt-3 text-sm text-fg-muted">
                    {{ $t("home.you_have_no_place_at") }}
                    <Link href="/events" :class="linkClass">{{
                        $t("home.find_an_event")
                    }}</Link>
                </p>
            </section>

            <!-- Recent points -->
            <section
                aria-labelledby="home-recent"
                class="rounded-card border border-line bg-surface p-5 shadow-card sm:p-6"
                data-test="recent"
            >
                <h3 id="home-recent" class="text-base font-semibold text-fg">
                    {{ $t("home.recent_points") }}
                </h3>

                <ul
                    v-if="recent.length > 0"
                    class="mt-3 divide-y divide-line text-sm"
                >
                    <li
                        v-for="row in recent"
                        :key="row.id"
                        class="flex items-center justify-between gap-3 py-2 first:pt-0"
                    >
                        <span class="min-w-0">
                            <span class="flex items-center gap-2 text-fg">
                                <span
                                    v-if="row.category"
                                    class="size-2 shrink-0 rounded-full"
                                    :class="categoryDot[row.category]"
                                    aria-hidden="true"
                                />
                                <span class="truncate">{{ row.event }}</span>
                            </span>
                            <span class="block text-fg-muted">
                                <template v-if="row.category">
                                    {{ categoryLabel[row.category] }} ·
                                </template>
                                {{ row.at }}
                                <template v-if="row.correction">
                                    {{ $t("home.correction") }}</template
                                >
                            </span>
                        </span>
                        <span
                            class="shrink-0 font-semibold text-fg tabular-nums"
                        >
                            {{ row.points > 0 ? `+${row.points}` : row.points }}
                        </span>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm text-fg-muted">
                    {{ $t("home.points_you_earn_at_events") }}
                </p>

                <Link
                    v-if="recent.length > 0"
                    href="/my-events"
                    :class="[linkClass, 'mt-2']"
                >
                    {{ $t("home.all_my_events") }}
                    <ArrowRight class="size-4" aria-hidden="true" />
                </Link>
            </section>
        </div>

        <!-- The next badge to earn (Sprint 5, U13) beside the ones already earned -->
        <div
            v-if="next_badge || badges.total > 0"
            class="grid gap-6"
            :class="next_badge && badges.total > 0 ? 'lg:grid-cols-2' : ''"
        >
            <NextBadge v-if="next_badge" :badge="next_badge" />
            <!-- The badges the student earned (Task #103, N10): a mark only, no points and no rank -->
            <section
                v-if="badges.total > 0"
                aria-labelledby="home-badges"
                class="rounded-card border border-line bg-surface p-5 shadow-card sm:p-6"
                data-test="badges"
            >
                <h3 id="home-badges" class="text-base font-semibold text-fg">
                    {{ $t("badges.your_badges") }}
                </h3>
                <BadgeList :badges="badges.latest" class="mt-3" />
                <Link
                    v-if="badges.total > badges.latest.length"
                    href="/profile#badges"
                    :class="[linkClass, 'mt-2']"
                >
                    {{ $t("badges.see_all", { count: badges.total }) }}
                    <ArrowRight class="size-4" aria-hidden="true" />
                </Link>
            </section>
        </div>

        <!-- Events open for applications -->
        <section aria-labelledby="home-open" data-test="open">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 id="home-open" class="text-base font-semibold text-fg">
                    {{ $t("home.open_for_applications") }}
                </h3>
                <Link href="/events" :class="linkClass">
                    {{ $t("home.all_events") }}
                    <ArrowRight class="size-4" aria-hidden="true" />
                </Link>
            </div>

            <ul
                v-if="open.length > 0"
                class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
            >
                <li
                    v-for="event in open"
                    :key="event.id"
                    class="relative flex flex-col rounded-card border border-line bg-surface p-5 pt-6 shadow-card focus-within:outline-2 focus-within:outline-ring"
                >
                    <!-- The category's colour along the top edge (N11) -->
                    <span
                        class="absolute inset-x-0 top-0 h-1 rounded-t-card"
                        :class="categoryDot[event.category] ?? 'bg-line'"
                        aria-hidden="true"
                    />
                    <span
                        v-if="event.tag || event.category"
                        class="inline-flex items-center gap-1.5 self-start rounded-full px-2.5 py-0.5 text-xs font-medium"
                        :class="
                            categorySoft[event.category] ??
                            'bg-surface-muted text-fg-muted'
                        "
                    >
                        <span
                            v-if="event.category"
                            class="size-2 rounded-full"
                            :class="categoryDot[event.category]"
                            aria-hidden="true"
                        />
                        {{ event.tag ?? categoryLabel[event.category] }}
                    </span>
                    <h4 class="mt-3 text-base font-semibold text-fg">
                        <!-- The whole card opens the event; the link covers it. -->
                        <Link
                            :href="`/events/${event.id}`"
                            class="after:absolute after:inset-0 hover:underline focus-visible:outline-none"
                        >
                            {{ event.title }}
                        </Link>
                    </h4>
                    <dl class="mt-3 space-y-1.5 text-sm text-fg">
                        <div class="flex items-start gap-2">
                            <dt class="sr-only">{{ $t("home.when_2") }}</dt>
                            <CalendarDays
                                class="mt-0.5 size-4 shrink-0 text-fg-muted"
                                aria-hidden="true"
                            />
                            <dd>
                                {{ event.starts }}
                                <span class="block text-fg-muted">
                                    {{
                                        $t("home.apply_by", {
                                            applications_close:
                                                event.applications_close,
                                        })
                                    }}
                                </span>
                            </dd>
                        </div>
                        <div class="flex items-start gap-2">
                            <dt class="sr-only">{{ $t("home.places") }}</dt>
                            <Users
                                class="mt-0.5 size-4 shrink-0"
                                :class="
                                    fewPlacesLeft(event)
                                        ? 'text-warning-fg'
                                        : 'text-fg-muted'
                                "
                                aria-hidden="true"
                            />
                            <dd
                                :class="
                                    fewPlacesLeft(event)
                                        ? 'font-semibold text-warning-fg'
                                        : ''
                                "
                            >
                                {{ places(event) }}
                            </dd>
                        </div>
                        <div class="flex items-start gap-2">
                            <dt class="sr-only">{{ $t("home.points_3") }}</dt>
                            <Trophy
                                class="mt-0.5 size-4 shrink-0 text-fg-muted"
                                aria-hidden="true"
                            />
                            <dd>
                                {{
                                    $t("home.points_4", {
                                        points: event.points,
                                    })
                                }}
                            </dd>
                        </div>
                    </dl>
                </li>
            </ul>

            <EmptyState
                v-else
                :icon="Sparkles"
                :title="$t('home.nothing_open_right_now')"
            >
                {{ $t("home.new_events_show_up_here") }}
                <template #action>
                    <Link
                        href="/events"
                        class="inline-flex min-h-11 items-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >{{ $t("empty.see_all_events") }}</Link
                    >
                </template>
            </EmptyState>
        </section>
    </div>
</template>
