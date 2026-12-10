<script setup>
import { computed, ref } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { Languages } from "@lucide/vue";

// English or Hungarian (Sprint 5, U10). The choice is saved to the account (or, on the login page,
// kept for this browser), then the page loads again, because the texts follow <html lang>.
defineProps({
    // "full" shows the two names as large choices (Profile); the default is a small switch.
    full: { type: Boolean, default: false },
});

const page = usePage();
const saving = ref(false);

const current = computed(() => page.props.locale?.current ?? "en");
const options = computed(() =>
    Object.entries(page.props.locale?.available ?? {}).map(([code, name]) => ({
        code,
        name,
    })),
);

function choose(code) {
    if (code === current.value || saving.value) return;
    saving.value = true;
    router.put(
        "/locale",
        { locale: code },
        {
            preserveScroll: true,
            onSuccess: () => window.location.reload(),
            onFinish: () => (saving.value = false),
        },
    );
}
</script>

<template>
    <div
        v-if="options.length > 1"
        role="group"
        :aria-label="$t('language.choose')"
        class="inline-flex items-center gap-1 rounded-control border border-line bg-surface p-1"
        :class="full ? 'text-base' : 'text-sm'"
    >
        <Languages
            class="mx-1 size-4 shrink-0 text-fg-muted"
            :stroke-width="1.75"
            aria-hidden="true"
        />
        <button
            v-for="option in options"
            :key="option.code"
            type="button"
            :lang="option.code"
            class="min-h-11 rounded-control px-3 font-medium transition-colors focus-visible:outline-2 focus-visible:outline-ring"
            :class="
                current === option.code
                    ? 'bg-primary text-on-primary'
                    : 'text-fg-muted hover:bg-surface-muted hover:text-fg'
            "
            :aria-pressed="current === option.code"
            :disabled="saving"
            @click="choose(option.code)"
        >
            {{ option.name }}
        </button>
    </div>
</template>
