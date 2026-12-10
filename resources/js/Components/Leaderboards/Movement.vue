<script setup>
import { ArrowDown, ArrowUp, Sparkle } from "@lucide/vue";

// Places climbed since last week (Sprint 5, U14, P2): only when the system admin turned it on, so
// the server sends "movement" then. Positive is up, negative down, null new on the board, 0 the same.
// A highlight, never a shame: a fall is shown quietly.
defineProps({
    movement: { type: Number, default: null },
});
</script>

<template>
    <span
        v-if="movement === null"
        class="inline-flex items-center gap-0.5 text-xs font-medium text-info-fg"
        :title="$t('leaderboards.movement.new')"
    >
        <Sparkle class="size-3" aria-hidden="true" />
        <span class="sr-only">{{ $t("leaderboards.movement.new") }}</span>
    </span>
    <span
        v-else-if="movement > 0"
        class="inline-flex items-center gap-0.5 text-xs font-semibold text-success-fg"
    >
        <ArrowUp class="size-3" aria-hidden="true" />
        <span aria-hidden="true">{{ movement }}</span>
        <span class="sr-only">{{
            $tc("leaderboards.movement.up", movement)
        }}</span>
    </span>
    <span
        v-else-if="movement < 0"
        class="inline-flex items-center gap-0.5 text-xs text-fg-muted"
    >
        <ArrowDown class="size-3" aria-hidden="true" />
        <span aria-hidden="true">{{ -movement }}</span>
        <span class="sr-only">{{
            $tc("leaderboards.movement.down", -movement)
        }}</span>
    </span>
</template>
