<script setup>
import ATFlowLoader from "@/components/common/ATFlowLoader.vue";
import CheckoutLoadingOverlay from "@/components/common/CheckoutLoadingOverlay.vue";
import Button from "@/components/ui/button/Button.vue";
import Input from "@/components/ui/input/Input.vue";
import Label from "@/components/ui/label/Label.vue";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import { ArrowLeft, ArrowRight, CheckCircle, ChevronDown, ClockIcon, Luggage, PlusCircle, SquareCheckBig, SquareX, Upload, XCircle } from "lucide-vue-next";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";

import {
    FETCH_COUNTRIES,
    FETCH_FLIGHT,
    SAVE_BOOKING,
    SAVE_BOOKING_DATA,
    FETCH_AGENT_DATA,
    FETCH_BOOKING_STATS_SETINGS,
    FETCH_CUSTOMER_MARGIN,
    FETCH_SAFE_PAY_URL,
    SEND_PAYMENT_REQUEST,
    CONFIRM_BOOKING,
    FETCH_ANCILLARIES,
    PATCH_ANCILLARIES,
    FETCH_AGENT_LEDGER,
    FETCH_CUSTOMER_SETTINGS,
    FETCH_AIRPORT_MARGINS,
    UPDATE_BOOKING_AMOUNT,
    FETCH_MY_TRAVELLERS,
    SAVE_CHECKOUT_TRAVELLERS,
} from "@/services/store/actions.type";
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from "@/components/ui/dialog";
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from "@/components/ui/command";
import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from "@/components/ui/accordion";

import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from "@/components/ui/popover";
import moment from "moment";
import { computed, onBeforeUnmount, onMounted, ref, watch, reactive, nextTick } from "vue";
import { useRoute } from "vue-router";
import { useStore } from "vuex";
import { useAuthStore } from "@/services/stores/auth";

import Badge from "@/components/ui/badge/Badge.vue";
import {
    cn,
    formatAmount,
    formatAmountWithCurrency,
    calculateLayoverDetails,
    adjustDateTime,
    getAdjustedDateTime,
    formatDate,
    calculateCustomerPrice,
    calculateCustomerMarginAmount,
    calculateTypeMargin,
} from "@/lib/utils";
import { Check, ChevronsUpDown } from "lucide-vue-next";
import { calculateLayover, formatDuration } from "@/lib/utils";
import { calculateFinalPrice, sumMoney } from "@/lib/utils.js";
import apiService from "@/config/axios";

import { useRouter } from "vue-router";
import TopBar from "@/components/shared/TopBar.vue";
import Nav from "@/components/shared/Nav.vue";
import { loadStripe } from "@stripe/stripe-js";
import { toast } from "vue3-toastify";
import Tesseract from "tesseract.js";
import CountryDropdown from "@/components/common/CountryDropdown.vue";
import CouponBox from "@/components/checkout/CouponBox.vue";
import Calender from '@/components/common/CheckoutCalender.vue';
import { isTravellerDobValid } from '@/lib/travellerDob';
import { VueTelInput } from 'vue-tel-input';
import 'vue-tel-input/vue-tel-input.css';

const route = useRoute();
const store = useStore();
const authStore = useAuthStore();

const user = computed(() => authStore.user);
const user_id = computed(() => user.value?.id);
// const agentData = computed(() => store.getters["user/agentData"]);
const router = useRouter();
const termsAccepted = ref(false);
const validationErrors = ref([]);
const amount = ref(0);
const lockedPriceQuote = ref(null);
const isLockedPriceQuoteLoading = ref(true);
const lockedPriceQuoteError = ref(null);
const isAncillaryPricingUpdating = ref(false);
const isAncillaryOptionsLoading = ref(false);
const lastAncillaryFetchKey = ref(null);
const passengerCount = ref(0);
const currentSlide = ref(0);
const bookingDetails = computed(() => store.getters["flight/bookingDetails"]);
const providerPricing = computed(
    () => lockedPriceQuote.value?.provider_pricing ?? null,
);
const isHakimiCheckout = computed(() => String(route.query.flight_provider || '').toLowerCase() === 'hakimi');
const fareBreakdownPriceDetails = computed(
    () => lockedPriceQuote.value?.fare_breakdown?.price_details ?? null,
);
// Older quotes have no reliability flag: reconcile their saved trip and
// passenger tax values before presenting either as an itemized tax amount.
function isTripTaxBreakdownAvailable(trip) {
    if (typeof trip?.tax_breakdown_available === 'boolean') return trip.tax_breakdown_available;
    const total = trip?.provider_money?.taxes?.display_money;
    const rows = trip?.fare?.passenger_fares;
    if (!total?.currency || total.amount == null || !Array.isArray(rows) || !rows.length) return false;
    let sum = 0;
    let weightedSum = 0;
    for (const row of rows) {
        const tax = row?.display_money?.taxes;
        if (!tax?.currency || tax.currency !== total.currency || tax.amount == null || !Number.isFinite(Number(tax.amount))) return false;
        sum += Number(tax.amount);
        weightedSum += Number(tax.amount) * Math.max(Number(row.total_passenger) || 1, 1);
    }
    return Number.isFinite(Number(total.amount)) && (Math.abs(Number(total.amount) - sum) < 0.03 || Math.abs(Number(total.amount) - weightedSum) < 0.03);
}
const quoteTaxBreakdownAvailable = computed(() => {
    const breakdown = lockedPriceQuote.value?.fare_breakdown;
    return Array.isArray(breakdown?.trips) && breakdown.trips.length > 0
        && breakdown.trips.every(isTripTaxBreakdownAvailable);
});
const PASSENGER_MONEY_FIELDS = ['base_price', 'taxes', 'fees', 'service_charges', 'surchage', 'discount', 'total_price'];
// AT combined fares price the whole journey on the outbound fare (the return
// fare is usually 0), so the breakdown shows every leg as one combined fare.
const combinedFareBreakdownTrip = computed(() => {
    const trips = lockedPriceQuote.value?.fare_breakdown?.trips ?? [];
    if (!trips.length) return null;

    const passengerFares = new Map();
    for (const trip of trips) {
        for (const passengerFare of trip?.fare?.passenger_fares ?? []) {
            const existing = passengerFares.get(passengerFare.traveler_type);
            if (!existing) {
                passengerFares.set(passengerFare.traveler_type, {
                    ...passengerFare,
                    display_money: { ...passengerFare.display_money },
                });
                continue;
            }
            for (const field of PASSENGER_MONEY_FIELDS) {
                existing.display_money[field] = sumMoney([
                    existing.display_money?.[field],
                    passengerFare.display_money?.[field],
                ]);
            }
        }
    }

    return {
        label: trips.length === 1 ? 'Outbound' : (trips.length === 2 ? 'Outbound + Return' : 'All Flights'),
        name: [...new Set(trips.map((trip) => trip.fare?.name_class || 'Selected Fare'))].join(' + '),
        display_money: sumMoney(trips.map((trip) => trip.fare?.display_money)),
        passenger_fares: [...passengerFares.values()],
        tax_breakdown_available: trips.every(isTripTaxBreakdownAvailable),
    };
});
const ancillaries = computed(() => store.getters["flight/ancillaries"]);
const qouteError = computed(() => store.getters["flight/qouteError"]);
const agentLedger = computed(() => store.getters["ledger/agentLedgerData"]);
const customerSettings = computed(() => store.getters['customer/customerSettings']);
const ancillariesResponse = computed(() => store.getters["flight/ancillariesResponse"]);
const already_booked = computed(() => store.getters["flight/already_booked"]);



const isOpen = ref(false);
const isExtraServicesOpen = ref(false);
const selectedAncillaries = ref({}); // { passengerIndex: { groupCode: itemCode } }
const selectedAncillariesList = reactive([])
const baggagePrice = ref(0);
const selectedBaggageData = ref([]);
const selectedExtras = reactive({});
const selectedFares = ref([]);
const selectedExtraData = ref([]);
const extraCharges = reactive({});
const showPreview = ref();
const selectedSeat = reactive({});
const currentState = ref(0);
const pnrData = ref(null);
const paymentMethod = ref(null);
const showPaymentDialog = ref(false);
const paymentDialog = ref(false);
const isConfirmDialogOpen = ref(false)
const processing = ref(false);
const typeMargin = ref(0);
const stripe = ref(null);
const paymentError = ref('');
const elements = ref(null);
const isPaymentMethodsVisible = ref(false);
const isLowBalanceDialogOpen = ref(false);
const isConfirmBookingOpen = ref(false);
const isDomestic = ref(localStorage.getItem("isDomestic") === "true");
const isAlreadyBookedDialogOpen = ref(false);
const countdown = ref(null);
const showDialog = ref(false);
const timerInterval = ref();
const isQuoteExpired = ref(false);
const customerMarginAmt = ref(0);
const todayDate = computed(() => {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, "0");
    const day = String(now.getDate()).padStart(2, "0");

    return `${year}-${month}-${day}`;
});
// Calendar limits (DOB / passport expiry) — same rules as Dreamscape
function getDateInputValue(yearOffset = 0, dayOffset = 0) {
    const date = new Date();
    date.setFullYear(date.getFullYear() + yearOffset);
    date.setDate(date.getDate() + dayOffset);
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
}
const dobMinDate = computed(() => getDateInputValue(-100));
const expiryMinDate = computed(() => getDateInputValue(0, 1));
const expiryMaxDate = computed(() => getDateInputValue(20));
const showAncillariesTab = ref(false);
const isSeatMapOpen = ref(false);
const sooperResponse = ref(null);
const selectedSeats = ref({})
const atAncillaryStorageKey = computed(() => `at_checkout_ancillaries_${route.query.quote_id || route.query.flight_id || 'current'}`);
const localAtAncillarySummary = ref(null);



const cardElement = ref(null);
const clientSecret = ref('');
const publicKey = ref(import.meta.env.VITE_STRIPE_KEY);
const showExtrasPanel = ref(false);
const activeExtrasTravellerIndex = ref(0);
const activeExtrasTab = ref('baggage');

const openExtraServices = () => {
    activeExtrasTravellerIndex.value = 0;
    activeExtrasTab.value = 'baggage';
    showExtrasPanel.value = true;
};

// Add these methods
const saveExtrasSelections = () => {
    // Save the selections and close the panel
    showExtrasPanel.value = false;

    // Call patchAncillaryCharges if needed
    patchAncillaryCharges();

    toast.success('Extras selections saved successfully');
};
const safepayUrl = computed(
    () => store.getters["safepay/safePayUrl"],
);
const airportMargins = computed(() => store.getters["airport/airportMargin"] || {});
const ancillariesData = computed(() => {
    try {
        return ancillaries.value?.ancillaries?.Body?.AirAncillaryItemsResponse?.AirAncillaryItemsResult || null;
    } catch {
        return null;
    }
});
const ssrData = computed(() => (
    ancillaries.value?.ssrData ||
    ancillaries.value?.ancillaries?.ssrData ||
    ancillaries.value?.ancillaries?.data?.ssrData ||
    null
));
const seatLayout = computed(() => (
    ancillaries.value?.seatLayout ||
    ancillaries.value?.ancillaries?.seatLayout ||
    ancillaries.value?.ancillaries?.data?.seatLayout ||
    null
));
const preBookingSsrLimitations = computed(() => (
    ancillaries.value?.limitations ||
    ancillaries.value?.ancillaries?.limitations ||
    ancillaries.value?.ancillaries?.data?.limitations ||
    null
));
const isPreBookingServiceAvailable = (service) => (
    preBookingSsrLimitations.value?.services?.[service]?.available !== false
);
const preBookingServiceMessage = (service) => (
    preBookingSsrLimitations.value?.services?.[service]?.message ||
    `${service.charAt(0).toUpperCase() + service.slice(1)} is not available for this airline before booking.`
);
const passengers = computed(() => getPassengers(bookingDetails.value) || []);
const formatDateTime = (date) => moment.parseZone(date).format('DD MMM YYYY, HH:mm');

const extraServicesTotal = computed(() => {
    return getExtrasTotal();
});
const addOnsAmount = computed(() => Number(
    localAtAncillarySummary.value?.provider_amount
        ?? lockedPriceQuote.value?.ancillary_money?.provider_money?.amount
        ?? 0,
));
const localCheckoutDisplayMoney = computed(() => {
    const quoteMoney = lockedPriceQuote.value?.display_money;

    if (!quoteMoney) return null;

    const quoteTotal = Number(quoteMoney.amount ?? 0);
    const quoteAncillaryTotal = Number(lockedPriceQuote.value?.ancillary_money?.display_money?.amount ?? 0);
    const localAncillaryTotal = Number(localAtAncillarySummary.value?.display_amount ?? quoteAncillaryTotal);

    return {
        ...quoteMoney,
        amount: String((quoteTotal - quoteAncillaryTotal) + localAncillaryTotal),
    };
});
const isLockedCheckoutTotalReady = computed(() => (
    !isLockedPriceQuoteLoading.value
    && !lockedPriceQuoteError.value
    && !isQuoteExpired.value
    && !isAncillaryPricingUpdating.value
    && Boolean(lockedPriceQuote.value?.display_money?.currency)
    && Number.isFinite(Number(lockedPriceQuote.value?.display_money?.amount))
));
const processedSeatMapData = computed(() => {
    if (!ancillaries.value?.seatMap) return []

    const seatMapResponse = ancillaries.value.seatMap.Body?.AirSeatMapResponse?.AirSeatMapResult?.SeatMapResponses?.SeatMapResponse

    if (!seatMapResponse) return []

    // Convert to array if it's an object
    return Array.isArray(seatMapResponse) ? seatMapResponse : [seatMapResponse]
})
const ancillarySegments = computed(() => {
    try {
        const data = ancillaries.value?.ancillaries?.Body?.AirAncillaryItemsResponse?.AirAncillaryItemsResult?.AncillaryItemResponses?.AncillaryItemResponse;
        return Array.isArray(data) ? data : (data ? [data] : []);
    } catch (e) {
        console.error("Failed to parse ancillary segments", e);
        return [];
    }
});
function applyAncillariesAndClose() {
    //   patchAncillaryCharges();
    isExtraServicesOpen.value = false;
}
const getPassengerTravelerRef = (pIdx) => {
    if (!pnrData.value?.Body?.AirBookResponse?.AirBookResult?.AirReservation?.TravelerInfo?.AirTraveler) return null;

    const travelers = pnrData.value.Body.AirBookResponse.AirBookResult.AirReservation.TravelerInfo.AirTraveler;
    const traveler = Array.isArray(travelers) ? travelers[pIdx] : travelers;

    return traveler?.TravelerRefNumber?.["@attributes"]?.RPH || null;
}
const getSelectedSeat = (segmentIndex, passengerIndex) => {
    const key = `${segmentIndex}-${passengerIndex}`
    const selected = selectedSeats.value[key]
    return selected ? `${selected.row}${selected.seat}` : null
}

const getSelectedSeatPrice = (segmentIndex, passengerIndex) => {
    const key = `${segmentIndex}-${passengerIndex}`
    return selectedSeats.value[key]?.price || 0
}
const isSeatSelected = (segmentIndex, passengerIndex, rowNumber, seatNumber) => {
    const key = `${segmentIndex}-${passengerIndex}`
    return selectedSeats.value[key]?.row === rowNumber && selectedSeats.value[key]?.seat === seatNumber
}
const getSeatClasses = (seat, segmentIndex, traveler, rowNumber, seatNumber) => {
    const classes = []
    const TravelerRefNumber =
        traveler?.TravelerRefNumber?.["@attributes"]?.RPH
    // Base classes
    if (seat.Availability === 'NoSeatHere') {
        classes.push('bg-gray-100 border-gray-300 cursor-default')
    } else if (seat.Availability === 'SeatOccupied') {
        classes.push('bg-red-100 border-red-500 cursor-not-allowed')
    } else if (isSeatSelected(segmentIndex, TravelerRefNumber, rowNumber, seatNumber)) {
        classes.push('bg-primary/20 border-primary shadow-md')
    } else {
        classes.push('bg-green-100 border-green-500 hover:bg-green-200')
    }

    // Feature-based classes
    if (seat.Features) {
        if (seat.Features.includes('ExitRow')) {
            classes.push('border-orange-300')
        }
        if (seat.Features.includes('Overwing')) {
            classes.push('border-blue-300')
        }
    }

    return classes.join(' ')
}
const getSeatTooltip = (seat) => {
    if (seat.Availability === 'NoSeatHere') return 'No seat'

    const features = []
    let price = 'Free'

    if (seat.Features) {
        if (seat.Features.includes('Window')) features.push('Window')
        if (seat.Features.includes('Aisle')) features.push('Aisle')
        if (seat.Features.includes('ExitRow')) features.push('Exit Row')
        if (seat.Features.includes('Overwing')) features.push('Overwing')
    }

    if (seat.Service?.Fee?.['@attributes']?.Amount) {
        price = `${seat.Service.Fee['@attributes'].Amount} ${seat.Service.Fee['@attributes'].CurrencyCode}`
    }

    const status = seat.Availability === 'SeatOccupied' ? 'Occupied' : 'Available'
    const featureText = features.length > 0 ? `Features: ${features.join(', ')}` : ''

    return `${status} | ${price}${featureText ? ` | ${featureText}` : ''}`
}
const selectSeat = (segmentRPH, traveler, rowNumber, seatNumber, seatData) => {
    if (seatData.Availability === 'NoSeatHere' || seatData.Availability === 'SeatOccupied') {
        return
    }
    const TravelerRefNumber =
        traveler?.TravelerRefNumber?.["@attributes"]?.RPH || null;
    const key = `${segmentRPH}-${TravelerRefNumber}`

    // If already selected, deselect it
    if (selectedSeats.value[key]?.row === rowNumber && selectedSeats.value[key]?.seat === seatNumber) {
        delete selectedSeats.value[key]
    } else {
        // Select new seat
        selectedSeats.value[key] = {
            row: rowNumber,
            seat: seatNumber,
            travelerRefNumber: TravelerRefNumber,
            RPH: segmentRPH,
            price: seatData.Service?.Fee?.['@attributes']?.Amount || 0,
            currency: seatData.Service?.Fee?.['@attributes']?.CurrencyCode || 'PKR',
            features: seatData.Features ? seatData.Features.filter(f => !f.includes('Other_')).join(', ') : ''
        }
    }
}
const getSelectedSeatFeatures = (segmentIndex, passengerIndex) => {
    const key = `${segmentIndex}-${passengerIndex}`
    return selectedSeats.value[key]?.features || ''
}

// Total seats cost
const totalSeatsCost = computed(() => {
    return Object.values(selectedSeats.value).reduce((total, seat) => {
        return total + (parseFloat(seat.price) || 0)
    }, 0)
})
function getItemsArray(items) {
    return Array.isArray(items) ? items : [items];
}
const getPassengers = (booking) => {
    if (sooperResponse.value?.data?.booking?.booking?.providers?.[0]?.legs) {
        return sooperResponse.value.data.booking.booking.providers[0].legs
            .flatMap(l => l.passengers.map(p => p.passenger));
    }
    return booking?.pessangers ?? [];
};
function isSegmentSelected(segIdx, pIdx, groupCode, itemCode) {
    return selectedAncillariesList.some(x =>
        x.segIdx === segIdx && x.pIdx === pIdx && x.groupCode === groupCode && x.itemCode === itemCode
    );
}
function toggleSegmentAncillary(segIdx, pIdx, groupCode, item, event, paxType) {
    const itemCode = item['@attributes'].ItemCode;
    const amount = Number(item['@attributes'].ChargeAmount || 0);
    const currency = item['@attributes'].ChargeCurrency || 'PKR';

    const key = { segIdx, pIdx, groupCode, itemCode };

    if (event.target.type === 'checkbox') {
        if (event.target.checked) {
            selectedAncillariesList.push({ ...key, item, amount, currency, paxType });
        } else {
            const idx = selectedAncillariesList.findIndex(x =>
                x.segIdx === segIdx && x.pIdx === pIdx && x.groupCode === groupCode && x.itemCode === itemCode
            );
            if (idx > -1) selectedAncillariesList.splice(idx, 1);
        }
    } else {
        // Radio: clear others in same group, same passenger, same segment
        for (let i = selectedAncillariesList.length - 1; i >= 0; i--) {
            if (selectedAncillariesList[i].segIdx === segIdx &&
                selectedAncillariesList[i].pIdx === pIdx &&
                selectedAncillariesList[i].groupCode === groupCode) {
                selectedAncillariesList.splice(i, 1);
            }
        }
        selectedAncillariesList.push({ ...key, item, amount, currency, paxType });
    }
}
const openSeatMap = () => {
    isSeatMapOpen.value = true
}
function hasAnySelectionInGroup(segIdx, pIdx, groupCode) {
    return selectedAncillariesList.some(x =>
        x.segIdx === segIdx && x.pIdx === pIdx && x.groupCode === groupCode
    );
}
function clearSegmentGroup(segIdx, pIdx, groupCode) {
    for (let i = selectedAncillariesList.length - 1; i >= 0; i--) {
        if (selectedAncillariesList[i].segIdx === segIdx &&
            selectedAncillariesList[i].pIdx === pIdx &&
            selectedAncillariesList[i].groupCode === groupCode) {
            selectedAncillariesList.splice(i, 1);
        }
    }
}

function saveSSRExtra(tripIdx, type, journeyIdx, segmentIdx, passengerIdx) {
    const extra = selectedExtras[tripIdx]?.[type]?.[journeyIdx]?.[segmentIdx]?.[passengerIdx];
    if (!extra) return;

    if (!extraCharges[tripIdx]) extraCharges[tripIdx] = {};
    if (!extraCharges[tripIdx][type]) extraCharges[tripIdx][type] = {};
    if (!extraCharges[tripIdx][type][journeyIdx]) extraCharges[tripIdx][type][journeyIdx] = {};
    if (!extraCharges[tripIdx][type][journeyIdx][segmentIdx]) extraCharges[tripIdx][type][journeyIdx][segmentIdx] = {};

    extraCharges[tripIdx][type][journeyIdx][segmentIdx][passengerIdx] = ancillaryProviderAmount(extra);
    syncAtAncillaryLocalStorage();
}

function handleSSRSelection(tripIdx, journeyIdx, segmentIdx, travellerIdx, ssr, type) {
    if (!selectedExtras[tripIdx]) selectedExtras[tripIdx] = {};
    if (!selectedExtras[tripIdx][type]) selectedExtras[tripIdx][type] = {};
    if (!selectedExtras[tripIdx][type][journeyIdx]) selectedExtras[tripIdx][type][journeyIdx] = {};
    if (!selectedExtras[tripIdx][type][journeyIdx][segmentIdx]) selectedExtras[tripIdx][type][journeyIdx][segmentIdx] = {};

    selectedExtras[tripIdx][type][journeyIdx][segmentIdx][travellerIdx] = {
        ...ssr,
        FUID: getFUID(tripIdx, journeyIdx, segmentIdx),
        PaxID: travellerIdx + 1,
        SSID: ssr.ID,
    };
}

function handleSeatSelection(tripIdx, journeyIdx, segmentIdx, travellerIdx, seat) {
    if (!selectedExtras[tripIdx]) selectedExtras[tripIdx] = {};
    if (!selectedExtras[tripIdx].seat) selectedExtras[tripIdx].seat = {};
    if (!selectedExtras[tripIdx].seat[journeyIdx]) selectedExtras[tripIdx].seat[journeyIdx] = {};
    if (!selectedExtras[tripIdx].seat[journeyIdx][segmentIdx]) selectedExtras[tripIdx].seat[journeyIdx][segmentIdx] = {};

    selectedExtras[tripIdx].seat[journeyIdx][segmentIdx][travellerIdx] = {
        ...seat,
        FUID: getSeatFUID(tripIdx, journeyIdx, segmentIdx),
        PaxID: travellerIdx + 1,
        SSID: seat.SSID,
    };

    if (!selectedSeat[tripIdx]) selectedSeat[tripIdx] = {};
    if (!selectedSeat[tripIdx][journeyIdx]) selectedSeat[tripIdx][journeyIdx] = {};
    if (!selectedSeat[tripIdx][journeyIdx][segmentIdx]) selectedSeat[tripIdx][journeyIdx][segmentIdx] = {};
    selectedSeat[tripIdx][journeyIdx][segmentIdx][travellerIdx] = seat.SSID;
}

function removeSelection(tripIdx, type, journeyIdx, segmentIdx, travellerIdx) {
    delete selectedExtras[tripIdx]?.[type]?.[journeyIdx]?.[segmentIdx]?.[travellerIdx];
    delete extraCharges[tripIdx]?.[type]?.[journeyIdx]?.[segmentIdx]?.[travellerIdx];

    if (type === 'seat') {
        delete selectedSeat[tripIdx]?.[journeyIdx]?.[segmentIdx]?.[travellerIdx];
    }

    syncAtAncillaryLocalStorage();
}

function getFUID(tripIdx, journeyIdx, segmentIdx) {
    const segment = ssrData.value?.Trips?.[tripIdx]?.Journey?.[journeyIdx]?.Segments?.[segmentIdx];
    return segment?.FUID;
}

function getSeatFUID(tripIdx, journeyIdx, segmentIdx) {
    const segment = seatLayout.value?.Trips?.[tripIdx]?.Journey?.[journeyIdx]?.Segments?.[segmentIdx];
    return segment?.FUID || getFUID(tripIdx, journeyIdx, segmentIdx) || segment?.FlightNo || '';
}

function getUniqueRows(seats) {
    if (!seats?.length) return [];
    const rows = seats.map(seat => seat.SeatNumber.replace(/[A-F]/g, ''));
    return [...new Set(rows)].sort((a, b) => parseInt(a) - parseInt(b));
}

function getSeatByRowAndLetter(seats, row, letter) {
    return seats?.find((seat) => String(seat?.SeatNumber) === `${row}${letter}`) || null;
}

function getSeatsByRowAndColumn(seats, row, columnIndex) {
    if (!seats?.length) return [];

    const columnLetters = ['A', 'B', 'C', null, 'D', 'E', 'F'];
    const columnLetter = columnLetters[columnIndex - 1];
    if (!columnLetter) return [];

    return seats.filter(seat => {
        const seatRow = seat.SeatNumber.replace(/[A-F]/g, '');
        const seatCol = seat.SeatNumber.slice(-1);
        return seatRow === row && seatCol === columnLetter;
    });
}

function getExtrasTotal(tripIdx = null) {
    if (String(route?.query?.flight_provider).toLowerCase() === 'at') {
        if (tripIdx === null && localAtAncillarySummary.value) {
            return Number(localAtAncillarySummary.value.provider_amount ?? 0);
        }

        const money = tripIdx === null
            ? lockedPriceQuote.value?.ancillary_money?.provider_money
            : lockedPriceQuote.value?.ancillary_totals_by_trip?.[tripIdx]?.provider_money;

        return Number(money?.amount ?? 0);
    }

    let total = 0;
    const flights = tripIdx === null
        ? Object.values(selectedExtras)
        : [selectedExtras[tripIdx]];

    flights.forEach(flightExtras => {
        Object.values(flightExtras || {}).forEach(group => {
            Object.values(group || {}).forEach(journey => {
                Object.values(journey || {}).forEach(segment => {
                    Object.values(segment || {}).forEach(item => {
                        total += ancillaryProviderAmount(item);
                    });
                });
            });
        });
    });

    return total;
}

const selectedExtrasPreview = computed(() => {
    const rows = [];

    Object.entries(selectedExtras).forEach(([tripIdx, flightExtras]) => {
        Object.entries(flightExtras || {}).forEach(([type, group]) => {
            Object.entries(group || {}).forEach(([journeyIdx, journey]) => {
                Object.entries(journey || {}).forEach(([segmentIdx, segment]) => {
                    Object.entries(segment || {}).forEach(([passengerIdx, item]) => {
                        rows.push({
                            tripIdx,
                            journeyIdx,
                            segmentIdx,
                            passengerIdx,
                            type,
                            title: item?.Description || item?.SeatNumber || item?.Name || type,
                            money: item?.display_money,
                        });
                    });
                });
            });
        });
    });

    return rows;
});

/** Return only provider item references; amounts never go back to the quote endpoint. */
function selectedAncillaryReferences() {
    const selections = [];

    Object.entries(selectedExtras).forEach(([tripIdx, flightExtras]) => {
        Object.entries(flightExtras || {}).forEach(([type, journeys]) => {
            Object.entries(journeys || {}).forEach(([journeyIdx, segments]) => {
                Object.entries(segments || {}).forEach(([segmentIdx, passengers]) => {
                    Object.entries(passengers || {}).forEach(([passengerIdx, item]) => {
                        if (!item?.SSID) return;

                        selections.push({
                            type,
                            trip_index: Number(tripIdx),
                            journey_index: Number(journeyIdx),
                            segment_index: Number(segmentIdx),
                            passenger_id: Number(passengerIdx) + 1,
                            ssid: Number(item.SSID),
                        });
                    });
                });
            });
        });
    });

    return selections;
}

/** Build the exact AT SSR rows that booking needs, without re-fetching ancillaries. */
function selectedAtBookingAncillaryItems({ includeStored = false } = {}) {
    const items = [];

    Object.entries(selectedExtras).forEach(([tripIdx, flightExtras]) => {
        Object.entries(flightExtras || {}).forEach(([type, journeys]) => {
            if (!isPreBookingServiceAvailable(type)) return;

            Object.entries(journeys || {}).forEach(([journeyIdx, segments]) => {
                Object.entries(segments || {}).forEach(([segmentIdx, passengers]) => {
                    Object.entries(passengers || {}).forEach(([passengerIdx, item]) => {
                        if (!item?.SSID) return;

                        const fuid = item.FUID || (type === 'seat'
                            ? getSeatFUID(tripIdx, journeyIdx, segmentIdx)
                            : getFUID(tripIdx, journeyIdx, segmentIdx));
                        const paxId = item.PaxID || Number(passengerIdx) + 1;
                        const providerAmount = item?.provider_money?.amount ?? ancillaryProviderAmount(item);
                        const displayAmount = item?.display_money?.amount ?? providerAmount;

                        items.push({
                            type,
                            trip_index: Number(tripIdx),
                            journey_index: Number(journeyIdx),
                            segment_index: Number(segmentIdx),
                            passenger_id: paxId,
                            provider_references: {
                                fuid,
                                pax_id: paxId,
                                ssid: Number(item.SSID),
                            },
                            provider_amount: String(providerAmount ?? 0),
                            display_amount: String(displayAmount ?? 0),
                        });
                    });
                });
            });
        });
    });

    if (!items.length && includeStored && Array.isArray(localAtAncillarySummary.value?.items)) {
        return localAtAncillarySummary.value.items.filter(item => isPreBookingServiceAvailable(item.type));
    }

    return items;
}

function buildAtAncillaryLocalSummary() {
    const items = selectedAtBookingAncillaryItems();
    const providerAmount = items.reduce((total, item) => total + Number(item.provider_amount || 0), 0);
    const displayAmount = items.reduce((total, item) => total + Number(item.display_amount || 0), 0);
    const quoteMoney = lockedPriceQuote.value?.display_money;
    const quoteTotal = Number(quoteMoney?.amount ?? 0);
    const quoteAncillaryTotal = Number(lockedPriceQuote.value?.ancillary_money?.display_money?.amount ?? 0);
    const totalAmount = (quoteTotal - quoteAncillaryTotal) + displayAmount;

    return {
        items,
        provider_amount: String(providerAmount),
        display_amount: String(displayAmount),
        total_amount: String(totalAmount),
        currency: quoteMoney?.currency || lockedPriceQuote.value?.display_money?.currency || route.query.currency_code || 'AED',
        updated_at: new Date().toISOString(),
    };
}

function syncAtAncillaryLocalStorage() {
    if (String(route.query.flight_provider).toLowerCase() !== 'at') return;

    const summary = buildAtAncillaryLocalSummary();
    localAtAncillarySummary.value = summary;
    amount.value = Number(summary.total_amount || 0);

    if (summary.items.length > 0) {
        localStorage.setItem(atAncillaryStorageKey.value, JSON.stringify(summary));
    } else {
        localStorage.removeItem(atAncillaryStorageKey.value);
    }
}

function restoreAtAncillaryLocalStorage() {
    try {
        const raw = localStorage.getItem(atAncillaryStorageKey.value);
        localAtAncillarySummary.value = raw ? JSON.parse(raw) : null;
    } catch {
        localAtAncillarySummary.value = null;
    }
}

function clearAtAncillaryLocalStorage() {
    localStorage.removeItem(atAncillaryStorageKey.value);
    localAtAncillarySummary.value = null;
}

/** Restore server-saved quote selections after a checkout reload or failed update. */
function hydrateQuoteAncillarySelections(items = []) {
    Object.keys(selectedExtras).forEach(key => delete selectedExtras[key]);
    Object.keys(extraCharges).forEach(key => delete extraCharges[key]);

    items.forEach(item => {
        const tripIdx = Number(item.trip_index);
        const journeyIdx = Number(item.journey_index);
        const segmentIdx = Number(item.segment_index);
        const travellerIdx = Number(item.passenger_id) - 1;
        const source = item.type === 'seat'
            ? seatLayout.value?.Trips?.[tripIdx]?.Journey?.[journeyIdx]?.Segments?.[segmentIdx]?.Seats
            : ssrData.value?.Trips?.[tripIdx]?.Journey?.[journeyIdx]?.Segments?.[segmentIdx]?.SSR;
        const option = source?.find(candidate => Number(
            item.type === 'seat' ? candidate?.SSID : candidate?.ID,
        ) === Number(item.provider_references?.ssid));

        if (!option) return;

        if (!selectedExtras[tripIdx]) selectedExtras[tripIdx] = {};
        if (!selectedExtras[tripIdx][item.type]) selectedExtras[tripIdx][item.type] = {};
        if (!selectedExtras[tripIdx][item.type][journeyIdx]) selectedExtras[tripIdx][item.type][journeyIdx] = {};
        if (!selectedExtras[tripIdx][item.type][journeyIdx][segmentIdx]) selectedExtras[tripIdx][item.type][journeyIdx][segmentIdx] = {};

        selectedExtras[tripIdx][item.type][journeyIdx][segmentIdx][travellerIdx] = {
            ...option,
            FUID: item.provider_references?.fuid,
            PaxID: item.provider_references?.pax_id,
            SSID: item.provider_references?.ssid,
        };

        if (!extraCharges[tripIdx]) extraCharges[tripIdx] = {};
        if (!extraCharges[tripIdx][item.type]) extraCharges[tripIdx][item.type] = {};
        if (!extraCharges[tripIdx][item.type][journeyIdx]) extraCharges[tripIdx][item.type][journeyIdx] = {};
        if (!extraCharges[tripIdx][item.type][journeyIdx][segmentIdx]) extraCharges[tripIdx][item.type][journeyIdx][segmentIdx] = {};
        extraCharges[tripIdx][item.type][journeyIdx][segmentIdx][travellerIdx] = ancillaryProviderAmount(option);
    });
}

/** Keep AT selections local; booking sends the mapped IDs in one request. */
async function syncAncillaryQuote() {
    return selectedAtBookingAncillaryItems();
}

const confirmSeatSelection = () => {
    const seatData = {
        selectedSeats: selectedSeats.value,
        totalCost: totalSeatsCost.value,
        segments: processedSeatMapData.value.map((segment, index) => ({
            segmentIndex: index,
            flightNumber: segment.FlightSegmentInfo['@attributes'].FlightNumber,
            departure: segment.FlightSegmentInfo.DepartureAirport['@attributes'].LocationCode,
            arrival: segment.FlightSegmentInfo.ArrivalAirport['@attributes'].LocationCode
        }))
    }

    //   store.dispatch("flight/" + PATCH_ANCILLARIES, {
    //     flight_provider: route?.query?.flight_provider,
    //     pnr: pnrData.value,
    //     selectedSeats: seatData,
    //   })
    closeSeatMap()
}
function patchAncillaryCharges() {
    if (String(route?.query?.flight_provider).toLowerCase() === 'at') {
        return Promise.resolve();
    }

    store.dispatch("flight/" + PATCH_ANCILLARIES, {
        flight_provider: route?.query?.flight_provider,
        pnr: pnrData.value,
        selectedExtras,
        extraCharges,
        selectedAncillaries: selectedAncillariesList.map(item => ({
            segIdx: item.segIdx,
            segmentRPH: ancillarySegments.value[item.segIdx]?.FlightSegmentInfo['@attributes'].RPH,
            pIdx: item.pIdx,
            TravelerRefNumber: getPassengerTravelerRef(item.pIdx),
            groupCode: item.groupCode,
            itemCode: item.itemCode,
            amount: item.amount,
            currency: item.currency
        }))
    });
}
function proceedToPayment() {
    patchAncillaryCharges();
    updateBookingAmount();

}
function updateBookingAmount() {
    const totalAmount = Number(lockedPriceQuote.value?.display_money?.amount ?? 0);
    amount.value = totalAmount;

    store.dispatch("flight/" + UPDATE_BOOKING_AMOUNT, {
        booking_id: bookingDetails?.value?.id,
        amount: totalAmount,
        add_ones_amount: addOnsAmount.value,
    })

}
const ancillaryGroups = computed(() => {
    // if (!ancillariesData.value?.AncillaryItemResponses?.AncillaryItemResponse?.AncillaryItemSets?.AncillaryItemSet) {
    //   return [];
    // }

    const sets = ancillariesData.value.AncillaryItemResponses.AncillaryItemResponse;
    return Array.isArray(sets) ? sets : [sets];
});

watch(ancillariesResponse, () => {
    router.push({
        name: "BookingsDetails", // Replace with the name of your route
        query: {
            flight_id: route.query.flight_id,
            booking_id: bookingDetails?.value?.id,
            pnr: pnrData?.value?.bookingId,
            flight_mode: route.query.flight_mode,
            booking_source: route.query.flight_source,
            flight_provider: route.query.flight_provider,
        }, // Pass relevant query parameters if needed
    });
})
// Function to fetch margins
const fetchMargins = async () => {
    await store.dispatch("airport/" + FETCH_AIRPORT_MARGINS);
};

// const flight = computed(() => store.getters["flight/flight"]);
const flight = ref(null);
const bookingStatusSetting = computed(
    () => store.getters["settings/bookingStatusSetting"],
);
const CustomerMargin = computed(
    () => store.getters["customerMargin/customerMargin"],
);

const countries = computed(() => {
    const countries = store.getters["country/countries"] || [];
    return countries.map((country) => ({
        value: country.name,
        label: country.name,
        code: country.code,
    }));
});

const selectedBaggage = ref([]);



const isLoading = computed(() => store.getters["flight/isLoading"]);
const loading = ref(true);
const scanning = ref(false);
const error = ref(null);

const mainContact = ref({
    email: user?.customer?.email,
    phone: user?.customer?.phone,
    phoneNationalNumber: "",
    phoneCountryCode: "PK",
    mobileCountryCode: "92",
    phoneValid: false,
    country: localStorage.getItem("country") || "",
});

const handlePhoneValidation = (phoneData) => {
    mainContact.value.phoneNationalNumber = phoneData.nationalNumber || "";
    mainContact.value.phoneCountryCode = phoneData.countryCode || "";
    mainContact.value.phoneValid = Boolean(phoneData.valid);
};

const handlePhoneCountryChange = (country) => {
    mainContact.value.phoneCountryCode = country?.iso2 || "";
    mainContact.value.mobileCountryCode = country?.dialCode || "";
};

const agencyContact = computed(() => ({
    email: "customer@gmail.com",
    phone: "1234567890",
}));

const travellers = ref([]);
const travellerIndex = ref(0);

// Saved travellers (manually saved, saved at checkout, or from past bookings)
const myTravellers = computed(() => store.getters["traveller/myTravellers"] || []);
const savedTravellerSelection = ref({});
const savingTravellerIndex = ref(null);

function getSavedTravellersForSlot(traveller) {
    return myTravellers.value.filter((saved) => {
        const type = saved.type || "ADT";
        if (traveller.type === "ADT") return !["CHD", "CNN", "INF"].includes(type);
        if (traveller.type === "CNN") return ["CHD", "CNN"].includes(type);
        return type === traveller.type;
    });
}

function savedTravellerLabel(saved) {
    return [saved.title, saved.first_name, saved.last_name].filter(Boolean).join(" ");
}

function fillTravellerFromSaved(index, savedId) {
    const saved = myTravellers.value.find((s) => String(s.id) === String(savedId));
    const t = travellers.value[index];
    if (!saved || !t) return;
    savedTravellerSelection.value[index] = savedId;
    t.title = saved.title || "";
    t.firstName = (saved.first_name || "").toUpperCase();
    t.lastName = (saved.last_name || "").toUpperCase();
    t.nationality = saved.nationality || "";
    t.documentType = saved.document_type || "passport";
    t.documentNo = saved.document_no || "";
    t.expiryDate = saved.expiry_date || "";
    t.issueCountry = saved.issue_country || saved.nationality || "";
    t.gender = saved.gender || "";
    t.dob = saved.dob || "";
}

function travellerPayload(t) {
    return {
        type: t.type,
        title: t.title,
        firstName: t.firstName,
        lastName: t.lastName,
        nationality: t.nationality,
        documentType: t.documentType,
        documentNo: t.documentNo,
        expiryDate: t.expiryDate,
        issueCountry: t.issueCountry,
        gender: t.gender,
        dob: t.dob,
    };
}

// Only travellers with at least a name can be saved; everything else is optional
// so a half-filled form is still kept for the next attempt.
const hasSavableName = (t) => !!(t.firstName?.trim() && t.lastName?.trim());

async function saveTravellerManually(index) {
    const t = travellers.value[index];
    if (!user_id.value) {
        toast.info("Please log in to save travellers.");
        return;
    }
    if (!t || !hasSavableName(t)) {
        toast.error("Enter first and last name before saving.");
        return;
    }
    savingTravellerIndex.value = index;
    try {
        await store.dispatch("traveller/" + SAVE_CHECKOUT_TRAVELLERS, { travellers: [travellerPayload(t)] });
        toast.success("Traveller saved");
    } catch (error) {
        toast.error(error.response?.data?.message || "Could not save traveller.");
    } finally {
        savingTravellerIndex.value = null;
    }
}

// Runs before the booking request so a failed booking never loses the entered
// details. Never blocks or fails the booking itself.
async function saveTravellersBeforeBooking() {
    if (!user_id.value) return;
    const savable = travellers.value.filter(hasSavableName).map(travellerPayload);
    if (!savable.length) return;
    try {
        await store.dispatch("traveller/" + SAVE_CHECKOUT_TRAVELLERS, { travellers: savable });
    } catch (error) {
        console.warn("Could not save travellers before booking", error);
    }
}

watch(user_id, (id) => {
    if (id) store.dispatch("traveller/" + FETCH_MY_TRAVELLERS);
}, { immediate: true });
const taxFees = ref(0);
const totalTaxFees = ref(0);
const totalBaseFare = ref(0);
const marginedAmount = ref(0);
const progress = ref(0);
const passportData = ref(null);
const errorMessage = ref(null);
const originalImage = ref(null);
const croppedImage = ref(null);
const isSubmitting = ref(false);
const globalError = ref("");
const errors = reactive({
    mainContact: {
        email: "",
        phone: "",
    },
    travellers: [],
});

watch(user, (newUser) => {
    mainContact.value.email = newUser?.customer?.email || "";
    mainContact.value.phone = newUser?.customer?.phone || "";
});
const initializeTravellers = () => {
    // Check if we have detailed passenger info

    // Parse query params
    const adults = parseInt(route.query.adults || 0);
    const childs = parseInt(route.query.children || 0);
    const infants = parseInt(route.query.infants || 0);
    watch(
        travellers,
        (newTravellers) => {
            newTravellers.forEach((traveller) => {
                if (traveller.type === "ADT" && traveller.cnic) {
                    traveller.cnic = formatCnic(traveller.cnic);
                }
            });
        },
        { deep: true }
    );

    // CNIC formatter function
    function formatCnic(value) {
        // Remove all non-digit characters
        value = value.replace(/\D/g, "");

        // Apply CNIC format: 5-7-1 digits
        if (value.length > 5 && value.length <= 12) {
            value = value.replace(/(\d{5})(\d+)/, "$1-$2");
        } else if (value.length > 12) {
            value = value.replace(/(\d{5})(\d{7})(\d+)/, "$1-$2-$3");
        }

        // Limit to CNIC max length (15 including hyphens)
        return value.substring(0, 15);
    }

    // Helper to create a traveler object
    const createTraveler = (type) => ({
        type,
        isOpen: false,
        title: "",
        firstName: "",
        lastName: "",
        nationality: "",
        documentType: "passport",
        documentNo: "",
        cnic: "",
        expiryDate: "",
        issueCountry: "",
        state: "",
        city: "",
        dob: "",
        isOpenCountryDropdown: false,
        isOpenIssueCountryDropdown: false,
        gender: "",
        showAncillaries: false,
    });

    // Generate travelers from query parameters
    travellers.value = [
        ...Array(adults).fill().map(() => createTraveler("ADT")),
        ...Array(childs).fill().map(() => createTraveler("CNN")),
        ...Array(infants).fill().map(() => createTraveler("INF")),
    ];


    // Initialize errors array for all travelers
    errors.travellers = travellers.value.map(() => ({
        title: "",
        firstName: "",
        lastName: "",
        nationality: "",
        documentType: "",
        documentNo: "",
        expiryDate: "",
        issueCountry: "",
        state: "",
        city: "",
        dob: "",
        gender: "",
    }));
};
// Keep the issuing country in sync on the initial nationality selection, like
// the other flight checkouts.  Do not use a deep watcher here: it would
// overwrite a traveller's separately selected issuing country on every edit.
const setNationality = (traveller, value) => {
    traveller.nationality = value;
    traveller.issueCountry = value;
};
const getErrorPath = (path) => {
    const parts = path.split(".");
    let current = errors;

    for (const part of parts) {
        if (current[part] === undefined) {
            return "";
        }
        current = current[part];
    }

    return current;
};
function fetchCustomerSettings() {
    store.dispatch("customer/" + FETCH_CUSTOMER_SETTINGS)
}

// Validation functions
const validateEmail = (email) => {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
};

const validatePhone = (phone) => {
    // Basic phone validation - adjust as needed for your requirements
    const phoneRegex = /^\+?[0-9\s\-()]{8,20}$/;
    return phoneRegex.test(phone);
};

const validateDate = (date) => {
    if (!date) return false;

    const selectedDate = new Date(date);
    return !isNaN(selectedDate.getTime());
};

const validateExpiryDate = (date) => {
    if (!validateDate(date)) return false;

    const today = new Date();
    const expiryDate = new Date(date);

    // Document should not be expired
    return expiryDate > today;
};

const validateDob = (dob, type) => {
    if (!validateDate(dob)) return false;

    // Date of birth cannot be in the future
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const birthDate = new Date(dob);
    birthDate.setHours(0, 0, 0, 0);
    if (birthDate > today) return false;

    // Age limits per passenger type (same rules the calendar enforces)
    return isTravellerDobValid(dob, type);
};
// Main validation function
const validateForm = () => {
    let isValid = true;

    // Reset all errors
    globalError.value = "";
    errors.mainContact.email = "";
    errors.mainContact.phone = "";

    errors.travellers.forEach((traveller) => {
        Object.keys(traveller).forEach((key) => {
            traveller[key] = "";
        });
    });
    // Validate main contact
    if (!mainContact.value.email) {
        errors.mainContact.email = "Email is required";
        isValid = false;
    } else if (!validateEmail(mainContact.value.email)) {
        errors.mainContact.email = "Please enter a valid email address";
        isValid = false;
    }

    if (!mainContact.value.phone) {
        errors.mainContact.phone = "Phone number is required";
        isValid = false;
    } else if (!mainContact.value.phoneValid && !validatePhone(mainContact.value.phone)) {
        errors.mainContact.phone = "Please enter a valid phone number";
        isValid = false;
    }

    // Validate travellers
    travellers.value.forEach((traveller, index) => {
        if (!traveller.title) {
            errors.travellers[index].title = "Title is required";
            isValid = false;
        }

        if (!traveller.firstName) {
            errors.travellers[index].firstName = "First name is required";
            isValid = false;
        }

        if (!traveller.lastName) {
            errors.travellers[index].lastName = "Last name is required";
            isValid = false;
        }

        if (!traveller.nationality) {
            errors.travellers[index].nationality = "Nationality is required";
            isValid = false;
        } else if (traveller.nationality.length !== 2) {
            errors.travellers[index].nationality = "Nationality must be 2 characters (e.g., PK)";
            isValid = false;
        }
        if (!traveller.issueCountry) {
            errors.travellers[index].issueCountry = "Issue country is required";
            isValid = false;
        } else if (traveller.issueCountry.length !== 2) {
            errors.travellers[index].issueCountry = "Issue country must be 2 characters (e.g., PK)";
            isValid = false;
        }

        if (!traveller.gender) {
            errors.travellers[index].gender = "Gender is required";
            isValid = false;
        }

        if (!traveller.dob) {
            errors.travellers[index].dob = "Date of birth is required";
            isValid = false;
        } else if (!validateDob(traveller.dob, traveller.type)) {
            errors.travellers[index].dob =
                `Invalid date of birth for ${traveller.type}`;
            isValid = false;
        }

        if (!traveller.documentType) {
            errors.travellers[index].documentType = "Document type is required";
            isValid = false;
        }

        if (!traveller.documentNo) {
            errors.travellers[index].documentNo = "Document number is required";
            isValid = false;
        }

        if (!traveller.expiryDate) {
            errors.travellers[index].expiryDate = "Expiry date is required";
            isValid = false;
        } else if (!validateExpiryDate(traveller.expiryDate)) {
            errors.travellers[index].expiryDate =
                "Document must not be expired";
            isValid = false;
        }


    });

    return isValid;
};
function handleConfirmDialogOpen() {
    if (agentLedger?.value.balance < amount?.value || agentLedger?.value.balance == 0) {
        isLowBalanceDialogOpen.value = true;
        toast
        return;
    }
    if (!validateForm()) {
        globalError.value =
            "Please fix the errors in the form before submitting";
        // Scroll to the top to show the global error
        window.scrollTo({ top: 0, behavior: "smooth" });
        return;
    }




    isConfirmDialogOpen.value = true;
}
function fetchAgentLedger() {
    if (user_id.value) {
        try {
            store.dispatch(`ledger/${FETCH_AGENT_LEDGER}`, {
                userId: user_id.value,
            });
            loading.value = false;
        } catch (err) {
            error.value = "Failed to load user data. Please try again.";
            loading.value = false;
        }
    } else {
        error.value = "No user ID provided.";
        loading.value = false;
    }
}
const showBookingPreview = () => {
    if (!termsAccepted.value) {
        globalError.value = "Please accept the agreement before continuing";
        return;
    }

    if (!validateForm()) {
        globalError.value = "Please fix the errors in the form before proceeding";
        window.scrollTo({ top: 0, behavior: "smooth" });
        return;
    }
    showPreview.value = true;
    window.scrollTo({ top: 0, behavior: "smooth" });
};

const backToForm = () => {
    showPreview.value = false;
};

const completeBookingFromPreview = () => {
    paymentMethod.value = 'card';
    openPaymentDialog();
};

function fetchBookingStatus() {
    store.dispatch("settings/" + FETCH_BOOKING_STATS_SETINGS);
}

/** Load AT ancillary options once for each locked quote and provider TUI. */
async function fetchAncillaries({ force = false } = {}) {
    // Hakimi supports Search → Reprice → Book only; it has no SSR/seat/baggage
    // ancillary endpoint in the test API.
    if (isHakimiCheckout.value) {
        return;
    }

    const quoteId = route?.query?.quote_id;
    const providerTui = providerPricing.value?.tui;
    const fetchKey = quoteId && providerTui ? `${quoteId}:${providerTui}` : null;

    if (!fetchKey || isAncillaryOptionsLoading.value) {
        return;
    }

    if (!force && lastAncillaryFetchKey.value === fetchKey) {
        return;
    }

    isAncillaryOptionsLoading.value = true;
    const body = {
        ref_id: providerTui,
        // Free SSR is retrieved separately with this original search TUI;
        // paid SSR continues to use providerPricing.tui above.
        search_tui: flight?.value?.provider?.TUI,
        fareType: providerPricing.value?.fare_type || flight?.value?.provider?.fare_type,
        currency_code: lockedPriceQuote.value?.display_money?.currency,
        legs: flight?.value?.leg?.flights
            .map(flightItem => {
                // Match fare from selectedFares.value
                const selectedFare = flightItem.fares.find(fare =>
                    selectedFares.value.includes(fare.ref_id)
                );

                if (selectedFare) {
                    return {
                        Index: flightItem?.flight_index,
                        selectedFare:selectedFare
                    };
                }
                return null;
            })
            .filter(item => item !== null)
    };
    try {
        const response = await store.dispatch("flight/" + FETCH_ANCILLARIES, {
            flight_provider: route?.query.flight_provider,
            quote_id: quoteId,
            body: body,
        });

        if (response?.quote) {
            lastAncillaryFetchKey.value = fetchKey;
            lockedPriceQuote.value = response.quote;
            hydrateQuoteAncillarySelections(response.quote.ancillary_items);
        }
    } finally {
        isAncillaryOptionsLoading.value = false;
    }
}
watch(
    () => providerPricing.value?.tui,
    (providerTui) => {
        if (providerTui) {
            fetchAncillaries();
        }
    },
    { immediate: true },
);

watch(ancillaries, () => {
    showAncillariesTab.value = true;
})

function fetchCustomerMarginValues() {
    store.dispatch("customerMargin/" + FETCH_CUSTOMER_MARGIN);
}


function fetchCountry(country) {

    store.dispatch("country/" + FETCH_COUNTRIES, {
        searchQuery: country,
    });
}


function fetchFlight() {
    // store.dispatch("flight/" + FETCH_FLIGHT, {
    //     flight_id: route.query.flight_id,
    //     price_margin: route.query.price_margin,
    //     supplier: route.query.supplier,
    // }).then(() => {
    // });
    let selectedFlight;
    selectedFlight = localStorage.getItem("selectedFlight");
    flight.value = JSON.parse(selectedFlight);
    initializeSelectedSeat();

}

/** Load the trusted quote created from the selected search fare. */
async function fetchLockedPriceQuote() {
    const quoteId = route.query.quote_id;

    if (!quoteId) {
        lockedPriceQuoteError.value = "A valid flight quote is required.";
        isLockedPriceQuoteLoading.value = false;
        return;
    }

    isLockedPriceQuoteLoading.value = true;
    lockedPriceQuoteError.value = null;
    const requestStartedAt = Date.now();

    try {
        const response = await apiService.get("/flight-quotes/" + quoteId);
        lockedPriceQuote.value = response.data;

        if (
            !response.data?.display_money?.currency
            || !Number.isFinite(Number(response.data?.display_money?.amount))
        ) {
            lockedPriceQuoteError.value = "The latest flight price is unavailable.";
        } else {
            startCountdown(
                response.data.expires_at,
                response.data.server_now,
                requestStartedAt,
            );
        }
    } catch (error) {
        if (error.response?.status === 422) {
            expireQuote();
            return;
        }

        lockedPriceQuoteError.value =
            error.response?.data?.message || "Unable to load the latest flight price.";
        console.error("Unable to load the locked flight quote.", error);
    } finally {
        isLockedPriceQuoteLoading.value = false;
    }
}

const appliedCoupon = computed(() => lockedPriceQuote.value?.coupon ?? null);
const couponSavedText = computed(() => (
    appliedCoupon.value ? formatConvertedMoney(appliedCoupon.value.display_money) : ""
));
const isCouponLocked = computed(() => (
    !isLockedCheckoutTotalReady.value || isSubmitting.value || isAncillaryOptionsLoading.value
));

/** Format a converted money object, with legacy raw-price fallback. */
function formatConvertedMoney(money, fallbackAmount = 0) {
    if (money?.currency && Number.isFinite(Number(money.amount))) {
        return formatAmountWithCurrency(money.amount, money.currency);
    }

    return formatAmount(fallbackAmount);
}

/** Format a selected fare with Hakimi's locked quote after its authoritative Reprice call. */
function formatSelectedFareMoney(fare) {
    if (isHakimiCheckout.value && lockedPriceQuote.value?.display_money) {
        return formatConvertedMoney(lockedPriceQuote.value.display_money);
    }

    return formatConvertedMoney(
        fare?.selling_display_money ?? fare?.display_money,
        calculateTotalFare(fare),
    );
}

/** Reprice guarantees Hakimi's total, not an itemized tax split. */
function formatSelectedFareTaxes(fare) {
    if (isHakimiCheckout.value) {
        return "Included in total";
    }

    return formatAmount(calculateTaxes(fare));
}

/** Selected fares across every leg, shown as one combined fare. */
const checkoutSelectedFares = computed(() =>
    (flight.value?.leg?.flights ?? []).flatMap((leg) =>
        (leg?.fares ?? []).filter((fare) => selectedFares.value?.includes(fare.ref_id)),
    ),
);

/** Sum the outbound and return fares; AT combined return fares are usually 0. */
function formatSelectedFaresMoney(fares) {
    if (isHakimiCheckout.value) {
        return formatSelectedFareMoney(fares[0]);
    }

    return formatConvertedMoney(
        sumMoney(fares.map((fare) => fare?.selling_display_money ?? fare?.display_money)),
        fares.reduce((sum, fare) => sum + calculateTotalFare(fare), 0),
    );
}

function formatSelectedFaresTaxes(fares) {
    if (isHakimiCheckout.value) {
        return "Included in total";
    }

    return formatAmount(fares.reduce((sum, fare) => sum + calculateTaxes(fare), 0));
}

/** Return the provider amount used only for the later AT booking request. */
function ancillaryProviderAmount(item) {
    return Number(item?.provider_money?.amount ?? 0);
}

/** Free Type-2 SSR lines are fare inclusions, not purchasable extra baggage. */
function paidBaggageSsrs(segment) {
    return (segment?.SSR ?? []).filter((ssr) => {
        if (String(ssr?.Type) !== "2") return false;

        return Number(
            ssr?.provider_money?.amount
            ?? ssr?.SSRNetAmount
            ?? ssr?.Charge
            ?? 0,
        ) > 0;
    });
}

/** Format an ancillary using the converted checkout amount. */
function formatAncillaryMoney(item) {
    return formatConvertedMoney(item?.display_money);
}

/** Sum selected extras in the checkout display currency for UI-only price details. */
function formatExtrasDisplayMoney(tripIdx = null) {
    if (tripIdx === null && localAtAncillarySummary.value) {
        return formatConvertedMoney({
            amount: localAtAncillarySummary.value.display_amount,
            currency: localAtAncillarySummary.value.currency,
        });
    }

    const money = tripIdx === null
        ? lockedPriceQuote.value?.ancillary_money?.display_money
        : lockedPriceQuote.value?.ancillary_totals_by_trip?.[tripIdx]?.display_money;

    return formatConvertedMoney(money);
}

/** Return the checkout total only when a converted, locked quote is available. */
function formatLockedCheckoutTotal() {
    if (isQuoteExpired.value) {
        return "Search expired";
    }

    if (isLockedPriceQuoteLoading.value) {
        return "Loading price...";
    }

    if (lockedPriceQuoteError.value) {
        return "Price unavailable";
    }

    if (isAncillaryPricingUpdating.value) {
        return "Updating price...";
    }

    if (!localCheckoutDisplayMoney.value) {
        return "Price unavailable";
    }

    return formatConvertedMoney(localCheckoutDisplayMoney.value);
}

function parsePnrResponse() {
    try {
        const pnrResponseString = bookingDetails?.value?.pnr_response;

        if (pnrResponseString) {
            pnrData.value = JSON.parse(pnrResponseString);
            try { sooperResponse.value = JSON.parse(booking.sooper_response || null); } catch { }

        } else {
            pnrData.value = null;
        }
    } catch (e) {
        console.error("Failed to parse pnr_response:", e);
        pnrData.value = null;
    }
}

const openPaymentDialog = async () => {
    amount.value = Number(lockedPriceQuote.value?.display_money?.amount ?? 0);
    showPaymentDialog.value = true;
    await nextTick(); // Wait for DOM to update

    if (!stripe.value || !cardElement.value) {
        await initializeStripe(); // Ensure Stripe is initialized
    }

    const container = document.getElementById('card-element');
    if (container && !container.hasChildNodes()) {
        cardElement.value.mount('#card-element');
    } else if (!container) {
        console.error('Card element container not found');
        toast.error('Payment form not available. Please try again.');
        showPaymentDialog.value = false; // Close dialog to prevent broken UI
    }
};
// Close payment dialog
const closePaymentDialog = () => {
    showPaymentDialog.value = false;
    paymentError.value = '';
    if (cardElement.value) {
        cardElement.value.unmount(); // Unmount to avoid duplicate mounting issues
        cardElement.value.clear(); // Clear card input
    }
};
const handlePayment = async () => {
    if (!stripe.value || !cardElement.value) {
        toast.error('Payment form not ready. Please try again.');
        return;
    }

    amount.value = Number(lockedPriceQuote.value?.display_money?.amount ?? 0);
    processing.value = true;

    try {
        const payload = {
            amount: Math.round(amount.value * 100), // Stripe requires amount in the smallest currency unit
            currency: 'sar',
        };

        const response = await store.dispatch('flight/' + SEND_PAYMENT_REQUEST, payload);


        clientSecret.value = response?.clientSecret;
        if (!clientSecret.value) {
            throw new Error('No client secret received from server');
        }


        await confirmCardPayment();
    } catch (error) {
        console.error('Payment request error:', error);
        toast.error('Failed to initiate payment. Please try again.');
        processing.value = false;
    }
};
const confirmCardPayment = async () => {
    if (!stripe.value || !cardElement.value || !clientSecret.value) {
        toast.error('Payment form not ready.');
        processing.value = false;
        return;
    }

    processing.value = true;

    try {
        const result = await stripe.value.confirmCardPayment(clientSecret.value, {
            payment_method: {
                card: cardElement.value,
                billing_details: {
                    email: mainContact.value.email,
                    phone: mainContact.value.phone,
                },
            },
        });

        if (result.error) {
            paymentError.value = result.error.message;
            toast.error(result.error.message);
        } else if (result.paymentIntent.status === 'succeeded') {
            toast.success('Payment successful!');
            showPaymentDialog.value = false;
            cardElement.value.clear();
            saveBooking();
        }
    } catch (error) {
        console.error('Payment confirmation error:', error);
        toast.error('Payment failed. Please try again.');
    } finally {
        processing.value = false;
    }
};
function submitBookingConfirmation() {
    isConfirmBookingOpen.value = false;
    handlePaymentMethod('hold');
}
function handlePaymentMethod(type) {
    if (isSubmitting.value) return;

    if (!isLockedCheckoutTotalReady.value) {
        toast.error(formatLockedCheckoutTotal());
        return;
    }

    if (!validateForm()) {
        globalError.value =
            "Please fix the errors in the form before submitting";
        window.scrollTo({ top: 0, behavior: "smooth" });
        return;
    }
    if (type === 'pay') {
        paymentMethod.value = 'pay';
        if (isPaymentMethodsVisible.value == true) {
            isPaymentMethodsVisible.value = false;
        } else {
            isPaymentMethodsVisible.value = true;
        }
    } else if (type == 'hold') {
        paymentMethod.value = 'hold';
        // isConfirmDialogOpen.value = true;
        saveBooking();
    } else if (type == 'card') {
        paymentMethod.value = 'card';
        openPaymentDialog();

    }
}
const initializeStripe = async () => {
    try {
        if (stripe.value) {
            return;
        }

        stripe.value = await loadStripe(publicKey.value);
        if (!stripe.value) {
            console.error('loadStripe returned null');
            throw new Error('Failed to initialize Stripe: loadStripe returned null');
        }

        elements.value = stripe.value.elements();
        if (!cardElement.value) {
            cardElement.value = elements.value.create('card', {
                style: {
                    base: {
                        padding: '10px',
                        fontSize: '16px',
                        color: '#32325d',
                        fontFamily: '"Helvetica Neue", Helvetica, sans-serif',
                        '::placeholder': { color: '#aab7c4' },
                    },
                    invalid: { color: '#fa755a' },
                },
                classes: { base: 'p-3 border rounded bg-white shadow-sm', invalid: 'border-red-500' },
            });

            // Attach change event listener
            cardElement.value.on('change', (event) => {
                paymentError.value = event.error ? event.error.message : '';
            });
        }
    } catch (error) {
        console.error('Stripe initialization error:', error);
        toast.error('Failed to initialize payment system. Please try again.');
    }
};
function confirmBooking() {
    error.value = '';
    isConfirmDialogOpen.value = false;

    store.dispatch("flight/" + CONFIRM_BOOKING, {
        pnr: bookingDetails?.value[0]?.pnr,
        bookingId: bookingDetails?.value?.id,
        booking_uuid: pnrData.value?.data?.uuid,
        booking_status: paymentMethod.value === 'hold' ? 'booked' : ['pay', 'card'].includes(paymentMethod.value) ? 'ticketed' : 'booked',
        booking_source: route.query.flight_source,
        amount: parseFloat(pnrData?.value?.data?.billable_price).toFixed(2),
    }).then(() => {
        isDisabled.value = false;
    });

}

async function saveBooking(type) {
    try {
        if (!isLockedCheckoutTotalReady.value) {
            globalError.value = formatLockedCheckoutTotal();
            return;
        }

        if (!validateForm()) {
            globalError.value = "Please fix the errors in the form before submitting";
            window.scrollTo({ top: 0, behavior: "smooth" });
            return;
        }
        // // ✅ Wait for ancillary charges to finish before continuing
        // if (ancillaries.value) {
        //     await patchAncillaryCharges();
        // }

        isConfirmDialogOpen.value = false
        isSubmitting.value = true;
        currentState.value = 0;

        if (paymentMethod.value === "pay" || paymentMethod.value === "card") {
            isOpen.value = true;
        }

        globalError.value = "";

        await saveTravellersBeforeBooking();

        const savedMarginBreakdown = getSavedMarginBreakdown();
        if (selectedAtBookingAncillaryItems().length || !localAtAncillarySummary.value) {
            syncAtAncillaryLocalStorage();
        }
        amount.value = Number(localCheckoutDisplayMoney.value?.amount ?? lockedPriceQuote.value?.display_money?.amount ?? 0);

        await store.dispatch("flight/" + SAVE_BOOKING, {
            // The booking API requires a contact country. For B2C AT bookings,
            // use the lead traveller's selected nationality as that country.
            main_contact: {
                ...mainContact.value,
                country: String(travellers.value[0]?.nationality || mainContact.value.country || "").toUpperCase(),
            },
            travellers: travellers.value,
            agency_contact: agencyContact.value,
            agent_id: user_id?.value || null,
            agency_mobile: user.value?.phone || "00000",
            agency_email: user?.value?.email || "support@Jetze.pk",
            agent_markup: savedMarginBreakdown.customerMarkupTotal,
            agent_discount: savedMarginBreakdown.customerDiscountTotal,
            agent_margin: savedMarginBreakdown.otherChargesTotal,
            airportMargin: savedMarginBreakdown.airportMarginTotal,
            flight_id : route.query.flight_id,
            booking_status_setting: bookingStatusSetting?.value.bookingStatus,
            flight_source: route?.query.flight_source,
            flight_mode: "B2C",
            flight_provider: route?.query.flight_provider,
            quote_id: route?.query.quote_id,
            selected_at_ancillaries: selectedAtBookingAncillaryItems({ includeStored: true }),
            type: paymentMethod.value || type,
            paymentMethod: paymentMethod.value || type,
            booking_status:
                paymentMethod.value === "hold"
                    ? "booked"
                    : paymentMethod.value === "pay"
                        ? "ticketed"
                        : paymentMethod.value === "card"
                            ? "booked"
                            : "booked",
            // body: quote.value,
        });

    } catch (error) {
        console.error("Error saving booking data:", error);
        globalError.value = "Failed to save booking. Please try again.";
        window.scrollTo({ top: 0, behavior: "smooth" });
    } finally {
        isSubmitting.value = false;
    }
}

const closeDialogue = () => {
    isOpen.value = false;
    clearAtAncillaryLocalStorage();

    router.push({
        name: "CustomerPaymentView", // Replace with the name of your route
        query: {
            flight_id: route.query.flight_id,
            booking_source: route.query.flight_source,
            flight_mode: route.query.flight_mode,
            flight_provider: route.query.flight_provider,
        }, // Pass relevant query parameters if needed
    });
};

watch(bookingDetails, () => {
    if (paymentMethod.value === 'pay') {
        currentState.value = 1;
        parsePnrResponse();
        confirmBooking();
    } else if (paymentMethod.value === 'card') {
        currentState.value = 1;
        parsePnrResponse();
        confirmBooking();
    }
    else if (paymentMethod.value === 'hold') {
        parsePnrResponse();
        // fetchAncillaries();
        clearAtAncillaryLocalStorage();
        router.push({
            name: "CustomerPaymentView", // Replace with the name of your route
            query: {
                flight_id: route.query.flight_id,
                booking_id: bookingDetails?.value?.id,
                pnr: bookingDetails?.value?.itinerary_ref,
                flight_mode: route.query.flight_mode,
                booking_source: route.query.flight_source,
                flight_provider: route.query.flight_provider,
            }, // Pass relevant query parameters if needed
        });

    }


})

watch(isLoading, () => {
    if (isLoading.value == false) {

        currentState.value = 2;


    }
});
const closeSeatMap = () => {
    isSeatMapOpen.value = false
}
// Helper methods for the ancillaries tab
const getPassengerSeatsSummary = (pIdx) => {
    const travelerRef = getPassengerTravelerRef(pIdx);
    if (!travelerRef) return null;

    const seats = [];
    processedSeatMapData.value.forEach(segment => {
        const segmentRPH = segment.FlightSegmentInfo['@attributes'].RPH;
        const key = `${segmentRPH}-${travelerRef}`;
        if (selectedSeats.value[key]) {
            seats.push(`${selectedSeats.value[key].row}${selectedSeats.value[key].seat}`);
        }
    });

    return seats.length > 0 ? seats.join(', ') : null;
};

const calculatePassengerExtrasTotal = (pIdx) => {
    return selectedAncillariesList
        .filter(item => item.pIdx === pIdx)
        .reduce((sum, item) => sum + item.amount, 0);
};

const getPassengerIndexFromKey = (key) => {
    const parts = key.split('-');
    return parts.length > 1 ? parseInt(parts[1]) : 0;
};

const getSegmentFromKey = (key) => {
    const parts = key.split('-');
    return parts.length > 0 ? parts[0] : '1';
};

const getPassengerByIndex = (index) => {
    if (!pnrData.value?.Body?.AirBookResponse?.AirBookResult?.AirReservation?.TravelerInfo?.AirTraveler) return null;

    const travelers = pnrData.value.Body.AirBookResponse.AirBookResult.AirReservation.TravelerInfo.AirTraveler;
    return Array.isArray(travelers) ? travelers[index] : travelers;
};

const confirmAllSelections = () => {
    // Close the ancillaries tab and return to preview
    showAncillariesTab.value = false;
};

// Add this to your existing methods
const allPassengersHaveSeats = computed(() => {
    if (!passengers.value?.length) return false;

    for (let pIdx = 0; pIdx < passengers.value.length; pIdx++) {
        const travelerRef = getPassengerTravelerRef(pIdx);
        if (!travelerRef) return false;

        const hasSeatInAllSegments = processedSeatMapData.value.every(segment => {
            const segmentRPH = segment.FlightSegmentInfo['@attributes'].RPH;
            const key = `${segmentRPH}-${travelerRef}`;
            return selectedSeats.value[key] !== undefined;
        });

        if (!hasSeatInAllSegments) return false;
    }
    return true;
});


function calculateBaseFare(fare) {
    const basePrice = parseFloat(fare?.base_price) || 0;

    const airlineMargin = calculateFareMargin(
        basePrice,
        fare?.margin_amount,
        fare?.margin_type,
        fare?.amount_type
    );

    const customerMargin = calculateCustomerMarginAmount(
        basePrice,
        CustomerMargin?.value
    );

    typeMargin.value = calculateTypeMargin(
        user.value,
        airportMargins.value,
    );

    const perPassenger =
        airlineMargin + customerMargin;

    const total =
        perPassenger * passengerCount.value +
        typeMargin.value * passengerCount.value;

    return basePrice;
}


function calculateTaxes(fare) {
    return (
        parseFloat(fare?.taxes || 0) +
        parseFloat(fare?.surchage || 0) +
        parseFloat(fare?.fees || 0) +
        parseFloat(fare?.service_charges || 0) +
        parseFloat(fare?.ancillaries_charges || 0)
    );
}

const calculateCustomerMargin = (price) => {
    const margin = calculateCustomerMarginAmount(price, CustomerMargin?.value);
    customerMarginAmt.value = margin;
    return margin;
};
const calculateFareMargin = (basePrice, marginAmount, marginType, amountType) => {
    const price = parseFloat(basePrice) || 0;
    let margin = 0;

    if (marginType === "discount") {
        if (amountType === "percent") {
            margin = -((price * (parseFloat(marginAmount) || 0)) / 100);
        } else {
            margin = -(parseFloat(marginAmount) || 0);
        }
    } else if (marginType === "markup") {
        // Margin can be percent or amount
        if (amountType === "percent") {
            margin = (price * (parseFloat(marginAmount) || 0)) / 100;
        } else {
            margin = parseFloat(marginAmount) || 0;
        }
    }
    return margin;
};
function calculateTotalFare(fare) {
    const customerMargin = parseFloat(calculateCustomerMargin(
        fare.base_price,
    ));
    const typeMargin = parseFloat(calculateTypeMargin(
        user.value,
        airportMargins.value,
    )) * passengerCount.value;

    const airlineMargin = calculateFareMargin(
        fare.base_price,
        fare.margin_amount,
        fare.margin_type,
        fare.amount_type
    );
    const billable = fare.base_price + parseFloat(fare.surchage || 0) + parseFloat(fare.taxes || 0) + parseFloat(fare.fees || 0) + parseFloat(fare.service_charges || 0) + parseFloat(fare.ancillaries_charges || 0) + (parseFloat(airlineMargin) * passengerCount.value) + (parseFloat(typeMargin) * passengerCount.value);

    const total = billable + (customerMargin * passengerCount.value);
    return total;
}
function calculateGrandTotal() {
    let total = 0;
    let hasSelectedFare = false;

    flight?.value?.leg?.flights?.forEach((flight, index) => {
        flight?.fares?.forEach(fare => {
            if (selectedFares.value.includes(fare.ref_id)) {
                hasSelectedFare = true;
                total += calculateTotalFare(fare) + getExtrasTotal(index);
            }
        });
    });

    if (hasSelectedFare) {
        total += parseFloat(CustomerMargin?.value?.other_charges || 0);
    }

    return total;
}

function getSelectedFareItems() {
    const selectedItems = [];

    flight?.value?.leg?.flights?.forEach((flightItem) => {
        flightItem?.fares?.forEach((fare) => {
            if (selectedFares.value.includes(fare.ref_id)) {
                selectedItems.push(fare);
            }
        });
    });

    return selectedItems;
}

function getSavedMarginBreakdown() {
    const selectedFareItems = getSelectedFareItems();
    const passengerTotal = Number(passengerCount.value || 0);
    const airportMarginPerPassenger = parseFloat(
        calculateTypeMargin(user.value, airportMargins.value) || 0
    );
    const otherChargesTotal = parseFloat(CustomerMargin?.value?.other_charges || 0);

    let customerMarkupTotal = 0;
    let customerDiscountTotal = 0;

    selectedFareItems.forEach((fare) => {
        const customerMarginPerPassenger = parseFloat(
            calculateCustomerMarginAmount(fare.base_price, CustomerMargin?.value)
        );

        if (customerMarginPerPassenger >= 0) {
            customerMarkupTotal += customerMarginPerPassenger * passengerTotal;
        } else {
            customerDiscountTotal += Math.abs(customerMarginPerPassenger) * passengerTotal;
        }
    });

    return {
        customerMarkupTotal,
        customerDiscountTotal,
        airportMarginTotal: airportMarginPerPassenger * passengerTotal * selectedFareItems.length,
        otherChargesTotal,
    };
}



const triggerFileUpload = (index) => {
    const input = document.getElementById(`passport-upload-${index}`)
    input?.click()
}


const handlePassportUpload = async (e, index) => {



    travellerIndex.value = index;
    const traveller = travellers.value[index];
    // Set the current traveller index
    const file = e.target.files[0];
    traveller.passportImage = file;

    if (file) {
        originalImage.value = URL.createObjectURL(file);
        resizeAndProcessImage(file);
    }
};

const resizeAndProcessImage = (file) => {
    const img = new Image();
    img.src = URL.createObjectURL(file);
    img.onload = () => {
        const canvas = document.createElement("canvas");
        const ctx = canvas.getContext("2d");

        const targetWidth = 579;
        const targetHeight = 404;
        const aspectRatio = img.width / img.height;
        let newWidth, newHeight;

        if (aspectRatio > targetWidth / targetHeight) {
            newWidth = targetWidth;
            newHeight = Math.round(targetWidth / aspectRatio);
        } else {
            newHeight = targetHeight;
            newWidth = Math.round(targetHeight * aspectRatio);
        }

        canvas.width = targetWidth;
        canvas.height = targetHeight;
        ctx.fillStyle = "#ffffff";
        ctx.fillRect(0, 0, targetWidth, targetHeight);
        ctx.drawImage(
            img,
            (targetWidth - newWidth) / 2,
            (targetHeight - newHeight) / 2,
            newWidth,
            newHeight
        );

        cropAndScan(canvas);
    };
};

const cropAndScan = (canvas) => {
    const ctx = canvas.getContext("2d");
    const mrzHeight = canvas.height * 0.3;
    const mrzCanvas = document.createElement("canvas");
    const mrzCtx = mrzCanvas.getContext("2d");
    mrzCanvas.width = canvas.width;
    mrzCanvas.height = mrzHeight;

    mrzCtx.drawImage(
        canvas,
        0, canvas.height - mrzHeight, canvas.width, mrzHeight,
        0, 0, canvas.width, mrzHeight
    );

    croppedImage.value = mrzCanvas.toDataURL("image/png");

    mrzCanvas.toBlob(blob => {
        scanWithTesseract(blob);
    }, "image/png");
};

const scanWithTesseract = async (imageBlob) => {
    scanning.value = true;
    progress.value = 0;

    try {
        const baseURL = window.location.origin;

        const result = await Tesseract.recognize(imageBlob, "eng", {
            tessedit_char_whitelist: "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789<",
            logger: m => {
                if (m.status === "recognizing text") {
                    progress.value = Math.round(m.progress * 100);
                }
            }
        });


        let text = result.data.text.toUpperCase();

        // 🔹 Step 1: Fix long "LL" runs → "<"
        text = text.replace(/L{2,}/g, match => "<".repeat(match.length));

        // 🔹 Step 2: Fix "C L C" patterns → <<< 
        text = text.replace(/C+L+C+/g, "<".repeat(3));

        // 🔹 Step 3: Convert single C → <
        text = text.replace(/C/g, "<");

        // 🔹 Step 4: Fix common country code misreads (5AU → SAU, 0 → O, etc.)
        text = text.replace(/\b5([A-Z]{2})\b/g, "S$1");
        text = text.replace(/\b0([A-Z]{2})\b/g, "O$1");

        // 🔹 Step 5: Fix numbers misread as letters and vice versa
        text = text
            .replace(/O(?=\d)/g, '0')     // O before digit → 0
            .replace(/(?<=\d)O/g, '0')    // O after digit → 0
            .replace(/(?<=\d)I(?=\d)/g, '1'); // I between digits → 1

        // 🔹 Step 6: Remove invalid characters (keep MRZ set)
        text = text.replace(/[^A-Z0-9<\n]/g, "");

        const mrzMatch = extractMRZ(text);

        if (mrzMatch) {
            passportData.value = parseMRZ(mrzMatch);

            // Fetch country and wait a bit for countries to update
            await fetchCountry(passportData.value.issuingCountry);
            await new Promise(resolve => setTimeout(resolve, 400)); // Wait 400ms for countries to update

            const traveller = travellers.value[travellerIndex.value];
            traveller.firstName = passportData.value.givenNames;
            traveller.lastName = passportData.value.surname;
            traveller.documentType = passportData.value.documentType === "P" ? "passport" : passportData.value.documentType === "v" ? "Visa" : "Unknown";
            traveller.documentNo = passportData.value.passportNumber;
            traveller.expiryDate = passportData.value.expiryDate;
            traveller.issueCountry = countries?.value[0]?.code || passportData.value.issuingCountry;

            traveller.dob = passportData.value.birthDate;
            traveller.gender = passportData.value.gender;
            traveller.title = traveller.gender === "M" ? "Mr" : "Miss";
            traveller.nationality = passportData.value.nationality;
        } else {
            errorMessage.value = "No MRZ detected in the cropped area.";
        }
    } catch (err) {
        console.error("Tesseract error:", err);
        errorMessage.value = "Error scanning image. Please try again.";
    } finally {
        scanning.value = false;
    }
};

const extractMRZ = (text) => {
    const mrzRegex = /([A-Z0-9<]{44}\n[A-Z0-9<]{44})|([A-Z0-9<]{30}\n[A-Z0-9<]{30}\n[A-Z0-9<]{30})/;
    const match = text.match(mrzRegex);

    return match ? match[0] : null;
};

const parseMRZ = (mrz) => {
    const lines = mrz.split("\n").map(line => line.trim());

    if (lines.length === 2 && lines[0].length === 44 && lines[1].length === 44) {
        return parseTD3Format(lines);
    } else if (lines.length === 3 && lines.every(line => line.length === 30)) {
        return parseTD1Format(lines);
    } else if (lines.length === 2 && lines[0].length === 36 && lines[1].length === 36) {
        return parseTD2Format(lines);
    } else {
        console.warn("Unknown MRZ format:", lines);
        return tryBestEffortParse(lines);
    }
};

const parseTD3Format = (lines) => {
    const line1 = lines[0];
    const line2 = lines[1];


    const nameParts = line1.substring(5).split('<<');
    const surname = nameParts[0].replace(/</g, '');
    const givenNames = nameParts.slice(1).join(' ').replace(/</g, ' ').trim();

    return {
        format: 'TD3',
        documentType: line1.substring(0, 1),
        issuingCountry: line1.substring(2, 5).replace(/^5/, 'S').replace(/^0/, 'O'),
        surname,
        givenNames,
        passportNumber: line2
            .substring(0, 9)
            .replace(/</g, '')
            .replace(/O(?=\d)/g, '0')
            .replace(/(?<=\d)O/g, '0')
            .replace(/(?<=\d)I(?=\d)/g, '1')
            .toUpperCase(),
        passportNumberCheckDigit: line2.substring(9, 10),
        nationality: line2.substring(10, 13).replace(/^5/, 'S').replace(/^0/, 'O'),
        birthDate: formatDateOfMrz(line2.substring(13, 19)),
        birthDateCheckDigit: line2.substring(19, 20),
        gender: line2.substring(20, 21),
        expiryDate: formatDateOfMrz(line2.substring(21, 27)),
        expiryDateCheckDigit: line2.substring(27, 28),
        personalNumber: line2.substring(28, 42).replace(/</g, ''),
        personalNumberCheckDigit: line2.substring(42, 43),
        compositeCheckDigit: line2.substring(43, 44)
    };
};



const tryBestEffortParse = (lines) => {
    const allText = lines.join('');
    const result = {
        rawText: allText,
        warning: "Non-standard MRZ format detected"
    };

    const dateMatches = allText.match(/\d{6}/g) || [];
    if (dateMatches.length >= 1) {
        result.birthDate = formatDateOfMrz(dateMatches[0]);
    }
    if (dateMatches.length >= 2) {
        result.expiryDate = formatDateOfMrz(dateMatches[1]);
    }

    const docNumMatch = allText.match(/[A-Z0-9<]{9,}/);
    if (docNumMatch) {
        result.documentNumber = docNumMatch[0].replace(/</g, '');
    }

    const nameMatch = allText.match(/([A-Z<]+)<<([A-Z<]*)/);
    if (nameMatch) {
        result.surname = nameMatch[1].replace(/</g, '');
        result.givenNames = nameMatch[2].replace(/</g, ' ').trim();
    }

    return result;
};

const formatDateOfMrz = (yyMMdd) => {
    if (!yyMMdd || yyMMdd.length !== 6 || !/^\d{6}$/.test(yyMMdd)) {
        return yyMMdd;
    }

    const year = parseInt(yyMMdd.substring(0, 2), 10);
    const month = yyMMdd.substring(2, 4);
    const day = yyMMdd.substring(4, 6);

    const currentYear = new Date().getFullYear();
    const currentCentury = Math.floor(currentYear / 100);
    const currentYearInCentury = currentYear % 100;

    let fullYear;
    if (year > currentYearInCentury + 10) {
        fullYear = (currentCentury - 1) * 100 + year;
    } else {
        fullYear = currentCentury * 100 + year;
    }

    return `${fullYear}-${month}-${day}`;
};

// Props and reactive data

// Methods
function initializeSelectedSeat() {
    flight.value.leg.flights.forEach((flight, flightIdx) => {
        selectedSeat[flightIdx] = {};
        flight.segments.forEach((segment, segmentIdx) => {
            selectedSeat[flightIdx][segmentIdx] = null; // Initialize as null for no selection
        });
    });
};




const formatTime = (milliseconds) => {
    const totalSeconds = Math.floor(milliseconds / 1000);
    const minutes = Math.floor(totalSeconds / 60);
    const seconds = totalSeconds % 60;
    return `${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
};
/** Start a countdown from the quote's backend expiry time without resetting on refresh. */
const startCountdown = (expiresAt, serverNow, requestStartedAt) => {
    if (timerInterval.value) {
        clearInterval(timerInterval.value);
    }

    const expiresAtMs = Date.parse(expiresAt);
    const serverNowMs = Date.parse(serverNow);

    if (!Number.isFinite(expiresAtMs) || !Number.isFinite(serverNowMs)) {
        lockedPriceQuoteError.value = "The quote expiry time is unavailable.";
        return;
    }

    const quoteDurationRemaining = expiresAtMs - serverNowMs;
    const browserReceivedAt = Date.now();
    const requestDuration = browserReceivedAt - requestStartedAt;

    const updateCountdown = () => {
        const elapsedSinceResponse = Date.now() - browserReceivedAt;
        const remainingTime = quoteDurationRemaining - requestDuration - elapsedSinceResponse;

        if (remainingTime <= 0) {
            expireQuote();
            return;
        }

        countdown.value = formatTime(remainingTime);
    };

    isQuoteExpired.value = false;
    updateCountdown();
    timerInterval.value = setInterval(updateCountdown, 1000);
};

/** Stop checkout when the server quote is no longer valid. */
function expireQuote() {
    if (isQuoteExpired.value) {
        return;
    }

    isQuoteExpired.value = true;
    countdown.value = null;

    if (timerInterval.value) {
        clearInterval(timerInterval.value);
        timerInterval.value = null;
    }

    showDialog.value = true;
}

/** Return to a new flight search after the user acknowledges quote expiry. */
function returnToFlightSearch() {
    localStorage.removeItem("selectedFlight");
    showDialog.value = false;
    router.replace({ name: "FlightSearch" });
};
onMounted(() => {
    authStore.fetchUser();
    selectedFares.value = route.query.fares ? JSON.parse(route.query.fares) : []
    isDomestic.value = localStorage.getItem("isDomestic") === "true";
    passengerCount.value = route.query.passenger_count ? parseInt(route.query.passenger_count) : 1
    window.scrollTo({ top: 0, behavior: "smooth" });
    fetchMargins();
    fetchBookingStatus();
    fetchFlight();
    fetchCustomerMarginValues();
    fetchCustomerSettings();
    fetchAgentLedger();
    restoreAtAncillaryLocalStorage();
    fetchLockedPriceQuote();
});

onBeforeUnmount(() => {
    if (timerInterval.value) {
        clearInterval(timerInterval.value);
    }
});

watch(flight, () => {
    initializeTravellers();
    if (travellers.value.length > 0) {
        travellers.value[0].isOpen = true;
    }
});
</script>

<template>
    <CheckoutLoadingOverlay v-if="isSubmitting" />
    <!-- Loading State -->
    <ATFlowLoader
        v-if="isLoading"
        title="Preparing checkout"
        message="We are loading your flight details, fare rules, and traveller form."
        :steps="['Flight', 'Fare', 'Travellers']"
    />
    <!-- <div v-if="qouteError" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
        <div class="bg-white rounded shadow-xl max-w-md w-full p-6">
            <div class="flex items-start justify-between mb-4">
                <h3 class="text-lg font-medium text-gray-900">System Problem</h3>
                <button @click="()=> { qouteError = false; router.back(); }" class="text-gray-400 hover:text-gray-500">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div class="text-sm text-gray-700 mb-6">
                There is a problem in the system. Please try again later or contact support if the issue persists.
            </div>
            <div class="flex justify-end">
                <button @click="()=> { qouteError = false; router.back(); }"
                    class="px-4 py-2 bg-primary text-white rounded text-sm font-medium hover:bg-primary/20">
                    Close
                </button>
            </div>
        </div>
    </div> -->
    <!-- No Flight Found -->
    <div v-if="flight == null && !isLoading" class="min-h-screen bg-gray-50 flex items-center justify-center">
        <div class="bg-white shadow-md p-6 max-w-md w-full mx-4 text-center">
            <div class="mb-4">
                <div class="w-12 h-12 bg-gray-100 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9.172 16.172a4 4 0 015.656 0M9 12h6m-6-4h6m2 5.291A7.962 7.962 0 0112 15c-2.34 0-4.47-.881-6.08-2.33">
                        </path>
                    </svg>
                </div>
                <h3 class="text-base font-medium text-gray-900 mb-1">No Flight Found</h3>
                <p class="text-gray-500 text-sm">We couldn't find the flight you're looking for.</p>
            </div>
            <Button @click="$router.back()" class="w-full">Go Back</Button>
        </div>
    </div>
    <!-- Main Content - Flight Source 1 -->
    <div v-if="route?.query?.flight_source == 1 && !showPreview" class="min-h-screen bg-gray-50 py-4">
        <div class="max-w-7xl  mx-auto px-3 sm:px-4">
            <div v-if="!isLoading && flight">
                <!-- Header -->
                <!-- Progress Steps -->
                <div class="mb-3 rounded-xl border border-gray-200 bg-white px-3 py-2.5 sm:mb-4 sm:px-5 sm:py-3">
                    <ol class="flex items-center gap-2 sm:gap-3">
                        <li class="flex shrink-0 items-center gap-1.5">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-white">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                </svg>
                            </span>
                            <span class="text-xs font-semibold text-gray-900 sm:text-sm">Information</span>
                        </li>
                        <li class="h-px flex-1 bg-gray-200" aria-hidden="true"></li>
                        <li class="flex shrink-0 items-center gap-1.5">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full border border-gray-300 text-xs font-bold text-gray-400">2</span>
                            <span class="text-xs font-medium text-gray-500 sm:text-sm">Payment</span>
                        </li>
                        <li class="h-px flex-1 bg-gray-200" aria-hidden="true"></li>
                        <li class="flex shrink-0 items-center gap-1.5">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full border border-gray-300 text-xs font-bold text-gray-400">3</span>
                            <span class="text-xs font-medium text-gray-500 sm:text-sm">E-Ticket</span>
                        </li>
                    </ol>
                </div>

                <!-- Mobile Timer -->
                <div v-if="countdown !== null && countdown !== '0'"
                    class="lg:hidden sticky top-0 z-30 mb-3 flex items-center justify-between gap-3 rounded-xl border border-primary/20 bg-white/95 px-3 py-2 shadow-sm backdrop-blur">
                    <div class="flex items-center gap-1.5 text-xs font-medium text-primary">
                        <ClockIcon class="h-4 w-4" />
                        <span>Complete booking before timer expires</span>
                    </div>
                    <span class="font-mono text-base font-bold tracking-wider text-primary">{{ countdown }}</span>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-5 gap-4">
                    <!-- Main Content -->
                    <div class="lg:col-span-3 flex flex-col gap-4">
                        <!-- Price Details Card - Moved to top -->


                        <!-- Flight Details Card -->


                        <!-- Contact Information Card -->
                        <div class="order-2 bg-white shadow-sm border border-gray-200 rounded-xl">
                            <div class="bg-gray-50 border-b border-gray-200 p-3 rounded-t-xl">
                                <h2 class="text-base font-medium text-gray-900">Contact Information</h2>
                                <p class="text-xs text-gray-500 mt-1">We'll use this information to send you booking
                                    confirmations</p>
                            </div>
                            <div class="p-4">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-4">
                                    <div>
                                        <Label for="main-email" class="text-xs font-medium text-gray-600">Email <span
                                                class="text-red-500">*</span></Label>
                                        <Input v-model="mainContact.email" id="main-email" type="email"
                                            placeholder="Enter your email" class="mt-1 text-sm"
                                            :class="{ 'border-red-300': errors.mainContact.email }" />
                                        <div v-if="errors.mainContact.email" class="text-red-500 text-xs mt-1">{{
                                            errors.mainContact.email }}</div>
                                    </div>
                                    <div>
                                        <Label for="main-phone" class="text-xs font-medium text-gray-600 mt-1">Phone <span
                                                class="text-red-500">*</span></Label>
                                        <VueTelInput v-model="mainContact.phone"
                                            class="phone-input mt-1"
                                            :class="{ 'phone-input-error': errors.mainContact.phone }"
                                            mode="international"
                                            default-country="PK"
                                            :auto-default-country="false"
                                            :valid-characters-only="true"
                                            :input-options="{ id: 'main-phone', placeholder: 'Enter your phone', required: true }"
                                            :dropdown-options="{ showDialCodeInList: true, showDialCodeInSelection: true, showSearchBox: true }"
                                            @validate="handlePhoneValidation"
                                            @country-changed="handlePhoneCountryChange" />
                                        <div v-if="errors.mainContact.phone" class="text-red-500 text-xs mt-1">{{
                                            errors.mainContact.phone }}</div>
                                    </div>
                                </div>
                                <div class="bg-gray-50 p-3 hidden">
                                    <h3 class="text-xs font-medium text-gray-600 mb-2">Agency Contact</h3>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <Label class="text-xs text-gray-500">Phone</Label>
                                            <Input type="text" v-model="agencyContact.phone" readonly
                                                class="mt-1 bg-gray-100 text-sm" />
                                        </div>
                                        <div>
                                            <Label class="text-xs text-gray-500">Email</Label>
                                            <Input type="email" v-model="agencyContact.email" readonly
                                                class="mt-1 bg-gray-100 text-sm" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Traveller Details Card with Accordions -->
                        <div class="order-1 bg-white shadow-sm border border-gray-200 rounded-xl overflow-hidden">
                            <div class="bg-gray-50 border-b border-gray-200 p-3">
                                <h2 class="text-base font-medium text-gray-900">Traveller Details</h2>
                                <p class="text-xs text-gray-500 mt-1">Use all names exactly as they appear on your
                                    passport/ID</p>
                            </div>
                            <div class="p-2 sm:p-3 space-y-2">
                                <div v-for="(traveller, index) in travellers" :key="`traveller-${index}`"
                                    class="rounded-lg border border-gray-200 overflow-hidden">
                                    <!-- Accordion Header -->
                                    <button @click="traveller.isOpen = !traveller.isOpen"
                                        class="w-full bg-gray-50 p-3 text-left flex items-center justify-between hover:bg-gray-100 transition-colors">
                                        <div>
                                            <h3 class="text-sm font-medium text-gray-900">{{ traveller.type }} Traveller
                                                {{ index + 1 }}</h3>
                                            <p class="text-xs text-gray-500"
                                                v-if="traveller.firstName && traveller.lastName">
                                                {{ traveller.firstName }} {{ traveller.lastName }}
                                            </p>
                                        </div>
                                        <svg class="w-4 h-4 text-gray-500 transition-transform"
                                            :class="{ 'rotate-180': traveller.isOpen }" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 9l-7 7-7-7"></path>
                                        </svg>
                                    </button>

                                    <!-- Accordion Content -->
                                    <div v-show="traveller.isOpen" class="border-t border-gray-200">
                                        <div class="p-3 sm:p-4">
                                            <!-- Personal Details Section -->
                                            <div class="mb-6">
                                                <h4 class="text-sm font-medium text-gray-900 mb-2">Personal details</h4>

                                                <!-- Saved travellers: autofill, or save the current entry for later -->
                                                <div v-if="user_id" class="mb-3 flex flex-col gap-2 sm:max-w-md">
                                                    <div v-if="getSavedTravellersForSlot(traveller).length">
                                                        <Label class="text-xs text-gray-500">Saved travellers</Label>
                                                        <select
                                                            class="mt-1 w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm"
                                                            :value="savedTravellerSelection[index] || ''"
                                                            @change="fillTravellerFromSaved(index, $event.target.value)">
                                                            <option value="" disabled>Select a saved traveller to autofill</option>
                                                            <option v-for="saved in getSavedTravellersForSlot(traveller)"
                                                                :key="saved.id" :value="saved.id">
                                                                {{ savedTravellerLabel(saved) }}{{ saved.document_no ? ` (${saved.document_no})` : '' }}
                                                            </option>
                                                        </select>
                                                    </div>
                                                    <button type="button" @click="saveTravellerManually(index)"
                                                        :disabled="savingTravellerIndex === index"
                                                        class="self-start text-xs font-semibold text-primary hover:underline disabled:opacity-50">
                                                        {{ savingTravellerIndex === index ? 'Saving...' : 'Save this traveller for later' }}
                                                    </button>
                                                </div>

                                                <!-- Passport upload auto-fills the fields below -->
                                                <input type="file" accept="image/*" ref="passportUpload"
                                                    @change="handlePassportUpload($event, index)"
                                                    class="hidden" :id="`passport-upload-${index}`" />
                                                <button type="button" @click="triggerFileUpload(index)"
                                                    class="flex w-full items-center gap-3 rounded-lg border border-dashed border-primary/40 bg-primary/5 px-3 py-2 text-left transition-colors hover:bg-primary/10 sm:max-w-md">
                                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white text-primary shadow-sm">
                                                        <Upload class="h-4 w-4" />
                                                    </span>
                                                    <span class="min-w-0 flex-1">
                                                        <span class="block text-sm font-semibold text-gray-900">Upload passport to auto-fill</span>
                                                        <span class="block truncate text-xs text-gray-500">
                                                            {{ traveller.passportImage?.name || "Use a clear photo of the info page" }}
                                                        </span>
                                                    </span>
                                                    <span class="shrink-0 text-xs font-semibold text-primary">Upload</span>
                                                </button>
                                                <p v-if="traveller.uploadError" class="mt-1 text-red-500 text-xs">
                                                    {{ traveller.uploadError }}
                                                </p>
                                                <div v-if="scanning"
                                                    class="text-blue-500 text-sm flex items-center gap-2">
                                                    <span>Scanning... {{ progress }}%</span>
                                                </div>
                                                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                    <!-- Gender Selection -->
                                                    <div>
                                                        <Label class="field-label">
                                                            Gender <span class="text-red-500">*</span>
                                                        </Label>
                                                        <div class="flex gap-2">
                                                            <button v-for="genderOption in [{ value: 'M', label: 'Male' }, { value: 'F', label: 'Female' }]"
                                                                :key="genderOption.value" type="button"
                                                                @click="traveller.gender = genderOption.value"
                                                                :class="['choice-chip flex-1 sm:flex-none', { 'is-selected': traveller.gender === genderOption.value }]">
                                                                {{ genderOption.label }}
                                                            </button>
                                                        </div>
                                                        <div v-if="getErrorPath(`travellers.${index}.gender`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.gender`) }}
                                                        </div>
                                                    </div>

                                                    <!-- Title -->
                                                    <div>
                                                        <Label class="field-label">
                                                            Title <span class="text-red-500">*</span>
                                                        </Label>
                                                        <div class="flex flex-wrap gap-2">
                                                            <button type="button"
                                                                v-for="titleOption in ['Mr', 'Ms', 'Mrs', 'Miss', 'Mstr']"
                                                                :key="titleOption"
                                                                @click="traveller.title = titleOption"
                                                                :class="['choice-chip', { 'is-selected': traveller.title === titleOption }]">
                                                                {{ titleOption }}
                                                            </button>
                                                        </div>
                                                        <div v-if="getErrorPath(`travellers.${index}.title`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.title`) }}
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="mt-5 mb-1 border-t border-gray-100"></div>

                                                <!-- Traveller fields, two per row -->
                                                <div class="traveller-fields mt-4 grid grid-cols-2 gap-x-3 gap-y-4 sm:gap-x-4">
                                                    <div :class="['field', { 'has-error': getErrorPath(`travellers.${index}.firstName`) }]">
                                                        <Label :for="`first-name-${index}`" class="field-label">First name <span class="text-red-500">*</span></Label>
                                                        <Input v-model="traveller.firstName" :id="`first-name-${index}`" type="text" placeholder="As on passport" />
                                                        <div v-if="getErrorPath(`travellers.${index}.firstName`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.firstName`) }}
                                                        </div>
                                                    </div>
                                                    <div :class="['field', { 'has-error': getErrorPath(`travellers.${index}.lastName`) }]">
                                                        <Label :for="`last-name-${index}`" class="field-label">Last name <span class="text-red-500">*</span></Label>
                                                        <Input v-model="traveller.lastName" :id="`last-name-${index}`" type="text" placeholder="As on passport" />
                                                        <div v-if="getErrorPath(`travellers.${index}.lastName`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.lastName`) }}
                                                        </div>
                                                    </div>

                                                    <div :class="['field', { 'has-error': getErrorPath(`travellers.${index}.dob`) }]">
                                                        <Label :for="`date-of-birth-${index}`" class="field-label">
                                                            Date of birth <span class="text-red-500">*</span>
                                                            <span class="field-hint">
                                                                {{ traveller.type == 'ADT' ? '12+ yrs' : traveller.type == 'CNN' ? '2-12 yrs' : traveller.type == 'INF' ? 'Under 2' : '' }}
                                                            </span>
                                                        </Label>
                                                        <Calender v-model="traveller.dob" type="date"
                                                            :dob-type="traveller.type"
                                                            :minValue="dobMinDate"
                                                            :maxValue="todayDate"
                                                            :id="`date-of-birth-${index}`"
                                                            placeholder="Date Of Birth" />
                                                        <div v-if="getErrorPath(`travellers.${index}.dob`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.dob`) }}
                                                        </div>
                                                    </div>
                                                    <div :class="['field', { 'has-error': getErrorPath(`travellers.${index}.nationality`) }]">
                                                        <Label :for="`nationality-${index}`" class="field-label">Nationality <span class="text-red-500">*</span></Label>
                                                        <CountryDropdown :keyValue="'code'"
                                                            placeholder="Select"
                                                            v-model="traveller.nationality"
                                                            @update:modelValue="(value) => setNationality(traveller, value)" />
                                                        <div v-if="getErrorPath(`travellers.${index}.nationality`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.nationality`) }}
                                                        </div>
                                                    </div>

                                                    <div :class="['field', { 'has-error': getErrorPath(`travellers.${index}.documentType`) }]">
                                                        <Label :for="`document-type-${index}`" class="field-label">Document type <span class="text-red-500">*</span></Label>
                                                        <Select v-model="traveller.documentType" :id="`document-type-${index}`">
                                                            <SelectTrigger>
                                                                <SelectValue placeholder="Select type" />
                                                            </SelectTrigger>
                                                            <SelectContent class="bg-white border-gray-200">
                                                                <SelectGroup>
                                                                    <SelectItem value="passport">Passport</SelectItem>
                                                                    <SelectItem value="cnic">CNIC</SelectItem>
                                                                </SelectGroup>
                                                            </SelectContent>
                                                        </Select>
                                                        <div v-if="getErrorPath(`travellers.${index}.documentType`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.documentType`) }}
                                                        </div>
                                                    </div>
                                                    <div v-if="traveller.documentType == 'passport'"
                                                        :class="['field', { 'has-error': getErrorPath(`travellers.${index}.documentNo`) }]">
                                                        <Label :for="`document-no-${index}`" class="field-label">Passport no. <span class="text-red-500">*</span></Label>
                                                        <Input v-model="traveller.documentNo" :id="`document-no-${index}`" type="text" placeholder="e.g. AB1234567" />
                                                        <div v-if="getErrorPath(`travellers.${index}.documentNo`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.documentNo`) }}
                                                        </div>
                                                    </div>
                                                    <div v-if="traveller.documentType == 'cnic'"
                                                        :class="['field', { 'has-error': getErrorPath(`travellers.${index}.cnic`) }]">
                                                        <Label :for="`cnic-no-${index}`" class="field-label">CNIC number <span class="text-red-500">*</span></Label>
                                                        <Input v-model="traveller.cnic" :id="`cnic-no-${index}`" type="text" placeholder="Enter CNIC" />
                                                        <div v-if="getErrorPath(`travellers.${index}.cnic`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.cnic`) }}
                                                        </div>
                                                    </div>

                                                    <div :class="['field', { 'has-error': getErrorPath(`travellers.${index}.expiryDate`) }]">
                                                        <Label :for="`expiry-date-${index}`" class="field-label">Expiry date <span class="text-red-500">*</span></Label>
                                                        <Calender v-model="traveller.expiryDate" :id="`expiry-date-${index}`" type="date"
                                                            :minValue="expiryMinDate" :maxValue="expiryMaxDate" />
                                                        <div v-if="getErrorPath(`travellers.${index}.expiryDate`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.expiryDate`) }}
                                                        </div>
                                                    </div>
                                                    <div :class="['field', { 'has-error': getErrorPath(`travellers.${index}.issueCountry`) }]">
                                                        <Label :for="`issue-country-${index}`" class="field-label">Issue country <span class="text-red-500">*</span></Label>
                                                        <CountryDropdown :keyValue="'code'"
                                                            placeholder="Select"
                                                            v-model="traveller.issueCountry" />
                                                        <div v-if="getErrorPath(`travellers.${index}.issueCountry`)" class="field-error">
                                                            {{ getErrorPath(`travellers.${index}.issueCountry`) }}
                                                        </div>
                                                    </div>

                                                    <div class="field">
                                                        <Label :for="`state-${index}`" class="field-label">State</Label>
                                                        <Input v-model="traveller.state" :id="`state-${index}`" type="text" placeholder="Optional" />
                                                    </div>
                                                    <div class="field">
                                                        <Label :for="`city-${index}`" class="field-label">City</Label>
                                                        <Input v-model="traveller.city" :id="`city-${index}`" type="text" placeholder="Optional" />
                                                    </div>
                                                </div>
                                            </div>


                                            <Dialog v-if="index === activeExtrasTravellerIndex" v-model:open="showExtrasPanel">
                                                <DialogContent class="w-[80vw] max-w-none h-[90vh] max-h-[90vh] flex flex-col overflow-hidden bg-white p-0">
                                                    <DialogHeader class="shrink-0 border-b border-gray-200 px-6 py-4 pr-12">
                                                        <div class="flex flex-wrap items-center justify-between gap-3">
                                                            <div>
                                                                <DialogTitle class="text-xl font-semibold text-gray-900">Extra Services</DialogTitle>
                                                                <DialogDescription class="text-sm text-gray-500">Add baggage, choose seats, or select meals for your travellers.</DialogDescription>
                                                            </div>
                                                            <select v-model="activeExtrasTravellerIndex" class="h-9 rounded-md border border-gray-300 bg-white px-3 text-sm text-gray-700 focus:border-primary focus:outline-none">
                                                                <option v-for="(passenger, passengerIndex) in travellers" :key="passengerIndex" :value="passengerIndex">
                                                                    {{ passenger.type }} Traveller {{ passengerIndex + 1 }}
                                                                </option>
                                                            </select>
                                                        </div>
                                                    </DialogHeader>
                                                    <Tabs v-model="activeExtrasTab" class="flex min-h-0 flex-1 flex-col">
                                                    <div class="shrink-0 px-6 pt-4">
                                                        <TabsList class="grid grid-cols-3 bg-gray-100 p-1 rounded-lg">
                                                            <TabsTrigger value="baggage"
                                                                class="rounded-md data-[state=active]:bg-white data-[state=active]:text-primary data-[state=active]:shadow-sm">
                                                                Baggage
                                                            </TabsTrigger>
                                                            <TabsTrigger value="seats"
                                                                class="rounded-md data-[state=active]:bg-white data-[state=active]:text-primary data-[state=active]:shadow-sm">
                                                                Seats
                                                            </TabsTrigger>
                                                            <TabsTrigger value="meals"
                                                                class="rounded-md data-[state=active]:bg-white data-[state=active]:text-primary data-[state=active]:shadow-sm">
                                                                Meals
                                                            </TabsTrigger>
                                                        </TabsList>
                                                    </div>

                                                    <TabsContent value="baggage" class="mt-0 flex-1 overflow-y-auto p-5 sm:p-6">
                                                        <div class="mb-5 flex items-center gap-3">
                                                            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                                                <Luggage class="h-5 w-5" />
                                                            </div>
                                                            <div>
                                                                <h4 class="text-lg font-semibold text-gray-800">Baggage options</h4>
                                                                <p class="text-sm text-gray-500">Choose extra baggage for your flight.</p>
                                                            </div>
                                                        </div>

                                                        <div v-if="!isPreBookingServiceAvailable('baggage')"
                                                            class="text-sm text-gray-600 bg-gray-50 border border-gray-200 p-3 rounded-lg">
                                                            {{ preBookingServiceMessage('baggage') }}
                                                        </div>

                                                        <div v-else class="space-y-6">
                                                            <div v-for="(trip, tripIdx) in ssrData?.Trips || []" :key="tripIdx"
                                                                class="mx-auto w-full max-w-none py-1">
                                                                <h5 class="text-sm font-semibold text-gray-800 mb-3">
                                                                    {{ trip?.From }} <span class="mx-2 text-gray-300">→</span> {{ trip?.To }}
                                                                </h5>

                                                                <div v-for="(journey, journeyIdx) in trip?.Journey || []" :key="journeyIdx" class="mb-6 last:mb-0">
                                                                    <div v-for="(segment, segmentIdx) in journey?.Segments || []" :key="segmentIdx" class="mb-4">
                                                                        <div class="mb-3 flex items-center justify-between text-sm">
                                                                            <span class="font-medium text-gray-700">Segment {{ segmentIdx + 1 }}</span>
                                                                            <span class="text-gray-500">{{ segment?.VAC }} Flight</span>
                                                                        </div>

                                                                        <div v-if="flight?.leg?.flights?.[tripIdx]?.fares" class="space-y-3">
                                                                            <div v-for="fare in flight?.leg?.flights?.[tripIdx]?.fares" :key="fare.ref_id">
                                                                                <div v-if="selectedFares?.includes(fare?.ref_id)" class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                                                                                    <div v-if="fare.baggage_policies?.some(p => p.type === 'carry')">
                                                                                        <div v-for="policy in [fare.baggage_policies.find(p => p.type === 'carry')]"
                                                                                            :key="policy.description"
                                                                                            class="flex items-start gap-2">
                                                                                            <CheckCircle class="w-4 h-4 text-green-600 mt-0.5" />
                                                                                            <div class="flex items-baseline gap-2">
                                                                                                <p class="text-sm font-medium text-gray-900">
                                                                                                    {{ policy.weight_limit || policy.description }} {{ policy.weight_unit || '' }} cabin baggage
                                                                                                </p>
                                                                                                <p class="text-xs text-gray-500">{{ policy.pieces }} piece</p>
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>

                                                                                    <div v-if="fare.baggage_policies?.some(p => p.type === 'checked')">
                                                                                        <div v-for="policy in [fare.baggage_policies.find(p => p.type === 'checked')]"
                                                                                            :key="policy.description"
                                                                                            class="flex items-start gap-2">
                                                                                            <CheckCircle class="w-4 h-4 text-green-600 mt-0.5" />
                                                                                            <div class="flex items-baseline gap-2">
                                                                                                <p class="text-sm font-medium text-gray-900">
                                                                                                    {{ policy.weight_limit || policy.description }} {{ policy.weight_unit || '' }} checked baggage
                                                                                                </p>
                                                                                                <p class="text-xs text-gray-500">{{ policy.pieces }} piece</p>
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                    <div v-else class="flex items-center gap-2 text-gray-600">
                                                                                        <XCircle class="w-4 h-4 text-red-500 mt-0.5" />
                                                                                        <p class="text-sm text-gray-600">Checked baggage not included</p>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                        </div>

                                                                        <div v-if="paidBaggageSsrs(segment).length" class="mt-4">
                                                                            <div v-if="extraCharges[tripIdx]?.baggage?.[journeyIdx]?.[segmentIdx]?.[index]"
                                                                                class="mt-4 p-3 bg-blue-50 rounded-lg mb-4">
                                                                                <div class="flex items-center justify-between gap-3">
                                                                                    <div class="flex items-center gap-2">
                                                                                        <CheckCircle class="w-4 h-4 text-blue-600" />
                                                                                        <div>
                                                                                            <p class="text-sm font-medium text-gray-900">
                                                                                                Extra baggage: {{ selectedExtras[tripIdx]?.baggage?.[journeyIdx]?.[segmentIdx]?.[index]?.Description }}
                                                                                            </p>
                                                                                            <p class="text-xs text-gray-600">
                                                                                                {{ formatAncillaryMoney(selectedExtras[tripIdx]?.baggage?.[journeyIdx]?.[segmentIdx]?.[index]) }}
                                                                                            </p>
                                                                                        </div>
                                                                                    </div>
                                                                                    <button
                                                                                        class="px-3 py-1 text-xs rounded-md bg-red-100 text-red-600 hover:bg-red-200"
                                                                                        @click="removeSelection(tripIdx, 'baggage', journeyIdx, segmentIdx, index)"
                                                                                        title="Remove baggage">
                                                                                        Remove
                                                                                    </button>
                                                                                </div>
                                                                                <p class="text-xs text-gray-500 mt-2">
                                                                                    {{ selectedExtras[tripIdx]?.baggage?.[journeyIdx]?.[segmentIdx]?.[index]?.PieceDescription }}
                                                                                </p>
                                                                            </div>

                                                                            <div class="mt-4 pt-3">
                                                                                <div class="mb-4 flex items-center justify-between">
                                                                                    <div>
                                                                                        <h4 class="text-base font-semibold text-gray-800">Add extra baggage</h4>
                                                                                        <p class="mt-1 text-sm text-gray-500">Select one option for this segment.</p>
                                                                                    </div>
                                                                                    <span class="text-xs font-medium text-gray-500">{{ trip?.From }} → {{ trip?.To }}</span>
                                                                                </div>
                                                                                        <div class="grid max-w-5xl grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                                                                            <label v-for="ssr in paidBaggageSsrs(segment)"
                                                                                                :key="ssr.ID"
                                                                                                class="relative flex cursor-pointer items-center gap-4 rounded-xl border bg-white p-4 transition-all hover:-translate-y-0.5 hover:shadow-md"
                                                                                                :class="selectedExtras[tripIdx]?.baggage?.[journeyIdx]?.[segmentIdx]?.[index]?.ID === ssr.ID ? 'border-primary ring-2 ring-primary/20 bg-primary/5' : 'border-slate-200'">
                                                                                                <input type="radio" class="sr-only"
                                                                                                    :name="'baggage_' + tripIdx + '_' + journeyIdx + '_' + segmentIdx + '_' + index"
                                                                                                    :value="ssr.ID"
                                                                                                    @change="handleSSRSelection(tripIdx, journeyIdx, segmentIdx, index, ssr, 'baggage')" />
                                                                                                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                                                                                    <Luggage class="h-6 w-6" />
                                                                                                </div>
                                                                                                <div class="min-w-0 flex-1">
                                                                                                    <p class="text-sm font-semibold text-gray-800">{{ ssr.Description }}</p>
                                                                                                    <p class="mt-1 truncate text-xs text-gray-500">{{ ssr.PieceDescription || 'Extra checked baggage' }}</p>
                                                                                                </div>
                                                                                                <div class="text-right">
                                                                                                    <p class="text-base font-bold text-primary">{{ formatAncillaryMoney(ssr) }}</p>
                                                                                                    <span class="mt-1 inline-flex h-4 w-4 rounded-full border-2"
                                                                                                        :class="selectedExtras[tripIdx]?.baggage?.[journeyIdx]?.[segmentIdx]?.[index]?.ID === ssr.ID ? 'border-primary bg-primary ring-2 ring-primary/20' : 'border-slate-300'"></span>
                                                                                                </div>
                                                                                            </label>
                                                                                        </div>
                                                                                </div>
                                                                                <div class="mt-6 flex justify-end border-t border-gray-100 pt-4">
                                                                                    <button
                                                                                        class="bg-primary text-white px-6 py-2 text-sm rounded-lg hover:bg-primary/90 disabled:bg-gray-300 disabled:cursor-not-allowed"
                                                                                        :disabled="!selectedExtras[tripIdx]?.baggage?.[journeyIdx]?.[segmentIdx]?.[index]"
                                                                                        @click="saveSSRExtra(tripIdx, 'baggage', journeyIdx, segmentIdx, index)">
                                                                                        Save Baggage
                                                                                    </button>
                                                                                </div>
                                                                            </div>
                                                                        <div v-else class="text-sm text-gray-500 mt-2">
                                                                            No extra baggage options available for this segment.
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </TabsContent>

                                                    <TabsContent value="seats" class="mt-0 flex-1 overflow-y-auto p-5 sm:p-6">
                                                        <div v-if="!isPreBookingServiceAvailable('seat')"
                                                            class="text-sm text-gray-600 bg-gray-50 border border-gray-200 p-3 rounded-lg">
                                                            {{ preBookingServiceMessage('seat') }}
                                                        </div>
                                                        <div v-else-if="seatLayout?.Trips?.length">
                                                            <div class="space-y-6">
                                                                <div v-for="(trip, tripIdx) in seatLayout?.Trips || []" :key="tripIdx"
                                                                    class="-mx-5 w-[calc(100%+2.5rem)] rounded-xl bg-white px-5 py-2 sm:-mx-6 sm:w-[calc(100%+3rem)] sm:px-6">
                                                                    <div v-for="(journey, journeyIdx) in trip?.Journey || []" :key="journeyIdx" class="mb-6 last:mb-0">
                                                                        <div v-for="(segment, segmentIdx) in journey?.Segments || []" :key="segmentIdx" class="mb-4">
                                                                            <div v-if="extraCharges[tripIdx]?.seat?.[journeyIdx]?.[segmentIdx]?.[index]"
                                                                                class="p-3 bg-blue-50 rounded-lg mb-4">
                                                                                <div class="flex items-center justify-between">
                                                                                    <p class="text-sm font-medium text-gray-900">
                                                                                        Seat: {{ selectedExtras[tripIdx]?.seat?.[journeyIdx]?.[segmentIdx]?.[index]?.SeatNumber }}
                                                                                    </p>
                                                                                    <button
                                                                                        class="px-3 py-1 text-xs rounded-md bg-red-100 text-red-600 hover:bg-red-200"
                                                                                        @click="removeSelection(tripIdx, 'seat', journeyIdx, segmentIdx, index)"
                                                                                        title="Remove seat">
                                                                                        Remove
                                                                                    </button>
                                                                                </div>
                                                                                <p class="text-xs text-gray-600">
                                                                                    Price: {{ formatAncillaryMoney(selectedExtras[tripIdx]?.seat?.[journeyIdx]?.[segmentIdx]?.[index]) }}
                                                                                </p>
                                                                            </div>

                                                                            <div v-if="segment?.Seats?.length" class="mt-3 w-full rounded-xl bg-slate-50/70 px-6 py-5">
                                                                                <div v-if="segment.Seats.length">
                                                                                            <div class="seat-map-scroll mx-auto max-w-full overflow-x-auto pb-1">
                                                                                                <div class="grid w-max min-w-full gap-x-2 gap-y-2"
                                                                                                    :style="{ gridTemplateColumns: `2.25rem repeat(${getUniqueRows(segment.Seats).length}, 2.5rem)` }">
                                                                                                    <div class="flex h-7 items-center justify-center text-[11px] font-semibold text-gray-400">R</div>
                                                                                                    <div v-for="row in getUniqueRows(segment.Seats)" :key="`header-${row}`"
                                                                                                        class="flex h-7 items-center justify-center rounded bg-white text-xs font-semibold text-gray-500 shadow-sm">
                                                                                                        {{ row }}
                                                                                                    </div>

                                                                                                    <template v-for="letter in ['A', 'B', 'C', 'D', 'E', 'F']" :key="letter">
                                                                                                        <div class="flex h-10 items-center justify-center rounded bg-white text-xs font-semibold text-gray-500"
                                                                                                            :class="{ 'mb-3': letter === 'C' }">
                                                                                                            {{ letter }}
                                                                                                        </div>
                                                                                                        <template v-for="row in getUniqueRows(segment.Seats)" :key="`${letter}-${row}`">
                                                                                                            <template v-for="seat in [getSeatByRowAndLetter(segment.Seats, row, letter)]" :key="seat?.SSID || `${letter}-${row}`">
                                                                                                                <div class="h-10 w-10" :class="{ 'mb-3': letter === 'C' }">
                                                                                                                   <label v-if="seat && seat.AvailStatus && seat.SeatStatus === 'Open' && ancillaryProviderAmount(seat) !== 0"
                                                                                                                        class="!m-0 !flex h-10 w-10 cursor-pointer !items-center !justify-center rounded-md border text-center text-[11px] font-semibold leading-none transition-all hover:scale-105"
                                                                                                                        :class="selectedExtras[tripIdx]?.seat?.[journeyIdx]?.[segmentIdx]?.[index]?.SSID === seat.SSID
                                                                                                                            ? 'border-primary bg-primary/10 text-primary'
                                                                                                                            : 'border-green-500 bg-green-50 text-green-800'">
                                                                                                                        <input type="radio" class="sr-only"
                                                                                                                            :name="'seat_' + tripIdx + '_' + journeyIdx + '_' + segmentIdx + '_' + index"
                                                                                                                            :value="seat.SSID"
                                                                                                                            @change="handleSeatSelection(tripIdx, journeyIdx, segmentIdx, index, seat)" />
                                                                                                                        {{ seat.SeatNumber }}
                                                                                                                    </label>
                                                                                                                    <div v-else-if="seat" class="flex h-10 w-10 items-center justify-center rounded-md border border-red-200 bg-red-50 text-center text-[11px] font-semibold leading-none text-red-500">
                                                                                                                        {{ seat.SeatNumber }}
                                                                                                                    </div>
                                                                                                                </div>
                                                                                                            </template>
                                                                                                        </template>
                                                                                                    </template>
                                                                                                </div>
                                                                                            </div>
                                                                                        <div class="mb-4 mt-5 flex flex-wrap justify-center gap-4 text-xs text-gray-600">
                                                                                            <div class="flex items-center gap-2">
                                                                                                <div class="w-5 h-5 border-2 border-green-500 bg-green-50 rounded"></div>
                                                                                                <span class="font-medium text-gray-700">Available</span>
                                                                                            </div>
                                                                                            <div class="flex items-center gap-2">
                                                                                                <div class="w-5 h-5 border-2 border-primary bg-primary/10 rounded"></div>
                                                                                                <span class="font-medium text-gray-700">Selected</span>
                                                                                            </div>
                                                                                            <div class="flex items-center gap-2">
                                                                                                <div class="w-5 h-5 border border-red-300 bg-red-50 rounded"></div>
                                                                                                <span class="font-medium text-gray-700">Unavailable</span>
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>

                                                                                    <div class="sticky bottom-0 z-20 -mx-5 mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 bg-white px-5 py-4 shadow-[0_-8px_16px_rgba(15,23,42,0.04)] sm:-mx-6 sm:px-6">
                                                                                        <div class="text-xs text-gray-500">
                                                                                            <span class="font-semibold text-gray-700">{{ trip?.Journey?.[0]?.Segments?.[0]?.From || 'Unknown' }} → {{ trip?.Journey?.[0]?.Segments?.[0]?.To || 'Unknown' }}</span>
                                                                                            <span class="mx-2 text-gray-300">•</span>
                                                                                            {{ segment?.FlightNo?.trim() || 'Unknown' }}{{ segment?.AirlineName ? ` · ${segment.AirlineName}` : '' }}
                                                                                        </div>
                                                                                        <div v-if="selectedExtras[tripIdx]?.seat?.[journeyIdx]?.[segmentIdx]?.[index]"
                                                                                            class="text-sm text-gray-600 font-medium ml-auto">
                                                                                            Selected: {{ selectedExtras[tripIdx]?.seat?.[journeyIdx]?.[segmentIdx]?.[index]?.SeatNumber }}
                                                                                        </div>
                                                                                        <button
                                                                                            class="bg-primary text-white px-6 py-2 text-sm rounded-lg hover:bg-primary/90 disabled:bg-gray-300 disabled:cursor-not-allowed font-medium"
                                                                                            :disabled="!selectedExtras[tripIdx]?.seat?.[journeyIdx]?.[segmentIdx]?.[index]"
                                                                                            @click="saveSSRExtra(tripIdx, 'seat', journeyIdx, segmentIdx, index)">
                                                                                            Save Seat
                                                                                        </button>
                                                                                    </div>
                                                                            </div>
                                                                            <p v-else class="text-sm text-gray-500 bg-gray-50 p-3 rounded-lg">
                                                                                No seat selection available for this segment.
                                                                            </p>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <p v-else class="text-sm text-gray-500 bg-gray-50 p-3 rounded-lg">
                                                            No seat selection services available.
                                                        </p>
                                                    </TabsContent>

                                                    <TabsContent value="meals" class="mt-0 flex-1 overflow-y-auto p-4 sm:p-6">
                                                        <div v-if="!isPreBookingServiceAvailable('meal')"
                                                            class="text-sm text-gray-600 bg-gray-50 border border-gray-200 p-3 rounded-lg">
                                                            {{ preBookingServiceMessage('meal') }}
                                                        </div>
                                                        <div v-else-if="ssrData?.Trips?.length">
                                                            <div class="mb-6">
                                                                <h4 class="text-lg font-semibold text-gray-800 mb-2">Meals</h4>
                                                                <p class="text-sm text-gray-600">
                                                                    Select available meal services for this traveller.
                                                                </p>
                                                            </div>

                                                            <div class="space-y-6">
                                                                <div v-for="(trip, tripIdx) in ssrData?.Trips || []" :key="tripIdx"
                                                                    class="mx-auto w-full max-w-6xl bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
                                                                    <h5 class="text-sm font-semibold text-gray-800 mb-4 pb-2 border-b border-gray-100">
                                                                        {{ trip?.From }} to {{ trip?.To }}
                                                                    </h5>

                                                                    <div v-for="(journey, journeyIdx) in trip?.Journey || []" :key="journeyIdx" class="mb-6 last:mb-0">
                                                                        <div v-for="(segment, segmentIdx) in journey?.Segments || []" :key="segmentIdx" class="mb-4">
                                                                            <div class="font-medium text-sm text-gray-700 mb-3 bg-gray-50 px-3 py-2 rounded-lg">
                                                                                Segment {{ segmentIdx + 1 }}: {{ segment?.VAC }} Flight
                                                                            </div>

                                                                            <div v-if="extraCharges[tripIdx]?.meal?.[journeyIdx]?.[segmentIdx]?.[index]"
                                                                                class="p-3 bg-blue-50 rounded-lg border border-blue-200 mb-4">
                                                                                <div class="flex items-center justify-between gap-3">
                                                                                    <div class="flex items-center gap-2">
                                                                                        <CheckCircle class="w-4 h-4 text-blue-600" />
                                                                                        <div>
                                                                                            <p class="text-sm font-medium text-gray-900">
                                                                                                Meal: {{ selectedExtras[tripIdx]?.meal?.[journeyIdx]?.[segmentIdx]?.[index]?.Description }}
                                                                                            </p>
                                                                                            <p class="text-xs text-gray-600">
                                                                                                {{ formatAncillaryMoney(selectedExtras[tripIdx]?.meal?.[journeyIdx]?.[segmentIdx]?.[index]) }}
                                                                                            </p>
                                                                                        </div>
                                                                                    </div>
                                                                                    <button
                                                                                        class="px-3 py-1 text-xs rounded-md bg-red-100 text-red-600 hover:bg-red-200"
                                                                                        @click="removeSelection(tripIdx, 'meal', journeyIdx, segmentIdx, index)"
                                                                                        title="Remove meal">
                                                                                        Remove
                                                                                    </button>
                                                                                </div>
                                                                            </div>

                                                                            <div v-if="segment?.SSR?.filter(s => s.Type === '1').length" class="space-y-3">
                                                                                <label v-for="ssr in segment?.SSR?.filter(s => s.Type === '1')" :key="ssr.ID"
                                                                                    class="flex items-center justify-between gap-3 p-3 border-2 rounded-lg cursor-pointer hover:shadow-md"
                                                                                    :class="{ 
                                                                                        'border-primary bg-primary/5': selectedExtras[tripIdx]?.meal?.[journeyIdx]?.[segmentIdx]?.[index]?.ID === ssr.ID,
                                                                                        'border-gray-200': selectedExtras[tripIdx]?.meal?.[journeyIdx]?.[segmentIdx]?.[index]?.ID !== ssr.ID 
                                                                                    }">
                                                                                    <div class="flex items-center">
                                                                                        <input type="radio"
                                                                                            class="mr-3 accent-primary w-4 h-4"
                                                                                            :name="'meal_' + tripIdx + '_' + journeyIdx + '_' + segmentIdx + '_' + index"
                                                                                            :value="ssr.ID"
                                                                                            @change="handleSSRSelection(tripIdx, journeyIdx, segmentIdx, index, ssr, 'meal')" />
                                                                                        <div>
                                                                                            <p class="text-sm font-medium text-gray-900">{{ ssr.Description }}</p>
                                                                                            <p class="text-xs text-gray-500">{{ ssr.PieceDescription }}</p>
                                                                                        </div>
                                                                                    </div>
                                                                                    <div class="text-sm font-semibold text-primary whitespace-nowrap">
                                                                                        {{ formatAncillaryMoney(ssr) }}
                                                                                    </div>
                                                                                </label>
                                                                                <button
                                                                                    class="bg-primary text-white px-5 py-2 text-sm rounded-lg hover:bg-primary/90 disabled:bg-gray-300 disabled:cursor-not-allowed"
                                                                                    :disabled="!selectedExtras[tripIdx]?.meal?.[journeyIdx]?.[segmentIdx]?.[index]"
                                                                                    @click="saveSSRExtra(tripIdx, 'meal', journeyIdx, segmentIdx, index)">
                                                                                    Save Meal
                                                                                </button>
                                                                            </div>
                                                                            <div v-else class="text-sm text-gray-500 p-3 bg-gray-50 rounded-lg">
                                                                                No meal options available for this segment.
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <p v-else class="text-sm text-gray-500 bg-gray-50 p-3 rounded-lg">
                                                            No meal services available.
                                                        </p>
                                                    </TabsContent>
                                                    </Tabs>
                                                </DialogContent>
                                            </Dialog>




                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Sidebar - Booking Actions -->
                    <div class=" lg:col-span-2">

                        <div class="sticky top-2">
                            <div v-if="countdown !== null && countdown !== '0'"
                                class="hidden lg:flex flex-col items-center justify-center bg-primary/10 border border-gray-200 p-4 mb-4 shadow-sm">
                                <div class="flex items-end gap-4">
                                    <div class="flex flex-col items-center">
                                        <span
                                            class="text-4xl sm:text-5xl md:text-6xl font-mono font-bold text-primary tracking-widest">
                                            {{ countdown.split(':')[0] }}
                                        </span>
                                    </div>
                                    <span
                                        class="text-4xl sm:text-5xl md:text-6xl font-mono font-bold text-primary tracking-widest">:</span>
                                    <div class="flex flex-col items-center">
                                        <span
                                            class="text-4xl sm:text-5xl md:text-6xl font-mono font-bold text-primary tracking-widest">
                                            {{ countdown.split(':')[1] }}
                                        </span>
                                    </div>
                                </div>
                                <div class="mt-4 text-sm sm:text-base text-primary font-medium">
                                    Please complete your booking before the timer expires.
                                </div>
                            </div>
                            <div class="hidden lg:block divide-y divide-gray-100 bg-white">
                                <div v-for="(flight, flightIndex) in flight?.leg?.flights" :key="flightIndex">
                                    <div v-for="(segment, segmentIndex) in flight?.segments" :key="segmentIndex">
                                        <!-- Layover Info -->
                                        <div v-if="segment?.layover_time"
                                            class="bg-amber-50 border-l-4 border-amber-400 px-3 py-1.5">
                                            <div class="flex items-center justify-center">
                                                <ClockIcon class="w-4 h-4 text-amber-600 mr-2" />
                                                <span class="text-xs font-medium text-amber-800">
                                                    Layover: {{ moment.utc(moment.duration(segment.layover_time,
                                                        "minutes").asMilliseconds()).format("HH:mm") }}
                                                </span>
                                            </div>
                                        </div>
                                        <!-- Flight Segment -->
                                        <div class="px-4 py-3">
                                            <div class="flex items-center gap-2">
                                                <img class="h-7 w-7 shrink-0 rounded border border-gray-200 object-contain"
                                                    :src="segment?.operating_carrier?.logo" alt="Airline" />
                                                <div class="min-w-0 flex-1">
                                                    <div class="truncate text-sm font-semibold text-gray-900">
                                                        {{ segment?.operating_carrier?.name }}
                                                        <span class="font-normal text-gray-400">· {{ segment?.flight_number }}</span>
                                                    </div>
                                                    <div v-if="segment?.aircraft?.model" class="truncate text-xs text-gray-400">{{ segment.aircraft.model }}</div>
                                                </div>
                                                <div class="shrink-0 text-xs font-medium text-gray-500">
                                                    {{ moment.parseZone(segment?.departure_at).format("ddd, DD MMM") }}
                                                </div>
                                            </div>

                                            <div class="mt-2.5 grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3">
                                                <!-- Departure -->
                                                <div class="min-w-0">
                                                    <div class="text-base font-bold tabular-nums text-gray-900">
                                                        {{ moment.parseZone(segment?.departure_at).format("HH:mm") }}
                                                        <span class="text-xs font-semibold text-gray-500">{{ segment?.from?.iata }}</span>
                                                    </div>
                                                    <div class="truncate text-xs text-gray-500" :title="segment?.from?.name">{{ segment?.from?.name }}</div>
                                                </div>
                                                <!-- Flight Path -->
                                                <div class="flex w-16 flex-col items-center sm:w-24">
                                                    <span class="whitespace-nowrap text-[11px] font-medium text-gray-400">
                                                        {{ Math.floor(moment(segment?.arrival_at).diff(moment(segment?.departure_at), "minutes") / 60) }}h
                                                        {{ moment(segment?.arrival_at).diff(moment(segment?.departure_at), "minutes") % 60 }}m
                                                    </span>
                                                    <div class="relative mt-1 h-px w-full bg-primary/40">
                                                        <span class="absolute -left-0.5 -top-[3px] h-1.5 w-1.5 rounded-full bg-primary"></span>
                                                        <span class="absolute -right-0.5 -top-[3px] h-1.5 w-1.5 rounded-full bg-primary"></span>
                                                    </div>
                                                </div>
                                                <!-- Arrival -->
                                                <div class="min-w-0 text-right">
                                                    <div class="text-base font-bold tabular-nums text-gray-900">
                                                        <span class="text-xs font-semibold text-gray-500">{{ segment?.to?.iata }}</span>
                                                        {{ moment.parseZone(segment?.arrival_at).format("HH:mm") }}
                                                    </div>
                                                    <div class="truncate text-xs text-gray-500" :title="segment?.to?.name">{{ segment?.to?.name }}</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="hidden lg:block bg-white shadow-sm border border-gray-200 overflow-hidden">
                                <div class="flex p-4 items-center justify-between ">
                                    <h3 class="text-lg sm:text-xl font-semibold  text-gray-900">Price Details
                                    </h3>
                                    <div class="flex items-center gap-2">
                                    <Dialog v-if="lockedPriceQuote?.fare_breakdown?.trips?.length">
                                        <DialogTrigger as-child>
                                            <button class="px-3 py-1 text-xs font-medium text-white bg-primary rounded hover:bg-primary-dark">
                                                View Fare Breakdown
                                            </button>
                                        </DialogTrigger>
                                        <DialogContent class="max-h-[85vh] max-w-5xl overflow-y-auto bg-white">
                                            <DialogHeader>
                                                <DialogTitle class="text-lg font-semibold text-gray-900">Fare Breakdown</DialogTitle>
                                                <DialogDescription class="text-sm text-gray-600">Fare details saved with this quote.</DialogDescription>
                                            </DialogHeader>
                                            <div class="divide-y divide-gray-200">
                                                <div v-for="trip in (combinedFareBreakdownTrip ? [combinedFareBreakdownTrip] : [])" :key="trip.label" class="py-4">
                                                    <div class="mb-3 flex justify-between gap-3 text-sm font-semibold text-gray-900">
                                                        <span>{{ trip.label }}: {{ trip.name }}</span>
                                                        <span class="text-primary">{{ formatConvertedMoney(trip.display_money) }}</span>
                                                    </div>
                                                    <div class="overflow-x-auto">
                                                        <table class="w-full min-w-[680px] text-xs">
                                                            <thead class="border-y border-gray-200 bg-gray-50 text-left text-gray-600"><tr>
                                                                <th class="px-2 py-2">Passenger</th><th class="px-2 py-2">Base Fare</th><th class="px-2 py-2">Taxes</th><th class="px-2 py-2">Fees</th><th class="px-2 py-2">Service Charges</th><th class="px-2 py-2">Surcharge</th><th class="px-2 py-2">Discount</th><th class="px-2 py-2 text-right">Total</th>
                                                            </tr></thead>
                                                            <tbody class="divide-y divide-gray-100 text-gray-800">
                                                                <tr v-for="passengerFare in trip.passenger_fares" :key="passengerFare.traveler_type">
                                                                    <td class="px-2 py-2 font-medium">{{ passengerFare.traveler_type }} x{{ passengerFare.total_passenger }}</td>
                                                                    <td class="px-2 py-2">{{ formatConvertedMoney(passengerFare.display_money?.base_price) }}</td><td class="px-2 py-2">{{ isTripTaxBreakdownAvailable(trip) ? formatConvertedMoney(passengerFare.display_money?.taxes) : 'Unavailable' }}</td><td class="px-2 py-2">{{ formatConvertedMoney(passengerFare.display_money?.fees) }}</td><td class="px-2 py-2">{{ formatConvertedMoney(passengerFare.display_money?.service_charges) }}</td><td class="px-2 py-2">{{ formatConvertedMoney(passengerFare.display_money?.surchage) }}</td><td class="px-2 py-2">-{{ formatConvertedMoney(passengerFare.display_money?.discount) }}</td><td class="px-2 py-2 text-right font-semibold text-primary">{{ formatConvertedMoney(passengerFare.display_money?.total_price) }}</td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            </div>
                                            <p v-if="!quoteTaxBreakdownAvailable" class="text-xs text-amber-700">Tax breakdown is unavailable because the provider's tax details do not reconcile. The quoted fare remains unchanged.</p>
                                            <div v-if="appliedCoupon" class="flex items-center justify-between px-4 text-sm text-emerald-700">
                                                <span>Coupon {{ appliedCoupon.code }}</span>
                                                <span>-{{ couponSavedText }}</span>
                                            </div>
                                            <div class="flex items-center justify-between rounded border border-gray-200 bg-gray-50 px-4 py-3">
                                                <span class="text-sm font-semibold text-gray-800">Total Fare</span>
                                                <span class="text-base font-bold text-primary">{{ fareBreakdownPriceDetails?.total_price?.currency && fareBreakdownPriceDetails?.total_price?.amount != null ? formatConvertedMoney(fareBreakdownPriceDetails.total_price) : 'Price unavailable' }}</span>
                                            </div>
                                        </DialogContent>
                                    </Dialog>
                                    <Dialog>
                                        <DialogTrigger as-child>
                                            <button
                                                class="px-3 py-1 text-xs font-medium text-white bg-primary rounded hover:bg-primary-dark">
                                                View Fare Rules
                                            </button>
                                        </DialogTrigger>
                                        <DialogContent class="sm:max-w-[600px] bg-white">
                                            <DialogHeader>
                                                <DialogTitle class="text-lg font-semibold text-gray-900">Fare Rules
                                                </DialogTitle>
                                                <DialogDescription class="text-sm text-gray-600">
                                                    Terms and conditions for your booking
                                                </DialogDescription>
                                            </DialogHeader>

                                            <div class="max-h-[60vh] overflow-y-auto">
                                                <!-- Rules List -->
                                                <div class="space-y-4">
                                                    <div v-for="(rule, index) in fareRules?.FareRuleListResponse?.FareRule?.[0]?.TextFareRule"
                                                        :key="index" :class="[
                                                            'border-l-4 pl-4 py-2',
                                                            isImportantRule(rule?.name) ? 'border-amber-400 bg-amber-50' : 'border-primary bg-gray-50'
                                                        ]">
                                                        <div class="flex items-start">
                                                            <div class="flex-1">
                                                                <h4
                                                                    class="text-sm font-medium text-gray-900 mb-1 capitalize">
                                                                    {{ formatRuleName(rule?.name) }}
                                                                </h4>
                                                                <p class="text-sm text-gray-700 whitespace-pre-line">
                                                                    {{ formatRuleValue(rule?.value) }}
                                                                </p>
                                                            </div>
                                                            <div v-if="isImportantRule(rule?.name)" class="ml-2">
                                                                <svg class="w-5 h-5 text-amber-500" fill="currentColor"
                                                                    viewBox="0 0 20 20">
                                                                    <path fill-rule="evenodd"
                                                                        d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z"
                                                                        clip-rule="evenodd" />
                                                                </svg>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Flight Reference -->
                                                <!-- <div v-if="fareRules?.FareRuleListResponse?.ReferenceList?.[0]?.Flight" class="mt-6">
                <div class="flex items-center mb-3">
                    <div class="h-px flex-1 bg-gray-200"></div>
                    <span class="px-3 text-xs font-medium text-gray-500">APPLIES TO FLIGHTS</span>
                    <div class="h-px flex-1 bg-gray-200"></div>
                </div>
                
                <div class="space-y-2">
                    <div v-for="flight in fareRules?.FareRuleListResponse?.ReferenceList?.[0]?.Flight" 
                         :key="flight.id"
                         class="flex items-center justify-between text-sm p-2 hover:bg-gray-50 rounded">
                        <div class="flex items-center space-x-3">
                            <span class="font-medium text-gray-900">
                                {{ flight.carrier }}{{ flight.number }}
                            </span>
                            <span class="text-gray-600">
                                {{ flight.Departure.location }} → {{ flight.Arrival.location }}
                            </span>
                        </div>
                       
                    </div>
                </div>
            </div> -->
                                            </div>

                                            <DialogFooter class="pt-4 border-t border-gray-200">
                                                <DialogClose as-child>
                                                    <button
                                                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 rounded hover:bg-gray-200 transition-colors duration-200">
                                                        Close
                                                    </button>
                                                </DialogClose>
                                            </DialogFooter>
                                        </DialogContent>
                                    </Dialog>
                                    </div>
                                </div>
                                <div v-if="fareBreakdownPriceDetails" class="bg-gray-50 p-3 space-y-2">
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-500">Base Fare</span>
                                        <span class="text-xs font-medium">{{ formatConvertedMoney(fareBreakdownPriceDetails.base_fare) }}</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-500">Taxes</span>
                                        <span class="text-xs font-medium">{{ quoteTaxBreakdownAvailable ? formatConvertedMoney(fareBreakdownPriceDetails.taxes) : 'Unavailable' }}</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-500">Fees</span>
                                        <span class="text-xs font-medium">{{ formatConvertedMoney(fareBreakdownPriceDetails.fees) }}</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-500">Service Charges</span>
                                        <span class="text-xs font-medium">{{ formatConvertedMoney(fareBreakdownPriceDetails.service_charges) }}</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-500">Surcharge</span>
                                        <span class="text-xs font-medium">{{ formatConvertedMoney(fareBreakdownPriceDetails.surcharge) }}</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-xs text-gray-500">Discount</span>
                                        <span class="text-xs font-medium">-{{ formatConvertedMoney(fareBreakdownPriceDetails.discount) }}</span>
                                    </div>
                                    <div v-if="appliedCoupon" class="flex justify-between items-center text-emerald-700">
                                        <span class="text-xs">Coupon {{ appliedCoupon.code }}</span>
                                        <span class="text-xs font-medium">-{{ couponSavedText }}</span>
                                    </div>
                                    <div class="border-t border-gray-200 pt-2">
                                        <div class="flex justify-between items-center">
                                            <span class="text-sm font-medium text-gray-900">Subtotal</span>
                                            <span class="text-sm font-semibold text-primary">{{ formatConvertedMoney(fareBreakdownPriceDetails.total_price) }}</span>
                                        </div>
                                    </div>
                                </div>
                                <div v-else>
                                    <div v-if="checkoutSelectedFares.length" class="bg-gray-50 p-3 space-y-2">
                                        <div class="flex justify-between items-center">
                                            <span class="text-xs text-gray-500">Base Fare</span>
                                            <span class="text-xs font-medium">
                                                {{ formatSelectedFaresMoney(checkoutSelectedFares) }}
                                            </span>
                                        </div>
                                        <div class="flex justify-between items-center">
                                            <span class="text-xs text-gray-500">Taxes & Fees</span>
                                            <span class="text-xs font-medium">{{ formatSelectedFaresTaxes(checkoutSelectedFares) }}</span>
                                        </div>

                                        <div class="border-t border-gray-200 pt-2">
                                            <div class="flex justify-between items-center">
                                                <span class="text-sm font-medium text-gray-900">Subtotal</span>
                                                <span class="text-sm font-semibold text-primary">
                                                    {{ formatSelectedFaresMoney(checkoutSelectedFares) }}
                                                </span>
                                            </div>
                                        </div>
                                        <div v-if="appliedCoupon && !isHakimiCheckout" class="flex justify-between items-center text-emerald-700">
                                            <span class="text-xs">Coupon {{ appliedCoupon.code }}</span>
                                            <span class="text-xs font-medium">-{{ couponSavedText }}</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="flex justify-between mt-3 items-center bg-gray-50 p-3 rounded">
                                    <span class="text-base sm:text-sm font-semibold text-gray-900">Add-ons Amount</span>
                                    <span class="text-sm sm:text-lg font-bold text-primary">
                                        {{ formatExtrasDisplayMoney() }}
                                    </span>
                                </div>
                                <div class="flex justify-between mt-3 sm:mt-4 items-center bg-gray-50 p-3  rounded">
                                    <span class="text-base sm:text-sm font-semibold text-gray-900">Total Amount</span>
                                    <span class="text-sm sm:text-lg font-bold text-primary">
                                        {{ formatLockedCheckoutTotal() }}
                                    </span>
                                </div>

                            </div>
                            <div class="sticky top-4">
                                <div class="bg-white shadow-sm border border-gray-200 overflow-hidden">
                                    <div class="bg-gray-50 border-b border-gray-200 p-3">
                                        <h2 class="text-base font-medium text-gray-900">Complete Booking</h2>
                                    </div>
                                    <div class="p-3">
                                        <div class="space-y-3">
                                            <CouponBox v-if="lockedPriceQuote" :quote-id="String(route.query.quote_id)"
                                                :coupon="appliedCoupon" :saved-text="couponSavedText"
                                                :total-text="formatLockedCheckoutTotal()" :disabled="isCouponLocked"
                                                @updated="lockedPriceQuote = $event" />
                                            <div class="flex items-start space-x-2">
                                                <input id="terms" v-model="termsAccepted" type="checkbox"
                                                    class="mt-1 h-4 w-4 shrink-0 cursor-pointer rounded border-gray-300 text-primary focus:ring-primary" />
                                                <Label for="terms" class="text-xs text-gray-500 leading-relaxed">
                                                    I understand and agree with the Privacy Policy, the User <a href="#"
                                                        class="text-primary hover:underline">Agreement and Terms</a> of
                                                    Service of Jetze.com.pkkkkk
                                                </Label>
                                            </div>
                                            <Button @click="showBookingPreview" :disabled="isSubmitting || !termsAccepted"
                                                class="w-full bg-primary hover:bg-primary/90 text-sm">
                                                {{ isSubmitting ? "Processing..." : "Save & Preview" }}
                                            </Button>
                                            <Button variant="outline" @click="openExtraServices"
                                                class="w-full border-primary text-primary hover:bg-primary/5 text-sm">
                                                <PlusCircle class="mr-2 h-4 w-4" />
                                                Add Extra Services
                                            </Button>
                                            <div v-if="globalError" class="text-red-500 text-xs text-center">{{
                                                globalError }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div v-if="isOpen" class="fixed inset-0 bg-black/20 backdrop-blur-sm flex items-center justify-center z-50 p-4">
            <div
                class="bg-white rounded-2xl shadow-2xl border border-gray-100 p-8 w-full max-w-2xl transition-all duration-300">

                <!-- Header with Spinner -->
                <div v-if="currentState < 2" class="text-center mb-8">
                    <div class="flex items-center justify-center mb-4">
                        <svg class="w-8 h-8 text-primary animate-spin mr-3" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4">
                            </circle>
                            <path class="opacity-75" fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                            </path>
                        </svg>
                        <h2 class="text-2xl font-bold text-gray-900">Ticket Status</h2>
                    </div>
                    <div class="w-16 h-0.5 bg-primary mx-auto rounded-full"></div>
                </div>

                <!-- Header with Check Mark (when complete) -->
                <div v-if="currentState === 2" class="text-center mb-8">
                    <div class="flex items-center justify-center mb-4">
                        <div class="w-8 h-8 bg-primary rounded-full flex items-center justify-center mr-3">
                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 13l4 4L19 7" />
                            </svg>
                        </div>
                        <h2 class="text-2xl font-bold text-primary">Complete</h2>
                    </div>
                    <div class="w-16 h-0.5 bg-primary mx-auto rounded-full"></div>
                </div>

                <!-- Progress Steps -->
                <div class="relative flex items-center justify-between mb-8 px-4">

                    <!-- Pending Ticket -->
                    <div class="flex flex-col items-center relative z-10">
                        <div :class="[
                            'w-8 h-8 rounded-full flex items-center justify-center border-2 transition-all duration-500',
                            currentState >= 0 ? 'bg-primary border-primary text-white shadow-lg shadow-primary/30' : 'bg-white border-gray-300 text-gray-400'
                        ]">
                            <svg v-if="currentState >= 0" class="w-4 h-4" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 13l4 4L19 7" />
                            </svg>
                            <span v-else class="text-xs font-bold">1</span>
                        </div>
                        <span class="mt-3 text-sm font-semibold text-gray-700">Pending</span>
                    </div>

                    <!-- Progress Line -->
                    <div class="flex-1 h-0.5 bg-gray-200 mx-6 rounded-full relative">
                        <div class="h-full bg-primary rounded-full transition-all duration-800 ease-out"
                            :style="{ width: currentState >= 1 ? '100%' : '0%' }"></div>
                    </div>

                    <!-- Booked Ticket -->
                    <div class="flex flex-col items-center relative z-10">
                        <div :class="[
                            'w-8 h-8 rounded-full flex items-center justify-center border-2 transition-all duration-500',
                            currentState >= 1 ? 'bg-primary border-primary text-white shadow-lg shadow-primary/30' : 'bg-white border-gray-300 text-gray-400'
                        ]">
                            <svg v-if="currentState >= 1" class="w-4 h-4" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 13l4 4L19 7" />
                            </svg>
                            <span v-else class="text-xs font-bold">2</span>
                        </div>
                        <span class="mt-3 text-sm font-semibold text-gray-700">Booked</span>
                    </div>

                    <!-- Progress Line -->
                    <div class="flex-1 h-0.5 bg-gray-200 mx-6 rounded-full relative">
                        <div class="h-full bg-primary rounded-full transition-all duration-800 ease-out"
                            :style="{ width: currentState >= 2 ? '100%' : '0%' }"></div>
                    </div>

                    <!-- Confirmed Ticket -->
                    <div class="flex flex-col items-center relative z-10">
                        <div :class="[
                            'w-8 h-8 rounded-full flex items-center justify-center border-2 transition-all duration-500',
                            currentState === 2 ? 'bg-primary border-primary text-white shadow-lg shadow-primary/30' : 'bg-white border-gray-300 text-gray-400'
                        ]">
                            <svg v-if="currentState === 2" class="w-4 h-4" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 13l4 4L19 7" />
                            </svg>
                            <span v-else class="text-xs font-bold">3</span>
                        </div>
                        <span class="mt-3 text-sm font-semibold text-gray-700">Confirmed</span>
                    </div>
                </div>

                <!-- Status Message -->
                <div class="text-center mb-8">
                    <div class="bg-gray-50 rounded p-6 border border-gray-100">
                        <p class="text-gray-700 font-medium text-lg">
                            {{
                                currentState === 0 ? 'Your ticket booking is pending...' :
                                    currentState === 1 ? 'Your ticket is booked! Awaiting confirmation...' :
                                        'Your ticket is confirmed! Ready to go!'
                            }}
                        </p>
                    </div>
                </div>

                <!-- Close Button -->
                <div class="flex justify-end">
                    <button :disabled="isDisabled == true" @click="closeDialogue"
                        class="px-8 py-2.5 bg-primary hover:bg-primary/90 text-white font-semibold rounded shadow-lg hover:shadow-xl transition-all duration-200 border-0">
                        View Booking
                    </button>
                </div>
            </div>
        </div>
    </div>


    <div v-if="showPreview && flight" class="min-h-screen bg-gray-50 py-4">
        <div class="max-w-7xl mx-auto px-3 sm:px-4">
            <!-- Progress Steps -->
            <div class="mb-3 rounded-xl border border-gray-200 bg-white px-3 py-2.5 sm:mb-4 sm:px-5 sm:py-3">
                <ol class="flex items-center gap-2 sm:gap-3">
                    <li class="flex shrink-0 items-center gap-1.5">
                        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-white">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                            </svg>
                        </span>
                        <span class="text-xs font-semibold text-gray-900 sm:text-sm">Information</span>
                    </li>
                    <li class="h-px flex-1 bg-gray-200" aria-hidden="true"></li>
                    <li class="flex shrink-0 items-center gap-1.5">
                        <span class="flex h-6 w-6 items-center justify-center rounded-full border border-gray-300 text-xs font-bold text-gray-400">2</span>
                        <span class="text-xs font-medium text-gray-500 sm:text-sm">Payment</span>
                    </li>
                    <li class="h-px flex-1 bg-gray-200" aria-hidden="true"></li>
                    <li class="flex shrink-0 items-center gap-1.5">
                        <span class="flex h-6 w-6 items-center justify-center rounded-full border border-gray-300 text-xs font-bold text-gray-400">3</span>
                        <span class="text-xs font-medium text-gray-500 sm:text-sm">E-Ticket</span>
                    </li>
                </ol>
            </div>
        </div>
        <ATFlowLoader
            v-if="isLoading"
            title="Preparing booking preview"
            message="We are validating traveller details, fare total, and selected add-ons."
            :steps="['Travellers', 'Add-ons', 'Preview']"
        />
        <div v-else class="max-w-7xl mx-auto px-3 sm:px-4">
            <!-- Preview Header -->
            <div class="mb-4">
                <div class="bg-white shadow-sm border border-gray-200 p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h1 class="text-xl font-semibold text-gray-900 mb-1">Booking Preview</h1>
                            <p class="text-gray-500 text-sm">Please review your booking details before completing the
                                payment</p>
                        </div>
                        <Button @click="backToForm" variant="outline" class="flex items-center gap-2">
                            <ArrowLeft class="w-4 h-4" />
                            Back to Form
                        </Button>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-5 gap-4">
                <!-- Preview Content -->
                <div class="lg:col-span-3 space-y-4">
                    <!-- Flight Details Preview -->
                    <div class="bg-white shadow-sm border border-gray-200">
                        <div class="bg-gray-50 border-b border-gray-200 p-3">
                            <h2 class="text-base font-medium text-gray-900">Flight Details</h2>
                        </div>
                        <div class="p-3 md:p-4">

                            <div class="hidden md:flex flex-wrap items-center gap-3 text-sm text-gray-600 mb-4">


                            </div>

                            <!-- Flight segments preview -->
                            <div v-for="(flight, flightIndex) in flight?.leg?.flights" :key="flightIndex">
                                <div v-for="(segment, segmentIndex) in flight?.segments" :key="segmentIndex">
                                    <!-- Layover Info -->
                                    <div v-if="segment?.layover_time"
                                        class="bg-amber-50 border-l-4 border-amber-400 p-3">
                                        <div class="flex items-center justify-center">
                                            <ClockIcon class="w-4 h-4 text-amber-600 mr-2" />
                                            <span class="text-xs font-medium text-amber-800">
                                                Layover: {{ moment.utc(moment.duration(segment.layover_time,
                                                    "minutes").asMilliseconds()).format("HH:mm") }}
                                            </span>
                                        </div>
                                    </div>
                                    <!-- Mobile Compact Segment -->
                                    <div class="md:hidden py-3">
                                        <div class="flex items-center gap-2">
                                            <img class="h-7 w-7 shrink-0 rounded border border-gray-200 object-contain"
                                                :src="segment?.operating_carrier?.logo" alt="Airline" />
                                            <div class="min-w-0 flex-1 truncate text-sm font-semibold text-gray-900">
                                                {{ segment?.operating_carrier?.name }}
                                                <span class="font-normal text-gray-400">· {{ segment?.flight_number }}</span>
                                            </div>
                                            <div class="shrink-0 text-xs font-medium text-gray-500">
                                                {{ moment.parseZone(segment?.departure_at).format("ddd, DD MMM") }}
                                            </div>
                                        </div>
                                        <div class="mt-2.5 grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3">
                                            <div class="min-w-0">
                                                <div class="text-base font-bold tabular-nums text-gray-900">
                                                    {{ moment.parseZone(segment?.departure_at).format("HH:mm") }}
                                                    <span class="text-xs font-semibold text-gray-500">{{ segment?.from?.iata }}</span>
                                                </div>
                                                <div class="truncate text-xs text-gray-500" :title="segment?.from?.name">{{ segment?.from?.name }}</div>
                                            </div>
                                            <div class="flex w-16 flex-col items-center">
                                                <span class="whitespace-nowrap text-[11px] font-medium text-gray-400">
                                                    {{ Math.floor(moment(segment?.arrival_at).diff(moment(segment?.departure_at), "minutes") / 60) }}h
                                                    {{ moment(segment?.arrival_at).diff(moment(segment?.departure_at), "minutes") % 60 }}m
                                                </span>
                                                <div class="relative mt-1 h-px w-full bg-primary/40">
                                                    <span class="absolute -left-0.5 -top-[3px] h-1.5 w-1.5 rounded-full bg-primary"></span>
                                                    <span class="absolute -right-0.5 -top-[3px] h-1.5 w-1.5 rounded-full bg-primary"></span>
                                                </div>
                                            </div>
                                            <div class="min-w-0 text-right">
                                                <div class="text-base font-bold tabular-nums text-gray-900">
                                                    <span class="text-xs font-semibold text-gray-500">{{ segment?.to?.iata }}</span>
                                                    {{ moment.parseZone(segment?.arrival_at).format("HH:mm") }}
                                                </div>
                                                <div class="truncate text-xs text-gray-500" :title="segment?.to?.name">{{ segment?.to?.name }}</div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="hidden md:block">
                                    <div class="flex items-center space-x-2">
                                                    <img class="w-8 h-8 border border-gray-200"
                                                        :src="segment?.operating_carrier?.logo" alt="Airline" />
                                                    <div>
                                                        <div class="text-sm font-medium text-gray-900">{{
                                                            segment?.operating_carrier?.name }}</div>
                                                        <div class="text-xs text-gray-500">{{
                                                            segment?.flight_number
                                                            }}</div>
                                                    </div>
                                                </div>
                                    <!-- Flight Segment -->
                                    <div class="p-4">
                                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                            <!-- Departure -->
                                            <div class="space-y-2">
                                                
                                                <div class="space-y-1">
                                                    <div class="text-sm font-medium text-gray-900">{{
                                                        formatDate(segment?.departure_at) }}</div>
                                                    <div class="text-xs text-gray-500">{{ segment?.from?.name }}
                                                        ({{
                                                            segment?.from?.iata }})</div>
                                                    <div class="text-xs text-gray-400">Terminal: {{
                                                        segment?.from_terminal?.[0] ?? "N/A" }}</div>
                                                </div>
                                            </div>
                                            <!-- Flight Path -->
                                            <div class="flex items-center justify-center">
                                                <div class="w-full max-w-xs">
                                                    <div class="flex items-center justify-between mb-1">
                                                        <span class="text-xs font-medium text-gray-900">{{
                                                            moment.parseZone(segment?.departure_at).format("HH:mm")
                                                            }}</span>
                                                        <span class="text-xs font-medium text-gray-900">{{
                                                            moment.parseZone(segment?.arrival_at).format("HH:mm")
                                                            }}</span>
                                                    </div>
                                                    <div class="relative">
                                                        <div
                                                            class="absolute left-0 top-1/2 transform -translate-y-1/2 w-2 h-2 bg-primary rounded-full">
                                                        </div>
                                                        <div
                                                            class="h-0.5 bg-gradient-to-r from-primary to-primary/30 mx-1">
                                                        </div>
                                                        <div
                                                            class="absolute right-0 top-1/2 transform -translate-y-1/2 w-2 h-2 bg-primary rounded-full">
                                                        </div>
                                                    </div>
                                                    <div class="flex items-center justify-between mt-1">
                                                        <span class="text-xs text-gray-400">{{
                                                            segment?.from?.iata
                                                            }}</span>
                                                        <span class="text-xs text-gray-400">{{ segment?.to?.iata
                                                            }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <!-- Arrival -->
                                            <div class="space-y-2 text-right">
                                                <div class="space-y-1">
                                                    <div class="text-sm font-medium text-gray-900">{{
                                                        formatDate(segment?.arrival_at) }}</div>
                                                    <div class="text-xs text-gray-500">{{ segment?.to?.name }}
                                                        ({{
                                                            segment?.to?.iata }})</div>
                                                    <div class="text-xs text-gray-400">Terminal: {{
                                                        segment?.to_terminal?.[0] ?? "N/A" }}</div>
                                                </div>
                                                <div class="text-xs text-gray-400">{{ segment?.aircraft?.model
                                                    }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Contact Information Preview -->
                    <div class="bg-white shadow-sm border border-gray-200">
                        <div class="bg-gray-50 border-b border-gray-200 p-3">
                            <h2 class="text-base font-medium text-gray-900">Contact Information</h2>
                        </div>
                        <div class="p-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                                <div>
                                    <div class="text-gray-500">Email</div>
                                    <div class="font-medium">{{ mainContact.email }}</div>
                                </div>
                                <div>
                                    <div class="text-gray-500">Phone</div>
                                    <div class="font-medium">{{ mainContact.phone }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Travellers Preview -->
                    <div class="bg-white shadow-sm border border-gray-200">
                        <div class="bg-gray-50 border-b border-gray-200 p-3">
                            <h2 class="text-base font-medium text-gray-900">Traveller Details</h2>
                        </div>
                        <div class="p-4 space-y-4">
                            <div v-for="(traveller, index) in travellers" :key="index"
                                class="border border-gray-200 p-3">
                                <h3 class="text-sm font-medium text-gray-900 mb-3">{{ traveller.type }} Traveller {{
                                    index +
                                    1 }}</h3>
                                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                                    <div>
                                        <div class="text-gray-500">Name</div>
                                        <div class="font-medium">{{ traveller.title }} {{ traveller.firstName }} {{
                                            traveller.lastName }}</div>
                                    </div>
                                    <div>
                                        <div class="text-gray-500">Gender</div>
                                        <div class="font-medium">{{ traveller.gender === 'M' ? 'Male' : 'Female' }}
                                        </div>
                                    </div>
                                    <div>
                                        <div class="text-gray-500">Date of Birth</div>
                                        <div class="font-medium">{{ moment(traveller.dob).format("DD MMM YYYY") }}</div>
                                    </div>
                                    <div>
                                        <div class="text-gray-500">Nationality</div>
                                        <div class="font-medium">{{ traveller.nationality }}</div>
                                    </div>
                                    <div>
                                        <div class="text-gray-500">Document Type</div>
                                        <div class="font-medium">{{ traveller.documentType }}</div>
                                    </div>
                                    <div>
                                        <div class="text-gray-500">Document Number</div>
                                        <div class="font-medium">{{ traveller.documentNo }}</div>
                                    </div>
                                    <div>
                                        <div class="text-gray-500">Expiry Date</div>
                                        <div class="font-medium">{{ moment(traveller.expiryDate).format("DD MMM YYYY")
                                            }}
                                        </div>
                                    </div>
                                    <div>
                                        <div class="text-gray-500">Issue Country</div>
                                        <div class="font-medium">{{ traveller.issueCountry }}</div>
                                    </div>
                                    <div>
                                        <div class="text-gray-500">State</div>
                                        <div class="font-medium">{{ traveller.state || '-' }}</div>
                                    </div>
                                    <div>
                                        <div class="text-gray-500">City</div>
                                        <div class="font-medium">{{ traveller.city || '-' }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Selected Extras Preview -->
                    <div v-if="selectedExtrasPreview.length > 0" class="bg-white  border border-gray-200 ">
                        <div class="bg-gray-100 px-6 py-4 border-b border-gray-200">
                            <h2 class="text-xl font-bold text-gray-900">Selected Flight Extras</h2>
                        </div>
                        <div class="p-6 border border-gray-200">
                            <div class="space-y-3">
                                <div v-for="item in selectedExtrasPreview"
                                    :key="`${item.tripIdx}-${item.type}-${item.journeyIdx}-${item.segmentIdx}-${item.passengerIdx}`"
                                    class="flex justify-between items-center text-sm bg-gray-50 p-3 border border-gray-200">
                                    <span class="text-gray-700 font-medium capitalize">
                                        {{ item.type }}: {{ item.title }} for traveller {{ Number(item.passengerIdx) + 1 }}
                                    </span>
                                    <span class="font-semibold text-gray-900">
                                        {{ formatConvertedMoney(item.money) }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Preview Sidebar -->
                <div class="lg:col-span-2">
                    <div class="bg-white shadow-sm border border-gray-200 overflow-hidden">
                        <div class="flex p-4 items-center justify-between ">
                            <h3 class="text-lg sm:text-xl font-semibold  text-gray-900">Price Details
                            </h3>
                            <Dialog>
                                <DialogTrigger as-child>
                                    <button
                                        class="px-3 py-1 text-xs font-medium text-white bg-primary rounded hover:bg-primary-dark">
                                        View Fare Rules
                                    </button>
                                </DialogTrigger>
                                <DialogContent class="sm:max-w-[600px] bg-white">
                                    <DialogHeader>
                                        <DialogTitle class="text-lg font-semibold text-gray-900">Fare Rules
                                        </DialogTitle>
                                        <DialogDescription class="text-sm text-gray-600">
                                            Terms and conditions for your booking
                                        </DialogDescription>
                                    </DialogHeader>

                                    <div class="max-h-[60vh] overflow-y-auto">
                                        <!-- Rules List -->
                                        <div class="space-y-4">
                                            <div v-for="(rule, index) in fareRules?.FareRuleListResponse?.FareRule?.[0]?.TextFareRule"
                                                :key="index" :class="[
                                                    'border-l-4 pl-4 py-2',
                                                    isImportantRule(rule?.name) ? 'border-amber-400 bg-amber-50' : 'border-primary bg-gray-50'
                                                ]">
                                                <div class="flex items-start">
                                                    <div class="flex-1">
                                                        <h4 class="text-sm font-medium text-gray-900 mb-1 capitalize">
                                                            {{ formatRuleName(rule?.name) }}
                                                        </h4>
                                                        <p class="text-sm text-gray-700 whitespace-pre-line">
                                                            {{ formatRuleValue(rule?.value) }}
                                                        </p>
                                                    </div>
                                                    <div v-if="isImportantRule(rule?.name)" class="ml-2">
                                                        <svg class="w-5 h-5 text-amber-500" fill="currentColor"
                                                            viewBox="0 0 20 20">
                                                            <path fill-rule="evenodd"
                                                                d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z"
                                                                clip-rule="evenodd" />
                                                        </svg>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Flight Reference -->
                                        <!-- <div v-if="fareRules?.FareRuleListResponse?.ReferenceList?.[0]?.Flight" class="mt-6">
                <div class="flex items-center mb-3">
                    <div class="h-px flex-1 bg-gray-200"></div>
                    <span class="px-3 text-xs font-medium text-gray-500">APPLIES TO FLIGHTS</span>
                    <div class="h-px flex-1 bg-gray-200"></div>
                </div>
                
                <div class="space-y-2">
                    <div v-for="flight in fareRules?.FareRuleListResponse?.ReferenceList?.[0]?.Flight" 
                         :key="flight.id"
                         class="flex items-center justify-between text-sm p-2 hover:bg-gray-50 rounded">
                        <div class="flex items-center space-x-3">
                            <span class="font-medium text-gray-900">
                                {{ flight.carrier }}{{ flight.number }}
                            </span>
                            <span class="text-gray-600">
                                {{ flight.Departure.location }} → {{ flight.Arrival.location }}
                            </span>
                        </div>
                       
                    </div>
                </div>
            </div> -->
                                    </div>

                                    <DialogFooter class="pt-4 border-t border-gray-200">
                                        <DialogClose as-child>
                                            <button
                                                class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 rounded hover:bg-gray-200 transition-colors duration-200">
                                                Close
                                            </button>
                                        </DialogClose>
                                    </DialogFooter>
                                </DialogContent>
                            </Dialog>
                        </div>
                        <div class="space-y-3">
                            <div v-for="(flight, flightIndex) in flight?.leg?.flights" :key="flightIndex">
                                <div v-for="(fare, fareIndex) in flight?.fares" :key="fareIndex">
                                    <div v-if="selectedFares?.includes(fare.ref_id)" class="bg-gray-50 p-3 space-y-2">
                                        <p class="text-xs font-semibold text-gray-700">
                                            {{ flight.from?.iata }} → {{ flight.to?.iata }}
                                        </p>
                                        <div class="flex justify-between items-center">
                                            <span class="text-xs text-gray-500">Base Fare</span>
                                            <span class="text-xs font-medium">{{ formatSelectedFareMoney(fare) }}</span>
                                        </div>
                                        <div class="flex justify-between items-center">
                                            <span class="text-xs text-gray-500">Taxes & Fees</span>
                                            <span class="text-xs font-medium">{{ formatSelectedFareTaxes(fare) }}</span>
                                        </div>
                                        <div v-if="ancillaries" class="flex justify-between items-center">
                                            <span class="text-xs text-gray-500">Add-ons</span>
                                            <span class="text-xs font-medium">{{ formatExtrasDisplayMoney(flightIndex) }}</span>
                                        </div>
                                        <div class="border-t border-gray-200 pt-2">
                                            <div class="flex justify-between items-center">
                                                <span class="text-sm font-medium text-gray-900">Subtotal</span>
                                                <span class="text-sm font-semibold text-primary">{{ formatSelectedFareMoney(fare) }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <CouponBox v-if="lockedPriceQuote" class="mt-3" :quote-id="String(route.query.quote_id)"
                            :coupon="appliedCoupon" :saved-text="couponSavedText" :disabled="isCouponLocked"
                            @updated="lockedPriceQuote = $event" />
                        <div class="flex justify-between mt-3 items-center bg-gray-50 p-3 rounded">
                            <span class="text-base sm:text-sm font-semibold text-gray-900">Add-ons Amount</span>
                            <span class="text-sm sm:text-lg font-bold text-primary">
                                {{ formatExtrasDisplayMoney() }}
                            </span>
                        </div>
                        <div class="flex justify-between mt-3 sm:mt-4 items-center bg-gray-50 p-3  rounded">
                            <span class="text-base sm:text-sm font-semibold text-gray-900">Total Amount</span>
                            <span class="text-sm sm:text-lg font-bold text-primary">
                                {{ formatLockedCheckoutTotal() }}
                            </span>
                        </div>
                        <Button @click="isConfirmBookingOpen = true" :disabled="isPaymentMethodsVisible || isSubmitting || !isLockedCheckoutTotalReady"
                            class="w-full bg-primary hover:bg-primary/50 text-white py-2 sm:py-2.5 rounded-lg font-medium text-xs sm:text-sm disabled:opacity-50">
                            <span v-if="isSubmitting" class="at-inline-spinner"></span>
                            {{ isSubmitting ? "Saving..." : "Confirm Booking" }}
                            <ArrowRight v-if="!isSubmitting" class="w-4 h-4" />
                        </Button>
                        <Dialog v-model:open="isConfirmBookingOpen">
                            <DialogContent class="max-w-md bg-white">
                                <DialogHeader>
                                    <DialogTitle class="text-lg font-semibold text-gray-900">Confirm Booking</DialogTitle>
                                    <DialogDescription class="text-sm text-gray-600">
                                        Are you sure you want to confirm this booking for {{ formatLockedCheckoutTotal() }}?
                                    </DialogDescription>
                                </DialogHeader>
                                <DialogFooter class="gap-2">
                                    <DialogClose as-child>
                                        <Button variant="outline">Cancel</Button>
                                    </DialogClose>
                                    <Button class="bg-primary hover:bg-primary/90 text-white" :disabled="isSubmitting"
                                        @click="submitBookingConfirmation">
                                        Confirm Booking
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    </div>
                </div>
            </div>
        </div>
    </div>

 


    <div v-if="isLowBalanceDialogOpen"
        class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50"
        @click.self="isLowBalanceDialogOpen = false">
        <div class="bg-white rounded shadow-xl max-w-md w-full p-6">
            <div class="flex items-start justify-between mb-4">
                <h3 class="text-lg font-medium text-gray-900">Low Balance Warning</h3>
                <button @click="isLowBalanceDialogOpen = false" class="text-gray-400 hover:text-gray-500">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <p class="text-sm text-gray-600 mb-6">
                Your balance is insufficient to confirm this booking. Please add funds to your account.
            </p>
            <div class="flex justify-end space-x-3">
                <button @click="isLowBalanceDialogOpen = false"
                    class="px-4 py-2 bg-white border border-gray-300 rounded text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button @click="$router.push({ name: 'Deposits' })"
                    class="px-4 py-2 bg-primary text-white rounded text-sm font-medium hover:bg-primary/20">
                    Go To Deposit
                </button>
            </div>
        </div>
    </div>
    <div v-if="isConfirmDialogOpen"
        class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50"
        @click.self="isConfirmDialogOpen = false">
        <div class="bg-white rounded shadow-xl max-w-md w-full p-6">
            <div class="flex items-start justify-between mb-4">
                <h3 class="text-lg font-medium text-gray-900">
                    <span v-if="paymentMethod === 'hold'">Book Now</span>
                    <span v-else-if="paymentMethod === 'pay'">Confirm Booking</span>
                </h3>
                <button @click="isConfirmDialogOpen = false" class="text-gray-400 hover:text-gray-500">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <p class="text-sm text-gray-600 mb-4">
                <span v-if="paymentMethod === 'hold'">Are you sure you want to book this?</span>
                <span v-else-if="paymentMethod === 'pay'">Are you sure you want to confirm this
                    booking?</span>
            </p>
            <div v-if="error" class="mb-4 p-3 bg-red-100 text-red-700 rounded text-sm">
                {{ error }}
            </div>
            <div class="flex justify-end space-x-3">
                <button @click="isConfirmDialogOpen = false"
                    class="px-4 py-2 bg-white border border-gray-300 rounded text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button @click="saveBooking"
                    class="px-4 py-2 bg-primary text-white rounded text-sm font-medium hover:bg-primary/20">
                    Confirm Booking
                </button>
            </div>
        </div>
    </div>
    <div v-if="isAlreadyBookedDialogOpen"
        class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50"
        @click.self="isAlreadyBookedDialogOpen = false">
    
        <div class="bg-white rounded-lg shadow-xl max-w-md w-full p-6">
    
            <!-- Header -->
            <div class="flex items-start justify-between mb-4">
                <h3 class="text-lg font-medium text-primary">
                    Booking Already Exists
                </h3>
    
                <button @click="isAlreadyBookedDialogOpen = false"
                    class="text-gray-400 hover:text-gray-500">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
    
            <!-- Message -->
            <p class="text-sm text-gray-600 mb-5">
                This traveler already has a confirmed booking for this flight.  
                Duplicate bookings are not allowed.
            </p>
    
           
            <!-- Actions -->
            <div class="flex justify-end">
                <button
                    @click="isAlreadyBookedDialogOpen = false"
                    class="px-4 py-2 bg-primary text-white rounded-lg text-sm font-medium hover:bg-primary/80">
                    OK
                </button>
            </div>
    
        </div>
    </div>
    <div v-if="isConfirmDialogOpen"
        class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50"
        @click.self="isConfirmDialogOpen = false">
        <div class="bg-white rounded shadow-xl max-w-md w-full p-6">
            <div class="flex items-start justify-between mb-4">
                <h3 class="text-lg font-medium text-gray-900">
                    <span v-if="paymentMethod === 'hold'">Book Now</span>
                    <span v-else-if="paymentMethod === 'pay'">Confirm Booking</span>
                </h3>
                <button @click="isConfirmDialogOpen = false" class="text-gray-400 hover:text-gray-500">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <p class="text-sm text-gray-600 mb-4">
                <span v-if="paymentMethod === 'hold'">Are you sure you want to book this?</span>
                <span v-else-if="paymentMethod === 'pay'">Are you sure you want to confirm this
                    booking?</span>
            </p>
            <div v-if="error" class="mb-4 p-3 bg-red-100 text-red-700 rounded text-sm">
                {{ error }}
            </div>
            <div class="flex justify-end space-x-3">
                <button @click="isConfirmDialogOpen = false"
                    class="px-4 py-2 bg-white border border-gray-300 rounded text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button @click="saveBooking"
                    class="px-4 py-2 bg-primary text-white rounded text-sm font-medium hover:bg-primary/20">
                    Confirm Booking
                </button>
            </div>
        </div>
    </div>
    <div v-if="showPaymentDialog" class="fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded shadow-xl max-w-md w-full p-6">
            <div class="flex items-start justify-between mb-4">
                <h3 class="text-lg font-medium text-gray-900">Enter Payment Details</h3>
                <button @click="closePaymentDialog" class="text-gray-400 hover:text-gray-500">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div id="card-element" class="mb-4 p-3 border rounded bg-gray-50"></div>
            <div v-if="paymentError" class="text-red-500 mb-2 text-sm">{{ paymentError }}</div>

            <div class="flex justify-end space-x-3">
                <Button @click="closePaymentDialog" class="bg-gray-200 text-gray-700">
                    Cancel
                </Button>
                <Button @click="handlePayment" :disabled="processing || !isLockedCheckoutTotalReady" class="bg-primary hover:bg-primary/90 text-white">
                    <span v-if="processing" class="at-inline-spinner"></span>
                    Pay {{ formatLockedCheckoutTotal() }}
                </Button>
            </div>
        </div>
    </div>
    <div v-if="showDialog" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
        <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
            <h3 class="text-lg font-semibold text-gray-900">Search expired</h3>
            <p class="mt-2 text-sm text-gray-600">
                This flight price is no longer valid. Please search again for the latest fare.
            </p>
            <div class="mt-6 flex justify-end">
                <Button @click="returnToFlightSearch" class="bg-primary text-white">
                    Search flights
                </Button>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* ---------- Traveller form fields ---------- */
.field-label {
    display: flex;
    align-items: baseline;
    gap: 0.25rem;
    margin-bottom: 0.375rem;
    color: #475569;
    font-size: 0.75rem;
    font-weight: 600;
    line-height: 1rem;
    white-space: nowrap;
}

.field-hint {
    margin-left: auto;
    color: #94a3b8;
    font-size: 0.65rem;
    font-weight: 500;
}

.field-error {
    margin-top: 0.25rem;
    color: #ef4444;
    font-size: 0.7rem;
    line-height: 1rem;
}

.choice-chip {
    height: 2.25rem;
    padding: 0 0.9rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.5rem;
    background: #ffffff;
    color: #334155;
    font-size: 0.8rem;
    font-weight: 500;
    transition: border-color 0.15s ease, background-color 0.15s ease, color 0.15s ease;
}

.choice-chip:hover {
    border-color: hsl(var(--primary) / 0.5);
}

.choice-chip.is-selected {
    border-color: hsl(var(--primary));
    background: hsl(var(--primary) / 0.08);
    color: hsl(var(--primary));
    font-weight: 600;
}

/* Inputs, selects, date pickers and country pickers share one look. */
.traveller-fields .field :deep(input),
.traveller-fields .field :deep(button) {
    display: flex;
    width: 100%;
    height: 2.75rem;
    align-items: center;
    justify-content: flex-start;
    gap: 0.5rem;
    padding: 0 0.75rem;
    border: 1px solid #e2e8f0;
    border-radius: 0.5rem;
    background: #ffffff !important;
    color: #0f172a;
    font-size: 0.875rem;
    font-weight: 400;
    box-shadow: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.traveller-fields .field :deep(button > span) {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.traveller-fields .field :deep(button svg) {
    flex: none;
    color: #94a3b8;
}

/* Keep select chevrons on the right edge. */
.traveller-fields .field :deep(button > svg:last-child:not(:first-child)) {
    margin-left: auto;
}

.traveller-fields .field :deep(input::placeholder) {
    color: #94a3b8;
}

.traveller-fields .field :deep(input:focus),
.traveller-fields .field :deep(button:focus-visible),
.traveller-fields .field :deep(button[data-state="open"]) {
    border-color: hsl(var(--primary));
    outline: none;
    box-shadow: 0 0 0 3px hsl(var(--primary) / 0.12);
}

.traveller-fields .field.has-error :deep(input),
.traveller-fields .field.has-error :deep(button) {
    border-color: #fca5a5;
}
.booking-form {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
}

.form-section {
    margin-bottom: 30px;
    background-color: #f9f9f9;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.traveller-card {
    background-color: white;
    padding: 20px;
    margin-bottom: 20px;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
}

.form-row {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 15px;
}

.form-group {
    flex: 1;
    min-width: 200px;
    margin-bottom: 15px;
}

label {
    display: block;
    margin-bottom: 5px;
    font-weight: 500;
}

.required {
    color: #e53e3e;
}

.form-control {
    width: 100%;
    padding: 8px 12px;
    border: 1px solid #d1d5db;
    border-radius: 4px;
    font-size: 14px;
}

.form-control:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
}

.is-invalid {
    border-color: #e53e3e;
}

.error-message {
    color: #e53e3e;
    font-size: 12px;
    margin-top: 4px;
}

.phone-input {
    width: 100%;
    height: 2.25rem;
    overflow: visible;
    border: 1px solid #e5e7eb;
    border-radius: 0.375rem;
    background: #ffffff;
    box-shadow: none;
    font-size: 0.875rem;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.phone-input:hover {
    border-color: #d1d5db;
}

.phone-input:focus-within {
    border-color: hsl(var(--primary));
    box-shadow: 0 0 0 2px hsl(var(--primary) / 0.2);
}

.phone-input.phone-input-error {
    border-color: #fca5a5;
}

.phone-input.phone-input-error:focus-within {
    border-color: #ef4444;
    box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.15);
}

.phone-input :deep(.vti__dropdown) {
    min-width: 5.25rem;
    padding: 0 0.625rem;
    border-radius: 0.375rem 0 0 0.375rem;
    background: #ffffff;
    color: #374151;
}

.phone-input :deep(.vti__dropdown:hover),
.phone-input :deep(.vti__dropdown.open) {
    background: #f9fafb;
}

.phone-input :deep(.vti__input) {
    min-width: 0;
    height: 100%;
    padding: 0 0.75rem;
    border-radius: 0 0.375rem 0.375rem 0;
    background: transparent;
    color: #111827;
    font-size: 0.875rem;
    line-height: 1.25rem;
}

.phone-input :deep(.vti__input::placeholder) {
    color: #9ca3af;
}

.phone-input :deep(.vti__input:focus) {
    outline: none;
    box-shadow: none;
}

.phone-input :deep(.vti__dropdown-list) {
    z-index: 60;
    width: min(22rem, calc(100vw - 3rem));
    max-height: 16rem;
    border: 1px solid #e5e7eb;
    border-radius: 0.375rem;
    background: #ffffff;
    box-shadow: 0 10px 25px rgba(15, 23, 42, 0.12);
}

.phone-input :deep(.vti__search_box) {
    position: sticky;
    top: 0;
    z-index: 1;
    box-sizing: border-box;
    width: 100%;
    margin: 0;
    padding: 0.5rem 0.75rem;
    border: 0;
    border-bottom: 1px solid #e5e7eb;
    background: #ffffff;
    font-size: 0.875rem;
}

.phone-input :deep(.vti__search_box:focus) {
    outline: none;
}

.phone-input :deep(.vti__dropdown-item) {
    padding: 0.5rem 0.75rem;
    color: #374151;
    font-size: 0.875rem;
}

.phone-input :deep(.vti__dropdown-item.highlighted) {
    background: hsl(var(--primary) / 0.1);
    color: hsl(var(--primary));
}

.global-error {
    background-color: #fee2e2;
    color: #b91c1c;
    padding: 12px;
    border-radius: 4px;
    margin-top: 20px;
    text-align: center;
}

.form-actions {
    margin-top: 30px;
    text-align: center;
}

.btn {
    padding: 10px 20px;
    border-radius: 4px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-primary {
    background-color: #3b82f6;
    color: white;
    border: none;
}

.btn-primary:hover:not(:disabled) {
    background-color: #2563eb;
}

.btn:disabled {
    opacity: 0.7;
    cursor: not-allowed;
}

.at-inline-spinner {
    display: inline-block;
    width: 1rem;
    height: 1rem;
    margin-right: 0.5rem;
    vertical-align: -0.125em;
    border: 2px solid rgba(255, 255, 255, 0.38);
    border-top-color: #ffffff;
    border-radius: 9999px;
    animation: at-inline-spin 0.7s linear infinite;
}

@keyframes at-inline-spin {
    to {
        transform: rotate(360deg);
    }
}

.seat-map-scroll {
    scrollbar-color: #d1d5db transparent;
    scrollbar-width: thin;
}

.seat-map-scroll::-webkit-scrollbar {
    height: 8px;
}

.seat-map-scroll::-webkit-scrollbar-track {
    background: transparent;
}

.seat-map-scroll::-webkit-scrollbar-thumb {
    background: #d1d5db;
    border-radius: 9999px;
}

.seat-map-scroll::-webkit-scrollbar-thumb:hover {
    background: #c4cbd5;
}

@media (max-width: 768px) {
    .form-row {
        flex-direction: column;
    }

    .form-group {
        min-width: 100%;
    }
}
</style>

```
