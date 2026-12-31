<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import { useStore } from "vuex";
import { useRoute, useRouter } from "vue-router";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import { Textarea } from "@/components/ui/textarea";

import {
    ArrowLeft,
    UserIcon,
    ImageIcon,
    UploadIcon,
    SaveIcon,
    UserPlusIcon,
    CalendarIcon,
    CheckCircleIcon,
    Plus,
    Receipt,
    ShoppingCart,
    Ban,
    CheckCircle2,
    CirclePause,
    Clock,
    DollarSign,
    Mail,
    Phone,
    MapPin,
    Wallet,
    Search,
    Hash,
    Coins,
    LayoutGrid,
    Plane,
    BookText,
    ArrowRight,
    ChevronRight,
    Copy,
    Check,
} from "lucide-vue-next";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { Input } from "@/components/ui/input";
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue
} from "@/components/ui/select";
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from "@/components/ui/dialog";

import {
    FETCH_AGENT_DATA,
    UPDATE_USER_STATUS,
    FETCH_DEPOSIT_DATA,
    SAVE_AGENT_MARGIN,
    FETCH_AGENT_LEDGER,
    CUSTOMER_BOOKINGS,
    SAVE_AGENT_CHARGES,
    UPDATE_CARD_ALLOWANCE,
    FETCH_CUSTOMER_DATA,
    UPDATE_CUSTOMER_TYPE
} from "@/services/store/actions.type";
import moment from "moment";
import { formatAmount } from "@/lib/utils";
import apiService from "@/services/store/apiService";
import { useAuthStore } from "@/services/stores/auth";

const authStore = useAuthStore();
const authUser = computed(() => authStore.user);
const store = useStore();
const route = useRoute();
const router = useRouter();
const discount = ref(0);
let isOpen = ref(false);
const amount = ref(0);
const validationErrors = ref([]);

const loading = ref(true);
const error = ref(null);
const charges = ref("");
const chargesDate = ref("");
const chargesDec = ref("");
const chargeType = ref("charge");
const isDiscountOpen = ref(false);
const receipt = ref(null)
const maxFileSize = 2 * 1024 * 1024 // 2 MB
let isChargesOpen = ref(false);
let isEidOpen = ref(false);
let isLicenseOpen = ref(false);


const agentData = computed(() => store.getters["customer/customer"]);
const isSaving = computed(() => store.getters["user/isSaving"]);
const agentLedger = computed(() => store.getters["ledger/agentLedgerData"]);
const bookings = computed(() => store.getters["flight/customerBookings"]);
const agentDepositData = computed(() => store.getters["deposit/depositData"]);
const activeFilter = ref("all");




const isFormValid = computed(() => charges.value && chargesDate.value && chargesDec.value);
const customerRole = computed(() => agentData.value?.user?.role || agentData.value?.role || "customer");
const customerBookingMode = computed(() => customerRole.value === "customer" ? "B2C" : "B2B");

function formatAdminMoney(money, fallbackAmount = 0) {
    return formatAmount(money?.amount ?? fallbackAmount, money?.currency ?? "AED");
}

function fetchAgentLedger() {
    if (route.query.customer_id) {
        try {
            store.dispatch(`ledger/${FETCH_AGENT_LEDGER}`, {
                userId: route.query.customer_id,
                currency_code: "AED",
            });
            loading.value = false;
        } catch (err) {
            error.value = "Failed to load user data. Please try again.";
            loading.value = false;
        }
    } else {
        error.value = "No user ID provided.";
        loading.value = false;
    }
}


function updateCardAllowance() {
    const newStatus = !agentData?.value.is_card_allowed;

    try {
        store.dispatch(`user/${UPDATE_CARD_ALLOWANCE}`, {
            is_card_allowed: newStatus ? 1 : 0,
            userId: route.query.customer_id,
        });
    } catch (err) {
        console.error("Failed to update user status:", err);
        // Optionally, show an error message to the user
    }
    fetchAgent();
}

function fetchCustomerDeposits() {
    if (route.query.customer_id) {
        try {
            store.dispatch(`deposit/${FETCH_DEPOSIT_DATA}`, {
                userId: route.query.customer_id,
                currency_code: "AED",
            });
            loading.value = false;
        } catch (err) {
            error.value = "Failed to load user data. Please try again.";
            loading.value = false;
        }
    } else {
        error.value = "No user ID provided.";
        loading.value = false;
    }
}

async function fetchAgent() {
    if (route.query.customer_id) {
        console.log('Fetching agent with ID: ' + route.query.customer_id);
        try {
            await store.dispatch(`customer/${FETCH_CUSTOMER_DATA}`, {
                id: route.query.customer_id,
            });
            loading.value = false;
        } catch (err) {
            error.value = "Failed to load user data. Please try again.";
            loading.value = false;
        }
    } else {
        error.value = "No user ID provided.";
        loading.value = false;
    }
}
function openDialog() {
    isOpen.value = true;
}
function openDiscountDialog() {
    isDiscountOpen.value = true;
}

function closeDialog() {
    isOpen.value = false;
}
function closeDiscountDialog() {
    isDiscountOpen.value = false;
}
function openChargesDialog() {
    isChargesOpen.value = true;
}

function closeChargesDialog() {
    isChargesOpen.value = false;
}


function openEidDialog() {
    isEidOpen.value = true;
}

function closeEidDialog() {
    isEidOpen.value = false;
}


function openLicenseDialog() {
    isLicenseOpen.value = true;
}


function closeLicenseDialog() {
    isLicenseOpen.value = false;
}

function setMargin() {
    let errors = [];

    if (amount.value === "" || amount.value === null || amount.value === undefined) {
        errors.push("Discount amount is required.");
    }

    if (errors.length > 0) {
        validationErrors.value = errors;
        return;
    }

    validationErrors.value = [];

    store
        .dispatch("user/" + SAVE_AGENT_MARGIN, {
            margin_amount: amount.value,
            agentId: route.query.customer_id,
        })
        .then(() => {
            closeDialog();
            amount.value = null;
            fetchAgent();
        });
}

function setDiscount() {
    let errors = [];

    if (discount.value === "" || discount.value === null || discount.value === undefined) {
        errors.push("Discount amount is required.");
    }


    if (errors.length > 0) {
        validationErrors.value = errors;
        return;
    }

    validationErrors.value = [];

    store
        .dispatch("user/" + SAVE_AGENT_MARGIN, {
            discount_amount: discount.value,
            agentId: route.query.customer_id,
        })
        .then(() => {
            closeDiscountDialog();
            discount.value = null;
            fetchAgent();
        });
}
const capitalize = (string) => {
    return string.charAt(0).toUpperCase() + string.slice(1);
};
function saveCharges() {
    let errors = [];

    if (!charges.value) {
        errors.push("Amount is required.");
    }
    if (!chargesDate.value) {
        errors.push("Date is required.");
    }
    if (!chargesDec.value) {
        errors.push("Description is required.");
    }

    if (errors.length > 0) {
        validationErrors.value = errors;
        return;
    }

    validationErrors.value = [];
    // Create FormData object
    const formData = new FormData();
    formData.append("amount", charges.value);
    formData.append("date", chargesDate.value);
    formData.append("additional_details", chargesDec.value); // match backend field
    formData.append("chargeType", chargeType.value);       // match backend field
    formData.append("user_id", route?.query.customer_id);

    if (receipt.value) {
        formData.append("receipt", receipt.value);
    }

    store
        .dispatch("user/" + SAVE_AGENT_CHARGES, formData)
        .then(() => {
            closeChargesDialog();

            charges.value = null;
            chargesDate.value = null;
            chargesDec.value = null;
            receipt.value = null;

            fetchAgentLedger();
        });
}


// function updateUserStatus(event) {
//     const usreStatus = event.target.checked ? 1 : 0;

//     store.dispatch("user/" + UPDATE_USER_STATUS, {
//         status: usreStatus,
//         userId: route.query.customer_id,
//     });
// }

function updateUserStatus() {
    const newStatus = !agentData?.value.is_approved;

    try {
        store.dispatch(`user/${UPDATE_USER_STATUS}`, {
            status: newStatus ? 1 : 0,
            userId: route.query.customer_id,
        });
    } catch (err) {
        console.error("Failed to update user status:", err);
        // Optionally, show an error message to the user
    }
    fetchAgent();
}

function handleFileUpload(event) {
    const file = event.target.files[0]
    error.value = null

    if (!file) {
        receipt.value = null
        return
    }

    // Check type
    if (file.type !== "application/pdf") {
        error.value = "Only PDF files are allowed."
        receipt.value = null
        return
    }

    // Check size
    if (file.size > maxFileSize) {
        error.value = "File size must not exceed 2 MB."
        receipt.value = null
        return
    }

    // If valid, store file
    receipt.value = file
}

const formatDate = (dateString) => {
    return new Date(dateString).toLocaleDateString("en-US", {
        year: "numeric",
        month: "long",
        day: "numeric",
    });
};
function fetchBookingsData() {
    if (!route.query.customer_id) {
        error.value = "No user ID provided.";
        return;
    }
    store.dispatch("flight/" + CUSTOMER_BOOKINGS, {
        user_id: route.query.customer_id,
        userRole: customerRole.value,
        userId: route.query.customer_id,
        booking_mode: customerBookingMode.value,
        bookingFilter: activeFilter.value,
    });
}

function filterBookings(status) {
    activeFilter.value = status;
    fetchBookingsData();
}


// ---- Redesign helpers ----
const activeTab = ref("overview");
const ledgerSearch = ref("");

const fullName = computed(() => `${agentData.value?.name || ""} ${agentData.value?.last_name || ""}`.trim() || "Customer");
const initials = computed(() => {
    const a = (agentData.value?.name || "").charAt(0);
    const b = (agentData.value?.last_name || "").charAt(0);
    return (a + b).toUpperCase() || "C";
});

const ledgerRows = computed(() => agentLedger.value?.ledger || []);
const filteredLedger = computed(() => {
    const q = ledgerSearch.value.trim().toLowerCase();
    if (!q) return ledgerRows.value;
    return ledgerRows.value.filter((t) =>
        [t.date, t.transaction_type, t.reference_id, t.details]
            .some((v) => String(v ?? "").toLowerCase().includes(q))
    );
});
const ledgerTotals = computed(() => {
    let debit = 0, credit = 0;
    ledgerRows.value.forEach((t) => {
        debit += Number(t.debit) || 0;
        credit += Number(t.credit) || 0;
    });
    return { debit, credit };
});
const isAmountSet = (v) => Number(v) !== 0 && v !== null && v !== undefined && v !== "";

const depositSplit = computed(() => {
    const a = Number(agentDepositData.value?.totalApprovedDeposits?.amount) || 0;
    const p = Number(agentDepositData.value?.totalPendingDeposits?.amount) || 0;
    const total = a + p;
    return { approved: total ? (a / total) * 100 : 0, pending: total ? (p / total) * 100 : 0, total };
});

// ---- Booking list (same presentation as the main Bookings section) ----
const tableSearch = ref("");
const copiedPnr = ref("");
const now = ref(Date.now());
let countdownInterval = null;

const parseFlightData = (v) => {
    if (!v) return null;
    if (typeof v === "object") return v;
    try { return JSON.parse(v); } catch (e) { return null; }
};
const formatBookingDate = (dateString) => {
    if (!dateString) return "—";
    return new Date(dateString).toLocaleDateString("en-US", { weekday: "short", year: "numeric", month: "short", day: "numeric" });
};
const getRemainingTime = (expiry) => {
    if (!expiry) return "N/A";
    const expiryTime = new Date(String(expiry).replace(" ", "T")).getTime();
    const diff = expiryTime - now.value;
    if (Number.isNaN(expiryTime) || diff <= 0) return "Expired";
    const days = Math.floor(diff / 86400000);
    const hours = Math.floor((diff % 86400000) / 3600000);
    const minutes = Math.floor((diff % 3600000) / 60000);
    const seconds = Math.floor((diff % 60000) / 1000);
    let result = "";
    if (days > 0) result += `${days}d `;
    if (hours > 0 || days > 0) result += `${hours}h `;
    return `${result}${minutes}m ${String(seconds).padStart(2, "0")}s`;
};
function getRouteData(booking) {
    const flight = parseFlightData(booking?.flight_data);
    let origin = null, destination = null;
    const flights = flight?.leg?.flights || flight?.original?.leg?.flights || flight?.flights;
    if (Array.isArray(flights) && flights.length > 0) {
        const f = flights[0], l = flights[flights.length - 1];
        origin = f?.from?.iata || f?.from?.code || (typeof f?.from === "string" ? f.from : null);
        destination = l?.to?.iata || l?.to?.code || (typeof l?.to === "string" ? l.to : null);
    }
    if ((!origin || !destination) && Array.isArray(flight?.legs) && flight.legs.length > 0) {
        const fl = flight.legs[0], ll = flight.legs[flight.legs.length - 1];
        origin = origin || fl?.stops?.[0]?.departure?.airport?.iata_code || fl?.departure_airport || null;
        const ls = ll?.stops;
        destination = destination || (ls && ls.length > 0 ? ls[ls.length - 1]?.arrival?.airport?.iata_code : null) || ll?.arrival_airport || null;
    }
    return { origin: origin || booking?.origin || "—", destination: destination || booking?.destination || "—" };
}
function getTravelDate(booking) {
    const flight = parseFlightData(booking?.flight_data);
    return booking?.booking_source == 1 ? flight?.leg?.flights?.[0]?.departure_at : flight?.dates?.[0]?.departureDate;
}
const passengersOf = (booking) => booking.pessangers || booking.passengers || [];
function passengerName(booking) {
    const p = passengersOf(booking)[0];
    return p ? [p.title, p.first_name, p.last_name].filter(Boolean).join(" ") : "—";
}
function copyPnrToClipboard(pnr) {
    if (!pnr || !navigator?.clipboard?.writeText) return;
    navigator.clipboard.writeText(pnr);
    copiedPnr.value = pnr;
    setTimeout(() => { if (copiedPnr.value === pnr) copiedPnr.value = ""; }, 2000);
}
const statusDots = { ticketed: "bg-emerald-500", booked: "bg-amber-500", voided: "bg-purple-500", canceled: "bg-rose-500" };
const statusFilters = computed(() => [
    { value: "all", label: "All", count: bookings.value?.total_count || 0 },
    { value: "ticketed", label: "Ticketed", count: bookings.value?.total_ticketed || 0 },
    { value: "booked", label: "On Hold", count: bookings.value?.total_booked || 0 },
    { value: "voided", label: "Voided", count: bookings.value?.total_voided || 0 },
    { value: "canceled", label: "Canceled", count: bookings.value?.total_canceled || 0 },
]);
const filteredBookingsList = computed(() => {
    const list = bookings.value?.bookings || [];
    const q = tableSearch.value.trim().toLowerCase();
    if (!q) return list;
    return list.filter((b) => {
        const pnr = (b.itinerary_reference || b.itinerary_ref || b.pnr || "").toLowerCase();
        const pax = passengersOf(b).map((p) => `${p.first_name || ""} ${p.last_name || ""}`).join(" ").toLowerCase();
        const r = getRouteData(b);
        return pnr.includes(q) || String(b.id || "").includes(q) || (b.agency_email || "").toLowerCase().includes(q)
            || pax.includes(q) || `${r.origin} ${r.destination}`.toLowerCase().includes(q);
    });
});
const visibleBookings = computed(() => activeTab.value === "overview" ? filteredBookingsList.value.slice(0, 5) : filteredBookingsList.value);
function openBooking(b) {
    if (authUser.value?.role !== "admin") return;
    router.push({
        name: "AdminCustomerBookingsLayout",
        query: {
            booking_id: b.id,
            pnr: b?.itinerary_ref ? b.itinerary_ref : b.pnr,
            agent_id: b.agent_id,
            flight_mode: "B2C",
            booking_source: b?.booking_source,
            flight_provider: b?.flight_provider,
        },
    });
}
const customerMode = computed(() => agentData.value?.user?.mode || "B2C");
const modeSaving = ref(false);
async function toggleCustomerMode() {
    if (modeSaving.value) return;
    const next = customerMode.value === "B2B" ? "B2C" : "B2B";
    if (!window.confirm(`Convert ${fullName.value} from ${customerMode.value} to ${next}?`)) return;
    modeSaving.value = true;
    try {
        await store.dispatch(`customer/${UPDATE_CUSTOMER_TYPE}`, {
            user_id: agentData.value?.user?.id || route.query.customer_id,
            mode: next,
        });
    } finally {
        // Reload so the page always shows what the server actually saved
        await fetchAgent();
        modeSaving.value = false;
    }
}
function goBack() {
    const role = authUser.value?.role;
    if (role === "salesman") router.push({ name: "SalesmanUsers" });
    else if (role === "reservation") router.push({ name: "ReservationUsers" });
    else if (role === "admin") router.push({ name: "Customers" });
}

onMounted(async () => {
    // Arriving from the list or a notification: this customer is no longer new.
    if (route.query.customer_id && authStore.user?.role === "admin") {
        apiService.markAdminSeen("customers", route.query.customer_id).catch(() => {});
    }

    countdownInterval = setInterval(() => { now.value = Date.now(); }, 1000);
    // fetchUser();

    fetchAgentLedger();
    await fetchAgent();
    fetchCustomerDeposits();
    fetchBookingsData();
    //fetchAgentDeposits();

});
onUnmounted(() => clearInterval(countdownInterval));
</script>
<template>
    <div class="min-h-screen p-4 sm:p-6">
        <div class="mx-auto max-w-[1500px]">
            <!-- Top bar -->
            <div class="mb-5 flex items-center gap-3 text-sm">
                <button type="button" @click="goBack"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-1.5 font-medium text-gray-600 shadow-sm transition hover:text-primary">
                    <ArrowLeft class="h-4 w-4" /> Customers
                </button>
                <span class="text-slate-300">/</span>
                <span class="font-semibold text-gray-900">{{ fullName }}</span>
            </div>

            <div v-if="loading" class="py-24 text-center text-gray-500">Loading customer…</div>
            <div v-else-if="error && !agentData" class="py-24 text-center text-rose-600">{{ error }}</div>

            <div v-else-if="agentData" class="grid gap-6 lg:grid-cols-[320px_minmax(0,1fr)] lg:items-start">
                <!-- ============ Profile rail ============ -->
                <aside class="overflow-hidden rounded-xl border bg-white shadow-sm lg:sticky lg:top-6">
                    <div class="bg-gradient-to-b from-primary/10 to-transparent px-6 pb-5 pt-8">
                        <div class="flex flex-col items-center text-center">
                            <div class="flex h-24 w-24 items-center justify-center overflow-hidden rounded-full border-4 border-white bg-primary/10 shadow ring-1 ring-primary/20">
                                <img v-if="agentData?.agent_data?.logo" :src="agentData.agent_data.logo"
                                    :alt="`Logo of ${agentData.agent_data.company_name}`" class="h-full w-full object-contain p-2" />
                                <span v-else class="text-3xl font-bold tracking-wide text-primary">{{ initials }}</span>
                            </div>
                            <h2 class="mt-4 text-xl font-bold leading-tight text-gray-900">{{ fullName }}</h2>
                            <p class="mt-1 text-sm text-gray-500">
                                {{ agentData.agent_data?.company_name || 'Individual Customer' }}
                            </p>
                            <div class="mt-3 flex flex-wrap justify-center gap-2 text-[11px] font-semibold uppercase tracking-wider">
                                <span class="rounded-full bg-gray-100 px-2.5 py-1 text-gray-600">{{ customerRole }}</span>
                                <span class="rounded-full bg-primary/10 px-2.5 py-1 text-primary">{{ customerMode }}</span>
                                <span v-if="agentData?.preferred_currency" class="rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-700">
                                    {{ agentData.preferred_currency }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <ul class="space-y-4 border-t px-6 py-5 text-sm">
                        <li class="flex items-start gap-3">
                            <Hash class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                            <div class="min-w-0"><p class="text-xs text-gray-500">Customer ID</p>
                                <p class="font-medium text-gray-900">{{ agentData.user?.id || agentData.id }}</p></div>
                        </li>
                        <li class="flex items-start gap-3">
                            <Mail class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                            <div class="min-w-0"><p class="text-xs text-gray-500">Email</p>
                                <p class="break-all font-medium text-gray-900">{{ agentData.email }}</p></div>
                        </li>
                        <li class="flex items-start gap-3">
                            <Phone class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                            <div class="min-w-0"><p class="text-xs text-gray-500">Phone</p>
                                <p class="font-medium text-gray-900">{{ agentData.phone || 'N/A' }}</p></div>
                        </li>
                        <li class="flex items-start gap-3">
                            <MapPin class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                            <div class="min-w-0"><p class="text-xs text-gray-500">Address</p>
                                <p class="font-medium text-gray-900">{{ agentData.address || 'N/A' }}</p></div>
                        </li>
                        <li class="flex items-start gap-3">
                            <CalendarIcon class="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                            <div class="min-w-0"><p class="text-xs text-gray-500">Member since</p>
                                <p class="font-medium text-gray-900">{{ formatDate(agentData.created_at) }}</p></div>
                        </li>
                    </ul>

                    <div v-if="authUser?.role === 'admin'" class="border-t px-6 py-4">
                        <p class="mb-2 text-xs text-gray-500">Customer type</p>
                        <div class="flex items-center justify-between gap-3 rounded-lg bg-gray-50 px-3 py-2.5">
                            <span :class="['text-sm font-semibold', customerMode === 'B2C' ? 'text-primary' : 'text-gray-400']">B2C</span>
                            <button type="button" role="switch" :aria-checked="customerMode === 'B2B'"
                                :disabled="modeSaving" @click="toggleCustomerMode"
                                :title="`Convert to ${customerMode === 'B2B' ? 'B2C' : 'B2B'}`"
                                :class="['relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition disabled:opacity-50',
                                    customerMode === 'B2B' ? 'bg-primary' : 'bg-gray-300']">
                                <span :class="['inline-block h-5 w-5 transform rounded-full bg-white shadow transition',
                                    customerMode === 'B2B' ? 'translate-x-5' : 'translate-x-0.5']"></span>
                            </button>
                            <span :class="['text-sm font-semibold', customerMode === 'B2B' ? 'text-primary' : 'text-gray-400']">B2B</span>
                        </div>
                        <p class="mt-2 text-xs text-gray-400">{{ modeSaving ? 'Saving…' : 'Switch to convert this customer.' }}</p>
                    </div>

                    <div v-if="authUser?.role === 'admin' || authUser?.role === 'reservation'" class="border-t p-4">
                        <Button class="w-full gap-2 text-white" @click="openChargesDialog" type="button">
                            <Plus class="h-4 w-4" /> Add Charges
                        </Button>
                    </div>
                </aside>

                <!-- ============ Main ============ -->
                <main class="min-w-0 space-y-6">
                    <!-- Balance hero -->
                    <section class="rounded-xl border bg-white p-6 shadow-sm">
                        <div class="flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
                            <div>
                                <p class="flex items-center gap-2 text-sm font-medium text-gray-500">
                                    <Wallet class="h-4 w-4" /> Current balance
                                </p>
                                <p class="mt-1 text-4xl font-bold tracking-tight text-primary sm:text-5xl">
                                    {{ formatAdminMoney(agentLedger?.balance_money, agentLedger?.balance) }}
                                </p>
                            </div>
                            <div class="grid grid-cols-3 gap-6 text-sm">
                                <div>
                                    <p class="text-gray-500">Approved</p>
                                    <p class="mt-0.5 text-lg font-bold text-emerald-600">{{ formatAdminMoney(agentDepositData?.totalApprovedDeposits) }}</p>
                                </div>
                                <div>
                                    <p class="text-gray-500">Pending</p>
                                    <p class="mt-0.5 text-lg font-bold text-amber-600">{{ formatAdminMoney(agentDepositData?.totalPendingDeposits) }}</p>
                                </div>
                                <div>
                                    <p class="text-gray-500">Bookings</p>
                                    <p class="mt-0.5 text-lg font-bold text-gray-900">{{ bookings?.total_count || 0 }}</p>
                                </div>
                            </div>
                        </div>
                        <div class="mt-5">
                            <div class="flex h-2 overflow-hidden rounded-full bg-gray-100">
                                <div class="bg-emerald-500 transition-all" :style="{ width: depositSplit.approved + '%' }"></div>
                                <div class="bg-amber-400 transition-all" :style="{ width: depositSplit.pending + '%' }"></div>
                            </div>
                            <p class="mt-2 text-xs text-gray-400">
                                {{ depositSplit.total ? 'Deposit mix: approved vs pending' : 'No deposits yet' }}
                            </p>
                        </div>
                    </section>

                    <!-- Tabs -->
                    <div class="flex gap-6 border-b text-sm font-semibold">
                        <button v-for="t in [{k:'overview',l:'Overview',i:LayoutGrid},{k:'bookings',l:'Bookings',i:Plane},{k:'ledger',l:'Ledger',i:BookText}]"
                            :key="t.k" type="button" @click="activeTab = t.k"
                            :class="['-mb-px flex items-center gap-2 border-b-2 px-1 pb-3 transition',
                                activeTab === t.k ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-800']">
                            <component :is="t.i" class="h-4 w-4" /> {{ t.l }}
                        </button>
                    </div>

                    <!-- Bookings: same layout as the main Bookings section -->
                    <section v-if="activeTab === 'overview' || activeTab === 'bookings'" class="rounded-xl bg-white shadow-sm ring-1 ring-slate-200/70">
                        <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 lg:flex-row lg:items-center lg:justify-between">
                            <div class="flex flex-wrap gap-1">
                                <button v-for="filter in statusFilters" :key="filter.value" type="button"
                                    :aria-pressed="activeFilter === filter.value"
                                    class="flex cursor-pointer items-center gap-2 rounded-full px-3.5 py-1.5 text-sm font-medium transition"
                                    :class="activeFilter === filter.value ? 'bg-primary text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                                    @click="filterBookings(filter.value)">
                                    {{ filter.label }}
                                    <span class="text-xs tabular-nums" :class="activeFilter === filter.value ? 'text-white/70' : 'text-slate-400'">{{ filter.count }}</span>
                                </button>
                            </div>
                            <div class="relative w-full lg:w-72">
                                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input v-model="tableSearch" type="text" placeholder="Search PNR, name, route..."
                                    class="w-full rounded-full border-0 bg-slate-100 py-2 pl-9 pr-4 text-sm text-slate-900 placeholder:text-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/40" />
                            </div>
                        </div>

                        <div class="booking-grid hidden border-b border-slate-100 px-5 py-2.5 text-xs font-medium text-slate-400 md:grid">
                            <span>Trip</span>
                            <span>Passenger &amp; customer</span>
                            <span>Reference</span>
                            <span>Status</span>
                            <span class="text-right">Action</span>
                        </div>

                        <ul class="divide-y divide-slate-100">
                            <li v-for="booking in visibleBookings" :key="booking.id"
                                class="booking-grid grid px-5 py-4 transition-colors hover:bg-slate-50"
                                :class="authUser?.role === 'admin' ? 'cursor-pointer' : ''"
                                @click="openBooking(booking)">
                                <!-- Trip -->
                                <div class="min-w-0">
                                    <p class="flex items-center gap-2 text-base font-bold text-slate-900">
                                        {{ getRouteData(booking).origin }}
                                        <ArrowRight class="h-3.5 w-3.5 shrink-0 text-slate-300" />
                                        {{ getRouteData(booking).destination }}
                                    </p>
                                    <p class="mt-0.5 truncate text-sm text-slate-500">{{ formatBookingDate(getTravelDate(booking)) }}</p>
                                </div>

                                <!-- Passenger and customer -->
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-800" :title="passengerName(booking)">
                                        {{ passengerName(booking) }}
                                        <span v-if="passengersOf(booking).length > 1" class="font-normal text-slate-400">+{{ passengersOf(booking).length - 1 }}</span>
                                    </p>
                                    <p class="mt-0.5 truncate text-sm text-slate-500" :title="booking.agency_email">
                                        {{ booking?.user?.customer?.customer_uid || "—" }}
                                        <template v-if="booking.agency_email"> · {{ booking.agency_email }}</template>
                                    </p>
                                </div>

                                <!-- Reference -->
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1">
                                        <span class="truncate font-mono text-sm font-bold text-primary">{{ booking.itinerary_ref || booking.pnr || "—" }}</span>
                                        <button v-if="booking.itinerary_ref || booking.pnr" type="button"
                                            class="shrink-0 cursor-pointer rounded p-1 text-slate-300 hover:bg-slate-100 hover:text-slate-700"
                                            title="Copy PNR" @click.stop="copyPnrToClipboard(booking.itinerary_ref || booking.pnr)">
                                            <Check v-if="copiedPnr === (booking.itinerary_ref || booking.pnr)" class="h-3.5 w-3.5 text-emerald-600" />
                                            <Copy v-else class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        #{{ booking.id }} · {{ parseFlightData(booking?.flight_data)?.provider?.name || booking?.flight_provider || "GDS" }}
                                        <span v-if="booking.created_at" class="block">Booked {{ moment(booking.created_at).format("DD MMM YYYY, hh:mm A") }}</span>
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

                                <!-- Action -->
                                <div class="col-span-2 flex items-center justify-end gap-1 md:col-span-1">
                                    <button v-if="authUser?.role === 'admin'" type="button"
                                        class="cursor-pointer rounded-lg p-1.5 text-slate-400 transition hover:bg-primary/10 hover:text-primary"
                                        title="View Details" @click.stop="openBooking(booking)">
                                        <ChevronRight class="h-4 w-4" />
                                    </button>
                                </div>
                            </li>
                        </ul>

                        <div v-if="visibleBookings.length === 0" class="px-6 py-16 text-center">
                            <Plane class="mx-auto mb-2 h-8 w-8 -rotate-45 text-slate-300" />
                            <p class="text-sm font-semibold text-slate-800">No bookings found</p>
                            <p class="mt-1 text-sm text-slate-400">No bookings match the selected filters or search query.</p>
                            <button v-if="activeFilter !== 'all' || tableSearch" type="button"
                                class="mt-3 cursor-pointer rounded-lg px-3 py-1.5 text-sm font-semibold text-primary hover:bg-primary/10"
                                @click="tableSearch = ''; filterBookings('all')">
                                Clear Filters
                            </button>
                        </div>

                        <div class="flex items-center justify-between border-t border-slate-100 px-5 py-3 text-xs text-slate-400">
                            <span>Showing {{ visibleBookings.length }} of {{ filteredBookingsList.length }} booking records</span>
                            <button v-if="activeTab === 'overview' && filteredBookingsList.length > 5" type="button"
                                class="cursor-pointer font-medium text-primary hover:underline" @click="activeTab = 'bookings'">
                                View all →
                            </button>
                            <Button v-else-if="authUser?.role === 'admin'" size="sm" class="gap-2 text-white"
                                @click="$router.push({ name: 'AdminCustomerBookings', query: { userId: agentData?.user?.id || agentData?.id, userRole: customerRole } })">
                                <ShoppingCart class="h-4 w-4" /> Open in Bookings
                            </Button>
                        </div>
                    </section>

                    <!-- Ledger summary strip (overview) -->
                    <section v-if="activeTab === 'overview'" class="grid gap-4 sm:grid-cols-3">
                        <div class="rounded-xl border bg-white p-5 shadow-sm">
                            <p class="text-sm text-gray-500">Total debits</p>
                            <p class="mt-1 text-2xl font-bold text-rose-600">{{ formatAmount(ledgerTotals.debit) }}</p>
                        </div>
                        <div class="rounded-xl border bg-white p-5 shadow-sm">
                            <p class="text-sm text-gray-500">Total credits</p>
                            <p class="mt-1 text-2xl font-bold text-emerald-600">{{ formatAmount(ledgerTotals.credit) }}</p>
                        </div>
                        <button type="button" @click="activeTab = 'ledger'"
                            class="rounded-xl border border-dashed border-gray-300 bg-white p-5 text-left transition hover:border-primary hover:bg-primary/5">
                            <p class="text-sm text-gray-500">Transactions</p>
                            <p class="mt-1 text-2xl font-bold text-gray-900">{{ ledgerRows.length }}</p>
                            <p class="mt-1 text-xs font-medium text-primary">Open ledger →</p>
                        </button>
                    </section>

                    <!-- Ledger -->
                    <section v-if="activeTab === 'ledger'" class="rounded-xl border bg-white shadow-sm">
                        <div class="flex flex-col gap-3 border-b border-gray-100 p-5 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 class="text-lg font-bold text-gray-900">Ledger</h3>
                                <p class="text-sm text-gray-500">{{ filteredLedger.length }} of {{ ledgerRows.length }} transactions</p>
                            </div>
                            <div class="relative sm:w-72">
                                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                                <input v-model="ledgerSearch" type="text" placeholder="Search reference, type, details…"
                                    class="w-full rounded-xl border border-slate-200 bg-gray-50 py-2 pl-9 pr-3 text-sm outline-none transition focus:border-primary focus:bg-white" />
                            </div>
                        </div>

                        <div v-if="!filteredLedger.length" class="px-6 py-16 text-center text-sm text-gray-400">
                            No transactions to show.
                        </div>
                        <ul v-else class="divide-y divide-gray-100">
                            <li v-for="(t, index) in filteredLedger" :key="index"
                                class="flex flex-col gap-2 px-5 py-4 transition hover:bg-gray-50 sm:flex-row sm:items-center sm:gap-5">
                                <div :class="['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl',
                                    isAmountSet(t.credit) ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600']">
                                    <Coins class="h-5 w-5" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-semibold text-gray-900">
                                        {{ capitalize(String(t?.transaction_type || 'transaction')) }}
                                        <span v-if="t?.reference_id" class="ml-1 font-mono text-xs font-medium text-gray-400">#{{ t.reference_id }}</span>
                                    </p>
                                    <p class="truncate text-xs text-gray-500">{{ t?.details || '—' }}</p>
                                </div>
                                <p class="text-xs text-gray-400 sm:w-28 sm:text-right">{{ t.date }}</p>
                                <div class="flex items-center justify-between gap-6 sm:w-64 sm:justify-end">
                                    <p class="text-sm font-bold" :class="isAmountSet(t.credit) ? 'text-emerald-600' : 'text-rose-600'">
                                        {{ isAmountSet(t.credit) ? '+ ' + formatAmount(t.credit) : isAmountSet(t.debit) ? '− ' + formatAmount(t.debit) : '-' }}
                                    </p>
                                    <p class="w-28 text-right text-xs text-gray-500">Bal. <span class="font-semibold text-gray-800">{{ formatAmount(t?.balance) }}</span></p>
                                </div>
                            </li>
                        </ul>
                    </section>
                </main>
            </div>

            <Dialog class="bg-white" :open="isChargesOpen" @update:open="isChargesOpen = $event">

                            <DialogContent class="sm:max-w-[425px] bg-white">
                                <DialogHeader>
                                    <DialogTitle class="text-2xl">Add Charges</DialogTitle>
                                </DialogHeader>
                                <div v-if="validationErrors.length > 0">
                                    <ul
                                        class="bg-red-100 p-4 rounded-md border border-destructive list-disc list-inside text-destructive">
                                        <li v-for="error in validationErrors" :key="error.id">
                                            {{ error }}
                                        </li>
                                    </ul>
                                </div>
                                <form @submit.prevent="saveCharges">
                                    <div class="mb-3">
                                        <Label for="chargeType">Type</Label>
                                        <Select v-model="chargeType">
                                            <SelectTrigger class="w-full bg-white mt-2 border rounded px-3 py-2"
                                                id="chargeType">
                                                <SelectValue placeholder="Select Type" />
                                            </SelectTrigger>
                                            <SelectContent class="bg-white">
                                                <SelectGroup>
                                                    <SelectItem value="charge">Charge</SelectItem>
                                                    <SelectItem value="refund">Refund</SelectItem>
                                                    <SelectItem value="ok_to_board">OK To Board</SelectItem>
                                                    <SelectItem value="re_issue">Re-issue</SelectItem>
                                                    <SelectItem value="void">Void</SelectItem>
                                                    <SelectItem value="umrah">Umrah</SelectItem>
                                                    <SelectItem value="visa">Visa</SelectItem>
                                                </SelectGroup>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div class="mb-3">
                                        <Label for="amount">Amount in AED</Label>
                                        <Input class="" type="number" v-model="charges" id="charges"
                                            placeholder="Amount in AED" />
                                    </div>
                                    <div class="mb-3">
                                        <Label for="amount">Date</Label>
                                        <Input class="" type="date" v-model="chargesDate" id="chargesDate" />
                                    </div>
                                    <div class="mb-3">
                                        <Label for="receipt">Upload Receipt (PDF only)</Label>
                                        <Input type="file" id="receipt" @change="handleFileUpload" />
                                    </div>

                                    <div class="mb-3">
                                        <Label for="Description">Description</Label>
                                        <Textarea class="bg-white" type="text" v-model="chargesDec" id="chargesDec"
                                            placeholder="Description" />
                                    </div>
                                    <Button :disabled="!isFormValid || isSaving" type="submit"
                                        class="float-right text-white">
                                        {{ isSaving ? 'Saving...' : 'Save' }}
                                    </Button>
                                </form>
                            </DialogContent>
                        </Dialog>
        </div>
    </div>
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
