<script setup>
import { ref } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { Flag } from "@lucide/vue";
import { badgeIcon } from "../../badgeIcons.js";

// Course challenges (Sprint 5, U27, P5): a shared goal for an area, with how far the area is and
// how far you are. Whoever makes the area's leaderboards sets and ends them here.
const props = defineProps({
    // [{ id, area, title, events_required, share_percent, ends_on, badge_name, badge_icon,
    //    achieved, students, reached, share, mine, can_manage }]
    challenges: { type: Array, required: true },
    // [{ id, title }]: where this person may set a challenge (empty: no form)
    areas: { type: Array, default: () => [] },
    icons: { type: Array, default: () => [] },
});

const adding = ref(false);
const form = useForm({
    topic_id: props.areas[0]?.id ?? "",
    title: "",
    events_required: 3,
    share_percent: 80,
    ends_on: "",
    badge_name: "",
    badge_icon: props.icons[0] ?? null,
});

function create() {
    form.post("/challenges", {
        preserveScroll: true,
        onSuccess: () => {
            adding.value = false;
            form.reset("title", "badge_name", "ends_on");
        },
    });
}

function end(challenge) {
    router.delete(`/challenges/${challenge.id}`, { preserveScroll: true });
}

// The bar fills towards the goal: reaching the goal's share fills it.
const fill = (challenge) =>
    Math.min(
        100,
        Math.round((100 * challenge.share) / challenge.share_percent),
    );
</script>

<template>
    <section
        v-if="challenges.length || areas.length"
        aria-labelledby="challenges-title"
        class="space-y-3"
        data-test="challenges"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2
                id="challenges-title"
                class="flex items-center gap-2 text-base font-semibold text-fg"
            >
                <Flag class="size-4" aria-hidden="true" />
                {{ $t("challenges.title") }}
            </h2>
            <button
                v-if="areas.length && !adding"
                type="button"
                class="inline-flex min-h-11 items-center rounded-control border border-line bg-surface px-3 text-sm font-medium text-fg hover:bg-surface-muted"
                @click="adding = true"
            >
                {{ $t("challenges.add") }}
            </button>
        </div>

        <form
            v-if="adding"
            class="grid gap-3 rounded-card border border-line bg-surface p-4 sm:grid-cols-2"
            data-test="challenge-form"
            @submit.prevent="create"
        >
            <label class="text-sm text-fg">
                {{ $t("challenges.area") }}
                <select
                    v-model="form.topic_id"
                    class="mt-1 block min-h-11 w-full rounded-control border border-line bg-surface px-3"
                >
                    <option
                        v-for="area in areas"
                        :key="area.id"
                        :value="area.id"
                    >
                        {{ area.title }}
                    </option>
                </select>
            </label>
            <label class="text-sm text-fg">
                {{ $t("challenges.name") }}
                <input
                    v-model="form.title"
                    maxlength="120"
                    class="mt-1 block min-h-11 w-full rounded-control border border-line bg-surface px-3"
                />
            </label>
            <label class="text-sm text-fg">
                {{ $t("challenges.events_required") }}
                <input
                    v-model="form.events_required"
                    type="number"
                    min="1"
                    max="20"
                    class="mt-1 block min-h-11 w-full rounded-control border border-line bg-surface px-3"
                />
            </label>
            <label class="text-sm text-fg">
                {{ $t("challenges.share_percent") }}
                <input
                    v-model="form.share_percent"
                    type="number"
                    min="10"
                    max="100"
                    class="mt-1 block min-h-11 w-full rounded-control border border-line bg-surface px-3"
                />
            </label>
            <label class="text-sm text-fg">
                {{ $t("challenges.ends_on") }}
                <input
                    v-model="form.ends_on"
                    type="date"
                    class="mt-1 block min-h-11 w-full rounded-control border border-line bg-surface px-3"
                />
            </label>
            <label class="text-sm text-fg">
                {{ $t("challenges.badge_name") }}
                <input
                    v-model="form.badge_name"
                    maxlength="60"
                    class="mt-1 block min-h-11 w-full rounded-control border border-line bg-surface px-3"
                />
            </label>
            <p
                v-if="Object.keys(form.errors).length"
                class="text-sm text-danger-fg sm:col-span-2"
                role="alert"
            >
                {{ Object.values(form.errors)[0] }}
            </p>
            <div class="flex gap-2 sm:col-span-2">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="inline-flex min-h-11 items-center rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover"
                >
                    {{ $t("challenges.save") }}
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center px-3 text-sm text-fg-muted hover:text-fg"
                    @click="adding = false"
                >
                    {{ $t("common.cancel") }}
                </button>
            </div>
        </form>

        <ul class="grid gap-3 sm:grid-cols-2">
            <li
                v-for="challenge in challenges"
                :key="challenge.id"
                class="rounded-card border border-line bg-surface p-4"
            >
                <div class="flex items-start gap-3">
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-full"
                        :class="
                            challenge.achieved
                                ? 'bg-medal-gold-soft text-medal-gold-fg'
                                : 'bg-surface-muted text-fg-muted'
                        "
                        aria-hidden="true"
                    >
                        <component
                            :is="badgeIcon(challenge.badge_icon)"
                            class="size-5"
                        />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-fg">
                            {{ challenge.title }}
                        </p>
                        <p class="text-xs text-fg-muted">
                            {{ challenge.area }}
                        </p>
                        <p class="mt-1 text-sm text-fg">
                            {{
                                $t("challenges.goal", {
                                    share: challenge.share_percent,
                                    events: challenge.events_required,
                                    date: challenge.ends_on,
                                    badge: challenge.badge_name,
                                })
                            }}
                        </p>
                    </div>
                </div>
                <div
                    class="mt-3 h-2 overflow-hidden rounded-full bg-surface-muted"
                    role="progressbar"
                    :aria-valuenow="challenge.share"
                    aria-valuemin="0"
                    :aria-valuemax="challenge.share_percent"
                    :aria-label="$t('challenges.progress_label')"
                >
                    <div
                        class="h-full rounded-full"
                        :class="
                            challenge.achieved ? 'bg-success' : 'bg-primary'
                        "
                        :style="{ width: fill(challenge) + '%' }"
                    />
                </div>
                <p class="mt-1 text-sm text-fg-muted">
                    {{
                        challenge.achieved
                            ? $t("challenges.reached", {
                                  badge: challenge.badge_name,
                              })
                            : $t("challenges.progress", {
                                  reached: challenge.reached,
                                  students: challenge.students,
                                  share: challenge.share,
                              })
                    }}
                </p>
                <p v-if="challenge.mine !== null" class="text-sm text-fg">
                    {{
                        $t("challenges.yours", {
                            done: Math.min(
                                challenge.mine,
                                challenge.events_required,
                            ),
                            events: challenge.events_required,
                        })
                    }}
                </p>
                <button
                    v-if="challenge.can_manage"
                    type="button"
                    class="mt-2 inline-flex min-h-11 items-center text-sm text-fg-muted hover:text-danger-fg"
                    @click="end(challenge)"
                >
                    {{ $t("challenges.end") }}
                </button>
            </li>
        </ul>
    </section>
</template>
