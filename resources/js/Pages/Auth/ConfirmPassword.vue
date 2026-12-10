<script setup>
import { Link, useForm } from "@inertiajs/vue3";
import Btn from "../../Components/Topics/Btn.vue";
import TextField from "../../Components/TextField.vue";
import { t } from "../../i18n.js";

// Asked before adding or removing a passkey (Sprint 5, U28), unless the password was typed in the
// last three hours. Afterwards it goes back to Profile.
defineOptions({
    layout: {
        title: t("auth.confirm.title"),
        description: t("auth.confirm.description"),
    },
});

const form = useForm({ password: "" });

function submit() {
    form.post("/confirm-password", {
        onFinish: () => form.reset("password"),
    });
}
</script>

<template>
    <div class="space-y-5">
        <form class="space-y-5" novalidate @submit.prevent="submit">
            <TextField
                v-model="form.password"
                :label="$t('auth.password')"
                type="password"
                autocomplete="current-password"
                :error="form.errors.password"
            />

            <Btn
                type="submit"
                variant="primary"
                block
                :loading="form.processing"
                >{{ $t("auth.confirm.submit") }}</Btn
            >
        </form>

        <Link
            href="/profile"
            class="text-sm font-medium text-link hover:underline"
        >
            {{ $t("auth.confirm.back") }}
        </Link>
    </div>
</template>
