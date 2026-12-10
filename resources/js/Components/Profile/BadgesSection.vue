<script setup>
import { Link } from "@inertiajs/vue3";
import BadgeList from "../Badges/BadgeList.vue";
import SettingsSection from "./SettingsSection.vue";

// The badges a student holds, all of them (Task #103, N10). Home shows the latest few.
defineProps({
    badges: { type: Array, required: true },
});
</script>

<template>
    <SettingsSection
        :title="$t('badges.profile_title')"
        :description="$t('badges.profile_description')"
    >
        <BadgeList v-if="badges.length > 0" :badges="badges" />
        <p v-else class="text-sm text-fg-muted" data-test="no-badges">
            {{ $t("badges.none_yet") }}
            <Link
                href="/badges"
                class="font-medium text-link underline focus-visible:outline-2 focus-visible:outline-ring"
                >{{ $t("empty.find_an_event_with_a_badge") }}</Link
            >
        </p>
    </SettingsSection>
</template>
