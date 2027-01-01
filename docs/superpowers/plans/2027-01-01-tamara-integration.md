# Tamara BNPL Integration Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
>
> Repo rules: do **not** run `npm run build` (AGENTS.md). Commit only when the user asks.

**Goal:** Add Tamara (Pay-in-3 / instalments) as a card-style payment option for B2C flight bookings (AT + Hakimi) and hotel (TBO) reservations, mirroring the existing Tabby integration.

**Architecture:** Tamara is a redirect-based BNPL provider with three steps (checkout session → authorise → capture), exactly like Tabby's authorise/capture split. We add a `TamaraService` (API client), `TamaraPaymentReconciler` (idempotent state machine driven by webhook, return page and a scheduled sweep), flight + hotel checkout controllers, a webhook controller (JWT-verified), and the frontend option. Existing `payment_attempts` / `hotel_payment_attempts` tables and the fulfilment jobs (`FulfilAtNomodPayment`, `FulfilTboNomodPayment`) are reused; only the provider whitelist changes.

**Tech Stack:** Laravel (PHP, Pest tests, `Http::fake`), Vue 3 + Vite frontend, Laravel scheduler, Tamara Public API v2.0.

**Spec:** https://docs.tamara.co/ (OpenAPI "Tamara Public APIs v2.0"). Reference implementations in this repo: `app/Services/TabbyService.php`, `app/Services/TabbyPaymentReconciler.php`, `app/Http/Controllers/Api/TabbyCheckoutController.php`, `HotelTabbyCheckoutController.php`, `TabbyWebhookController.php`, `app/Console/Commands/RegisterTabbyWebhook.php`, `SyncPendingTabbyPayments.php`, `resources/js/components/payment/TabbyCheckoutButton.vue`.

## Decisions (confirmed by the user, 2027-01-01)

- **Settlement currency: AED only** for now (`TAMARA_CURRENCY=AED`); other booking currencies are converted to AED.
- **`risk_score`: fixed `0`.**
- **Scope: flights only first** (AT + Hakimi B2C). Hotel work (Task 5, hotel parts of Tasks 3/6/7/8/10) is deferred to a second phase; build the reconciler and webhook so hotel support is a drop-in later, but do not wire hotel routes/UI now.
- **Execution: native** (superpowers:executing-plans), one fresh review of the whole branch at the end.

## Global Constraints

- Base URLs: sandbox `https://api-sandbox.tamara.co`, production `https://api.tamara.co`. Auth: `Authorization: Bearer {TAMARA_API_TOKEN}`.
- Endpoints (from docs): `POST /checkout`, `POST /orders/{order_id}/authorise`, `POST /payments/capture`, `POST /payments/simplified-refund/{order_id}`, `POST /orders/{order_id}/cancel`. Write endpoints accept `X-Idempotency-Key`.
- Webhook auth: JWT (HS256) signed with the **Notification token**, sent as `tamaraToken` query param and `Authorization: Bearer`. Verify signature; never trust the payload — re-read the order from the API (same rule as Tabby).
- Webhook event types: `order_approved`, `order_declined`, `order_authorised`, `order_canceled`, `order_captured`, `order_refunded`, `order_expired`. The `approved` event is mandatory at registration.
- Order statuses: `new`, `approved`, `authorised`, `partially_captured`, `fully_captured`, `partially_refunded`, `fully_refunded`, `updated`, `canceled`, `declined`, `expired`.
- Countries `SA, AE, BH, KW, OM`; currencies `SAR, AED, BHD, KWD, OMR`. **Scope limit (YAGNI): settlement currency must be a 2-decimal currency (`AED` or `SAR`)**; BHD/KWD/OMR (3 decimals) are out of scope. Phone calling codes allowed by default: `971,966,973,965,968` (env `TAMARA_ALLOWED_PHONE_CODES`).
- Expiry: checkout 30 min, un-authorised order 72 h. **An authorised order that is not captured is auto-captured after 21 days** — so any authorised order we decide not to fulfil must be explicitly cancelled.
- Refund only for captured amounts; cancel only for `authorised` orders. Min amount 0.1.
- `order_reference_id` = our `PaymentAttempt.reference_id` (`JETZE-FLIGHT-{id}-{RAND}` / `JETZE-HOTEL-{id}-{RAND}`); the hotel prefix routes webhooks to hotel vs flight (same as Tabby).
- Already added to `.env`: `TAMARA_API_TOKEN`, `TAMARA_NOTIFICATION_TOKEN`, `TAMARA_PUBLIC_KEY`, `TAMARA_API_BASE_URL`, `TAMARA_CURRENCY`, `TAMARA_ALLOWED_PHONE_CODES`, `TAMARA_TIMEOUT_SECONDS`. Tokens are empty until Tamara issues them; all automated tests must run without real tokens.
- Column reuse (no new payment columns): Tamara `checkout_id` → `provider_checkout_id`, Tamara `order_id` → `provider_charge_id` (webhook lookup key), `capture_id` → `provider_capture_id`, order status → `provider_status`.

## Open Questions (resolve in Task 0 before the code that depends on them)

1. ~~`risk_assessment` for flights and hotels~~ — **resolved**, see "Reference: `risk_assessment` fields" below. Still open: how `risk_score` is meant to be computed (plan default: fixed `0`, confirm with Tamara/sandbox), and the source of each flight/hotel field (being agreed field by field).
2. ~~Capture `shipping_info` for digital travel products~~ — **answered from docs, verify in sandbox**, see "Reference: capture for digital items" below.
3. ~~Address objects and `items[].type`~~ — **answered**, see "Reference: checkout, order details and webhook APIs" below.
4. ~~Get Order Details endpoint~~ — **answered**: `GET /orders/{order_id}`.
5. ~~Register Webhook URL~~ — **answered**: `POST /webhooks`. Still open: the response code Tamara expects from our endpoint (plan assumes 200 = ack, non-200 = retry, same as Tabby).
6. **Single checkout vs `payment_type`** — whether `payment_type`/`instalments` must be sent for this merchant account.
7. ~~One token for UAE and KSA~~ — **answered by the user: one account works for both.** Sandbox `TAMARA_API_TOKEN`, `TAMARA_NOTIFICATION_TOKEN` and `TAMARA_PUBLIC_KEY` are already set in `.env` (2027-01-01). Still to verify in sandbox: whether `country_code` (from the customer's phone) must match the settlement currency (AED) for a KSA customer.
8. Max order amount / instalment limits (decides the "not available" UX).

## Reference: `risk_assessment` fields (from docs.tamara.co)

Sources: `reference/createcheckoutsession`, `docs/flight-tickets-booking`, `docs/hotel-booking`. `risk_assessment` itself is **required** in the create-checkout body. Dates are `dd-mm-yyyy`.

**Note on "required":** the API reference marks only the five top-level keys below as required; the flight/hotel guides additionally mark `risk_score` and the itinerary object as required. Send all of them for flights and hotels. Verify in sandbox whether Tamara rejects a request without `risk_score`.

### Common (all orders)
| Field | Type | Required | Example | Planned source |
|---|---|---|---|---|
| `is_premium_customer` | boolean | yes | `false` | always `false` |
| `account_creation_date` | string | yes | `"01-01-2001"` | authenticated user's `created_at` |
| `total_order_count` | integer | yes | `1` | count of the user's paid attempts (new query) |
| `date_first_paid` | string\|null | yes | `"01-01-2001"` | first paid attempt's `paid_at`; `null` if none |
| `date_last_paid` | string\|null | yes | `"01-01-2001"` | latest paid attempt's `paid_at`; `null` if none |
| `risk_score` | integer | guide: yes (schema: optional) | `5` | default fixed `0`, confirm with Tamara |
| `order_count_last_24h` | integer | optional | `0` | optional, can be omitted |
| `account_security` | object | optional | — | optional, omit (`is_email_verified`, `is_phone_verified`, `password_last_changed`, `last_login_date`, `last_verification_method`, `device_id`, `devices_linked`) |

### `flights_itinerary` (flights)
| Field | Type | Required | Example |
|---|---|---|---|
| `origin` | string (IATA airport) | yes | `"RUH"` |
| `destination` | string (IATA airport) | yes | `"JED"` |
| `travel_type` | string `Domestic`/`International` | yes | `"Domestic"` |
| `trip_type` | string `OneWay`/`Return`/`MultipleDestination`/`Unknown`/`Null` | yes | `"Return"` |
| `class` | string | yes | `"Economy"` |
| `carrier` | string (airline name) | yes | `"Saudia"` |
| `number_of_passengers` | number | yes | `2` |
| `ticket_delivery_recipient` | string (email or phone) | yes | `"user@example.com"` |
| `travel_date` | string (departure) | yes | `"24-08-2026"` |
| `is_refundable_booking` | boolean | yes | `true` |
| `name_of_passengers` | object: `passenger1_name`, `passenger2_name`, … | optional | `"Mona Lisa"` |
| `add_ons` | string | optional | `"Baggage"` |
| `insurance` | object: `insurance_type`, `insurance_company`, `insurance_price{amount,currency}` | optional | — |

No legs/segments array exists; only the first departure (`travel_date`) and one origin/destination pair are sent.

### `hotels_itinerary` (hotels)
| Field | Type | Required | Example |
|---|---|---|---|
| `checkin_date` | string | yes | `"24-08-2026"` |
| `checkout_date` | string | yes | `"25-08-2026"` |
| `number_of_guests` | integer | yes | `2` |
| `ticket_delivery_recipient` | string | yes | `"user@example.com"` |
| `hotel_name` | string | yes | `"Radisson"` |
| `hotel_city` | string (IATA city code) | yes | `"RUH"` |
| `hotel_country` | string (ISO 3166-1 alpha-2) | yes | `"SA"` |
| `hotel_room_class` | string | yes | `"Standard"` |
| `is_refundable_booking` | boolean | yes | `true` |
| `name_of_guests` | object: `guest1_name`, `guest2_name`, … | optional | `"Mona Lisa"` |
| `number_of_rooms` | integer | optional | `2` |
| `host` | object: `host_registration_date`, `host_number_of_reservations` | only for host-booked rentals; not used by us | — |

### Agreed flight mapping (phase 1, flights only)

Built in a private `riskAssessment(FlightBookings $booking, User $user): array` in `TamaraCheckoutController`. `flight_data` is a JSON string on the booking; decode it to a list of legs (outbound first) in the same shape the booking email uses (`from.iata`, `to.iata`, `departure_at`, `marketing_carrier.name`, `fares[0].cabin_class`, `fares[0].is_refundable`). **Confirm these keys against a real AT and a real Hakimi booking row before coding**; if a key is missing, use the fallback shown.

| Tamara field | Source | Fallback |
|---|---|---|
| `origin` | first leg `from.iata` | required; if missing the checkout is refused with a 422 |
| `destination` | first (outbound) leg `to.iata` | required; same as above |
| `travel_type` | look up both airports in `airports` (`iata_code` → `iata_country_code`); same country → `Domestic`, else `International` | `International` if either airport is not found |
| `trip_type` | 1 leg → `OneWay`, 2 legs → `Return`, more → `MultipleDestination` | `Unknown` |
| `class` | `fares[0].cabin_class` (first value if array) | `Economy` |
| `carrier` | first leg `marketing_carrier.name` | `Unknown` |
| `number_of_passengers` | count of `pessangers` | — |
| `ticket_delivery_recipient` | `main_email` | — |
| `travel_date` | first leg `departure_at`, format `d-m-Y` | required; refuse with 422 if missing |
| `is_refundable_booking` | `fares[0].is_refundable` (cast to bool) | `false` |
| `name_of_passengers` | `passenger1_name`, `passenger2_name`, … = `first_name last_name` | — (sent; decision: yes) |

Common fields: `is_premium_customer=false`, `risk_score=0` (fixed), `account_creation_date` = user `created_at` (`d-m-Y`), `total_order_count` / `date_first_paid` / `date_last_paid` from the user's paid `PaymentAttempt` rows (all providers) via the booking's `agent_id`; the two dates are `null` when there are no paid attempts. `order_count_last_24h` and `account_security` are omitted. Optional `add_ons` and `insurance` are not sent.

Tests for this method (Task 4): domestic vs international via the `airports` table; missing airport → `International`; return trip → `Return`; first-time customer → `total_order_count 0` with `null` dates; passenger names numbered from 1.

### Related
- For flight/hotel orders `shipping_address` may be omitted and items use `type: "Digital"`.
- Sample code in Task 4/5 builds these objects in a private `riskAssessment()` method per controller; the per-field source mapping for flights and hotels is agreed field by field before implementation.

## Reference: capture for digital items (from docs.tamara.co)

Sources: `reference/captureorder` (read in full), `docs/flight-tickets-booking`, `docs/hotel-booking`, `docs/pp-order-mgmt-capture-order`.

- **The docs publish no digital-goods exception for capture.** There is no placeholder value (`"Digital"`, `"N/A"`) and nothing says the fields can be omitted.
- `POST /payments/capture` top-level required: `order_id`, `total_amount`, `shipping_info`.
- `shipping_info` required: `shipped_at` (ISO 8601 date-time, e.g. `2020-03-31T19:19:52.677Z`) and `shipping_company` (string, max 100 chars).
- `shipping_info` optional: `tracking_number` (max 100), `tracking_url` (URI, max 1024). We do not send them.
- If `items[]` is sent on capture, each item's `type` is required (e.g. `"Digital"`); a missing type returns 400 `item_1_has_empty_type_field`.
- Digital rules that exist apply to **checkout only**: items use `type: "Digital"`, `shipping_address` may be omitted, `shipping_amount` is `0`.
- Unpaid authorised orders are auto-captured 21 days after authorisation.

**Decision (default):** send `shipped_at = now()` (ISO 8601 UTC) and `shipping_company = "Jetze e-ticket"` for flights / `"Jetze hotel voucher"` for hotels; send no tracking fields. Items are not sent on capture (full-amount capture), so no item `type` is needed there. Keep the two company strings in one constant each inside `TamaraService` so a change needed after sandbox/Tamara review is a one-line edit.

**Verify:** confirm in sandbox that these values are accepted; ask Tamara (account manager/support) during verification whether they approve them for production digital orders.

## Reference: checkout, order details and webhook APIs (from docs.tamara.co)

Sources: `reference/createcheckoutsession`, `reference/getorderdetails`, `reference/registerwebhookurl` (+ retrieve/update/delete), `docs/webhook-subscription`, `reference/getting-started-with-webhooks`.

### `POST /checkout` body
- **Required top-level:** `total_amount`, `shipping_amount` (send `0`), `tax_amount` (`0`), `order_reference_id`, `risk_assessment`, `consumer`, `items`, `country_code`, `description`, `merchant_url`, `locale`, `platform`, `is_mobile`.
- **Optional:** `order_number`, `discount{name,amount}`, `billing_address`, `shipping_address`, `payment_type`, `instalments`, `expires_in_minutes` (5–1440, default 30), `additional_data`.
- **Money object:** `{amount: number, currency: SAR|AED|BHD|KWD|OMR}`; `total_amount` min 0.1.
- **`consumer`:** required `first_name`, `last_name`, `phone_number` (pattern `^(?:\+?(?:966|971|973|965|968)|0)?\d{8,9}$`, 8–13 chars); optional `email` (max 128; send it anyway).
- **`items[]`:** required `reference_id`, `name` (max 255), `sku` (max 128, unique per order), `quantity` (int), `total_amount` (money); optional `unit_price`, `tax_amount`, `discount_amount`, `image_url`, `item_url`. **`type` is required for flight tickets and hotel merchants** → always send `"Digital"`.
- **`billing_address` / `shipping_address`** (same fields): `first_name`, `last_name`, `line1`, `line2`, `city`, `region`, `postal_code`, `country_code` (SA|AE|BH|KW|OM), `phone_number`. `shipping_address` may be omitted for digital orders when no address exists (docs description; the object's own `required` list conflicts — keep it omitted and verify in sandbox; fallback: send it filled from the customer's name/phone with city/line from the booking, `"N/A"` only where unavoidable).
- **`merchant_url`:** required `success`, `failure`, `cancel` (URIs). No `notification` field exists; webhooks are registered separately.
- **`locale`:** `en_US` or `ar_SA`. **`platform`:** string, send `"Jetze"`. **`is_mobile`:** boolean, from the request's user agent (default `false`).
- **`payment_type`/`instalments`:** only required when single checkout is disabled on the merchant account; omit by default, revisit if sandbox returns an error.
- **Response 200:** `order_id` (UUID), `checkout_id`, `status` (`new`), `checkout_url`.

### `GET /orders/{order_id}` (Get Order Details)
- `order_id` is a 36-char UUID; non-UUID or unknown → 404.
- Fields used by the reconciler: `order_id`, `order_reference_id`, `status`, `total_amount{amount,currency}`, `captured_amount`, `refunded_amount`, `canceled_amount`, `paid_amount`, `transactions{captures[], refunds[], cancels[]}` (each capture has `capture_id`, `total_amount`, `shipping_info`; each refund has `refund_id`, `capture_id`, `refund_status`).
- Capture id for `provider_capture_id` = `transactions.captures[0].capture_id`. There is no "authorised amount" field; the order `total_amount` is the comparison value for the amount-mismatch check.

### Webhook APIs
- `POST /webhooks` body: `type` (`"order"`), `url` (HTTPS), `events` (array from: `order_approved`, `order_authorised`, `order_canceled`, `order_captured`, `order_refunded`, `order_declined`, `order_expired`), optional `headers{authorization}`. Response: `merchant_id`, `webhook_id` (UUID), `url`, `events`, `headers`. `order_approved` is mandatory.
- `GET /webhooks/{webhookId}`, `PUT /webhooks/{webhookId}` (body `url`, `events`, optional `headers`), `DELETE /webhooks/{webhookId}`.
- **No "list webhooks" endpoint is documented.** Consequence for `payments:tamara:register-webhook` (Task 6): it cannot dedupe by URL like the Tabby command. Design: `--update=<webhook_id>` calls `PUT`, `--show=<webhook_id>` calls `GET`, `--delete=<webhook_id>` calls `DELETE`, default registers a new one and prints the returned `webhook_id` so it can be saved in `.env` as `TAMARA_WEBHOOK_ID`.
- **Retries:** if our endpoint fails, Tamara retries at 1, 3, 10, 25 and 60 minutes, then stops. Hence the 5-minute scheduled sweep (Task 7) stays as the safety net.
- **Event → status:** `order_approved`→`approved`; `order_authorised`→`authorised`; `order_canceled`→`canceled`; `order_captured`→`fully_captured`/`partially_captured`; `order_refunded`→`fully_refunded`/`partially_refunded`; `order_declined`→`declined`; `order_expired`→`expired`.
- **Payload:** `order_id`, `order_reference_id`, `order_number`, `event_type`, `data` (`capture_id`/`captured_amount`, `refund_id`/`refunded_amount`, `cancel_id`/`canceled_amount`, `declined_reason`/`declined_code`/`decline_type`).
- Not documented: the response code/timeout Tamara expects from our endpoint; dispute-type webhooks are configured only in the Partners Portal (out of scope).

## Review Focus

- Webhook with an invalid/missing/expired JWT or a token signed with a different secret → 401, no DB writes.
- Same `order_approved` webhook delivered twice, or webhook + return page racing → authorise and capture called exactly once.
- Order approved **after** the booking payment window expired, or a second paid attempt exists → order is cancelled (not captured), attempt flagged for review.
- Tamara API timeout/5xx on authorise or capture → attempt stays retryable (webhook 5xx / sweep picks it up); never marked paid without a capture id.
- API order amount/currency/`order_reference_id` differs from our attempt → reconciliation aborts (mismatch exception), same as Tabby's `assertPaymentMatchesAttempt`.
- Customer phone not in allowed codes, or order rejected by Tamara (limit/eligibility) → clean 422, attempt marked `creation_failed`, no redirect.
- Amount conversion: non-AED booking currency converts to the Tamara settlement currency with 2-decimal rounding and the snapshot rate stored.

---

## File Structure

**Create**
- `app/Exceptions/TamaraCheckoutException.php` — `RuntimeException` subclass.
- `app/Services/TamaraService.php` — API client, money, phone/country helpers, JWT verification.
- `app/Services/TamaraPaymentReconciler.php` — `syncFlight()` / `syncHotel()` state machine.
- `app/Http/Controllers/Api/TamaraCheckoutController.php`, `HotelTamaraCheckoutController.php`, `TamaraWebhookController.php`.
- `app/Console/Commands/RegisterTamaraWebhook.php`, `SyncPendingTamaraPayments.php`, `RefundTamaraPayment.php`.
- `database/migrations/2027_01_01_000001_add_tamara_charges_to_customer_settings_table.php`.
- `tests/Unit/TamaraServiceTest.php`, `tests/Unit/TamaraWebhookTokenTest.php`, `tests/Feature/TamaraPaymentReconcilerTest.php`, `tests/Feature/TamaraCheckoutTest.php`, `tests/Feature/TamaraWebhookTest.php`.
- `resources/js/components/payment/TamaraCheckoutButton.vue`, `resources/js/lib/tamaraEligibility.js`.

**Modify**
- `config/services.php` (+ `tamara` block), `routes/api.php`, `routes/console.php`.
- `app/Models/PaymentAttempt.php`, `HotelPaymentAttempt.php` (+ `PROVIDER_TAMARA`), `CustomerSetting.php` (casts), `Http/Controllers/Api/CustomerController.php` (Tamara charges validation).
- Provider whitelists: `app/Jobs/CancelBookingJob.php:45`, `app/Console/Commands/RecoverPendingAtNomodFulfilments.php` (3 places), `RecoverPendingTboNomodFulfilments.php` (3 places), `app/Services/TboNomodFulfilmentService.php:67`, `app/Services/AtNomodFulfilmentService.php:149`, `app/Http/Controllers/Api/HotelController.php:1330`.
- `HotelController.php:~2604` (+ `tamara_eligible`).
- Frontend: `resources/js/services/store/apiService.js`, `services/routes/client.routes.js`, `pages/payment/NomodReturn.vue`, `pages/AT/ATCustomerPaymentView.vue`, `pages/HotelPaymentView.vue`, `pages/admin/CustomerSettings.vue`.

---

### Task 0: Close documentation gaps

**Files:** Create `docs/superpowers/plans/tamara-api-notes.md` (findings only; no code).

- [ ] **Step 1:** Fetch and read these docs pages (append `.md` to the URL style already used, e.g. `https://docs.tamara.co/reference/<slug>.md`): create-checkout full body schema (address objects, `risk_assessment`, `items[].type`, `merchant_url.notification`), get-order-details, register-webhook-url, pre-checkout eligibility, order-status flow, and the testing/sandbox page (test phone numbers, OTPs, amount limits).
- [ ] **Step 2:** Answer Open Questions 1–8 in `tamara-api-notes.md`, each with the exact field names / paths. Anything still unanswered is marked "verify in sandbox" with the default from this plan.
- [ ] **Step 3:** Update the defaults below in later tasks if the notes contradict them.

Verify: notes file contains an answer or an explicit "verify in sandbox" for each of the 8 questions.

---

### Task 1: Config, constants, exception, charges migration

**Files:**
- Modify: `config/services.php`, `app/Models/PaymentAttempt.php`, `app/Models/HotelPaymentAttempt.php`, `app/Models/CustomerSetting.php`, `app/Http/Controllers/Api/CustomerController.php`
- Create: `app/Exceptions/TamaraCheckoutException.php`, the migration above
- Test: `tests/Unit/TamaraConfigTest.php`

**Interfaces — Produces:** `config('services.tamara.*')` keys: `api_token`, `notification_token`, `public_key`, `base_url`, `currency`, `allowed_phone_codes` (list of strings), `timeout`, `webhook_url` (default `APP_URL/api/webhooks/tamara`), `redirects.{success,failure,cancelled}` (defaults `APP_URL/payment/tamara/{success,failure,cancelled}`). `PaymentAttempt::PROVIDER_TAMARA` and `HotelPaymentAttempt::PROVIDER_TAMARA` = `'tamara'`. `customer_settings.tamara_percentage_charge decimal(8,4)`, `tamara_fixed_charge decimal(20,8)`.

- [ ] **Step 1: Write failing test** — `it('reads tamara config defaults')` asserts `config('services.tamara.currency') === 'AED'`, `allowed_phone_codes` equals `['971','966','973','965','968']`, `redirects.success` ends with `/payment/tamara/success`; `PaymentAttempt::PROVIDER_TAMARA === 'tamara'`.
- [ ] **Step 2:** Run `php artisan test --filter=TamaraConfigTest` → FAIL.
- [ ] **Step 3:** Add the `tamara` block to `config/services.php` mirroring the Tabby block (no `webhook_secret`/`merchant_code`; Tamara uses `notification_token`). Add the constants, `TamaraCheckoutException`, migration (mirror `2026_10_31_000001_add_tabby_charges_to_customer_settings_table.php`, `after('tabby_fixed_charge')`), casts in `CustomerSetting` (`decimal:4` / `decimal:8`), and a Tamara charges validation/update block in `CustomerController` identical to the Tabby block at lines 140–153 (admin-only, error text "Only admins can change Tamara charges.").
- [ ] **Step 4:** Run the test → PASS; run `php artisan migrate` on the local DB and confirm the columns exist.

---

### Task 2: `TamaraService`

**Files:** Create `app/Services/TamaraService.php`; Test `tests/Unit/TamaraServiceTest.php`, `tests/Unit/TamaraWebhookTokenTest.php`.

**Interfaces — Consumes:** `CurrencyConversionService::convertMoney()` / `rateToBase()` (same as `TabbyService`), config from Task 1.
**Interfaces — Produces** (all throw `TamaraCheckoutException` on failure):
- Constants `STATUS_NEW='new'`, `STATUS_APPROVED='approved'`, `STATUS_AUTHORISED='authorised'`, `STATUS_PARTIALLY_CAPTURED`, `STATUS_FULLY_CAPTURED='fully_captured'`, `STATUS_CANCELED='canceled'`, `STATUS_DECLINED='declined'`, `STATUS_EXPIRED='expired'`.
- `checkoutMoney(mixed $baseAmount, string $currency): array` — same shape as `TabbyService::checkoutMoney`, fees from `tamara_percentage_charge/tamara_fixed_charge`, provider currency from config.
- `createCheckout(PaymentAttempt|HotelPaymentAttempt $attempt, array $consumer, array $items, string $description, ?string $returnOrigin, array $shippingAddress, array $riskAssessment, string $locale): array{order_id:string, checkout_id:string, checkout_url:string}`
- `getOrder(string $orderId): array`; `authoriseOrder(string $orderId): array`; `captureOrder(string $orderId, mixed $amount, string $currency, array $shippingInfo, string $idempotencyKey): array` (returns `capture_id`, `status`); `cancelOrder(string $orderId, mixed $amount, string $currency, string $idempotencyKey): array`; `refundOrder(string $orderId, mixed $amount, string $currency, string $comment, string $idempotencyKey): array`
- `registerWebhook(string $url, array $events): array`
- `verifyNotificationToken(string $jwt): array` — returns claims or throws; HS256 only, constant-time signature compare against `notification_token`, rejects `alg` other than HS256 (no `none`), rejects expired `exp` if present.
- `normalizePhone(?string): ?string`, `isEligiblePhone(?string): bool`, `countryCodeForPhone(string $phone): string` (`971→AE, 966→SA, 973→BH, 965→KW, 968→OM`), `providerCurrency(): string` (throws if not `AED`/`SAR`), `isSandbox(): bool` (base URL contains `api-sandbox`).

- [ ] **Step 1: Write failing tests**
  - `checkoutMoney` with percentage 2 / fixed 1 on base `100.00 AED` → `amount 103.00`, `provider_amount 103.00`.
  - `checkoutMoney` for a non-AED currency converts and rounds to 2 decimals (stub `CurrencyConversionService`).
  - `normalizePhone('00971501234567') === '+971501234567'`; `'0501234567'` → `null`; `countryCodeForPhone('+966512345678') === 'SA'`.
  - `createCheckout` with `Http::fake(['*/checkout' => Http::response(['order_id'=>'o1','checkout_id'=>'c1','status'=>'new','checkout_url'=>'https://checkout.tamara.co/x'])])` asserts the request has `Authorization: Bearer <token>`, `order_reference_id === $attempt->reference_id`, `total_amount.amount === '103.00'`, `merchant_url.success` contains `payment_attempt=<uuid>`; asserts POST is sent once (no retry).
  - Non-2xx from `/checkout` → `TamaraCheckoutException`, log has no token.
  - `captureOrder` sends `X-Idempotency-Key` and body `order_id`, `total_amount`, `shipping_info.shipped_at`, `shipping_info.shipping_company`.
  - `verifyNotificationToken` (`TamaraWebhookTokenTest`): valid HS256 token → claims; wrong secret → exception; `alg=none` → exception; expired `exp` → exception; malformed → exception.
- [ ] **Step 2:** Run `php artisan test --filter=Tamara` → FAIL.
- [ ] **Step 3:** Implement per the interface. Model on `TabbyService` for client/timeout/logging (`logFailure` truncates body to 4000 chars and must never log the token). Redirect URL builder mirrors `TabbyService::redirectUrl` (`/payment/tamara/{success|failure|cancelled}`, `payment_attempt=<uuid>`, `payment_type=hotel` for hotel attempts, HTTPS required). JWT verification is hand-written with `hash_hmac('sha256', ...)` + `hash_equals` + base64url decode (no new dependency). Use answers from `tamara-api-notes.md` for `risk_assessment`, address and `items[]` field names.
- [ ] **Step 4:** Run `php artisan test --filter=Tamara` → PASS.

---

### Task 3: `TamaraPaymentReconciler`

**Files:** Create `app/Services/TamaraPaymentReconciler.php`; Test `tests/Feature/TamaraPaymentReconcilerTest.php`.

**Interfaces — Consumes:** `TamaraService` (Task 2), `ProviderBookingEventService`, jobs `FulfilAtNomodPayment`, `FulfilTboNomodPayment`, models.
**Interfaces — Produces:** `syncFlight(PaymentAttempt): PaymentAttempt`, `syncHotel(HotelPaymentAttempt): HotelPaymentAttempt` — idempotent, safe to call from webhook, return page and sweep.

Behavior (same structure as `TabbyPaymentReconciler`, with these Tamara-specific rules):
1. Skip if provider ≠ tamara, no `provider_charge_id` (order id), or status already `paid`/`failed`.
2. `getOrder()` then assert `order_id`, `order_reference_id`, currency and total amount match the attempt (mismatch → `TamaraCheckoutException`).
3. Status mapping: `declined`/`expired`/`canceled` → mark attempt failed (`provider_status` stored); `new` → return unchanged; `approved` → authorise (step 4); `authorised` → capture (step 5); `partially_captured`/`fully_captured` → treat as captured with existing capture id.
4. **Review check first** (reuse the Tabby `flightReviewReason`/`hotelReviewReason` logic: another paid attempt, or booking/prebook window expired). If review is needed: call `cancelOrder` (if the order is `approved`, authorise then cancel is **not** allowed — cancel only works on `authorised`; so authorise, then cancel) and record the review stage/fulfilment status exactly like Tabby; the attempt is marked paid-for-review only when a captured payment exists, otherwise `failed` with `fulfilment_error` explaining the cancelled authorisation. Never leave an authorised order uncancelled (21-day auto-capture).
5. Otherwise authorise (idempotent: if order is already `authorised`, skip), capture full `provider_amount` with idempotency key `{reference_id}-CAPTURE`, and persist `provider_capture_id` from the capture response.
6. Inside `DB::transaction` with row locks: mark `paid`, set `provider_status`, `captured_at`, `paid_at`; record provider booking event (`payment_paid`); Hakimi → ticket locally; AT → dispatch `FulfilAtNomodPayment` after commit; hotel → dispatch `FulfilTboNomodPayment` after commit. Copy the fulfilment blocks from the Tabby reconciler unchanged except provider name/ids in the event payload (`tamara_order_id`, `tamara_capture_id`).

- [ ] **Step 1: Write failing tests** (Feature, RefreshDatabase, `Http::fake`, `Queue::fake`):
  - `approved` order → authorise + capture called once, attempt `paid`, `FulfilAtNomodPayment` dispatched; second `syncFlight()` call makes zero extra HTTP calls.
  - `authorised` order → capture only.
  - `declined` → attempt `failed`, no fulfilment dispatched.
  - amount mismatch → throws `TamaraCheckoutException`, attempt unchanged.
  - window expired → order cancelled via `/orders/{id}/cancel`, no capture, `fulfilment_status = reconciliation_required`, no job dispatched.
  - duplicate paid attempt → cancel called, `duplicate_payment_review`.
  - capture API 500 → exception propagates, attempt not `paid`.
  - Hakimi booking → ticketed locally, no AT job.
  - hotel attempt → `FulfilTboNomodPayment` dispatched.
- [ ] **Step 2:** Run `php artisan test --filter=TamaraPaymentReconcilerTest` → FAIL.
- [ ] **Step 3:** Implement `TamaraPaymentReconciler` as specified.
- [ ] **Step 4:** Run the test → PASS.

---

### Task 4: Flight checkout controller + routes

**Files:** Create `app/Http/Controllers/Api/TamaraCheckoutController.php`; Modify `routes/api.php`; Test `tests/Feature/TamaraCheckoutTest.php`.

**Interfaces — Produces:** `POST /api/payments/tamara/checkout` body `{booking_id:int}` → `201 {payment_attempt, checkout_url, status, amount, currency, provider_amount, provider_currency}` (200 when reusing a live attempt); `GET /api/payments/tamara/{paymentAttempt}/status` (uuid) → same payload as the Tabby status endpoint (`payment_attempt, booking_id, flight_provider, status, amount, …, fulfilment_status, fulfilment_error`). Middleware, throttles and ownership checks identical to Tabby (`auth:sanctum`, `throttle:10,1` / `30,1`, agent must own booking, demo users blocked, B2C + AT/Hakimi only, booking not ticketed/expired).

- [ ] **Step 1: Write failing tests:** creates attempt with locked snapshot amounts (browser-supplied amounts ignored); rejects non-eligible phone (422); rejects expired payment window; rejects when a paid attempt exists; second call reuses existing `created` attempt (no second HTTP call); Tamara `/checkout` failure → 502 and attempt `creation_failed`; other agent's booking → 403; status endpoint returns 404 for another agent's attempt.
- [ ] **Step 2:** Run `php artisan test --filter=TamaraCheckoutTest` → FAIL.
- [ ] **Step 3:** Implement by copying `TabbyCheckoutController` and substituting `TamaraService`/`PROVIDER_TAMARA`, error texts ("Tamara is only available for …"), reference id `JETZE-FLIGHT-…`. Consumer = first passenger name + `main_email` + `main_phone`; item = one line "Flight booking #id" with `sku`/`reference_id` `flight-booking-{id}`; `risk_assessment` built by a private method from the booking's itinerary per `tamara-api-notes.md`; `country_code` from `countryCodeForPhone`. Persist `provider_checkout_id = checkout_id`, `provider_charge_id = order_id`, `checkout_url`. `show()` calls `reconciler->syncFlight()` and swallows `TamaraCheckoutException` with a warning log.
- [ ] **Step 4:** Add routes next to the Tabby ones in `routes/api.php` (`payments/tamara/checkout`, `payments/tamara/{paymentAttempt}/status`). Run tests → PASS.

---

### Task 5: Hotel checkout controller + routes

**Files:** Create `app/Http/Controllers/Api/HotelTamaraCheckoutController.php`; Modify `routes/api.php` (inside the `hotels` prefix group); extend `tests/Feature/TamaraCheckoutTest.php`.

**Interfaces — Produces:** `POST /api/hotels/payments/tamara/checkout` body `{hotel_booking_id:uuid}`; `GET /api/hotels/payments/tamara/{paymentAttempt}/status`. Same shapes as the hotel Tabby endpoints.

- [ ] **Step 1: Write failing tests:** creates a `HotelPaymentAttempt` with `JETZE-HOTEL-` reference; uses `Cache::lock('hotel-payment:booking:{uuid}')` (409 when held); rejects expired prebook; reuses live attempt; rejects non-eligible phone (`booking.phone_number`).
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Copy `HotelTabbyCheckoutController`, swap provider/service; items = one line "Hotel booking #id"; risk assessment from prebook (hotel name, check-in/out, guests) per notes.
- [ ] **Step 4:** Add the two hotel routes after the Tabby hotel routes. Run tests → PASS.

---

### Task 6: Webhook controller + registration command

**Files:** Create `app/Http/Controllers/Api/TamaraWebhookController.php`, `app/Console/Commands/RegisterTamaraWebhook.php`; Modify `routes/api.php`; Test `tests/Feature/TamaraWebhookTest.php`.

**Interfaces — Produces:** `POST /api/webhooks/tamara` (`throttle:120,1`, no auth middleware). Command `payments:tamara:register-webhook {url?} {--list}` (default URL `config('services.tamara.webhook_url')`, must be HTTPS, events = all seven event types).

Webhook rules:
- Token: `$request->query('tamaraToken')` or bearer header; `TamaraService::verifyNotificationToken()` failure → 401 and a warning log (no payload).
- Reject body > 1 MiB (413), invalid JSON (400), missing `order_id`/`event_type` (400).
- Event id: `'tamara:'.sha256(order_id|event_type|data.capture_id|data.refund_id|data.cancel_id)`; persist in `payment_webhook_events` / `hotel_payment_webhook_events` with `signature_verified=true` (reuse Tabby's `recordEvent` approach incl. unique-violation handling). Payload is encrypted at rest by the existing models.
- Route by `order_reference_id` prefix `JETZE-HOTEL-` → hotel, else flight; look up attempt by `provider=tamara` and `provider_charge_id = order_id`; unknown attempt → 404 + event `retry`; reconcile via `syncFlight/syncHotel`; success → 200 `{received:true}`; reconciler exception → 500 + event `retry`.
- `order_refunded`/`order_canceled`/`order_captured` from outside our flow (e.g. Partners Portal actions) are recorded and acknowledged (200) without state changes beyond what `sync*` does.

- [ ] **Step 1: Write failing tests:** missing token → 401; token signed with wrong secret → 401; valid token + `order_approved` for a flight attempt → 200, reconciler invoked once, event stored `processed`; duplicate delivery → 200 with no second reconcile; unknown order → 404 and event `retry`; hotel reference routes to hotel attempt; reconciler throws → 500.
- [ ] **Step 2:** Run `php artisan test --filter=TamaraWebhookTest` → FAIL.
- [ ] **Step 3:** Implement controller; implement `RegisterTamaraWebhook` modelled on `RegisterTabbyWebhook` (list existing, update-or-create by URL; uses the register/list endpoints confirmed in Task 0). Add route `Route::post('webhooks/tamara', ...)->middleware('throttle:120,1')`.
- [ ] **Step 4:** Run tests → PASS.

---

### Task 7: Scheduled sweep

**Files:** Create `app/Console/Commands/SyncPendingTamaraPayments.php`; Modify `routes/console.php`; Test: extend `TamaraPaymentReconcilerTest` (command calls reconciler for stale `created` attempts).

**Interfaces — Produces:** `payments:tamara:sync-pending` — copy of `SyncPendingTabbyPayments`: attempts with `provider=tamara`, status `created`/`cancelled`, `provider_charge_id` not null, created within the last **3 days** (Tamara's un-authorised order lives up to 72 h), `updated_at <= now()-2min`. Scheduled `everyFiveMinutes()->withoutOverlapping()`.

- [ ] **Step 1:** Write test: two attempts (one stale `created`, one already `paid`) → reconciler called only for the stale one.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement + register in `routes/console.php` after the Tabby entry. **Step 4:** Run → PASS.

---

### Task 8: Provider whitelist updates in existing code

**Files (modify):** `app/Jobs/CancelBookingJob.php:45`, `app/Console/Commands/RecoverPendingAtNomodFulfilments.php` (3 `whereIn`s), `RecoverPendingTboNomodFulfilments.php` (3), `app/Services/TboNomodFulfilmentService.php:67`, `app/Services/AtNomodFulfilmentService.php:149`, `app/Http/Controllers/Api/HotelController.php:1330`.

- [ ] **Step 1:** Write failing tests (Feature): a Tamara `paid` attempt is not auto-cancelled by `CancelBookingJob`; a Tamara attempt in fulfilment `pending/processing` is picked up by both recover commands; hotel wallet confirm returns 409 when an active Tamara hotel attempt exists.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Add `…::PROVIDER_TAMARA` to each listed array. Also run `grep -rn "PROVIDER_TABBY" app` to confirm no other site was missed.
- [ ] **Step 4:** Run tests → PASS.

---

### Task 9: Ops refund/cancel command

No Nomod/Tabby provider refund code exists today (refunds are manual). Tamara refunds/cancels are needed for reconciliation cases, so add one small ops command.

**Files:** Create `app/Console/Commands/RefundTamaraPayment.php`; Test in `TamaraPaymentReconcilerTest` or `TamaraServiceTest`.

**Interfaces — Produces:** `payments:tamara:refund {attemptUuid} {--amount=} {--comment=} {--cancel}` — finds flight or hotel attempt by uuid; with `--cancel` cancels an `authorised` order; otherwise refunds a captured order (default full `provider_amount`, idempotency key `{reference_id}-REFUND-{amount}`); prints the Tamara response status; records a provider booking event / `HotelBookingEvent` (`payment_refunded`). Refuses when status is not `paid` (refund) or order not `authorised` (cancel).

- [ ] **Step 1:** Write failing tests with `Http::fake`: refund calls `/payments/simplified-refund/{order_id}` with `total_amount` and `comment`; refund of an uncaptured attempt is refused; `--cancel` calls `/orders/{id}/cancel`.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement. **Step 4:** Run → PASS.

---

### Task 10: Frontend

**Files:**
- Create: `resources/js/components/payment/TamaraCheckoutButton.vue` (copy `TabbyCheckoutButton.vue`; label "Pay with Tamara"; `paymentType` prop `flight|hotel`), `resources/js/lib/tamaraEligibility.js` (codes `971,966,973,965,968`, same `isTamaraEligiblePhone` logic as `tabbyEligibility.js`).
- Modify: `resources/js/services/store/apiService.js` (add `createTamaraCheckout`, `getTamaraPaymentStatus`, `createHotelTamaraCheckout`, `getHotelTamaraPaymentStatus` beside the Tabby methods), `resources/js/services/routes/client.routes.js` (route `payment/tamara/:outcome(success|failure|cancelled)`, name `TamaraPaymentReturn`, `meta.gateway = "tamara"`), `resources/js/pages/payment/NomodReturn.vue` (generalise `isTabby` to a gateway lookup: provider name text + flight/hotel status call for `tamara`), `resources/js/pages/AT/ATCustomerPaymentView.vue` (the `tamara` tab already exists as a placeholder: wire `isTamaraAvailable`, render `TamaraCheckoutButton`, add `tamaraCharge` preview like `tabbyCharge`, include `tamara` in `isCardPaymentTab`/`activeCharge`, fix copy "Pay in 3 … Charged in AED by Tamara"), `resources/js/pages/HotelPaymentView.vue` (add Tamara method mirroring the Tabby method; `booking.tamara_eligible`), `resources/js/pages/admin/CustomerSettings.vue` (Tamara charges form mirroring the Tabby form), `app/Http/Controllers/Api/HotelController.php` near line 2604 (`'tamara_eligible' => app(TamaraService::class)->isEligiblePhone($booking->phone_number)`).
- Test: `tests/Unit/` PHP test for `tamara_eligible` payload key in the hotel booking resource, if that resource is unit-testable; otherwise manual check in Task 11.

- [ ] **Step 1:** Implement the files above. Reuse the `Tabby` conditional structure rather than inventing new UI; the success/failure/cancelled URLs come from the backend, so no domain logic lives in the frontend.
- [ ] **Step 2:** Lint/type-check only what the repo already offers (do **not** run `npm run build`); verify in the browser dev server: Tamara tab hidden for a non-eligible phone, visible for `+971…`/`+966…`; button disabled when booking is expired.
- [ ] **Step 3:** Verify the return page polls `getTamaraPaymentStatus` and shows the same success/failure/pending states as Tabby.

---

### Task 11: Sandbox verification and go-live checklist

- [ ] **Step 1:** Fill `TAMARA_API_TOKEN` and `TAMARA_NOTIFICATION_TOKEN` in `.env` with sandbox values; expose the app over HTTPS (ngrok, as used for Tabby) and set `TAMARA_WEBHOOK_URL`/redirect URLs if `APP_URL` is not HTTPS.
- [ ] **Step 2:** Run `php artisan payments:tamara:register-webhook` and confirm via `--list`.
- [ ] **Step 3:** End-to-end sandbox runs with Tamara's test customer (from the sandbox docs page), each checked in the sandbox Partners Portal and `payment_attempts`:
  1. AT flight, successful payment → attempt `paid`, ticket fulfilment job runs, Tamara order `fully_captured`.
  2. Hakimi flight, successful payment → booking `ticketed`.
  3. Hotel reservation success → TBO fulfilment runs.
  4. Customer cancels on Tamara page → cancelled return page, attempt not paid, sweep leaves it alone.
  5. Declined customer → failure page, attempt `failed`.
  6. Close the browser after approval (no return) → webhook or sweep completes the payment.
  7. Expired booking window then approval → order cancelled, no capture, reconciliation row.
  8. Refund via `payments:tamara:refund` on a captured test order.
  9. Replay the same webhook → no duplicate authorise/capture.
  10. Non-AED booking currency → amount converted, snapshot rate stored.
- [ ] **Step 4:** Confirm in the notes which of the Open Questions were wrong and fix defaults; run `php artisan test` (whole suite) and confirm green.
- [ ] **Step 5 (go-live):** Send sandbox results to Tamara for verification, receive production tokens, set production `TAMARA_*` env values (`TAMARA_API_BASE_URL=https://api.tamara.co`), re-register the production webhook, and run one low-value live order before announcing.

---

## Self-Review

- **Spec coverage:** create → authorise → capture → cancel → refund (Tasks 2, 3, 9); webhook JWT + events (6); return page + sweep (4, 7, 10); flights (4) and hotels (5); charges/admin (1, 10); provider whitelists (8); frontend (10); sandbox/go-live (11). Gaps in the docs are isolated in Task 0.
- **Type consistency:** `syncFlight/syncHotel`, `createCheckout`, `captureOrder`, `cancelOrder`, `refundOrder`, `verifyNotificationToken` names are used identically across tasks.
- **Scope cuts (intentional):** 3-decimal currencies (BHD/KWD/OMR), Tamara widgets/public key usage, in-store APIs, disputes webhooks, partial capture/partial refund UI.
