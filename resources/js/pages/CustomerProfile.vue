<script setup>
import Button from "@/components/ui/button/Button.vue";
import apiClient from "@/config/axios";
import apiService from "@/services/store/apiService";
import DateRangePicker from "@/components/common/DateRangePicker.vue";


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
import { useHotelStore } from "@/services/stores/hotel";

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
const hotelStore = useHotelStore();
const searchQuery = ref("");
const dateRange = ref({
    start: null,
    end: null,
});
const emit = defineEmits(['filter-change']);
const activeFilter = ref('all');
const hotelBookingsLoading = ref(false);
const hotelBookingsError = ref("");
const hotelBookingsLoaded = ref(false);
const hotelBookings = computed(() => hotelStore.getBookings);
const hotelBookingMeta = computed(() => hotelStore.getBookingMeta);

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
            searchQuery: searchQuery.value,
            dateRange: dateRange.value
        });
    } catch (e) {
        bookingsError.value = "Failed to load bookings. Please try again.";
    } finally {
        bookingsLoading.value = false;
    }
}

async function fetchHotelBookings(page = 1) {
    hotelBookingsLoading.value = true;
    hotelBookingsError.value = "";

    try {
        await hotelStore.fetchHotelBookings({ page });
        hotelBookingsLoaded.value = true;
    } catch (e) {
        hotelBookingsError.value = e.response?.data?.message || "Unable to load hotel bookings.";
    } finally {
        hotelBookingsLoading.value = false;
    }
}

const formatHotelMoney = (booking) => {
    const money = booking.price_snapshot?.selling_money || {
        amount: booking.total_fare,
        currency: booking.currency,
    };

    if (money?.amount === null || money?.amount === undefined || !money?.currency) {
        return "Unavailable";
    }

    return `${money.currency} ${Number(money.amount).toLocaleString(undefined, {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    })}`;
};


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
    { section: 'bookings', label: 'Flight bookings', icon: Plane, hint: 'Your trips and tickets', banner: '/assets/dashboard/wing.webp' },
    { section: 'hotel-bookings', label: 'Hotel bookings', icon: Building2, hint: 'Stays and vouchers', banner: '/assets/dashboard/banner-hotels.webp' },
    { section: 'cancellation-requests', label: 'Cancellations', icon: Ban, hint: 'Requests you have sent', banner: '/assets/dashboard/banner-cancellations.webp' },
    { section: 'deposits', label: 'Deposits', icon: WalletCards, hint: 'Add money and receipts', banner: '/assets/dashboard/banner-deposits.webp' },
    { section: 'wallet', label: 'Transactions', icon: ListChecks, hint: 'Your account ledger', banner: '/assets/dashboard/banner-transactions.webp' },
    { section: 'profile', label: 'My profile', icon: UserRound, hint: 'Personal details', banner: '/assets/dashboard/banner-profile.webp' },
];
const activeItem = computed(() => navItems.find((item) => item.section === activeTab.value) || navItems[0]);
const displayName = computed(() =>
    [customer.value?.name || user.value?.name, customer.value?.last_name].filter(Boolean).join(' ') || 'Traveller');

const statusFilters = computed(() => [
    { value: 'all', label: 'All trips', count: bookings.value?.total_count ?? 0 },
    { value: 'ticketed', label: 'Ticketed', count: bookings.value?.total_ticketed ?? 0 },
    { value: 'booked', label: 'On hold', count: bookings.value?.total_booked ?? 0 },
    { value: 'canceled', label: 'Canceled', count: bookings.value?.total_canceled ?? 0 },
    { value: 'voided', label: 'Voided', count: bookings.value?.total_voided ?? 0 },
]);

const statusTones = {
    ticketed: 'bg-emerald-50 text-emerald-700',
    booked: 'bg-amber-50 text-amber-700',
    canceled: 'bg-rose-50 text-rose-700',
    cancelled: 'bg-rose-50 text-rose-700',
    voided: 'bg-purple-50 text-purple-700',
    confirmed: 'bg-emerald-50 text-emerald-700',
};

function flightData(booking) {
    const data = booking?.flight_data;
    return (typeof data === 'string' ? parseFlightData(data) : data) || {};
}

function tripRoute(booking) {
    const data = flightData(booking);
    const flights = data.leg?.flights || data.flights || [];
    const dates = data.dates || [];
    return {
        from: flights[0]?.from?.iata || dates[0]?.departureLocation || booking.origin || '—',
        to: flights[flights.length - 1]?.to?.iata || dates[dates.length - 1]?.arrivalLocation || booking.destination || '—',
    };
}

function travelDate(booking) {
    const data = flightData(booking);
    const value = booking.booking_source == 1 ? data.leg?.flights?.[0]?.departure_at : data.dates?.[0]?.departureDate;
    return value ? moment(value).format('ddd, DD MMM YYYY') : '—';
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
// Cities we hold a photo of; any other destination gets the beach picture
const cityPhotos = {
    'dubai': 'dubai', 'abu dhabi': 'abu-dhabi', 'new delhi': 'delhi', 'delhi': 'delhi',
    'london': 'london', 'istanbul': 'istanbul', 'paris': 'paris', 'bangkok': 'bangkok',
};
const latestCity = ref('');
const destinationPhoto = computed(() =>
    `/assets/dashboard/${cityPhotos[latestCity.value.toLowerCase()] || 'beach'}.webp`);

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
    if (tab === 'hotel-bookings') fetchHotelBookings();
}, { immediate: true });
</script>

<template>
    <div class="site-width py-4 lg:py-6">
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

                <router-link :to="{ name: 'HotelSearch' }" class="group relative isolate hidden h-64 flex-col justify-end overflow-hidden rounded p-4 text-white lg:flex">
                    <img :src="destinationPhoto" alt="" loading="lazy" class="absolute inset-0 -z-20 h-full w-full object-cover transition duration-500 group-hover:scale-105" />
                    <span class="absolute inset-0 -z-10 bg-gradient-to-t from-[hsl(var(--primary-dark))] via-[hsl(var(--primary-dark)/0.35)] to-transparent" aria-hidden="true"></span>
                    <span class="text-base font-bold">{{ latestCity ? `Stay in ${latestCity}` : 'Plan your next stay' }}</span>
                    <span class="mt-0.5 text-sm text-white/85">Find a hotel for your next trip</span>
                    <span class="mt-3 inline-flex w-fit items-center gap-1 rounded bg-white px-3 py-1.5 text-xs font-semibold text-primary">
                        Search hotels
                        <ChevronRight class="h-3.5 w-3.5" />
                    </span>
                </router-link>
            </aside>

            <div class="min-w-0 space-y-4">
                <header class="relative isolate flex min-h-[180px] flex-wrap items-end justify-between gap-3 overflow-hidden rounded bg-[hsl(var(--primary-dark))] p-4 text-white sm:min-h-[220px] sm:p-6">
                    <img :src="activeItem.banner" alt="" class="absolute inset-0 -z-20 h-full w-full object-cover object-[center_60%]" />
                    <div class="absolute inset-0 -z-10 bg-gradient-to-r from-[hsl(var(--primary-dark))] via-[hsl(var(--primary-dark)/0.6)] to-transparent" aria-hidden="true"></div>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-white/85">Welcome back, {{ displayName }}</p>
                        <h1 class="mt-1 text-xl font-bold sm:text-2xl">{{ activeItem.label }}</h1>
                        <p class="mt-1 text-sm text-white/85">{{ activeItem.hint }}</p>
                    </div>
                    <router-link
                        v-if="activeTab === 'bookings' || activeTab === 'hotel-bookings'"
                        :to="activeTab === 'bookings' ? { name: 'Home' } : { name: 'HotelSearch' }"
                        class="rounded bg-white px-5 py-2.5 text-sm font-semibold text-primary transition hover:bg-slate-100"
                    >
                        {{ activeTab === 'bookings' ? 'Book a flight' : 'Book a hotel' }}
                    </router-link>
                </header>

            <!-- Profile -->
            <section v-if="activeTab === 'profile'" class="account-sub min-w-0 rounded border border-slate-200 bg-white p-4 shadow-xs">
                <div v-if="customer" class="space-y-6">
                    <p v-if="profileSuccess" role="status" class="rounded bg-green-50 p-3 text-sm text-green-700">{{ profileSuccess }}</p>
                    <div class="grid gap-6 lg:grid-cols-3">
                        <div class="rounded border border-slate-200 p-4 lg:col-span-2">
                            <div class="mb-5 flex flex-wrap items-center justify-between gap-3"><div><h3 class="text-lg font-semibold text-slate-900">Personal information</h3><p class="mt-1 text-sm text-slate-500">Your contact details and travel preferences.</p></div><Button v-if="!editingProfile" @click="startEditingProfile" class="rounded px-5 text-white">Edit profile</Button></div>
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
                            <div class="rounded border border-slate-200 p-5"><h3 class="font-semibold text-slate-900">Account</h3><p class="mt-3 text-sm text-slate-500">Member since</p><p class="mt-1 text-sm font-medium text-slate-900">{{ customer.created_at ? formatDate(customer.created_at) : 'Not available' }}</p></div>
                        </div>
                    </div>
                </div>
                <div v-else class="py-12 text-center text-sm text-slate-500">Loading your profile...</div>
            </section>

            <!-- Flight bookings -->
            <template v-if="activeTab === 'bookings'">
                <div class="grid grid-cols-2 gap-px overflow-hidden rounded bg-slate-200/70 border border-slate-200 sm:grid-cols-5">
                    <button
                        v-for="filter in statusFilters"
                        :key="filter.value"
                        type="button"
                        :aria-pressed="activeFilter === filter.value"
                        class="cursor-pointer border-b-[3px] bg-white px-4 py-3 text-left transition last:col-span-2 hover:bg-slate-50 sm:last:col-span-1"
                        :class="activeFilter === filter.value ? 'border-primary' : 'border-transparent'"
                        @click="filterBookings(filter.value)"
                    >
                        <span class="block text-xl font-bold tabular-nums text-slate-900">{{ filter.count }}</span>
                        <span class="block text-sm text-slate-500">{{ filter.label }}</span>
                    </button>
                </div>

                <form class="flex flex-wrap items-center gap-2" @submit.prevent="fetchBookings">
                    <div class="relative min-w-[200px] flex-1">
                        <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            aria-label="Search bookings"
                            placeholder="Search your bookings"
                            class="h-11 w-full rounded border border-slate-200 bg-white pl-10 pr-4 text-sm text-slate-900 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
                        />
                    </div>
                    <!-- The picker draws white text, so it needs a dark backing -->
                    <div class="flex h-11 items-center rounded bg-[hsl(var(--primary-dark))] px-1">
                        <DateRangePicker heading="Select Date Range" v-model="dateRange" />
                    </div>
                    <Button type="submit" class="h-11 rounded px-6 text-white" :disabled="bookingsLoading">Search</Button>
                </form>

                <div v-if="bookingsLoading" class="flex min-h-64 flex-col items-center justify-center rounded bg-white" role="status" aria-live="polite">
                    <LoaderIcon class="h-9 w-9 animate-spin text-primary" />
                    <p class="mt-3 text-sm font-medium text-slate-500">Loading bookings…</p>
                </div>

                <div v-else-if="bookingsError" class="flex min-h-64 flex-col items-center justify-center rounded bg-white text-center">
                    <InboxIcon class="h-10 w-10 text-rose-400" />
                    <p class="mt-3 font-medium text-rose-600">{{ bookingsError }}</p>
                    <Button class="mt-4 text-white" @click="fetchBookings">Try again</Button>
                </div>

                <div v-else-if="!bookings?.bookings?.length" class="rounded border-2 border-dashed border-slate-200 bg-white px-4 py-10 text-center">
                    <Plane class="mx-auto h-10 w-10 text-slate-300" />
                    <p class="mt-3 font-semibold text-slate-800">No bookings here yet</p>
                    <p class="mt-1 text-sm text-slate-500">Try another filter, or book your next flight.</p>
                </div>

                <div v-else class="space-y-4">
                    <article
                        v-for="booking in bookings.bookings"
                        :key="booking.id"
                        class="flex flex-col overflow-hidden rounded bg-white shadow-xs border border-slate-200 transition hover:shadow-md md:flex-row"
                    >
                        <div class="min-w-0 flex-1 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="rounded px-3 py-1 text-xs font-semibold capitalize" :class="statusTones[booking.status] || 'bg-slate-100 text-slate-600'">
                                    {{ statusLabel(booking.status) }}{{ booking.is_manually_issued ? ' (manually issued)' : '' }}
                                </span>
                                <span v-if="booking.status === 'booked'" class="text-xs font-medium tabular-nums text-amber-700">
                                    Expires: {{ getRemainingTime(booking.expiry_time) }}
                                </span>
                            </div>

                            <div class="mt-4 flex items-center gap-4">
                                <p class="text-lg font-bold tracking-tight text-slate-900">{{ tripRoute(booking).from }}</p>
                                <div class="flex flex-1 items-center gap-2 text-slate-300" aria-hidden="true">
                                    <span class="flex-1 border-t-2 border-dashed border-slate-200"></span>
                                    <Plane class="h-5 w-5 rotate-45 text-primary" />
                                    <span class="flex-1 border-t-2 border-dashed border-slate-200"></span>
                                </div>
                                <p class="text-lg font-bold tracking-tight text-slate-900">{{ tripRoute(booking).to }}</p>
                            </div>

                            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                                <div class="min-w-0">
                                    <dt class="text-xs text-slate-400">Travel date</dt>
                                    <dd class="font-semibold text-slate-800">{{ travelDate(booking) }}</dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-xs text-slate-400">Passengers</dt>
                                    <dd v-for="passenger in booking.pessangers" :key="passenger.id" class="font-semibold text-slate-800">
                                        {{ passenger.title }} {{ passenger.first_name }} {{ passenger.last_name }}
                                        <span v-if="passenger.status && passenger.status !== booking.status" class="text-xs font-medium text-slate-500">
                                            ({{ statusLabel(passenger.status) }})
                                        </span>
                                    </dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-xs text-slate-400">Booked on</dt>
                                    <dd class="font-semibold text-slate-800">{{ moment(booking.created_at).format('DD MMM YYYY, HH:mm') }}</dd>
                                </div>
                            </dl>
                        </div>

                        <!-- Ticket stub -->
                        <div class="flex items-center justify-between gap-3 border-t-2 border-dashed border-slate-200 bg-slate-50 p-5 md:w-48 md:flex-col md:justify-center md:border-l-2 md:border-t-0 md:text-center">
                            <div class="min-w-0">
                                <p class="text-xs text-slate-400">PNR</p>
                                <p class="break-all font-mono text-lg font-bold text-slate-900">{{ booking.itinerary_ref ?? booking.pnr ?? '—' }}</p>
                                <p class="text-xs text-slate-500">ID {{ bookingNumber(booking) }}</p>
                            </div>
                            <button type="button" class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-[hsl(var(--primary-dark))]" @click="openBooking(booking)">
                                Details
                                <ChevronRight class="h-4 w-4" />
                            </button>
                        </div>
                    </article>
                </div>
            </template>

            <div v-if="activeTab === 'cancellation-requests'" class="account-sub min-w-0">
                <CancellationRequests />
            </div>

            <!-- Hotel bookings -->
            <template v-if="activeTab === 'hotel-bookings'">
                <div v-if="hotelBookingsLoading" class="flex min-h-64 flex-col items-center justify-center rounded bg-white" role="status" aria-live="polite">
                    <LoaderIcon class="h-9 w-9 animate-spin text-primary" />
                    <p class="mt-3 text-sm font-medium text-slate-500">Loading hotel bookings…</p>
                </div>

                <div v-else-if="hotelBookingsError" class="flex min-h-64 flex-col items-center justify-center rounded bg-white text-center">
                    <InboxIcon class="h-10 w-10 text-rose-400" />
                    <p class="mt-3 font-medium text-rose-600">{{ hotelBookingsError }}</p>
                    <Button class="mt-4 text-white" @click="fetchHotelBookings()">Try again</Button>
                </div>

                <div v-else-if="!hotelBookings.length" class="rounded border-2 border-dashed border-slate-200 bg-white px-4 py-10 text-center">
                    <Building2 class="mx-auto h-10 w-10 text-slate-300" />
                    <p class="mt-3 font-semibold text-slate-800">No hotel bookings found</p>
                    <p class="mt-1 text-sm text-slate-500">Your hotel reservations will appear here once booked.</p>
                </div>

                <div v-else class="space-y-4">
                    <div class="grid gap-4 xl:grid-cols-2">
                        <article v-for="booking in hotelBookings" :key="booking.booking_id" class="flex flex-col rounded bg-white p-5 shadow-xs border border-slate-200 sm:p-6">
                            <div class="flex items-start justify-between gap-3">
                                <h3 class="min-w-0 text-lg font-bold text-slate-900">{{ booking.hotel?.name || 'Hotel booking' }}</h3>
                                <span class="shrink-0 rounded px-3 py-1 text-xs font-semibold capitalize" :class="statusTones[booking.status] || 'bg-amber-50 text-amber-700'">
                                    {{ booking.status || 'pending' }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-slate-400">Ref {{ booking.booking_reference_id || '—' }}</p>
                            <dl class="mt-4 grid grid-cols-2 gap-3 rounded bg-slate-50 p-4 text-sm">
                                <div><dt class="text-xs text-slate-400">Check-in</dt><dd class="font-semibold text-slate-800">{{ booking.check_in || '—' }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Check-out</dt><dd class="font-semibold text-slate-800">{{ booking.check_out || '—' }}</dd></div>
                            </dl>
                            <div class="mt-4 flex items-center justify-between gap-3">
                                <p class="text-lg font-bold text-slate-900">{{ formatHotelMoney(booking) }}</p>
                                <button type="button" class="inline-flex cursor-pointer items-center gap-1 rounded bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-[hsl(var(--primary-dark))]" @click="router.push({ name: 'HotelBookingDetails', query: { booking_id: booking.booking_id } })">
                                    View voucher
                                    <ChevronRight class="h-4 w-4" />
                                </button>
                            </div>
                        </article>
                    </div>

                    <div v-if="hotelBookingMeta?.last_page > 1" class="flex items-center justify-between text-sm">
                        <Button variant="outline" :disabled="hotelBookingMeta.current_page <= 1 || hotelBookingsLoading" @click="fetchHotelBookings(hotelBookingMeta.current_page - 1)">Previous</Button>
                        <span class="text-slate-500">Page {{ hotelBookingMeta.current_page }} of {{ hotelBookingMeta.last_page }}</span>
                        <Button variant="outline" :disabled="hotelBookingMeta.current_page >= hotelBookingMeta.last_page || hotelBookingsLoading" @click="fetchHotelBookings(hotelBookingMeta.current_page + 1)">Next</Button>
                    </div>
                </div>
            </template>

            <!-- Deposits Overview Tab -->
            <div v-if="activeTab === 'deposits'" class="account-sub min-w-0 rounded border border-slate-200 bg-white p-4 shadow-xs">

                <CustomerWallet />

            </div>
            <div v-if="activeTab === 'wallet'" class="account-sub min-w-0 rounded border border-slate-200 bg-white p-4 shadow-xs">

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
