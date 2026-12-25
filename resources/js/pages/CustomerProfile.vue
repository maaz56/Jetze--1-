<script setup>
import Button from "@/components/ui/button/Button.vue";
import apiClient from "@/config/axios";
import apiService from "@/services/store/apiService";
import CustomerFlightTrips from "./customer/CustomerFlightTrips.vue";
import CustomerHotelTrips from "./customer/CustomerHotelTrips.vue";


import {
    MoveRight,
    RefreshCcw,
    Search,
    ArrowLeft,
    ImageIcon,
    UploadIcon,
    SaveIcon,
    UserPlusIcon,
    CalendarIcon,
    CheckCircleIcon,
    EyeIcon,
    TrashIcon,
    LoaderIcon,
    InboxIcon,
    Download,
    Share,
    ChevronRight,
    UserRound,
    WalletCards,
    ListChecks,
    Building2,
    Plane,
} from "lucide-vue-next";
import { Plus, Receipt, TicketCheck, Ban, CirclePause, CircleX } from "lucide-vue-next";
import jsPDF from "jspdf";
import html2canvas from "html2canvas";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui/table";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from "@/components/ui/dialog";
import Label from "@/components/ui/label/Label.vue";
import Input from "@/components/ui/input/Input.vue";
import { useStore } from "vuex";
import { useRoute, useRouter } from "vue-router";
import { computed, defineAsyncComponent, onMounted, onBeforeUnmount, ref, watch, nextTick } from "vue";
import { formatAmount } from "@/lib/utils";
import { statusLabel } from "@/lib/bookingRequests";
import moment from "moment";
import { useAuthStore } from "@/services/stores/auth";
import { useTransactionStore } from "@/services/stores/transaction";

import {
    FETCH_TRANSACTIONS,
    SAVE_TRANSACTION,
    FETCH_AGENT_DATA,
    FETCH_TOTAL_APPROVED_DEPOSIT,
    FETCH_DEPOSIT_DATA,
    FETCH_BOOKING_DATA,
    FETCH_AGENT_LEDGER,
    DELETE_DEPOSIT_DATA,
    FETCH_CUSTOMER_DATA,
} from "@/services/store/actions.type";
const CustomerWallet = defineAsyncComponent(() => import("@/pages/CustomerWallet.vue"));
const AgentLedger = defineAsyncComponent(() => import("./customer/CustomerLedger.vue"));
const CancellationRequests = defineAsyncComponent(() => import("./customer/CustomerCancellationRequests.vue"));

/* ------------------------------------------------------------------ */
/*  STORES & ROUTE                                                    */
/* ------------------------------------------------------------------ */
const store = useStore();
const route = useRoute();
const router = useRouter();
const sections = ['profile', 'bookings', 'cancellation-requests', 'hotel-bookings', 'deposits', 'wallet'];
const activeTab = computed(() => {
    const section = route.params.section || route.query.tab || 'bookings';
    return sections.includes(section) ? section : 'bookings';
});

const loading = ref(true);
const bookingsLoading = ref(true);
const bookingsError = ref(null);
const error = ref(null);
const authStore = useAuthStore();
const transactionStore = useTransactionStore();
const emit = defineEmits(['filter-change']);
const activeFilter = ref('all');
const editingProfile = ref(false);
const profileSaving = ref(false);
const profileError = ref('');
const profileSuccess = ref('');
const profileForm = ref({});

function startEditingProfile() {
    profileError.value = '';
    profileSuccess.value = '';
    profileForm.value = Object.fromEntries(['name', 'last_name', 'phone', 'address', 'company_name', 'preferred_currency']
        .map((field) => [field, customer.value?.[field] || '']));
    editingProfile.value = true;
}

async function saveProfile() {
    profileSaving.value = true;
    profileError.value = '';
    try {
        await apiClient.put('/customer-profile', profileForm.value);
        await fetchCustomer();
        editingProfile.value = false;
        profileSuccess.value = 'Your profile has been updated.';
    } catch (err) {
        profileError.value = Object.values(err.response?.data?.errors || {}).flat().join(' ') || 'Unable to save your profile. Please try again.';
    } finally {
        profileSaving.value = false;
    }
}

const user = computed(() => authStore.user);
const user_role = computed(() => user?.value?.role);
const user_id = computed(() => user?.value?.id);
const now = ref(Date.now())

let clockInterval;
onMounted(() => {
  clockInterval = setInterval(() => { now.value = Date.now(); }, 1000);
});
onBeforeUnmount(() => clearInterval(clockInterval));

const getRemainingTime = (expiry) => {
  if (!expiry) return 'N/A'

  // Parse expiry and get difference
  const expiryTime = new Date(expiry.replace(' ', 'T')).getTime()
  const diff = expiryTime - now.value
  if (diff <= 0) return 'Expired'

  // Calculate days, hours, minutes, seconds
  const days = Math.floor(diff / (1000 * 60 * 60 * 24))
  const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60))
  const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60))
  const seconds = Math.floor((diff % (1000 * 60)) / 1000)

  let result = ''
  if (days > 0) result += `${days}d `
  if (hours > 0 || days > 0) result += `${hours}h `
  result += `${minutes}m ${seconds.toString().padStart(2, '0')}s`

  return result
}
function filterBookings(type) {
    activeFilter.value = type
    fetchBookings();


}

/* ------------------------------------------------------------------ */
/*  CUSTOMER (from customers table)                                   */
/* ------------------------------------------------------------------ */

async function fetchCustomer() {
    if (!user_id.value) return;
    try {
        // ----> replace with your real endpoint <----
        // const res = await api.get(`/customers/${user_id.value}`);
        // customer.value = res.data;

        // ----> DUMMY DATA (the row you printed) <----
        await store.dispatch("customer/" + FETCH_CUSTOMER_DATA, {
            id: user_id.value,
        })
    } catch (e) {
        console.error(e);
        error.value = "Failed to load profile.";
    }
}

/* ------------------------------------------------------------------ */
/*  BOOKINGS                                                          */
/* ------------------------------------------------------------------ */
const bookings = computed(() => store.getters["flight/bookingData"]);
const customer = computed(() => store.getters["customer/customer"]);

async function fetchBookings() {
    if (!user_id?.value) return;
    bookingsLoading.value = true;
    bookingsError.value = null;

    try {
        await store.dispatch("flight/" + FETCH_BOOKING_DATA, {
            userRole: user_role?.value,
            booking_mode: 'B2C',
            userId: user_id.value,
            bookingFilter: activeFilter.value,
            searchQuery: '',
            dateRange: { start: null, end: null },
        });
    } catch (e) {
        bookingsError.value = "Failed to load bookings. Please try again.";
    } finally {
        bookingsLoading.value = false;
    }
}

/* ------------------------------------------------------------------ */
/*  DEPOSITS & LEDGER                                                 */
/* ------------------------------------------------------------------ */
const agentData = computed(() => store.getters["user/agentData"]);
const agentDepositData = computed(() => store.getters["deposit/depositData"]);
const agentLedger = computed(() => store.getters["ledger/agentLedgerData"]);

async function fetchAgentDeposits() {
    if (!user_id.value) return;
    loading.value = true;
    try {
        await store.dispatch(`deposit/${FETCH_DEPOSIT_DATA}`, {
            userId: user_id.value,
        });
    } catch (e) {
        error.value = "Failed to load deposits.";
    } finally {
        loading.value = false;
    }
}

function fetchAgentLedger() {
    if (!user_id.value) return;
    store.dispatch(`ledger/${FETCH_AGENT_LEDGER}`, { userId: user_id.value });
}

function fetchAgent() {
    if (!user_id.value) return;
    store.dispatch(`user/${FETCH_AGENT_DATA}`, { userId: user_id.value });
}
function parseFlightData(flight_data) {
    try {
        return JSON.parse(flight_data);
    } catch (e) {
        console.error("Failed to parse flight data:", e);
        return {};
    }

}
/* ------------------------------------------------------------------ */
/*  DEPOSIT DIALOG                                                    */
/* ------------------------------------------------------------------ */
const showDialog = ref(false);
const selectedDeposit = ref(null);
const hideButtons = ref(false);

function openDialog(deposit) {
    selectedDeposit.value = deposit;
    showDialog.value = true;
}
function closeDialog() {
    showDialog.value = false;
    selectedDeposit.value = null;
}

/* ---- capture dialog as image (download) ---- */
async function captureDialogAsImage() {
    const el = document.querySelector("#deposit-dialog");
    if (!el) return;
    hideButtons.value = true;
    await nextTick();
    try {
        const canvas = await html2canvas(el, { scale: 2, backgroundColor: null });
        const url = canvas.toDataURL("image/png");
        const a = document.createElement("a");
        a.href = url;
        a.download = `Deposit_${selectedDeposit.value?.id}.png`;
        a.click();
    } catch (e) {
        console.error(e);
    } finally {
        hideButtons.value = false;
    }
}

/* ---- share on WhatsApp (opens WhatsApp with a generic text) ---- */
async function shareDialogOnWhatsApp() {
    await captureDialogAsImage(); // just to ensure image is ready
    const text = encodeURIComponent("Check out my deposit details:");
    window.open(`https://wa.me/?text=${text}`, "_blank");
}

/* ---- delete deposit ---- */
function deleteDeposit(id) {
    loading.value = true;
    store
        .dispatch(`deposit/${DELETE_DEPOSIT_DATA}`, { id })
        .then(() => fetchAgentDeposits())
        .catch(() => (error.value = "Failed to delete deposit"))
        .finally(() => (loading.value = false));
}

/* ------------------------------------------------------------------ */
/*  HELPERS                                                           */
/* ------------------------------------------------------------------ */
const formatCurrency = (v) =>
    new Intl.NumberFormat("en-US", {
        style: "decimal",
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(v);

const formatDate = (d) =>
    new Date(d).toLocaleDateString("en-US", {
        year: "numeric",
        month: "long",
        day: "numeric",
    });

/* ------------------------------------------------------------------ */
/*  DASHBOARD PRESENTATION                                            */
/* ------------------------------------------------------------------ */
const navItems = [
    { section: 'bookings', label: 'Flight bookings', icon: Plane },
    { section: 'hotel-bookings', label: 'Hotel bookings', icon: Building2 },
    { section: 'cancellation-requests', label: 'Cancellations', icon: Ban },
    { section: 'deposits', label: 'Deposits', icon: WalletCards },
    { section: 'wallet', label: 'Transactions', icon: ListChecks },
    { section: 'profile', label: 'My profile', icon: UserRound },
];
const displayName = computed(() =>
    [customer.value?.name || user.value?.name, customer.value?.last_name].filter(Boolean).join(' ') || 'Traveller');

const statusFilters = computed(() => [
    { value: 'all', label: 'All trips', count: bookings.value?.total_count ?? 0 },
    { value: 'ticketed', label: 'Ticketed', count: bookings.value?.total_ticketed ?? 0 },
    { value: 'booked', label: 'On hold', count: bookings.value?.total_booked ?? 0 },
    { value: 'canceled', label: 'Canceled', count: bookings.value?.total_canceled ?? 0 },
    { value: 'voided', label: 'Voided', count: bookings.value?.total_voided ?? 0 },
]);

function flightData(booking) {
    const data = booking?.flight_data;
    return (typeof data === 'string' ? parseFlightData(data) : data) || {};
}

const bookingNumber = (booking) =>
    [agentData.value?.agent_data?.agent_uid, booking.id + 1000].filter(Boolean).join('_');

function openBooking(booking) {
    router.push({
        name: 'BookingsDetails',
        query: {
            booking_id: booking.id,
            pnr: booking?.itinerary_reference ?? booking?.itinerary_ref ?? booking.pnr,
            booking_source: booking?.booking_source,
            flight_provider: booking?.flight_provider,
            flight_mode: 'B2C',
        },
    });
}

/* ------------------------------------------------------------------ */
/*  DESTINATION CARD: follows the customer's latest booking           */
/* ------------------------------------------------------------------ */
const latestCity = ref('');
const allFlights = ref([]);

function flightCity(booking) {
    const data = flightData(booking);
    const flights = data.leg?.flights || data.flights || [];
    if (!flights.length) return data.dates?.[0]?.arrivalLocation || booking.destination || '';
    // A return trip ends where it began, so take the arrival at the turning point
    const isReturn = flights.length > 1 && flights[flights.length - 1].to?.iata === flights[0].from?.iata;
    const arrival = flights[isReturn ? Math.ceil(flights.length / 2) - 1 : flights.length - 1].to;
    return arrival?.city?.name || arrival?.iata || '';
}

// Asked for separately, so list filters and the open tab do not change the answer
async function fetchLatestDestination() {
    const [flights, hotels] = await Promise.allSettled([
        apiService.getBookings({
            userRole: user_role.value,
            booking_mode: 'B2C',
            userId: user_id.value,
            bookingFilter: 'all',
            searchQuery: '',
            dateRange: { start: null, end: null },
        }),
        apiService.getHotelBookings({ page: 1 }),
    ]);
    const inactive = ['canceled', 'cancelled', 'voided', 'failed'];
    const trips = [
        ...(flights.value?.data?.bookings || [])
            .filter((booking) => !inactive.includes(booking.status))
            .map((booking) => ({ at: booking.created_at, city: flightCity(booking) })),
        ...(hotels.value?.data?.data || [])
            .filter((booking) => !inactive.includes(booking.status))
            .map((booking) => ({ at: booking.created_at, city: booking.hotel?.city || '' })),
    ].filter((trip) => trip.city);
    trips.sort((a, b) => new Date(b.at) - new Date(a.at));
    latestCity.value = trips[0]?.city || '';
    allFlights.value = flights.value?.data?.bookings || [];
}

watch(user_id, (id) => { if (id) fetchLatestDestination(); }, { immediate: true });

/* ------------------------------------------------------------------ */
/*  MOUNT / WATCH                                                     */
/* ------------------------------------------------------------------ */
watch([user_id, activeTab], ([id, tab]) => {
    if (!id) return;
    if (tab === 'profile') fetchCustomer();
    if (tab === 'bookings') {
        fetchAgent();
        fetchBookings();
    }
}, { immediate: true });
</script>

<template>
    <div class="account-dashboard site-width py-4 lg:py-6">
        <div class="grid gap-4 lg:grid-cols-[256px_minmax(0,1fr)]">
            <!-- Account menu -->
            <aside class="min-w-0 space-y-4 self-start lg:sticky lg:top-24">
                <div class="overflow-hidden rounded bg-gradient-to-b from-primary to-[hsl(var(--primary-dark))] text-white">
                <div class="flex items-center gap-3 p-4 lg:flex-col lg:p-5 lg:text-center">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded bg-white text-lg font-bold text-primary ring-4 ring-white/25 lg:h-16 lg:w-16 lg:text-xl">
                        {{ displayName.charAt(0).toUpperCase() }}
                    </div>
                    <div class="w-full min-w-0">
                        <p class="truncate text-base font-bold">{{ displayName }}</p>
                        <p class="truncate text-sm text-white/75">{{ user?.email }}</p>
                    </div>
                </div>
                <nav class="scrollbar-hide flex gap-1 overflow-x-auto border-t border-white/20 p-3 lg:flex-col" aria-label="Account sections">
                    <router-link
                        v-for="item in navItems"
                        :key="item.section"
                        :to="{ name: 'CustomerProfile', params: { section: item.section } }"
                        :aria-current="activeTab === item.section ? 'page' : undefined"
                        class="flex shrink-0 items-center gap-3 rounded px-3 py-2 text-[13px] font-semibold transition"
                        :class="activeTab === item.section ? 'bg-white text-primary' : 'text-white/85 hover:bg-white/15 hover:text-white'"
                    >
                        <component :is="item.icon" class="h-[18px] w-[18px]" aria-hidden="true" />
                        {{ item.label }}
                    </router-link>
                </nav>
                </div>

                <div class="hidden rounded border border-slate-200 bg-white p-4 shadow-xs lg:block">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-primary/10 text-primary">
                            <Building2 class="h-5 w-5" aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-slate-900">{{ latestCity ? `Stay in ${latestCity}` : 'Plan your next stay' }}</p>
                            <p class="text-xs text-slate-500">Find a hotel for your next trip</p>
                        </div>
                    </div>
                    <router-link :to="{ name: 'HotelSearch' }" class="mt-3 flex items-center justify-center gap-1 rounded bg-primary px-3 py-2 text-xs font-semibold text-white transition hover:bg-[hsl(var(--primary-dark))]">
                        Search hotels
                        <ChevronRight class="h-3.5 w-3.5" />
                    </router-link>
                </div>
            </aside>

            <div class="min-w-0 space-y-4">


            <!-- Profile -->
            <section v-if="activeTab === 'profile'" class="min-w-0 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h1 class="text-2xl font-extrabold text-slate-900">My profile</h1>
                    <Button v-if="customer && !editingProfile" @click="startEditingProfile" class="rounded px-5 text-white">Edit profile</Button>
                </div>
                <div v-if="customer" class="space-y-4">
                    <p v-if="profileSuccess" role="status" class="rounded bg-green-50 p-3 text-sm text-green-700">{{ profileSuccess }}</p>
                    <div class="grid gap-4 lg:grid-cols-3">
                        <div class="rounded bg-white p-5 shadow-xs lg:col-span-2">
                            <div class="mb-5 flex flex-wrap items-center justify-between gap-3"><div><h3 class="text-lg font-semibold text-slate-900">Personal information</h3><p class="mt-1 text-sm text-slate-500">Your contact details and travel preferences.</p></div></div>
                            <form v-if="editingProfile" @submit.prevent="saveProfile" class="grid gap-4 sm:grid-cols-2">
                                <div><Label for="profile-name">First name</Label><Input id="profile-name" v-model="profileForm.name" required maxlength="255" /></div>
                                <div><Label for="profile-last-name">Last name</Label><Input id="profile-last-name" v-model="profileForm.last_name" maxlength="255" /></div>
                                <div><Label for="profile-phone">Phone</Label><Input id="profile-phone" v-model="profileForm.phone" type="tel" maxlength="30" /></div>
                                <div><Label for="profile-company">Company</Label><Input id="profile-company" v-model="profileForm.company_name" maxlength="255" /></div>
                                <div><Label for="profile-currency">Preferred currency</Label><Input id="profile-currency" v-model="profileForm.preferred_currency" placeholder="e.g. AED" minlength="3" maxlength="3" /></div>
                                <div class="sm:col-span-2"><Label for="profile-address">Address</Label><Input id="profile-address" v-model="profileForm.address" maxlength="500" /></div>
                                <p v-if="profileError" role="alert" class="text-sm text-red-600 sm:col-span-2">{{ profileError }}</p>
                                <div class="flex gap-3 sm:col-span-2"><Button type="submit" :disabled="profileSaving" class="text-white">{{ profileSaving ? 'Saving...' : 'Save changes' }}</Button><Button type="button" variant="outline" @click="editingProfile = false" :disabled="profileSaving">Cancel</Button></div>
                            </form>
                            <dl v-else class="grid gap-5 text-sm sm:grid-cols-2">
                                <div><dt class="text-slate-500">Full name</dt><dd class="mt-1 font-medium text-slate-900">{{ [customer.name, customer.last_name].filter(Boolean).join(' ') || 'Not provided' }}</dd></div>
                                <div><dt class="text-slate-500">Email</dt><dd class="mt-1 break-all font-medium text-slate-900">{{ customer.email || user?.email || 'Not provided' }}</dd></div>
                                <div><dt class="text-slate-500">Phone</dt><dd class="mt-1 font-medium text-slate-900">{{ customer.phone || 'Not provided' }}</dd></div>
                                <div><dt class="text-slate-500">Company</dt><dd class="mt-1 font-medium text-slate-900">{{ customer.company_name || 'Not provided' }}</dd></div>
                                <div><dt class="text-slate-500">Preferred currency</dt><dd class="mt-1 font-medium text-slate-900">{{ customer.preferred_currency || 'Not provided' }}</dd></div>
                                <div><dt class="text-slate-500">Address</dt><dd class="mt-1 font-medium text-slate-900">{{ customer.address || 'Not provided' }}</dd></div>
                            </dl>
                        </div>
                        <div class="space-y-4">
                            <div class="rounded bg-white p-5 shadow-xs"><h3 class="font-semibold text-slate-900">Account</h3><p class="mt-3 text-sm text-slate-500">Member since</p><p class="mt-1 text-sm font-medium text-slate-900">{{ customer.created_at ? formatDate(customer.created_at) : 'Not available' }}</p></div>
                        </div>
                    </div>
                </div>
                <div v-else class="py-12 text-center text-sm text-slate-500">Loading your profile...</div>
            </section>

            <!-- Flight bookings -->
            <CustomerFlightTrips
                v-if="activeTab === 'bookings'"
                :bookings="bookings?.bookings || []"
                :all-bookings="allFlights"
                :filters="statusFilters"
                :active-filter="activeFilter"
                :loading="bookingsLoading"
                :error="bookingsError"
                :remaining-time="getRemainingTime"
                :booking-number="bookingNumber"
                @filter="filterBookings"
                @retry="fetchBookings"
                @open="openBooking"
            />

            <div v-if="activeTab === 'cancellation-requests'" class="min-w-0">
                <CancellationRequests />
            </div>

            <!-- Hotel bookings -->
            <CustomerHotelTrips v-if="activeTab === 'hotel-bookings'" />

            <!-- Deposits Overview Tab -->
            <div v-if="activeTab === 'deposits'" class="min-w-0">

                <CustomerWallet />

            </div>
            <div v-if="activeTab === 'wallet'" class="min-w-0">

                <AgentLedger />

            </div>

            <!-- Recent Deposits Tab -->
            <div v-if="activeTab === 'recent'" class="rounded bg-white p-4 shadow-xs border border-slate-200 sm:p-6">
                <h2 class="text-2xl font-bold text-gray-800 mb-6">Recent Deposits</h2>

                <!-- Loading -->
                <div v-if="loading" class="flex flex-col items-center py-12">
                    <LoaderIcon class="w-10 h-10 animate-spin text-gray-500" />
                    <p class="mt-2 text-gray-600">Loading deposits…</p>
                </div>

                <!-- Table -->
                <div v-else-if="agentDepositData?.deposits && agentDepositData.deposits.length" class="overflow-x-auto">
                    <table class="min-w-full text-sm text-left text-gray-600">
                        <thead class="text-xs uppercase bg-gray-100 text-gray-700">
                            <tr>
                                <th class="px-3 py-3">Receipt Ref.</th>
                                <th class="px-1 py-3">Date</th>
                                <th class="px-1 py-3">Payment Type</th>
                                <th class="px-1 py-3">Details</th>
                                <th class="px-1 py-3">Status</th>
                                <th class="px-1 py-3">Amount</th>
                                <th class="px-1 py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="d in agentDepositData.deposits" :key="d.id" class="border-b hover:bg-gray-50">
                                <td class="px-3 py-4 font-medium text-gray-900">
                                    {{ d.receipt_reference || "-" }}
                                </td>
                                <td class="px-1 py-4">{{ d.date || "-" }}</td>
                                <td class="px-1 py-4">{{ d.payment_type || "-" }}</td>
                                <td class="px-1 py-4">{{ d.additional_details || "-" }}</td>
                                <td class="px-1 py-4">
                                    <span :class="{
                                        'bg-yellow-200 text-yellow-800': d.deposit_status === 'pending',
                                        'bg-gray-200 text-gray-700': d.deposit_status === 'approved',
                                        'bg-red-200 text-red-700': d.deposit_status === 'rejected',
                                    }" class="rounded px-2 py-1 text-xs font-medium uppercase">
                                        {{ d.deposit_status || "-" }}
                                    </span>
                                </td>
                                <td class="px-1 py-4">{{ formatCurrency(d.amount) }}</td>
                                <td class="px-1 py-4">
                                    <div class="flex space-x-2">
                                        <button @click="openDialog(d)" class="text-gray-600 hover:text-gray-900">
                                            <EyeIcon class="w-5 h-5" />
                                        </button>
                                        <button @click="deleteDeposit(d.id)" :disabled="d.deposit_status === 'approved'"
                                            :class="{
                                                'opacity-50 cursor-not-allowed': d.deposit_status === 'approved',
                                            }" class="text-red-600 hover:text-red-900">
                                            <TrashIcon class="w-5 h-5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Empty -->
                <div v-else class="text-center py-12">
                    <InboxIcon class="w-16 h-16 mx-auto text-gray-400" />
                    <p class="mt-4 text-lg font-semibold text-gray-600">No deposits found</p>
                    <p class="text-gray-500">There are no deposits to display at the moment.</p>
                </div>
            </div>
        </div>
        </div>

        <!-- Deposit Details Dialog -->
        <teleport to="body">
            <div v-if="showDialog" id="deposit-dialog" class="fixed inset-0 z-50 overflow-y-auto"
                aria-labelledby="modal-title" role="dialog" aria-modal="true">
                <div class="flex min-h-screen items-end justify-center px-4 pb-20 pt-4 text-center sm:block sm:p-0">
                    <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" @click="closeDialog"></div>

                    <span class="hidden sm:inline-block sm:h-screen sm:align-middle" aria-hidden="true">&#8203;</span>

                    <div
                        class="inline-block transform overflow-hidden rounded-lg bg-white text-left align-bottom shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg sm:align-middle">
                        <div class="bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                            <h3 class="mb-4 text-2xl font-extrabold text-gray-900" id="modal-title">
                                Deposit Details
                            </h3>

                            <img v-if="selectedDeposit?.receipt_image" :src="selectedDeposit.receipt_image"
                                alt="Receipt" class="mb-4 w-full rounded" />

                            <div class="grid grid-cols-2 gap-4 text-sm">
                                <div>
                                    <p class="font-medium text-gray-500">Date</p>
                                    <p class="font-bold text-gray-900">{{ selectedDeposit?.date }}</p>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-500">Receipt Ref.</p>
                                    <p class="font-bold text-gray-900">
                                        {{ selectedDeposit?.receipt_reference }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-500">Amount</p>
                                    <p class="font-bold text-gray-900">
                                        {{ formatCurrency(selectedDeposit?.amount) }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-500">Payment Type</p>
                                    <p class="font-bold text-gray-900">
                                        {{ selectedDeposit?.payment_type }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-500">Status</p>
                                    <p :class="{
                                        'text-yellow-700': selectedDeposit?.deposit_status === 'pending',
                                        'text-gray-600': selectedDeposit?.deposit_status === 'approved',
                                        'text-red-600': selectedDeposit?.deposit_status === 'rejected',
                                    }" class="font-bold uppercase">
                                        {{ selectedDeposit?.deposit_status }}
                                    </p>
                                </div>
                            </div>

                            <div class="mt-4">
                                <p class="font-medium text-gray-500">Additional Details</p>
                                <p class="text-gray-700">{{ selectedDeposit?.additional_details }}</p>
                            </div>
                        </div>

                        <div v-if="!hideButtons" class="bg-gray-50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6">
                            <button @click="shareDialogOnWhatsApp"
                                class="inline-flex w-full justify-center rounded-md border border-transparent bg-gray-600 px-4 py-2 text-base font-medium text-white shadow-sm hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-2 sm:ml-3 sm:w-auto sm:text-sm">
                                Share on WhatsApp
                            </button>
                            <button @click="captureDialogAsImage"
                                class="mt-3 inline-flex w-full justify-center rounded-md border border-transparent bg-gray-600 px-4 py-2 text-base font-medium text-white shadow-sm hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-2 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                                Download Image
                            </button>
                            <button @click="closeDialog"
                                class="mt-3 inline-flex w-full justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-base font-medium text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 sm:mt-0 sm:w-auto sm:text-sm">
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </teleport>
    </div>
</template>

<style scoped>
.scrollbar-hide::-webkit-scrollbar {
    display: none;
}

.scrollbar-hide {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>
