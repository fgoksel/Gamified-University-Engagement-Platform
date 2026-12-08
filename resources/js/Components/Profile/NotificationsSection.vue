<script setup>
import { useForm } from "@inertiajs/vue3";
import SettingsSection from "./SettingsSection.vue";
import { t } from "../../i18n.js";

// One e-mail switch per kind of message (Sprint 5, U16). Everything still reaches the
// Notifications page; a switch only says whether it also comes by e-mail.
const props = defineProps({
    // { reminders, checkin, decisions, messages, added }: true when it also comes by e-mail
    choices: { type: Object, required: true },
});

const kinds = [
    { key: "reminders", label: t("profile.notifications.reminders") },
    { key: "checkin", label: t("profile.notifications.checkin") },
    { key: "decisions", label: t("profile.notifications.decisions") },
    { key: "messages", label: t("profile.notifications.messages") },
    { key: "added", label: t("profile.notifications.added") },
];

const form = useForm(
    Object.fromEntries(
        kinds.map((kind) => [kind.key, !!props.choices[kind.key]]),
    ),
);

function save() {
    form.put("/profile/notifications", { preserveScroll: true });
}
</script>

<template>
    <SettingsSection
        :title="$t('profile.notifications.title')"
        :description="$t('profile.notifications.description')"
    >
        <form class="space-y-3" data-test="mail-choices" @submit.prevent="save">
            <fieldset class="space-y-2">
                <legend class="sr-only">
                    {{ $t("profile.notifications.title") }}
                </legend>
                <label
                    v-for="kind in kinds"
                    :key="kind.key"
                    class="flex min-h-11 items-center gap-3 text-sm text-fg"
                >
                    <input
                        v-model="form[kind.key]"
                        type="checkbox"
                        class="size-4"
                    />
                    {{ kind.label }}
                </label>
            </fieldset>
            <button
                type="submit"
                :disabled="form.processing || !form.isDirty"
                class="inline-flex min-h-11 items-center rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover disabled:opacity-60"
            >
                {{ $t("common.save") }}
            </button>
        </form>
    </SettingsSection>
</template>
