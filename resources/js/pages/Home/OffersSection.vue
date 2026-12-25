<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { RouterLink } from 'vue-router';
import { ChevronLeft, ChevronRight, ArrowUpRight, Plane, BedDouble, Palmtree } from 'lucide-vue-next';
import { usePopularRoutes } from '@/components/popular-routes/usePopularRoutes';
import { formatAmount } from '@/lib/utils';

const categories = ['All Offers', 'Flights', 'Hotels', 'Holidays'];
const activeTab = ref('All Offers');
const currentPage = ref(0);
const itemsPerPage = 5;
let autoplayTimer = null;

// Dynamic Popular Routes integration
const { routes, isLoading: routesLoading } = usePopularRoutes();

// Curated Hotel and Holiday Offers
const nonFlightOffers = ref([
    {
        id: 'hotel-1',
        category: 'HOTELS',
        title: 'Instant savings: Up to 25% OFF* on hotels',
        description: 'Grab this great value deal on your next luxury stay.',
        image: 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=500&h=500&fit=crop',
        link: '/hotel/search',
    },
    {
        id: 'hotel-2',
        category: 'HOTELS',
        title: 'LUXURY RESORT ESCAPES: FLAT 20% OFF',
        description: 'Enjoy complimentary breakfast & spa credits on top stays.',
        image: 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=500&h=500&fit=crop',
        link: '/hotel/search',
    },
    {
        id: 'holiday-1',
        category: 'HOLIDAYS',
        title: 'Baku & Istanbul 7-Day All-Inclusive Vacation',
        description: 'Guided tours, 4-star boutique hotels, and seamless transfers.',
        image: 'https://images.unsplash.com/photo-1524231757912-21f4fe3a7200?w=500&h=500&fit=crop',
        link: '/holidays',
    },
    {
        id: 'holiday-2',
        category: 'HOLIDAYS',
        title: 'Dubai Desert Safari & Luxury City Tour',
        description: 'Experience 5-day curated getaway package with private guide.',
        image: 'https://images.unsplash.com/photo-1512453979798-5ea266f8880c?w=500&h=500&fit=crop',
        link: '/holidays',
    },
    {
        id: 'hotel-3',
        category: 'HOTELS',
        title: 'Beachfront Villa Discounts Up to 30%',
        description: 'Unwind at luxury beachfront properties worldwide.',
        image: 'https://images.unsplash.com/photo-1540555700478-4be289fbecef?w=500&h=500&fit=crop',
        link: '/hotel/search',
    },
    {
        id: 'hotel-4',
        category: 'HOTELS',
        title: 'City Center Boutique Hotels Special',
        description: 'Stay right in the center with exclusive member pricing.',
        image: 'https://images.unsplash.com/photo-1564501049412-61c2a3083791?w=500&h=500&fit=crop',
        link: '/hotel/search',
    },
]);

// Fallback Flight Offers if routes not yet loaded
const fallbackFlightOffers = [
    {
        id: 'fallback-fl-1',
        category: 'FLIGHTS',
        title: 'Savings Alert: Special International Fares',
        description: 'Book international flights with Jetze and enjoy exclusive discounts.',
        image: 'https://images.unsplash.com/photo-1436491865332-7a61a109cc05?w=500&h=500&fit=crop',
        link: '/flight/search',
    },
    {
        id: 'fallback-fl-2',
        category: 'FLIGHTS',
        title: 'Domestic Flight Offers: Save Big Today',
        description: 'Lowest guaranteed fares on domestic and regional routes.',
        image: 'https://images.unsplash.com/photo-1530789253388-582c481c54b0?w=500&h=500&fit=crop',
        link: '/flight/search',
    },
];

// Map dynamic popular routes into Flight Offers
const popularRouteFlightOffers = computed(() => {
    if (!routes.value || routes.value.length === 0) {
        return fallbackFlightOffers;
    }

    return routes.value.map((r, index) => {
        const origin = r.from?.city || r.from?.iata || 'Origin';
        const dest = r.destination_name || r.to?.city || r.to?.iata || 'Destination';
        const journey = (r.journey_type || '').toLowerCase() === 'round' ? 'Round trip' : 'One way';
        const travelClass = r.travel_class ? (r.travel_class.charAt(0).toUpperCase() + r.travel_class.slice(1)) : 'Economy';
        const airlineName = r.airline?.name ? ` · ${r.airline.name}` : '';

        let desc = '';
        if (r.price && Number(r.price.amount) > 0) {
            desc = `Starting from ${formatAmount(r.price.amount, r.price.currency)} · ${journey} (${travelClass})${airlineName}`;
        } else {
            desc = `Check live fares · ${journey} (${travelClass})${airlineName}`;
        }

        const queryParams = new URLSearchParams({
            airline: 'AT',
            origin: r.search?.origin || r.from?.iata || '',
            destination: r.search?.destination || r.to?.iata || '',
            departure_date: r.search?.departure_date || '',
            return_date: r.search?.return_date || '',
            flightType: r.search?.flight_type || ((r.journey_type || '').toLowerCase() === 'round' ? 'return' : 'one-way'),
            cabin_class: r.search?.cabin_class || 'Y',
            adults: '1',
            children: '0',
            infants: '0',
        }).toString();

        return {
            id: `route-${r.id}`,
            category: 'FLIGHTS',
            title: `${origin} to ${dest} (${r.from?.iata || ''} ✈ ${r.to?.iata || ''})`,
            description: desc,
            image: r.image?.url || 'https://images.unsplash.com/photo-1436491865332-7a61a109cc05?w=500&h=500&fit=crop',
            link: `/flight/search?${queryParams}`,
            routeLink: r.slug ? `/flights/${r.slug}` : `/popular-routes/${r.id}`,
            price: r.price && Number(r.price.amount) > 0 ? r.price : null,
            isPopularRoute: true,
            airlineName: r.airline?.name,
        };
    });
});

// All Offers: Combines popular flight routes with hotel and holiday offers
const allOffersCombined = computed(() => {
    const flightOffers = popularRouteFlightOffers.value;
    const others = nonFlightOffers.value;

    const merged = [];
    const maxLen = Math.max(flightOffers.length, others.length);

    // Interleave flights and other offers for a balanced presentation
    for (let i = 0; i < maxLen; i++) {
        if (i < flightOffers.length) {
            merged.push(flightOffers[i]);
        }
        if (i < others.length) {
            merged.push(others[i]);
        }
    }

    return merged;
});

const filteredOffers = computed(() => {
    if (activeTab.value === 'All Offers') {
        return allOffersCombined.value;
    }
    if (activeTab.value === 'Flights') {
        return popularRouteFlightOffers.value;
    }
    return nonFlightOffers.value.filter(
        offer => offer.category.toLowerCase() === activeTab.value.toLowerCase()
    );
});

const totalPages = computed(() => {
    return Math.ceil(filteredOffers.value.length / itemsPerPage);
});

const visibleOffers = computed(() => {
    const start = currentPage.value * itemsPerPage;
    return filteredOffers.value.slice(start, start + itemsPerPage);
});

const categoryIcons = { FLIGHTS: Plane, HOTELS: BedDouble, HOLIDAYS: Palmtree };

// Desktop mosaic is 4 columns x 2 rows. Spans depend on how many offers the
// page holds, so a short page still fills the grid without gaps.
const tileSpans = {
    1: ['lg:col-span-4 lg:row-span-2'],
    2: ['lg:col-span-2 lg:row-span-2', 'lg:col-span-2 lg:row-span-2'],
    3: ['lg:col-span-2 lg:row-span-2', 'lg:col-span-2', 'lg:col-span-2'],
    4: ['lg:col-span-2 lg:row-span-2', '', '', 'lg:col-span-2'],
    5: ['lg:col-span-2 lg:row-span-2', '', '', '', ''],
};

const tileSpan = (index) => tileSpans[visibleOffers.value.length]?.[index] ?? '';

const selectTab = (cat) => {
    activeTab.value = cat;
    currentPage.value = 0;
    resetAutoplay();
};

const nextSlide = () => {
    if (totalPages.value <= 1) return;
    currentPage.value = (currentPage.value + 1) % totalPages.value;
};

const prevSlide = () => {
    if (totalPages.value <= 1) return;
    currentPage.value = (currentPage.value - 1 + totalPages.value) % totalPages.value;
};

const goToPage = (index) => {
    currentPage.value = index;
    resetAutoplay();
};

const startAutoplay = () => {
    stopAutoplay();
    if (totalPages.value > 1) {
        autoplayTimer = setInterval(() => {
            nextSlide();
        }, 6000);
    }
};

const stopAutoplay = () => {
    if (autoplayTimer) {
        clearInterval(autoplayTimer);
        autoplayTimer = null;
    }
};

const resetAutoplay = () => {
    stopAutoplay();
    startAutoplay();
};

let touchStartX = 0;
let touchStartY = 0;

const handleTouchStart = (e) => {
    if (e.touches && e.touches.length === 1) {
        touchStartX = e.touches[0].clientX;
        touchStartY = e.touches[0].clientY;
    }
};

const handleTouchEnd = (e) => {
    if (!e.changedTouches || !e.changedTouches.length) return;
    const touchEndX = e.changedTouches[0].clientX;
    const touchEndY = e.changedTouches[0].clientY;
    const diffX = touchEndX - touchStartX;
    const diffY = touchEndY - touchStartY;
    
    // Only trigger horizontal swipe if horizontal movement is dominant and > 40px
    if (Math.abs(diffX) > Math.abs(diffY) && Math.abs(diffX) > 40) {
        if (diffX < 0) {
            nextSlide();
        } else {
            prevSlide();
        }
    }
};

onMounted(() => {
    startAutoplay();
});

onUnmounted(() => {
    stopAutoplay();
});
</script>

<template>
    <section class="site-width py-4 sm:py-6">
        <div
            @mouseenter="stopAutoplay"
            @mouseleave="startAutoplay"
            @touchstart="handleTouchStart"
            @touchend="handleTouchEnd"
        >
            <!-- Heading on the left, category filter on the right -->
            <div class="mb-4 flex flex-col gap-3 sm:mb-6 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h2 class="text-2xl font-extrabold tracking-tight text-gray-900 sm:text-4xl">
                        Jetze Offers
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 sm:text-base">Curated travel discounts & limited-time deals</p>
                </div>

                <div class="no-scrollbar flex max-w-full items-center gap-1 self-start overflow-x-auto rounded-full border border-gray-200 bg-white p-1 shadow-xs lg:self-auto">
                    <button
                        v-for="cat in categories"
                        :key="cat"
                        type="button"
                        :aria-pressed="activeTab === cat"
                        @click="selectTab(cat)"
                        :class="[
                            'shrink-0 cursor-pointer whitespace-nowrap rounded-full px-3.5 py-1.5 text-sm font-bold transition-colors sm:px-5 sm:py-2',
                            activeTab === cat ? 'bg-primary text-white' : 'text-gray-600 hover:bg-slate-100'
                        ]"
                    >
                        {{ cat }}
                    </button>
                </div>
            </div>

            <!-- Image mosaic: one spotlight offer plus smaller tiles -->
            <Transition name="fade" mode="out-in">
                <div
                    :key="`${activeTab}-${currentPage}`"
                    class="grid auto-rows-[210px] grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4 lg:grid-rows-[repeat(2,230px)]"
                >
                    <article
                        v-for="(offer, index) in visibleOffers"
                        :key="offer.id"
                        :class="[
                            'group relative isolate overflow-hidden rounded-2xl bg-slate-800 shadow-sm transition-shadow hover:shadow-xl',
                            index === 0 ? 'sm:col-span-2' : '',
                            tileSpan(index)
                        ]"
                    >
                        <img
                            :src="offer.image"
                            alt=""
                            loading="lazy"
                            class="absolute inset-0 -z-10 h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
                        />
                        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-slate-950/90 via-slate-950/45 to-slate-950/10"></div>

                        <!-- Makes the whole tile bookable -->
                        <RouterLink :to="offer.routeLink || offer.link" :aria-label="`Book now: ${offer.title}`" class="absolute inset-0 z-10 rounded-2xl"></RouterLink>

                        <div class="flex h-full flex-col justify-between p-4" :class="index === 0 ? 'lg:p-7' : ''">
                            <div class="flex items-start justify-between gap-2">
                                <span class="flex items-center gap-1.5 rounded-full bg-white/95 px-2.5 py-1 text-xs font-extrabold uppercase tracking-wider text-slate-800">
                                    <component :is="categoryIcons[offer.category]" class="h-3.5 w-3.5 text-primary" />
                                    {{ offer.category }}
                                </span>
                                <span
                                    v-if="offer.price"
                                    class="truncate rounded-full bg-amber-300 px-2.5 py-1 text-xs font-extrabold text-slate-900"
                                >
                                    from {{ formatAmount(offer.price.amount, offer.price.currency) }}
                                </span>
                            </div>

                            <div class="text-white">
                                <h3
                                    class="line-clamp-2 font-extrabold leading-snug"
                                    :class="index === 0 ? 'text-xl lg:text-4xl' : 'text-lg'"
                                >
                                    {{ offer.title }}
                                </h3>
                                <p
                                    class="mt-1 text-white/80"
                                    :class="index === 0 ? 'line-clamp-2 text-sm lg:text-base' : 'line-clamp-1 text-sm'"
                                >
                                    {{ offer.description }}
                                </p>

                                <div class="mt-3 flex items-center justify-between gap-2">
                                    <RouterLink
                                        v-if="offer.routeLink"
                                        :to="offer.routeLink"
                                        class="relative z-20 text-xs font-semibold text-white/80 underline underline-offset-4 hover:text-white"
                                    >
                                        Route Guide
                                    </RouterLink>
                                    <span v-else class="text-xs font-semibold uppercase tracking-wider text-white/60">T&C's apply</span>

                                    <span
                                        aria-hidden="true"
                                        class="flex h-9 shrink-0 items-center gap-1.5 rounded-full bg-white px-3 text-xs font-extrabold uppercase tracking-wider text-primary transition-colors group-hover:bg-primary group-hover:text-white"
                                    >
                                        <span :class="index === 0 ? '' : 'hidden xl:inline'">Book now</span>
                                        <ArrowUpRight class="h-4 w-4" />
                                    </span>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>
            </Transition>

            <!-- Pager: progress segments and arrows -->
            <div v-if="totalPages > 1" class="mt-4 flex items-center justify-between gap-4 sm:mt-5">
                <div class="flex flex-1 items-center gap-1.5">
                    <button
                        v-for="pageIndex in totalPages"
                        :key="pageIndex"
                        type="button"
                        :aria-label="`Go to page ${pageIndex}`"
                        @click="goToPage(pageIndex - 1)"
                        class="max-w-[56px] flex-1 cursor-pointer py-2"
                    >
                        <span
                            class="block h-1 rounded-full transition-colors"
                            :class="currentPage === pageIndex - 1 ? 'bg-primary' : 'bg-gray-300'"
                        ></span>
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        aria-label="Previous offers"
                        @click="prevSlide"
                        class="flex h-10 w-10 cursor-pointer items-center justify-center rounded-full border border-gray-200 bg-white text-gray-700 transition-colors hover:border-primary hover:bg-primary hover:text-white"
                    >
                        <ChevronLeft class="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        aria-label="Next offers"
                        @click="nextSlide"
                        class="flex h-10 w-10 cursor-pointer items-center justify-center rounded-full border border-gray-200 bg-white text-gray-700 transition-colors hover:border-primary hover:bg-primary hover:text-white"
                    >
                        <ChevronRight class="h-4 w-4" />
                    </button>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.25s ease;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}

.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>
