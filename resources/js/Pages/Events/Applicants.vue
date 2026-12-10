<script setup>
import { computed, ref } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import { ArrowLeft, Check, Download, Mail, Trash2, Users } from "@lucide/vue";
import EmptyState from "../../Components/EmptyState.vue";
import Modal from "../../Components/Topics/Modal.vue";
import Btn from "../../Components/Topics/Btn.vue";
import Trans from "../../Components/Trans.vue";
import { categoryDot, categoryLabel } from "../../categoryColors.js";
import { dateLocale, t } from "../../i18n.js";

// Organizer: applicants of one event (UC-1.6, Task #41)
defineOptions({ layout: { title: t("events.applicants.applied_students") } });

const props = defineProps({
    event: { type: Object, required: true },
    applicants: { type: Array, default: () => [] },
});

const isSelection = computed(
    () => props.event.application_type === "teacher_select",
);

const open = computed(() =>
    props.applicants.filter((a) =>
        ["pending", "accepted", "waitlisted"].includes(a.status),
    ),
);

// Last saved state = accepted ones. Credited ones can never be unticked.
const savedIds = computed(
    () =>
        new Set(
            props.applicants
                .filter((a) => a.status === "accepted")
                .map((a) => a.id),
        ),
);

const ticked = ref(new Set(savedIds.value));
const filter = ref("all");
const saving = ref(false);
const showOverflow = ref(false);
const rejecting = ref(null);
const popover = ref(null);

const selectedCount = computed(() => ticked.value.size);
const dirty = computed(() => {
    if (ticked.value.size !== savedIds.value.size) return true;
    for (const id of ticked.value) if (!savedIds.value.has(id)) return true;
    return false;
});

const rows = computed(() => {
    if (!isSelection.value) return props.applicants;
    if (filter.value === "selected")
        return props.applicants.filter((a) => ticked.value.has(a.id));
    if (filter.value === "unselected")
        return open.value.filter((a) => !ticked.value.has(a.id));
    return props.applicants;
});

function toggle(applicant) {
    if (applicant.is_credited) return;
    const next = new Set(ticked.value);
    if (next.has(applicant.id)) next.delete(applicant.id);
    else next.add(applicant.id);
    ticked.value = next;
}

function save(expandCapacity = false) {
    saving.value = true;
    router.post(
        `/events/${props.event.id}/applicants/select`,
        { selected: [...ticked.value], expand_capacity: expandCapacity },
        {
            preserveScroll: true,
            onSuccess: () => (showOverflow.value = false),
            onFinish: () => (saving.value = false),
        },
    );
}

function onSave() {
    if (selectedCount.value > props.event.capacity) {
        showOverflow.value = true;
    } else {
        save(false);
    }
}

// Sprint 5 (U19): one e-mail to every accepted student, for example a change of room.
const accepted = computed(() =>
    props.applicants.filter((a) => a.status === "accepted"),
);
const emailing = ref(false);
const emailForm = useForm({ subject: "", message: "" });

function sendEmail() {
    emailForm.post(`/events/${props.event.id}/applicants/email`, {
        preserveScroll: true,
        onSuccess: () => {
            emailing.value = false;
            emailForm.reset();
        },
    });
}

// After the start, whether each accepted student checked in (their points were given).
function checkedIn(applicant) {
    if (applicant.status !== "accepted") return null;
    return applicant.is_credited;
}

function confirmReject() {
    const target = rejecting.value;
    if (!target) return;
    router.post(
        `/events/${props.event.id}/applicants/${target.id}/reject`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                rejecting.value = null;
                ticked.value = new Set(savedIds.value);
            },
        },
    );
}

const statusLabel = {
    pending: t("events.applicants.pending"),
    accepted: t("events.applicants.accepted"),
    waitlisted: t("events.applicants.waitlisted"),
    rejected: t("events.applicants.rejected"),
    withdrawn: t("events.applicants.withdrawn"),
};

// The categories an applicant's points are split into: every category of the list, in its order,
// as the server sends them next to "total" (Task #116).
const categoriesOf = (applicant) =>
    Object.keys(applicant.points ?? {}).filter((key) => key !== "total");

function formatDateTime(iso) {
    if (!iso) return "";
    return new Date(iso).toLocaleString(dateLocale, {
        month: "short",
        day: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    });
}
</script>

<template>
    <div class="space-y-5">
        <Link
            href="/my-events"
            class="inline-flex min-h-11 items-center gap-1.5 text-sm text-fg-muted hover:text-fg focus-visible:outline-2 focus-visible:outline-ring rounded-control"
        >
            <ArrowLeft class="size-4" />
            {{ $t("events.applicants.back_to_my_events") }}
        </Link>

        <div
            class="flex flex-wrap items-center justify-between gap-3 rounded-card border border-line bg-surface p-4"
        >
            <div>
                <h2 class="text-lg font-semibold">{{ event.title }}</h2>
                <p class="text-sm text-fg-muted">
                    {{
                        isSelection
                            ? $t(
                                  "events.applicants.selection_mode_you_decide_who",
                              )
                            : $t(
                                  "events.applicants.first_come_first_served_applicants",
                              )
                    }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-4 text-sm">
                <span data-test="total-applicants"
                    ><Trans k="events.applicants.total">
                        <template #count>
                            <strong
                                >{{ open.length }} /
                                {{ event.capacity }}</strong
                            >
                        </template>
                    </Trans></span
                >
                <span v-if="isSelection" data-test="selected-counter"
                    ><Trans k="events.applicants.selected_count">
                        <template #count>
                            <strong
                                >{{ selectedCount }} /
                                {{ event.capacity }}</strong
                            >
                        </template>
                    </Trans>
                </span>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center gap-2"
            data-test="applicant-tools"
        >
            <a
                :href="`/events/${event.id}/applicants/export`"
                class="inline-flex min-h-11 items-center gap-2 rounded-control border border-line bg-surface px-3 text-sm font-medium text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                data-test="export"
            >
                <Download class="size-4" aria-hidden="true" />
                {{ $t("events.applicants.download_list") }}
            </a>
            <Btn
                v-if="accepted.length"
                data-test="email-accepted"
                @click="emailing = true"
            >
                <Mail class="size-4" aria-hidden="true" />
                {{ $tc("events.applicants.email_accepted", accepted.length) }}
            </Btn>
        </div>

        <div v-if="isSelection" class="flex flex-wrap items-center gap-3">
            <label class="text-sm text-fg-muted" for="applicant-filter">{{
                $t("events.applicants.filter")
            }}</label>
            <select
                id="applicant-filter"
                v-model="filter"
                class="min-h-11 rounded-control border border-line bg-surface px-3 py-2 text-sm"
            >
                <option value="all">
                    {{ $t("events.applicants.all_students") }}
                </option>
                <option value="selected">
                    {{ $t("events.applicants.selected_students") }}
                </option>
                <option value="unselected">
                    {{ $t("events.applicants.unselected_students") }}
                </option>
            </select>
            <Btn
                variant="primary"
                class="ml-auto"
                :disabled="!dirty"
                :loading="saving"
                data-test="save"
                @click="onSave"
            >
                {{ $t("common.save") }}
            </Btn>
        </div>

        <EmptyState
            v-if="rows.length === 0"
            :icon="Users"
            :title="$t('events.applicants.no_applicants_to_show')"
        >
            {{ $t("empty.applicants_text") }}
            <template #action>
                <Link
                    :href="`/events/${event.id}`"
                    class="inline-flex min-h-11 items-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >{{ $t("empty.open_the_event") }}</Link
                >
            </template>
        </EmptyState>

        <div
            v-else
            class="hidden overflow-x-auto rounded-card border border-line bg-surface sm:block"
        >
            <table class="w-full text-left text-sm">
                <thead class="bg-surface-muted text-xs text-fg-muted uppercase">
                    <tr>
                        <th v-if="isSelection" class="w-10 px-3 py-2">
                            <span class="sr-only">{{
                                $t("events.applicants.select")
                            }}</span>
                        </th>
                        <th class="px-3 py-2">
                            {{ $t("events.applicants.student") }}
                        </th>
                        <th class="px-3 py-2">
                            {{ $t("events.applicants.points") }}
                        </th>
                        <th class="px-3 py-2">
                            {{ $t("events.applicants.applied") }}
                        </th>
                        <th class="px-3 py-2">
                            {{ $t("events.applicants.status") }}
                        </th>
                        <th v-if="event.started" class="px-3 py-2">
                            {{ $t("events.applicants.checked_in") }}
                        </th>
                        <th v-if="isSelection" class="px-3 py-2 text-right">
                            {{ $t("events.applicants.actions") }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="a in rows"
                        :key="a.id"
                        class="border-t border-line"
                    >
                        <td v-if="isSelection" class="px-3 py-2">
                            <input
                                type="checkbox"
                                :checked="ticked.has(a.id)"
                                :disabled="
                                    a.is_credited ||
                                    ![
                                        'pending',
                                        'accepted',
                                        'waitlisted',
                                    ].includes(a.status)
                                "
                                :aria-label="
                                    $t('events.applicants.select_student', {
                                        name: a.student.name,
                                    })
                                "
                                @change="toggle(a)"
                            />
                        </td>
                        <td class="px-3 py-2">
                            <div class="font-medium">{{ a.student.name }}</div>
                            <div class="text-xs text-fg-muted">
                                {{ a.student.neptun_code }}
                            </div>
                        </td>
                        <td class="relative px-3 py-2">
                            <button
                                type="button"
                                class="rounded-full bg-info-soft px-2.5 py-0.5 text-xs font-semibold text-info-fg"
                                :aria-expanded="popover === a.id"
                                @mouseenter="popover = a.id"
                                @mouseleave="popover = null"
                                @focus="popover = a.id"
                                @blur="popover = null"
                                @click="
                                    popover = popover === a.id ? null : a.id
                                "
                            >
                                {{
                                    $t("events.applicants.points_total", {
                                        points: a.points.total,
                                    })
                                }}
                            </button>
                            <div
                                v-if="popover === a.id"
                                role="tooltip"
                                class="absolute z-20 mt-1 w-44 space-y-1 rounded-card border border-line bg-surface p-3 text-xs shadow-popover"
                            >
                                <div
                                    v-for="c in categoriesOf(a)"
                                    :key="c"
                                    class="flex items-center justify-between gap-2"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5 capitalize"
                                    >
                                        <span
                                            class="size-2 rounded-full"
                                            :class="categoryDot[c]"
                                        ></span>
                                        {{ categoryLabel[c] }}
                                    </span>
                                    <strong>{{ a.points[c] }}</strong>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-2 text-fg-muted">
                            {{ formatDateTime(a.applied_at) }}
                        </td>
                        <td class="px-3 py-2">
                            {{
                                isSelection &&
                                a.status === "pending" &&
                                !ticked.has(a.id)
                                    ? $t("events.applicants.pending")
                                    : isSelection && ticked.has(a.id)
                                      ? $t("events.applicants.selected")
                                      : statusLabel[a.status]
                            }}
                        </td>
                        <td v-if="event.started" class="px-3 py-2">
                            <span
                                v-if="checkedIn(a) === true"
                                class="inline-flex items-center gap-1 text-success-fg"
                            >
                                <Check class="size-4" aria-hidden="true" />
                                {{ $t("events.applicants.checked_in_yes") }}
                            </span>
                            <span
                                v-else-if="checkedIn(a) === false"
                                class="text-fg-muted"
                                >{{
                                    $t("events.applicants.checked_in_no")
                                }}</span
                            >
                            <span
                                v-else
                                class="text-fg-muted"
                                aria-hidden="true"
                                >—</span
                            >
                        </td>
                        <td v-if="isSelection" class="px-3 py-2 text-right">
                            <button
                                v-if="
                                    !a.is_credited &&
                                    [
                                        'pending',
                                        'accepted',
                                        'waitlisted',
                                    ].includes(a.status)
                                "
                                type="button"
                                class="inline-flex items-center gap-1 rounded-control p-1.5 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30"
                                :aria-label="
                                    $t('events.applicants.remove_named', {
                                        name: a.student.name,
                                    })
                                "
                                @click="rejecting = a"
                            >
                                <Trash2 class="size-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- On a phone: one card per applicant instead of a cramped table (Sprint 5, U19) -->
        <ul
            v-if="rows.length"
            class="space-y-3 sm:hidden"
            data-test="applicant-cards"
        >
            <li
                v-for="a in rows"
                :key="a.id"
                class="rounded-card border border-line bg-surface p-4"
            >
                <div class="flex items-start gap-3">
                    <input
                        v-if="isSelection"
                        type="checkbox"
                        class="mt-1 size-5 shrink-0"
                        :checked="ticked.has(a.id)"
                        :disabled="
                            a.is_credited ||
                            !['pending', 'accepted', 'waitlisted'].includes(
                                a.status,
                            )
                        "
                        :aria-label="
                            $t('events.applicants.select_student', {
                                name: a.student.name,
                            })
                        "
                        @change="toggle(a)"
                    />
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-fg">{{ a.student.name }}</p>
                        <p class="text-xs text-fg-muted">
                            {{ a.student.neptun_code }} ·
                            {{ formatDateTime(a.applied_at) }}
                        </p>
                        <p
                            class="mt-2 flex flex-wrap items-center gap-2 text-sm"
                        >
                            <span class="font-medium text-fg">{{
                                isSelection && ticked.has(a.id)
                                    ? $t("events.applicants.selected")
                                    : statusLabel[a.status]
                            }}</span>
                            <span
                                class="rounded-full bg-info-soft px-2 py-0.5 text-xs font-semibold text-info-fg"
                                >{{
                                    $t("events.applicants.points_total", {
                                        points: a.points.total,
                                    })
                                }}</span
                            >
                            <span
                                v-if="event.started && checkedIn(a) === true"
                                class="inline-flex items-center gap-1 text-success-fg"
                            >
                                <Check class="size-4" aria-hidden="true" />
                                {{ $t("events.applicants.checked_in_yes") }}
                            </span>
                            <span
                                v-else-if="
                                    event.started && checkedIn(a) === false
                                "
                                class="text-fg-muted"
                                >{{
                                    $t("events.applicants.checked_in_no")
                                }}</span
                            >
                        </p>
                    </div>
                    <button
                        v-if="
                            isSelection &&
                            !a.is_credited &&
                            ['pending', 'accepted', 'waitlisted'].includes(
                                a.status,
                            )
                        "
                        type="button"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-danger-fg hover:bg-danger-soft"
                        :aria-label="
                            $t('events.applicants.remove_named', {
                                name: a.student.name,
                            })
                        "
                        @click="rejecting = a"
                    >
                        <Trash2 class="size-4" aria-hidden="true" />
                    </button>
                </div>
            </li>
        </ul>

        <Modal
            v-if="emailing"
            :title="$tc('events.applicants.email_accepted', accepted.length)"
            :busy="emailForm.processing"
            @close="emailing = false"
        >
            <form
                id="applicant-email"
                class="space-y-4"
                novalidate
                @submit.prevent="sendEmail"
            >
                <p class="text-sm text-fg-muted">
                    {{ $t("events.applicants.email_help") }}
                </p>
                <div>
                    <label
                        for="applicant-email-subject"
                        class="block text-sm font-medium text-fg"
                        >{{ $t("events.applicants.email_subject") }}</label
                    >
                    <input
                        id="applicant-email-subject"
                        v-model="emailForm.subject"
                        type="text"
                        maxlength="150"
                        required
                        :aria-invalid="
                            emailForm.errors.subject ? 'true' : undefined
                        "
                        class="mt-1.5 block min-h-11 w-full rounded-control border border-line bg-surface px-3 py-2 text-fg"
                    />
                    <p
                        v-if="emailForm.errors.subject"
                        class="mt-1.5 text-sm text-danger-fg"
                    >
                        {{ emailForm.errors.subject }}
                    </p>
                </div>
                <div>
                    <label
                        for="applicant-email-message"
                        class="block text-sm font-medium text-fg"
                        >{{ $t("events.applicants.email_message") }}</label
                    >
                    <textarea
                        id="applicant-email-message"
                        v-model="emailForm.message"
                        rows="6"
                        maxlength="5000"
                        required
                        :aria-invalid="
                            emailForm.errors.message ? 'true' : undefined
                        "
                        class="mt-1.5 block w-full rounded-control border border-line bg-surface px-3 py-2 text-fg"
                    />
                    <p
                        v-if="emailForm.errors.message"
                        class="mt-1.5 text-sm text-danger-fg"
                    >
                        {{ emailForm.errors.message }}
                    </p>
                </div>
            </form>
            <template #footer>
                <Btn variant="quiet" @click="emailing = false">{{
                    $t("common.cancel")
                }}</Btn>
                <Btn
                    variant="primary"
                    type="submit"
                    form="applicant-email"
                    :loading="emailForm.processing"
                    >{{ $t("events.applicants.email_send") }}</Btn
                >
            </template>
        </Modal>

        <Modal
            v-if="showOverflow"
            :title="$t('events.applicants.capacity_exceeded')"
            :busy="saving"
            @close="showOverflow = false"
        >
            <p class="text-sm">
                {{ $t("events.applicants.the_number_of_selected_students") }}
            </p>
            <template #footer>
                <Btn
                    variant="quiet"
                    :disabled="saving"
                    @click="showOverflow = false"
                    >{{ $t("common.no") }}</Btn
                >
                <Btn variant="primary" :loading="saving" @click="save(true)">{{
                    $t("events.applicants.yes_raise_to", {
                        count: selectedCount,
                    })
                }}</Btn>
            </template>
        </Modal>

        <Modal
            v-if="rejecting"
            :title="$t('events.applicants.remove_student')"
            danger
            @close="rejecting = null"
        >
            <p class="text-sm">
                {{ $t("events.applicants.are_you_sure_you_want") }}
            </p>
            <template #footer>
                <Btn variant="quiet" @click="rejecting = null">{{
                    $t("common.no")
                }}</Btn>
                <Btn variant="destructive" @click="confirmReject">{{
                    $t("common.yes")
                }}</Btn>
            </template>
        </Modal>
    </div>
</template>
