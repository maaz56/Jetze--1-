<script setup>
import { ref, computed, onMounted } from "vue";
import { useRouter } from "vue-router";
import { ArrowLeft, Loader2, X } from "lucide-vue-next";
import Button from "@/components/ui/button/Button.vue";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import apiService from "@/services/store/apiService";

const props = defineProps({ id: { type: [String, Number], default: null } });
const router = useRouter();
const isEdit = computed(() => props.id !== null && props.id !== undefined);
const isSaving = ref(false);
const errorMessage = ref("");

const form = ref({
  title: "",
  margin_type: "percentage",
  margin_value: 0,
  amount_basis: "per_pax",
  country_codes: [],
  city_codes: [],
  star_ratings: [],
  booking_start_date: "",
  booking_end_date: "",
  stay_start_date: "",
  stay_end_date: "",
  priority: 0,
  is_active: true,
});

// Scope picker: search by name, store the TBO codes. Labels are kept only for display.
const labels = ref({});
const searchText = ref("");
const suggestions = ref([]);
let searchTimer = null;

const onSearch = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(async () => {
    if (searchText.value.trim().length < 2) {
      suggestions.value = [];
      return;
    }
    try {
      const { data } = await apiService.getHotelSuggestions({ q: searchText.value.trim(), types: "city,country" });
      suggestions.value = data.data || [];
    } catch {
      suggestions.value = [];
    }
  }, 300);
};

const addScope = (suggestion) => {
  const target = { city: "city_codes", country: "country_codes" }[suggestion.type];
  if (!target) return;
  const code = String(suggestion.value);
  if (!form.value[target].includes(code)) form.value[target].push(code);
  labels.value[`${target}:${code}`] = suggestion.label;
  searchText.value = "";
  suggestions.value = [];
};

// Manual entry works even when the hotel catalogue has not been synced.
const manualCodes = ref({ country_codes: "", city_codes: "" });
const addManualCodes = (field) => {
  const codes = manualCodes.value[field]
    .split(/[\s,;]+/)
    .map((code) => (field === "country_codes" ? code.toUpperCase() : code).trim())
    .filter(Boolean);
  for (const code of codes) {
    if (!form.value[field].includes(code)) form.value[field].push(code);
  }
  manualCodes.value[field] = "";
};

const removeScope = (field, value) => {
  form.value[field] = form.value[field].filter((item) => item !== value);
};

const toggleStar = (star) => {
  form.value.star_ratings = form.value.star_ratings.includes(star)
    ? form.value.star_ratings.filter((item) => item !== star)
    : [...form.value.star_ratings, star].sort();
};

const scopeFields = [
  { field: "country_codes", title: "Countries" },
  { field: "city_codes", title: "Cities" },
];

onMounted(async () => {
  if (!isEdit.value) return;
  try {
    const { data } = await apiService.getHotelMargin(props.id);
    const margin = data.data;
    form.value = {
      ...form.value,
      ...margin,
      margin_value: Number(margin.margin_value),
      amount_basis: margin.amount_basis || "per_pax",
      country_codes: margin.country_codes || [],
      city_codes: margin.city_codes || [],
      star_ratings: margin.star_ratings || [],
      booking_start_date: margin.booking_start_date?.slice(0, 10) || "",
      booking_end_date: margin.booking_end_date?.slice(0, 10) || "",
      stay_start_date: margin.stay_start_date?.slice(0, 10) || "",
      stay_end_date: margin.stay_end_date?.slice(0, 10) || "",
    };
  } catch (error) {
    errorMessage.value = error.response?.data?.message || "Unable to load this margin.";
  }
});

const save = async () => {
  isSaving.value = true;
  errorMessage.value = "";
  const payload = { ...form.value };
  for (const key of ["booking_start_date", "booking_end_date", "stay_start_date", "stay_end_date"]) {
    payload[key] = payload[key] || null;
  }
  try {
    await apiService.saveHotelMargin(payload, isEdit.value ? props.id : null);
    router.push({ name: "HotelMargins" });
  } catch (error) {
    const errors = error.response?.data?.errors;
    errorMessage.value = errors ? Object.values(errors).flat().join(" ") : error.response?.data?.message || "Unable to save this margin.";
  } finally {
    isSaving.value = false;
  }
};
</script>

<template>
  <section class="min-h-screen bg-gray-50/50 p-6 pb-20">
    <div class="mx-auto max-w-[1100px]">
      <div class="mb-8 flex items-center gap-4">
        <Button variant="outline" size="icon" @click="router.back()"><ArrowLeft class="h-4 w-4" /></Button>
        <div>
          <h1 class="text-3xl font-bold text-gray-900">{{ isEdit ? "Edit Hotel Margin" : "New Hotel Margin" }}</h1>
          <p class="text-gray-500">Leave every scope empty to make this the default rule for all hotels.</p>
        </div>
      </div>

      <div v-if="errorMessage" class="mb-4 rounded border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ errorMessage }}</div>

      <form class="space-y-6" @submit.prevent="save">
        <div class="space-y-6 rounded-xl border bg-white p-6 shadow-sm">
          <div class="space-y-2">
            <Label class="text-xs font-bold uppercase text-gray-500">Title</Label>
            <Input v-model="form.title" required placeholder="e.g. Dubai 5 star" class="h-10" />
          </div>
          <label class="flex items-center gap-3 text-sm font-medium">
            <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-gray-300" />
            Active rule
          </label>

          <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
            <div class="space-y-2">
              <Label class="text-xs font-bold uppercase text-gray-500">Margin type</Label>
              <select v-model="form.margin_type" class="h-10 w-full rounded-md border border-gray-300 px-3 text-sm">
                <option value="percentage">Percentage of cost</option>
                <option value="amount">Fixed amount (AED)</option>
              </select>
            </div>
            <div class="space-y-2">
              <Label class="text-xs font-bold uppercase text-gray-500">{{ form.margin_type === "percentage" ? "Percentage" : "Amount (AED)" }}</Label>
              <Input v-model="form.margin_value" type="number" step="0.01" min="0" required class="h-10" />
            </div>
            <div v-if="form.margin_type === 'amount'" class="space-y-2">
              <Label class="text-xs font-bold uppercase text-gray-500">Amount applies</Label>
              <select v-model="form.amount_basis" class="h-10 w-full rounded-md border border-gray-300 px-3 text-sm">
                <option value="per_pax">Per guest (each guest in each room)</option>
                <option value="per_pax_night">Per guest, per night</option>
                <option value="per_booking">Per booking</option>
                <option value="per_room">Per room</option>
                <option value="per_room_night">Per room, per night</option>
              </select>
            </div>
          </div>
        </div>

        <div class="space-y-5 rounded-xl border bg-white p-6 shadow-sm">
          <div>
            <h2 class="font-semibold text-gray-900">Scope</h2>
            <p class="text-xs text-gray-500">All filled scopes must match. City beats country, country beats star rating.</p>
          </div>

          <div class="relative space-y-2">
            <Label class="text-xs font-bold uppercase text-gray-500">Search a country or city</Label>
            <Input v-model="searchText" placeholder="Search by name..." class="h-10" @input="onSearch" />
            <ul v-if="suggestions.length" class="absolute z-10 mt-1 max-h-64 w-full overflow-auto rounded-md border bg-white shadow-lg">
              <li v-for="item in suggestions" :key="`${item.type}-${item.value}`" class="cursor-pointer px-3 py-2 text-sm hover:bg-gray-50" @click="addScope(item)">
                <span class="mr-2 rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-gray-600">{{ item.type }}</span>{{ item.label }}
              </li>
            </ul>
          </div>

          <div v-for="scope in scopeFields" :key="scope.field">
            <p class="text-xs font-bold uppercase text-gray-500">{{ scope.title }}</p>
            <div v-if="form[scope.field].length" class="mt-1 flex flex-wrap gap-1">
              <span v-for="code in form[scope.field]" :key="code" class="flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-1 text-[11px] text-emerald-700">
                {{ labels[`${scope.field}:${code}`] || code }}
                <X class="h-3 w-3 cursor-pointer hover:text-red-500" @click="removeScope(scope.field, code)" />
              </span>
            </div>
            <p v-else class="mt-1 text-xs italic text-gray-400">Any</p>
            <div class="mt-2 flex max-w-md gap-2">
              <Input
                v-model="manualCodes[scope.field]"
                :placeholder="scope.field === 'country_codes' ? 'Or type codes, e.g. AE, GB' : 'Or type TBO codes, comma separated'"
                class="h-9"
                @keydown.enter.prevent="addManualCodes(scope.field)"
              />
              <Button type="button" variant="outline" class="h-9" @click="addManualCodes(scope.field)">Add</Button>
            </div>
          </div>

          <div>
            <p class="text-xs font-bold uppercase text-gray-500">Star rating</p>
            <div class="mt-1 flex gap-2">
              <button v-for="star in [1, 2, 3, 4, 5]" :key="star" type="button" class="h-9 w-12 rounded-md border text-sm font-semibold" :class="form.star_ratings.includes(star) ? 'border-primary bg-primary text-white' : 'border-gray-300 bg-white text-gray-700'" @click="toggleStar(star)">
                {{ star }}★
              </button>
            </div>
            <p v-if="!form.star_ratings.length" class="mt-1 text-xs italic text-gray-400">Any</p>
          </div>
        </div>

        <div class="rounded-xl border bg-white p-6 shadow-sm">
          <h2 class="font-semibold text-gray-900">Validity and priority <span class="text-xs font-normal text-gray-500">(optional)</span></h2>
          <div class="mt-4 grid grid-cols-1 gap-6 md:grid-cols-5">
            <div class="space-y-2"><Label class="text-xs font-bold uppercase text-gray-500">Booked from</Label><Input v-model="form.booking_start_date" type="date" class="h-10" /></div>
            <div class="space-y-2"><Label class="text-xs font-bold uppercase text-gray-500">Booked until</Label><Input v-model="form.booking_end_date" type="date" class="h-10" /></div>
            <div class="space-y-2"><Label class="text-xs font-bold uppercase text-gray-500">Check-in from</Label><Input v-model="form.stay_start_date" type="date" class="h-10" /></div>
            <div class="space-y-2"><Label class="text-xs font-bold uppercase text-gray-500">Check-in until</Label><Input v-model="form.stay_end_date" type="date" class="h-10" /></div>
            <div class="space-y-2"><Label class="text-xs font-bold uppercase text-gray-500">Priority</Label><Input v-model="form.priority" type="number" class="h-10" /></div>
          </div>
        </div>

        <div class="flex justify-center gap-4 pt-6">
          <Button type="button" variant="outline" class="h-10 w-32" @click="router.back()">Cancel</Button>
          <Button type="submit" class="h-10 w-32 bg-slate-900" :disabled="isSaving">
            <Loader2 v-if="isSaving" class="mr-2 h-4 w-4 animate-spin" />
            Save Margin
          </Button>
        </div>
      </form>
    </div>
  </section>
</template>
