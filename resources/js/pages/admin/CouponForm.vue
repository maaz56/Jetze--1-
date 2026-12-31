<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useStore } from "vuex";
import { toast } from "vue3-toastify";
import { ArrowLeft, Check, ChevronsUpDown, Copy, Download, Loader2 } from "lucide-vue-next";
import { cn } from "@/lib/utils";
import Button from "@/components/ui/button/Button.vue";
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from "@/components/ui/command";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import PromotionTargetingFields from "@/components/admin/PromotionTargetingFields.vue";
import apiService from "@/services/store/apiService";

/** One form for adding, editing and bulk generating coupons; the route name picks the mode. */
const route = useRoute();
const router = useRouter();
const store = useStore();

const isEdit = computed(() => route.name === "UpdateCoupon");
const isBulk = computed(() => route.name === "GenerateCoupons");
const heading = computed(() => (isEdit.value ? "Edit Coupon" : isBulk.value ? "Bulk Generate Coupons" : "Add Coupon"));

const reservationTypes = ["ALL-SECTORS", "INTERLINE", "EX-PAKISTAN", "SOTO", "DOMESTIC", "CODE-SHARE"];

const emptyForm = () => ({
    code: "",
    count: 10,
    prefix: "",
    title: "",
    is_active: true,
    discount_type: "amount",
    discount_value: "",
    max_discount_aed: "",
    min_fare_aed: "",
    starts_at: "",
    expires_at: "",
    usage_limit: "",
    per_user_limit: 1,
    first_booking_only: false,
    airline_id: null,
    reservation_type: "ALL-SECTORS",
    travel_start_date: "",
    travel_end_date: "",
    promotion_type: "all",
    departure_airports: [],
    departure_countries: [],
    arrival_airports: [],
    arrival_countries: [],
});

const form = ref(emptyForm());
const isLoading = ref(false);
const isSaving = ref(false);
const errors = ref([]);
const generated = ref(null);

// Airline picker: searched on the server, remembering what has been seen so the selected name stays visible.
const airlineSearchOpen = ref(false);
const airlineCache = ref(new Map());
const airlines = computed(() => store.getters["airline/airlines"] || []);
const selectedAirlineName = computed(() => {
    const airline = airlineCache.value.get(Number(form.value.airline_id));
    return airline ? `${airline.name} (${airline.iata_code})` : "All Airlines";
});
let airlineTimer = null;

function rememberAirlines(list) {
    list.filter((airline) => airline?.id != null)
        .forEach((airline) => airlineCache.value.set(Number(airline.id), airline));
}

async function fetchAirlines(search = "") {
    try {
        await store.dispatch("airline/fetchAirlines", search ? { search } : { limit: 100 });
        rememberAirlines(airlines.value);
    } catch (error) {
        console.error("Error searching airlines:", error);
    }
}

function searchAirlines(event) {
    const value = String(event?.target?.value ?? "").trim();
    clearTimeout(airlineTimer);
    airlineTimer = setTimeout(() => fetchAirlines(value), 300);
}

function selectAirline(id) {
    form.value.airline_id = id;
    airlineSearchOpen.value = false;
}

async function loadCoupon() {
    isLoading.value = true;
    try {
        const { data } = await apiService.getCoupon(route.params.id);
        if (data.airline) rememberAirlines([data.airline]);

        const loaded = emptyForm();
        Object.keys(loaded).forEach((key) => {
            if (data[key] !== undefined) loaded[key] = data[key] ?? (Array.isArray(loaded[key]) ? [] : "");
        });
        loaded.airline_id = data.airline_id;
        form.value = loaded;
    } catch (error) {
        toast.error(error.response?.data?.message || "Could not load this coupon.");
        router.push({ name: "Coupons" });
    } finally {
        isLoading.value = false;
    }
}

async function save() {
    isSaving.value = true;
    errors.value = [];
    const { code, count, prefix, ...settings } = form.value;

    try {
        if (isBulk.value) {
            const { data } = await apiService.generateCoupons({ ...settings, count, prefix });
            generated.value = data;
            toast.success(data.message);
            window.scrollTo({ top: 0, behavior: "smooth" });
            return;
        }

        const { data } = isEdit.value
            ? await apiService.updateCoupon(route.params.id, { ...settings, code })
            : await apiService.saveCoupon({ ...settings, code });
        toast.success(data.message);
        router.push({ name: "Coupons" });
    } catch (error) {
        const messages = Object.values(error.response?.data?.errors || {}).flat();
        errors.value = messages.length ? messages : [error.response?.data?.message || "Could not save the coupon."];
        window.scrollTo({ top: 0, behavior: "smooth" });
    } finally {
        isSaving.value = false;
    }
}

async function copyCodes() {
    try {
        await navigator.clipboard.writeText(generated.value.codes.join("\n"));
        toast.success("Codes copied.");
    } catch (error) {
        toast.error("Could not copy. Download the CSV instead.");
    }
}

function downloadCodes() {
    const blob = new Blob([["code", ...generated.value.codes].join("\n")], { type: "text/csv" });
    const link = document.createElement("a");
    link.href = URL.createObjectURL(blob);
    link.download = `coupons-${generated.value.batch_id.slice(0, 8)}.csv`;
    link.click();
    URL.revokeObjectURL(link.href);
}

watch(airlineSearchOpen, (open) => {
    if (open) fetchAirlines();
});

// The same component serves all three routes, so reset it when moving between them.
watch(() => [route.name, route.params.id], () => {
    if (!["NewCoupon", "UpdateCoupon", "GenerateCoupons"].includes(route.name)) return;
    form.value = emptyForm();
    errors.value = [];
    generated.value = null;
    if (isEdit.value) loadCoupon();
});

onMounted(() => {
    fetchAirlines();
    if (isEdit.value) loadCoupon();
});
</script>

<template>
    <section class="min-h-screen p-6 bg-gray-50/50 dark:bg-gray-900/50">
        <div class="flex items-center gap-4 mb-8">
            <Button variant="outline" size="icon" aria-label="Back" @click="router.push({ name: 'Coupons' })">
                <ArrowLeft class="w-4 h-4" />
            </Button>
            <div>
                <h1 class="text-3xl font-bold text-gray-900 dark:text-white">{{ heading }}</h1>
                <p class="text-gray-500">
                    {{ isBulk ? 'Many random codes that share the same settings' : 'A discount code for flight checkout' }}
                </p>
            </div>
        </div>

        <div v-if="generated" class="bg-white dark:bg-gray-800 rounded-2xl border shadow-sm p-8 space-y-4">
            <h2 class="text-lg font-semibold">{{ generated.message }}</h2>
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" class="gap-2" @click="copyCodes"><Copy class="w-4 h-4" /> Copy all</Button>
                <Button variant="outline" class="gap-2" @click="downloadCodes"><Download class="w-4 h-4" /> Download CSV</Button>
                <Button @click="router.push({ name: 'Coupons', query: { batch_id: generated.batch_id } })">View in list</Button>
            </div>
            <div class="grid max-h-96 grid-cols-2 gap-2 overflow-y-auto rounded-lg border p-4 font-mono text-sm md:grid-cols-4">
                <span v-for="code in generated.codes" :key="code">{{ code }}</span>
            </div>
        </div>

        <div v-else-if="isLoading" class="flex justify-center py-20">
            <Loader2 class="w-6 h-6 animate-spin text-primary" />
        </div>

        <div v-else class="bg-white dark:bg-gray-800 rounded-2xl border shadow-sm p-8">
            <form @submit.prevent="save" class="space-y-8">
                <ul v-if="errors.length" role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                    <li v-for="message in errors" :key="message">{{ message }}</li>
                </ul>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <template v-if="isBulk">
                        <div class="space-y-2">
                            <Label for="count">Number of codes (1 - 500)</Label>
                            <Input id="count" v-model="form.count" type="number" min="1" max="500" required />
                        </div>
                        <div class="space-y-2">
                            <Label for="prefix">Prefix <span class="font-normal text-gray-400">(optional)</span></Label>
                            <Input id="prefix" v-model="form.prefix" maxlength="12" placeholder="e.g. EID" class="uppercase" />
                        </div>
                    </template>
                    <div v-else class="space-y-2">
                        <Label for="code">Coupon Code</Label>
                        <Input id="code" v-model="form.code" required minlength="3" maxlength="40" pattern="[A-Za-z0-9\-]+"
                            placeholder="e.g. SUMMER50" class="font-mono uppercase" />
                        <p class="text-xs text-gray-500">Letters, numbers and dashes.</p>
                    </div>
                    <div class="space-y-2">
                        <Label for="title">Title</Label>
                        <Input id="title" v-model="form.title" required maxlength="255" placeholder="Internal name" />
                    </div>
                </div>

                <label class="flex items-center gap-3 text-sm font-medium">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-gray-300" />
                    Active
                </label>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 pt-4 border-t">
                    <div class="space-y-2">
                        <Label>Discount Type</Label>
                        <Select v-model="form.discount_type">
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="amount">Flat Amount (AED)</SelectItem>
                                <SelectItem value="percentage">Percentage (%)</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-2">
                        <Label for="discount_value">{{ form.discount_type === 'percentage' ? 'Discount (%)' : 'Discount (AED)' }}</Label>
                        <Input id="discount_value" v-model="form.discount_value" type="number" required min="0.01" step="0.01"
                            :max="form.discount_type === 'percentage' ? 100 : undefined" />
                        <p class="text-xs text-gray-500">Comes off the fare, even below the provider cost.</p>
                    </div>
                    <div v-if="form.discount_type === 'percentage'" class="space-y-2">
                        <Label for="max_discount_aed">Maximum Discount (AED) <span class="font-normal text-gray-400">(optional)</span></Label>
                        <Input id="max_discount_aed" v-model="form.max_discount_aed" type="number" min="0.01" step="0.01" placeholder="No cap" />
                    </div>
                    <div class="space-y-2">
                        <Label for="min_fare_aed">Minimum Fare (AED) <span class="font-normal text-gray-400">(optional)</span></Label>
                        <Input id="min_fare_aed" v-model="form.min_fare_aed" type="number" min="0" step="0.01" placeholder="No minimum" />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4 border-t">
                    <div class="space-y-2">
                        <Label for="starts_at">Valid From <span class="font-normal text-gray-400">(optional)</span></Label>
                        <Input id="starts_at" v-model="form.starts_at" type="date" />
                    </div>
                    <div class="space-y-2">
                        <Label for="expires_at">Expiry Date <span class="font-normal text-gray-400">(optional)</span></Label>
                        <Input id="expires_at" v-model="form.expires_at" type="date" :min="form.starts_at || undefined" />
                    </div>
                    <div class="space-y-2">
                        <Label for="usage_limit">{{ isBulk ? 'Uses per code' : 'Total uses' }} <span class="font-normal text-gray-400">(optional)</span></Label>
                        <Input id="usage_limit" v-model="form.usage_limit" type="number" min="1" step="1"
                            :placeholder="isBulk ? '1' : 'Unlimited'" />
                    </div>
                    <div class="space-y-2">
                        <Label for="per_user_limit">Uses per customer <span class="font-normal text-gray-400">(optional)</span></Label>
                        <Input id="per_user_limit" v-model="form.per_user_limit" type="number" min="1" step="1" placeholder="Unlimited" />
                    </div>
                    <label class="flex items-center gap-3 text-sm font-medium">
                        <input v-model="form.first_booking_only" type="checkbox" class="h-4 w-4 rounded border-gray-300" />
                        First booking only
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4 border-t">
                    <div class="space-y-2">
                        <Label>Airline <span class="font-normal text-gray-400">(optional)</span></Label>
                        <Popover v-model:open="airlineSearchOpen">
                            <PopoverTrigger as-child>
                                <Button type="button" variant="outline" role="combobox" :aria-expanded="airlineSearchOpen"
                                    class="w-full justify-between">
                                    {{ selectedAirlineName }}
                                    <ChevronsUpDown class="ml-2 h-4 w-4 shrink-0 opacity-50" />
                                </Button>
                            </PopoverTrigger>
                            <PopoverContent class="w-[400px] p-0">
                                <Command>
                                    <CommandInput placeholder="Search airline..." @input="searchAirlines" />
                                    <CommandEmpty>No airline found.</CommandEmpty>
                                    <CommandList>
                                        <CommandGroup>
                                            <CommandItem value="all-airlines" @select="selectAirline(null)">
                                                <Check :class="cn('mr-2 h-4 w-4', !form.airline_id ? 'opacity-100' : 'opacity-0')" />
                                                All Airlines
                                            </CommandItem>
                                            <CommandItem v-for="airline in airlines" :key="airline.id"
                                                :value="airline.name + ' ' + airline.iata_code" @select="selectAirline(airline.id)">
                                                <Check :class="cn('mr-2 h-4 w-4', Number(form.airline_id) === Number(airline.id) ? 'opacity-100' : 'opacity-0')" />
                                                {{ airline.name }} ({{ airline.iata_code }})
                                            </CommandItem>
                                        </CommandGroup>
                                    </CommandList>
                                </Command>
                            </PopoverContent>
                        </Popover>
                    </div>
                    <div class="space-y-2">
                        <Label>Reservation Type</Label>
                        <Select v-model="form.reservation_type">
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="type in reservationTypes" :key="type" :value="type">{{ type }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-2">
                        <Label for="travel_start_date">Travel From <span class="font-normal text-gray-400">(optional)</span></Label>
                        <Input id="travel_start_date" v-model="form.travel_start_date" type="date" />
                    </div>
                    <div class="space-y-2">
                        <Label for="travel_end_date">Travel Until <span class="font-normal text-gray-400">(optional)</span></Label>
                        <Input id="travel_end_date" v-model="form.travel_end_date" type="date" :min="form.travel_start_date || undefined" />
                    </div>
                </div>

                <PromotionTargetingFields v-model="form" subject="coupon" optional />

                <div class="flex justify-end gap-4 pt-8 border-t">
                    <Button type="button" variant="outline" @click="router.push({ name: 'Coupons' })">Cancel</Button>
                    <Button type="submit" :disabled="isSaving" class="min-w-[150px]">
                        <Loader2 v-if="isSaving" class="w-4 h-4 mr-2 animate-spin" />
                        {{ isBulk ? 'Generate Codes' : 'Save Coupon' }}
                    </Button>
                </div>
            </form>
        </div>
    </section>
</template>
