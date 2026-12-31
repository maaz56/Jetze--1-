import apiService from "@/services/store/apiService";
import { reactive } from "vue";

// Sidebar numbers of the admin panel. The server counts the rows nobody has
// opened that arrived after this admin last opened the menu item. The rows keep
// their "New" tag (admin_seen_at) until each one is opened.
const TYPES = ["bookings", "requests", "deposits", "customers"];

export const unseenCounts = reactive(Object.fromEntries(TYPES.map((type) => [type, 0])));

export async function refreshUnseenCounts() {
    try {
        const { data } = await apiService.getAdminUnseenCounts();
        TYPES.forEach((type) => {
            unseenCounts[type] = Number(data?.counts?.[type]) || 0;
        });
    } catch (error) {
        // Badges are a convenience: never surface a failed poll to the user.
    }
}

/** The menu item was opened: its number goes, the row tags stay. */
export async function markTabOpened(type) {
    unseenCounts[type] = 0;

    try {
        await apiService.markSidebarTab(type);
    } catch (error) {
        // The next refresh shows the server's number.
    }
}
