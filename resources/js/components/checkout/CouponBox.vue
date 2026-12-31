<script setup>
import { ref } from "vue";
import { toast } from "vue3-toastify";
import { TicketPercent } from "lucide-vue-next";
import Button from "@/components/ui/button/Button.vue";
import { Input } from "@/components/ui/input";
import apiService from "@/config/axios";

/** Apply or remove a coupon on the locked flight quote. */
const props = defineProps({
    quoteId: { type: String, required: true },
    coupon: { type: Object, default: null },
    savedText: { type: String, default: "" },
    totalText: { type: String, default: "" },
    disabled: { type: Boolean, default: false },
});
const emit = defineEmits(["updated"]);

const code = ref("");
const error = ref("");
const isBusy = ref(false);

async function send(request, fallbackMessage) {
    isBusy.value = true;
    error.value = "";
    try {
        const { data } = await request();
        emit("updated", data.quote);
        code.value = "";
        toast.success(data.message);
    } catch (failure) {
        error.value = failure.response?.status === 429
            ? "Too many attempts. Please wait a minute."
            : Object.values(failure.response?.data?.errors || {}).flat()[0]
                || failure.response?.data?.message
                || fallbackMessage;
    } finally {
        isBusy.value = false;
    }
}

function apply() {
    const value = code.value.trim();
    if (!value || isBusy.value || props.disabled) return;

    send(
        () => apiService.post(`/flight-quotes/${props.quoteId}/coupon`, { code: value }),
        "Could not apply this coupon.",
    );
}

function remove() {
    send(() => apiService.delete(`/flight-quotes/${props.quoteId}/coupon`), "Could not remove the coupon.");
}
</script>

<template>
    <div class="rounded border border-dashed border-primary/40 bg-primary/5 p-3">
        <div v-if="coupon" class="flex items-start justify-between gap-3">
            <div class="text-xs text-gray-700">
                <p class="flex items-center gap-1.5 font-semibold text-emerald-700">
                    <TicketPercent class="h-4 w-4" />
                    <span class="font-mono">{{ coupon.code }}</span> applied
                </p>
                <p class="mt-1">You save {{ savedText }}<template v-if="totalText"> · Total {{ totalText }}</template></p>
            </div>
            <button type="button" class="text-xs font-medium text-red-600 hover:underline disabled:opacity-50"
                :disabled="disabled || isBusy" @click="remove">
                Remove
            </button>
        </div>
        <div v-else class="space-y-2">
            <p class="flex items-center gap-1.5 text-xs font-medium text-gray-700">
                <TicketPercent class="h-4 w-4 text-primary" /> Have a coupon code?
            </p>
            <div class="flex gap-2">
                <Input v-model="code" maxlength="40" aria-label="Coupon code" placeholder="Enter code"
                    class="h-9 bg-white font-mono uppercase" :disabled="disabled || isBusy" @keydown.enter.prevent="apply" />
                <Button type="button" class="h-9" :disabled="disabled || isBusy || !code.trim()" @click="apply">
                    {{ isBusy ? "Checking..." : "Apply" }}
                </Button>
            </div>
        </div>
        <p v-if="error" role="alert" class="mt-2 text-xs text-red-600">{{ error }}</p>
    </div>
</template>
