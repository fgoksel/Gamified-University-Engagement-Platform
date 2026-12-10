import { createApp, h } from "vue";
import { createInertiaApp, router } from "@inertiajs/vue3";
import { createPinia } from "pinia";
import i18n from "./i18n.js";
import { useThemeStore } from "./stores/theme.js";
import AppLayout from "./Layouts/AppLayout.vue";
import AuthLayout from "./Layouts/AuthLayout.vue";
import GuestLayout from "./Layouts/GuestLayout.vue";
import PrintLayout from "./Layouts/PrintLayout.vue";
import ScreenLayout from "./Layouts/ScreenLayout.vue";

// Each page is its own file that loads when it is first opened (Sprint 5, U11), so the camera
// library of the scan pages and the organisers' screens never slow down a student's Home.
const pages = import.meta.glob("./Pages/**/*.vue");

const reducedMotion =
    typeof window !== "undefined" &&
    window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;

createInertiaApp({
    resolve: (name) => pages[`./Pages/${name}.vue`](),
    // Every page gets a layout automatically:
    // Pages/Public/ use GuestLayout, Pages/Auth/ (login, passwords) use
    // AuthLayout, Pages/Print/ (sheets to print) use PrintLayout, Pages/Screen/
    // (a projector or a phone held up) use ScreenLayout, all others use
    // AppLayout.
    layout: (name) => {
        if (name.startsWith("Print/")) return PrintLayout;
        if (name.startsWith("Screen/")) return ScreenLayout;
        if (name.startsWith("Public/")) return GuestLayout;
        if (name.startsWith("Auth/")) return AuthLayout;
        return AppLayout;
    },
    defaults: {
        // A soft cross-fade when moving to another page (U30), only for a real change of page:
        // not for partial reloads (the passport, filters), and never when the device asks for
        // less motion. Browsers without view transitions just change the page.
        visitOptions: (href, options) =>
            !reducedMotion &&
            (options.method ?? "get") === "get" &&
            !options.preserveState &&
            !options.only?.length
                ? { viewTransition: true }
                : {},
    },
    setup({ el, App, props, plugin }) {
        const pinia = createPinia();

        // Apply the saved theme before the first render, and again after each
        // visit (e.g. login, logout) in case the user changed.
        const themeStore = useThemeStore(pinia);
        themeStore.sync(props.initialPage.props.auth?.user);
        router.on("navigate", (event) =>
            themeStore.sync(event.detail.page.props.auth?.user),
        );

        // After a failed save, focus goes to the first field with an error (WCAG 3.3.1), inside the
        // open dialog when there is one.
        router.on("error", () =>
            setTimeout(() =>
                (
                    document.querySelector(
                        '[aria-modal="true"] [aria-invalid="true"]',
                    ) ?? document.querySelector('[aria-invalid="true"]')
                )?.focus(),
            ),
        );

        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(pinia)
            .use(i18n)
            .mount(el);
    },
});

// Installable on phones (U4). Only in the built app: the development server reloads on its own.
if (import.meta.env.PROD && "serviceWorker" in navigator) {
    window.addEventListener("load", () => {
        navigator.serviceWorker.register("/sw.js").catch(() => {
            // Not installable here (for example plain http on a phone): the app works the same.
        });
    });
}
