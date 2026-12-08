import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";

// What the signed-in person does in the app (Sprint 5), shared by the backend as
// auth.user.powers from App\Services\Powers: whether they earn points somewhere, organise events
// somewhere, or are the system admin. Someone can earn points and organise at the same time.
// Screens ask this instead of the account type, so Task #171 changes only the backend.
export function usePowers() {
    const page = usePage();

    const powers = computed(() => page.props.auth?.user?.powers ?? {});
    const earnsPoints = computed(() => powers.value.earnsPoints === true);
    const organises = computed(() => powers.value.organises === true);
    const isSystemAdmin = computed(() => powers.value.systemAdmin === true);

    return { earnsPoints, organises, isSystemAdmin };
}
