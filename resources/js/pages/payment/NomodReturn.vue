<script setup>
import ATFlowLoader from "@/components/common/ATFlowLoader.vue";
import apiService from "@/services/store/apiService";
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { useRoute, useRouter } from "vue-router";

const route = useRoute();
const router = useRouter();
const paymentAttempt = computed(() => String(route.query.payment_attempt || ""));
const isHotelPayment = computed(() => String(route.query.payment_type || "") === "hotel");
const gateway = computed(() => String(route.meta.gateway || "nomod"));
const gatewayLabel = computed(() => ({ tabby: "Tabby", tamara: "Tamara" }[gateway.value] || "Nomod"));
const outcome = computed(() => String(route.params.outcome || "success"));
const payment = ref(null);
const error = ref("");
const isLoading = ref(true);
let pollTimer = null;
let redirectTimer = null;
let isUnmounted = false;

const isFulfilmentCompleted = computed(() => payment.value?.fulfilment_status === "completed");
const needsAttention = computed(() => [
    "failed",
    "reconciliation_required",
    "duplicate_payment_review",
].includes(payment.value?.fulfilment_status));
const isPaymentUnsuccessful = computed(() => ["failed", "cancelled"].includes(payment.value?.status));
const unsuccessfulReturn = computed(() => outcome.value !== "success" && payment.value?.status !== "paid");
const isFinished = computed(() => isFulfilmentCompleted.value
    || needsAttention.value
    || isPaymentUnsuccessful.value
    || unsuccessfulReturn.value);
const showProgress = computed(() => !error.value && !isFinished.value);

const progressTitle = computed(() => {
    if (payment.value?.status === "paid") {
        return isHotelPayment.value ? "Confirming your hotel booking" : "Issuing your ticket";
    }
    return "Confirming your payment";
});

const progressMessage = computed(() => {
    if (payment.value?.status === "paid") {
        return isHotelPayment.value
            ? "Your payment is verified. Please wait while we confirm the reservation with the hotel provider."
            : "Your payment is verified. Please wait while we confirm your booking and issue the ticket.";
    }

    return `Please wait while we securely verify your payment with ${gatewayLabel.value}.`;
});

const stateHeading = computed(() => {
    if (isFulfilmentCompleted.value) {
        return isHotelPayment.value ? "Hotel booking confirmed" : "Ticket issued";
    }
    if (needsAttention.value) return "Booking confirmation needs attention";
    if (payment.value?.status === "cancelled" || outcome.value === "cancelled") return "Payment was cancelled";
    return "Payment was not completed";
});

const stateMessage = computed(() => {
    if (isFulfilmentCompleted.value) {
        return isHotelPayment.value
            ? "Your payment is confirmed and the hotel reservation has been completed."
            : "Your payment has been confirmed and your booking ticket has been issued.";
    }

    if (needsAttention.value) {
        return payment.value?.fulfilment_error
            || "Your payment is safely recorded, but we could not complete the booking. Please contact an administrator and do not pay again.";
    }

    if (payment.value?.status === "cancelled" || outcome.value === "cancelled") {
        return "Checkout was cancelled. No successful payment has been confirmed for this booking.";
    }

    return "No successful payment has been confirmed. You can return to the booking and try again.";
});

/** Pick the status endpoint for the gateway that sent the customer back. */
const fetchPaymentStatus = () => {
    const attempt = paymentAttempt.value;

    if (gateway.value === "tabby") {
        return isHotelPayment.value
            ? apiService.getHotelTabbyPaymentStatus(attempt)
            : apiService.getTabbyPaymentStatus(attempt);
    }

    // Tamara is only enabled for flights; a hotel return link is not valid for it.
    if (gateway.value === "tamara") {
        return isHotelPayment.value
            ? Promise.reject(new Error("Tamara is not available for hotel payments."))
            : apiService.getTamaraPaymentStatus(attempt);
    }

    return isHotelPayment.value
        ? apiService.getHotelNomodPaymentStatus(attempt)
        : apiService.getNomodPaymentStatus(attempt);
};

const loadStatus = async () => {
    if (!paymentAttempt.value) {
        error.value = "This payment return link is missing its payment reference.";
        isLoading.value = false;
        return;
    }

    try {
        const response = await fetchPaymentStatus();
        payment.value = response.data;
        error.value = "";

        if (response.data?.booking_id && (
            response.data?.status === "failed"
            || response.data?.status === "cancelled"
            || ["completed", "failed", "reconciliation_required", "duplicate_payment_review"]
                .includes(response.data?.fulfilment_status)
        )) {
            redirectTimer = window.setTimeout(() => {
                if (!isUnmounted) {
                    if (isHotelPayment.value) {
                        router.replace({
                            name: "HotelBookingDetails",
                            query: { booking_id: response.data.booking_id },
                        });
                    } else {
                        router.replace({
                            name: "BookingsDetails",
                            query: {
                                booking_id: response.data.booking_id,
                                booking_source: "1",
                                flight_provider: response.data.flight_provider || "at",
                                flight_mode: "B2C",
                            },
                        });
                    }
                }
            }, 1200);
        }
    } catch (requestError) {
        error.value = requestError?.response?.data?.message
            || "We could not load the payment confirmation status.";
    } finally {
        isLoading.value = false;
    }
};

const stopPolling = () => {
    if (pollTimer) window.clearTimeout(pollTimer);
    pollTimer = null;
};

const pollUntilFinished = () => {
    stopPolling();

    if (isUnmounted || isFinished.value || error.value) return;

    pollTimer = window.setTimeout(async () => {
        await loadStatus();
        pollUntilFinished();
    }, 3000);
};

const retryStatus = async () => {
    isLoading.value = true;
    await loadStatus();
    pollUntilFinished();
};

const returnHome = () => {
    // The prior history entry is the gateway's checkout, so browser-back could reopen
    // it and invite a duplicate payment.
    router.push({ name: "Home" });
};

onMounted(async () => {
    await loadStatus();
    pollUntilFinished();
});

onBeforeUnmount(() => {
    isUnmounted = true;
    stopPolling();
    if (redirectTimer) window.clearTimeout(redirectTimer);
});
</script>

<template>
    <main class="min-h-[60vh] bg-slate-50 px-4 py-12">
        <section v-if="isLoading || showProgress" class="mx-auto flex min-h-[48vh] max-w-xl flex-col items-center justify-center text-center">
            <ATFlowLoader :fullscreen="false" />
            <h1 class="mt-3 text-2xl font-bold text-slate-900">{{ progressTitle }}</h1>
            <p class="mt-3 max-w-md text-slate-600">{{ progressMessage }}</p>
            <p class="mt-5 text-sm text-slate-500">Do not close this page or make another payment.</p>
        </section>

        <section v-else class="mx-auto max-w-xl rounded-xl border border-slate-200 bg-white p-7 text-center shadow-sm">
            <div
                :class="[
                    'mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full text-xl',
                    isFulfilmentCompleted ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700',
                ]"
            >
                {{ isFulfilmentCompleted ? '✓' : '!' }}
            </div>
            <h1 class="text-2xl font-bold text-slate-900">{{ error ? 'Unable to check payment status' : stateHeading }}</h1>
            <p class="mt-3 text-slate-600">{{ error || stateMessage }}</p>

            <div class="mt-6 flex justify-center gap-3">
                <button
                    v-if="error"
                    type="button"
                    class="rounded bg-primary px-4 py-2 font-medium text-white transition hover:bg-primary/90"
                    @click="retryStatus"
                >
                    Try again
                </button>
                <button
                    type="button"
                    class="rounded border border-slate-300 px-4 py-2 font-medium text-slate-700 transition hover:bg-slate-50"
                    @click="returnHome"
                >
                    Return home
                </button>
            </div>
        </section>
    </main>
</template>
