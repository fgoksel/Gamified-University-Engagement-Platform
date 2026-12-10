<script setup>
import { ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { CalendarPlus, Copy, LayoutTemplate, Trash2 } from "@lucide/vue";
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
    // Sprint 5 (U8): the details of the event this one duplicates, a week later, or of a
    // saved template ("from_template"), without dates
    template: { type: Object, default: null },
    // Sprint 5 (U8): the organiser's own saved templates, [{ id, name }]
    templates: { type: Array, default: () => [] },
});

const deleting = ref(null);

function deleteTemplate(template) {
    deleting.value = template.id;
    router.delete(`/event-templates/${template.id}`, {
        preserveScroll: true,
        onFinish: () => (deleting.value = null),
    });
}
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
            <!-- Start from a saved template (Sprint 5, U8) -->
            <section
                v-if="templates.length && !template"
                class="mb-4 rounded-card border border-line bg-surface p-4"
                aria-labelledby="templates-title"
                data-test="templates"
            >
                <h2
                    id="templates-title"
                    class="flex items-center gap-2 text-sm font-semibold text-fg"
                >
                    <LayoutTemplate class="size-4" aria-hidden="true" />
                    {{ $t("events.templates.start_from") }}
                </h2>
                <ul class="mt-3 flex flex-wrap gap-2">
                    <li
                        v-for="item in templates"
                        :key="item.id"
                        class="inline-flex items-center rounded-control border border-line"
                    >
                        <Link
                            :href="`/events/create?template=${item.id}`"
                            class="inline-flex min-h-11 items-center px-3 text-sm font-medium text-fg hover:bg-surface-muted"
                            >{{ item.name }}</Link
                        >
                        <button
                            type="button"
                            class="inline-flex min-h-11 min-w-11 items-center justify-center border-l border-line text-fg-muted hover:text-danger-fg disabled:opacity-60"
                            :disabled="deleting === item.id"
                            :aria-label="
                                $t('events.templates.delete_name', {
                                    name: item.name,
                                })
                            "
                            @click="deleteTemplate(item)"
                        >
                            <Trash2 class="size-4" aria-hidden="true" />
                        </button>
                    </li>
                </ul>
            </section>

            <p
                v-if="template"
                class="mb-4 flex items-start gap-3 rounded-card border border-line bg-info-soft p-4 text-sm text-fg"
                role="status"
                data-test="duplicate-notice"
            >
                <component
                    :is="template.from_template ? LayoutTemplate : Copy"
                    class="mt-0.5 size-5 shrink-0 text-info-fg"
                    aria-hidden="true"
                />
                {{
                    template.from_template
                        ? $t("events.templates.started_from", {
                              name: template.from_template,
                          })
                        : $t("events.create.copied_from", {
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
