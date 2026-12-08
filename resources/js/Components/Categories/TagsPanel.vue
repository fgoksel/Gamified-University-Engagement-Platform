<script setup>
import { computed, nextTick, ref } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { Archive, Check, Pencil, Plus, RotateCcw, X } from "@lucide/vue";
import Btn from "../Topics/Btn.vue";
import StatusChip from "../StatusChip.vue";
import { categoryLabel, categorySoft } from "../../categoryColors.js";

// Tags and the requests for new ones, next to the categories (Task #175, "Accounts, roles and
// admins" of 11 November): one Categories and tags page for the top area admin and the system
// admin. A retired tag is offered for no new event; every event that has it keeps it.
const props = defineProps({
    // [{ id, name, category, description, active, events }]
    tags: { type: Array, required: true },
    // [{ id, name, category, justification, by, when }]: waiting for a decision
    requests: { type: Array, required: true },
    nameMax: { type: Number, required: true },
});

// The categories a tag can have now: the ones in use (categoryLabel lists only those).
const categoryOptions = computed(() =>
    Object.keys(categoryLabel).map((slug) => ({
        slug,
        name: categoryLabel[slug],
    })),
);

const active = computed(() => props.tags.filter((tag) => tag.active));
const retired = computed(() => props.tags.filter((tag) => !tag.active));

const inputClass = (error) => [
    "mt-1.5 block min-h-11 w-full rounded-control border bg-surface px-3 py-2 text-fg focus:outline-2 focus:outline-offset-0 focus:outline-ring",
    error ? "border-danger" : "border-line",
];

// Add a tag
const adding = ref(false);
const addForm = useForm({
    name: "",
    category: categoryOptions.value[0]?.slug ?? "",
    description: "",
});

async function startAdd() {
    adding.value = true;
    await nextTick();
    document.getElementById("new-tag-name")?.focus();
}

function add() {
    addForm.post("/categories/tags", {
        preserveScroll: true,
        onSuccess: () => {
            addForm.reset();
            adding.value = false;
        },
    });
}

// Edit one tag at a time, in its own row.
const editing = ref(null);
const editForm = useForm({ name: "", category: "", description: "" });

async function startEdit(tag) {
    editing.value = tag.id;
    editForm.clearErrors();
    editForm.name = tag.name;
    editForm.category = tag.category;
    editForm.description = tag.description ?? "";
    await nextTick();
    document.getElementById(`tag-${tag.id}-name`)?.focus();
}

function save(tag) {
    editForm.put(`/categories/tags/${tag.id}`, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
}

const busy = ref(null);

function setActive(tag, on) {
    busy.value = `tag-${tag.id}`;
    router.post(
        `/categories/tags/${tag.id}/${on ? "restore" : "retire"}`,
        {},
        { preserveScroll: true, onFinish: () => (busy.value = null) },
    );
}

// Requests: approve at once; rejecting asks for an optional reason in the same place.
const rejecting = ref(null);
const reason = ref("");
const requestError = ref({});

function approve(request) {
    busy.value = `request-${request.id}`;
    requestError.value = {};
    router.post(
        `/categories/tag-requests/${request.id}/approve`,
        {},
        {
            preserveScroll: true,
            onError: (errors) => {
                requestError.value = {
                    [request.id]: Object.values(errors)[0],
                };
            },
            onFinish: () => (busy.value = null),
        },
    );
}

async function startReject(request) {
    rejecting.value = request.id;
    reason.value = "";
    await nextTick();
    document.getElementById(`request-${request.id}-reason`)?.focus();
}

function reject(request) {
    busy.value = `request-${request.id}`;
    router.post(
        `/categories/tag-requests/${request.id}/reject`,
        { reason: reason.value },
        {
            preserveScroll: true,
            onSuccess: () => (rejecting.value = null),
            onFinish: () => (busy.value = null),
        },
    );
}
</script>

<template>
    <div class="space-y-8">
        <!-- Requests from organisers, oldest first -->
        <section
            v-if="requests.length"
            aria-labelledby="tag-requests"
            class="space-y-3"
            data-test="tag-requests"
        >
            <h2 id="tag-requests" class="text-base font-semibold text-fg">
                {{ $tc("categories.tags.requests_title", requests.length) }}
            </h2>
            <ul
                class="divide-y divide-line rounded-card border border-line bg-surface shadow-card"
            >
                <li
                    v-for="request in requests"
                    :key="request.id"
                    class="space-y-3 p-4"
                >
                    <div>
                        <p
                            class="flex flex-wrap items-center gap-2 font-medium text-fg"
                        >
                            {{ request.name }}
                            <span
                                class="rounded-full px-2 py-0.5 text-xs font-medium"
                                :class="categorySoft[request.category]"
                                >{{ categoryLabel[request.category] }}</span
                            >
                        </p>
                        <p
                            v-if="request.justification"
                            class="mt-1 text-sm text-fg"
                        >
                            {{ request.justification }}
                        </p>
                        <p class="mt-1 text-xs text-fg-muted">
                            {{
                                $t("categories.tags.asked_by", {
                                    name: request.by,
                                    date: request.when,
                                })
                            }}
                        </p>
                    </div>
                    <p
                        v-if="requestError[request.id]"
                        class="text-sm text-danger-fg"
                        role="alert"
                    >
                        {{ requestError[request.id] }}
                    </p>
                    <form
                        v-if="rejecting === request.id"
                        class="space-y-3"
                        @submit.prevent="reject(request)"
                        @keydown.esc.prevent="rejecting = null"
                    >
                        <label
                            :for="`request-${request.id}-reason`"
                            class="block text-sm font-medium text-fg"
                        >
                            {{ $t("categories.tags.reject_reason") }}
                        </label>
                        <textarea
                            :id="`request-${request.id}-reason`"
                            v-model="reason"
                            rows="2"
                            maxlength="1000"
                            :class="inputClass(false)"
                        />
                        <div class="flex flex-wrap gap-2">
                            <Btn
                                type="submit"
                                small
                                :loading="busy === `request-${request.id}`"
                            >
                                <X class="size-4" aria-hidden="true" />
                                {{ $t("categories.tags.reject") }}
                            </Btn>
                            <Btn small @click="rejecting = null">{{
                                $t("common.cancel")
                            }}</Btn>
                        </div>
                    </form>
                    <div v-else class="flex flex-wrap gap-2">
                        <Btn
                            variant="primary"
                            small
                            :loading="busy === `request-${request.id}`"
                            :data-test="`approve-${request.id}`"
                            @click="approve(request)"
                        >
                            <Check class="size-4" aria-hidden="true" />
                            {{ $t("categories.tags.approve") }}
                        </Btn>
                        <Btn small @click="startReject(request)">{{
                            $t("categories.tags.reject_ellipsis")
                        }}</Btn>
                    </div>
                </li>
            </ul>
        </section>

        <!-- The tags -->
        <section
            aria-labelledby="tags-in-use"
            class="space-y-3"
            data-test="tags"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="tags-in-use" class="text-base font-semibold text-fg">
                    {{ $t("categories.tags.title") }}
                </h2>
                <Btn v-if="!adding" small @click="startAdd">
                    <Plus class="size-4" aria-hidden="true" />
                    {{ $t("categories.tags.add") }}
                </Btn>
            </div>
            <p class="text-sm text-fg-muted">
                {{ $t("categories.tags.intro") }}
            </p>

            <form
                v-if="adding"
                class="space-y-4 rounded-card border border-line bg-surface p-5 shadow-card"
                novalidate
                data-test="add-tag"
                @submit.prevent="add"
                @keydown.esc.prevent="adding = false"
            >
                <div>
                    <label
                        for="new-tag-name"
                        class="block text-sm font-medium text-fg"
                    >
                        {{ $t("categories.tags.name") }}
                        <span class="text-danger-fg" aria-hidden="true">*</span>
                    </label>
                    <input
                        id="new-tag-name"
                        v-model="addForm.name"
                        type="text"
                        required
                        :maxlength="nameMax"
                        :aria-invalid="addForm.errors.name ? 'true' : undefined"
                        :class="inputClass(addForm.errors.name)"
                    />
                    <p
                        v-if="addForm.errors.name"
                        class="mt-1.5 text-sm text-danger-fg"
                    >
                        {{ addForm.errors.name }}
                    </p>
                </div>
                <div>
                    <label
                        for="new-tag-category"
                        class="block text-sm font-medium text-fg"
                    >
                        {{ $t("categories.tags.category") }}
                    </label>
                    <select
                        id="new-tag-category"
                        v-model="addForm.category"
                        :class="inputClass(addForm.errors.category)"
                    >
                        <option
                            v-for="option in categoryOptions"
                            :key="option.slug"
                            :value="option.slug"
                        >
                            {{ option.name }}
                        </option>
                    </select>
                    <p
                        v-if="addForm.errors.category"
                        class="mt-1.5 text-sm text-danger-fg"
                    >
                        {{ addForm.errors.category }}
                    </p>
                </div>
                <div>
                    <label
                        for="new-tag-description"
                        class="block text-sm font-medium text-fg"
                    >
                        {{ $t("categories.tags.description") }}
                    </label>
                    <textarea
                        id="new-tag-description"
                        v-model="addForm.description"
                        rows="2"
                        maxlength="1000"
                        :class="inputClass(addForm.errors.description)"
                    />
                </div>
                <div class="flex flex-wrap gap-2">
                    <Btn
                        variant="primary"
                        type="submit"
                        :loading="addForm.processing"
                    >
                        {{ $t("categories.tags.add") }}
                    </Btn>
                    <Btn @click="adding = false">{{ $t("common.cancel") }}</Btn>
                </div>
            </form>

            <ul
                v-if="active.length"
                class="divide-y divide-line rounded-card border border-line bg-surface shadow-card"
            >
                <li v-for="tag in active" :key="tag.id" class="p-4">
                    <form
                        v-if="editing === tag.id"
                        class="space-y-4"
                        novalidate
                        @submit.prevent="save(tag)"
                        @keydown.esc.prevent="editing = null"
                    >
                        <div>
                            <label
                                :for="`tag-${tag.id}-name`"
                                class="block text-sm font-medium text-fg"
                            >
                                {{ $t("categories.tags.name") }}
                            </label>
                            <input
                                :id="`tag-${tag.id}-name`"
                                v-model="editForm.name"
                                type="text"
                                required
                                :maxlength="nameMax"
                                :aria-invalid="
                                    editForm.errors.name ? 'true' : undefined
                                "
                                :class="inputClass(editForm.errors.name)"
                            />
                            <p
                                v-if="editForm.errors.name"
                                class="mt-1.5 text-sm text-danger-fg"
                            >
                                {{ editForm.errors.name }}
                            </p>
                        </div>
                        <div>
                            <label
                                :for="`tag-${tag.id}-category`"
                                class="block text-sm font-medium text-fg"
                            >
                                {{ $t("categories.tags.category") }}
                            </label>
                            <select
                                :id="`tag-${tag.id}-category`"
                                v-model="editForm.category"
                                :class="inputClass(editForm.errors.category)"
                            >
                                <option
                                    v-for="option in categoryOptions"
                                    :key="option.slug"
                                    :value="option.slug"
                                >
                                    {{ option.name }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label
                                :for="`tag-${tag.id}-description`"
                                class="block text-sm font-medium text-fg"
                            >
                                {{ $t("categories.tags.description") }}
                            </label>
                            <textarea
                                :id="`tag-${tag.id}-description`"
                                v-model="editForm.description"
                                rows="2"
                                maxlength="1000"
                                :class="inputClass(false)"
                            />
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Btn
                                variant="primary"
                                type="submit"
                                small
                                :loading="editForm.processing"
                            >
                                {{ $t("common.save") }}
                            </Btn>
                            <Btn small @click="editing = null">{{
                                $t("common.cancel")
                            }}</Btn>
                        </div>
                    </form>
                    <div
                        v-else
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <p
                                class="flex flex-wrap items-center gap-2 font-medium text-fg"
                            >
                                {{ tag.name }}
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="categorySoft[tag.category]"
                                    >{{ categoryLabel[tag.category] }}</span
                                >
                            </p>
                            <p
                                v-if="tag.description"
                                class="mt-0.5 text-sm text-fg-muted"
                            >
                                {{ tag.description }}
                            </p>
                            <p class="mt-1 text-xs text-fg-muted">
                                {{
                                    $tc(
                                        "categories.tags.events_count",
                                        tag.events,
                                    )
                                }}
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Btn
                                small
                                :aria-label="
                                    $t('categories.tags.edit_name', {
                                        name: tag.name,
                                    })
                                "
                                @click="startEdit(tag)"
                            >
                                <Pencil class="size-4" aria-hidden="true" />
                                {{ $t("common.edit") }}
                            </Btn>
                            <Btn
                                small
                                :loading="busy === `tag-${tag.id}`"
                                :aria-label="
                                    $t('categories.tags.retire_name', {
                                        name: tag.name,
                                    })
                                "
                                :data-test="`retire-tag-${tag.id}`"
                                @click="setActive(tag, false)"
                            >
                                <Archive class="size-4" aria-hidden="true" />
                                {{ $t("categories.tags.retire") }}
                            </Btn>
                        </div>
                    </div>
                </li>
            </ul>
            <p v-else class="text-sm text-fg-muted">
                {{ $t("categories.tags.none_yet") }}
            </p>

            <template v-if="retired.length">
                <h3 class="pt-2 text-sm font-semibold text-fg">
                    {{ $t("categories.tags.retired_title") }}
                </h3>
                <ul
                    class="divide-y divide-line rounded-card border border-line bg-surface shadow-card"
                >
                    <li
                        v-for="tag in retired"
                        :key="tag.id"
                        class="flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p
                                class="flex flex-wrap items-center gap-2 font-medium text-fg"
                            >
                                {{ tag.name }}
                                <StatusChip tone="neutral">{{
                                    $t("categories.tags.retired")
                                }}</StatusChip>
                            </p>
                            <p class="mt-1 text-xs text-fg-muted">
                                {{
                                    $tc(
                                        "categories.tags.events_count",
                                        tag.events,
                                    )
                                }}
                            </p>
                        </div>
                        <Btn
                            small
                            :loading="busy === `tag-${tag.id}`"
                            :aria-label="
                                $t('categories.tags.restore_name', {
                                    name: tag.name,
                                })
                            "
                            @click="setActive(tag, true)"
                        >
                            <RotateCcw class="size-4" aria-hidden="true" />
                            {{ $t("categories.tags.restore") }}
                        </Btn>
                    </li>
                </ul>
            </template>
        </section>
    </div>
</template>
