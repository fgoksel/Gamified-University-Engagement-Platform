<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { CheckCircle2, RefreshCw, ShieldCheck, Sun, Trophy } from "@lucide/vue";
import { t } from "../../i18n.js";
import { useWakeLock } from "../../composables/useWakeLock.js";

// My QR passport (Task #52): the student shows it, an organiser scans it with
// "Scan attendance". The code is signed and changes every 7 seconds (Task #100), in step
// with the server's clock, so a screenshot sent to someone else stops working at once.
defineOptions({ layout: { title: t("passport.my_qr_passport") } });

const props = defineProps({
    passport: { type: Object, required: true },
});

// The screen stays on while the passport is open, so it does not dim in the queue (Sprint 5, U4).
useWakeLock();

// Sprint 5 (U7): after an organiser scans this passport, the next refresh brings the credit and
// the student sees it on their own phone. Closing it shows the code again; a credit closed once
// is not shown again in this tab.
const SEEN_KEY = "passport-seen-credit";
const seen = ref(readSeen());
function readSeen() {
    try {
        return Number(sessionStorage.getItem(SEEN_KEY)) || 0;
    } catch {
        return 0;
    }
}
const success = computed(() => {
    const credit = props.passport.last_credit;
    return credit && credit.id !== seen.value ? credit : null;
});
function closeSuccess() {
    seen.value = props.passport.last_credit?.id ?? 0;
    try {
        sessionStorage.setItem(SEEN_KEY, String(seen.value));
    } catch {
        // Storage blocked: it is still closed for this visit.
    }
}

const secondsLeft = ref(props.passport.next_in);
let timer;
let loading = false;

function refresh() {
    if (loading) return;
    loading = true;
    router.reload({
        only: ["passport"],
        onSuccess: () => (secondsLeft.value = props.passport.next_in),
        // Offline for a moment: try again on the next tick.
        onError: () => (secondsLeft.value = 1),
        onFinish: () => (loading = false),
    });
}

onMounted(() => {
    timer = setInterval(() => {
        if (secondsLeft.value > 0) secondsLeft.value -= 1;
        if (secondsLeft.value <= 0) refresh();
    }, 1000);
});

onBeforeUnmount(() => clearInterval(timer));

// The ring around the code empties as the next code approaches.
const progress = computed(() =>
    Math.min(1, secondsLeft.value / props.passport.refresh_every),
);
</script>

<template>
    <div class="mx-auto max-w-md space-y-5">
        <!-- The moment after the scan, on the student's own phone (Sprint 5, U7) -->
        <section
            v-if="success"
            class="pop-in rounded-card border border-line bg-success-soft p-6 text-center shadow-card"
            role="status"
            data-test="passport-success"
        >
            <CheckCircle2
                class="mx-auto size-16 text-success-fg"
                :stroke-width="1.75"
                aria-hidden="true"
            />
            <p class="mt-3 text-xl font-semibold text-fg">
                {{
                    success.event
                        ? $t("passport.checked_in_at", { event: success.event })
                        : $t("passport.checked_in")
                }}
            </p>
            <p class="mt-1 text-3xl font-bold text-success-fg tabular-nums">
                {{ $t("passport.plus_points", { points: success.points }) }}
            </p>
            <div class="mt-5 flex flex-wrap justify-center gap-3">
                <Link
                    href="/leaderboards"
                    class="inline-flex min-h-11 items-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <Trophy class="size-5" aria-hidden="true" />
                    {{ $t("passport.see_my_rankings") }}
                </Link>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center rounded-control border border-line bg-surface px-4 text-sm font-medium text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    data-test="passport-success-close"
                    @click="closeSuccess"
                >
                    {{ $t("passport.show_code_again") }}
                </button>
            </div>
        </section>

        <section
            v-else
            class="rounded-card border border-line bg-surface p-6 text-center shadow-card"
        >
            <p class="text-lg font-semibold text-fg">{{ passport.name }}</p>
            <p
                v-if="passport.neptun_code"
                class="mt-1 font-mono text-sm tracking-widest text-fg-muted"
            >
                {{ passport.neptun_code }}
            </p>

            <!-- A brand frame (N11) around the code. Inside it, always black on white, also in
                 dark mode, so cameras read it. -->
            <div
                class="mx-auto mt-5 w-full max-w-xs rounded-2xl bg-linear-to-br from-primary to-primary-hover p-1.5 shadow-card"
                data-test="passport-frame"
            >
                <div class="rounded-xl bg-white p-3">
                    <img
                        :src="passport.image"
                        :alt="$t('passport.your_qr_passport')"
                        class="block h-auto w-full"
                    />
                </div>
            </div>

            <!-- Not a live region: a countdown read out every second would drown the screen
                 reader (Task #100). The tip below says the code changes every 7 seconds. -->
            <div
                class="mt-4 flex items-center justify-center gap-2 text-sm text-fg-muted"
            >
                <svg
                    class="size-5 -rotate-90 text-link"
                    viewBox="0 0 20 20"
                    aria-hidden="true"
                >
                    <circle
                        cx="10"
                        cy="10"
                        r="8"
                        fill="none"
                        stroke="currentColor"
                        stroke-opacity="0.25"
                        stroke-width="3"
                    />
                    <circle
                        cx="10"
                        cy="10"
                        r="8"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="3"
                        :stroke-dasharray="50.27"
                        :stroke-dashoffset="50.27 * (1 - progress)"
                    />
                </svg>
                {{
                    $t("passport.new_code_in", {
                        time: `${Math.max(secondsLeft, 0)}s`,
                    })
                }}
                <button
                    type="button"
                    class="ml-1 inline-flex min-h-11 items-center gap-1 rounded-control px-2 py-1 text-fg hover:bg-surface-muted"
                    @click="refresh"
                >
                    <RefreshCw class="size-3.5" />
                    {{ $t("passport.refresh_now") }}
                </button>
            </div>
        </section>

        <ul class="space-y-3 text-sm text-fg-muted">
            <li class="flex gap-3">
                <ShieldCheck class="mt-0.5 size-4 shrink-0 text-fg" />
                {{ $t("passport.show_this_to_the_organiser") }}
            </li>
            <li class="flex gap-3">
                <Sun class="mt-0.5 size-4 shrink-0 text-fg" />
                {{ $t("passport.turn_your_screen_brightness_up") }}
            </li>
        </ul>
    </div>
</template>
