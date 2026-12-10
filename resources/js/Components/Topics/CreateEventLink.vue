<script setup>
import { CalendarPlus } from "@lucide/vue";
import Btn from "./Btn.vue";

// "Create event here" (Task #73): opens the Event Form with this topic chosen.
defineProps({
    topicId: { type: Number, required: true },
    primary: { type: Boolean, default: false },
});
</script>

<template>
    <Btn
        :href="`/events/create?area=${topicId}`"
        :variant="primary ? 'primary' : 'quiet'"
    >
        <CalendarPlus class="size-4" :stroke-width="1.75" aria-hidden="true" />
        {{ $t("areas.create_event_link.create_event_here") }}
    </Btn>
</template>
