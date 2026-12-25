<script setup>
import { computed, ref } from "vue";
import moment from "moment";
import { InboxIcon, LoaderIcon, Plane, Search } from "lucide-vue-next";
import Button from "@/components/ui/button/Button.vue";
import DateRangePicker from "@/components/common/DateRangePicker.vue";
import { statusLabel } from "@/lib/bookingRequests";

const props = defineProps({
    bookings: { type: Array, default: () => [] }, // list for the selected status
    allBookings: { type: Array, default: () => [] }, // every status, for the next trip
    filters: { type: Array, required: true },
    activeFilter: { type: String, required: true },
    loading: Boolean,
    error: { type: String, default: null },
    remainingTime: { type: Function, required: true },
    bookingNumber: { type: Function, required: true },
});
defineEmits(["filter", "retry", "open"]);

const searchQuery = ref("");
const dateRange = ref({ start: null, end: null });

function flightData(booking) {
    const data = booking?.flight_data;
    if (typeof data !== "string") return data || {};
    try {
        return JSON.parse(data) || {};
    } catch {
        return {};
    }
}

function departureAt(booking) {
    const data = flightData(booking);
    return data.leg?.flights?.[0]?.departure_at || data.dates?.[0]?.departureDate || null;
}

function tripRoute(booking) {
    const data = flightData(booking);
    const flights = data.leg?.flights || data.flights || [];
    const dates = data.dates || [];
    const from = flights[0]?.from?.iata || dates[0]?.departureLocation || booking.origin || "—";
    let last = flights[flights.length - 1]?.to;
    let to = last?.iata || dates[dates.length - 1]?.arrivalLocation || booking.destination || "—";
    // A return trip ends where it began, so show the turning point instead
    const isReturn = to === from && (flights.length > 1 || dates.length > 1);
    if (isReturn) {
        last = flights[Math.ceil(flights.length / 2) - 1]?.to;
        to = last?.iata || dates[0]?.arrivalLocation || to;
    }
    return {
        from,
        to,
        fromCity: flights[0]?.from?.city?.name || "",
        toCity: last?.city?.name || "",
        isReturn,
    };
}

const pnr = (booking) => booking.itinerary_ref ?? booking.pnr ?? "—";
const passengerName = (p) => [p.title, p.first_name, p.last_name].filter(Boolean).join(" ");

// Everything a card needs, worked out once per booking
function toTrip(booking) {
    const departure = departureAt(booking);
    const expired = booking.status === "booked" && props.remainingTime(booking.expiry_time) === "Expired";
    const live = booking.status === "ticketed" || (booking.status === "booked" && !expired);
    const label = expired ? "Hold expired" : booking.status === "booked" ? "On hold" : statusLabel(booking.status);

    return {
        booking,
        departure,
        live,
        route: tripRoute(booking),
        label: booking.is_manually_issued ? `${label} (manually issued)` : label,
        badge: booking.status === "ticketed" ? "bg-emerald-50 text-emerald-700"
            : expired || booking.status === "booked" ? "bg-amber-100 text-amber-800"
            : "bg-rose-50 text-destructive",
        expiresIn: booking.status === "booked" && !expired && booking.expiry_time
            ? props.remainingTime(booking.expiry_time) : "",
        date: departure ? moment(departure).format("ddd, DD MMM YYYY") : "—",
        bookedOn: moment(booking.created_at).format("DD MMM YYYY, HH:mm"),
        action: booking.status === "ticketed" ? "View ticket" : "View booking",
    };
}

const isFiltering = computed(() => Boolean(searchQuery.value.trim() || dateRange.value?.start));

const nextTrip = computed(() => {
    if (props.activeFilter !== "all" || isFiltering.value) return null;
    const today = moment().startOf("day");
    return props.allBookings
        .map(toTrip)
        .filter((trip) => trip.live && trip.departure && !moment(trip.departure).isBefore(today))
        .sort((a, b) => moment(a.departure).diff(b.departure))[0] || null;
});

const trips = computed(() => {
    const term = searchQuery.value.trim().toLowerCase();
    const { start, end } = dateRange.value || {};

    return props.bookings
        .filter((booking) => booking.id !== nextTrip.value?.booking.id)
        .map(toTrip)
        .filter((trip) => {
            if (start) {
                const day = trip.departure ? moment(trip.departure).format("YYYY-MM-DD") : "";
                if (day < start || day > (end || start)) return false;
            }
            if (!term) return true;
            const { booking, route } = trip;
            return [
                pnr(booking), props.bookingNumber(booking), booking.main_email,
                route.from, route.to, route.fromCity, route.toCity, `${route.from}-${route.to}`,
                ...(booking.pessangers || []).map(passengerName),
            ].join(" ").toLowerCase().includes(term);
        });
});
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-extrabold text-slate-900">Flight bookings</h1>
            <div class="flex w-full min-w-0 flex-wrap items-center gap-2 sm:w-auto sm:flex-1 sm:justify-end">
                <div class="relative min-w-[180px] flex-1 sm:max-w-xs">
                    <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                        v-model="searchQuery"
                        type="search"
                        aria-label="Search bookings"
                        placeholder="Search by PNR, name or route"
                        class="h-11 w-full rounded border border-slate-200 bg-white pl-10 pr-4 text-sm text-slate-900 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/30"
                    />
                </div>
                <DateRangePicker heading="Travel dates" v-model="dateRange" class="trip-dates" />
            </div>
        </div>

        <!-- Next trip -->
        <article v-if="nextTrip && !loading && !error" class="ticket-shadow flex flex-col md:flex-row">
            <div class="ticket-main min-w-0 flex-1 rounded-t-[12px] bg-gradient-to-r from-[hsl(var(--primary-dark))] to-primary p-5 text-white md:rounded-l-[12px] md:rounded-tr-none">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-bold">Next trip</p>
                    <span class="rounded px-3 py-1 text-xs font-semibold first-letter:uppercase" :class="nextTrip.badge">{{ nextTrip.label }}</span>
                </div>
                <div class="mt-3 flex items-center gap-4">
                    <div class="min-w-0">
                        <p class="text-3xl font-extrabold sm:text-4xl">{{ nextTrip.route.from }}</p>
                        <p class="truncate text-xs text-white/70">{{ nextTrip.route.fromCity }}</p>
                    </div>
                    <div class="flex flex-1 items-center gap-3 text-white/50" aria-hidden="true">
                        <span class="flex-1 border-t border-white/30"></span>
                        <Plane class="h-5 w-5 rotate-45 text-white" />
                        <span class="flex-1 border-t border-white/30"></span>
                    </div>
                    <div class="min-w-0 text-right">
                        <p class="text-3xl font-extrabold sm:text-4xl">{{ nextTrip.route.to }}</p>
                        <p class="truncate text-xs text-white/70">{{ nextTrip.route.toCity }}</p>
                    </div>
                </div>
                <dl class="mt-4 flex flex-wrap gap-x-10 gap-y-3 text-sm">
                    <div>
                        <dt class="text-xs text-white/60">Travel date{{ nextTrip.route.isReturn ? " (round trip)" : "" }}</dt>
                        <dd class="font-bold">{{ nextTrip.date }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-white/60">Passenger</dt>
                        <dd v-for="p in nextTrip.booking.pessangers" :key="p.id" class="font-bold">{{ passengerName(p) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-white/60">Booked on</dt>
                        <dd class="font-bold">{{ nextTrip.bookedOn }}</dd>
                    </div>
                </dl>
            </div>
            <div class="ticket-stub flex shrink-0 flex-col justify-between gap-4 rounded-b-[12px] bg-white p-5 md:w-48 md:rounded-r-[12px] md:rounded-bl-none">
                <div class="min-w-0">
                    <p class="text-xs text-slate-400">PNR</p>
                    <p class="break-all text-2xl font-extrabold text-slate-900">{{ pnr(nextTrip.booking) }}</p>
                    <p class="text-xs text-slate-500">Booking ID {{ bookingNumber(nextTrip.booking) }}</p>
                </div>
                <button type="button" class="w-full cursor-pointer rounded bg-gradient-to-b from-[hsl(var(--primary-button-start))] to-[hsl(var(--primary-button-end))] px-4 py-2.5 text-sm font-semibold text-white transition hover:brightness-95" @click="$emit('open', nextTrip.booking)">
                    {{ nextTrip.action }}
                </button>
            </div>
        </article>

        <!-- Status filters -->
        <div class="flex flex-wrap gap-2">
            <button
                v-for="filter in filters"
                :key="filter.value"
                type="button"
                :aria-pressed="activeFilter === filter.value"
                class="cursor-pointer rounded border px-4 py-2 text-sm font-semibold transition"
                :class="activeFilter === filter.value ? 'border-primary bg-primary text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-primary/50'"
                @click="$emit('filter', filter.value)"
            >
                {{ filter.label }} <span class="tabular-nums">{{ filter.count }}</span>
            </button>
        </div>

        <div v-if="loading" class="flex min-h-64 flex-col items-center justify-center rounded bg-white" role="status" aria-live="polite">
            <LoaderIcon class="h-9 w-9 animate-spin text-primary" />
            <p class="mt-3 text-sm font-medium text-slate-500">Loading bookings…</p>
        </div>

        <div v-else-if="error" class="flex min-h-64 flex-col items-center justify-center rounded bg-white text-center">
            <InboxIcon class="h-10 w-10 text-rose-400" />
            <p class="mt-3 font-medium text-rose-600">{{ error }}</p>
            <Button class="mt-4 text-white" @click="$emit('retry')">Try again</Button>
        </div>

        <div v-else-if="!trips.length && !nextTrip" class="rounded border-2 border-dashed border-slate-200 bg-white px-4 py-10 text-center">
            <Plane class="mx-auto h-10 w-10 text-slate-300" />
            <p class="mt-3 font-semibold text-slate-800">{{ isFiltering ? "No bookings match your search" : "No bookings here yet" }}</p>
            <p class="mt-1 text-sm text-slate-500">Try another filter, or book your next flight.</p>
            <router-link :to="{ name: 'Home' }" class="mt-4 inline-block rounded bg-gradient-to-b from-[hsl(var(--primary-button-start))] to-[hsl(var(--primary-button-end))] px-4 py-2 text-sm font-semibold text-white">Book a flight</router-link>
        </div>

        <div v-else class="space-y-3">
            <article v-for="trip in trips" :key="trip.booking.id" class="flex min-w-0 flex-col overflow-hidden rounded bg-white shadow-xs md:flex-row">
                <div class="flex shrink-0 items-center gap-3 px-4 py-4 md:w-56 bg-[hsl(var(--primary)/0.08)] text-[hsl(var(--primary-dark))]">
                    <div class="min-w-0">
                        <p class="text-2xl font-extrabold">{{ trip.route.from }}</p>
                        <p class="truncate text-xs opacity-75">{{ trip.route.fromCity }}</p>
                    </div>
                    <div class="flex flex-1 items-center gap-2" aria-hidden="true">
                        <span class="flex-1 border-t border-current opacity-40"></span>
                        <Plane class="h-4 w-4 rotate-45" />
                        <span class="flex-1 border-t border-current opacity-40"></span>
                    </div>
                    <div class="min-w-0 text-right">
                        <p class="text-2xl font-extrabold">{{ trip.route.to }}</p>
                        <p class="truncate text-xs opacity-75">{{ trip.route.toCity }}</p>
                    </div>
                </div>

                <div class="grid min-w-0 flex-1 grid-cols-2 items-center gap-4 p-4 text-sm lg:grid-cols-3 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1.4fr)_minmax(0,0.8fr)_7.5rem_7.5rem]">
                    <div class="min-w-0">
                        <p class="text-xs text-slate-400">Travel date{{ trip.route.isReturn ? " (round trip)" : "" }}</p>
                        <p class="font-bold text-slate-800">{{ trip.date }}</p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs text-slate-400">Passenger</p>
                        <p v-for="p in trip.booking.pessangers" :key="p.id" class="break-words font-bold text-slate-800">
                            {{ passengerName(p) }}
                            <span v-if="p.status && p.status !== trip.booking.status" class="text-xs font-medium text-slate-500">({{ statusLabel(p.status) }})</span>
                        </p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs text-slate-400">PNR</p>
                        <p class="break-all font-bold text-slate-900">{{ pnr(trip.booking) }}</p>
                        <p class="text-xs text-slate-500">ID {{ bookingNumber(trip.booking) }}</p>
                    </div>
                    <div class="min-w-0">
                        <span class="inline-block rounded px-3 py-1 text-xs font-semibold first-letter:uppercase" :class="trip.badge">{{ trip.label }}</span>
                        <p v-if="trip.expiresIn" class="mt-1 text-xs font-medium tabular-nums text-amber-700">{{ trip.expiresIn }} left</p>
                    </div>
                    <div class="col-span-2 flex items-center gap-3 lg:col-span-2 lg:justify-end xl:col-span-1 xl:flex-col xl:items-stretch xl:gap-1 xl:text-center">
                        <template v-if="!trip.live">
                            <router-link :to="{ name: 'Home' }" class="rounded bg-gradient-to-b from-[hsl(var(--primary-button-start))] to-[hsl(var(--primary-button-end))] px-4 py-2 text-center text-sm font-semibold text-white transition hover:brightness-95">Book again</router-link>
                            <button type="button" class="cursor-pointer text-xs font-semibold text-slate-500 hover:text-primary" @click="$emit('open', trip.booking)">Details</button>
                        </template>
                        <button v-else type="button" class="cursor-pointer rounded bg-gradient-to-b from-[hsl(var(--primary-button-start))] to-[hsl(var(--primary-button-end))] px-4 py-2 text-sm font-semibold text-white transition hover:brightness-95" @click="$emit('open', trip.booking)">
                            {{ trip.action }}
                        </button>
                    </div>
                </div>
            </article>
        </div>
    </div>
</template>
