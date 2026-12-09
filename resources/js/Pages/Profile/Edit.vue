<script setup>
import AppearanceSection from "../../Components/Profile/AppearanceSection.vue";
import BadgesSection from "../../Components/Profile/BadgesSection.vue";
import CalendarSection from "../../Components/Profile/CalendarSection.vue";
import LanguageSection from "../../Components/Profile/LanguageSection.vue";
import NotificationsSection from "../../Components/Profile/NotificationsSection.vue";
import PasskeysSection from "../../Components/Profile/PasskeysSection.vue";
import PasswordSection from "../../Components/Profile/PasswordSection.vue";
import ProfileDataSection from "../../Components/Profile/ProfileDataSection.vue";
import { t } from "../../i18n.js";

// Profile Settings of teachers and students
defineOptions({ layout: { title: t("profile.title") } });

defineProps({
    profile: { type: Object, required: true },
    // The badges a student holds (Task #103); null for everyone who cannot earn any
    badges: { type: Array, default: null },
    // The personal calendar feed link while it is on (Sprint 5, U17)
    calendarFeed: { type: String, default: null },
    // Which kinds of message also come by e-mail (Sprint 5, U16): { reminders: true, ... }
    mailChoices: { type: Object, default: () => ({}) },
    // Passkeys (Sprint 5, U28): [{ id, name, authenticator, created, last_used }]
    passkeys: { type: Array, default: () => [] },
    // The password was typed in the last three hours, so adding a passkey does not ask for it
    passwordConfirmed: { type: Boolean, default: false },
});
</script>

<template>
    <div class="space-y-6">
        <ProfileDataSection :profile="profile" />
        <!-- "See all" on Home links here -->
        <div v-if="badges !== null" id="badges">
            <BadgesSection :badges="badges" />
        </div>
        <NotificationsSection :choices="mailChoices" />
        <CalendarSection :feed="calendarFeed" />
        <LanguageSection />
        <AppearanceSection />
        <PasswordSection />
        <PasskeysSection :passkeys="passkeys" :confirmed="passwordConfirmed" />
    </div>
</template>
