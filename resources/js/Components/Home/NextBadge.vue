<script setup>
import { Link } from "@inertiajs/vue3";
import { ArrowRight } from "@lucide/vue";
import { badgeIcon } from "../../badgeIcons.js";

// The next badge the student can earn (Sprint 5, U13): one from an event they have a place at,
// or else one they can still apply to. A badge never changes points or rank.
defineProps({
    // { name, description, icon, event_id, event, starts, how: "attend" | "apply" }
    badge: { type: Object, required: true },
});
</script>

<template>
    <section
        aria-labelledby="home-next-badge"
        class="flex gap-4 rounded-card border border-line bg-surface p-5 shadow-card sm:p-6"
        data-test="next-badge"
    >
        <span
            class="flex size-14 shrink-0 items-center justify-center rounded-full border-2 border-dashed border-medal-gold bg-medal-gold-soft text-medal-gold-fg"
            aria-hidden="true"
        >
            <component
                :is="badgeIcon(badge.icon)"
                class="size-7"
                :stroke-width="1.75"
            />
        </span>
        <div class="min-w-0">
            <h2 id="home-next-badge" class="text-sm font-medium text-fg-muted">
                {{ $t("home.next_badge.title") }}
            </h2>
            <p class="mt-0.5 text-lg font-semibold text-fg">{{ badge.name }}</p>
            <p class="mt-1 text-sm text-fg">
                {{
                    badge.how === "attend"
                        ? $t("home.next_badge.attend", {
                              event: badge.event,
                              starts: badge.starts,
                          })
                        : $t("home.next_badge.apply", {
                              event: badge.event,
                              starts: badge.starts,
                          })
                }}
            </p>
            <Link
                :href="`/events/${badge.event_id}`"
                prefetch
                class="mt-1 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-link hover:underline focus-visible:outline-2 focus-visible:outline-ring"
            >
                {{ $t("home.next_badge.see_event") }}
                <ArrowRight class="size-4" aria-hidden="true" />
            </Link>
        </div>
    </section>
</template>
