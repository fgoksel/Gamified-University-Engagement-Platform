<script setup>
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import Btn from "../Topics/Btn.vue";
import ConfirmDialog from "../ConfirmDialog.vue";
import TextField from "../TextField.vue";
import { useSend } from "../../composables/useSend.js";
import {
    DEFAULT_BADGE_ICON,
    badgeIcon,
    badgeIconName,
} from "../../badgeIcons.js";

// The badge of an event (Task #103, N10): everyone who gets the event's points gets it, once. It is
// made, changed and removed here, apart from the event form, so a badge can be added to an event that
// is already over: the students who got the points before receive it at once.
const props = defineProps({
    eventId: { type: Number, required: true },
    // { name, description, icon, holders }, or null when the event has no badge
    badge: { type: Object, default: null },
    // The icon keys to offer (Task #125), from the server's list
    icons: { type: Array, default: () => [] },
    // False for an event that can no longer be changed
    editable: { type: Boolean, default: true },
});

const form = useForm({
    name: props.badge?.name ?? "",
    description: props.badge?.description ?? "",
    icon: props.badge?.icon ?? DEFAULT_BADGE_ICON,
});

const url = computed(() => `/events/${props.eventId}/badge`);

function save() {
    form.put(url.value, { preserveScroll: true });
}

// Removing asks first, in the app's own dialog (Task #145)
const confirming = ref(false);
const { sending: removing, send } = useSend();

function remove() {
    send("delete", url.value, {
        preserveScroll: true,
        onFinish: () => (confirming.value = false),
    });
}
</script>

<template>
    <section
        class="rounded-card border border-line bg-surface p-5 shadow-card sm:p-6"
        aria-labelledby="event-badge"
        data-test="badge-card"
    >
        <h3 id="event-badge" class="text-base font-semibold text-fg">
            {{ $t("events.badge.title") }}
        </h3>
        <p class="mt-1 text-sm text-fg-muted">
            {{ $t("events.badge.intro") }}
        </p>

        <template v-if="!editable">
            <p class="mt-3 text-sm text-fg-muted">
                {{ $t("events.badge.the_event_cannot_change") }}
            </p>
            <p v-if="badge" class="mt-2 text-sm text-fg" data-test="badge-name">
                {{ badge.name }}
            </p>
        </template>

        <form v-else class="mt-4 space-y-4" novalidate @submit.prevent="save">
            <TextField
                v-model="form.name"
                :label="$t('events.badge.name')"
                required
                :error="form.errors.name"
            />
            <TextField
                v-model="form.description"
                :label="$t('events.badge.description')"
                optional
                :hint="$t('events.badge.description_hint')"
                :error="form.errors.description"
            />

            <!-- The icon beside the student's name on leaderboards and the hall screen (Task #125).
                 Native radios: arrow keys move between them, the name is read with each. -->
            <fieldset v-if="icons.length" aria-describedby="badge-icon-hint">
                <legend class="text-sm font-medium text-fg">
                    {{ $t("events.badge.icon") }}
                </legend>
                <p id="badge-icon-hint" class="mt-1 text-sm text-fg-muted">
                    {{ $t("events.badge.icon_hint") }}
                </p>
                <div
                    class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5"
                >
                    <label
                        v-for="key in icons"
                        :key="key"
                        class="flex min-h-11 cursor-pointer items-center gap-2 rounded-control border border-line bg-surface px-3 text-sm text-fg hover:bg-surface-muted has-[:checked]:border-primary has-[:checked]:bg-info-soft has-[:checked]:hover:bg-info-soft has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ring"
                        :data-test="`badge-icon-${key}`"
                    >
                        <input
                            v-model="form.icon"
                            type="radio"
                            name="badge-icon"
                            :value="key"
                            class="sr-only"
                        />
                        <component
                            :is="badgeIcon(key)"
                            class="size-5 shrink-0 text-medal-gold-fg"
                            aria-hidden="true"
                        />
                        {{ badgeIconName(key) }}
                    </label>
                </div>
                <p
                    v-if="form.errors.icon"
                    class="mt-1.5 text-sm text-danger-fg"
                    role="alert"
                >
                    {{ form.errors.icon }}
                </p>
            </fieldset>

            <p
                v-if="form.errors.badge"
                class="text-sm text-danger-fg"
                role="alert"
            >
                {{ form.errors.badge }}
            </p>
            <p
                v-if="badge"
                class="text-sm text-fg-muted"
                data-test="badge-holders"
            >
                {{ $tc("events.badge.holders", badge.holders) }}
            </p>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <Btn
                    v-if="badge"
                    data-test="badge-remove"
                    @click="confirming = true"
                >
                    {{ $t("events.badge.remove") }}
                </Btn>
                <Btn
                    variant="primary"
                    type="submit"
                    :loading="form.processing"
                    data-test="badge-save"
                >
                    {{
                        badge ? $t("events.badge.save") : $t("events.badge.add")
                    }}
                </Btn>
            </div>
        </form>

        <ConfirmDialog
            v-if="confirming"
            variant="destructive"
            :title="$t('events.badge.remove')"
            :confirm-label="$t('events.badge.remove')"
            :busy="removing"
            @confirm="remove"
            @close="confirming = false"
        >
            {{ $t("events.badge.remove_confirm") }}
        </ConfirmDialog>
    </section>
</template>
