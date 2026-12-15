<?php

return [
    'base_url' => env('TBO_HOTEL_BASE_URL', 'https://api.tbotechnology.in/HotelAPI'),
    'username' => env('TBO_HOTEL_USERNAME'),
    'password' => env('TBO_HOTEL_PASSWORD'),
    'timeout_search' => (int) env('TBO_HOTEL_TIMEOUT_SEARCH', 23),
    'timeout_prebook' => (int) env('TBO_HOTEL_TIMEOUT_PREBOOK', 23),
    'timeout_book' => (int) env('TBO_HOTEL_TIMEOUT_BOOK', 120),
    'connect_timeout' => (int) env('TBO_HOTEL_CONNECT_TIMEOUT', 15),
    // TBO requires BookingDetail to be called this many seconds after the Book response.
    'booking_detail_delay' => (int) env('TBO_HOTEL_BOOKING_DETAIL_DELAY', 120),
    // A PreBook price change above this percentage must be accepted again by the guest.
    'price_change_tolerance_percent' => (float) env('TBO_HOTEL_PRICE_CHANGE_TOLERANCE', 0.5),
];
