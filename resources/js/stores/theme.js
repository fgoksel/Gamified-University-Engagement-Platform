import { ref } from "vue";
import { defineStore } from "pinia";
import { router } from "@inertiajs/vue3";

// Light / dark theme for the whole app.
// Logged-in users: saved in users.appearance, so it follows them to any device.
// Guests (login page, public pages): remembered in this browser (localStorage).
// "system" follows the device's light or dark setting, and changes with it (Sprint 5, U21).
const STORAGE_KEY = "theme";
const CHOICES = ["light", "dark", "system"];

const deviceDark =
    typeof window !== "undefined" && window.matchMedia
        ? window.matchMedia("(prefers-color-scheme: dark)")
        : null;

function resolve(choice) {
    if (choice === "system") {
        return deviceDark?.matches ? "dark" : "light";
    }

    return choice === "dark" ? "dark" : "light";
}

function applyTheme(choice) {
    const dark = resolve(choice) === "dark";
    document.documentElement.classList.toggle("dark", dark);
    // The phone's status bar and the installed app follow the page (U4).
    document
        .querySelector('meta[name="theme-color"]')
        ?.setAttribute("content", dark ? "#0b1220" : "#1a73db");

    return dark;
}

function readSaved() {
    try {
        return localStorage.getItem(STORAGE_KEY);
    } catch {
        // Storage can be blocked (e.g. private mode); fall back to the device's setting.
        return null;
    }
}

function remember(value) {
    try {
        localStorage.setItem(STORAGE_KEY, value);
    } catch {
        // Ignore: the theme still changes for this visit.
    }
}

export const useThemeStore = defineStore("theme", () => {
    // What the person chose: light, dark or system; and whether the page is dark right now.
    const theme = ref("light");
    const dark = ref(false);
    let loggedIn = false;

    function setTheme(value) {
        theme.value = CHOICES.includes(value) ? value : "system";
        dark.value = applyTheme(theme.value);
        remember(theme.value);
    }

    // The device switched between light and dark: follow it when the choice is "system".
    deviceDark?.addEventListener?.("change", () => {
        if (theme.value === "system") dark.value = applyTheme("system");
    });

    // Called on page load and after every visit with the shared auth.user,
    // so the saved theme is loaded right after login.
    function sync(user) {
        loggedIn = Boolean(user);
        setTheme(user?.appearance ?? readSaved());
    }

    // Change the theme and, when logged in, save it to the account
    function chooseTheme(value) {
        setTheme(value);

        if (loggedIn) {
            router.put(
                "/appearance",
                { appearance: theme.value },
                { preserveState: true, preserveScroll: true, async: true },
            );
        }
    }

    function toggleTheme() {
        chooseTheme(dark.value ? "light" : "dark");
    }

    return { theme, dark, sync, chooseTheme, toggleTheme };
});
