<script setup>
import { morphTitle } from "../../morph.js";
import { computed } from "vue";
import { MapPin, QrCode, Sparkles, Users } from "@lucide/vue";
import { Link } from "@inertiajs/vue3";
import StatusChip from "../StatusChip.vue";
import {
    categoryDot,
    categoryLabel,
    categorySoft,
} from "../../categoryColors.js";
import { fewPlacesLeft, myStatus, places } from "../../eventWords.js";

// One event in "All events" (Task #40), compact for phones (Sprint 5, U5): a date block, the
// title, time and place, then points and places. The student's own status replaces the general
// place information, so a card never says "You're in" and "join the waitlist" at once. How places
// are given and the organising area are on the event's page. The Apply button (Task #49) goes in
// the "actions" slot.
const props = defineProps({
    event: { type: Object, required: true },
    // The event form's live preview (Sprint 5, U8): no link, the event does not exist yet.
    preview: { type: Boolean, default: false },
});

// The student's own status in plain words (Task #94)
const status = computed(() => myStatus(props.event));
</script>

<template>
    <article
        class="relative flex gap-4 rounded-card border border-line bg-surface p-4 shadow-card focus-within:outline-2 focus-within:outline-ring sm:p-5"
    >
        <!-- The date, in the category's soft colour (N11) -->
        <div
            class="flex w-14 shrink-0 flex-col items-center self-start rounded-control px-1 py-2 text-center"
            :class="categorySoft[event.category] ?? 'bg-surface-muted text-fg'"
            aria-hidden="true"
        >
            <span class="text-xs font-semibold uppercase">{{
                event.date.month
            }}</span>
            <span class="text-2xl leading-tight font-bold tabular-nums">{{
                event.date.day
            }}</span>
            <span class="text-xs">{{ event.date.weekday }}</span>
        </div>

        <div class="flex min-w-0 flex-1 flex-col">
            <div class="flex flex-wrap items-center gap-2 text-xs font-medium">
                <span
                    v-if="event.tag || event.category"
                    class="inline-flex items-center gap-1.5 text-fg-muted"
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
                    {{ $t("events.catalog_card.surprise_event") }}
                </StatusChip>
                <StatusChip v-if="!event.is_open && !status" tone="neutral">
                    {{ $t("events.catalog_card.applications_closed") }}
                </StatusChip>
            </div>

            <h2 class="mt-1 text-base leading-snug font-semibold text-fg">
                <span v-if="preview">{{ event.title }}</span>
                <!-- The whole card opens the detail page; the link covers it. -->
                <Link
                    v-else
                    :href="`/events/${event.id}`"
                    prefetch
                    class="after:absolute after:inset-0 hover:underline focus-visible:outline-none"
                    @click="morphTitle"
                >
                    {{ event.title }}
                </Link>
            </h2>

            <dl class="mt-1 space-y-0.5 text-sm text-fg-muted">
                <div>
                    <dt class="sr-only">
                        {{ $t("events.catalog_card.when") }}
                    </dt>
                    <dd>{{ event.starts }}–{{ event.ends }}</dd>
                </div>
                <div v-if="event.location" class="flex items-center gap-1.5">
                    <dt class="sr-only">
                        {{ $t("events.catalog_card.location") }}
                    </dt>
                    <MapPin class="size-4 shrink-0" aria-hidden="true" />
                    <dd class="truncate">{{ event.location }}</dd>
                </div>
            </dl>

            <div
                class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm"
            >
                <span
                    class="inline-flex items-center rounded-full bg-medal-gold-soft px-2.5 py-0.5 font-semibold text-medal-gold-fg"
                >
                    {{
                        $t("events.catalog_card.points_text", {
                            points: event.points,
                        })
                    }}
                </span>
                <StatusChip v-if="status" :tone="status.tone">
                    {{ status.text }}
                </StatusChip>
                <span
                    v-else-if="!event.is_surprise"
                    class="inline-flex items-center gap-1.5"
                    :class="
                        fewPlacesLeft(event)
                            ? 'font-semibold text-warning-fg'
                            : 'text-fg-muted'
                    "
                    data-test="places"
                >
                    <Users class="size-4 shrink-0" aria-hidden="true" />
                    {{ places(event) }}
                </span>
                <span
                    v-if="event.qr_enabled"
                    class="inline-flex items-center gap-1 text-fg-muted"
                >
                    <QrCode class="size-4" aria-hidden="true" />
                    {{ $t("events.catalog_card.qr_attendance") }}
                </span>
            </div>

            <p
                v-if="event.is_open && !status"
                class="mt-2 text-xs text-fg-muted"
            >
                {{
                    $t("events.catalog_card.apply_by", {
                        date: event.applications_close,
                    })
                }}
            </p>

            <div class="relative z-10 mt-3 flex justify-end empty:hidden">
                <slot name="actions" :event="event" />
            </div>
        </div>
    </article>
</template>
