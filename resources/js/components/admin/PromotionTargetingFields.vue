<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { Check, X } from "lucide-vue-next";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import apiService from "@/services/store/apiService";

/** Route (sector / region) targeting for a promotion form. */
const form = defineModel({ type: Object, required: true });
defineProps({
    subject: { type: String, default: "promotion" },
    optional: { type: Boolean, default: false },
});

const scopes = [
    { value: "all", label: "All Sectors", hint: "Every route, no airport or country limit." },
    { value: "sector", label: "Sector Wise", hint: "Departure and arrival airports, or whole countries." },
    { value: "region", label: "Region Wise", hint: "Departure and arrival countries." },
];
const ends = [
    { key: "departure", label: "Departure (Origin)" },
    { key: "arrival", label: "Arrival (Destination)" },
];

const countries = ref([]);
const airportNames = reactive({});
const search = reactive({
    departure: { airport: "", results: [], country: "" },
    arrival: { airport: "", results: [], country: "" },
});
const timers = {};

const regionNames = new Intl.DisplayNames(["en"], { type: "region" });
function countryName(code) {
    try {
        return regionNames.of(code) || code;
    } catch (error) {
        return code;
    }
}

function matchingCountries(end) {
    const term = search[end].country.trim().toLowerCase();
    if (!term) return countries.value;

    return countries.value.filter(
        (country) => country.name.toLowerCase().includes(term) || country.code.toLowerCase().includes(term),
    );
}

function toggle(field, value) {
    const list = form.value[field];
    form.value[field] = list.includes(value) ? list.filter((item) => item !== value) : [...list, value];
}

function searchAirports(end) {
    clearTimeout(timers[end]);
    timers[end] = setTimeout(async () => {
        const term = search[end].airport.trim();
        if (!term) {
            search[end].results = [];
            return;
        }
        try {
            const response = await apiService.getAirports({ search_query: term, with_pagination: true });
            search[end].results = response.data?.data || [];
        } catch (error) {
            console.error("Error searching airports:", error);
        }
    }, 250);
}

function addAirport(end, airport) {
    const code = String(airport.iata_code || "").toUpperCase();
    if (!code) return;

    airportNames[code] = airport.name;
    if (!form.value[`${end}_airports`].includes(code)) toggle(`${end}_airports`, code);
    search[end].airport = "";
    search[end].results = [];
}

const nothingSelected = computed(
    () =>
        form.value.promotion_type !== "all" &&
        ends.every(
            ({ key }) =>
                !form.value[`${key}_countries`].length &&
                (form.value.promotion_type === "region" || !form.value[`${key}_airports`].length),
        ),
);

/** Show airport names for codes already saved on the promotion being edited. */
watch(
    () => [...form.value.departure_airports, ...form.value.arrival_airports],
    async (codes) => {
        const missing = codes.filter((code) => !airportNames[code]);
        if (!missing.length) return;

        try {
            const response = await apiService.getAirports({ codes: missing.join(",") });
            (response.data || []).forEach((airport) => {
                airportNames[String(airport.iata_code).toUpperCase()] = airport.name;
            });
        } catch (error) {
            console.error("Error fetching airports:", error);
        }
    },
    { immediate: true },
);

onMounted(async () => {
    try {
        const countryResponse = await apiService.getPromotionCountries();
        countries.value = (countryResponse.data?.data || [])
            .map((country) => {
                const code = String(country.iata_country_code).toUpperCase();
                return { code, name: countryName(code), airports: country.airport_count };
            })
            .sort((a, b) => a.name.localeCompare(b.name));
    } catch (error) {
        console.error("Error fetching targeting data:", error);
    }
});
</script>

<template>
    <div class="space-y-6 pt-4 border-t">
        <div class="space-y-3">
            <Label class="text-base font-semibold">
                Route Targeting <span v-if="optional" class="font-normal text-gray-400">(optional)</span>
            </Label>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3" role="radiogroup" aria-label="Route targeting">
                <button v-for="scope in scopes" :key="scope.value" type="button" role="radio"
                    :aria-checked="form.promotion_type === scope.value" @click="form.promotion_type = scope.value"
                    :class="['rounded-xl border-2 p-4 text-left transition',
                        form.promotion_type === scope.value
                            ? 'border-primary bg-primary/5'
                            : 'border-gray-200 dark:border-gray-700 hover:border-gray-300']">
                    <span class="flex items-center justify-between text-sm font-bold">
                        {{ scope.label }}
                        <Check v-if="form.promotion_type === scope.value" class="w-4 h-4 text-primary" />
                    </span>
                    <span class="mt-1 block text-xs text-gray-500">{{ scope.hint }}</span>
                </button>
            </div>
            <p v-if="nothingSelected" class="text-sm text-amber-600">
                Nothing selected yet. Saved like this, the {{ subject }} applies to all routes.
            </p>
        </div>

        <div v-if="form.promotion_type !== 'all'" class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div v-for="end in ends" :key="end.key" class="space-y-4 rounded-xl border p-4">
                <Label class="text-sm font-bold">{{ end.label }}</Label>

                <div v-if="form.promotion_type === 'sector'" class="space-y-2">
                    <Label class="text-xs text-gray-500">Airports</Label>
                    <Input v-model="search[end.key].airport" placeholder="Search by IATA code, name or city..."
                        autocomplete="off" @input="searchAirports(end.key)" @keydown.enter.prevent />
                    <ul v-if="search[end.key].results.length" class="max-h-48 overflow-y-auto rounded-lg border">
                        <li v-for="airport in search[end.key].results" :key="airport.id">
                            <button type="button" class="w-full px-3 py-2 text-left text-sm hover:bg-primary/5"
                                @click="addAirport(end.key, airport)">
                                <b>{{ airport.iata_code }}</b> {{ airport.name }}
                                <span class="text-gray-500">{{ airport.city_name }}, {{ airport.iata_country_code }}</span>
                            </button>
                        </li>
                    </ul>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="code in form[`${end.key}_airports`]" :key="code" type="button"
                            :title="`Remove ${airportNames[code] || code}`" @click="toggle(`${end.key}_airports`, code)"
                            class="flex items-center gap-1 rounded-full bg-primary/10 px-3 py-1 text-xs font-medium">
                            {{ code }} <X class="w-3 h-3" />
                        </button>
                    </div>
                </div>

                <div class="space-y-2">
                    <Label class="text-xs text-gray-500">Countries</Label>
                    <Input v-model="search[end.key].country" placeholder="Search country name or code..."
                        autocomplete="off" @keydown.enter.prevent />
                    <div class="max-h-48 overflow-y-auto rounded-lg border">
                        <label v-for="country in matchingCountries(end.key)" :key="country.code"
                            class="flex cursor-pointer items-center gap-2 px-3 py-1.5 text-sm hover:bg-primary/5">
                            <input type="checkbox" class="h-4 w-4 rounded border-gray-300"
                                :checked="form[`${end.key}_countries`].includes(country.code)"
                                @change="toggle(`${end.key}_countries`, country.code)" />
                            <span>{{ country.name }} ({{ country.code }})</span>
                            <span class="ml-auto text-xs text-gray-400">{{ country.airports }} airports</span>
                        </label>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="code in form[`${end.key}_countries`]" :key="code" type="button"
                            :title="`Remove ${countryName(code)}`" @click="toggle(`${end.key}_countries`, code)"
                            class="flex items-center gap-1 rounded-full bg-primary/10 px-3 py-1 text-xs font-medium">
                            {{ countryName(code) }} <X class="w-3 h-3" />
                        </button>
                    </div>
                </div>
            </div>
        </div>

    </div>
</template>
