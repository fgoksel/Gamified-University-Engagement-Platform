<script setup>
import { computed } from "vue";
import { CircleCheck, CircleX, Clock, Info } from "@lucide/vue";

// Small rounded label for a status (Task #91). The tones use the status tokens in
// app.css, which switch with the theme and pass WCAG AA in both. Use it instead of
// raw Tailwind colours. See docs/design-system.md.
//
// Sprint 5 (U20, P1): the colours mean something at a glance (green done, amber
// waiting, red stopped), and each tone has its own icon, so colour is never the
// only signal.
const props = defineProps({
    tone: {
        type: String,
        default: "neutral",
        validator: (value) =>
            ["success", "warning", "danger", "info", "neutral"].includes(value),
    },
    // Optional lucide icon shown before the text
    icon: { type: [Object, Function], default: null },
});

// Written out in full so Tailwind finds the classes when it scans the code
const tones = {
    success: "bg-success-soft text-success-fg",
    warning: "bg-warning-soft text-warning-fg",
    danger: "bg-danger-soft text-danger-fg",
    info: "bg-info-soft text-info-fg",
    neutral: "bg-surface-muted text-fg-muted",
};

const toneIcons = {
    success: CircleCheck,
    warning: Clock,
    danger: CircleX,
    info: Info,
    neutral: null,
};

const shownIcon = computed(() => props.icon ?? toneIcons[props.tone]);
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold"
        :class="tones[tone]"
    >
        <component
            :is="shownIcon"
            v-if="shownIcon"
            class="size-3.5 shrink-0"
            aria-hidden="true"
        />
        <slot />
    </span>
</template>
