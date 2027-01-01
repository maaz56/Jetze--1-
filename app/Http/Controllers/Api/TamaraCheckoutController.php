<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TamaraCheckoutException;
use App\Http\Controllers\Controller;
use App\Models\FlightBookings;
use App\Models\PaymentAttempt;
use App\Services\TamaraPaymentReconciler;
use App\Services\TamaraRiskAssessmentBuilder;
use App\Services\TamaraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TamaraCheckoutController extends Controller
{
    public function __construct(
        private readonly TamaraService $tamaraService,
        private readonly TamaraPaymentReconciler $reconciler,
        private readonly TamaraRiskAssessmentBuilder $riskAssessment,
    ) {}

    /**
     * Create (or safely reuse) a Tamara checkout for a B2C flight booking. The
     * browser supplies an ID only; all money comes from the locked server-side
     * snapshot and is converted to the Tamara settlement currency.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'booking_id' => ['required', 'integer'],
            'locale' => ['nullable', 'in:en_US,ar_SA'],
        ]);
        $returnOrigin = $this->resolveReturnOrigin($request);

        [$attempt, $reused] = DB::transaction(function () use ($validated, $request, $returnOrigin): array {
            $booking = FlightBookings::query()
                ->whereKey($validated['booking_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureBookingCanBePaidBy($booking, $request);

            if (! $this->tamaraService->isEligiblePhone($booking->main_phone)) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Tamara is only available for Saudi Arabia, UAE, Bahrain, Kuwait and Oman mobile numbers.',
                ]);
            }

            if ($booking->payment_expires_at && ! $booking->payment_expires_at->isFuture()) {
                throw ValidationException::withMessages([
                    'booking_id' => 'This booking payment window has expired. Please create a new booking.',
                ]);
            }

            $snapshot = $booking->priceSnapshot()->first();
            if (! $snapshot) {
                throw ValidationException::withMessages([
                    'booking_id' => 'This booking has no locked price snapshot and cannot be paid securely.',
                ]);
            }

            if (PaymentAttempt::query()
                ->where('booking_id', $booking->id)
                ->where('status', PaymentAttempt::STATUS_PAID)
                ->exists()) {
                throw ValidationException::withMessages([
                    'booking_id' => 'A successful payment already exists for this booking. Ticket confirmation is being processed.',
                ]);
            }

            $existing = PaymentAttempt::query()
                ->where('booking_id', $booking->id)
                ->where('provider', PaymentAttempt::PROVIDER_TAMARA)
                ->where('status', PaymentAttempt::STATUS_CREATED)
                ->whereNotNull('checkout_url')
                ->where('return_origin', $returnOrigin)
                ->latest('id')
                ->first();

            if ($existing) {
                return [$existing, true];
            }

            $inProgress = PaymentAttempt::query()
                ->where('booking_id', $booking->id)
                ->where('provider', PaymentAttempt::PROVIDER_TAMARA)
                ->where('status', PaymentAttempt::STATUS_INITIATING)
                ->latest('id')
                ->first();

            if ($inProgress && $inProgress->created_at->gt(now()->subMinutes(2))) {
                throw ValidationException::withMessages([
                    'booking_id' => 'A Tamara checkout is already being created. Please wait a moment and try again.',
                ]);
            }

            if ($inProgress) {
                $inProgress->update(['status' => PaymentAttempt::STATUS_CREATION_FAILED]);
            }

            $money = $this->tamaraService->checkoutMoney($snapshot->selling_amount, (string) $snapshot->selling_currency);

            return [PaymentAttempt::create([
                'uuid' => (string) Str::uuid(),
                'booking_id' => $booking->id,
                'price_snapshot_id' => $snapshot->id,
                'provider' => PaymentAttempt::PROVIDER_TAMARA,
                'reference_id' => sprintf('JETZE-FLIGHT-%d-%s', $booking->id, Str::upper(Str::random(12))),
                'status' => PaymentAttempt::STATUS_INITIATING,
                'amount' => $money['amount'],
                'base_amount' => $money['base_amount'],
                'percentage_fee' => $money['percentage_fee'],
                'fixed_fee' => $money['fixed_fee'],
                'fee_amount' => $money['fee_amount'],
                'currency' => $money['currency'],
                'provider_amount' => $money['provider_amount'],
                'provider_currency' => $money['provider_currency'],
                'exchange_rate' => $money['exchange_rate'],
                'return_origin' => $returnOrigin,
            ]), false];
        });

        if ($reused) {
            return response()->json($this->checkoutResponse($attempt));
        }

        $booking = FlightBookings::with('pessangers')->findOrFail($attempt->booking_id);
        $passenger = $booking->pessangers->sortBy('id')->first();
        $amount = (float) number_format((float) $attempt->provider_amount, 2, '.', '');
        $currency = strtoupper((string) $attempt->provider_currency);
        $money = ['amount' => $amount, 'currency' => $currency];

        try {
            $session = $this->tamaraService->createCheckout(
                $attempt,
                [
                    'first_name' => $passenger?->first_name ?: 'Customer',
                    'last_name' => $passenger?->last_name ?: 'Customer',
                    'phone_number' => (string) $booking->main_phone,
                    'email' => (string) $booking->main_email,
                ],
                [[
                    'reference_id' => 'flight-booking-'.$booking->id,
                    'type' => 'Digital',
                    'name' => 'Flight booking #'.$booking->id,
                    'sku' => 'flight-booking-'.$booking->id,
                    'quantity' => 1,
                    'unit_price' => $money,
                    'total_amount' => $money,
                ]],
                'Flight booking #'.$booking->id,
                $attempt->return_origin,
                [],
                $this->riskAssessment->forFlight($booking, $request->user()),
                $validated['locale'] ?? 'en_US',
            );
        } catch (Throwable $exception) {
            $attempt->update(['status' => PaymentAttempt::STATUS_CREATION_FAILED, 'failed_at' => now()]);

            Log::warning('Tamara checkout creation failed.', [
                'payment_attempt_uuid' => $attempt->uuid,
                'booking_id' => $attempt->booking_id,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            // Tamara (or our own data check) refused this order: send the
            // customer to another payment method. An outage is a 502.
            $rejected = $exception instanceof TamaraCheckoutException
                && $exception->getCode() >= 400
                && $exception->getCode() < 500;

            return $rejected
                ? response()->json(['message' => 'Tamara is not available for this purchase. Please use another payment method.'], 422)
                : response()->json(['message' => 'Unable to start Tamara checkout. Please try again or use another payment method.'], 502);
        }

        $attempt->update([
            'status' => PaymentAttempt::STATUS_CREATED,
            'provider_checkout_id' => $session['checkout_id'],
            'provider_charge_id' => $session['order_id'],
            'checkout_url' => $session['checkout_url'],
            'checkout_created_at' => now(),
        ]);

        return response()->json($this->checkoutResponse($attempt->fresh()), 201);
    }

    /**
     * Return the payment-attempt state for the post-checkout UI. Tamara needs
     * the merchant to authorise and capture after the redirect, so an unsettled
     * attempt is synced from the Tamara API (never from the URL).
     */
    public function show(Request $request, string $paymentAttempt): JsonResponse
    {
        $attempt = PaymentAttempt::query()
            ->with('booking')
            ->where('uuid', $paymentAttempt)
            ->where('provider', PaymentAttempt::PROVIDER_TAMARA)
            ->firstOrFail();

        if ((int) $attempt->booking->agent_id !== (int) $request->user()->id) {
            abort(404);
        }

        try {
            $attempt = $this->reconciler->syncFlight($attempt)->load('booking');
        } catch (TamaraCheckoutException $exception) {
            // The webhook or scheduled sweep will retry; the UI keeps polling.
            Log::warning('Tamara flight payment sync failed.', [
                'payment_attempt_uuid' => $attempt->uuid,
                'message' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'payment_attempt' => $attempt->uuid,
            'booking_id' => $attempt->booking_id,
            'flight_provider' => $attempt->booking->flight_provider,
            'status' => $attempt->status,
            'amount' => $attempt->amount,
            'base_amount' => $attempt->base_amount,
            'percentage_fee' => $attempt->percentage_fee,
            'fixed_fee' => $attempt->fixed_fee,
            'fee_amount' => $attempt->fee_amount,
            'currency' => $attempt->currency,
            'provider_amount' => $attempt->provider_amount,
            'provider_currency' => $attempt->provider_currency,
            'created_at' => $attempt->created_at,
            'paid_at' => $attempt->paid_at,
            'fulfilment_status' => $attempt->fulfilment_status,
            'fulfilment_error' => $attempt->fulfilment_error,
            'fulfilment_completed_at' => $attempt->fulfilment_completed_at,
        ]);
    }

    private function ensureBookingCanBePaidBy(FlightBookings $booking, Request $request): void
    {
        if ($request->user()?->isDemo()) {
            abort(403, 'Demo accounts cannot issue tickets.');
        }

        if ((int) $booking->agent_id !== (int) $request->user()->id) {
            abort(403, 'You cannot pay for this booking.');
        }

        if (strtoupper((string) $booking->booking_mode) !== 'B2C') {
            throw ValidationException::withMessages([
                'booking_id' => 'Tamara is currently available for B2C flight bookings only.',
            ]);
        }

        if (! in_array(strtolower((string) $booking->flight_provider), ['at', 'hakimi'], true)) {
            throw ValidationException::withMessages([
                'booking_id' => 'Tamara is currently configured for AT and Hakimi B2C bookings only.',
            ]);
        }

        if (in_array(strtolower((string) $booking->status), ['ticketed', 'voided', 'cancelled', 'expired'], true)) {
            throw ValidationException::withMessages([
                'booking_id' => 'This booking is not eligible for a new payment checkout.',
            ]);
        }
    }

    private function resolveReturnOrigin(Request $request): ?string
    {
        $host = strtolower($request->getHost());
        $allowedHosts = array_values(array_unique(array_filter(array_map(
            static fn (?string $host): string => strtolower(trim((string) $host)),
            [
                ...((array) config('services.nomod.allowed_return_hosts', [])),
                parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
                parse_url((string) config('app.frontend_url'), PHP_URL_HOST) ?: null,
            ],
        ))));

        if (! in_array($host, $allowedHosts, true)) {
            throw ValidationException::withMessages([
                'booking_id' => 'Tamara checkout is not enabled for this website domain.',
            ]);
        }

        // Local HTTP requests cannot be valid return targets. Null makes the
        // session use the HTTPS TAMARA_*_URL values instead.
        if (! $request->isSecure()) {
            return null;
        }

        return 'https://'.$host;
    }

    private function checkoutResponse(PaymentAttempt $attempt): array
    {
        return [
            'payment_attempt' => $attempt->uuid,
            'checkout_url' => $attempt->checkout_url,
            'status' => $attempt->status,
            'amount' => $attempt->amount,
            'currency' => $attempt->currency,
            'provider_amount' => $attempt->provider_amount,
            'provider_currency' => $attempt->provider_currency,
        ];
    }
}
