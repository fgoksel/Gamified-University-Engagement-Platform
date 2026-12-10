import { onBeforeUnmount, onMounted } from "vue";

/**
 * Keeps the screen on while the component is shown (Sprint 5, U4), for the QR passport a student
 * holds up in a queue. Taken again when the person comes back to the tab (the browser drops it
 * when the page is hidden) and given back when the component goes. Where the browser does not
 * offer it (battery saver, an older browser) nothing happens and the screen may dim as before.
 */
export function useWakeLock() {
    let lock = null;
    let active = false;

    async function take() {
        if (!active || lock !== null || document.hidden) return;
        if (!("wakeLock" in navigator)) return;

        try {
            const taken = await navigator.wakeLock.request("screen");

            if (!active || lock !== null) {
                taken.release().catch(() => {});
                return;
            }

            lock = taken;
            taken.addEventListener("release", () => {
                if (lock === taken) lock = null;
            });
        } catch {
            // Not allowed right now: the screen may dim.
        }
    }

    function onVisibilityChange() {
        if (!document.hidden) take();
    }

    onMounted(() => {
        active = true;
        document.addEventListener("visibilitychange", onVisibilityChange);
        take();
    });

    onBeforeUnmount(() => {
        active = false;
        document.removeEventListener("visibilitychange", onVisibilityChange);
        lock?.release().catch(() => {});
        lock = null;
    });
}
