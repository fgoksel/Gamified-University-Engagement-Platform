<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { Head, Link, usePage } from "@inertiajs/vue3";
import { Bell, Menu, ShieldCheck, X } from "@lucide/vue";
import AppLogo from "../Components/AppLogo.vue";
import FlashToast from "../Components/FlashToast.vue";
import MobileBottomBar from "../Components/MobileBottomBar.vue";
import SidebarContent from "../Components/SidebarContent.vue";
import { usePowers } from "../composables/usePowers.js";
import { pageTitle } from "../pageTitle.js";

defineProps({
    title: { type: String, default: "" },
    // Full-width pages such as the Topics explorer
    wide: { type: Boolean, default: false },
});

const page = usePage();
const mobileMenuOpen = ref(false);
const { isSystemAdmin } = usePowers();
const unread = computed(() => page.props.notifications?.unread ?? 0);

function closeMobileMenu() {
    mobileMenuOpen.value = false;
}

// Close the mobile menu after moving to another page
watch(() => page.url, closeMobileMenu);

// Stop the page behind the open menu from scrolling
watch(mobileMenuOpen, (open) => {
    document.body.classList.toggle("overflow-hidden", open);
});

function onKeydown(event) {
    if (event.key === "Escape") {
        closeMobileMenu();
    }
}

onMounted(() => document.addEventListener("keydown", onKeydown));
onBeforeUnmount(() => {
    document.removeEventListener("keydown", onKeydown);
    document.body.classList.remove("overflow-hidden");
});
</script>

<template>
    <div class="min-h-screen bg-canvas text-fg">
        <Head :title="pageTitle(title, $t('app.name'))" />
        <!-- Sidebar: desktop only (lg and up) -->
        <aside
            class="hidden border-r border-line bg-surface lg:fixed lg:inset-y-0 lg:flex lg:w-64 lg:flex-col print:hidden"
        >
            <div class="flex h-16 items-center px-5">
                <!-- The name starts with the words on screen, so voice control can find the link (Task #61, WCAG 2.5.3) -->
                <Link href="/" :aria-label="$t('layout.campus_engage_home')">
                    <AppLogo />
                </Link>
            </div>
            <SidebarContent />
        </aside>

        <!-- Top bar: mobile only (below lg) -->
        <header
            class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-line bg-surface px-4 lg:hidden print:hidden"
        >
            <Link href="/" :aria-label="$t('layout.campus_engage_home')">
                <AppLogo />
            </Link>
            <div class="flex items-center gap-1">
                <!-- Notifications with the unread count, one tap away on a phone (Sprint 5, U16) -->
                <Link
                    v-if="page.props.auth?.user && page.props.notifications"
                    href="/notifications"
                    prefetch
                    class="relative inline-flex size-11 items-center justify-center rounded-control text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-ring"
                    :aria-label="
                        unread > 0
                            ? $t('layout.notifications_unread', {
                                  count: unread,
                              })
                            : $t('layout.notifications')
                    "
                    data-test="bell"
                >
                    <Bell class="size-6" :stroke-width="1.75" />
                    <span
                        v-if="unread > 0"
                        class="absolute top-1.5 right-1.5 inline-flex min-w-5 items-center justify-center rounded-full bg-primary px-1 text-xs leading-5 font-semibold text-on-primary"
                        aria-hidden="true"
                    >
                        {{ unread > 99 ? "99+" : unread }}
                    </span>
                </Link>
                <button
                    type="button"
                    class="inline-flex size-11 items-center justify-center rounded-control text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-ring"
                    :aria-label="$t('layout.open_menu')"
                    :aria-expanded="mobileMenuOpen"
                    @click="mobileMenuOpen = true"
                >
                    <Menu class="size-6" :stroke-width="1.75" />
                </button>
            </div>
        </header>

        <!-- Mobile menu: slides in from the left -->
        <div v-if="mobileMenuOpen" class="fixed inset-0 z-40 lg:hidden">
            <div
                class="absolute inset-0 bg-fg/40"
                aria-hidden="true"
                @click="closeMobileMenu"
            ></div>
            <aside
                class="relative flex h-full w-72 max-w-[85%] flex-col bg-surface shadow-popover"
                :aria-label="$t('layout.menu')"
            >
                <div class="flex h-16 items-center justify-between px-4">
                    <AppLogo />
                    <button
                        type="button"
                        class="inline-flex size-11 items-center justify-center rounded-control text-fg hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-ring"
                        :aria-label="$t('layout.close_menu')"
                        @click="closeMobileMenu"
                    >
                        <X class="size-6" :stroke-width="1.75" />
                    </button>
                </div>
                <SidebarContent />
            </aside>
        </div>

        <!-- Page content -->
        <div class="lg:pl-64">
            <main
                class="mx-auto w-full px-4 pt-6 pb-28 sm:px-6 lg:px-8 lg:pb-6"
                :class="wide ? 'max-w-none' : 'max-w-6xl'"
            >
                <!-- The system admin sees every area here; their own work is in the admin panel (Task #169, N1) -->
                <p
                    v-if="isSystemAdmin"
                    class="mb-6 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-control border border-line bg-surface-muted px-4 py-3 text-sm text-fg"
                    data-test="system-admin-banner"
                >
                    <ShieldCheck
                        class="size-4 shrink-0 text-fg-muted"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <span>{{
                        $t("layout.viewing_every_area_as_system_admin")
                    }}</span>
                    <a
                        href="/admin"
                        class="font-medium text-link underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >{{ $t("layout.back_to_the_admin_panel") }}</a
                    >
                </p>

                <h1
                    v-if="title"
                    class="mb-6 text-2xl font-semibold tracking-tight"
                >
                    {{ title }}
                </h1>

                <slot />
            </main>
        </div>

        <!-- Pop-up for success messages -->
        <FlashToast />

        <!-- Mobile bottom navigation bar (Task #93, shows below 1024px, <nav aria-label="Main">) -->
        <MobileBottomBar />
    </div>
</template>
