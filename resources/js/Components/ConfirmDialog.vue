<script setup>
import Modal from "./Topics/Modal.vue";
import Btn from "./Topics/Btn.vue";

// "Are you sure?" in the app's own dialog, in place of the browser's pop-up (Task #145).
// The message goes in the default slot. The dialog traps the keyboard, closes with Escape and
// gives focus back to the button that opened it.
//
//   <ConfirmDialog :title="..." :confirm-label="..." @confirm="remove" @close="asking = false">
//       Remove this badge?
//   </ConfirmDialog>
//
// `destructive` is for something that cannot be undone and gives the dialog a red header.
defineProps({
    title: { type: String, required: true },
    confirmLabel: { type: String, required: true },
    // Defaults to "Cancel"
    cancelLabel: { type: String, default: "" },
    variant: { type: String, default: "danger" },
    // A request is on its way: the confirm button spins and the dialog cannot be closed
    busy: { type: Boolean, default: false },
});

defineEmits(["confirm", "close"]);
</script>

<template>
    <Modal
        :title="title"
        :busy="busy"
        :danger="variant === 'destructive'"
        @close="$emit('close')"
    >
        <p class="text-sm text-fg"><slot /></p>
        <template #footer>
            <Btn
                :disabled="busy"
                data-test="confirm-cancel"
                @click="$emit('close')"
            >
                {{ cancelLabel || $t("common.cancel") }}
            </Btn>
            <Btn
                :variant="variant"
                :loading="busy"
                data-test="confirm-ok"
                @click="$emit('confirm')"
            >
                {{ confirmLabel }}
            </Btn>
        </template>
    </Modal>
</template>
