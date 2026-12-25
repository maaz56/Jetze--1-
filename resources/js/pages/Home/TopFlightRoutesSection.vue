<script setup>
import { ref, computed, onMounted } from 'vue';
import { useStore } from 'vuex';
import { RouterLink } from 'vue-router';
import { usePopularRoutes } from '@/components/popular-routes/usePopularRoutes';
import { FETCH_POPULAR_ROUTES, FETCH_TOP_AIRLINES } from '@/services/store/actions.type';

const store = useStore();

const dynamicRoutes = computed(() => {
    const data = store.getters['cms/popularRoutes'];
    const routes = data?.data?.data ?? data?.data;
    return Array.isArray(routes) ? routes : [];
});

const dynamicAirlines = computed(() => {
    const data = store.getters['cms/topAirlines'];
    const airlines = data?.data?.data ?? data?.data;
    return Array.isArray(airlines) ? airlines : [];
});

onMounted(() => {
    if (!dynamicRoutes.value.length) {
        store.dispatch('cms/' + FETCH_POPULAR_ROUTES, { per_page: 50 });
    }
    if (!dynamicAirlines.value.length) {
        store.dispatch('cms/' + FETCH_TOP_AIRLINES, { per_page: 50 });
    }
});

const dummyRoutes = [
    { from_city: 'Lahore', to_city: 'Karachi', from_airport: 'LHE', to_airport: 'KHI', title: 'lahore to karachi flight' },
    { from_city: 'Islamabad', to_city: 'Jeddah', from_airport: 'ISB', to_airport: 'JED', title: 'islamabad to jeddah flight' },
    { from_city: 'Karachi', to_city: 'Dubai', from_airport: 'KHI', to_airport: 'DXB', title: 'karachi to dubai flight' },
    { from_city: 'Lahore', to_city: 'Dubai', from_airport: 'LHE', to_airport: 'DXB', title: 'lahore to dubai flight' },
    { from_city: 'Islamabad', to_city: 'Karachi', from_airport: 'ISB', to_airport: 'KHI', title: 'islamabad to karachi flight' },
    { from_city: 'Peshawar', to_city: 'Dubai', from_airport: 'PEW', to_airport: 'DXB', title: 'peshawar to dubai flight' },
    { from_city: 'Islamabad', to_city: 'London', from_airport: 'ISB', to_airport: 'LHR', title: 'islamabad to london flight' },
    { from_city: 'Lahore', to_city: 'Manchester', from_airport: 'LHE', to_airport: 'MAN', title: 'lahore to manchester flight' },
    { from_city: 'Karachi', to_city: 'Riyadh', from_airport: 'KHI', to_airport: 'RUH', title: 'karachi to riyadh flight' },
    { from_city: 'Islamabad', to_city: 'Medinah', from_airport: 'ISB', to_airport: 'MED', title: 'islamabad to medinah flight' },
    { from_city: 'Lahore', to_city: 'Istanbul', from_airport: 'LHE', to_airport: 'IST', title: 'lahore to istanbul flight' },
    { from_city: 'Sialkot', to_city: 'Sharjah', from_airport: 'SKT', to_airport: 'SHJ', title: 'sialkot to sharjah flight' },
    { from_city: 'Multan', to_city: 'Dubai', from_airport: 'MUX', to_airport: 'DXB', title: 'multan to dubai flight' },
    { from_city: 'Karachi', to_city: 'Islamabad', from_airport: 'KHI', to_airport: 'ISB', title: 'karachi to islamabad flight' },
    { from_city: 'Lahore', to_city: 'Jeddah', from_airport: 'LHE', to_airport: 'JED', title: 'lahore to jeddah flight' },
    { from_city: 'Islamabad', to_city: 'Toronto', from_airport: 'ISB', to_airport: 'YYZ', title: 'islamabad to toronto flight' },
    { from_city: 'Karachi', to_city: 'London', from_airport: 'KHI', to_airport: 'LHR', title: 'karachi to london flight' },
    { from_city: 'Lahore', to_city: 'Riyadh', from_airport: 'LHE', to_airport: 'RUH', title: 'lahore to riyadh flight' },
    { from_city: 'Islamabad', to_city: 'Abu Dhabi', from_airport: 'ISB', to_airport: 'AUH', title: 'islamabad to abu dhabi flight' },
    { from_city: 'Peshawar', to_city: 'Riyadh', from_airport: 'PEW', to_airport: 'RUH', title: 'peshawar to riyadh flight' }
];

const mergedRoutes = computed(() => {
    const adminRoutesFormatted = dynamicRoutes.value.map(r => ({
        id: r.id,
        from_city: r.from_city_name || r.from_airport || 'Origin',
        to_city: r.to_city_name || r.to_airport || 'Destination',
        from_airport: r.from_airport || 'LHE',
        to_airport: r.to_airport || 'KHI',
        slug: r.slug,
        journey_type: r.journey_type,
        travel_class: r.travel_class,
        departure_date: r.departure_date,
        departure_plus_days: r.departure_plus_days,
        title: `${(r.from_city_name || r.from_airport || '').toLowerCase()} to ${(r.to_city_name || r.to_airport || '').toLowerCase()} flight`
    }));

    const combined = [...adminRoutesFormatted];
    dummyRoutes.forEach(dummy => {
        const exists = combined.some(r => 
            (r.from_airport === dummy.from_airport && r.to_airport === dummy.to_airport) ||
            (r.title.toLowerCase() === dummy.title.toLowerCase())
        );
        if (!exists) {
            combined.push(dummy);
        }
    });
    return combined;
});

function formatDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function getDepartureDate(routeItem) {
    if (routeItem.departure_date) return routeItem.departure_date;
    const daysToAdd = Number(routeItem.departure_plus_days) || 3;
    const date = new Date();
    date.setDate(date.getDate() + daysToAdd);
    return formatDate(date);
}

const getRouteSearchLink = (route) => {
    // Link to the route's own page when there is one: that is what search engines index
    const slug = route.slug || (publicRoutes.value || []).find(
        r => r.from?.iata === route.from_airport && r.to?.iata === route.to_airport
    )?.slug;
    if (slug) return `/flights/${slug}`;

    if (route.id) {
        return {
            path: `/popular-routes/${route.id}`,
            query: {
                origin: route.from_airport,
                destination: route.to_airport,
                departure_date: getDepartureDate(route),
                flightType: route.journey_type === 'round' ? 'return' : 'one-way',
                cabin_class: route.travel_class === 'business' ? 'C' : 'Y',
                adults: 1,
            }
        };
    }
    return {
        path: '/flight/search',
        query: {
            origin: route.from_airport,
            destination: route.to_airport,
            departure_date: getDepartureDate(route),
            flightType: 'one-way',
            cabin_class: 'Y',
            adults: 1,
        }
    };
};

const dummyAirlines = [
    { name: 'Emirates', code: 'EK' },
    { name: 'Qatar Airways', code: 'QR' },
    { name: 'PIA', code: 'PK' },
    { name: 'Saudia', code: 'SV' },
    { name: 'Airblue', code: 'PA' },
    { name: 'Flydubai', code: 'FZ' },
    { name: 'Etihad Airways', code: 'EY' },
    { name: 'Turkish Airlines', code: 'TK' },
    { name: 'Gulf Air', code: 'GF' },
    { name: 'Kuwait Airways', code: 'KU' },
    { name: 'Oman Air', code: 'WY' },
    { name: 'Air Arabia', code: 'G9' },
    { name: 'SriLankan Airlines', code: 'UL' },
    { name: 'Thai Airways', code: 'TG' },
    { name: 'AirSial', code: 'PF' },
    { name: 'Serene Air', code: 'ER' }
];

const mergedAirlines = computed(() => {
    const adminAirlines = (dynamicAirlines.value || [])
        .filter(a => a.is_active !== false)
        .map(a => ({ name: a.name || a.airline_name || a.airline?.name, code: a.code || a.airline_code || a.airline?.iata_code }))
        .filter(a => a.name && a.code);

    const combined = [...adminAirlines];
    dummyAirlines.forEach(d => {
        const exists = combined.some(a => a.code === d.code || a.name.toLowerCase() === d.name.toLowerCase());
        if (!exists) {
            combined.push(d);
        }
    });
    return combined;
});

const isAirlinesExpanded = ref(false);

const AIRLINES_PREVIEW = 16;

// Admin routes may only carry airport codes, so borrow city names from the list above
const cityByCode = Object.fromEntries([['DOH', 'Doha']].concat(
    dummyRoutes.flatMap(r => [[r.from_airport, r.from_city], [r.to_airport, r.to_city]])
));
const cityName = (value) => cityByCode[String(value).toUpperCase()] || value;

// Logos are served from public/images/airlines/{IATA}. A few are SVG only.
const airlineLogo = (code) => `/images/airlines/${String(code).toUpperCase()}.png`;
const logoFailed = ref({});
const onLogoError = (event, code) => {
    const img = event.target;
    if (img.src.endsWith('.png')) {
        img.src = img.src.replace(/png$/, 'svg');
    } else {
        logoFailed.value[code] = true;
    }
};

// Destination photos. An image set on a route in admin replaces the one here.
const unsplash = (id) => `https://images.unsplash.com/${id}?w=600&h=360&auto=format&fit=crop&q=75`;
const destinationPhotos = {
    DXB: unsplash('photo-1512453979798-5ea266f8880c'),
    ISB: unsplash('photo-1598894109724-4f40f09a5601'),
    LHR: unsplash('photo-1513635269975-59663e0ac1ad'),
    JED: unsplash('photo-1591604129939-f1efa4d9f7fa'),
    IST: unsplash('photo-1524231757912-21f4fe3a7200'),
    DOH: unsplash('photo-1579606032836-db40fe5a2497'),
    KHI: unsplash('photo-1589182373726-e4f658ab50f0'),
    SHJ: unsplash('photo-1518684079-3c830dcef090'),
    RUH: unsplash('photo-1586724237569-f3d0c1dee8c6'),
};

const { routes: publicRoutes } = usePopularRoutes();
const adminPhotos = computed(() => Object.fromEntries(
    (publicRoutes.value || [])
        .filter(r => r.to?.iata && r.image?.url)
        .map(r => [r.to.iata, r.image.url])
));

const DESTINATION_CARDS = 8;
const ORIGINS_PREVIEW = 3;

// One card per destination, busiest first; destinations without a photo go to "More routes"
const destinations = computed(() => {
    const groups = new Map();
    mergedRoutes.value.forEach(route => {
        const code = String(route.to_airport).toUpperCase();
        if (!groups.has(code)) groups.set(code, { code, city: cityName(route.to_city), routes: [] });
        groups.get(code).routes.push(route);
    });
    return [...groups.values()]
        .map(g => ({ ...g, image: adminPhotos.value[g.code] || destinationPhotos[g.code] }))
        .sort((a, b) => b.routes.length - a.routes.length);
});

// A photo that fails to load hands its card to the next destination
const brokenPhotos = ref({});
const featuredDestinations = computed(() => destinations.value
    .filter(d => d.image && !brokenPhotos.value[d.image])
    .slice(0, DESTINATION_CARDS));

const otherRoutes = computed(() => {
    const featured = new Set(featuredDestinations.value.map(d => d.code));
    return destinations.value.filter(d => !featured.has(d.code)).flatMap(d => d.routes);
});

const expandedDestinations = ref({});

const aboutLinks = [
    { label: 'About Us', to: '/about/us' },
    { label: 'Contact Us', to: '/contact/us' },
    { label: 'Our Services', to: '/our/services' },
    { label: 'How to Pay', to: '/how-to-use-abhi-pay-bank-transfer' },
    { label: 'Privacy Policy', to: '/privacy-policy' },
    { label: 'Terms & Conditions', to: '/terms-condition' },
];
</script>

<template>
    <section class="w-full border-t border-slate-200 bg-white py-10 sm:py-14">
        <div class="site-width space-y-10 sm:space-y-14">

            <!-- Airlines. Hidden links stay in the DOM for search engines. -->
            <div>
                <div class="mb-4 flex flex-wrap items-end justify-between gap-3 sm:mb-6">
                    <div>
                        <h2 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">Airlines</h2>
                        <p class="mt-1 text-base text-slate-500">Compare fares across leading carriers</p>
                    </div>
                    <button
                        v-if="mergedAirlines.length > AIRLINES_PREVIEW"
                        type="button"
                        :aria-expanded="isAirlinesExpanded"
                        @click="isAirlinesExpanded = !isAirlinesExpanded"
                        class="cursor-pointer text-sm font-bold text-primary hover:underline"
                    >
                        {{ isAirlinesExpanded ? 'Show fewer' : `View all ${mergedAirlines.length}` }}
                    </button>
                </div>

                <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
                    <li v-for="(airline, index) in mergedAirlines" v-show="isAirlinesExpanded || index < AIRLINES_PREVIEW" :key="`${airline.code}-${index}`">
                        <RouterLink
                            :to="{ path: '/flight/search', query: { airline: airline.code } }"
                            :title="airline.name"
                            class="group flex h-28 flex-col items-center justify-between rounded-xl border border-slate-200 bg-white p-3 transition hover:-translate-y-0.5 hover:border-primary hover:shadow-lg"
                        >
                            <span class="flex w-full flex-1 items-center justify-center">
                                <img
                                    v-if="!logoFailed[airline.code]"
                                    :src="airlineLogo(airline.code)"
                                    alt=""
                                    loading="lazy"
                                    class="max-h-11 w-full object-contain"
                                    @error="onLogoError($event, airline.code)"
                                />
                                <span v-else class="text-xl font-extrabold text-primary">{{ airline.code }}</span>
                            </span>
                            <span class="w-full truncate text-center text-xs font-bold text-slate-500 group-hover:text-primary">
                                {{ airline.name }}
                            </span>
                        </RouterLink>
                    </li>
                </ul>
            </div>

            <!-- Top flight routes, grouped by destination. Hidden links stay in the DOM for search engines. -->
            <div>
                <div class="mb-5 sm:mb-6">
                    <h2 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">Top flight routes</h2>
                    <p class="mt-1 text-base text-slate-500">Popular destinations and where you can fly there from</p>
                </div>

                <ul class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    <li
                        v-for="destination in featuredDestinations"
                        :key="destination.code"
                        class="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition-shadow hover:shadow-xl"
                    >
                        <div class="relative h-40 bg-slate-800">
                            <img :src="destination.image" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover" @error="brokenPhotos[destination.image] = true" />
                            <div class="absolute inset-0 bg-gradient-to-t from-slate-950/80 via-slate-950/10 to-transparent"></div>
                            <h3 class="absolute bottom-3 left-4 right-4 truncate text-xl font-extrabold text-white">
                                Flights to {{ destination.city }}
                            </h3>
                        </div>

                        <ul class="divide-y divide-slate-100 px-4">
                            <li
                                v-for="(route, index) in destination.routes"
                                v-show="expandedDestinations[destination.code] || index < ORIGINS_PREVIEW"
                                :key="`${route.from_airport}-${route.to_airport}-${index}`"
                            >
                                <RouterLink
                                    :to="getRouteSearchLink(route)"
                                    :title="route.title"
                                    class="group flex items-center justify-between gap-3 py-3"
                                >
                                    <span class="truncate text-base font-bold text-slate-700 group-hover:text-primary">
                                        From {{ cityName(route.from_city) }}
                                    </span>
                                    <span class="shrink-0 text-xs font-bold tracking-wider text-slate-400 group-hover:text-primary">
                                        {{ route.from_airport }} - {{ route.to_airport }}
                                    </span>
                                </RouterLink>
                            </li>
                        </ul>

                        <button
                            v-if="destination.routes.length > ORIGINS_PREVIEW"
                            type="button"
                            :aria-expanded="!!expandedDestinations[destination.code]"
                            @click="expandedDestinations[destination.code] = !expandedDestinations[destination.code]"
                            class="mt-auto w-full cursor-pointer border-t border-slate-100 py-2.5 text-sm font-bold text-primary hover:bg-slate-50"
                        >
                            {{ expandedDestinations[destination.code] ? 'Show fewer' : `+${destination.routes.length - ORIGINS_PREVIEW} more` }}
                        </button>
                    </li>
                </ul>

                <div v-if="otherRoutes.length" class="mt-6 flex flex-wrap items-center gap-2">
                    <span class="mr-2 text-sm font-extrabold text-slate-900">More routes</span>
                    <RouterLink
                        v-for="(route, index) in otherRoutes"
                        :key="index"
                        :to="getRouteSearchLink(route)"
                        :title="route.title"
                        class="rounded-full border border-slate-200 bg-white px-4 py-1.5 text-sm font-semibold capitalize text-slate-600 transition-colors hover:border-primary hover:text-primary"
                    >
                        {{ cityName(route.from_city) }} <span class="lowercase text-slate-400">to</span> {{ cityName(route.to_city) }}
                    </RouterLink>
                </div>
            </div>

            <!-- Why Jetze & booking flights -->
            <div class="grid gap-8 rounded-2xl bg-slate-50 p-6 sm:p-10 md:grid-cols-2 md:gap-12">
                <div>
                    <h2 class="mb-3 text-xl font-extrabold text-slate-900">Why Jetze?</h2>
                    <p class="text-base leading-relaxed text-slate-600">
                        Established as Pakistan's premier online travel platform, Jetze has positioned itself as the go-to destination for modern travelers by providing great offers, competitive airfares, exclusive discounts, and a seamless online booking experience. Booking flight tickets, luxury hotel stays, Umrah packages, and vacation tours through our web or mobile app can be done with complete ease and zero hassle. We deliver amazing value with low fare alerts, instant discounts, transparent pricing, and flexible payment solutions.
                    </p>
                </div>
                <div>
                    <h2 class="mb-3 text-xl font-extrabold text-slate-900">Booking flights with Jetze</h2>
                    <p class="text-base leading-relaxed text-slate-600">
                        At Jetze, you can find the best travel deals and cheap air tickets to any destination worldwide by booking on our web or mobile platform. Comparing fares across 450+ leading domestic and international airlines, Jetze helps you secure affordable flights customized to your travel schedule. With customer satisfaction as our priority, our 24/7 dedicated support team is always on standby to assist with queries, ticket reissues, and travel assistance.
                    </p>
                </div>
            </div>

            <!-- About the site -->
            <nav aria-label="About the site" class="flex flex-wrap justify-center gap-x-8 gap-y-2 border-t border-slate-200 pt-6 text-sm font-bold text-slate-600">
                <RouterLink v-for="link in aboutLinks" :key="link.to" :to="link.to" class="transition-colors hover:text-primary">
                    {{ link.label }}
                </RouterLink>
            </nav>
        </div>
    </section>
</template>
