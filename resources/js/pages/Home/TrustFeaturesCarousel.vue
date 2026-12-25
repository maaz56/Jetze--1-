<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';

const items = [
    {
        id: 1,
        title: '100% SECURED PAYMENTS',
        subtitle: 'Visa, Mastercard & Encrypted Gateway',
        image: '/assets/art/credit-card.png',
        badge: 'Guaranteed'
    },
    {
        id: 2,
        title: 'INSTANT E-TICKETING',
        subtitle: 'Fast PNR confirmation & E-tickets',
        image: '/assets/art/high-voltage.png',
        badge: 'Instant'
    },
    {
        id: 3,
        title: '450+ AIRLINE PARTNERS',
        subtitle: 'Direct global wholesale rates & cheap fares',
        image: '/assets/art/airplane-departure.png',
        badge: 'Wholesale'
    },
    {
        id: 4,
        title: 'JETZE EXCLUSIVE HOTELS',
        subtitle: 'Avail lowest price guarantee on top stays',
        image: '/assets/art/label.png',
        badge: 'Exclusive'
    },
    {
        id: 5,
        title: '24/7 DEDICATED SUPPORT',
        subtitle: 'Real travel agents always on standby',
        image: '/assets/art/headphone.png',
        badge: '24/7 Live'
    }
];

const currentPage = ref(0);
const itemsPerPage = 3;
let timer = null;

const visibleItems = computed(() => {
    const list = [];
    for (let i = 0; i < itemsPerPage; i++) {
        const index = (currentPage.value + i) % items.length;
        list.push(items[index]);
    }
    return list;
});

const nextSlide = () => {
    currentPage.value = (currentPage.value + 1) % items.length;
};

const startAutoplay = () => {
    stopAutoplay();
    timer = setInterval(() => {
        nextSlide();
    }, 3500);
};

const stopAutoplay = () => {
    if (timer) {
        clearInterval(timer);
        timer = null;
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
    <div class="site-width py-2 sm:py-4">
        <div 
            class="w-full relative overflow-hidden"
            @mouseenter="stopAutoplay"
            @mouseleave="startAutoplay"
        >
            <!-- Mobile View: Smooth Horizontal Snap Carousel -->
            <div class="flex md:hidden gap-3 overflow-x-auto no-scrollbar snap-x snap-mandatory px-1 py-1">
                <div 
                    v-for="item in items" 
                    :key="`mobile-${item.id}`"
                    class="snap-center shrink-0 w-[265px] bg-white rounded-xl border border-gray-200/90 shadow-2xs p-3.5 flex items-center gap-3"
                >
                    <!-- Icon Badge -->
                    <img :src="item.image" alt="" class="h-11 w-11 shrink-0 object-contain" />

                    <!-- Card Content -->
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 mb-0.5">
                            <h3 class="text-xs font-extrabold text-gray-900 tracking-wide uppercase truncate">
                                {{ item.title }}
                            </h3>
                        </div>
                        <p class="text-xs text-gray-500 font-medium truncate">
                            {{ item.subtitle }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Desktop View: Auto Carousel (Horizontal sliding 3 cards) -->
            <div class="hidden md:block">
                <Transition name="horizontal-slide" mode="out-in">
                    <div 
                        :key="currentPage"
                        class="grid grid-cols-3 gap-4 sm:gap-6 items-stretch"
                    >
                        <div 
                            v-for="item in visibleItems" 
                            :key="item.id"
                            class="bg-white rounded-xl border border-gray-200/90 shadow-2xs hover:shadow-md transition-all duration-300 p-4 sm:p-5 flex items-center gap-4 group"
                        >
                            <!-- Icon Badge -->
                            <img :src="item.image" alt="" class="h-12 w-12 sm:h-14 sm:w-14 shrink-0 object-contain" />

                            <!-- Card Content -->
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2 mb-0.5">
                                    <h3 class="text-xs sm:text-sm font-extrabold text-gray-900 tracking-wide uppercase truncate">
                                        {{ item.title }}
                                    </h3>
                                </div>
                                <p class="text-xs text-gray-500 font-medium truncate">
                                    {{ item.subtitle }}
                                </p>
                            </div>
                        </div>
                    </div>
                </Transition>

                <!-- Desktop Carousel Indicators -->
                <div class="flex items-center justify-center gap-1.5 mt-4">
                    <button 
                        v-for="(item, index) in items" 
                        :key="index"
                        @click="currentPage = index"
                        :class="[
                            'h-1.5 rounded-full transition-all cursor-pointer',
                            currentPage === index 
                                ? 'w-6 bg-primary' 
                                : 'w-2 bg-gray-300/80 hover:bg-gray-400'
                        ]"
                        :title="`Slide ${index + 1}`"
                    ></button>
                </div>
            </div>

        </div>
    </div>
</template>

<style scoped>
.horizontal-slide-enter-active,
.horizontal-slide-leave-active {
    transition: opacity 0.35s ease, transform 0.35s cubic-bezier(0.16, 1, 0.3, 1);
}

.horizontal-slide-enter-from {
    opacity: 0;
    transform: translateX(30px);
}

.horizontal-slide-leave-to {
    opacity: 0;
    transform: translateX(-30px);
}
</style>

