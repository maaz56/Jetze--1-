<template>
  <!-- pt clears the fixed navbar -->
  <div class="min-h-screen bg-slate-50 pt-20 font-roboto antialiased sm:pt-24">
    <!-- LOADING STATE -->
    <div v-if="isLoading" class="site-width animate-pulse py-4 sm:py-6">
      <div class="h-[340px] rounded-2xl bg-slate-200 sm:h-[420px]"></div>
      <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <div v-for="i in 4" :key="i" class="h-28 rounded-2xl bg-slate-200"></div>
      </div>
    </div>

    <!-- ERROR / NOT FOUND STATE -->
    <div v-else-if="!routeDetails" class="site-width py-24 text-center">
      <img :src="art.stops" alt="" class="mx-auto mb-4 h-24 w-24" />
      <h1 class="mb-2 text-3xl font-extrabold text-slate-900">Route Not Found</h1>
      <p class="mb-6 text-base text-slate-600">
        The requested flight route might have been moved or is no longer active.
      </p>
      <router-link
        to="/"
        class="inline-flex items-center justify-center rounded-full bg-primary px-6 py-3 text-base font-bold text-white transition hover:bg-primary/90"
      >
        Return to Home
      </router-link>
    </div>

    <!-- MAIN ROUTE CONTENT -->
    <div v-else class="site-width pb-28 pt-3 sm:pb-16 sm:pt-4">
      <!-- Breadcrumbs -->
      <nav class="mb-3 flex items-center gap-2 text-sm text-slate-500" aria-label="Breadcrumb">
        <router-link to="/" class="hover:text-primary">Home</router-link>
        <span class="text-slate-300">/</span>
        <router-link to="/flight/search" class="hover:text-primary">Flights</router-link>
        <span class="text-slate-300">/</span>
        <span class="truncate font-bold text-slate-800">{{ originCity }} to {{ destinationCity }}</span>
      </nav>

      <!-- Destination banner -->
      <section class="relative isolate flex min-h-[320px] flex-col justify-end overflow-hidden rounded-2xl bg-slate-800 px-5 pb-20 pt-8 text-white sm:min-h-[420px] sm:px-10 sm:pb-24">
        <img
          :src="heroImageUrl"
          :alt="`${destinationCity} skyline`"
          class="absolute inset-0 -z-10 h-full w-full object-cover"
        />
        <div class="absolute inset-0 -z-10 bg-gradient-to-r from-slate-950/85 via-slate-950/50 to-slate-950/10"></div>

        <p class="text-sm font-bold uppercase tracking-[0.2em] text-amber-300">
          {{ journeyTypeLabel }} · {{ cabinLabel }} Class<template v-if="routeDetails.type"> · {{ routeDetails.type }}</template>
        </p>
        <h1 class="mt-3 max-w-3xl text-3xl font-extrabold leading-tight tracking-tight sm:text-5xl">
          Cheap Flights from {{ originCity }} to {{ destinationCity }}
        </h1>
      </section>

      <!-- Booking bar, overlapping the banner like the home page search card -->
      <section class="relative z-10 mx-3 -mt-12 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xl sm:mx-8 sm:-mt-14 sm:p-6">
        <div class="flex flex-col gap-5 xl:flex-row xl:items-center">
          <dl class="grid flex-1 grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="item in tripSummary" :key="item.label" class="flex min-w-0 items-center gap-3">
              <img :src="item.image" alt="" class="h-12 w-12 shrink-0 object-contain" />
              <div class="min-w-0">
                <dt class="text-xs font-bold uppercase tracking-wider text-slate-400">{{ item.label }}</dt>
                <dd class="text-base font-extrabold text-slate-900">{{ item.value }}</dd>
              </div>
            </div>
          </dl>

          <div class="flex items-center justify-between gap-6 border-t border-slate-100 pt-4 xl:border-l xl:border-t-0 xl:pl-6 xl:pt-0">
            <RoutePrice :price="routeDetails.price" :journey-type="routeDetails.journey_type" />
            <button
              type="button"
              @click="goToFlightSearch"
              class="shrink-0 cursor-pointer rounded-full bg-primary px-8 py-4 text-base font-extrabold text-white shadow-lg transition hover:bg-primary/90 active:scale-[0.98]"
            >
              Search Flights
            </button>
          </div>
        </div>
      </section>

      <!-- Highlights -->
      <section class="mt-8 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4" aria-label="Route key facts">
        <div
          v-for="item in highlights"
          :key="item.label"
          class="flex flex-col items-center rounded-2xl border border-slate-200/80 bg-white px-3 py-6 text-center shadow-sm"
        >
          <img :src="item.image" alt="" class="h-16 w-16 object-contain" />
          <span class="mt-4 text-xs font-bold uppercase tracking-wider text-slate-400">{{ item.label }}</span>
          <span class="mt-1 text-lg font-extrabold text-slate-900">{{ item.value }}</span>
        </div>
      </section>

      <!-- Reading column with a fare card that follows the scroll -->
      <div
        v-if="sanitizedBlogs.length > 0 || routeDetails.faqs?.length > 0"
        class="mt-10 grid gap-6 sm:mt-14 lg:grid-cols-3 lg:gap-8"
      >
        <div class="min-w-0 space-y-6 lg:col-span-2">
          <article
            v-for="(blog, index) in sanitizedBlogs"
            :key="index"
            class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-8"
          >
            <h2 class="mb-4 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">{{ blog.title }}</h2>
            <div class="quill-content prose max-w-none text-base leading-relaxed text-slate-700" v-html="blog.content"></div>
          </article>

          <section
            v-if="routeDetails.faqs?.length > 0"
            class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-8"
          >
            <h2 class="mb-2 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
              Flights from {{ originCity }} to {{ destinationCity }} FAQ
            </h2>

            <Accordion type="single" collapsible>
              <AccordionItem
                v-for="(faq, index) in routeDetails.faqs"
                :key="`faq-${index}`"
                :value="`faq-${index}`"
                class="border-b border-slate-100 last:border-b-0"
              >
                <AccordionTrigger class="py-4 text-left text-base font-extrabold text-slate-900 hover:text-primary">
                  {{ faq.question }}
                </AccordionTrigger>
                <AccordionContent class="pb-4 text-base leading-relaxed text-slate-700">
                  <div class="quill-content" v-html="sanitizeHtml(faq.answer)"></div>
                </AccordionContent>
              </AccordionItem>
            </Accordion>
          </section>
        </div>

        <aside class="hidden self-start overflow-hidden rounded-2xl bg-gradient-to-br from-[#163f75] to-[#2a62a6] text-center text-white shadow-lg lg:sticky lg:top-28 lg:block">
          <img :src="fareCardPhoto" alt="" loading="lazy" class="h-52 w-full object-cover object-[70%_center]" />
          <div class="p-7">
            <h2 class="text-2xl font-extrabold">{{ originCity }} to {{ destinationCity }}</h2>
            <p class="mt-2 text-base text-white/80">
              {{ hasValidPrice ? `Fares from ${formattedPrice} per person` : 'Check the latest live fares' }}
            </p>
            <button
              type="button"
              @click="goToFlightSearch"
              class="mt-6 w-full cursor-pointer rounded-full bg-white px-6 py-3.5 text-base font-extrabold text-primary transition hover:bg-amber-300 hover:text-slate-900"
            >
              Search Flights
            </button>
          </div>
        </aside>
      </div>

      <!-- Related routes, same image tiles as the home page offers -->
      <section v-if="relatedRoutes.length > 0" class="mt-10 sm:mt-14">
        <h2 class="mb-4 text-2xl font-extrabold tracking-tight text-slate-900 sm:mb-6 sm:text-4xl">
          Related Flight Deals
        </h2>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
          <router-link
            v-for="rel in relatedRoutes"
            :key="rel.id"
            :to="rel.link"
            class="group flex flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-xl"
          >
            <div class="h-44 overflow-hidden bg-slate-100">
              <img
                :src="rel.image"
                alt=""
                loading="lazy"
                class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
              />
            </div>
            <div class="flex flex-1 flex-col justify-between gap-4 p-4">
              <div>
                <h3 class="line-clamp-2 text-lg font-extrabold leading-snug text-slate-900">{{ rel.origin }} to {{ rel.destination }}</h3>
                <p class="mt-1 truncate text-sm text-slate-500">{{ rel.airline }}</p>
              </div>
              <div class="flex items-center justify-between gap-3 border-t border-slate-100 pt-3">
                <span class="text-base font-extrabold text-primary">{{ rel.price ? `from ${rel.price}` : 'Check prices' }}</span>
                <span class="text-sm font-bold text-slate-500 group-hover:text-primary">View route</span>
              </div>
            </div>
          </router-link>
        </div>
      </section>

      <!-- Sticky mobile CTA -->
      <div class="fixed bottom-0 left-0 right-0 z-50 flex items-center justify-between border-t border-slate-200 bg-white/95 p-3 px-4 shadow-2xl backdrop-blur-md sm:hidden">
        <div>
          <span class="block text-xs font-medium text-slate-500">Starting from</span>
          <span class="text-lg font-extrabold text-primary">{{ hasValidPrice ? formattedPrice : 'Check live fares' }}</span>
        </div>

        <button
          type="button"
          @click="goToFlightSearch"
          class="rounded-full bg-primary px-5 py-2.5 text-sm font-bold text-white"
        >
          Search Flights
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import apiService from '@/services/store/apiService';
import { formatAmount, getSelectedCurrencyCode } from '@/lib/utils';
import RoutePrice from '@/components/popular-routes/RoutePrice.vue';
import {
  Accordion,
  AccordionItem,
  AccordionTrigger,
  AccordionContent,
} from '@/components/ui/accordion';

// Microsoft Fluent Emoji 3D artwork (MIT licence, see public/assets/art/LICENSE).
// Bound with :src so Vite serves it from public/ instead of trying to bundle it.
const art = {
  plane: '/assets/art/airplane-departure.png',
  departure: '/assets/art/airplane-departure.png',
  arrival: '/assets/art/airplane-arrival.png',
  calendar: '/assets/art/spiral-calendar.png',
  luggage: '/assets/art/luggage.png',
  duration: '/assets/art/stopwatch.png',
  stops: '/assets/art/world-map.png',
  ticket: '/assets/art/admission-tickets.png',
};

// Same airplane photo as the home page banner
const fareCardPhoto = '/images/hero/banner-v2-1280.webp';

const route = useRoute();
const router = useRouter();

const isLoading = ref(true);
const routeDetails = ref(null);

// HTML sanitizer helper
const sanitizeHtml = (html) => {
  if (!html || typeof html !== 'string') return '';
  return html
    .replace(/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/gi, '')
    .replace(/<iframe\b[^<]*(?:(?!<\/iframe>)<[^<]*)*<\/iframe>/gi, '')
    .replace(/on\w+="[^"]*"/gi, '')
    .replace(/on\w+='[^']*'/gi, '')
    .replace(/javascript:/gi, '');
};

const stripHtml = (html) => {
  if (!html || typeof html !== 'string') return '';
  return html.replace(/<[^>]*>?/gm, '').trim();
};

const originIata = computed(() => routeDetails.value?.from?.iata || routeDetails.value?.from_airport || 'LHE');
const destinationIata = computed(() => routeDetails.value?.to?.iata || routeDetails.value?.to_airport || 'DXB');

const originCity = computed(() => routeDetails.value?.from?.city || originIata.value);
const destinationCity = computed(() => {
  return (
    routeDetails.value?.destination_name ||
    routeDetails.value?.to?.city ||
    destinationIata.value
  );
});

const heroImageUrl = computed(() => {
  if (routeDetails.value?.image?.url) return routeDetails.value.image.url;
  if (routeDetails.value?.image_url) return routeDetails.value.image_url;
  if (routeDetails.value?.image) return `/storage/${routeDetails.value.image}`;
  return 'https://images.unsplash.com/photo-1512453979798-5ea266f8880c?w=1600&auto=format&fit=crop&q=80';
});

const journeyTypeLabel = computed(() => {
  const jt = (routeDetails.value?.journey_type || '').toLowerCase();
  return jt === 'round' ? 'Round Trip' : 'One Way';
});

const cabinLabel = computed(() => {
  const c = (routeDetails.value?.travel_class || '').toLowerCase();
  if (c === 'business') return 'Business';
  if (c === 'first') return 'First';
  return 'Economy';
});

const stopsLabel = computed(() => {
  const stops = routeDetails.value?.meta?.stops;
  if (stops === 0) return 'Non-stop Direct';
  if (stops === 1) return '1 Stop';
  if (stops > 1) return `${stops} Stops`;
  return 'Direct / 1 Stop';
});

const durationLabel = computed(() => {
  const mins = routeDetails.value?.meta?.duration_minutes;
  if (!mins) return 'Approx. 3-5 Hours';
  const h = Math.floor(mins / 60);
  const m = mins % 60;
  return m > 0 ? `${h}h ${m}m` : `${h}h`;
});

const hasValidPrice = computed(() => {
  const p = routeDetails.value?.price;
  return p && Number(p.amount) > 0;
});

const formattedPrice = computed(() => {
  if (!hasValidPrice.value) return '';
  return formatAmount(routeDetails.value.price.amount, routeDetails.value.price.currency);
});

const formattedDepartureDate = computed(() => {
  const dep = routeDetails.value?.search?.departure_date;
  if (!dep) return 'Flexible';
  const d = new Date(dep);
  if (isNaN(d.getTime())) return dep;
  return new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }).format(d);
});

const sanitizedBlogs = computed(() => {
  const list = routeDetails.value?.blogs || [];
  return list.map((b) => ({
    title: b.title,
    content: sanitizeHtml(b.content),
  }));
});

const relatedRoutes = computed(() =>
  (routeDetails.value?.related_routes || []).map((r) => {
    const image = r.image?.url || r.image_url;
    return {
      id: r.id,
      link: r.slug ? `/flights/${r.slug}` : `/popular-routes/${r.id}`,
      origin: r.from?.city || r.from?.iata || r.from_airport,
      destination: r.destination_name || r.to?.city || r.to?.iata || r.to_airport,
      airline: r.airline?.name || 'Multiple airlines',
      // Some stored URLs come back prefixed with /storage/
      image: image ? image.replace(/^.*\/storage\/(https?:\/\/)/, '$1') : '/assets/no-data.webp',
      price: Number(r.price?.amount) > 0 ? formatAmount(r.price.amount, r.price.currency) : '',
    };
  })
);

const tripSummary = computed(() => [
  { label: 'From', value: `${originCity.value} (${originIata.value})`, image: art.departure },
  { label: 'To', value: `${destinationCity.value} (${destinationIata.value})`, image: art.arrival },
  { label: 'Departure', value: formattedDepartureDate.value, image: art.calendar },
  { label: 'Travellers', value: `1 Adult · ${cabinLabel.value}`, image: art.luggage },
]);

const highlights = computed(() => [
  {
    label: 'Airline',
    value: routeDetails.value?.airline?.name || 'Multiple Airlines',
    image: routeDetails.value?.airline?.logo_url || art.plane,
  },
  { label: 'Flight time', value: durationLabel.value, image: art.duration },
  { label: 'Stops', value: stopsLabel.value, image: art.stops },
  { label: 'Trip type', value: journeyTypeLabel.value, image: art.ticket },
]);

// JSON-LD injection and SEO
let scriptElement = null;

const applySeoAndStructuredData = (data) => {
  if (!data) return;
  const seo = data.seo || {};

  const title =
    seo.meta_title ||
    `Cheap Flights from ${originCity.value} to ${destinationCity.value} | Jetze`;
  const desc =
    seo.meta_description ||
    `Compare and book cheap flight tickets from ${originCity.value} (${originIata.value}) to ${destinationCity.value} (${destinationIata.value}). Best fare deals updated daily on Jetze.`;

  document.title = title;

  const setMeta = (name, content) => {
    if (!content) return;
    let el = document.querySelector(`meta[name="${name}"]`);
    if (!el) {
      el = document.createElement('meta');
      el.setAttribute('name', name);
      document.head.appendChild(el);
    }
    el.setAttribute('content', content);
  };

  const setOg = (property, content) => {
    if (!content) return;
    let el = document.querySelector(`meta[property="${property}"]`);
    if (!el) {
      el = document.createElement('meta');
      el.setAttribute('property', property);
      document.head.appendChild(el);
    }
    el.setAttribute('content', content);
  };

  setMeta('description', desc);
  setMeta('keywords', seo.meta_keywords || `${originCity.value} to ${destinationCity.value} flights, cheap air tickets, Jetze`);
  setOg('og:title', seo.og_title || title);
  setOg('og:description', seo.og_description || desc);
  if (seo.og_image_url || data.image?.url) {
    setOg('og:image', seo.og_image_url || data.image.url);
  }

  // Respect the admin's "no index" / "no follow" switches
  setMeta('robots', `${seo.no_index ? 'noindex' : 'index'}, ${seo.no_follow ? 'nofollow' : 'follow'}`);

  // Canonical link
  const canonicalUrl = seo.canonical_url || (typeof window !== 'undefined' ? window.location.href.split('?')[0] : '');
  let linkEl = document.querySelector('link[rel="canonical"]');
  if (!linkEl) {
    linkEl = document.createElement('link');
    linkEl.setAttribute('rel', 'canonical');
    document.head.appendChild(linkEl);
  }
  linkEl.setAttribute('href', canonicalUrl);

  // Structured Data (JSON-LD)
  const currentUrl = typeof window !== 'undefined' ? window.location.href : '';
  const breadcrumbSchema = {
    '@context': 'https://schema.org',
    '@type': 'BreadcrumbList',
    itemListElement: [
      {
        '@type': 'ListItem',
        position: 1,
        name: 'Home',
        item: typeof window !== 'undefined' ? window.location.origin : '',
      },
      {
        '@type': 'ListItem',
        position: 2,
        name: 'Flights',
        item: typeof window !== 'undefined' ? `${window.location.origin}/flight/search` : '',
      },
      {
        '@type': 'ListItem',
        position: 3,
        name: `${originCity.value} to ${destinationCity.value}`,
        item: currentUrl,
      },
    ],
  };

  const schemas = [breadcrumbSchema];

  if (data.faqs && data.faqs.length > 0) {
    const faqSchema = {
      '@context': 'https://schema.org',
      '@type': 'FAQPage',
      mainEntity: data.faqs.map((f) => ({
        '@type': 'Question',
        name: f.question,
        acceptedAnswer: {
          '@type': 'Answer',
          text: stripHtml(f.answer),
        },
      })),
    };
    schemas.push(faqSchema);
  }

  if (scriptElement) {
    scriptElement.remove();
  }
  scriptElement = document.createElement('script');
  scriptElement.id = 'route-json-ld';
  scriptElement.type = 'application/ld+json';
  scriptElement.text = JSON.stringify(schemas);
  document.head.appendChild(scriptElement);
};

const fetchRouteDetails = async () => {
  isLoading.value = true;
  const identifier = route.params.slug || route.params.id;

  try {
    const currency = getSelectedCurrencyCode() || 'AED';
    const response = await apiService.getPublicPopularRoute(identifier, { currency });

    if (response?.data?.data) {
      routeDetails.value = response.data.data;
      applySeoAndStructuredData(routeDetails.value);

      // Backwards compatible clean URL canonical redirect if accessed via id
      if (route.params.id && routeDetails.value.slug) {
        router.replace({
          name: 'PopularRouteBySlug',
          params: { slug: routeDetails.value.slug },
        });
      }
    } else {
      routeDetails.value = null;
    }
  } catch (err) {
    console.error('Failed to load route details:', err);
    routeDetails.value = null;
  } finally {
    isLoading.value = false;
  }
};

const goToFlightSearch = () => {
  const search = routeDetails.value?.search || {};
  router.push({
    path: '/flight/search',
    query: {
      airline: 'AT',
      origin: search.origin || originIata.value,
      destination: search.destination || destinationIata.value,
      departure_date: search.departure_date || '',
      return_date: search.return_date || '',
      flightType: search.flight_type || (routeDetails.value?.journey_type === 'round' ? 'return' : 'one-way'),
      cabin_class: search.cabin_class || (routeDetails.value?.travel_class === 'business' ? 'C' : 'Y'),
      adults: 1,
      children: 0,
      infants: 0,
    },
  });
};

const onCurrencyChange = () => {
  fetchRouteDetails();
};

onMounted(() => {
  fetchRouteDetails();
  if (typeof window !== 'undefined') {
    window.addEventListener('currency-changed', onCurrencyChange);
  }
});

onUnmounted(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('currency-changed', onCurrencyChange);
  }
  if (scriptElement) {
    scriptElement.remove();
  }
  // Don't let this route's tags follow the visitor to other pages
  document
    .querySelectorAll('meta[name="description"], meta[name="keywords"], meta[name="robots"], meta[property^="og:"], link[rel="canonical"]')
    .forEach((el) => el.remove());
});

watch(
  () => route.params.slug || route.params.id,
  (newVal, oldVal) => {
    if (newVal && newVal !== oldVal) {
      fetchRouteDetails();
    }
  }
);
</script>

<style scoped>
.quill-content :deep(p) {
  margin-bottom: 1rem;
}
.quill-content :deep(h1),
.quill-content :deep(h2),
.quill-content :deep(h3) {
  margin-top: 1.5rem;
  margin-bottom: 0.75rem;
  font-weight: 700;
  color: #0f172a;
}
.quill-content :deep(ul) {
  list-style-type: disc;
  padding-left: 1.5rem;
  margin-bottom: 1rem;
}
.quill-content :deep(ol) {
  list-style-type: decimal;
  padding-left: 1.5rem;
  margin-bottom: 1rem;
}
.quill-content :deep(a) {
  color: hsl(var(--primary));
  text-decoration: underline;
}
</style>
