<script setup>
import { useId } from "vue";
import { storeToRefs } from "pinia";
import { Monitor, Moon, Sun } from "@lucide/vue";
import { t } from "../../i18n.js";
import { useThemeStore } from "../../stores/theme.js";
import SettingsSection from "./SettingsSection.vue";

// Saved to the account, so it follows the user to every device. "Match my device" follows the
// phone's or computer's own light or dark setting (Sprint 5, U21).
const themeStore = useThemeStore();
const { theme } = storeToRefs(themeStore);

const name = useId();

const options = [
    { value: "light", label: t("profile.appearance.light"), icon: Sun },
    { value: "dark", label: t("profile.appearance.dark"), icon: Moon },
    { value: "system", label: t("profile.appearance.system"), icon: Monitor },
];
</script>

<template>
    <SettingsSection
        :title="$t('profile.appearance.title')"
        :description="$t('profile.appearance.description')"
    >
        <fieldset>
            <legend class="sr-only">
                {{ $t("profile.appearance.theme") }}
            </legend>
            <div class="grid max-w-lg gap-3 sm:grid-cols-3">
                <label
                    v-for="option in options"
                    :key="option.value"
                    class="flex min-h-11 cursor-pointer items-center gap-3 rounded-control border px-4 py-3 text-sm font-medium has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ring"
                    :class="
                        theme === option.value
                            ? 'border-primary bg-info-soft text-fg'
                            : 'border-line text-fg-muted hover:bg-surface-muted hover:text-fg'
                    "
                >
                    <input
                        type="radio"
                        :name="name"
                        :value="option.value"
                        :checked="theme === option.value"
                        class="sr-only"
                        @change="themeStore.chooseTheme(option.value)"
                    />
                    <component
                        :is="option.icon"
                        class="size-5"
                        :stroke-width="1.75"
                    />
                    {{ option.label }}
                </label>
            </div>
        </fieldset>
    </SettingsSection>
</template>
