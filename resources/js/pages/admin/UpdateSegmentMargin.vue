<script setup>
import { ref, onMounted, computed, watch } from "vue";
import { useRouter, useRoute } from "vue-router";
import { useStore } from "vuex";
import { Check, ChevronsUpDown, ArrowLeft, Loader2, X } from "lucide-vue-next";
import { cn } from "@/lib/utils";
import Button from "@/components/ui/button/Button.vue";
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList
} from "@/components/ui/command";
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from "@/components/ui/popover";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";

const router = useRouter();
const route = useRoute();
const store = useStore();

const isSaving = ref(false);

const customerModeOptions = [
    { value: "ALL", label: "All customers" },
    { value: "B2C", label: "B2C only" },
    { value: "B2B", label: "B2B only" },
];

const form = ref({
    title: "",
    sale_channel: "",
    customer_mode: "ALL",
    airline_id: null,
    excluded_airline_ids: [],
    margin_type: "markup",
    margin_value: 0,
    is_active: true,
});

const airlines = computed(() => store.getters["airline/airlines"] || []);
const channels = computed(() => store.getters["segmentMargin/providers"] || []);
const isLoading = computed(() => store.getters["segmentMargin/isLoading"] );

const airlineSearchOpen = ref(false);
const scopeAirlineSearchOpen = ref(false);
const airlineSearch = ref("");
let airlineSearchDebounce = null;
const airlineCache = ref([]);

function syncAirlineCache(list = []) {
    const merged = new Map(airlineCache.value.map((airline) => [Number(airline.id), airline]));
    list.forEach((airline) => {
        if (airline?.id == null) return;
        merged.set(Number(airline.id), airline);
    });
    airlineCache.value = Array.from(merged.values());
}

const selectedAirlines = computed(() => {
    if (!Array.isArray(form.value.excluded_airline_ids)) return [];
    const airlineById = new Map(airlineCache.value.map((airline) => [Number(airline.id), airline]));
    return form.value.excluded_airline_ids.map((airlineId) => {
        const airline = airlineById.get(Number(airlineId));
        return airline || { id: airlineId, iata_code: `ID:${airlineId}`, name: "" };
    });
});

const selectedScopeAirline = computed(() => {
    if (!form.value.airline_id) return null;
    return airlineCache.value.find((airline) => Number(airline.id) === Number(form.value.airline_id)) || null;
});

const scopeAirlineButtonText = computed(() => {
    const airline = selectedScopeAirline.value;
    return airline ? `${airline.name} (${airline.iata_code})` : "All Airlines";
});

const airlineButtonText = computed(() => {
    if (!form.value.excluded_airline_ids?.length) return "No exclusions";
    if (form.value.excluded_airline_ids.length === 1) {
        const airline = selectedAirlines.value[0];
        return airline ? `${airline.name} (${airline.iata_code})` : "1 airline selected";
    }
    return `${form.value.excluded_airline_ids.length} airlines excluded`;
});

function toggleAirline(airlineId) {
    const ids = form.value.excluded_airline_ids || [];
    if (ids.includes(airlineId)) {
        form.value.excluded_airline_ids = ids.filter((id) => id !== airlineId);
    } else {
        form.value.excluded_airline_ids = [...ids, airlineId];
    }
}

function selectScopeAirline(airlineId = null) {
    form.value.airline_id = airlineId;
    if (airlineId) {
        form.value.excluded_airline_ids = (form.value.excluded_airline_ids || [])
            .filter((id) => Number(id) !== Number(airlineId));
    }
    scopeAirlineSearchOpen.value = false;
}

function clearAirlines() {
    form.value.excluded_airline_ids = [];
}

function removeAirline(airlineId) {
    form.value.excluded_airline_ids = (form.value.excluded_airline_ids || []).filter((id) => id !== airlineId);
}

async function fetchAirlinesBySearch(query = "") {
    try {
        const trimmed = (query || "").trim();
        if (!trimmed) {
            await store.dispatch("airline/fetchAirlines", { limit: 100 });
            syncAirlineCache(airlines.value);
            return;
        }
        await store.dispatch("airline/fetchAirlines", { search: trimmed });
        syncAirlineCache(airlines.value);
    } catch (error) {
        console.error("Error searching airlines:", error);
    }
}

function handleAirlineSearchInput(event) {
    const value = event?.target?.value ?? "";
    airlineSearch.value = value;

    if (airlineSearchDebounce) clearTimeout(airlineSearchDebounce);
    airlineSearchDebounce = setTimeout(() => {
        fetchAirlinesBySearch(airlineSearch.value);
    }, 300);
}

watch([airlineSearchOpen, scopeAirlineSearchOpen], ([isExclusionOpen, isScopeOpen]) => {
    const isOpen = isExclusionOpen || isScopeOpen;
    if (!isOpen) return;
    fetchAirlinesBySearch(airlineSearch.value);
});

async function fetchData() {
    try {
        await Promise.all([
            store.dispatch("airline/fetchAirlines", { limit: 100 }),
            store.dispatch("segmentMargin/fetchSegmentMarginProviders"),
            store.dispatch("segmentMargin/fetchSegmentMargin", route.params.id),
        ]);
        syncAirlineCache(airlines.value);

        const margin = store.getters["segmentMargin/segmentMargin"];
        if (margin) {
            if (margin.airline) {
                syncAirlineCache([margin.airline]);
            }
            Object.assign(form.value, margin);
            form.value.excluded_airline_ids = Array.isArray(margin.excluded_airline_ids)
                ? margin.excluded_airline_ids
                : [];
            form.value.is_active = margin.is_active ?? true;
        }
    } catch (error) {
        console.error("Error fetching data:", error);
    }
}

async function updateMargin() {
    isSaving.value = true;
    try {
        await store.dispatch("segmentMargin/updateSegmentMargin", {
            id: route.params.id,
            ...form.value
        });
        router.push({ name: "SegmentMargins" });
    } catch (error) {
        console.error("Error updating margin:", error);
    } finally {
        isSaving.value = false;
    }
}

onMounted(() => {
    fetchData();
});
</script>

<template>
    <section class="min-h-screen p-6 bg-gray-50/50 dark:bg-gray-900/50 pb-20">
        <div class="w-full" v-if="!isLoading">
            <div class="flex items-center gap-4 mb-8">
                <Button variant="outline" size="icon" @click="router.back()">
                    <ArrowLeft class="w-4 h-4" />
                </Button>
                <div>
                    <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Update Segment Margin</h1>
                    <p class="text-gray-500">Edit segment margin rule #{{ route.params.id }}</p>
                </div>
            </div>

            <form @submit.prevent="updateMargin" class="space-y-6">
                <div class="bg-white dark:bg-gray-800 rounded-xl border p-6 shadow-sm space-y-6">
                    <div class="space-y-2">
                        <Label class="text-xs uppercase font-bold text-gray-500">Margin Title</Label>
                        <Input v-model="form.title" placeholder="e.g. Summer Special B2B Markup" required class="h-10" />
                    </div>

                    <div class="flex items-center gap-3 text-sm font-medium">
                        <label class="flex items-center gap-3 text-sm font-medium">
                            <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-gray-300" />
                            Active rule
                        </label>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6">
                        <div class="space-y-2">
                            <Label class="text-xs uppercase font-bold text-gray-500">Sale Channel</Label>
                            <Select v-model="form.sale_channel" required>
                                <SelectTrigger class="h-10"><SelectValue placeholder="Select Channel" /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="channel in channels" :key="channel.identifier" :value="channel.identifier">
                                        {{ channel.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="space-y-2">
                            <Label class="text-xs uppercase font-bold text-gray-500">Applies To</Label>
                            <div class="grid grid-cols-3 gap-1 rounded-lg bg-gray-100 p-1" role="radiogroup" aria-label="Applies to">
                                <button v-for="opt in customerModeOptions" :key="opt.value" type="button" role="radio"
                                    :aria-checked="form.customer_mode === opt.value"
                                    @click="form.customer_mode = opt.value"
                                    :class="['rounded-md px-2 py-2 text-sm font-medium transition',
                                        form.customer_mode === opt.value ? 'bg-white text-primary shadow-sm' : 'text-gray-500 hover:text-gray-800']">
                                    {{ opt.label }}
                                </button>
                            </div>
                            <p class="text-xs text-gray-500">
                                {{ form.customer_mode === 'ALL' ? 'Applies to every customer.' : 'Applies to ' + form.customer_mode + ' customers only.' }}
                            </p>
                        </div>

                        <div class="space-y-2 lg:col-span-1">
                            <Label class="text-xs uppercase font-bold text-gray-500">Airline Scope</Label>
                            <Popover v-model:open="scopeAirlineSearchOpen">
                                <PopoverTrigger as-child>
                                    <Button variant="outline" class="w-full h-10 justify-between text-left font-normal">
                                        <span class="truncate">{{ scopeAirlineButtonText }}</span>
                                        <ChevronsUpDown class="ml-2 h-4 w-4 shrink-0 opacity-50" />
                                    </Button>
                                </PopoverTrigger>
                                <PopoverContent class="w-[300px] p-0">
                                    <Command>
                                        <CommandInput
                                            placeholder="Search airline..."
                                            :value="airlineSearch"
                                            @input="handleAirlineSearchInput"
                                        />
                                        <CommandList>
                                            <CommandEmpty>No airline found.</CommandEmpty>
                                            <CommandGroup>
                                                <CommandItem value="all-airlines-scope" @select="() => selectScopeAirline()">
                                                    <Check :class="cn('mr-2 h-4 w-4', !form.airline_id ? 'opacity-100' : 'opacity-0')" />
                                                    All Airlines
                                                </CommandItem>
                                                <CommandItem v-for="airline in airlines" :key="`scope-${airline.id}`" :value="airline.name + ' ' + airline.iata_code" @select="() => { syncAirlineCache([airline]); selectScopeAirline(airline.id); }">
                                                    <Check :class="cn('mr-2 h-4 w-4', Number(form.airline_id) === Number(airline.id) ? 'opacity-100' : 'opacity-0')" />
                                                    {{ airline.name }} ({{ airline.iata_code }})
                                                </CommandItem>
                                            </CommandGroup>
                                        </CommandList>
                                    </Command>
                                </PopoverContent>
                            </Popover>
                            <p class="text-xs text-emerald-600 mt-1">Specific airline rules automatically override the All Airlines default.</p>
                        </div>

                        <div class="space-y-2 lg:col-span-1">
                            <Label class="text-xs uppercase font-bold text-gray-500">Excluded Airlines</Label>
                            <Popover v-model:open="airlineSearchOpen">
                                <PopoverTrigger as-child>
                                    <Button variant="outline" class="w-full h-10 justify-between text-left font-normal">
                                        <span class="truncate">{{ airlineButtonText }}</span>
                                        <ChevronsUpDown class="ml-2 h-4 w-4 shrink-0 opacity-50" />
                                    </Button>
                                </PopoverTrigger>
                                <PopoverContent class="w-[300px] p-0">
                                    <Command>
                                        <CommandInput
                                            placeholder="Search airline..."
                                            :value="airlineSearch"
                                            @input="handleAirlineSearchInput"
                                        />
                                        <CommandList>
                                            <CommandEmpty>No airline found.</CommandEmpty>
                                            <CommandGroup>
                                                <CommandItem value="all-airlines" @select="() => { clearAirlines(); }">
                                                    <Check :class="cn('mr-2 h-4 w-4', !form.excluded_airline_ids?.length ? 'opacity-100' : 'opacity-0')" />
                                                    No exclusions
                                                </CommandItem>
                                                <CommandItem v-for="airline in airlines" :key="airline.id" :value="airline.name + ' ' + airline.iata_code" @select="() => { toggleAirline(airline.id); }">
                                                    <Check :class="cn('mr-2 h-4 w-4', form.excluded_airline_ids?.includes(airline.id) ? 'opacity-100' : 'opacity-0')" />
                                                    {{ airline.name }} ({{ airline.iata_code }})
                                                </CommandItem>
                                            </CommandGroup>
                                        </CommandList>
                                    </Command>
                                </PopoverContent>
                            </Popover>
                            <div v-if="selectedAirlines.length" class="flex flex-wrap gap-1 mt-2">
                                <div
                                    v-for="airline in selectedAirlines"
                                    :key="`selected-airline-${airline.id}`"
                                    class="flex items-center gap-1 bg-emerald-50 text-emerald-700 text-[11px] px-2 py-1 rounded-full border border-emerald-200 font-medium"
                                >
                                    {{ airline.iata_code }} - {{ airline.name }}
                                    <X class="w-3 h-3 cursor-pointer hover:text-red-500" @click="removeAirline(airline.id)" />
                                </div>
                            </div>
                            <p class="text-xs text-amber-600 mt-1 flex items-center gap-1">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"></circle>
                                    <line x1="12" y1="8" x2="12" y2="12"></line>
                                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                                </svg>
                                Margin/discount will not apply to selected airlines.
                            </p>
                        </div>

                        <div class="space-y-2 lg:col-span-2">
                            <Label class="text-xs uppercase font-bold text-gray-500">Margin Per Segment, Per Passenger</Label>
                            <div class="flex gap-2">
                                <div class="relative flex-grow">
                                    <Input type="number" v-model="form.margin_value" class="h-10 pr-12" required step="0.01" />
                                    <span class="absolute right-3 top-1/2 -translate-y-1/2 text-sm text-gray-400 font-medium">AED</span>
                                </div>
                                <Select v-model="form.margin_type" required>
                                    <SelectTrigger class="h-10 w-[160px]"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="markup">Markup</SelectItem>
                                        <SelectItem value="discount">Discount</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-center gap-4 mt-12">
                    <Button type="button" variant="outline" @click="router.back()" class="w-32 h-10 border-gray-300">Cancel</Button>
                    <Button type="submit" class="w-32 h-10 bg-slate-900" :disabled="isSaving">
                        <Loader2 v-if="isSaving" class="w-4 h-4 mr-2 animate-spin" />
                        Update Margin
                    </Button>
                </div>
            </form>
        </div>
        <div v-else class="flex items-center justify-center h-screen">
            <Loader2 class="w-10 h-10 animate-spin text-primary" />
        </div>
    </section>
</template>
