<script setup>
import { computed, onMounted, ref } from "vue";
import moment from "moment";
import { Building2, InboxIcon, LoaderIcon, Moon, Search } from "lucide-vue-next";
import Button from "@/components/ui/button/Button.vue";
import DateRangePicker from "@/components/common/DateRangePicker.vue";
import apiService from "@/services/store/apiService";

const bookings = ref([]);
const loading = ref(true);
const error = ref("");
const activeFilter = ref("all");
const searchQuery = ref("");
const dateRange = ref({ start: null, end: null });

// The API pages by 15; counts, search and date filter need every booking
async function fetchBookings() {
    loading.value = true;
    error.value = "";
    try {
        const first = (await apiService.getHotelBookings({ page: 1 })).data;
        const lastPage = first.meta?.last_page || 1;
        const rest = await Promise.all(
            Array.from({ length: lastPage - 1 }, (_, i) => apiService.getHotelBookings({ page: i + 2 })),
        );
        bookings.value = [first, ...rest.map((response) => response.data)].flatMap((body) => body.data || []);
    } catch (e) {
        error.value = e.response?.data?.message || "Unable to load hotel bookings.";
    } finally {
        loading.value = false;
    }
}
onMounted(fetchBookings);

function parseDate(value) {
    if (!value) return null;
    const date = moment(value, [moment.ISO_8601, "DD-MM-YYYY HH:mm:ss", "DD-MM-YYYY", "DD/MM/YYYY"]);
    return date.isValid() ? date : null;
}

const STATUS = {
    confirmed: { group: "confirmed", label: "Confirmed", badge: "bg-emerald-50 text-emerald-700", action: "View voucher" },
    cancelled: { group: "cancelled", label: "Cancelled", badge: "bg-rose-50 text-destructive", action: "View cancellation" },
    cancellation_pending: { group: "pending", label: "Cancellation pending", badge: "bg-amber-100 text-amber-800", action: "View booking" },
    payment_pending: { group: "pending", label: "Payment pending", badge: "bg-amber-100 text-amber-800", action: "Complete payment" },
    processing: { group: "pending", label: "Processing", badge: "bg-amber-100 text-amber-800", action: "View booking" },
    expired: { group: "failed", label: "Expired", badge: "bg-rose-50 text-destructive", action: "View booking" },
    failed: { group: "failed", label: "Failed", badge: "bg-rose-50 text-destructive", action: "View booking" },
};

function price(booking) {
    const money = booking.price_snapshot?.selling_money || { amount: booking.total_fare, currency: booking.currency };
    if (money.amount === null || money.amount === undefined || !money.currency) return "Price unavailable";
    return `${money.currency} ${Number(money.amount).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

const stays = computed(() => bookings.value.map((booking) => {
    const checkIn = parseDate(booking.check_in);
    const checkOut = parseDate(booking.check_out);
    const status = STATUS[booking.status]
        || { group: "pending", label: booking.status || "Pending", badge: "bg-amber-100 text-amber-800", action: "View booking" };
    return {
        id: booking.booking_id,
        hotel: booking.hotel?.name || "Hotel booking",
        reference: booking.booking_reference_id || "—",
        price: price(booking),
        checkIn,
        checkOut,
        nights: checkIn && checkOut ? checkOut.clone().startOf("day").diff(checkIn.clone().startOf("day"), "days") : 0,
        ...status,
    };
}));

const filters = computed(() => [
    { value: "all", label: "All stays" },
    { value: "confirmed", label: "Confirmed" },
    { value: "cancelled", label: "Cancelled" },
    { value: "pending", label: "Pending" },
    { value: "failed", label: "Expired" },
].map((filter) => ({
    ...filter,
    count: filter.value === "all" ? stays.value.length : stays.value.filter((stay) => stay.group === filter.value).length,
})).filter((filter) => ["all", "confirmed", "cancelled"].includes(filter.value) || filter.count));

const visible = computed(() => {
    const term = searchQuery.value.trim().toLowerCase();
    const { start, end } = dateRange.value || {};

    return stays.value.filter((stay) => {
        if (activeFilter.value !== "all" && stay.group !== activeFilter.value) return false;
        // Keep stays that overlap the chosen days
        if (start) {
            if (!stay.checkIn) return false;
            const from = stay.checkIn.format("YYYY-MM-DD");
            const to = (stay.checkOut || stay.checkIn).format("YYYY-MM-DD");
            if (to < start || from > (end || start)) return false;
        }
        return !term || `${stay.hotel} ${stay.reference}`.toLowerCase().includes(term);
    });
});
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-extrabold text-slate-900">Hotel bookings</h1>
            <div class="flex w-full min-w-0 flex-wrap items-center gap-2 sm:w-auto sm:flex-1 sm:justify-end">
                <div class="relative min-w-[180px] flex-1 sm:max-w-xs">
                    <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                        v-model="searchQuery"
                        type="search"
                        aria-label="Search hotel bookings"
                        placeholder="Search by hotel or reference"
                        class="h-11 w-full rounded border border-slate-200 bg-white pl-10 pr-4 text-sm text-slate-900 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
                    />
                </div>
                <DateRangePicker heading="Stay dates" v-model="dateRange" class="trip-dates" />
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <button
                v-for="filter in filters"
                :key="filter.value"
                type="button"
                :aria-pressed="activeFilter === filter.value"
                class="cursor-pointer rounded border px-4 py-2 text-sm font-semibold transition"
                :class="activeFilter === filter.value ? 'border-primary bg-primary text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-primary/50'"
                @click="activeFilter = filter.value"
            >
                {{ filter.label }} <span class="tabular-nums">{{ filter.count }}</span>
            </button>
        </div>

        <div v-if="loading" class="flex min-h-64 flex-col items-center justify-center rounded bg-white" role="status" aria-live="polite">
            <LoaderIcon class="h-9 w-9 animate-spin text-primary" />
            <p class="mt-3 text-sm font-medium text-slate-500">Loading hotel bookings…</p>
        </div>

        <div v-else-if="error" class="flex min-h-64 flex-col items-center justify-center rounded bg-white text-center">
            <InboxIcon class="h-10 w-10 text-rose-400" />
            <p class="mt-3 font-medium text-rose-600">{{ error }}</p>
            <Button class="mt-4 text-white" @click="fetchBookings">Try again</Button>
        </div>

        <div v-else-if="!visible.length" class="rounded border-2 border-dashed border-slate-200 bg-white px-4 py-10 text-center">
            <Building2 class="mx-auto h-10 w-10 text-slate-300" />
            <p class="mt-3 font-semibold text-slate-800">{{ stays.length ? "No stays match" : "No hotel bookings found" }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ stays.length ? "Try another filter or search." : "Your hotel reservations will appear here once booked." }}</p>
            <router-link :to="{ name: 'HotelSearch' }" class="mt-4 inline-block rounded bg-primary px-4 py-2 text-sm font-semibold text-white">Book a hotel</router-link>
        </div>

        <!-- One voucher ticket per stay -->
        <div v-else class="space-y-3">
            <article v-for="stay in visible" :key="stay.id" class="ticket-shadow flex flex-col md:flex-row">
                <div class="ticket-main min-w-0 flex-1 rounded-t-[12px] bg-gradient-to-r from-[hsl(var(--primary-dark))] to-primary p-5 text-white md:rounded-l-[12px] md:rounded-tr-none">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="min-w-0 break-words text-base font-bold">{{ stay.hotel }}</h3>
                        <span class="shrink-0 rounded px-3 py-1 text-xs font-semibold first-letter:uppercase" :class="stay.badge">{{ stay.label }}</span>
                    </div>
                    <div class="mt-3 flex items-center gap-3 sm:gap-4">
                        <div class="shrink-0">
                            <p class="text-xs text-white/70">Check-in</p>
                            <p class="text-2xl font-extrabold sm:text-3xl">{{ stay.checkIn?.format("DD MMM") || "—" }}</p>
                            <p class="text-xs text-white/70">{{ stay.checkIn?.format("ddd, YYYY") }}</p>
                        </div>
                        <div class="flex min-w-0 flex-1 items-center gap-3" aria-hidden="true">
                            <span class="flex-1 border-t border-white/30"></span>
                            <span v-if="stay.nights > 0" class="flex shrink-0 items-center gap-1.5 text-xs font-semibold">
                                <Moon class="h-4 w-4" />
                                {{ stay.nights }} <span class="hidden sm:inline">{{ stay.nights === 1 ? "night" : "nights" }}</span>
                            </span>
                            <span class="flex-1 border-t border-white/30"></span>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-xs text-white/70">Check-out</p>
                            <p class="text-2xl font-extrabold sm:text-3xl">{{ stay.checkOut?.format("DD MMM") || "—" }}</p>
                            <p class="text-xs text-white/70">{{ stay.checkOut?.format("ddd, YYYY") }}</p>
                        </div>
                    </div>
                </div>

                <div class="ticket-stub flex shrink-0 flex-col justify-center gap-2 rounded-b-[12px] bg-white p-5 md:w-60 md:rounded-r-[12px] md:rounded-bl-none">
                    <div class="min-w-0">
                        <p class="text-xs text-slate-400">Booking reference</p>
                        <p class="break-all text-xs font-bold text-slate-900">{{ stay.reference }}</p>
                    </div>
                    <p class="break-words text-lg font-extrabold text-slate-900">{{ stay.price }}</p>
                    <router-link
                        :to="{ name: 'HotelBookingDetails', query: { booking_id: stay.id } }"
                        class="rounded border border-primary px-4 py-2 text-center text-sm font-semibold transition"
                        :class="stay.group === 'cancelled' || stay.group === 'failed' ? 'bg-white text-primary hover:bg-primary/5' : 'bg-gradient-to-b from-[hsl(var(--primary-button-start))] to-[hsl(var(--primary-button-end))] text-white hover:brightness-95'"
                    >
                        {{ stay.action }}
                    </router-link>
                </div>
            </article>
        </div>
    </div>
</template>
