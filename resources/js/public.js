// Entry for the server-rendered pages. The content is Blade; this adds the Vue
// header and a few small behaviours.
import "flowbite";
import { createApp } from "vue";
import { createPinia } from "pinia";
import { START_LOCATION } from "vue-router";
import Vue3Toasity from "vue3-toastify";
import "vue3-toastify/dist/index.css";
import "./bootstrap";
import router from "@/config/router";
import store from "@/config/store";
import i18n from "@/services/i18n";
import apiService from "@/services/store/apiService";
import { formatAmount, getSelectedCurrencyCode } from "@/lib/utils";
import PublicShell from "@/public/PublicShell.vue";

// The header components use the app's router, but the pages here are Laravel's:
// render nothing for a route, and turn every navigation into a page load.
const nothing = { render: () => null };
router.getRoutes().forEach((record) => {
    if (record.components) record.components = { default: nothing };
});
router.beforeEach((to, from) => {
    if (from !== START_LOCATION && to.fullPath !== from.fullPath) {
        window.location.assign(to.fullPath);
        return false;
    }
});

const app = createApp(PublicShell);
app.use(store).use(createPinia()).use(router).use(i18n).use(Vue3Toasity, {
    position: "bottom-center",
    autoClose: 2000,
    hideProgressBar: true,
});

router.isReady().then(() => {
    const search = document.getElementById("home-search");
    app.mount("#site-header");
    search?.classList.remove("min-h-[300px]");
});

// Prices are rendered in the base currency; show the visitor's chosen one
async function refreshPrices() {
    const targets = document.querySelectorAll("[data-price-route]");
    if (!targets.length) return;

    const currency = getSelectedCurrencyCode() || "AED";
    const { data } = await apiService.getPublicPopularRoutes({ limit: 50, currency });
    const prices = new Map((data?.data || []).map((route) => [String(route.id), route.price]));

    targets.forEach((el) => {
        const price = prices.get(el.dataset.priceRoute);
        if (price === undefined) return;
        el.textContent = Number(price?.amount) > 0
            ? `${el.dataset.prefix || ""}${formatAmount(price.amount, price.currency)}`
            : el.dataset.empty || "";
    });
}
window.addEventListener("currency-changed", refreshPrices);
if ((getSelectedCurrencyCode() || "AED") !== "AED") refreshPrices();

// Offers: filter by tab, five at a time, the first one large
function setUpOffers(section) {
    const cards = [...section.querySelectorAll("[data-offer]")];
    const tabs = [...section.querySelectorAll("[data-offer-tab]")];
    const pager = section.querySelector("[data-offer-pager]");
    const spans = {
        1: ["lg:col-span-4 lg:row-span-2"],
        2: ["lg:col-span-2 lg:row-span-2", "lg:col-span-2 lg:row-span-2"],
        3: ["lg:col-span-2 lg:row-span-2", "lg:col-span-2", "lg:col-span-2"],
        4: ["lg:col-span-2 lg:row-span-2", "", "", "lg:col-span-2"],
        5: ["lg:col-span-2 lg:row-span-2", "", "", "", ""],
    };
    const spanClasses = ["sm:col-span-2", "lg:col-span-2", "lg:col-span-4", "lg:row-span-2"];
    let category = "All";
    let page = 0;

    const render = () => {
        const matching = cards.filter((card) => category === "All" || card.dataset.offer === category);
        const pages = Math.max(1, Math.ceil(matching.length / 5));
        page = (page + pages) % pages;
        const shown = matching.slice(page * 5, page * 5 + 5);

        cards.forEach((card) => {
            const index = shown.indexOf(card);
            card.classList.toggle("hidden", index === -1);
            card.classList.remove(...spanClasses);
            if (index === -1) return;
            const extra = `${index === 0 ? "sm:col-span-2 " : ""}${spans[shown.length][index]}`.trim();
            if (extra) card.classList.add(...extra.split(" "));
        });
        pager.classList.toggle("hidden", pages < 2);
        pager.classList.toggle("flex", pages > 1);
        pager.querySelector("[data-offer-count]").textContent = `${page + 1} / ${pages}`;
    };

    tabs.forEach((tab) => tab.addEventListener("click", () => {
        category = tab.dataset.offerTab;
        page = 0;
        tabs.forEach((other) => other.setAttribute("aria-pressed", String(other === tab)));
        render();
    }));
    pager.querySelectorAll("[data-offer-step]").forEach((button) => button.addEventListener("click", () => {
        page += Number(button.dataset.offerStep);
        render();
    }));
    render();
}

// Running carousel; pauses while the pointer is over it
function setUpCarousel(list) {
    let paused = false;
    list.addEventListener("mouseenter", () => (paused = true));
    list.addEventListener("mouseleave", () => (paused = false));
    setInterval(() => {
        if (paused) return;
        const step = list.firstElementChild.getBoundingClientRect().width + 16;
        const atEnd = list.scrollLeft + list.clientWidth >= list.scrollWidth - 4;
        list.scrollTo({ left: atEnd ? 0 : list.scrollLeft + step });
    }, 3500);
}

document.querySelectorAll("[data-offers]").forEach(setUpOffers);
document.querySelectorAll("[data-carousel]").forEach(setUpCarousel);
