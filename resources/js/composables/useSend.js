import { computed, ref } from "vue";
import { router } from "@inertiajs/vue3";

// A click that sends a request (Task #145). While it is on its way `busy` holds the key of the
// button that sent it, so that button shows its spinner and nothing can send a second request:
//
//   const { busy, send } = useSend();
//   <Btn :loading="busy === 'remove'" :disabled="busy !== null" @click="send('delete', url, { key: 'remove' })">
//
// `sending` is true while any request is on its way. A form uses useForm and form.processing.
export function useSend() {
    const busy = ref(null);
    const sending = computed(() => busy.value !== null);

    // Takes the same options as router.post(url, data, options), plus `key` and `data`.
    function send(method, url, { key = method, data = {}, ...options } = {}) {
        if (busy.value !== null) return;

        busy.value = key;

        const visit = {
            ...options,
            onFinish: (...args) => {
                busy.value = null;
                options.onFinish?.(...args);
            },
        };

        if (method === "delete") {
            router.delete(url, { ...visit, data });
        } else {
            router[method](url, data, visit);
        }
    }

    return { busy, sending, send };
}
