<script setup>
import { computed, ref } from "vue";
import { Link } from "@inertiajs/vue3";
import { LoaderCircle } from "@lucide/vue";

// The one button of the app (Task #145, docs/design-system.md). Everything that looks like a
// button is this component: a <button>, or, with an href, a link that looks like one.
//
//   variant   primary       the main action of the screen or dialog
//             quiet         everything else (the default)
//             ghost         a small extra action that must not compete: Cancel, Remove photo
//             ghost-danger  the same for something that deletes
//             danger        ends or moves something
//             destructive   permanent, cannot be undone
//   loading   shows the spinner and blocks a second click while a request is on its way
//   block     full width, for forms and phone screens
//   icon      an icon alone: a 44px square. Give it an aria-label.
//   external  with href: a plain link for downloads, files and other sites
//
// A link is never disabled: `loading` and `disabled` are for buttons.
const props = defineProps({
    variant: { type: String, default: "quiet" },
    type: { type: String, default: "button" },
    href: { type: String, default: null },
    external: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
    // Same 44px height, narrower padding
    small: { type: Boolean, default: false },
    icon: { type: Boolean, default: false },
});

const styles = {
    primary: "bg-primary font-semibold text-on-primary hover:bg-primary-hover",
    quiet: "border border-line bg-surface font-medium text-fg hover:bg-surface-muted",
    ghost: "font-medium text-fg-muted hover:bg-surface-muted hover:text-fg",
    "ghost-danger": "font-medium text-danger-fg hover:bg-danger-soft",
    danger: "bg-danger font-medium text-white hover:opacity-90",
    // Permanent, cannot be undone: literally red so it cannot be missed
    destructive: "bg-red-700 font-medium text-white hover:bg-red-800",
};

const tag = computed(() => {
    if (!props.href) return "button";

    return props.external ? "a" : Link;
});

const size = computed(() => {
    if (props.icon) return "size-11 shrink-0";

    return props.small ? "min-h-11 px-3 text-sm" : "min-h-11 px-4 text-sm";
});

const root = ref(null);

function element() {
    return root.value?.$el ?? root.value;
}

// A parent's ref="..." gets this component, not the element, so hand over what it needs.
defineExpose({ focus: (options) => element()?.focus(options), element });
</script>

<template>
    <component
        :is="tag"
        ref="root"
        :href="href ?? undefined"
        :type="href ? undefined : type"
        :disabled="href ? undefined : loading || disabled"
        :aria-busy="loading ? 'true' : undefined"
        class="inline-flex items-center justify-center gap-2 rounded-control focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
        :class="[styles[variant], size, block ? 'w-full' : '']"
    >
        <LoaderCircle
            v-if="loading && !href"
            class="size-4 animate-spin"
            :stroke-width="2"
            aria-hidden="true"
        />
        <!-- An icon alone gives its place to the spinner -->
        <slot v-if="!(icon && loading)" />
    </component>
</template>
