<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useStore } from "vuex";
import moment from "moment";
import { useAuthStore } from "@/services/stores/auth";
import { useUserStore } from "@/services/stores/user";

// UI Components
import Button from "@/components/ui/button/Button.vue";
import { Badge } from "@/components/ui/badge";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import HotelBookings from "@/pages/admin/HotelBookings.vue";

// Actions
import {
    CUSTOMER_BOOKINGS,
    APPROVE_BOOKING,
    FETCH_AGENT_LEDGER,
} from "@/services/store/actions.type";

// Icons
import {
    Building2,
    Search,
    Copy,
    Check,
    ArrowRight,
    ChevronRight,
    Pencil,
    RefreshCw,
    Plane,
    AlertTriangle,
} from "lucide-vue-next";

const store = useStore();
const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

// Booking Type: Flights vs Hotels
const activeBookingType = computed(() => (route.query.type === "hotels" ? "hotels" : "flights"));

function selectBookingType(type) {
    const query = { ...route.query };
    if (type === "hotels") {
        query.type = "hotels";
    } else {
        delete query.type;
    }
    router.replace({ name: "AdminCustomerBookings", query });
}

// Reactive State
const bookings = computed(() => store.getters["flight/customerBookings"]);
const user = computed(() => authStore.user);
const emit = defineEmits(["filter-change"]);
const activeFilter = ref("all");
const tableSearch = ref("");
const copiedPnr = ref("");
const isRefreshing = ref(false);

// Live countdown
const now = ref(Date.now());
let countdownInterval;

// Status update dialog
const isStatusDialogOpen = ref(false);
const isNegativeLedgerWarningOpen = ref(false);
const ledgerWarningType = ref("negative");
const isStatusUpdating = ref(false);
const statusForm = ref({
    booking_id: null,
    status: "booked",
    required_aed: null,
});

const statusOptions = [
    "booked",
    "ticketed",
    "requested",
    "voided",
    "canceled",
];

// Ledger calculations
const selectedCustomerLedger = computed(() => store.getters["ledger/agentLedgerData"]);
const selectedCustomerLedgerBalance = computed(() => {
    const amount = selectedCustomerLedger.value?.balance ?? selectedCustomerLedger.value?.balance_money?.amount;
    const balance = typeof amount === "string" ? Number(amount.replace(/,/g, "")) : Number(amount);
    return Number.isFinite(balance) ? balance : null;
});

const isIssuingStatus = computed(() => ["ticketed", "issued"].includes(String(statusForm.value.status).toLowerCase()));
const hasNegativeSelectedCustomerLedger = computed(() => selectedCustomerLedgerBalance.value !== null && selectedCustomerLedgerBalance.value < 0);
const hasInsufficientSelectedCustomerLedger = computed(() => {
    const required = Number(statusForm.value.required_aed);
    return (
        selectedCustomerLedgerBalance.value !== null &&
        selectedCustomerLedgerBalance.value >= 0 &&
        Number.isFinite(required) &&
        required > 0 &&
        selectedCustomerLedgerBalance.value < required
    );
});

// Filtering
function filterBookings(type) {
    activeFilter.value = type;
    fetchBookings();
}

// Formatters
const formatAmount = (amount) => {
    return new Intl.NumberFormat("en-US", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(amount || 0);
};

const parseFlightData = (flightDataString) => {
    if (!flightDataString) return null;
    if (typeof flightDataString === "object") return flightDataString;
    try {
        return JSON.parse(flightDataString);
    } catch (error) {
        return null;
    }
};

const formatDate = (dateString) => {
    if (!dateString) return "—";
    const date = new Date(dateString);
    return date.toLocaleDateString("en-US", {
        weekday: "short",
        year: "numeric",
        month: "short",
        day: "numeric",
    });
};

const getRemainingTime = (expiry) => {
    if (!expiry) return "N/A";
    const expiryTime = new Date(String(expiry).replace(" ", "T")).getTime();
    const diff = expiryTime - now.value;
    if (Number.isNaN(expiryTime) || diff <= 0) return "Expired";

    const days = Math.floor(diff / (1000 * 60 * 60 * 24));
    const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
    const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
    const seconds = Math.floor((diff % (1000 * 60)) / 1000);

    let result = "";
    if (days > 0) result += `${days}d `;
    if (hours > 0 || days > 0) result += `${hours}h `;
    return `${result}${minutes}m ${seconds.toString().padStart(2, "0")}s`;
};

// Route & Flight Info Extractor
function getRouteData(booking) {
    const flight = parseFlightData(booking?.flight_data);
    let origin = null;
    let destination = null;

    const flights = flight?.leg?.flights || flight?.original?.leg?.flights || flight?.flights;
    if (Array.isArray(flights) && flights.length > 0) {
        const firstFlight = flights[0];
        const lastFlight = flights[flights.length - 1];
        origin = firstFlight?.from?.iata || firstFlight?.from?.code || (typeof firstFlight?.from === "string" ? firstFlight.from : null);
        destination = lastFlight?.to?.iata || lastFlight?.to?.code || (typeof lastFlight?.to === "string" ? lastFlight.to : null);
    }

    if ((!origin || !destination) && Array.isArray(flight?.legs) && flight.legs.length > 0) {
        const firstLeg = flight.legs[0];
        const lastLeg = flight.legs[flight.legs.length - 1];
        const firstStop = firstLeg?.stops?.[0];
        origin = firstStop?.departure?.airport?.iata_code || firstLeg?.departure_airport || null;
        const lastStops = lastLeg?.stops;
        const lastStop = lastStops && lastStops.length > 0 ? lastStops[lastStops.length - 1] : null;
        destination = lastStop?.arrival?.airport?.iata_code || lastLeg?.arrival_airport || null;
    }

    if (!origin) origin = booking?.origin || "—";
    if (!destination) destination = booking?.destination || "—";

    return { origin, destination };
}

// Copy PNR
function copyPnrToClipboard(pnr) {
    if (!pnr) return;
    if (navigator?.clipboard?.writeText) {
        navigator.clipboard.writeText(pnr);
        copiedPnr.value = pnr;
        setTimeout(() => {
            if (copiedPnr.value === pnr) copiedPnr.value = "";
        }, 2000);
    }
}

// Filtered bookings list (with local instant search)
const filteredBookingsList = computed(() => {
    let list = bookings.value?.bookings || [];
    if (!tableSearch.value.trim()) return list;

    const q = tableSearch.value.trim().toLowerCase();
    return list.filter((b) => {
        const pnr = (b.itinerary_reference || b.itinerary_ref || b.pnr || "").toLowerCase();
        const id = String(b.id || "").toLowerCase();
        const email = (b.agency_email || "").toLowerCase();
        const uid = (b?.user?.customer?.customer_uid || "").toLowerCase();
        const pax = (b.pessangers || b.passengers || []).map((p) => `${p.first_name || ""} ${p.last_name || ""}`).join(" ").toLowerCase();
        const routeInfo = getRouteData(b);
        const route = `${routeInfo.origin} ${routeInfo.destination}`.toLowerCase();
        return pnr.includes(q) || id.includes(q) || email.includes(q) || uid.includes(q) || pax.includes(q) || route.includes(q);
    });
});

// List presentation
const bookingTypes = [
    { value: "flights", label: "Flight Bookings", icon: Plane },
    { value: "hotels", label: "Hotel Bookings", icon: Building2 },
];

const statusFilters = computed(() => [
    { value: "all", label: "All", count: bookings.value?.total_count || 0 },
    { value: "ticketed", label: "Ticketed", count: bookings.value?.total_ticketed || 0 },
    { value: "booked", label: "On Hold", count: bookings.value?.total_booked || 0 },
    { value: "voided", label: "Voided", count: bookings.value?.total_voided || 0 },
    { value: "canceled", label: "Canceled", count: bookings.value?.total_canceled || 0 },
]);

const statusDots = {
    ticketed: "bg-emerald-500",
    booked: "bg-amber-500",
    voided: "bg-purple-500",
    canceled: "bg-rose-500",
};

const passengersOf = (booking) => booking.pessangers || booking.passengers || [];

function passengerName(booking) {
    const passenger = passengersOf(booking)[0];
    if (!passenger) return "—";
    return [passenger.title, passenger.first_name, passenger.last_name].filter(Boolean).join(" ");
}

function getTravelDate(booking) {
    const flight = parseFlightData(booking?.flight_data);
    return booking?.booking_source == 1
        ? flight?.leg?.flights?.[0]?.departure_at
        : flight?.dates?.[0]?.departureDate;
}

// Data fetching
function fetchBookings() {
    const selectedUserId = route.query.user_id || route.query.userId;
    store.dispatch("flight/" + CUSTOMER_BOOKINGS, {
        user_id: selectedUserId,
        userId: selectedUserId,
        userRole: user.value?.role,
        bookingFilter: activeFilter.value,
    });
}

async function refreshAll() {
    isRefreshing.value = true;
    try {
        await fetchBookings();
    } finally {
        setTimeout(() => {
            isRefreshing.value = false;
        }, 400);
    }
}

// Status dialog actions
async function openStatusDialog(booking) {
    statusForm.value.booking_id = booking.id;
    statusForm.value.status = booking.status || "booked";
    statusForm.value.required_aed = booking.price_snapshot?.aed_amount ?? booking.aed_amount ?? booking.amount ?? null;

    if (booking.agent_id) {
        await store.dispatch(`ledger/${FETCH_AGENT_LEDGER}`, {
            userId: booking.agent_id,
            currency_code: "AED",
        });
    }

    isStatusDialogOpen.value = true;
}

function requestBookingStatusUpdate() {
    if (!statusForm.value.booking_id || !statusForm.value.status) return;

    if (isIssuingStatus.value && hasNegativeSelectedCustomerLedger.value) {
        ledgerWarningType.value = "negative";
        isNegativeLedgerWarningOpen.value = true;
        return;
    }

    if (isIssuingStatus.value && hasInsufficientSelectedCustomerLedger.value) {
        ledgerWarningType.value = "insufficient";
        isNegativeLedgerWarningOpen.value = true;
        return;
    }

    updateBookingStatus();
}

function continueWithNegativeLedger() {
    isNegativeLedgerWarningOpen.value = false;
    updateBookingStatus();
}

function updateBookingStatus() {
    if (isStatusUpdating.value) return;

    isStatusUpdating.value = true;
    store.dispatch("flight/" + APPROVE_BOOKING, {
        booking_id: statusForm.value.booking_id,
        status: statusForm.value.status,
    })
        .then(() => {
            isStatusDialogOpen.value = false;
            fetchBookings();
        })
        .finally(() => {
            isStatusUpdating.value = false;
        });
}

function openBookingDetails(booking) {
    router.push({
        name: "AdminCustomerBookingsLayout",
        query: {
            booking_id: booking.id,
            pnr: booking?.itinerary_ref ? booking?.itinerary_ref : booking.pnr,
            agent_id: booking.agent_id,
            flight_mode: "B2C",
            booking_source: booking?.booking_source,
            flight_provider: booking?.flight_provider,
        },
    });
}

onMounted(() => {
    countdownInterval = setInterval(() => {
        now.value = Date.now();
    }, 1000);
    fetchBookings();
});

onUnmounted(() => clearInterval(countdownInterval));
</script>

<template>
    <section class="space-y-5">
        <!-- Booking type -->
        <div class="flex items-center justify-between gap-4 border-b border-slate-200">
            <div class="flex gap-6" role="tablist" aria-label="Booking categories">
                <button
                    v-for="type in bookingTypes"
                    :key="type.value"
                    type="button"
                    role="tab"
                    :aria-selected="activeBookingType === type.value"
                    class="-mb-px flex items-center gap-2 border-b-2 pb-3 text-base font-semibold transition cursor-pointer"
                    :class="activeBookingType === type.value ? 'border-primary text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-900'"
                    @click="selectBookingType(type.value)"
                >
                    <component :is="type.icon" class="h-4 w-4" />
                    {{ type.label }}
                </button>
            </div>
            <button
                type="button"
                :disabled="isRefreshing"
                class="mb-2 inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 cursor-pointer disabled:opacity-50"
                title="Refresh Bookings"
                @click="refreshAll"
            >
                <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': isRefreshing }" />
                <span class="hidden sm:inline">Refresh</span>
            </button>
        </div>

        <!-- Hotel Bookings -->
        <div v-if="activeBookingType === 'hotels'">
            <HotelBookings embedded />
        </div>

        <!-- Flight Bookings -->
        <div v-else class="rounded-xl bg-white shadow-sm ring-1 ring-slate-200/70">
            <!-- Status filters and search -->
            <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex flex-wrap gap-1">
                    <button
                        v-for="filter in statusFilters"
                        :key="filter.value"
                        type="button"
                        :aria-pressed="activeFilter === filter.value"
                        class="flex items-center gap-2 rounded-full px-3.5 py-1.5 text-sm font-medium transition cursor-pointer"
                        :class="activeFilter === filter.value ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                        @click="filterBookings(filter.value)"
                    >
                        {{ filter.label }}
                        <span class="text-xs tabular-nums" :class="activeFilter === filter.value ? 'text-white/70' : 'text-slate-400'">
                            {{ filter.count }}
                        </span>
                    </button>
                </div>

                <div class="relative w-full lg:w-72">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                        v-model="tableSearch"
                        type="text"
                        placeholder="Search PNR, name, route..."
                        class="w-full rounded-full border-0 bg-slate-100 py-2 pl-9 pr-4 text-sm text-slate-900 placeholder:text-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/40"
                    />
                </div>
            </div>

            <!-- Column labels -->
            <div class="booking-grid hidden border-b border-slate-100 px-5 py-2.5 text-xs font-medium text-slate-400 md:grid">
                <span>Trip</span>
                <span>Passenger &amp; customer</span>
                <span>Reference</span>
                <span>Status</span>
                <span class="text-right">Action</span>
            </div>

            <ul class="divide-y divide-slate-100">
                <li
                    v-for="booking in filteredBookingsList"
                    :key="booking.id"
                    class="booking-grid grid cursor-pointer px-5 py-4 transition-colors hover:bg-slate-50"
                    @click="openBookingDetails(booking)"
                >
                    <!-- Trip -->
                    <div class="min-w-0">
                        <p class="flex items-center gap-2 text-base font-bold text-slate-900">
                            {{ getRouteData(booking).origin }}
                            <ArrowRight class="h-3.5 w-3.5 shrink-0 text-slate-300" />
                            {{ getRouteData(booking).destination }}
                        </p>
                        <p class="mt-0.5 truncate text-sm text-slate-500">{{ formatDate(getTravelDate(booking)) }}</p>
                    </div>

                    <!-- Passenger and customer -->
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-slate-800" :title="passengerName(booking)">
                            {{ passengerName(booking) }}
                            <span v-if="passengersOf(booking).length > 1" class="font-normal text-slate-400">
                                +{{ passengersOf(booking).length - 1 }}
                            </span>
                        </p>
                        <p class="mt-0.5 truncate text-sm text-slate-500" :title="booking.agency_email">
                            {{ booking?.user?.customer?.customer_uid || "—" }}
                            <template v-if="booking.agency_email"> · {{ booking.agency_email }}</template>
                        </p>
                    </div>

                    <!-- Reference -->
                    <div class="min-w-0">
                        <div class="flex items-center gap-1">
                            <span class="truncate font-mono text-sm font-bold text-primary">
                                {{ booking.itinerary_ref || booking.pnr || "—" }}
                            </span>
                            <button
                                v-if="booking.itinerary_ref || booking.pnr"
                                type="button"
                                class="shrink-0 rounded p-1 text-slate-300 hover:bg-slate-100 hover:text-slate-700 cursor-pointer"
                                title="Copy PNR"
                                @click.stop="copyPnrToClipboard(booking.itinerary_ref || booking.pnr)"
                            >
                                <Check v-if="copiedPnr === (booking.itinerary_ref || booking.pnr)" class="h-3.5 w-3.5 text-emerald-600" />
                                <Copy v-else class="h-3.5 w-3.5" />
                            </button>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">
                            #{{ booking.id }} · {{ parseFlightData(booking?.flight_data)?.provider?.name || booking?.flight_provider || "GDS" }}
                            <span v-if="booking.created_at" class="block">
                                Booked {{ moment(booking.created_at).format("DD MMM YYYY, hh:mm A") }}
                            </span>
                        </p>
                    </div>

                    <!-- Status and expiry -->
                    <div class="min-w-0">
                        <p class="flex items-center gap-2 text-sm font-semibold capitalize text-slate-800">
                            <span class="h-2 w-2 shrink-0 rounded-full" :class="statusDots[booking.status] || 'bg-slate-400'"></span>
                            {{ booking.status || "Unknown" }}
                        </p>
                        <p v-if="booking?.status?.toLowerCase() === 'booked'" class="mt-0.5 pl-4 text-xs tabular-nums text-amber-700">
                            {{ getRemainingTime(booking.expiry_time) }}
                        </p>
                    </div>

                    <!-- Actions -->
                    <div class="col-span-2 flex items-center justify-end gap-1 md:col-span-1">
                        <button
                            type="button"
                            class="rounded-lg p-1.5 text-slate-400 transition hover:bg-primary/10 hover:text-primary cursor-pointer"
                            title="Update Status"
                            aria-label="Update Status"
                            @click.stop="openStatusDialog(booking)"
                        >
                            <Pencil class="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            class="rounded-lg p-1.5 text-slate-400 transition hover:bg-primary/10 hover:text-primary cursor-pointer"
                            title="View Details"
                            @click.stop="openBookingDetails(booking)"
                        >
                            <ChevronRight class="h-4 w-4" />
                        </button>
                    </div>
                </li>
            </ul>

            <!-- Empty State -->
            <div v-if="filteredBookingsList.length === 0" class="px-6 py-16 text-center">
                <Plane class="mx-auto mb-2 h-8 w-8 -rotate-45 text-slate-300" />
                <p class="text-sm font-semibold text-slate-800">No bookings found</p>
                <p class="mt-1 text-sm text-slate-400">No bookings match the selected filters or search query.</p>
                <button
                    v-if="activeFilter !== 'all' || tableSearch"
                    type="button"
                    class="mt-3 rounded-lg px-3 py-1.5 text-sm font-semibold text-primary hover:bg-primary/10 cursor-pointer"
                    @click="activeFilter = 'all'; tableSearch = ''; fetchBookings();"
                >
                    Clear Filters
                </button>
            </div>

            <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-400">
                Showing {{ filteredBookingsList.length }} booking records
            </p>
        </div>

        <!-- Status Dialog -->
        <Dialog v-model:open="isStatusDialogOpen">
            <DialogContent class="sm:max-w-md rounded border border-slate-200 bg-white p-5 shadow-lg">
                <DialogHeader>
                    <DialogTitle class="text-base font-bold text-slate-900">Update Booking Status</DialogTitle>
                    <DialogDescription class="text-xs text-slate-500">
                        Select a new status and confirm changes for booking #{{ statusForm.booking_id }}.
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4 py-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                            Status State
                        </label>
                        <div class="relative">
                            <select
                                v-model="statusForm.status"
                                class="w-full appearance-none rounded border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-900 shadow-2xs focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                            >
                                <option disabled value="">Select status</option>
                                <option v-for="status in statusOptions" :key="status" :value="status">
                                    {{ status.toUpperCase() }}
                                </option>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-slate-400 text-xs">
                                ▼
                            </div>
                        </div>
                    </div>
                </div>

                <DialogFooter class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        @click="isStatusDialogOpen = false"
                        class="rounded border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        Cancel
                    </button>
                    <button
                        @click="requestBookingStatusUpdate"
                        :disabled="isStatusUpdating"
                        class="rounded bg-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary/90 disabled:opacity-50 cursor-pointer"
                    >
                        {{ isStatusUpdating ? "Saving..." : "Save Changes" }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Negative Ledger Warning Dialog -->
        <Dialog v-model:open="isNegativeLedgerWarningOpen">
            <DialogContent class="sm:max-w-md rounded border border-rose-200 bg-white p-5 shadow-lg">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2 text-base font-bold text-rose-700">
                        <AlertTriangle class="h-5 w-5 text-rose-600" />
                        {{ ledgerWarningType === "negative" ? "Negative Ledger Balance" : "Insufficient Balance" }}
                    </DialogTitle>
                    <DialogDescription class="text-xs text-slate-500">
                        Review customer balance before setting booking to {{ statusForm.status.toUpperCase() }}.
                    </DialogDescription>
                </DialogHeader>

                <div class="rounded border border-rose-200 bg-rose-50/70 p-3.5 my-2">
                    <p v-if="ledgerWarningType === 'negative'" class="text-xs font-bold text-rose-900" dir="ltr">
                        Customer Ledger Balance: -AED {{ formatAmount(Math.abs(selectedCustomerLedgerBalance || 0)) }}
                    </p>
                    <template v-else>
                        <p class="text-xs font-bold text-rose-900" dir="ltr">
                            Customer Ledger Balance: AED {{ formatAmount(selectedCustomerLedgerBalance || 0) }}
                        </p>
                        <p class="mt-1 text-xs font-bold text-rose-900" dir="ltr">
                            Required Amount: AED {{ formatAmount(Number(statusForm.required_aed) || 0) }}
                        </p>
                    </template>
                    <p class="mt-2 text-xs text-rose-700">
                        {{ ledgerWarningType === "negative"
                            ? "This customer’s ledger is currently in negative standing."
                            : "This customer’s available balance is not sufficient to cover this booking." }}
                        Are you sure you wish to continue and set this booking to {{ statusForm.status.toUpperCase() }}?
                    </p>
                </div>

                <DialogFooter class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        @click="isNegativeLedgerWarningOpen = false"
                        class="rounded border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        Cancel
                    </button>
                    <button
                        @click="continueWithNegativeLedger"
                        :disabled="isStatusUpdating"
                        class="rounded bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-50 cursor-pointer"
                    >
                        {{ isStatusUpdating ? "Updating..." : "Continue & Update Status" }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </section>
</template>

<style scoped>
/* One column set shared by the labels and every booking row */
.booking-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem 1rem;
}

@media (min-width: 768px) {
    .booking-grid {
        grid-template-columns: minmax(0, 1.1fr) minmax(0, 1.6fr) minmax(0, 1.3fr) minmax(0, 0.8fr) 6.5rem;
        align-items: center;
    }
}
</style>
