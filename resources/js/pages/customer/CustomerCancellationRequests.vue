<script setup>
import { ref, onMounted } from "vue";
import { useRouter } from "vue-router";
import apiService from "@/services/store/apiService";
import { useAuthStore } from "@/services/stores/auth";
import { toast } from "vue3-toastify";
import {
    Clock,
    AlertTriangle,
    Ban,
    Search,
    Plus,
    RefreshCw,
    X,
    Loader2,
} from "lucide-vue-next";
import {
    requestStatusStyle,
    statusLabel,
    SETTLED_PASSENGER_STATUSES,
    formatMoney,
    formatRequestDate,
    bookingRef,
    paxName,
} from "@/lib/bookingRequests";

const router = useRouter();
const authStore = useAuthStore();

const requests = ref([]);
const pagination = ref({ current_page: 1, last_page: 1, total: 0, per_page: 15 });
const counts = ref({ all: 0, pending: 0, processing: 0, approved: 0, rejected: 0, failed: 0, cancelled: 0 });
const isLoading = ref(false);

const activeStatus = ref("all");
const filterType = ref("all");
const searchQuery = ref("");

const showNewRequestDialog = ref(false);
const showCancelDialog = ref(false);
const showDetailsDialog = ref(false);
const activeRequest = ref(null);
const isCancelling = ref(false);

const newReqPnr = ref("");
const newReqType = ref("void");
const newReqBooking = ref(null);
const newReqCurrency = ref(null);
const newReqPassengers = ref([]);
const newReqSelectedPax = ref([]);
const newReqRemarks = ref("");
const isSearchingPnr = ref(false);
const isSubmittingNew = ref(false);
const newReqError = ref("");

const statusCards = [
    { key: "all", label: "All" },
    { key: "pending", label: "Pending" },
    { key: "processing", label: "Processing" },
    { key: "approved", label: "Approved" },
    { key: "rejected", label: "Rejected" },
    { key: "cancelled", label: "Cancelled" },
];

const errorMessage = (err, fallback) =>
    err?.response?.data?.message || Object.values(err?.response?.data?.errors || {}).flat()[0] || fallback;

const isSettled = (pax) => SETTLED_PASSENGER_STATUSES.includes(pax.status);

async function fetchCounts() {
    try {
        const res = await apiService.fetchBookingRequestCounts();
        counts.value = res.data;
    } catch (err) {
        console.error("Failed to load counts", err);
    }
}

async function fetchRequests(page = 1) {
    isLoading.value = true;
    try {
        const res = await apiService.fetchBookingRequests({
            page,
            status: activeStatus.value,
            type: filterType.value,
            search: searchQuery.value.trim() || undefined,
        });
        const data = res.data.data;
        requests.value = data.data || [];
        pagination.value = {
            current_page: data.current_page,
            last_page: data.last_page,
            total: data.total,
            per_page: data.per_page,
        };
    } catch (err) {
        toast("Failed to load cancellation requests.", { type: "error" });
    } finally {
        isLoading.value = false;
    }
}

function refresh() {
    fetchCounts();
    fetchRequests(pagination.value.current_page);
}

function handleTabChange(status) {
    activeStatus.value = status;
    fetchRequests(1);
}

function resetFilters() {
    filterType.value = "all";
    searchQuery.value = "";
    fetchRequests(1);
}

function openCancelModal(req) {
    activeRequest.value = req;
    showCancelDialog.value = true;
}

async function confirmCancelRequest() {
    if (!activeRequest.value || isCancelling.value) return;
    isCancelling.value = true;
    try {
        const res = await apiService.cancelBookingRequest(activeRequest.value.id);
        toast(res.data.message || "Request cancelled.", { type: "info" });
        showCancelDialog.value = false;
        refresh();
    } catch (err) {
        toast(errorMessage(err, "Failed to cancel request."), { type: "error" });
    } finally {
        isCancelling.value = false;
    }
}

function openNewModal() {
    newReqPnr.value = "";
    newReqType.value = "void";
    newReqBooking.value = null;
    newReqCurrency.value = null;
    newReqPassengers.value = [];
    newReqSelectedPax.value = [];
    newReqRemarks.value = "";
    newReqError.value = "";
    showNewRequestDialog.value = true;
}

async function searchPnr() {
    const pnr = newReqPnr.value.trim();
    if (!pnr) {
        newReqError.value = "Please enter a PNR or Reference.";
        return;
    }
    newReqError.value = "";
    newReqBooking.value = null;
    newReqPassengers.value = [];
    newReqSelectedPax.value = [];
    isSearchingPnr.value = true;
    try {
        const res = await apiService.lookupBookingForRequest({ pnr });
        newReqBooking.value = res.data.booking;
        newReqCurrency.value = res.data.currency;
        newReqPassengers.value = res.data.passengers || [];
        newReqSelectedPax.value = newReqPassengers.value.filter((p) => !isSettled(p)).map((p) => p.id);
    } catch (err) {
        newReqError.value = errorMessage(err, "No booking found for this PNR.");
    } finally {
        isSearchingPnr.value = false;
    }
}

async function submitNewRequest() {
    if (!newReqBooking.value) return;

    if (newReqType.value === "modify") {
        if (!authStore.user?.id) {
            newReqError.value = "Please sign in before submitting a modification request.";
            return;
        }

        newReqError.value = "";
        isSubmittingNew.value = true;
        try {
            const res = await apiService.saveRequest({
                booking_id: newReqBooking.value.id,
                user_id: authStore.user.id,
                reason: "booking_modification",
                message: newReqRemarks.value.trim() || undefined,
            });
            toast(res.data?.message || "Modification request submitted successfully.", { type: "success" });
            showNewRequestDialog.value = false;
        } catch (err) {
            newReqError.value = errorMessage(err, "Failed to submit modification request.");
        } finally {
            isSubmittingNew.value = false;
        }
        return;
    }

    if (newReqSelectedPax.value.length === 0) {
        newReqError.value = "Please select at least one passenger.";
        return;
    }
    newReqError.value = "";
    isSubmittingNew.value = true;
    try {
        const res = await apiService.submitBookingRequest({
            booking_id: newReqBooking.value.id,
            type: newReqType.value,
            passenger_ids: newReqSelectedPax.value,
            remarks: newReqRemarks.value.trim() || undefined,
        });
        toast(res.data.message || "Request submitted successfully.", { type: "success" });
        showNewRequestDialog.value = false;
        activeStatus.value = "all";
        fetchRequests(1);
        fetchCounts();
    } catch (err) {
        newReqError.value = errorMessage(err, "Failed to submit request.");
    } finally {
        isSubmittingNew.value = false;
    }
}

function openDetailsModal(req) {
    activeRequest.value = req;
    showDetailsDialog.value = true;
}

function navigateToBookingDetails(req) {
    const booking = req.booking;
    if (!booking) return;
    router.push({
        name: "BookingsDetails",
        query: {
            booking_id: booking.id,
            pnr: booking.itinerary_ref || booking.pnr,
            booking_source: booking.booking_source,
            flight_provider: booking.flight_provider,
            flight_mode: "B2C",
        },
    });
}

onMounted(() => {
    fetchCounts();
    fetchRequests(1);
});
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-extrabold text-slate-900">Cancellations</h1>
            <div class="flex w-full min-w-0 flex-wrap items-center gap-2 sm:w-auto sm:flex-1 sm:justify-end">
                <div class="relative min-w-[180px] flex-1 sm:max-w-xs">
                    <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                        v-model="searchQuery"
                        type="search"
                        maxlength="100"
                        aria-label="Search requests"
                        placeholder="PNR or passenger, then Enter"
                        class="h-11 w-full rounded border border-slate-200 bg-white pl-10 pr-4 text-sm text-slate-900 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
                        @keyup.enter="fetchRequests(1)"
                    />
                </div>
                <select v-model="filterType" aria-label="Request type" class="h-11 rounded border border-slate-200 bg-white pl-3 pr-8 text-sm font-semibold text-slate-700 focus:border-primary focus:ring-primary/30" @change="fetchRequests(1)">
                    <option value="all">All types</option>
                    <option value="void">Void only</option>
                    <option value="refund">Refund only</option>
                </select>
                <button type="button" class="inline-flex h-11 items-center gap-2 rounded bg-gradient-to-b from-[hsl(var(--primary-button-start))] to-[hsl(var(--primary-button-end))] px-4 py-2 text-sm font-semibold text-white transition hover:brightness-95" @click="openNewModal">
                    <Plus class="h-4 w-4" /> New request
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                v-for="card in statusCards"
                :key="card.key"
                type="button"
                :aria-pressed="activeStatus === card.key"
                class="cursor-pointer rounded border px-4 py-2 text-sm font-semibold transition"
                :class="activeStatus === card.key ? 'border-primary bg-primary text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-primary/50'"
                @click="handleTabChange(card.key)"
            >
                {{ card.label }} <span class="tabular-nums">{{ counts[card.key] || 0 }}</span>
            </button>
            <div class="ml-auto flex items-center gap-4 text-xs font-semibold text-slate-500">
                <button v-if="searchQuery || filterType !== 'all'" type="button" class="hover:text-primary" @click="resetFilters">Reset filters</button>
                <button type="button" class="inline-flex items-center gap-1.5 hover:text-primary" @click="refresh">
                    <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': isLoading }" /> Refresh
                </button>
            </div>
        </div>

        <div v-if="isLoading" class="flex min-h-64 flex-col items-center justify-center rounded bg-white" role="status" aria-live="polite">
            <Loader2 class="h-9 w-9 animate-spin text-primary" />
            <p class="mt-3 text-sm font-medium text-slate-500">Loading requests…</p>
        </div>

        <div v-else-if="requests.length === 0" class="rounded border-2 border-dashed border-slate-200 bg-white px-4 py-10 text-center">
            <Clock class="mx-auto h-10 w-10 text-slate-300" />
            <p class="mt-3 font-semibold text-slate-800">No requests found</p>
            <p class="mt-1 text-sm text-slate-500">You haven't submitted any {{ activeStatus !== 'all' ? activeStatus : '' }} cancellation requests.</p>
        </div>

        <div v-else class="space-y-3">
            <article v-for="req in requests" :key="req.id" class="flex min-w-0 flex-col overflow-hidden rounded bg-white shadow-xs md:flex-row">
                <div class="flex shrink-0 flex-col justify-center bg-[hsl(var(--primary)/0.08)] px-4 py-4 text-[hsl(var(--primary-dark))] md:w-44">
                    <p class="break-all text-xl font-extrabold">{{ bookingRef(req.booking, req.booking_id) }}</p>
                    <p class="text-xs capitalize opacity-75">{{ req.type }} · {{ req.booking?.flight_provider || 'N/A' }}</p>
                </div>
                <div class="grid min-w-0 flex-1 grid-cols-2 items-center gap-4 p-4 text-sm lg:grid-cols-4 xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1fr)_7rem_auto]">
                    <div class="min-w-0">
                        <p class="text-xs text-slate-400">Requested</p>
                        <p class="font-bold text-slate-800">{{ formatRequestDate(req.created_at) }}</p>
                        <p class="text-xs text-slate-500">{{ req.passengers?.length || 0 }} passenger(s)</p>
                        <p v-if="req.customer_remarks" class="truncate text-xs italic text-slate-400" :title="req.customer_remarks">"{{ req.customer_remarks }}"</p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs text-slate-400">Ticket amount</p>
                        <p class="break-words font-bold text-slate-900">{{ formatMoney(req.ticket_amount, req.currency) }}</p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs text-slate-400">Refund / penalty</p>
                        <template v-if="req.status === 'approved'">
                            <p class="font-bold text-emerald-700">+ {{ formatMoney(req.refund_amount, req.currency) }}</p>
                            <p v-if="Number(req.penalty_amount) > 0" class="text-xs text-rose-600">- {{ formatMoney(req.penalty_amount, req.currency) }} penalty</p>
                        </template>
                        <p v-else-if="req.admin_remarks" class="truncate italic text-slate-500" :title="req.admin_remarks">"{{ req.admin_remarks }}"</p>
                        <p v-else class="text-slate-300">—</p>
                    </div>
                    <div>
                        <span class="inline-block rounded px-3 py-1 text-xs font-semibold first-letter:uppercase" :class="requestStatusStyle(req.status).badge">{{ req.status }}</span>
                    </div>
                    <div class="col-span-2 flex flex-wrap items-center gap-3 lg:col-span-4 lg:justify-end xl:col-span-1">
                        <button v-if="req.status === 'pending'" type="button" class="text-xs font-semibold text-rose-600 hover:underline" @click="openCancelModal(req)">Cancel</button>
                        <button type="button" class="text-xs font-semibold text-slate-500 hover:text-primary" @click="navigateToBookingDetails(req)">Booking</button>
                        <button type="button" class="rounded bg-gradient-to-b from-[hsl(var(--primary-button-start))] to-[hsl(var(--primary-button-end))] px-4 py-2 text-sm font-semibold text-white transition hover:brightness-95" @click="openDetailsModal(req)">Details</button>
                    </div>
                </div>
            </article>
        </div>

        <div v-if="!isLoading && pagination.last_page > 1" class="flex items-center justify-between gap-3 text-sm text-slate-500">
            <button type="button" :disabled="pagination.current_page <= 1" class="rounded border border-slate-200 bg-white px-4 py-2 font-semibold disabled:opacity-50" @click="fetchRequests(pagination.current_page - 1)">Previous</button>
            <span>Page {{ pagination.current_page }} of {{ pagination.last_page }} · {{ pagination.total }} requests</span>
            <button type="button" :disabled="pagination.current_page >= pagination.last_page" class="rounded border border-slate-200 bg-white px-4 py-2 font-semibold disabled:opacity-50" @click="fetchRequests(pagination.current_page + 1)">Next</button>
        </div>

        <!-- Cancel confirmation modal -->
        <div v-if="showCancelDialog" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl space-y-4">
                <div class="flex items-center justify-between border-b pb-3">
                    <div class="flex items-center gap-2 text-rose-700 font-bold text-lg">
                        <Ban class="w-5 h-5" />
                        Cancel Request
                    </div>
                    <button @click="showCancelDialog = false" class="text-gray-400 hover:text-gray-600">
                        <X class="w-5 h-5" />
                    </button>
                </div>
                <p class="text-sm text-gray-600">
                    Are you sure you want to cancel this {{ activeRequest?.type }} request for PNR <strong>{{ bookingRef(activeRequest?.booking) }}</strong>?
                </p>
                <div class="flex items-center justify-end gap-3 pt-3 border-t">
                    <button @click="showCancelDialog = false" :disabled="isCancelling" class="px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-800">
                        Keep Request
                    </button>
                    <button
                        @click="confirmCancelRequest"
                        :disabled="isCancelling"
                        class="px-4 py-2 text-sm font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-lg inline-flex items-center gap-2"
                    >
                        <Loader2 v-if="isCancelling" class="w-4 h-4 animate-spin" />
                        Yes, Cancel Request
                    </button>
                </div>
            </div>
        </div>

        <!-- New request modal -->
        <div v-if="showNewRequestDialog" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b pb-3">
                    <div class="font-bold text-gray-900 text-lg">{{ newReqType === 'modify' ? 'Submit Modify Request' : 'Submit Void or Refund Request' }}</div>
                    <button @click="showNewRequestDialog = false" class="text-gray-400 hover:text-gray-600">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="option in [{ value: 'void', label: 'Void Request' }, { value: 'refund', label: 'Refund Request' }, { value: 'modify', label: 'Modify Request' }]"
                        :key="option.value"
                        type="button"
                        @click="newReqType = option.value"
                        :class="[
                            'flex-1 py-2 text-xs font-semibold rounded-lg border transition',
                            newReqType === option.value ? 'bg-primary text-white border-primary' : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100',
                        ]"
                    >
                        {{ option.label }}
                    </button>
                </div>

                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase text-gray-600">Enter Booking PNR / Reference</label>
                    <div class="flex gap-2">
                        <input
                            v-model="newReqPnr"
                            @keyup.enter="searchPnr"
                            type="text"
                            maxlength="100"
                            placeholder="e.g. 7X3KQZ"
                            class="flex-1 px-3 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20"
                        />
                        <button
                            type="button"
                            @click="searchPnr"
                            :disabled="isSearchingPnr"
                            class="px-4 py-2 text-sm font-semibold text-white bg-primary hover:bg-primary/90 rounded-lg inline-flex items-center gap-1.5 disabled:opacity-50"
                        >
                            <Loader2 v-if="isSearchingPnr" class="w-4 h-4 animate-spin" />
                            Search
                        </button>
                    </div>
                </div>

                <div v-if="newReqBooking" class="space-y-3 pt-2 border-t">
                    <div class="p-3 bg-gray-50 rounded-lg text-xs space-y-1">
                        <div class="flex justify-between">
                            <span class="text-gray-500">Provider:</span>
                            <span class="font-medium text-gray-800 capitalize">{{ newReqBooking.flight_provider || 'N/A' }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500">Current Status:</span>
                            <span class="font-medium text-gray-800 capitalize">{{ statusLabel(newReqBooking.status) }}</span>
                        </div>
                    </div>

                    <div v-if="newReqType !== 'modify'" class="space-y-1.5">
                        <label class="text-xs font-semibold uppercase text-gray-600">Select Passengers</label>
                        <div class="border rounded-lg divide-y max-h-48 overflow-y-auto">
                            <label
                                v-for="p in newReqPassengers"
                                :key="p.id"
                                :class="['flex items-center justify-between p-2.5 text-xs', isSettled(p) ? 'opacity-60 cursor-not-allowed' : 'hover:bg-gray-50 cursor-pointer']"
                            >
                                <div class="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        :value="p.id"
                                        v-model="newReqSelectedPax"
                                        :disabled="isSettled(p)"
                                        class="rounded text-primary focus:ring-primary/20"
                                    />
                                    <span>{{ paxName(p) }}</span>
                                    <span v-if="p.status" class="px-1.5 py-0.5 rounded bg-gray-100 text-[11px] uppercase text-gray-600">{{ statusLabel(p.status) }}</span>
                                </div>
                                <span class="text-gray-500 font-medium">{{ formatMoney(p.amount, newReqCurrency) }}</span>
                            </label>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase text-gray-600">{{ newReqType === 'modify' ? 'Modification Details (Optional)' : 'Remarks (Optional)' }}</label>
                        <textarea
                            v-model="newReqRemarks"
                            rows="2"
                            maxlength="1000"
                            :placeholder="newReqType === 'modify' ? 'Describe the change you need...' : 'Reason for cancellation...'"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20"
                        ></textarea>
                    </div>
                </div>

                <div v-if="newReqError" class="p-3 rounded-lg bg-red-50 text-red-700 text-xs flex items-center gap-2">
                    <AlertTriangle class="w-4 h-4 shrink-0" />
                    {{ newReqError }}
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t">
                    <button @click="showNewRequestDialog = false" :disabled="isSubmittingNew" class="px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-800">
                        Cancel
                    </button>
                    <button
                        v-if="newReqBooking"
                        @click="submitNewRequest"
                        :disabled="isSubmittingNew || (newReqType !== 'modify' && newReqSelectedPax.length === 0)"
                        class="px-5 py-2 text-sm font-semibold text-white bg-primary hover:bg-primary/90 rounded-lg inline-flex items-center gap-2 disabled:opacity-50"
                    >
                        <Loader2 v-if="isSubmittingNew" class="w-4 h-4 animate-spin" />
                        Submit Request
                    </button>
                </div>
            </div>
        </div>

        <!-- Details modal -->
        <div v-if="showDetailsDialog" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b pb-3">
                    <div class="font-bold text-gray-900 text-lg">Request #{{ activeRequest?.id }} Details</div>
                    <button @click="showDetailsDialog = false" class="text-gray-400 hover:text-gray-600">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <div class="grid grid-cols-2 gap-3 text-sm">
                    <div class="p-3 bg-gray-50 rounded-lg">
                        <span class="text-xs text-gray-400 block">Type</span>
                        <span class="font-semibold uppercase text-gray-800">{{ activeRequest?.type }}</span>
                    </div>
                    <div class="p-3 bg-gray-50 rounded-lg">
                        <span class="text-xs text-gray-400 block">Status</span>
                        <span class="font-semibold uppercase text-gray-800">{{ activeRequest?.status }}</span>
                    </div>
                    <div class="p-3 bg-gray-50 rounded-lg">
                        <span class="text-xs text-gray-400 block">Ticket Amount</span>
                        <span class="font-bold text-gray-900">{{ formatMoney(activeRequest?.ticket_amount, activeRequest?.currency) }}</span>
                    </div>
                    <div class="p-3 bg-gray-50 rounded-lg">
                        <span class="text-xs text-gray-400 block">Refund Amount</span>
                        <span class="font-bold text-emerald-700">{{ formatMoney(activeRequest?.refund_amount, activeRequest?.currency) }}</span>
                    </div>
                </div>

                <div v-if="activeRequest?.customer_remarks" class="p-3 bg-gray-50 rounded-lg text-sm">
                    <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Your Remarks</span>
                    <p class="text-gray-700">{{ activeRequest.customer_remarks }}</p>
                </div>

                <div v-if="activeRequest?.admin_remarks" class="p-3 bg-gray-50 rounded-lg text-sm">
                    <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Admin Remarks</span>
                    <p class="text-gray-700">{{ activeRequest.admin_remarks }}</p>
                </div>

                <div v-if="activeRequest?.failure_reason" class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                    <span class="text-xs font-semibold text-red-600 uppercase block mb-1">Status Reason</span>
                    <p>{{ activeRequest.failure_reason }}</p>
                </div>

                <div v-if="activeRequest?.passengers?.length > 0" class="space-y-1.5">
                    <span class="text-xs font-semibold text-gray-500 uppercase block">Selected Passengers</span>
                    <div class="border rounded-lg divide-y text-xs">
                        <div v-for="p in activeRequest.passengers" :key="p.id" class="p-2.5 flex items-center justify-between">
                            <span class="font-medium text-gray-800">
                                {{ paxName(p) }}
                                <span v-if="p.status" class="ml-1 px-1.5 py-0.5 rounded bg-gray-100 text-[11px] uppercase text-gray-600">{{ statusLabel(p.status) }}</span>
                            </span>
                            <span class="text-gray-500">{{ formatMoney(p.pivot?.amount, activeRequest.currency) }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end pt-3 border-t">
                    <button @click="showDetailsDialog = false" class="px-4 py-2 text-sm font-medium bg-gray-100 hover:bg-gray-200 rounded-lg transition">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
