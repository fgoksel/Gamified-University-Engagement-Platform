<script setup>
import { computed, ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { Download, Share2 } from "@lucide/vue";
import { t, tc } from "../../i18n.js";

// The semester recap (Sprint 5, U24, P4): a short story of the semester, saved as an image to share.
// It says Campus Engage and lists only what the ledger verified, so it never looks like a transcript.
defineOptions({ layout: { title: t("recap.title") } });

const props = defineProps({
    name: { type: String, required: true },
    semester: { type: Object, required: true },
    semesters: { type: Array, required: true },
    events: { type: Number, required: true },
    points: { type: Number, required: true },
    byCategory: { type: Array, required: true },
    badges: { type: Array, required: true },
    bestPlace: { type: Object, default: null },
});

const lines = computed(() =>
    [
        tc("recap.events", props.events),
        tc("recap.points", props.points),
        props.bestPlace
            ? t("recap.best_place", {
                  rank: props.bestPlace.rank,
                  board: props.bestPlace.board,
              })
            : null,
        props.badges.length ? tc("recap.badges", props.badges.length) : null,
    ].filter(Boolean),
);

const busy = ref(false);
const canShare = typeof navigator !== "undefined" && !!navigator.canShare;

// The image: drawn on a canvas, 1080 × 1350, the size social apps show whole.
function draw() {
    const canvas = document.createElement("canvas");
    canvas.width = 1080;
    canvas.height = 1350;
    const ctx = canvas.getContext("2d");
    const css = getComputedStyle(document.documentElement);
    const primary = css.getPropertyValue("--primary").trim() || "#1a73db";

    ctx.fillStyle = primary;
    ctx.fillRect(0, 0, 1080, 1350);
    ctx.fillStyle = "#ffffff";
    ctx.font = "600 44px Instrument Sans, sans-serif";
    ctx.fillText(t("recap.image_brand"), 80, 130);
    ctx.font = "700 72px Instrument Sans, sans-serif";
    ctx.fillText(props.semester.name, 80, 260);
    ctx.font = "500 46px Instrument Sans, sans-serif";
    ctx.fillText(props.name, 80, 340);

    ctx.font = "700 60px Instrument Sans, sans-serif";
    lines.value.forEach((line, index) =>
        ctx.fillText(line, 80, 520 + index * 110),
    );

    ctx.font = "500 40px Instrument Sans, sans-serif";
    props.byCategory.slice(0, 4).forEach((category, index) => {
        ctx.fillText(
            t("recap.category_line", {
                category: category.name,
                points: category.points,
            }),
            80,
            1000 + index * 60,
        );
    });
    return canvas;
}

function fileName() {
    return t("recap.file_name", { semester: props.semester.name });
}

async function save() {
    busy.value = true;
    const link = document.createElement("a");
    link.href = draw().toDataURL("image/png");
    link.download = fileName();
    link.click();
    busy.value = false;
}

async function share() {
    busy.value = true;
    try {
        const blob = await new Promise((resolve) =>
            draw().toBlob(resolve, "image/png"),
        );
        const file = new File([blob], fileName(), { type: "image/png" });
        if (navigator.canShare({ files: [file] })) {
            await navigator.share({ files: [file], title: fileName() });
        }
    } catch {
        // Cancelled, or not allowed here: nothing to say.
    } finally {
        busy.value = false;
    }
}

function choose(event) {
    router.get(
        "/recap",
        { semester: event.target.value },
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <label class="text-sm text-fg">
                {{ $t("recap.semester") }}
                <select
                    :value="semester.id"
                    class="mt-1 block min-h-11 rounded-control border border-line bg-surface px-3 text-fg"
                    @change="choose"
                >
                    <option
                        v-for="item in semesters"
                        :key="item.id"
                        :value="item.id"
                    >
                        {{ item.name }}
                    </option>
                </select>
            </label>
            <Link
                href="/activity-summary"
                class="inline-flex min-h-11 items-center text-sm font-medium text-link underline-offset-2 hover:underline"
                >{{ $t("recap.to_summary") }}</Link
            >
        </div>

        <section
            class="rounded-card bg-primary p-6 text-on-primary shadow-card sm:p-8"
            data-test="recap-card"
        >
            <p class="text-sm font-semibold opacity-90">
                {{ $t("recap.image_brand") }}
            </p>
            <h2 class="mt-2 text-3xl font-bold">{{ semester.name }}</h2>
            <p class="mt-1 text-lg">{{ name }}</p>
            <ul class="mt-6 space-y-2 text-xl font-semibold">
                <li v-for="line in lines" :key="line">{{ line }}</li>
            </ul>
            <ul v-if="byCategory.length" class="mt-6 space-y-1 text-base">
                <li v-for="category in byCategory" :key="category.name">
                    {{
                        $t("recap.category_line", {
                            category: category.name,
                            points: category.points,
                        })
                    }}
                </li>
            </ul>
        </section>

        <div class="flex flex-wrap gap-2">
            <button
                type="button"
                :disabled="busy"
                class="inline-flex min-h-11 items-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-on-primary hover:bg-primary-hover"
                data-test="save-image"
                @click="save"
            >
                <Download class="size-4" aria-hidden="true" />
                {{ $t("recap.save_image") }}
            </button>
            <button
                v-if="canShare"
                type="button"
                :disabled="busy"
                class="inline-flex min-h-11 items-center gap-2 rounded-control border border-line bg-surface px-4 text-sm font-medium text-fg hover:bg-surface-muted"
                @click="share"
            >
                <Share2 class="size-4" aria-hidden="true" />
                {{ $t("recap.share") }}
            </button>
        </div>
        <p class="text-sm text-fg-muted">{{ $t("recap.not_a_transcript") }}</p>
    </div>
</template>
