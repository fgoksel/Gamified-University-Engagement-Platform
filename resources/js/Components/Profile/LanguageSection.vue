<script setup>
import LanguageSwitch from "../LanguageSwitch.vue";
import SettingsSection from "./SettingsSection.vue";

// English or Hungarian (Sprint 5, U10), saved to the account like the appearance.
</script>

<template>
    <SettingsSection
        :title="$t('profile.language.title')"
        :description="$t('profile.language.description')"
    >
        <LanguageSwitch full />
    </SettingsSection>
</template>
