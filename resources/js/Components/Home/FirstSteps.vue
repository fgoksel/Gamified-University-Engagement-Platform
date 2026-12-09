<script setup>
import { computed } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { CheckCircle2, Circle, X } from "@lucide/vue";
import { t } from "../../i18n.js";

// First steps for a new student (Sprint 5, U23). The server says which are done; the list goes
// away when all are done, or for good when the student closes it.
const props = defineProps({
    // { steps: [{ key, done }], done, total }
    steps: { type: Object, required: true },
});

const STEPS = {
    apply: { label: t("home.first_steps.apply"), href: "/events" },
    check_in: { label: t("home.first_steps.check_in"), href: "/scan" },
    pin: { label: t("home.first_steps.pin"), href: "/leaderboards" },
    photo: { label: t("home.first_steps.photo"), href: "/profile" },
};

const rows = computed(() =>
    props.steps.steps.map((step) => ({ ...step, ...STEPS[step.key] })),
);
const share = computed(() =>
    Math.round((props.steps.done / props.steps.total) * 100),
);

function dismiss() {
    router.post(
        "/home/first-steps/dismiss",
        {},
        { preserveScroll: true, preserveState: true },
    );
}
</script>

<template>
    <section
        aria-labelledby="home-first-steps"
        class="rounded-card border border-line bg-surface p-5 shadow-card sm:p-6"
        data-test="first-steps"
    >
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2
                    id="home-first-steps"
                    class="text-base font-semibold text-fg"
                >
                    {{ $t("home.first_steps.title") }}
                </h2>
                <p class="mt-1 text-sm text-fg-muted">
                    {{
                        $t("home.first_steps.progress", {
                            done: steps.done,
                            total: steps.total,
                        })
                    }}
                </p>
            </div>
            <button
                type="button"
                class="inline-flex size-11 shrink-0 items-center justify-center rounded-control text-fg-muted hover:bg-surface-muted hover:text-fg focus-visible:outline-2 focus-visible:outline-ring"
                :aria-label="$t('home.first_steps.hide')"
                data-test="first-steps-hide"
                @click="dismiss"
            >
                <X class="size-5" aria-hidden="true" />
            </button>
        </div>
        <span
            class="mt-3 block h-2 overflow-hidden rounded-full bg-surface-muted"
            aria-hidden="true"
        >
            <span
                class="block h-full rounded-full bg-primary"
                :style="{ width: `${share}%` }"
            />
        </span>
        <ul class="mt-3 grid gap-1 sm:grid-cols-2">
            <li v-for="row in rows" :key="row.key">
                <Link
                    v-if="!row.done"
                    :href="row.href"
                    class="flex min-h-11 items-center gap-3 rounded-control px-2 text-sm font-medium text-link hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-ring"
                >
                    <Circle class="size-5 shrink-0" aria-hidden="true" />
                    {{ row.label }}
                </Link>
                <span
                    v-else
                    class="flex min-h-11 items-center gap-3 px-2 text-sm text-fg-muted line-through"
                >
                    <CheckCircle2
                        class="size-5 shrink-0 text-success-fg"
                        aria-hidden="true"
                    />
                    <span class="sr-only">{{
                        $t("home.first_steps.done")
                    }}</span>
                    {{ row.label }}
                </span>
            </li>
        </ul>
    </section>
</template>
