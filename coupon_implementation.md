# Coupon module (flights only)

Customers enter a code at checkout and get a discount. It is a separate module
under "Markup & Discount". Only the route-matching logic is shared with promotions.

## Rules

- Discount only: flat AED or percentage (with optional maximum cap).
- One coupon per booking, applied **after** promotion and segment margin.
- Calculated on the fare only, not on baggage, seats or meals.
- The full coupon value comes off the fare total, **even if the price goes below provider cost**.
  There is no margin-based cap.
- At least AED 1 stays payable, because a payment gateway cannot charge zero.
- Flat values are stored in AED. Display currency uses the rate locked on the quote.
- Route, airline, reservation type and travel dates are checked on the **outbound** leg.
- Usage limits count reserved and confirmed uses.

## Approach

| Option | Trade-off |
|---|---|
| **A. Separate module, shared targeting (chosen)** | One place for route logic. Needs a small refactor in `PromotionService`. |
| B. Copy the whole promotion module | Faster to start, but two matching logics drift apart. |
| C. Add a `code` column to `promotions` | A mistake could apply a coupon automatically, without a code. |

## Data

**coupons**: `code` (unique, stored uppercase), `title`, `is_active`, `batch_id`,
`discount_type` (amount | percentage), `discount_value`, `max_discount_aed`, `min_fare_aed`,
`starts_at`, `expires_at`, `travel_start_date`, `travel_end_date`,
`usage_limit`, `per_user_limit`, `first_booking_only`,
`airline_id`, `reservation_type`, `promotion_type` (all | sector | region),
departure/arrival `airports` and `countries`.

**coupon_redemptions**: `coupon_id`, `user_id`, `price_quote_id`, `booking_id`,
`aed_amount`, `status` (reserved | confirmed | released).

The applied discount is also one `price_quote_adjustments` row (`type = coupon`,
negative `aed_amount`). Snapshot, payment and refunds already read these rows.

## Phases

### 1. Database and admin API
- Migrations and models for both tables.
- Admin endpoints: list, create, edit, deactivate, bulk generate N codes.
- **Protect them with login and an admin-role check.** The project has no admin
  middleware yet, so add one.
- A used coupon can be deactivated but not deleted.
- Done when: an admin can create and list coupons, and a customer account gets 403.

### 2. Shared flight targeting
- Move route, airline, reservation-type and date matching out of `PromotionService`
  into one shared class used by both.
- Done when: the existing promotion tests give the same results as before.

### 3. Apply and remove on the quote (implemented, not yet tested)
- `POST` / `DELETE flight-quotes/{uuid}/coupon`, logged-in owner only, rate limited
  to stop code guessing.
- Checks: active, dates, limits, minimum fare, first booking, targeting.
- Writes the adjustment row and updates the quote's AED and display totals.
- Re-apply the coupon if `refreshProviderPricing` rebuilds adjustments.
- Show the coupon as its own line; keep it out of "service charges"
  (`FareBreakdownPricingService`).
- Done when: the quote total drops by the right amount, survives an ancillary
  change, and remove restores the old total.

### 4. Usage through booking and payment (implemented, not yet tested)
- Reserve **before** the provider booking call, with a row lock, so two people
  cannot take the last use and a PNR is never created at a price we then refuse.
- Release if the provider booking fails.
- Confirm when the booking status becomes paid (ticketed) and release when it is
  cancelled or failed, from one `FlightBookings` model hook, so every payment
  path is covered.
- Expiry and `saveQuietly` paths fire no model events, so the usage count also
  ignores reservations whose booking has expired unpaid.
- Coupon changes are locked while the same quote is being booked.
- A paid booking that is later voided or refunded stays "used". The refund is based
  on what the customer paid.
- Done when: limits hold across paid, expired, cancelled and failed bookings.

### 5. Admin pages and checkout (implemented, not yet tested)
- Admin: list, form (copied from the promotion form, including sector/region),
  bulk generate, usage count. Add "Coupons" to `Sidebar.vue`.
- Checkout (`ATCustomerFlightCheckout.vue`): code box, Apply, Remove, error reason,
  discount line.
- Booking detail pages label every non-margin adjustment "Promotion"; add "Coupon".

### 6. Manual testing
- Flat and percentage, with AED and USD display.
- Right route and wrong route, round trip.
- Expired code, limit reached, second use by the same user.
- Coupon larger than the margin (the full value must still come off).
- Coupon larger than the fare (AED 1 stays payable).
- Pay with Nomod and with Tabby; let one booking expire and reuse the code.

## Not included
Hotels, stacking several coupons, coupons for specific customers, showing coupons
in search results.
