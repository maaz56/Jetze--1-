<script setup>
// The Vue parts of the server-rendered pages: navigation, login and the home search box
import { onMounted } from "vue";
import Nav from "@/components/shared/Nav.vue";
import Header from "@/components/shared/Header.vue";
import WhatsappButton from "@/components/common/WhatsappButton.vue";
import LoginMini from "@/pages/LoginMini.vue";
import { useAuthStore } from "@/services/stores/auth";

const authStore = useAuthStore();
const searchTarget = document.getElementById("home-search");

// The search box uses these to suggest a nearby airport
onMounted(() => {
    const load = async () => {
        try {
            const data = await (await fetch(import.meta.env.VITE_IPAPI_URL)).json();
            localStorage.setItem("country", data?.country);
        } catch (error) {
            console.error("Error fetching data:", error);
        }
        navigator.geolocation?.getCurrentPosition(({ coords: { latitude, longitude } }) => {
            localStorage.setItem("latitude", String(latitude));
            localStorage.setItem("longitude", String(longitude));
            window.dispatchEvent(new CustomEvent("user-geolocation-updated", { detail: { latitude, longitude } }));
        });
    };
    window.requestIdleCallback ? window.requestIdleCallback(load, { timeout: 5000 }) : setTimeout(load, 2000);
});
</script>

<template>
    <Nav />
    <LoginMini v-if="authStore.isDialogOpen" />
    <Teleport v-if="searchTarget" :to="searchTarget">
        <Header />
    </Teleport>
    <WhatsappButton />
</template>
