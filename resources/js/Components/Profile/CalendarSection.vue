<script setup>
import { computed, ref } from "vue";
import { router } from "@inertiajs/vue3";
import { CalendarSync, Copy } from "@lucide/vue";
import Btn from "../Topics/Btn.vue";
import SettingsSection from "./SettingsSection.vue";

// The personal calendar feed (Sprint 5, U17): a secret link a phone or Outlook subscribes to once,
// which then always holds the events the person has a place at. A new link makes the old one stop.
const props = defineProps({
    // The https link while the feed is on, or null
    feed: { type: String, default: null },
});

const copied = ref(false);
const busy = ref(false);

// Calendar apps open a subscription from a webcal:// link.
const subscribe = computed(() =>
    props.feed ? props.feed.replace(/^https?:/, "webcal:") : null,
);

async function copy() {
    try {
        await navigator.clipboard.writeText(props.feed);
        copied.value = true;
        setTimeout(() => (copied.value = false), 3000);
    } catch {
        copied.value = false;
    }
}

function renew() {
    busy.value = true;
    router.post(
        "/profile/calendar-feed",
        {},
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
}

function turnOff() {
    busy.value = true;
    router.delete("/profile/calendar-feed", {
        preserveScroll: true,
        onFinish: () => (busy.value = false),
    });
}
</script>

<template>
    <SettingsSection
        :title="$t('profile.calendar.title')"
        :description="$t('profile.calendar.description')"
    >
        <div v-if="feed" class="space-y-3" data-test="calendar-feed">
            <label
                for="calendar-feed-link"
                class="block text-sm font-medium text-fg"
                >{{ $t("profile.calendar.link") }}</label
            >
            <div class="flex flex-wrap gap-2">
                <input
                    id="calendar-feed-link"
                    :value="feed"
                    readonly
                    class="min-h-11 min-w-0 flex-1 rounded-control border border-line bg-surface-muted px-3 font-mono text-xs text-fg"
                    @focus="$event.target.select()"
                />
                <Btn @click="copy">
                    <Copy class="size-4" aria-hidden="true" />
                    {{
                        copied
                            ? $t("profile.calendar.copied")
                            : $t("profile.calendar.copy")
                    }}
                </Btn>
            </div>
            <p class="text-sm text-fg-muted">
                {{ $t("profile.calendar.keep_it_secret") }}
            </p>
            <div class="flex flex-wrap gap-2">
                <a
                    :href="subscribe"
                    class="inline-flex min-h-11 items-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <CalendarSync class="size-4" aria-hidden="true" />
                    {{ $t("profile.calendar.subscribe") }}
                </a>
                <Btn :loading="busy" @click="renew">{{
                    $t("profile.calendar.new_link")
                }}</Btn>
                <Btn :loading="busy" @click="turnOff">{{
                    $t("profile.calendar.turn_off")
                }}</Btn>
            </div>
        </div>
        <Btn
            v-else
            variant="primary"
            :loading="busy"
            data-test="calendar-on"
            @click="renew"
        >
            <CalendarSync class="size-4" aria-hidden="true" />
            {{ $t("profile.calendar.turn_on") }}
        </Btn>
    </SettingsSection>
</template>
