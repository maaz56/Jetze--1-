<script setup>
import { ref, onMounted } from "vue";
import { useRouter } from "vue-router";
import { Landmark, Plus, Loader2, Pencil, Trash2 } from "lucide-vue-next";
import Button from "@/components/ui/button/Button.vue";
import apiService from "@/services/store/apiService";

const router = useRouter();
const margins = ref([]);
const isLoading = ref(true);
const errorMessage = ref("");

const load = async () => {
  isLoading.value = true;
  errorMessage.value = "";
  try {
    const { data } = await apiService.getHotelMargins();
    margins.value = data.data || [];
  } catch (error) {
    errorMessage.value = error.response?.data?.message || "Unable to load hotel margins.";
  } finally {
    isLoading.value = false;
  }
};

const remove = async (margin) => {
  if (!window.confirm(`Delete "${margin.title}"? Past bookings keep the margin they were sold with.`)) return;
  try {
    await apiService.deleteHotelMargin(margin.id);
    await load();
  } catch (error) {
    errorMessage.value = error.response?.data?.message || "Unable to delete this margin.";
  }
};

const valueLabel = (margin) => {
  if (margin.margin_type === "percentage") return `${Number(margin.margin_value)}%`;
  const basis = String(margin.amount_basis || "per_booking").replace(/_/g, " ");
  return `AED ${Number(margin.margin_value)} ${basis}`;
};

const scopeChips = (margin) => {
  const chips = [];
  if (margin.hotel_codes?.length) chips.push(`Hotels: ${margin.hotel_codes.join(", ")}`);
  if (margin.city_codes?.length) chips.push(`Cities: ${margin.city_codes.join(", ")}`);
  if (margin.country_codes?.length) chips.push(`Countries: ${margin.country_codes.join(", ")}`);
  if (margin.star_ratings?.length) chips.push(`Stars: ${margin.star_ratings.join(", ")}`);
  return chips;
};

onMounted(load);
</script>

<template>
  <section class="flex min-h-screen flex-col p-6">
    <div class="mb-8 flex items-center justify-between">
      <div class="flex items-center gap-3">
        <div class="rounded-xl bg-primary/10 p-3"><Landmark class="h-6 w-6 text-primary" /></div>
        <div>
          <h1 class="text-3xl font-bold text-gray-900">Hotel Margins</h1>
          <p class="text-gray-500">The most specific matching rule is applied to each hotel room. Rules do not stack.</p>
        </div>
      </div>
      <Button class="gap-2" @click="router.push({ name: 'NewHotelMargin' })"><Plus class="h-4 w-4" />Add Margin</Button>
    </div>

    <div v-if="errorMessage" class="mb-4 rounded border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ errorMessage }}</div>

    <div class="overflow-hidden rounded-xl border bg-white shadow-sm">
      <table class="w-full text-left text-sm">
        <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-600">
          <tr>
            <th class="px-6 py-4">Title</th>
            <th class="px-6 py-4">Scope</th>
            <th class="px-6 py-4">Margin</th>
            <th class="px-6 py-4">Priority</th>
            <th class="px-6 py-4 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200">
          <tr v-if="isLoading">
            <td colspan="5" class="px-6 py-12 text-center text-gray-500"><Loader2 class="mr-2 inline h-5 w-5 animate-spin" />Loading hotel margins...</td>
          </tr>
          <tr v-else-if="!margins.length">
            <td colspan="5" class="px-6 py-12 text-center text-gray-500">No hotel margins yet. Hotels are currently sold at cost.</td>
          </tr>
          <tr v-for="margin in margins" v-else :key="margin.id" class="hover:bg-gray-50">
            <td class="px-6 py-4 font-medium text-gray-900">
              <div>{{ margin.title }}</div>
              <div class="text-xs font-normal" :class="margin.is_active ? 'text-emerald-600' : 'text-gray-400'">{{ margin.is_active ? "Active" : "Inactive" }}</div>
            </td>
            <td class="px-6 py-4">
              <div v-if="scopeChips(margin).length" class="flex flex-wrap gap-1">
                <span v-for="chip in scopeChips(margin)" :key="chip" class="rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-medium text-emerald-700">{{ chip }}</span>
              </div>
              <span v-else class="text-xs italic text-gray-400">ALL HOTELS (default)</span>
            </td>
            <td class="px-6 py-4 font-semibold">{{ valueLabel(margin) }}</td>
            <td class="px-6 py-4">{{ margin.priority }}</td>
            <td class="px-6 py-4 text-right">
              <Button variant="ghost" size="icon" @click="router.push({ name: 'EditHotelMargin', params: { id: margin.id } })"><Pencil class="h-4 w-4" /></Button>
              <Button variant="ghost" size="icon" class="text-red-600" @click="remove(margin)"><Trash2 class="h-4 w-4" /></Button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
