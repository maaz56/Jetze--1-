<?php

// Content of the server-rendered home page. Admin-managed popular routes are
// listed first; these fill in the rest.

return [
    'routes' => [
        ['LHE', 'Lahore', 'KHI', 'Karachi'], ['ISB', 'Islamabad', 'JED', 'Jeddah'], ['KHI', 'Karachi', 'DXB', 'Dubai'],
        ['LHE', 'Lahore', 'DXB', 'Dubai'], ['ISB', 'Islamabad', 'KHI', 'Karachi'], ['PEW', 'Peshawar', 'DXB', 'Dubai'],
        ['ISB', 'Islamabad', 'LHR', 'London'], ['LHE', 'Lahore', 'MAN', 'Manchester'], ['KHI', 'Karachi', 'RUH', 'Riyadh'],
        ['ISB', 'Islamabad', 'MED', 'Medinah'], ['LHE', 'Lahore', 'IST', 'Istanbul'], ['SKT', 'Sialkot', 'SHJ', 'Sharjah'],
        ['MUX', 'Multan', 'DXB', 'Dubai'], ['KHI', 'Karachi', 'ISB', 'Islamabad'], ['LHE', 'Lahore', 'JED', 'Jeddah'],
        ['ISB', 'Islamabad', 'YYZ', 'Toronto'], ['KHI', 'Karachi', 'LHR', 'London'], ['LHE', 'Lahore', 'RUH', 'Riyadh'],
        ['ISB', 'Islamabad', 'AUH', 'Abu Dhabi'], ['PEW', 'Peshawar', 'RUH', 'Riyadh'],
    ],

    // IATA code => name. Logos come from public/images/airlines/{code}.png|svg
    'airlines' => [
        'EK' => 'Emirates', 'QR' => 'Qatar Airways', 'PK' => 'PIA', 'SV' => 'Saudia', 'PA' => 'Airblue',
        'FZ' => 'Flydubai', 'EY' => 'Etihad Airways', 'TK' => 'Turkish Airlines', 'GF' => 'Gulf Air',
        'KU' => 'Kuwait Airways', 'WY' => 'Oman Air', 'G9' => 'Air Arabia', 'UL' => 'SriLankan Airlines',
        'TG' => 'Thai Airways', 'PF' => 'AirSial', 'ER' => 'Serene Air',
    ],

    // Unsplash photo ids. A photo set on a popular route in admin takes precedence.
    'destination_photos' => [
        'DXB' => 'photo-1512453979798-5ea266f8880c', 'ISB' => 'photo-1598894109724-4f40f09a5601',
        'LHR' => 'photo-1513635269975-59663e0ac1ad', 'JED' => 'photo-1591604129939-f1efa4d9f7fa',
        'IST' => 'photo-1524231757912-21f4fe3a7200', 'DOH' => 'photo-1579606032836-db40fe5a2497',
        'KHI' => 'photo-1589182373726-e4f658ab50f0', 'SHJ' => 'photo-1518684079-3c830dcef090',
        'RUH' => 'photo-1586724237569-f3d0c1dee8c6',
    ],

    // Hotel and holiday offers: category, title, description, photo id, link
    'offers' => [
        ['Hotels', 'Instant savings: Up to 25% OFF* on hotels', 'Grab this great value deal on your next luxury stay.', 'photo-1566073771259-6a8506099945', '/hotel/search'],
        ['Hotels', 'LUXURY RESORT ESCAPES: FLAT 20% OFF', 'Enjoy complimentary breakfast & spa credits on top stays.', 'photo-1582719478250-c89cae4dc85b', '/hotel/search'],
        ['Holidays', 'Baku & Istanbul 7-Day All-Inclusive Vacation', 'Guided tours, 4-star boutique hotels, and seamless transfers.', 'photo-1524231757912-21f4fe3a7200', '/holidays'],
        ['Holidays', 'Dubai Desert Safari & Luxury City Tour', 'Experience 5-day curated getaway package with private guide.', 'photo-1512453979798-5ea266f8880c', '/holidays'],
        ['Hotels', 'Beachfront Villa Discounts Up to 30%', 'Unwind at luxury beachfront properties worldwide.', 'photo-1540555700478-4be289fbecef', '/hotel/search'],
        ['Hotels', 'City Center Boutique Hotels Special', 'Stay right in the center with exclusive member pricing.', 'photo-1564501049412-61c2a3083791', '/hotel/search'],
    ],

    // Image in public/assets/art, title, text
    'features' => [
        ['credit-card', '100% Secured Payments', 'Visa, Mastercard & Encrypted Gateway'],
        ['high-voltage', 'Instant E-Ticketing', 'Fast PNR confirmation & E-tickets'],
        ['airplane-departure', '450+ Airline Partners', 'Direct global wholesale rates & cheap fares'],
        ['label', 'Jetze Exclusive Hotels', 'Avail lowest price guarantee on top stays'],
        ['headphone', '24/7 Dedicated Support', 'Real travel agents always on standby'],
    ],
];
