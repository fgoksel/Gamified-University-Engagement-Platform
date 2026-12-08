<script setup>
import { computed, ref, watch } from "vue";
import { InfiniteScroll, router } from "@inertiajs/vue3";
import { CalendarDays, Search, SlidersHorizontal } from "@lucide/vue";
import EmptyState from "../../Components/EmptyState.vue";
import ApplyAction from "../../Components/Events/ApplyAction.vue";
import CatalogEventCard from "../../Components/Events/CatalogEventCard.vue";
import { categoryDot, categoryOptions } from "../../categoryColors.js";
import { t } from "../../i18n.js";

// All events (Task #40): filtered by topic or branch, category and date,
// with the Apply button (Task #49). UC-1.5, UC-2.3
defineOptions({ layout: { title: t("events.index.all_events") } });

const props = defineProps({
    filters: { type: Object, required: true },
    // Topics the person can see events in: [{ id, title, depth }].
    // Not "topics": that name is the shared menu flag.
    topicOptions: { type: Array, default: () => [] },
    // Laravel paginator: { data, links, total, last_page, ... }
    events: { type: Object, required: true },
});

// "All", then the categories in use from the category list (Task #116), and the one in the
// address even if it was retired since, so the filter that is on can always be seen.
const categories = computed(() => [
    { value: null, label: t("events.index.all") },
    ...categoryOptions(props.filters.category ?? null),
]);

const whenOptions = [
    { value: "upcoming", label: t("events.index.upcoming") },
    { value: "past", label: t("events.index.past") },
    { value: "any", label: t("events.index.all_dates") },
];

// Indent child topics so the branch structure stays readable in the list.
const topicLabel = (topic) =>
    `${"\u00a0\u00a0".repeat(topic.depth)}${topic.title}`;

// A date range shows every matching date, so "Upcoming"/"Past" switch to "All dates".
function setDate(key, value) {
    visit({ [key]: value || null, when: "any", page: null });
}

const search = ref(props.filters.q ?? "");

// Sprint 5 (U5): on a phone the area, date and upcoming/past filters fold away behind "Filters",
// so the first events show in the first screen; quick chips do the common filtering.
const showFilters = ref(false);
const advancedCount = computed(
    () =>
        [props.filters.topic, props.filters.from, props.filters.to].filter(
            Boolean,
        ).length + (props.filters.when !== "upcoming" ? 1 : 0),
);

// "This week": today and the six days after it, in the person's own calendar.
function day(offset) {
    const date = new Date();
    date.setDate(date.getDate() + offset);
    const pad = (n) => String(n).padStart(2, "0");
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}
const thisWeek = computed(
    () => props.filters.from === day(0) && props.filters.to === day(6),
);
function toggleThisWeek() {
    visit(
        thisWeek.value
            ? { from: null, to: null, when: null, page: null }
            : { from: day(0), to: day(6), when: "any", page: null },
    );
}
function toggleHasPlaces() {
    visit({ places: !props.filters.places, page: null });
}

function visit(changes) {
    const query = { ...props.filters, ...changes };
    // "Has places" is sent as 1 and left out when off.
    query.places = query.places ? "1" : null;
    // Keep the address short: leave out empty filters and the defaults.
    Object.keys(query).forEach((key) => {
        if (query[key] === null || query[key] === "") delete query[key];
    });
    if (query.when === "upcoming") delete query.when;

    router.get("/events", query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

// Search as the person types, after a short pause.
let timer;
watch(search, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => visit({ q: value }), 300);
});

const isFiltered = () =>
    Boolean(
        props.filters.q ||
        props.filters.category ||
        props.filters.topic ||
        props.filters.from ||
        props.filters.to ||
        props.filters.places,
    );

const chip =
    "inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full border px-4 text-sm font-medium focus-visible:outline-2 focus-visible:outline-ring";
const chipOn = "border-primary bg-primary text-on-primary";
const chipOff = "border-line bg-surface text-fg hover:bg-surface-muted";

function clearFilters() {
    search.value = "";
    router.get("/events", {}, { preserveScroll: true, replace: true });
}
</script>

<template>
    <div class="space-y-6">
        <!-- Search, with the other filters one tap away on a phone (Sprint 5, U5) -->
        <div class="space-y-3">
            <div class="flex gap-2">
                <label class="relative block flex-1">
                    <span class="sr-only">{{
                        $t("events.index.search_events")
                    }}</span>
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-fg-muted"
                    />
                    <input
                        v-model="search"
                        type="search"
                        :placeholder="$t('events.index.search_events')"
                        class="block min-h-11 w-full rounded-control border border-line bg-surface py-2 pr-3 pl-10 text-base text-fg placeholder:text-fg-muted focus:outline-2 focus:outline-offset-0 focus:outline-ring"
                    />
                </label>
                <button
                    type="button"
                    class="relative inline-flex min-h-11 items-center gap-2 rounded-control border border-line bg-surface px-3 text-sm font-medium text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-ring md:hidden"
                    :aria-expanded="showFilters"
                    aria-controls="event-filters"
                    data-test="filters-toggle"
                    @click="showFilters = !showFilters"
                >
                    <SlidersHorizontal class="size-5" aria-hidden="true" />
                    {{ $t("events.index.filters") }}
                    <span
                        v-if="advancedCount"
                        class="inline-flex min-w-5 items-center justify-center rounded-full bg-primary px-1 text-xs font-semibold text-on-primary"
                    >
                        {{ advancedCount }}
                    </span>
                </button>
            </div>

            <!-- Quick chips: one row that scrolls sideways on a phone -->
            <div
                class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0"
                role="group"
                :aria-label="$t('events.index.quick_filters')"
            >
                <button
                    type="button"
                    :class="[chip, thisWeek ? chipOn : chipOff]"
                    :aria-pressed="thisWeek"
                    data-test="chip-week"
                    @click="toggleThisWeek"
                >
                    {{ $t("events.index.this_week") }}
                </button>
                <button
                    type="button"
                    :class="[chip, filters.places ? chipOn : chipOff]"
                    :aria-pressed="Boolean(filters.places)"
                    data-test="chip-places"
                    @click="toggleHasPlaces"
                >
                    {{ $t("events.index.has_places") }}
                </button>
                <button
                    v-for="cat in categories"
                    :key="cat.label"
                    type="button"
                    :class="[
                        chip,
                        (filters.category ?? null) === cat.value
                            ? 'border-primary bg-info-soft text-fg'
                            : chipOff,
                    ]"
                    :aria-pressed="(filters.category ?? null) === cat.value"
                    @click="visit({ category: cat.value, page: null })"
                >
                    <span
                        v-if="cat.value"
                        class="size-2.5 rounded-full"
                        :class="categoryDot[cat.value]"
                    />
                    {{ cat.label }}
                </button>
            </div>

            <!-- Area, dates and upcoming/past: folded on a phone, always shown from md up -->
            <div
                id="event-filters"
                class="gap-3 rounded-card border border-line bg-surface p-4 sm:grid-cols-2 md:grid lg:grid-cols-4"
                :class="showFilters ? 'grid' : 'hidden'"
            >
                <div class="block text-sm">
                    <span class="font-medium text-fg">{{
                        $t("events.index.upcoming_or_past")
                    }}</span>
                    <div
                        class="mt-1 flex rounded-control border border-line bg-surface p-1"
                        role="group"
                        :aria-label="$t('events.index.upcoming_or_past')"
                    >
                        <button
                            v-for="option in whenOptions"
                            :key="option.value"
                            type="button"
                            class="min-h-9 flex-1 rounded-control px-2 font-medium"
                            :class="
                                filters.when === option.value
                                    ? 'bg-primary text-on-primary'
                                    : 'text-fg-muted hover:text-fg'
                            "
                            :aria-pressed="filters.when === option.value"
                            @click="visit({ when: option.value, page: null })"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                </div>
                <label class="block text-sm">
                    <span class="font-medium text-fg">{{
                        $t("events.index.area_or_branch")
                    }}</span>
                    <select
                        :value="filters.topic ?? ''"
                        class="mt-1 block min-h-11 w-full rounded-control border border-line bg-surface px-3 py-2 text-fg focus:outline-2 focus:outline-offset-0 focus:outline-ring"
                        @change="
                            visit({
                                topic: $event.target.value || null,
                                page: null,
                            })
                        "
                    >
                        <option value="">
                            {{ $t("events.index.all_areas") }}
                        </option>
                        <option
                            v-for="topic in topicOptions"
                            :key="topic.id"
                            :value="topic.id"
                        >
                            {{ topicLabel(topic) }}
                        </option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-fg">{{
                        $t("events.index.from")
                    }}</span>
                    <input
                        type="date"
                        :value="filters.from ?? ''"
                        :max="filters.to ?? undefined"
                        class="mt-1 block min-h-11 w-full rounded-control border border-line bg-surface px-3 py-2 text-fg focus:outline-2 focus:outline-offset-0 focus:outline-ring"
                        @change="setDate('from', $event.target.value)"
                    />
                </label>
                <label class="block text-sm">
                    <span class="font-medium text-fg">{{
                        $t("events.index.to")
                    }}</span>
                    <input
                        type="date"
                        :value="filters.to ?? ''"
                        :min="filters.from ?? undefined"
                        class="mt-1 block min-h-11 w-full rounded-control border border-line bg-surface px-3 py-2 text-fg focus:outline-2 focus:outline-offset-0 focus:outline-ring"
                        @change="setDate('to', $event.target.value)"
                    />
                </label>
            </div>
        </div>

        <!-- Results -->
        <template v-if="events.data.length">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm text-fg-muted">
                    {{ $tc("events.index.results", events.total) }}
                </p>
                <button
                    v-if="isFiltered()"
                    type="button"
                    class="inline-flex min-h-11 items-center text-sm font-medium text-link underline-offset-2 hover:underline"
                    @click="clearFilters"
                >
                    {{ $t("events.index.clear_filters") }}
                </button>
            </div>
            <!-- Sprint 5 (U11): the next events join the list while scrolling; after three
                 loads a button asks first, so the page never grows without end. -->
            <InfiniteScroll
                data="events"
                :buffer="600"
                :manual-after="3"
                items-element="#event-cards"
                class="space-y-4"
            >
                <div id="event-cards" class="grid gap-4 lg:grid-cols-2">
                    <CatalogEventCard
                        v-for="event in events.data"
                        :key="event.id"
                        :event="event"
                    >
                        <template #actions>
                            <ApplyAction :event="event" />
                        </template>
                    </CatalogEventCard>
                </div>
                <template #next="{ loading, fetch, hasMore, manualMode }">
                    <div v-if="hasMore" class="flex justify-center">
                        <button
                            v-if="manualMode && !loading"
                            type="button"
                            class="inline-flex min-h-11 items-center rounded-control border border-line bg-surface px-4 text-sm font-medium text-fg hover:bg-surface-muted"
                            @click="fetch"
                        >
                            {{ $t("events.index.show_more") }}
                        </button>
                        <p
                            v-else-if="loading"
                            class="text-sm text-fg-muted"
                            role="status"
                        >
                            {{ $t("events.index.loading_more") }}
                        </p>
                    </div>
                </template>
            </InfiniteScroll>
        </template>

        <EmptyState
            v-else
            :icon="CalendarDays"
            :title="
                isFiltered()
                    ? $t('events.index.no_matching_events')
                    : $t('events.index.no_events_yet')
            "
        >
            <template v-if="isFiltered()">
                {{ $t("events.index.try_another_search_area_category") }}
                <button
                    type="button"
                    class="mt-3 inline-flex min-h-11 items-center rounded-control border border-line bg-surface px-4 text-sm font-medium text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-ring"
                    @click="clearFilters"
                >
                    {{ $t("events.index.clear_filters") }}
                </button>
            </template>
            <template v-else-if="filters.when === 'past'">
                {{ $t("events.index.events_that_have_ended_will") }}
            </template>
            <template v-else>
                {{ $t("events.index.published_events_open") }}
            </template>
        </EmptyState>
    </div>
</template>
