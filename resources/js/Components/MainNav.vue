<script setup>
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";
import NavLink from "./NavLink.vue";
import { menuFor } from "../navigation.js";
import { usePowers } from "../composables/usePowers.js";

const page = usePage();
const { earnsPoints, organises, isSystemAdmin } = usePowers();

// The menu follows what the person may do (Task #171). Items marked "needs" show only when the
// backend says this person has topics.
const items = computed(() =>
    menuFor({
        earnsPoints: earnsPoints.value,
        organises: organises.value,
        isSystemAdmin: isSystemAdmin.value,
    }).filter((item) => !item.needs || page.props.topics?.[item.needs]),
);

// Current path without the query string, e.g. "/events?page=2" -> "/events"
const currentPath = computed(() => page.url.split("?")[0]);
const currentQuery = computed(
    () => new URLSearchParams(page.url.split("?")[1] ?? ""),
);

// "/events" is also active on its sub-pages, e.g. "/events/12".
// "/" (Leaderboard) is only active on itself.
// An item with "match" decides itself, e.g. the two Leaderboards links.
function isActive(href, match) {
    if (match) return match(currentPath.value, currentQuery.value);
    if (href === "/") return currentPath.value === "/";
    return (
        currentPath.value === href || currentPath.value.startsWith(`${href}/`)
    );
}
</script>

<template>
    <div class="flex flex-col gap-1">
        <template v-for="item in items" :key="item.label">
            <template v-if="item.children">
                <p
                    class="mt-4 flex items-center gap-3 px-3 py-2 text-xs font-medium tracking-wide text-fg-muted uppercase"
                >
                    <component
                        :is="item.icon"
                        class="size-5 shrink-0"
                        :stroke-width="1.75"
                    />
                    {{ item.label }}
                </p>
                <NavLink
                    v-for="child in item.children"
                    :key="child.href"
                    :href="child.href"
                    indent
                    :active="isActive(child.href, child.match)"
                >
                    {{ child.label }}
                </NavLink>
            </template>

            <NavLink
                v-else
                :href="item.href"
                :icon="item.icon"
                :external="item.external"
                :active="isActive(item.href, item.match)"
                :badge="
                    item.badge
                        ? (page.props.notifications?.[item.badge] ?? 0)
                        : 0
                "
            >
                {{ item.label }}
            </NavLink>
        </template>
    </div>
</template>
