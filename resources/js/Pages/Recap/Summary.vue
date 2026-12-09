<script setup>
import { ref } from "vue";
import { router } from "@inertiajs/vue3";
import { Printer } from "@lucide/vue";
import { t } from "../../i18n.js";

// The activity summary (Sprint 5, U25, P4): every verified event with its points and badge, and a
// line the student writes about each. Printed, or saved as a PDF from the browser's print dialog.
defineOptions({ layout: { title: t("recap.summary.title") } });

defineProps({
    name: { type: String, required: true },
    neptun: { type: String, default: null },
    printedOn: { type: String, required: true },
    // [{ event_id, title, area, date, points, badge, reflection }]
    rows: { type: Array, required: true },
    total: { type: Number, required: true },
});

const editing = ref(null);
const text = ref("");

function edit(row) {
    editing.value = row.event_id;
    text.value = row.reflection ?? "";
}

function save(row) {
    router.put(
        `/activity-summary/${row.event_id}/reflection`,
        { text: text.value },
        { preserveScroll: true, onSuccess: () => (editing.value = null) },
    );
}

function print() {
    window.print();
}
</script>

<template>
    <div class="mx-auto max-w-4xl space-y-6">
        <div
            class="flex flex-wrap items-center justify-between gap-3 print:hidden"
        >
            <p class="text-sm text-fg-muted">{{ $t("recap.summary.help") }}</p>
            <button
                type="button"
                class="inline-flex min-h-11 items-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover"
                data-test="print"
                @click="print"
            >
                <Printer class="size-4" aria-hidden="true" />
                {{ $t("recap.summary.print") }}
            </button>
        </div>

        <article
            class="rounded-card border border-line bg-surface p-6 print:border-0 print:p-0"
        >
            <header class="border-b border-line pb-4">
                <p class="text-sm font-semibold text-fg-muted">
                    {{ $t("recap.image_brand") }}
                </p>
                <h2 class="mt-1 text-2xl font-bold text-fg">
                    {{ $t("recap.summary.heading", { name }) }}
                </h2>
                <p class="mt-1 text-sm text-fg-muted">
                    {{
                        neptun
                            ? $t("recap.summary.who_with_code", {
                                  neptun,
                                  date: printedOn,
                              })
                            : $t("recap.summary.who", { date: printedOn })
                    }}
                </p>
            </header>

            <table class="mt-4 w-full text-left text-sm">
                <thead class="text-xs text-fg-muted">
                    <tr>
                        <th scope="col" class="py-2 pr-3 font-medium">
                            {{ $t("recap.summary.event") }}
                        </th>
                        <th scope="col" class="py-2 pr-3 font-medium">
                            {{ $t("recap.summary.date") }}
                        </th>
                        <th
                            scope="col"
                            class="py-2 pr-3 text-right font-medium"
                        >
                            {{ $t("recap.summary.points") }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    <tr
                        v-for="row in rows"
                        :key="row.event_id"
                        class="align-top"
                    >
                        <td class="py-2 pr-3">
                            <span class="font-medium text-fg">{{
                                row.title
                            }}</span>
                            <span class="block text-xs text-fg-muted">{{
                                row.area
                            }}</span>
                            <span
                                v-if="row.badge"
                                class="block text-xs text-fg"
                                >{{
                                    $t("recap.summary.badge", {
                                        badge: row.badge,
                                    })
                                }}</span
                            >
                            <form
                                v-if="editing === row.event_id"
                                class="mt-2 flex flex-wrap gap-2 print:hidden"
                                @submit.prevent="save(row)"
                            >
                                <label
                                    class="sr-only"
                                    :for="`reflection-${row.event_id}`"
                                    >{{
                                        $t("recap.summary.reflection_label")
                                    }}</label
                                >
                                <input
                                    :id="`reflection-${row.event_id}`"
                                    v-model="text"
                                    maxlength="500"
                                    class="min-h-11 min-w-0 flex-1 rounded-control border border-line bg-surface px-3 text-fg"
                                />
                                <button
                                    type="submit"
                                    class="inline-flex min-h-11 items-center rounded-control bg-primary px-3 text-sm font-semibold text-on-primary"
                                >
                                    {{ $t("common.save") }}
                                </button>
                            </form>
                            <p
                                v-else-if="row.reflection"
                                class="mt-1 text-sm text-fg italic"
                            >
                                {{ row.reflection }}
                            </p>
                            <button
                                v-if="editing !== row.event_id"
                                type="button"
                                class="mt-1 inline-flex min-h-11 items-center text-xs text-link underline-offset-2 hover:underline print:hidden"
                                @click="edit(row)"
                            >
                                {{
                                    row.reflection
                                        ? $t("recap.summary.edit_reflection")
                                        : $t("recap.summary.add_reflection")
                                }}
                            </button>
                        </td>
                        <td class="py-2 pr-3 whitespace-nowrap text-fg-muted">
                            {{ row.date }}
                        </td>
                        <td class="py-2 pr-3 text-right tabular-nums text-fg">
                            {{ row.points }}
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-line font-semibold">
                        <td class="py-2 pr-3">
                            {{ $t("recap.summary.total") }}
                        </td>
                        <td />
                        <td class="py-2 pr-3 text-right tabular-nums">
                            {{ total }}
                        </td>
                    </tr>
                </tfoot>
            </table>

            <p class="mt-6 text-xs text-fg-muted">
                {{ $t("recap.not_a_transcript") }}
            </p>
        </article>
    </div>
</template>
