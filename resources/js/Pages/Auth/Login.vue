<script setup>
import { Link, useForm, usePage } from "@inertiajs/vue3";
import AlertMessage from "../../Components/AlertMessage.vue";
import PrimaryButton from "../../Components/PrimaryButton.vue";
import TextField from "../../Components/TextField.vue";
import { t } from "../../i18n.js";

// The login page is also the front door (Sprint 5, U23): the layout shows what students get
// beside the form.
defineOptions({
    layout: {
        title: t("auth.login.title"),
        description: t("auth.login.description"),
        welcome: true,
    },
});

const page = usePage();

// "Keep me signed in" (U4) is ticked by default: most students use their own phone. The hint
// says to untick it on a shared computer.
const form = useForm({
    email: "",
    password: "",
    remember: true,
});

function submit() {
    form.post("/login", {
        onFinish: () => form.reset("password"),
    });
}
</script>

<template>
    <div class="space-y-5">
        <AlertMessage v-if="page.props.flash?.success">
            {{ page.props.flash.success }}
        </AlertMessage>
        <AlertMessage v-if="page.props.flash?.error" type="error">
            {{ page.props.flash.error }}
        </AlertMessage>

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <TextField
                v-model="form.email"
                :label="$t('auth.email_address')"
                type="email"
                autocomplete="username"
                :error="form.errors.email"
            />

            <div>
                <TextField
                    v-model="form.password"
                    :label="$t('auth.password')"
                    type="password"
                    autocomplete="current-password"
                    :error="form.errors.password"
                />
                <div class="mt-2 text-right">
                    <Link
                        href="/forgot-password"
                        class="text-sm font-medium text-link hover:underline"
                    >
                        {{ $t("auth.login.forgot_password") }}
                    </Link>
                </div>
            </div>

            <label class="flex min-h-11 items-start gap-3 text-sm text-fg">
                <input
                    v-model="form.remember"
                    type="checkbox"
                    class="mt-0.5 size-4 accent-primary"
                    data-test="remember"
                />
                <span>
                    {{ $t("auth.login.remember") }}
                    <span class="block text-fg-muted">
                        {{ $t("auth.login.remember_hint") }}
                    </span>
                </span>
            </label>

            <PrimaryButton :loading="form.processing">{{
                $t("auth.login.submit")
            }}</PrimaryButton>
        </form>
    </div>
</template>
