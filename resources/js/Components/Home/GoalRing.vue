<script setup>
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import { Target } from "@lucide/vue";
import Btn from "../Topics/Btn.vue";
import { useSend } from "../../composables/useSend.js";

// A student's own points goal for the semester (Sprint 5, U26): optional and private, drawn as a
// ring. The ring is decoration; the same numbers are written beside it.
const props = defineProps({
    // { semester, points (null without a goal), earned }
    goal: { type: Object, required: true },
});

const editing = ref(false);
const form = useForm({ points: props.goal.points ?? 100 });

const share = computed(() =>
    props.goal.points ? Math.min(1, props.goal.earned / props.goal.points) : 0,
);
const reached = computed(
    () => props.goal.points !== null && props.goal.earned >= props.goal.points,
);
// The ring: a circle of radius 42 has a circumference of 2 × π × 42.
const CIRCUMFERENCE = 2 * Math.PI * 42;
const dash = computed(() => `${CIRCUMFERENCE * share.value} ${CIRCUMFERENCE}`);

function save() {
    form.put("/home/goal", {
        preserveScroll: true,
        onSuccess: () => (editing.value = false),
    });
}

const { sending, send } = useSend();

function remove() {
    send("delete", "/home/goal", { preserveScroll: true });
}
</script>

<template>
    <section
        class="flex flex-wrap items-center gap-4 rounded-card border border-line bg-surface p-4 shadow-card"
        aria-labelledby="goal-title"
        data-test="goal"
    >
        <svg
            v-if="goal.points"
            viewBox="0 0 100 100"
            class="size-20 shrink-0 -rotate-90"
            aria-hidden="true"
        >
            <circle
                cx="50"
                cy="50"
                r="42"
                fill="none"
                stroke-width="10"
                class="stroke-surface-muted"
            />
            <circle
                cx="50"
                cy="50"
                r="42"
                fill="none"
                stroke-width="10"
                stroke-linecap="round"
                :stroke-dasharray="dash"
                :class="reached ? 'stroke-success' : 'stroke-primary'"
            />
        </svg>
        <span
            v-else
            class="flex size-12 shrink-0 items-center justify-center rounded-full bg-surface-muted text-fg-muted"
            aria-hidden="true"
        >
            <Target class="size-6" />
        </span>

        <div class="min-w-0 flex-1">
            <h2 id="goal-title" class="font-semibold text-fg">
                {{ $t("home.goal.title", { semester: goal.semester }) }}
            </h2>
            <p v-if="goal.points && !editing" class="text-sm text-fg">
                {{
                    reached
                        ? $t("home.goal.reached", { points: goal.points })
                        : $t("home.goal.progress", {
                              earned: goal.earned,
                              points: goal.points,
                          })
                }}
            </p>
            <p v-else-if="!editing" class="text-sm text-fg-muted">
                {{ $t("home.goal.none") }}
            </p>

            <form
                v-if="editing"
                class="mt-2 flex flex-wrap items-end gap-2"
                @submit.prevent="save"
            >
                <label class="text-sm text-fg">
                    {{ $t("home.goal.points_label") }}
                    <input
                        v-model="form.points"
                        type="number"
                        min="1"
                        max="1000"
                        class="mt-1 block min-h-11 w-28 rounded-control border border-line bg-surface px-3 text-fg"
                    />
                </label>
                <Btn variant="primary" type="submit" :loading="form.processing">
                    {{ $t("common.save") }}
                </Btn>
                <Btn variant="ghost" @click="editing = false">
                    {{ $t("common.cancel") }}
                </Btn>
                <p
                    v-if="form.errors.points"
                    class="w-full text-sm text-danger-fg"
                    role="alert"
                >
                    {{ form.errors.points }}
                </p>
            </form>
        </div>

        <div v-if="!editing" class="flex flex-wrap gap-2">
            <Btn small @click="editing = true">
                {{ goal.points ? $t("home.goal.change") : $t("home.goal.set") }}
            </Btn>
            <Btn
                v-if="goal.points"
                variant="ghost"
                :loading="sending"
                @click="remove"
            >
                {{ $t("home.goal.remove") }}
            </Btn>
        </div>
    </section>
</template>
