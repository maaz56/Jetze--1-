<template>
  <!-- Mobile Toggle Button -->
  <button
    type="button"
    @click="toggleSidebar"
    aria-label="Toggle navigation drawer"
    :class="[
      'fixed top-20 z-50 lg:hidden bg-white text-slate-700 shadow-md border border-slate-200 border-l-0 p-2 transition-all duration-300 hover:text-primary hover:bg-slate-50 focus:outline-none',
      isMobileOpen ? 'left-64 rounded-r' : 'left-0 rounded-r'
    ]"
  >
    <ChevronLeft v-if="isMobileOpen" class="w-5 h-5" />
    <ChevronRight v-else class="w-5 h-5" />
  </button>

  <!-- Mobile Backdrop Overlay -->
  <div
    v-if="isMobileOpen"
    @click="closeSidebar"
    class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs z-40 lg:hidden transition-opacity duration-300"
  ></div>

  <!-- Sidebar Aside Container -->
  <aside
    v-bind="attrs"
    :class="[
      'fixed lg:relative w-72 h-screen bg-primary border-r border-primary/20 shadow-sm flex flex-col transition-transform duration-300 ease-in-out z-40 select-none',
      isMobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
    ]"
  >
    <!-- Brand Header (aligned with the 64px top nav) -->
    <div class="h-16 px-4 border-b border-gray-100 bg-white flex items-center justify-between flex-shrink-0">
      <router-link :to="{ name: 'Dashboard' }" class="flex items-center min-w-0">
        <img src="/public/assets/logo.png" alt="Jetze" class="h-11 w-auto object-contain" />
      </router-link>

      <!-- Mobile Close Button -->
      <button
        type="button"
        @click="closeSidebar"
        class="lg:hidden p-1.5 rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors focus:outline-none"
        aria-label="Close sidebar"
      >
        <X class="w-5 h-5" />
      </button>
    </div>

    <!-- Quick Navigation Search -->
    <div class="px-3 pt-3 pb-2 flex-shrink-0">
      <div class="relative">
        <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-white/60 pointer-events-none" />
        <input
          v-model="searchQuery"
          type="text"
          placeholder="Quick jump / filter..."
          class="w-full pl-9 pr-8 py-2 text-sm bg-white/10 border border-white/20 rounded-lg text-white placeholder-white/60 focus:outline-none focus:bg-white/15 focus:border-white/50 transition-all"
        />
        <button
          v-if="searchQuery"
          type="button"
          @click="searchQuery = ''"
          class="absolute right-2.5 top-1/2 -translate-y-1/2 text-white/60 hover:text-white p-0.5 rounded focus:outline-none"
          aria-label="Clear filter"
        >
          <X class="w-3.5 h-3.5" />
        </button>
      </div>
    </div>

    <!-- Navigation Scrollable Area -->
    <nav class="flex-grow overflow-y-auto px-3 py-3 space-y-4 custom-sidebar-scroll">
      <!-- Main Core Links -->
      <div v-if="coreLinks.length > 0" class="space-y-1">
        <div class="px-3 pb-1 text-xs font-semibold uppercase tracking-wider text-white/60 flex items-center justify-between">
          <span>Main Menu</span>
          <span v-if="searchQuery" class="text-xs lowercase font-normal text-white/60">
            {{ coreLinks.length }} found
          </span>
        </div>

        <router-link
          v-for="link in coreLinks"
          :key="link.name"
          :to="link.to"
          class="group flex items-center justify-between px-3 py-2.5 text-sm rounded-lg transition-colors duration-200"
          :class="[
            isLinkActive(link)
              ? 'bg-white text-primary font-semibold shadow-sm'
              : 'text-white font-medium hover:bg-white/15'
          ]"
        >
          <div class="flex items-center gap-3 min-w-0">
            <component
              :is="link.icon"
              class="w-5 h-5 flex-shrink-0"
              :class="isLinkActive(link) ? 'text-primary' : 'text-white'"
            />
            <span class="truncate">{{ link.name }}</span>
          </div>

          <div class="flex items-center gap-1.5 ml-2 flex-shrink-0">
            <span
              v-if="link.badge > 0"
              class="min-w-5 px-1.5 py-0.5 text-xs font-bold text-center rounded-full leading-none"
              :class="link.badgeColor"
            >
              {{ link.badge }}
            </span>
          </div>
        </router-link>
      </div>

      <!-- Collapsible Modules / Sections (one open at a time) -->
      <div v-if="filteredMenuSections.length > 0" class="space-y-1 pt-3 border-t border-white/15">
        <div
          v-for="section in filteredMenuSections"
          :key="section.title"
          class="space-y-1"
        >
          <button
            type="button"
            @click="toggleSection(section.originalIndex)"
            class="group flex items-center justify-between w-full px-3 py-2.5 text-xs font-semibold uppercase tracking-wider text-white hover:bg-white/15 rounded-lg transition-colors focus:outline-none"
          >
            <span class="truncate">{{ section.title }}</span>

            <div class="flex items-center gap-2 ml-2 flex-shrink-0">
              <span
                v-if="sectionUnreadCount(section) > 0"
                class="min-w-5 px-1.5 py-0.5 text-xs font-bold text-center normal-case text-white bg-rose-500 rounded-full leading-none"
              >
                {{ sectionUnreadCount(section) }}
              </span>

              <ChevronDown
                class="w-4 h-4 text-white/80 transition-transform duration-200"
                :class="{ 'rotate-180': isSectionOpen(section) }"
              />
            </div>
          </button>

          <!-- Section sub-items -->
          <div
            v-show="isSectionOpen(section)"
            class="space-y-1 border-l border-white/25 ml-5 pl-2 py-1"
          >
            <router-link
              v-for="item in section.items"
              :key="item.name"
              :to="item.to"
              class="group flex items-center justify-between px-3 py-2 text-sm rounded-lg transition-colors duration-200"
              :class="[
                isItemActive(item)
                  ? 'bg-white text-primary font-semibold shadow-sm'
                  : 'text-white/90 font-medium hover:bg-white/15 hover:text-white'
              ]"
            >
              <div class="flex items-center gap-3 min-w-0">
                <component
                  :is="item.icon"
                  class="w-[18px] h-[18px] flex-shrink-0"
                  :class="isItemActive(item) ? 'text-primary' : 'text-white/90'"
                />
                <span class="truncate">{{ item.name }}</span>
              </div>

              <span
                v-if="item.notify && unreadCount(item.notify) > 0"
                class="ml-2 min-w-5 px-1.5 py-0.5 text-xs font-bold text-center text-white bg-rose-500 rounded-full leading-none flex-shrink-0"
              >
                {{ unreadCount(item.notify) }}
              </span>
            </router-link>
          </div>
        </div>
      </div>

      <!-- Search Empty State -->
      <div
        v-if="searchQuery && coreLinks.length === 0 && filteredMenuSections.length === 0"
        class="px-3 py-8 text-center text-sm text-white/70"
      >
        <p class="font-medium text-white">No navigation items found</p>
        <p class="mt-1 text-xs text-white/60">Try a different search keyword</p>
        <button
          type="button"
          @click="searchQuery = ''"
          class="mt-3 inline-flex items-center px-3 py-1.5 text-xs font-semibold text-primary bg-white hover:bg-white/90 rounded-lg transition"
        >
          Clear Filter
        </button>
      </div>
    </nav>

    <!-- Bottom Footer / User Activities -->
    <div class="p-3 border-t border-white/15 space-y-2 flex-shrink-0">
      <router-link
        v-if="authStore.hasPermission('view-activity-logs')"
        :to="{ name: 'ActivityLog' }"
        class="group flex items-center px-3 py-2.5 text-sm rounded-lg transition-colors duration-200"
        :class="[
          $route.name === 'ActivityLog'
            ? 'bg-white text-primary font-semibold shadow-sm'
            : 'text-white font-medium hover:bg-white/15'
        ]"
      >
        <Activity
          class="w-5 h-5 mr-3 flex-shrink-0"
          :class="$route.name === 'ActivityLog' ? 'text-primary' : 'text-white'"
        />
        <span class="truncate">User Activities</span>
      </router-link>

      <!-- System Status -->
      <div class="flex items-center justify-between px-3 pt-1 text-xs">
        <span class="font-medium text-white/70">Jetze Admin</span>
        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-100 bg-emerald-400/20 px-2 py-0.5 rounded-full border border-emerald-300/30">
          <span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span>
          Live
        </span>
      </div>

      <SocialLinks />
    </div>
  </aside>
</template>

<script setup>
import {
  Activity,
  Banknote,
  CalendarDays,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  Coins,
  DollarSign,
  GalleryHorizontal,
  Inbox,
  LandmarkIcon,
  LayoutDashboard,
  MailPlus,
  MessageSquare,
  Notebook,
  Plane,
  PlaneIcon,
  Search,
  Settings,
  Shield,
  TagIcon,
  TicketPercent,
  TrendingUp,
  Truck,
  UserPlus,
  Users,
  X,
} from "lucide-vue-next";
import { GearIcon } from "@radix-icons/vue";
import { computed, onBeforeUnmount, onMounted, ref, useAttrs, watch } from "vue";
import { useRoute } from "vue-router";
import { useStore } from "vuex";
import { ADMIN_NOTIFICATION_SECTIONS, notificationKind } from "@/lib/notificationKinds";
import SocialLinks from "../common/SocialLinks.vue";
import { useAuthStore } from "@/services/stores/auth";
import apiService from "@/services/store/apiService";
import { markTabOpened, refreshUnseenCounts, unseenCounts } from "@/services/adminUnseen";

const store = useStore();
const authStore = useAuthStore();
const route = useRoute();

defineOptions({
  inheritAttrs: false,
});
const attrs = useAttrs();

const menuSections = [
  {
    title: "CMS",
    items: [
      { name: "Popular Routes", to: { name: "PopularRoutes" }, icon: PlaneIcon, permission: "manage-cms" },
      { name: "Hot Deals", to: { name: "HotDeals" }, icon: PlaneIcon, permission: "manage-cms" },
      { name: "Top Airlines", to: { name: "TopAirlines" }, icon: Plane, permission: "manage-cms" },
      { name: "Airports", to: { name: "Airports" }, icon: PlaneIcon, permission: "manage-cms" },
      { name: "Blogs", to: { name: "Blogs" }, icon: UserPlus, permission: "manage-cms" },
      { name: "SEO Settings", to: { name: "SeoSettings" }, icon: Settings, permission: "manage-cms" },
      { name: "Reviews", to: { name: "AdminReviews" }, icon: MessageSquare, permission: "manage-cms" },
      { name: "Subcribers", to: { name: "Subcribers" }, icon: MailPlus, permission: "manage-cms" },
    ],
  },
  {
    title: "Finance",
    items: [
      {
        name: "Top up Requests",
        to: { name: "TopUpRequest" },
        icon: Coins,
        notify: "deposit_submitted",
        permission: "manage-finance",
      },
      {
        name: "Other Charges",
        to: { name: "OtherCharges" },
        icon: Truck,
        permission: "manage-finance",
      },
      {
        name: "Banks",
        to: { name: "Banks" },
        icon: Banknote,
        permission: "manage-settings",
      },
      {
        name: "Currencies",
        to: { name: "Currencies" },
        icon: DollarSign,
        permission: "manage-settings",
      },
      {
        name: "Admin Ledger",
        to: { name: "AdminLedger" },
        icon: Banknote,
        permission: "view-ledger",
      },
    ],
  },
  {
    title: "Marketing",
    items: [
      {
        name: "Banners",
        to: { name: "Banners" },
        icon: GalleryHorizontal,
        permission: "manage-marketing",
      },
    ],
  },
  {
    title: "Markups/Discounts",
    items: [
      {
        name: "Promotions",
        to: { name: "Promotions" },
        icon: TagIcon,
        permission: ["airlines_view"],
      },
      {
        name: "Coupons",
        to: { name: "Coupons" },
        icon: TicketPercent,
        adminOnly: true,
      },
      {
        name: "Segment Margins",
        to: { name: "SegmentMargins" },
        icon: LandmarkIcon,
        permission: ["airlines_view"],
      },
      {
        name: "Hotel Margins",
        to: { name: "HotelMargins" },
        icon: LandmarkIcon,
        permission: ["manage-bookings"],
      },
    ],
  },
  {
    title: "Office",
    items: [
      {
        name: "Staff",
        to: { name: "Staff" },
        icon: Users,
        permission: "manage-staff",
      },
      {
        name: "Roles",
        to: { name: "Roles" },
        icon: Shield,
        permission: "manage-roles",
      },
    ],
  },
  {
    title: "Customers",
    items: [
      {
        name: "Customers",
        to: { name: "Customers" },
        icon: Users,
        notify: "new_user",
        permission: "manage-customers",
      },
      {
        name: "Customer Settings",
        to: { name: "CustomerMargin" },
        icon: GearIcon,
        permission: "manage-settings",
      },
    ],
  },
];

// Interactive Quick Search State
const searchQuery = ref("");

// Mobile drawer controls
const isMobileOpen = ref(false);
function toggleSidebar() {
  if (window.innerWidth < 1024) {
    isMobileOpen.value = !isMobileOpen.value;
    if (isMobileOpen.value) {
      document.body.classList.add("overflow-hidden");
    } else {
      document.body.classList.remove("overflow-hidden");
    }
  }
}

function closeSidebar() {
  if (window.innerWidth < 1024) {
    isMobileOpen.value = false;
    document.body.classList.remove("overflow-hidden");
  }
}

function handleResize() {
  if (window.innerWidth > 1024) {
    isMobileOpen.value = false;
    document.body.classList.remove("overflow-hidden");
  }
}

// Pending Requests Count
const pendingRequestsCount = ref(0);

async function loadPendingRequestsCount() {
  if (!authStore.hasPermission("manage-bookings")) return;
  try {
    const res = await apiService.fetchBookingRequestCounts();
    pendingRequestsCount.value = res.data?.pending ?? 0;
  } catch (err) {
    // Non-blocking notification badge
  }
}

// Notifications Integration
const fetchedNotifications = computed(() => store.getters["notification/notifications"] || []);

// Sidebar numbers come from the server: rows nobody has opened that arrived
// since this menu item was last opened. Row "New" tags are separate and stay
// until each row is opened.
const KIND_TAB = {
  booking_created: "bookings",
  deposit_submitted: "deposits",
  new_user: "customers",
  booking_request_submitted: "requests",
  modify_request_submitted: "requests",
};

const unreadCount = (kind) => unseenCounts[KIND_TAB[kind]] || 0;
const requestInboxCount = computed(() => unseenCounts.requests);

const sectionUnreadCount = (section) =>
  (section?.items || []).reduce((sum, item) => sum + (item.notify ? unreadCount(item.notify) : 0), 0);


function markSectionNotificationsRead(routeName) {
  for (const [kind, routes] of Object.entries(ADMIN_NOTIFICATION_SECTIONS)) {
    if (!routes.includes(routeName)) continue;
    fetchedNotifications.value
      .filter((n) => !n.read_at && notificationKind(n) === kind)
      .forEach((n) => store.dispatch("notification/readNotification", { id: n.id }));
  }
}

// Accordion single-open state: Only one dropdown can be open at a time
const openSectionIndex = ref(null);

const toggleSection = (index) => {
  if (openSectionIndex.value === index) {
    // If currently open section is clicked, close it
    openSectionIndex.value = null;
  } else {
    // Otherwise open this section and close any previously open section
    openSectionIndex.value = index;
  }
};

function isSectionOpen(section) {
  if (searchQuery.value.trim()) return true;
  return openSectionIndex.value === section.originalIndex;
}

// Active Route Helpers
function isLinkActive(link) {
  if (link.activeRoutes && link.activeRoutes.length) {
    return link.activeRoutes.includes(route.name);
  }
  return route.name === link.to.name;
}

function isItemActive(item) {
  if (route.name === item.to.name) return true;
  const relatedRoutes = {
    TopUpRequest: ["TopUpRequest", "DepositDetails"],
    Staff: ["Staff", "NewStaff", "UpdateStaff"],
    Promotions: ["Promotions", "NewPromotion", "UpdatePromotion"],
    Coupons: ["Coupons", "NewCoupon", "UpdateCoupon", "GenerateCoupons"],
    SegmentMargins: ["SegmentMargins", "NewSegmentMargin", "UpdateSegmentMargin"],
    HotelMargins: ["HotelMargins", "NewHotelMargin", "EditHotelMargin"],
    Customers: ["Customers", "CustomerDetails", "UpdateCustomer"],
  };
  return relatedRoutes[item.to.name]?.includes(route.name) ?? false;
}

// Auto-expand active section on load or route change (single section open)
function autoExpandActiveSection() {
  const currentName = route.name;
  if (!currentName) return;

  for (let index = 0; index < menuSections.length; index++) {
    const section = menuSections[index];
    const hasActiveItem = section.items.some((item) => isItemActive(item));
    if (hasActiveItem) {
      openSectionIndex.value = index;
      break;
    }
  }
}

// Core Links definition with dynamic filter
const coreLinks = computed(() => {
  const links = [
    {
      name: "Dashboard",
      to: { name: "Dashboard" },
      icon: LayoutDashboard,
      visible: authStore.user?.role === "admin",
      activeRoutes: ["Dashboard"],
      badge: 0,
      badgeColor: "",
    },
    {
      name: "Bookings",
      to: { name: "AdminCustomerBookings" },
      icon: Notebook,
      visible: authStore.hasPermission("view-bookings"),
      activeRoutes: [
        "AdminCustomerBookings",
        "Bookings",
        "AdminHotelBookings",
        "AdminHotelBookingDetails",
        "CustomerBookingDetails",
        "BookingDetails",
      ],
      badge: unseenCounts.bookings,
      badgeColor: "bg-rose-500 text-white",
    },
    {
      name: "Travel Calendar",
      to: { name: "TravelCalendar" },
      icon: CalendarDays,
      visible: authStore.hasPermission("view-bookings"),
      activeRoutes: ["TravelCalendar"],
      badge: 0,
      badgeColor: "",
    },
    {
      name: "Insights",
      to: { name: "MarketingInsights" },
      icon: TrendingUp,
      visible: authStore.user?.role === "admin",
      activeRoutes: ["MarketingInsights"],
      badge: 0,
      badgeColor: "",
    },
    {
      name: "Request Inbox",
      to: { name: "BookingRequests" },
      icon: Inbox,
      visible: authStore.hasPermission("manage-bookings"),
      activeRoutes: ["BookingRequests", "VoidBookings"],
      badge: requestInboxCount.value,
      badgeColor: "bg-amber-500 text-white",
    },
  ];

  const query = searchQuery.value.trim().toLowerCase();
  return links.filter((link) => {
    if (!link.visible) return false;
    if (!query) return true;
    return link.name.toLowerCase().includes(query);
  });
});

// Menu Sections filtered by permissions and search query
const filteredMenuSections = computed(() => {
  const query = searchQuery.value.trim().toLowerCase();

  return menuSections
    .map((section, sectionIndex) => {
      const authorizedItems = section.items.filter(
        (item) =>
          (!item.adminOnly || authStore.user?.role === "admin") &&
          (!item.permission || authStore.hasPermission(item.permission))
      );

      if (!query) {
        return {
          ...section,
          originalIndex: sectionIndex,
          items: authorizedItems,
          matchesQuery: authorizedItems.length > 0,
        };
      }

      const titleMatches = section.title.toLowerCase().includes(query);
      const matchingItems = authorizedItems.filter((item) =>
        item.name.toLowerCase().includes(query)
      );

      return {
        ...section,
        originalIndex: sectionIndex,
        items: titleMatches ? authorizedItems : matchingItems,
        matchesQuery: titleMatches || matchingItems.length > 0,
      };
    })
    .filter((section) => section.matchesQuery && section.items.length > 0);
});

// Lifecycle Hooks & Route Watchers
onMounted(() => {
  window.addEventListener("resize", handleResize);
  loadPendingRequestsCount();
  autoExpandActiveSection();
});

onBeforeUnmount(() => {
  window.removeEventListener("resize", handleResize);
});

// Which menu item a page belongs to: opening it clears that item's number.
const TAB_ROUTES = {
  bookings: ["AdminCustomerBookings", "AdminCustomerBookingsLayout", "AdminBookingsDetails", "Bookings", "AdminHotelBookings", "AdminHotelBookingDetails", "CustomerBookingDetails", "BookingDetails"],
  requests: ["BookingRequests", "VoidBookings", "ModifyRequests"],
  deposits: ["TopUpRequest", "DepositDetails"],
  customers: ["Customers", "CustomerDetails", "UpdateCustomer"],
};

const currentTab = () =>
  Object.keys(TAB_ROUTES).find((tab) => TAB_ROUTES[tab].includes(route.name));

const refreshBadges = async () => {
  const tab = currentTab();
  if (tab) await markTabOpened(tab);
  await refreshUnseenCounts();
};

let unseenTimer = null;

onMounted(() => {
  refreshBadges();
  unseenTimer = window.setInterval(refreshBadges, 60000);
});

onBeforeUnmount(() => {
  window.clearInterval(unseenTimer);
});

watch(
  () => route.name,
  (name) => {
    refreshBadges();
    markSectionNotificationsRead(name);
    autoExpandActiveSection();
    if (window.innerWidth < 1024) {
      closeSidebar();
    }
  }
);
</script>

<style scoped>
/* Custom slim scrollbar */
.custom-sidebar-scroll {
  scrollbar-width: thin;
  scrollbar-color: rgba(255,255,255,0.3) transparent;
}

.custom-sidebar-scroll::-webkit-scrollbar {
  width: 4px;
}

.custom-sidebar-scroll::-webkit-scrollbar-track {
  background: transparent;
}

.custom-sidebar-scroll::-webkit-scrollbar-thumb {
  background-color: rgba(255,255,255,0.3);
  border-radius: 2px;
}
</style>
