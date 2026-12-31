<script setup>
import { onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { toast } from "vue3-toastify";
import { Check, Copy, Layers, Pencil, Plus, TicketPercent, Trash2, X } from "lucide-vue-next";
import Button from "@/components/ui/button/Button.vue";
import { Input } from "@/components/ui/input";
import Switch from "@/components/ui/switch/Switch.vue";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import apiService from "@/services/store/apiService";

const route = useRoute();
const router = useRouter();

const coupons = ref([]);
const isLoading = ref(true);
const search = ref("");
const page = ref(1);
const lastPage = ref(1);
const total = ref(0);
const couponToDelete = ref(null);
const copiedCode = ref(null);
const savingStatusId = ref(null);
let copiedTimer = null;
let searchTimer = null;

async function fetchCoupons() {
    isLoading.value = true;
    try {
        const { data } = await apiService.getCoupons({
            page: page.value,
            search: search.value.trim() || undefined,
            batch_id: route.query.batch_id || undefined,
        });
        coupons.value = data.data;
        lastPage.value = data.last_page;
        total.value = data.total;
    } catch (error) {
        toast.error(error.response?.data?.message || "Could not load coupons.");
    } finally {
        isLoading.value = false;
    }
}

function goToPage(next) {
    page.value = next;
    fetchCoupons();
}

async function confirmDelete() {
    try {
        await apiService.deleteCoupon(couponToDelete.value.id);
        toast.success("Coupon deleted.");
        fetchCoupons();
    } catch (error) {
        toast.error(error.response?.data?.message || "Could not delete coupon.");
    } finally {
        couponToDelete.value = null;
    }
}

async function toggleActive(coupon, isActive) {
    savingStatusId.value = coupon.id;
    try {
        const { data } = await apiService.setCouponStatus(coupon.id, isActive);
        coupon.is_active = data.coupon.is_active;
        toast.success(data.message);
    } catch (error) {
        toast.error(error.response?.data?.message || "Could not change the status.");
    } finally {
        savingStatusId.value = null;
    }
}

async function copyCode(code) {
    try {
        await navigator.clipboard.writeText(code);
        copiedCode.value = code;
        clearTimeout(copiedTimer);
        copiedTimer = setTimeout(() => (copiedCode.value = null), 1500);
        toast.success(`${code} copied.`);
    } catch (error) {
        toast.error("Could not copy the code.");
    }
}

function localToday() {
    const now = new Date();
    return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}

function status(coupon) {
    const today = localToday();

    if (!coupon.is_active) return { label: "Inactive", class: "bg-gray-100 text-gray-600" };
    if (coupon.expires_at && coupon.expires_at < today) return { label: "Expired", class: "bg-red-100 text-red-700" };
    if (coupon.usage_limit !== null && coupon.used_count >= coupon.usage_limit) {
        return { label: "Used up", class: "bg-amber-100 text-amber-700" };
    }
    if (coupon.starts_at && coupon.starts_at > today) return { label: "Scheduled", class: "bg-blue-100 text-blue-700" };

    return { label: "Active", class: "bg-emerald-100 text-emerald-700" };
}

function discountLabel(coupon) {
    if (coupon.discount_type === "amount") return `AED ${coupon.discount_value}`;

    const cap = coupon.max_discount_aed ? ` (max AED ${coupon.max_discount_aed})` : "";
    return `${Number(coupon.discount_value)}%${cap}`;
}

function routeList(coupon, end) {
    const codes = [...(coupon[`${end}_airports`] || []), ...(coupon[`${end}_countries`] || [])];

    return codes.length ? codes.join(", ") : "Any";
}

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => goToPage(1), 300);
});

watch(() => route.query.batch_id, () => goToPage(1));

onMounted(fetchCoupons);
</script>

<template>
    <section class="min-h-screen flex flex-col p-6">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <div class="flex items-center gap-3">
                <div class="p-3 bg-primary/10 rounded-xl">
                    <TicketPercent class="w-6 h-6 text-primary" />
                </div>
                <div>
                    <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Coupons</h1>
                    <p class="text-gray-500 dark:text-gray-400">Discount codes customers enter at flight checkout</p>
                </div>
            </div>
            <div class="flex gap-2">
                <Button variant="outline" @click="router.push({ name: 'GenerateCoupons' })" class="gap-2">
                    <Layers class="w-4 h-4" />
                    Bulk Generate
                </Button>
                <Button @click="router.push({ name: 'NewCoupon' })" class="gap-2">
                    <Plus class="w-4 h-4" />
                    Add Coupon
                </Button>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 mb-4">
            <Input v-model="search" placeholder="Search by code or title..." class="max-w-sm" />
            <Button v-if="route.query.batch_id" variant="outline" class="gap-2" @click="router.push({ name: 'Coupons' })">
                Showing one batch
                <X class="w-4 h-4" />
            </Button>
            <span class="ml-auto text-sm text-gray-500">{{ total }} coupon(s)</span>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-600 dark:text-gray-300 uppercase text-xs font-semibold">
                        <tr>
                            <th class="px-6 py-4">Code</th>
                            <th class="px-6 py-4">Discount</th>
                            <th class="px-6 py-4">Airline</th>
                            <th class="px-6 py-4">Route / Sector</th>
                            <th class="px-6 py-4">Validity</th>
                            <th class="px-6 py-4">Used</th>
                            <th class="px-6 py-4">Status</th>
                            <th class="px-6 py-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        <tr v-for="coupon in coupons" :key="coupon.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono font-semibold text-gray-900 dark:text-white">{{ coupon.code }}</span>
                                    <button type="button" title="Copy code" :aria-label="`Copy ${coupon.code}`"
                                        class="rounded p-1 text-gray-400 hover:bg-primary/10 hover:text-primary"
                                        @click="copyCode(coupon.code)">
                                        <Check v-if="copiedCode === coupon.code" class="w-3.5 h-3.5 text-emerald-600" />
                                        <Copy v-else class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                                <div class="text-xs text-gray-500">{{ coupon.title }}</div>
                            </td>
                            <td class="px-6 py-4 font-semibold">{{ discountLabel(coupon) }}</td>
                            <td class="px-6 py-4">
                                <span v-if="coupon.airline">{{ coupon.airline.name }} ({{ coupon.airline.iata_code }})</span>
                                <span v-else class="text-gray-500 italic">All Airlines</span>
                            </td>
                            <td class="px-6 py-4 text-xs">
                                <div v-if="coupon.promotion_type === 'all'" class="text-gray-500 italic">All Sectors</div>
                                <template v-else>
                                    <div class="font-semibold capitalize">{{ coupon.promotion_type }} wise</div>
                                    <div>From: {{ routeList(coupon, 'departure') }}</div>
                                    <div>To: {{ routeList(coupon, 'arrival') }}</div>
                                </template>
                            </td>
                            <td class="px-6 py-4 text-xs text-gray-500">
                                <div>From: {{ coupon.starts_at || 'Now' }}</div>
                                <div>Until: {{ coupon.expires_at || 'No expiry' }}</div>
                            </td>
                            <td class="px-6 py-4">{{ coupon.used_count }} / {{ coupon.usage_limit ?? '∞' }}</td>
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <Switch :checked="coupon.is_active" :disabled="savingStatusId === coupon.id"
                                        :aria-label="`${coupon.code} active`"
                                        @update:checked="(value) => toggleActive(coupon, value)" />
                                    <span :class="['rounded-full px-2.5 py-1 text-xs font-medium', status(coupon).class]">
                                        {{ status(coupon).label }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div class="flex justify-end gap-2">
                                    <Button variant="ghost" size="icon" :aria-label="`Edit ${coupon.code}`"
                                        @click="router.push({ name: 'UpdateCoupon', params: { id: coupon.id } })"
                                        class="text-gray-500 hover:text-primary">
                                        <Pencil class="w-4 h-4" />
                                    </Button>
                                    <Button variant="ghost" size="icon" :aria-label="`Delete ${coupon.code}`"
                                        @click="couponToDelete = coupon" class="text-gray-500 hover:text-red-500">
                                        <Trash2 class="w-4 h-4" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!coupons.length">
                            <td colspan="8" class="px-6 py-12 text-center text-gray-500">
                                {{ isLoading ? 'Loading coupons...' : 'No coupons found.' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="lastPage > 1" class="flex items-center justify-end gap-3 mt-4 text-sm">
            <Button variant="outline" :disabled="page <= 1 || isLoading" @click="goToPage(page - 1)">Previous</Button>
            <span>Page {{ page }} of {{ lastPage }}</span>
            <Button variant="outline" :disabled="page >= lastPage || isLoading" @click="goToPage(page + 1)">Next</Button>
        </div>

        <Dialog :open="!!couponToDelete" @update:open="(open) => { if (!open) couponToDelete = null }">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Delete Coupon</DialogTitle>
                    <DialogDescription>
                        Delete {{ couponToDelete?.code }}? This cannot be undone. A coupon that has been used can only be
                        deactivated.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="couponToDelete = null">Cancel</Button>
                    <Button variant="destructive" @click="confirmDelete">Delete</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </section>
</template>
