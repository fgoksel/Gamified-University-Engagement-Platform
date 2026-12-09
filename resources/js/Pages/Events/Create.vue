<script setup>
import { CalendarPlus, Copy } from "@lucide/vue";
import EmptyState from "../../Components/EmptyState.vue";
import EventForm from "../../Components/Events/EventForm.vue";
import { t } from "../../i18n.js";

// Teacher: create an event (Task #38, UC-1.3)
defineOptions({ layout: { title: t("events.create.new_event") } });

defineProps({
    // Not "topics": that name is the shared menu flag from HandleInertiaRequests.
    owningTopics: { type: Array, required: true },
    // From "Create event here" in the explorer (Task #73)
    initialTopic: { type: Number, default: null },
    tags: { type: Array, required: true },
    hasActiveSemester: { type: Boolean, default: true },
    // Sprint 5 (U8): the details of the event this one duplicates, a week later
    template: { type: Object, default: null },
});
</script>

<template>
    <div class="mx-auto max-w-3xl">
        <EmptyState
            v-if="!hasActiveSemester"
            :icon="CalendarPlus"
            :title="$t('events.create.no_active_semester')"
        >
            {{ $t("events.create.events_belong_to_a_semester") }}
        </EmptyState>

        <EmptyState
            v-else-if="owningTopics.length === 0"
            :icon="CalendarPlus"
            :title="$t('events.create.you_cannot_create_events_yet')"
        >
            {{ $t("events.create.you_need_a_role") }}
        </EmptyState>

        <template v-else>
            <p
                v-if="template"
                class="mb-4 flex items-start gap-3 rounded-card border border-line bg-info-soft p-4 text-sm text-fg"
                role="status"
                data-test="duplicate-notice"
            >
                <Copy
                    class="mt-0.5 size-5 shrink-0 text-info-fg"
                    aria-hidden="true"
                />
                {{
                    $t("events.create.copied_from", {
                        title: template.from_title,
                    })
                }}
            </p>
            <EventForm
                :topics="owningTopics"
                :tags="tags"
                :initial-topic="initialTopic"
                :template="template"
            />
        </template>
    </div>
</template>
