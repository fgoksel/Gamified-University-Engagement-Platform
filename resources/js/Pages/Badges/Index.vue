<script setup>
import { Link } from "@inertiajs/vue3";
import { Award, Lock } from "@lucide/vue";
import EmptyState from "../../Components/EmptyState.vue";
import { badgeIcon } from "../../badgeIcons.js";
import { t } from "../../i18n.js";

// The badge gallery (Sprint 5, U13): the badges won, with the day, and the ones still to win from
// the events this student can see, each with how to win it and how rare it is.
defineOptions({ layout: { title: t("badges.gallery.title") } });

defineProps({
    // [{ id, name, description, icon, rarity, area, won_on }]
    won: { type: Array, required: true },
    // [{ id, name, description, icon, rarity, area, event_id, event_title, event_starts }]
    toWin: { type: Array, required: true },
});
</script>

<template>
    <div class="mx-auto max-w-5xl space-y-8">
        <section aria-labelledby="badges-won" class="space-y-3">
            <h2 id="badges-won" class="text-base font-semibold text-fg">
                {{ $tc("badges.gallery.won", won.length) }}
            </h2>
            <ul
                v-if="won.length"
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                data-test="badges-won"
            >
                <li
                    v-for="badge in won"
                    :key="badge.id"
                    class="flex gap-3 rounded-card border border-medal-gold bg-surface p-4 shadow-card"
                >
                    <span
                        class="flex size-12 shrink-0 items-center justify-center rounded-full bg-medal-gold-soft text-medal-gold-fg"
                        aria-hidden="true"
                    >
                        <component :is="badgeIcon(badge.icon)" class="size-6" />
                    </span>
                    <span class="min-w-0">
                        <span class="block font-semibold text-fg">{{
                            badge.name
                        }}</span>
                        <span
                            v-if="badge.description"
                            class="block text-sm text-fg-muted"
                            >{{ badge.description }}</span
                        >
                        <span class="mt-1 block text-xs text-fg-muted">{{
                            $t("badges.gallery.won_on", { date: badge.won_on })
                        }}</span>
                        <span
                            v-if="badge.rarity !== null"
                            class="block text-xs text-fg-muted"
                            >{{
                                $t("badges.gallery.rarity", {
                                    percent: badge.rarity,
                                    area: badge.area,
                                })
                            }}</span
                        >
                    </span>
                </li>
            </ul>
            <EmptyState v-else :icon="Award" :title="$t('badges.none_yet')">
                {{ $t("badges.gallery.none_won_text") }}
            </EmptyState>
        </section>

        <section
            v-if="toWin.length"
            aria-labelledby="badges-to-win"
            class="space-y-3"
        >
            <h2 id="badges-to-win" class="text-base font-semibold text-fg">
                {{ $t("badges.gallery.to_win") }}
            </h2>
            <ul
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                data-test="badges-to-win"
            >
                <li
                    v-for="badge in toWin"
                    :key="badge.id"
                    class="flex gap-3 rounded-card border border-dashed border-line bg-surface p-4"
                >
                    <span
                        class="relative flex size-12 shrink-0 items-center justify-center rounded-full bg-surface-muted text-fg-muted"
                        aria-hidden="true"
                    >
                        <component :is="badgeIcon(badge.icon)" class="size-6" />
                        <Lock
                            class="absolute -right-1 -bottom-1 size-4 rounded-full bg-surface p-0.5"
                        />
                    </span>
                    <span class="min-w-0">
                        <span class="block font-semibold text-fg">{{
                            badge.name
                        }}</span>
                        <span class="block text-sm text-fg">
                            {{
                                $t("badges.gallery.how_to_win", {
                                    event: badge.event_title,
                                    when: badge.event_starts,
                                })
                            }}
                        </span>
                        <span
                            v-if="badge.rarity !== null"
                            class="block text-xs text-fg-muted"
                            >{{
                                $t("badges.gallery.rarity", {
                                    percent: badge.rarity,
                                    area: badge.area,
                                })
                            }}</span
                        >
                        <Link
                            :href="`/events/${badge.event_id}`"
                            class="mt-1 inline-flex min-h-11 items-center text-sm font-medium text-link underline-offset-2 hover:underline"
                            >{{ $t("badges.gallery.see_event") }}</Link
                        >
                    </span>
                </li>
            </ul>
        </section>
    </div>
</template>
