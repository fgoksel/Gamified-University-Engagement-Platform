<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { Head } from "@inertiajs/vue3";
import { Pause, Play } from "@lucide/vue";
import Btn from "../../Components/Topics/Btn.vue";
import BadgeIcons from "../../Components/Badges/BadgeIcons.vue";
import Movement from "../../Components/Leaderboards/Movement.vue";
import { badgeIcon } from "../../badgeIcons.js";
import { medal } from "../../medals.js";
import { hallWords } from "../../leaderboardWords.js";
import { leaderboardColumnLabels } from "../../topicsLabels.js";

// The hall screen (Task #56): the leaderboards the system admin chose, one at a time, on a public display and
// without login. Each stays for its own seconds; the feed is read again after a full round, at
// most once a minute. When the server cannot be reached the last data simply stays up and the
// next round tries again, so nothing alarming ever shows in the hall. The display stays awake
// where the browser allows it.
const FEED = "/hall/leaderboards";
const REFRESH_MS = 60_000;
// A feed that hangs must not stop the rotation for long.
const TIMEOUT_MS = 8_000;

const boards = ref([]);
const index = ref(0);
const loaded = ref(false);
const paused = ref(false);

const board = computed(() => boards.value[index.value] ?? null);
// Sprint 5 (U15): the next events open to everyone, with a code that opens each one.
const events = ref([]);

// Places 1-3 stand on a podium; the rest follow in the table (Sprint 5, U15).
const podium = computed(() => {
    const rows = board.value?.rows ?? [];
    const [first, second, third] = rows;
    return [second, first, third].filter(Boolean);
});
const rest = computed(() => (board.value?.rows ?? []).slice(3));
const podiumHeight = { 1: "h-[16dvh]", 2: "h-[11dvh]", 3: "h-[8dvh]" };

// How long this board stays: a bar that fills, stopped while paused (off under reduced motion).
const progressStyle = computed(() =>
    paused.value || !board.value
        ? {}
        : {
              animationName: "hall-progress",
              animationDuration: String(board.value.seconds) + "s",
              animationTimingFunction: "linear",
              animationFillMode: "forwards",
          },
);

let timer = null;
let lastAsked = 0;
let unmounted = false;

async function load() {
    lastAsked = Date.now();
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), TIMEOUT_MS);

    try {
        const response = await fetch(FEED, {
            headers: { Accept: "application/json" },
            signal: controller.signal,
        });

        if (response.ok) {
            const data = await response.json();

            if (Array.isArray(data.leaderboards)) {
                boards.value = data.leaderboards;
                loaded.value = true;
            }
            if (Array.isArray(data.events)) {
                events.value = data.events;
            }
        }
    } catch {
        // Keep what is on screen; the next round asks again.
    } finally {
        clearTimeout(timeout);
    }
}

function schedule() {
    clearTimeout(timer);

    if (unmounted || paused.value) {
        return;
    }

    timer = board.value
        ? setTimeout(next, board.value.seconds * 1000)
        : setTimeout(lookAgain, REFRESH_MS);
}

async function next() {
    const roundOver = index.value >= boards.value.length - 1;

    if (roundOver && Date.now() - lastAsked >= REFRESH_MS) {
        await load();
    }

    index.value = roundOver ? 0 : index.value + 1;
    schedule();
}

// Nothing to show yet: the system admin may switch leaderboards on at any moment.
async function lookAgain() {
    await load();
    schedule();
}

function togglePause() {
    paused.value = !paused.value;
    schedule();
}

// A display in a hall must not dim. Also while paused. Hiding the page drops the lock, so it is
// asked for again on the way back. Without support, or when refused, the screen may simply dim.
let wakeLock = null;

async function keepAwake() {
    if (wakeLock !== null || !("wakeLock" in navigator) || document.hidden) {
        return;
    }

    try {
        const lock = await navigator.wakeLock.request("screen");

        if (unmounted) {
            lock.release().catch(() => {});
            return;
        }

        wakeLock = lock;
        lock.addEventListener("release", () => {
            if (wakeLock === lock) wakeLock = null;
        });
    } catch {
        // Not allowed here: nothing to tell the hall.
    }
}

// A projector reads best in the dark theme, whatever this browser chose before (Sprint 5, U15).
let wasDark = false;

onMounted(async () => {
    wasDark = document.documentElement.classList.contains("dark");
    document.documentElement.classList.add("dark");
    document.addEventListener("visibilitychange", keepAwake);
    keepAwake();
    await load();
    schedule();
});

onBeforeUnmount(() => {
    document.documentElement.classList.toggle("dark", wasDark);
    unmounted = true;
    clearTimeout(timer);
    document.removeEventListener("visibilitychange", keepAwake);
    wakeLock?.release().catch(() => {});
    wakeLock = null;
});
</script>

<template>
    <Head :title="hallWords.title" />
    <!-- Sized from the window, so it fits from a phone to 1920×1080 without scrolling; read from 3 m -->
    <main
        class="flex h-dvh flex-col overflow-hidden bg-canvas px-[4vw] py-[3dvh] text-[min(3.6dvh,4.5vw)] leading-tight text-fg"
    >
        <h1 v-if="!board" class="sr-only">{{ hallWords.title }}</h1>

        <p
            v-if="!board"
            class="m-auto text-center text-[1.5em] font-semibold"
            data-test="hall-empty"
        >
            {{ loaded ? hallWords.empty : hallWords.waiting }}
        </p>

        <div v-if="board" class="flex min-h-0 flex-1 gap-[3vw]">
            <Transition
                enter-active-class="motion-safe:transition-opacity motion-safe:duration-500"
                leave-active-class="motion-safe:transition-opacity motion-safe:duration-500"
                enter-from-class="opacity-0"
                leave-to-class="opacity-0"
                mode="out-in"
            >
                <section
                    :key="board.id"
                    class="flex min-h-0 flex-1 flex-col"
                    data-test="hall-board"
                >
                    <header class="mb-[2dvh]">
                        <h1 class="truncate text-[1.7em] font-semibold">
                            {{ board.name }}
                        </h1>
                        <p class="truncate text-fg-muted">{{ board.topic }}</p>
                    </header>

                    <!-- The podium: places 1-3 with their medals and badges -->
                    <ol
                        v-if="podium.length"
                        class="mb-[2dvh] grid grid-cols-3 items-end gap-[2vw]"
                        data-test="hall-podium"
                    >
                        <li
                            v-for="row in podium"
                            :key="row.position"
                            class="flex flex-col items-center text-center"
                        >
                            <span class="truncate text-[0.9em] font-semibold">
                                {{
                                    row[board.columns[board.columns.length - 1]]
                                }}
                            </span>
                            <BadgeIcons
                                :badges="row.badges"
                                size="hall"
                                class="mt-[0.3em]"
                            />
                            <span
                                class="mt-[0.4em] flex w-full flex-col items-center justify-start rounded-t-card pt-[1dvh] font-bold"
                                :class="[
                                    podiumHeight[row.rank] ?? 'h-[8dvh]',
                                    medal(row.rank)?.soft ??
                                        'bg-surface-muted text-fg',
                                ]"
                            >
                                <span class="text-[1.4em] tabular-nums">{{
                                    row.rank
                                }}</span>
                                <span class="text-[0.8em] tabular-nums">{{
                                    hallWords.pointsShort(row.points)
                                }}</span>
                                <Movement
                                    v-if="'movement' in row"
                                    :movement="row.movement"
                                />
                            </span>
                        </li>
                    </ol>

                    <table v-if="rest.length" class="w-full table-fixed">
                        <thead class="text-left text-[0.8em] text-fg-muted">
                            <tr class="h-[5dvh] border-b-2 border-line">
                                <th scope="col" class="w-[14%] font-medium">
                                    {{ hallWords.rank }}
                                </th>
                                <th
                                    v-for="column in board.columns"
                                    :key="column"
                                    scope="col"
                                    class="pr-[1vw] font-medium"
                                >
                                    {{ leaderboardColumnLabels[column] }}
                                </th>
                                <th
                                    scope="col"
                                    class="w-[18%] text-right font-medium"
                                >
                                    {{ hallWords.points }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in rest"
                                :key="row.position"
                                class="h-[6.2dvh] border-b border-line"
                            >
                                <td class="font-semibold tabular-nums">
                                    {{ row.rank }}
                                    <Movement
                                        v-if="'movement' in row"
                                        :movement="row.movement"
                                        class="ml-[0.3em]"
                                    />
                                </td>
                                <td
                                    v-for="(
                                        column, columnIndex
                                    ) in board.columns"
                                    :key="column"
                                    class="truncate pr-[1vw]"
                                >
                                    {{ row[column] }}
                                    <!-- Badges from this board's events (Task #125), also with names off -->
                                    <BadgeIcons
                                        v-if="
                                            columnIndex ===
                                            board.columns.length - 1
                                        "
                                        :badges="row.badges"
                                        size="hall"
                                        class="ml-[0.4em]"
                                    />
                                </td>
                                <td
                                    class="text-right font-semibold tabular-nums"
                                >
                                    {{ row.points }}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <p
                        v-if="!board.rows.length"
                        class="mt-[3dvh] text-fg-muted"
                    >
                        {{ hallWords.noPoints }}
                    </p>

                    <!-- The week's new badges, by Neptun code (Sprint 5, U15, P3) -->
                    <ul
                        v-if="board.badge_strip?.length"
                        class="mt-auto flex flex-wrap gap-x-[2vw] gap-y-[0.6dvh] border-t border-line pt-[1.5dvh] text-[0.75em]"
                        data-test="hall-badge-strip"
                    >
                        <li
                            v-for="(award, awardIndex) in board.badge_strip"
                            :key="awardIndex"
                            class="inline-flex items-center gap-[0.3em]"
                        >
                            <component
                                :is="badgeIcon(award.icon)"
                                class="size-[1.1em] text-medal-gold-fg"
                                aria-hidden="true"
                            />
                            {{
                                hallWords.earnedBadge(award.neptun, award.badge)
                            }}
                        </li>
                    </ul>
                </section>
            </Transition>

            <!-- Coming up: events open to everyone, a code opens each (Sprint 5, U15) -->
            <aside
                v-if="events.length"
                class="hidden w-[24vw] shrink-0 flex-col gap-[2dvh] lg:flex"
                data-test="hall-events"
            >
                <h2 class="text-[1em] font-semibold">
                    {{ hallWords.comingUp }}
                </h2>
                <div
                    v-for="item in events"
                    :key="item.id"
                    class="flex items-center gap-[1vw] rounded-card border border-line bg-surface p-[1dvh]"
                >
                    <img
                        :src="item.qr"
                        :alt="hallWords.scanToOpen(item.title)"
                        class="size-[11dvh] shrink-0 rounded bg-white p-1"
                    />
                    <span class="min-w-0 text-[0.75em]">
                        <span class="block truncate font-semibold">{{
                            item.title
                        }}</span>
                        <span class="block text-fg-muted">{{
                            item.starts
                        }}</span>
                        <span
                            v-if="item.location"
                            class="block truncate text-fg-muted"
                            >{{ item.location }}</span
                        >
                    </span>
                </div>
            </aside>
        </div>

        <footer
            v-if="board"
            class="mt-[1.5dvh] flex flex-col gap-[1dvh] text-[0.8em] text-fg-muted"
        >
            <!-- How long this board stays (Sprint 5, U15); decoration only -->
            <div
                class="h-[0.6dvh] w-full overflow-hidden rounded-full bg-surface-muted motion-reduce:hidden"
                aria-hidden="true"
            >
                <div
                    :key="`${board.id}-${index}`"
                    class="h-full origin-left scale-x-0 bg-primary"
                    :style="progressStyle"
                    data-test="hall-progress"
                />
            </div>
            <div class="flex items-center justify-between gap-4">
                <span data-test="hall-total">{{
                    hallWords.students(board.total)
                }}</span>
                <span class="flex shrink-0 items-center gap-4">
                    <span class="tabular-nums" data-test="hall-indicator">
                        {{ hallWords.position(index + 1, boards.length) }}
                    </span>
                    <Btn data-test="hall-pause" @click="togglePause">
                        <Play v-if="paused" class="size-4" aria-hidden="true" />
                        <Pause v-else class="size-4" aria-hidden="true" />
                        {{ paused ? hallWords.resume : hallWords.pause }}
                    </Btn>
                </span>
            </div>
        </footer>
    </main>
</template>
