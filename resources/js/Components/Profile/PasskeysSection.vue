<script setup>
import { ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { KeyRound, Trash2 } from "@lucide/vue";
import {
    Passkeys,
    PasskeyExistsError,
    ServerError,
    UserCancelledError,
} from "@laravel/passkeys";
import TextField from "../TextField.vue";
import SettingsSection from "./SettingsSection.vue";
import { t } from "../../i18n.js";

// Passkeys (Sprint 5, U28): sign in with the phone's or laptop's screen lock (fingerprint, face,
// PIN) instead of the password. Adding or removing one asks for the password first, unless it was
// typed in the last three hours.
defineProps({
    // [{ id, name, authenticator, created, last_used }]
    passkeys: { type: Array, required: true },
    // The password was typed lately, so adding a passkey does not ask for it again
    confirmed: { type: Boolean, default: false },
});

// Passkeys need a secure page: https, or this computer's own address (localhost).
const supported = Passkeys.isSupported();
const adding = ref(false);
const name = ref(t("profile.passkeys.default_name"));
const busy = ref(false);
const done = ref("");
const failed = ref("");

async function add() {
    busy.value = true;
    done.value = "";
    failed.value = "";
    try {
        await Passkeys.register({
            name: name.value.trim() || t("profile.passkeys.default_name"),
        });
        adding.value = false;
        done.value = t("profile.passkeys.added");
        router.reload({ only: ["passkeys"] });
    } catch (error) {
        // The password confirmation ran out meanwhile: confirm it, then come back.
        if (error instanceof ServerError && error.status === 423) {
            router.visit("/confirm-password");
            return;
        }
        if (error instanceof UserCancelledError) {
            failed.value = t("profile.passkeys.cancelled");
        } else if (error instanceof PasskeyExistsError) {
            failed.value = t("profile.passkeys.exists");
        } else {
            failed.value = t("profile.passkeys.failed");
        }
    } finally {
        busy.value = false;
    }
}

function remove(passkey) {
    router.delete(`/user/passkeys/${passkey.id}`, { preserveScroll: true });
}
</script>

<template>
    <SettingsSection
        :title="$t('profile.passkeys.title')"
        :description="$t('profile.passkeys.description')"
    >
        <div class="max-w-md space-y-4" data-test="passkeys">
            <ul
                v-if="passkeys.length"
                class="divide-y divide-line rounded-control border border-line"
            >
                <li
                    v-for="passkey in passkeys"
                    :key="passkey.id"
                    class="flex items-center gap-3 p-3"
                >
                    <KeyRound
                        class="size-5 shrink-0 text-fg-muted"
                        aria-hidden="true"
                    />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium text-fg">
                            {{ passkey.name }}
                        </p>
                        <p
                            v-if="passkey.authenticator"
                            class="text-xs text-fg-muted"
                        >
                            {{ passkey.authenticator }}
                        </p>
                        <p class="text-xs text-fg-muted">
                            {{
                                passkey.last_used
                                    ? $t("profile.passkeys.added_and_used", {
                                          added: passkey.created,
                                          used: passkey.last_used,
                                      })
                                    : $t("profile.passkeys.added_on", {
                                          added: passkey.created,
                                      })
                            }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center gap-1 rounded-control px-3 text-sm text-fg-muted hover:bg-surface-muted hover:text-danger-fg"
                        :aria-label="
                            $t('profile.passkeys.remove_label', {
                                name: passkey.name,
                            })
                        "
                        @click="remove(passkey)"
                    >
                        <Trash2 class="size-4" aria-hidden="true" />
                        {{ $t("profile.passkeys.remove") }}
                    </button>
                </li>
            </ul>
            <p v-else class="text-sm text-fg-muted">
                {{ $t("profile.passkeys.none") }}
            </p>

            <p v-if="!supported" class="text-sm text-fg-muted">
                {{ $t("profile.passkeys.not_supported") }}
            </p>
            <template v-else>
                <Link
                    v-if="!confirmed"
                    href="/confirm-password"
                    class="inline-flex min-h-11 items-center rounded-control border border-line bg-surface px-4 text-sm font-medium text-fg hover:bg-surface-muted"
                    data-test="passkey-confirm-first"
                >
                    {{ $t("profile.passkeys.add") }}
                </Link>
                <button
                    v-else-if="!adding"
                    type="button"
                    class="inline-flex min-h-11 items-center rounded-control border border-line bg-surface px-4 text-sm font-medium text-fg hover:bg-surface-muted"
                    @click="adding = true"
                >
                    {{ $t("profile.passkeys.add") }}
                </button>
                <form v-else class="space-y-3" @submit.prevent="add">
                    <TextField
                        v-model="name"
                        :label="$t('profile.passkeys.name_label')"
                        :hint="$t('profile.passkeys.name_hint')"
                    />
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="submit"
                            :disabled="busy"
                            class="inline-flex min-h-11 items-center rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover disabled:opacity-60"
                        >
                            {{ $t("profile.passkeys.create") }}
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
            </template>

            <p v-if="done" role="status" class="text-sm text-success-fg">
                {{ done }}
            </p>
            <p v-if="failed" role="alert" class="text-sm text-danger-fg">
                {{ failed }}
            </p>
        </div>
    </SettingsSection>
</template>
