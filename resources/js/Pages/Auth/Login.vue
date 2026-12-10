<script setup>
import { onBeforeUnmount, onMounted, ref } from "vue";
import { Link, useForm, usePage } from "@inertiajs/vue3";
import { KeyRound } from "@lucide/vue";
import { Passkeys, ServerError, UserCancelledError } from "@laravel/passkeys";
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

// Sign in with a passkey (Sprint 5, U28): the phone's or laptop's screen lock instead of the
// password. Only on a secure page (https, or localhost); "Keep me signed in" counts here too.
const passkeySupported = Passkeys.isSupported();
const passkeyBusy = ref(false);
const passkeyError = ref("");

function signedIn(response) {
    // A full load, so the new session's pages and token start fresh.
    window.location.assign(response.redirect);
}

function explain(error) {
    if (error instanceof UserCancelledError) return "";
    if (error instanceof ServerError && error.status === 403) {
        return t("auth.passkey.refused");
    }
    return t("auth.passkey.failed");
}

async function signInWithPasskey() {
    passkeyBusy.value = true;
    passkeyError.value = "";
    try {
        signedIn(await Passkeys.verify({ remember: () => form.remember }));
    } catch (error) {
        passkeyError.value = explain(error);
    } finally {
        passkeyBusy.value = false;
    }
}

// Where the browser can, it also offers saved passkeys among the e-mail field's suggestions.
onMounted(async () => {
    if (!passkeySupported || !(await Passkeys.isAutofillSupported())) return;
    try {
        const response = await Passkeys.autofill({
            remember: () => form.remember,
        });
        if (response) signedIn(response);
    } catch (error) {
        passkeyError.value = explain(error);
    }
});
onBeforeUnmount(() => Passkeys.cancel());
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
                autocomplete="username webauthn"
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

        <template v-if="passkeySupported">
            <p
                class="flex items-center gap-3 text-xs text-fg-muted before:h-px before:flex-1 before:bg-line after:h-px after:flex-1 after:bg-line"
            >
                {{ $t("auth.passkey.or") }}
            </p>
            <button
                type="button"
                :disabled="passkeyBusy"
                class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-control border border-line bg-surface px-4 text-sm font-semibold text-fg hover:bg-surface-muted disabled:opacity-60"
                data-test="passkey-sign-in"
                @click="signInWithPasskey"
            >
                <KeyRound class="size-4" aria-hidden="true" />
                {{ $t("auth.passkey.button") }}
            </button>
            <p v-if="passkeyError" role="alert" class="text-sm text-danger-fg">
                {{ passkeyError }}
            </p>
        </template>
    </div>
</template>
