<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, useId } from "vue";
import { Link } from "@inertiajs/vue3";
import { MoreHorizontal } from "@lucide/vue";

// "More" (Sprint 5, U3): the less used actions of a card in a menu, so the card shows one main
// action instead of a row of equal buttons. Keyboard: Enter or Space opens it, the arrow keys
// move, Escape closes it and gives the focus back to the button.
defineProps({
    // [{ key, label, icon?, href?, run?, danger?, test? }]
    items: { type: Array, required: true },
    label: { type: String, required: true },
});

const open = ref(false);
const root = ref(null);
const button = ref(null);
const menu = ref(null);
const id = useId();

function entries() {
    return [...(menu.value?.querySelectorAll('[role="menuitem"]') ?? [])];
}

async function toggle() {
    open.value = !open.value;
    if (open.value) {
        await nextTick();
        entries()[0]?.focus();
    }
}

function close(returnFocus = true) {
    if (!open.value) return;
    open.value = false;
    if (returnFocus) button.value?.focus();
}

function choose(item) {
    close(false);
    item.run?.();
}

function onKeydown(event) {
    const list = entries();
    const index = list.indexOf(document.activeElement);

    if (event.key === "Escape") {
        event.preventDefault();
        close();
    } else if (event.key === "ArrowDown") {
        event.preventDefault();
        list[(index + 1) % list.length]?.focus();
    } else if (event.key === "ArrowUp") {
        event.preventDefault();
        list[(index - 1 + list.length) % list.length]?.focus();
    } else if (event.key === "Home") {
        event.preventDefault();
        list[0]?.focus();
    } else if (event.key === "End") {
        event.preventDefault();
        list[list.length - 1]?.focus();
    } else if (event.key === "Tab") {
        close(false);
    }
}

function onDocumentClick(event) {
    if (root.value && !root.value.contains(event.target)) close(false);
}

onMounted(() => document.addEventListener("click", onDocumentClick));
onBeforeUnmount(() => document.removeEventListener("click", onDocumentClick));

const itemClass =
    "flex min-h-11 w-full items-center gap-3 rounded-control px-3 py-2 text-left text-sm hover:bg-surface-muted focus-visible:bg-surface-muted focus-visible:outline-2 focus-visible:outline-ring";
</script>

<template>
    <div ref="root" class="relative">
        <button
            ref="button"
            type="button"
            class="inline-flex min-h-11 items-center justify-center gap-2 rounded-control border border-line bg-surface px-3 text-sm font-medium text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            aria-haspopup="menu"
            :aria-expanded="open"
            :aria-controls="id"
            data-test="more"
            @click="toggle"
        >
            <MoreHorizontal class="size-5" aria-hidden="true" />
            {{ label }}
        </button>
        <div
            v-show="open"
            :id="id"
            ref="menu"
            role="menu"
            :aria-label="label"
            class="absolute right-0 z-20 mt-2 w-64 rounded-card border border-line bg-surface p-1 shadow-popover"
            @keydown="onKeydown"
        >
            <template v-for="item in items" :key="item.key">
                <Link
                    v-if="item.href"
                    :href="item.href"
                    role="menuitem"
                    tabindex="-1"
                    :class="[
                        itemClass,
                        item.danger ? 'text-danger-fg' : 'text-fg',
                    ]"
                    :data-test="item.test"
                    @click="close(false)"
                >
                    <component
                        :is="item.icon"
                        v-if="item.icon"
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{ item.label }}
                </Link>
                <button
                    v-else
                    type="button"
                    role="menuitem"
                    tabindex="-1"
                    :class="[
                        itemClass,
                        item.danger ? 'text-danger-fg' : 'text-fg',
                    ]"
                    :data-test="item.test"
                    @click="choose(item)"
                >
                    <component
                        :is="item.icon"
                        v-if="item.icon"
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{ item.label }}
                </button>
            </template>
        </div>
    </div>
</template>
