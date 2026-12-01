# Hotel Margin Implementation Plan

This document describes how to add a margin (markup) to TBO hotel prices, with rules that can be scoped to a country, city, hotel or star rating.

## Implementation Status

Implemented:

- `hotel_margins` migration, `HotelMargin` model, `HotelMarginService` (rule matching, calculation, star normalization).
- `HotelPriceQuoteService` applies the margin at PreBook: `aed_amount` = cost + margin, `selling_amount` converted from it, rule recorded in `adjustments_snapshot`, reconciliation check before saving. TBO Book still receives `provider_amount`.
- Search, load-more and details responses show marked-up prices. Customer responses no longer carry the TBO net fare (`total_fare`, `total_tax`, `day_rates`, `extra_guest_charges`, `recommended_selling_rate` are replaced or blanked; `provider_money` is removed from quote and snapshot). Customer booking `total_fare` and `currency` now come from the locked selling price.
- Admin responses (`/admin/hotels/bookings/...`) include provider cost, AED cost, margin amount and the applied rule. The admin booking page shows them.
- Admin CRUD at `/admin/hotels/margins` (admin role or `manage-bookings`), pages `HotelMargins.vue` and `HotelMarginForm.vue`, sidebar entry "Hotel Margins".
- Unit tests in `tests/Unit/HotelMarginServiceTest.php`.
- Scope in the admin form is country, city and star rating, chosen by search (or typed codes). Hotel-level rules were removed from the form and API validation by request; the matching code and column still support them, so no data migration is needed.

Not implemented, and why:

- **Cancellation refunds.** Wallet payments already return the full amount on cancellation, because the wallet debit only counts `confirmed` bookings; that includes the margin. Nomod/Tabby card refunds and deducting a TBO cancellation charge need the shape of TBO's `Cancel` response, which is not documented in this repo. Add them once a real cancel response is available.
- **Profit/loss report.** The report has no hotel data today, so hotel profit is visible per booking in admin only.
- **`RecommendedSellingRate` floor.** Not enforced, see Decisions.

Before use: run `php artisan migrate`, then create one global rule (all scopes empty) in Admin > Hotel Margins. With no rule, hotels are sold at cost.

## Current State

Hotels are sold at cost today. The customer pays the TBO net fare converted to their currency.

| Step | Where | What happens to the price |
| --- | --- | --- |
| Search / details | `HotelController::normalizeRoom` | `display_money` is the raw TBO `TotalFare` converted to the display currency |
| PreBook | `HotelPriceQuoteService::create` | `selling_amount` and `aed_amount` are set equal to the converted provider fare; `adjustments_snapshot` is `[]` |
| Reserve | `HotelBookingPricingService::createSnapshot` | The quote is copied unchanged into `hotel_booking_price_snapshots` |
| Wallet payment | `AgentWalletBalanceService` | Debits the snapshot `aed_amount` |
| Nomod / Tabby payment | `HotelNomodHostedCheckoutService`, `HotelTabbyCheckoutController` | Charge the snapshot `selling_amount` |
| TBO Book | `HotelController::reserve` / `book` | Sends `provider_amount` as `TotalFare` |

The pricing tables already separate cost from selling price:

- `provider_amount`, `provider_currency`: TBO net fare, exactly as returned.
- `provider_aed_amount`: the cost in AED.
- `aed_amount`: the selling price in AED.
- `selling_amount`, `selling_currency`: the selling price in the customer's currency.
- `adjustments_snapshot`: the list of adjustments that explain the difference.

Because every payment method reads the snapshot, a margin applied when the quote is created reaches all of them without changes to payment code. TBO keeps receiving its own net amount.

## How The Margin Works

All margin math is done in AED on the booking total, the same way flights do it in `CommercialPricingService::applyAdjustment`.

```
cost_aed     = provider_aed_amount
margin_aed   = percentage rule: round(cost_aed * value / 100, 2)
               amount rule:     value * multiplier   (see Amount Basis)
aed_amount   = cost_aed + margin_aed
selling      = aed_amount converted to selling_currency
```

Example with an 8% rule:

| | Amount |
| --- | --- |
| TBO net | USD 100.00 |
| Cost in AED (`provider_aed_amount`) | AED 367.25 |
| Margin | AED 29.38 |
| Selling in AED (`aed_amount`) | AED 396.63 |
| Sent to TBO at Book | USD 100.00 |

The percentage is a markup on cost, not a margin on the selling price. This matches the flight rules, so profit reports use one definition.

### Amount Basis

A fixed-amount rule needs a multiplier. The rule stores which one applies:

| `amount_basis` | Multiplier |
| --- | --- |
| `per_booking` | 1 |
| `per_room` | number of rooms (`count(pax_rooms)`) |
| `per_room_night` | rooms × nights (`check_out - check_in`) |
| `per_pax` | total guests: adults + children, summed over every room |
| `per_pax_night` | total guests × nights |

`per_pax` is the default in the admin form. Example: 2 rooms with 2 + 3 guests and a AED 25 rule gives 5 × 25 = AED 125, whatever the number of nights.

Percentage rules ignore `amount_basis`.

## Rule Scopes

Each rule has four optional scope fields. An empty field means "any".

| Scope field | Matches against | Source |
| --- | --- | --- |
| `country_codes` | Hotel country, ISO 2-letter | `tbo_hotels.country_code` |
| `city_codes` | TBO city code | `tbo_hotels.city_code` |
| `hotel_codes` | TBO hotel code | `HotelCode` in the TBO result |
| `star_ratings` | Star rating as an integer 1–5 | `tbo_hotels.hotel_rating`, normalized |

Rules for matching:

- All filled scope fields on a rule must match (AND). A rule with `city_codes = [Dubai]` and `star_ratings = [5]` applies only to 5-star hotels in Dubai.
- Within one field, any listed value matches (OR).
- A rule with all four fields empty is the global default.
- Only active rules inside their validity dates are considered.

### Which Rule Wins

Exactly one rule applies to a room. Rules do not stack. When several match, the most specific wins:

| Scope filled | Specificity points |
| --- | --- |
| `hotel_codes` | 8 |
| `city_codes` | 4 |
| `country_codes` | 2 |
| `star_ratings` | 1 |

Add the points for every filled field. The highest total wins. Ties are broken by the higher `priority`, then the higher `id`.

Example rule set:

| Rule | Scope | Points | Value |
| --- | --- | --- | --- |
| A | (none) | 0 | 8% |
| B | country AE | 2 | 10% |
| C | city Dubai | 4 | 12% |
| D | city Dubai + 5 star | 5 | 15% |
| E | hotel 1234567 | 8 | 6% |

- A 5-star hotel in Dubai gets D (15%).
- A 3-star hotel in Dubai gets C (12%).
- A hotel in Abu Dhabi gets B (10%).
- Hotel 1234567 gets E (6%), even though it is a 5-star in Dubai.
- A hotel in London gets A (8%).

### Star Rating Normalization

`tbo_hotels.hotel_rating` is stored as the raw TBO string (for example `FourStar`), not a number. The frontend already parses it in `starNumber()` in `HotelSearch.vue`. The backend needs the same conversion in one place so rules can store integers:

- `OneStar`…`FiveStar`, or a leading digit, map to 1–5.
- Anything else (`All`, empty, unknown) maps to `null`.
- A hotel with a `null` rating never matches a rule that has `star_ratings` filled.

### Hotels Missing From `tbo_hotels`

Search results can include a hotel code with no static row. For those hotels:

- `hotel_codes` rules still work, because the code comes from the TBO result.
- `star_ratings` rules do not match.
- City and country fall back to the search session's `destination_code` when `destination_type` is a city or country search. Otherwise they do not match.
- The global rule still applies, so the hotel is never sold without a margin.

## Database

New table `hotel_margins`:

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint | |
| `title` | string | Admin label |
| `provider` | string(32) | Default `tbo`; allows a second supplier later |
| `margin_type` | string | `percentage` or `amount` |
| `margin_value` | decimal(10,2) | Percent, or AED for amount rules |
| `amount_basis` | string | `per_booking`, `per_room`, `per_room_night`; used only for `amount` |
| `country_codes` | json, nullable | Array of ISO codes |
| `city_codes` | json, nullable | Array of TBO city codes |
| `hotel_codes` | json, nullable | Array of TBO hotel codes |
| `star_ratings` | json, nullable | Array of integers 1–5 |
| `booking_start_date`, `booking_end_date` | date, nullable | Rule applies to bookings made in this window |
| `stay_start_date`, `stay_end_date` | date, nullable | Rule applies when check-in falls in this window |
| `priority` | integer | Default 0; tie-breaker |
| `is_active` | boolean | Default true |
| timestamps | | |

No change is needed to `hotel_price_quotes` or `hotel_booking_price_snapshots`.

### `adjustments_snapshot` Shape

One entry per applied rule, stored on the quote and copied to the booking snapshot:

```json
[
  {
    "type": "hotel_margin",
    "rule_id": 4,
    "rule_title": "Dubai 5 star",
    "calculation_type": "percentage",
    "configured_value": "15.00",
    "amount_basis": null,
    "multiplier": 1,
    "matched_scope": { "city_code": "115936", "star_rating": 5 },
    "amount_before_aed": "367.25",
    "signed_amount_aed": "55.09",
    "amount_after_aed": "422.34"
  }
]
```

The snapshot is what reports and audits read. Editing or deleting a rule later must not change past bookings.

## Backend Changes

### 1. `HotelMarginService` (new)

One service owns rule matching and the calculation. Both search and PreBook call it, so they cannot disagree.

- `resolveRule(array $context): ?HotelMargin` — picks the winning rule. Context: `hotel_code`, `city_code`, `country_code`, `star_rating`, `check_in`, `provider`.
- `apply(string $costAed, ?HotelMargin $rule, int $rooms, int $nights): array` — returns `amount_before`, `signed_amount`, `amount_after` and the snapshot entry.
- Loads active rules once per request and matches in memory. A search returns many hotels, so it must not query per hotel.

### 2. `HotelPriceQuoteService::create`

- Build the context from the prebook: hotel code from `hotel_prebooks.hotel_code`, city/country/rating from `tbo_hotels`, dates and rooms from the search session.
- Keep `provider_amount` and `provider_aed_amount` unchanged.
- Set `aed_amount` to cost plus margin.
- Set `selling_amount` to `aed_amount` converted from AED to the selling currency.
- Write the snapshot entry into `adjustments_snapshot`.
- Assert `provider_aed_amount + sum(signed_amount_aed) == aed_amount` before saving, as the flight quote does in `assertQuoteReconciles`.

### 3. Search and details display

`HotelController::normalizeRoom` builds `display_money` from the raw fare. Change it to:

1. Convert the room `TotalFare` to AED.
2. Apply the resolved rule.
3. Convert the result to the display currency.

`normalizeSearchResults` already loads the `tbo_hotels` rows for the result set, so the context is available there without extra queries. `lowest_total_fare` and the lowest-room sort must use the marked-up amount.

Search prices stay indicative. The PreBook quote is the authoritative price.

### 4. Stop exposing net cost

These fields are returned to customers today and reveal the cost once a margin exists:

- `total_fare`, `total_tax`, `day_rates`, `recommended_selling_rate`, `lowest_total_fare` on rooms and hotels.
- `provider_money` in `normalizePriceQuote` and `normalizeBookingPriceSnapshot`.
- `total_fare` and `currency` in `normalizeBooking`.

Return marked-up values or remove them from non-admin responses. The frontend pages fall back to `total_fare` when `display_money` or `selling_money` is missing (`HotelSearch.vue`, `HotelDetails.vue`, `HotelBookings.vue`, `HotelBookingDetails.vue`, `HotelPaymentView.vue`), so those fallbacks need updating in the same change.

### 5. Cancellation and refunds

Decision: the margin is refunded on cancellation. The customer loses only what TBO charges, never the margin.

- Refund = amount paid (`aed_amount` / `selling_amount` from the snapshot) minus the TBO cancellation charge converted at the booking's locked rate.
- The cancellation charge is TBO's own amount (cost), not marked up. Do not apply the margin rule to `cancel_policies`.
- Percentage charges in `cancel_policies` apply to the TBO cost, so compute them against `provider_amount`, not the marked-up price.
- The refund must cover both payment methods: wallet credit for wallet payments, gateway refund (Nomod/Tabby) for card payments.
- Today `cancelBooking` has no refund or ledger step. Add one that writes the refund from the snapshot and records the charge separately, so reports show lost margin versus TBO fees.

### 6. Admin CRUD

Follow the segment margin pattern:

- `HotelMarginController` with resource routes, next to `segment-margins` in `routes/api.php`.
- Vue pages `HotelMargins.vue`, `NewHotelMargin.vue`, `UpdateHotelMargin.vue`, registered in `admin.routes.js` and `Sidebar.vue`.
- Scope pickers reuse the existing `hotels/suggestions` endpoint for country, city and hotel lookup.
- Validation: `margin_value >= 0`; percentage capped at a sensible maximum; `amount_basis` required when `margin_type = amount`; star ratings limited to 1–5.

### 7. Admin booking view and reports

- `HotelBookingDetails.vue` (admin): show cost, margin, selling price and the rule that applied, read from the booking snapshot.
- Profit/loss report: add hotel bookings using `aed_amount - provider_aed_amount` from the snapshot.

## Edge Cases

- **No rule matches and no global rule exists**: sell at cost with an empty `adjustments_snapshot`, and log a warning. Recommended: seed one global rule so this never happens.
- **Rule changes between search and PreBook**: the customer may see a different price at checkout. PreBook already tells the user the price is confirmed at that step; the locked quote wins.
- **TBO price changes at PreBook**: the margin is recalculated on the new TBO fare, since the quote is built from the PreBook response.
- **Rounding**: round the margin to AED precision before adding it, so the displayed and charged amounts cannot differ by hidden fractions.
- **TBO recommended selling rate**: TBO sometimes returns `RecommendedSellingRate` on a room. It is the price TBO suggests you show customers. It is a suggestion about price consistency, not a cost. See Open Decisions.

## Decisions

1. **Percentage and fixed amount**: both are supported (`margin_type` plus `amount_basis`). Each rule picks one.
2. **Margin is refunded on cancellation**: see section 5.
3. **Customers only**: there are no agents, so no audience field and a single price per room. The wallet payment path stays as it is, but margins do not depend on who pays.
4. **TBO `RecommendedSellingRate`**: not enforced in v1. What it is: a price TBO suggests for showing the room publicly. Some suppliers require you not to publish below it, to keep rates consistent with other sellers. If your TBO contract says that, the selling price must be at least that rate. Ask your TBO account contact. If yes, add a floor after the margin is applied and record it as a second adjustment; otherwise skip it.

## Implementation Order

1. Migration and `HotelMargin` model.
2. `HotelMarginService` with unit tests for rule matching and the calculation.
3. `HotelPriceQuoteService` change. Payments now include the margin.
4. Search and details display, and removal of net cost fields from customer responses.
5. Cancellation refunds (margin returned, TBO charge kept).
6. Admin CRUD pages.
7. Admin booking view and profit/loss report.

Steps 3 and 4 must ship together. Shipping step 3 alone makes the checkout price higher than the search price.

## Tests

- Rule matching: each scope alone, combined scopes, specificity order, priority tie-break, inactive and out-of-date rules, hotel with no static row, unknown star rating.
- Calculation: percentage, each `amount_basis`, rounding, zero-value rule.
- Quote: `provider_amount` unchanged, `aed_amount` reconciles with the snapshot, `selling_amount` matches the conversion.
- Booking: the snapshot copies the adjustments; TBO Book request still carries `provider_amount`.
- Payment: wallet, Nomod and Tabby charge the marked-up amount.
- Search: `display_money` equals the PreBook selling amount for the same room when the TBO fare and rates are unchanged.
