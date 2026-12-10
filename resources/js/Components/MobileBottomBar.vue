<script setup>
import { computed } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { usePowers } from "../composables/usePowers.js";
import { bottomBarFor } from "../navigation.js";

const page = usePage();
const { earnsPoints, organises, isSystemAdmin } = usePowers();

// The bar follows what the person may do (Task #171).
const items = computed(() =>
    bottomBarFor({
        earnsPoints: earnsPoints.value,
        organises: organises.value,
        isSystemAdmin: isSystemAdmin.value,
    }),
);

const currentPath = computed(() => page.url.split("?")[0]);
const currentQuery = computed(
    () => new URLSearchParams(page.url.split("?")[1] ?? ""),
);

// An item with "match" decides itself (Sprint 5, U9): New event is part of "Organized by me".
// It gets the query too, as in MainNav: "Organized by me" reads ?view=applied, and a call without
// the query throws while the bar is drawn, so the whole bar disappears.
function isActive(href, match) {
    if (match) return match(currentPath.value, currentQuery.value);
    if (href === "/") return currentPath.value === "/";
    return (
        currentPath.value === href || currentPath.value.startsWith(`${href}/`)
    );
}
</script>

<template>
    <nav
        v-if="items.length > 0"
        :aria-label="$t('navigation.bottom_bar.main')"
        class="fixed inset-x-0 bottom-0 z-30 flex h-[calc(4rem+env(safe-area-inset-bottom))] items-center justify-around border-t border-line bg-surface px-2 pb-[env(safe-area-inset-bottom)] lg:hidden print:hidden"
    >
        <template v-for="item in items" :key="item.label">
            <!-- Large round button in the middle (Scan for students) -->
            <div
                v-if="item.center"
                class="flex flex-1 items-center justify-center"
            >
                <Link
                    :href="item.href"
                    prefetch
                    class="-mt-5 flex size-14 items-center justify-center rounded-full bg-primary text-on-primary shadow-popover transition hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    :aria-label="$t('navigation.bottom_bar.scan_qr_code')"
                    :aria-current="
                        isActive(item.href, item.match) ? 'page' : undefined
                    "
                >
                    <component
                        :is="item.icon"
                        class="size-7"
                        :stroke-width="2"
                    />
                </Link>
            </div>

            <!-- Normal tab: icon with the label under it -->
            <Link
                v-else
                :href="item.href"
                prefetch
                class="flex min-h-12 flex-1 flex-col items-center justify-center gap-1 py-1 text-center text-xs leading-tight font-medium transition focus-visible:outline-2 focus-visible:outline-ring"
                :class="
                    isActive(item.href, item.match)
                        ? 'text-link font-semibold'
                        : 'text-fg-muted hover:text-fg'
                "
                :aria-current="
                    isActive(item.href, item.match) ? 'page' : undefined
                "
            >
                <component
                    :is="item.icon"
                    class="size-5 shrink-0"
                    :stroke-width="
                        isActive(item.href, item.match) ? 2.25 : 1.75
                    "
                />
                <span>{{ item.label }}</span>
            </Link>
        </template>
    </nav>
</template>
