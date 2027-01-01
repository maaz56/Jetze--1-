<?php

namespace App\Services;

use App\Exceptions\TamaraCheckoutException;
use App\Jobs\FulfilAtNomodPayment;
use App\Models\FlightBookings;
use App\Models\PaymentAttempt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Moves a local Tamara payment attempt forward from the authoritative Tamara
 * order state. Used by the customer return page, webhooks and the scheduled
 * sweep; every path is idempotent (a per-attempt lock plus row locks).
 *
 * An approved order is authorised and captured before the attempt is marked
 * paid, so a booking is never fulfilled against an uncaptured authorisation.
 * Late or duplicate payments are cancelled (Tamara auto-captures authorised
 * orders after 21 days, so they must never be left open) and flagged for review.
 */
class TamaraPaymentReconciler
{
    private const SETTLED_STATUSES = [
        PaymentAttempt::STATUS_PAID,
        PaymentAttempt::STATUS_FAILED,
    ];

    private const FAILED_ORDER_STATUSES = [
        TamaraService::STATUS_DECLINED,
        TamaraService::STATUS_EXPIRED,
        TamaraService::STATUS_CANCELED,
    ];

    private const CAPTURED_ORDER_STATUSES = [
        TamaraService::STATUS_PARTIALLY_CAPTURED,
        TamaraService::STATUS_FULLY_CAPTURED,
    ];

    public function __construct(
        private readonly TamaraService $tamaraService,
        private readonly ProviderBookingEventService $providerBookingEventService,
    ) {}

    public function syncFlight(PaymentAttempt $attempt): PaymentAttempt
    {
        if ($attempt->provider !== PaymentAttempt::PROVIDER_TAMARA
            || ! $attempt->provider_charge_id
            || in_array($attempt->status, self::SETTLED_STATUSES, true)) {
            return $attempt;
        }

        // A concurrent webhook/return/sweep is already reconciling this
        // attempt; it will finish the work (or the next sweep will).
        $lock = Cache::lock('tamara-sync:flight:'.$attempt->id, 60);
        if (! $lock->get()) {
            return $attempt;
        }

        try {
            return $this->reconcileFlight($attempt->fresh() ?? $attempt);
        } finally {
            $lock->release();
        }
    }

    private function reconcileFlight(PaymentAttempt $attempt): PaymentAttempt
    {
        if (in_array($attempt->status, self::SETTLED_STATUSES, true)) {
            return $attempt;
        }

        $order = $this->tamaraService->getOrder((string) $attempt->provider_charge_id);
        $this->assertOrderMatchesAttempt($order, $attempt);
        $status = strtolower((string) ($order['status'] ?? ''));

        if (in_array($status, self::FAILED_ORDER_STATUSES, true)) {
            return $this->markFailed($attempt, $status);
        }

        $known = [
            TamaraService::STATUS_APPROVED,
            TamaraService::STATUS_AUTHORISED,
            ...self::CAPTURED_ORDER_STATUSES,
        ];
        if (! in_array($status, $known, true)) {
            return $attempt;
        }

        $booking = FlightBookings::query()->findOrFail($attempt->booking_id);
        $review = $this->flightReviewReason($attempt, $booking);

        if ($status === TamaraService::STATUS_APPROVED) {
            [$status, $order] = $this->authorise($attempt, $order);
        }

        $captured = in_array($status, self::CAPTURED_ORDER_STATUSES, true);

        if ($review && ! $captured) {
            $this->tamaraService->cancelOrder(
                (string) $attempt->provider_charge_id,
                $attempt->provider_amount,
                (string) $attempt->provider_currency,
                $attempt->reference_id.'-CANCEL',
            );

            return $this->finaliseCancelled($attempt, $review);
        }

        if ($captured) {
            $captureId = $this->captureIdFrom($order);
        } else {
            $captured = $this->tamaraService->captureOrder(
                (string) $attempt->provider_charge_id,
                $attempt->provider_amount,
                (string) $attempt->provider_currency,
                TamaraService::SHIPPING_COMPANY_FLIGHT,
                $attempt->reference_id.'-CAPTURE',
            );
            $captureId = $captured['capture_id'] ?? null;

            if (! is_string($captureId) || $captureId === '') {
                throw new TamaraCheckoutException('Tamara capture response did not include a capture ID.');
            }
        }

        $shouldDispatchAt = $this->finalisePaid($attempt, $status, $review, $captureId);

        if ($shouldDispatchAt) {
            FulfilAtNomodPayment::dispatch($attempt->id)->afterCommit();
        }

        return $attempt->fresh();
    }

    /**
     * Authorise an approved order. If a concurrent request already moved the
     * order forward, Tamara rejects the second call; re-read and continue.
     *
     * @param  array<string, mixed>  $order
     * @return array{0: string, 1: array<string, mixed>} The resulting status and order.
     */
    private function authorise(PaymentAttempt $attempt, array $order): array
    {
        try {
            $authorised = $this->tamaraService->authoriseOrder((string) $attempt->provider_charge_id);
        } catch (TamaraCheckoutException $exception) {
            $order = $this->tamaraService->getOrder((string) $attempt->provider_charge_id);
            $status = strtolower((string) ($order['status'] ?? ''));

            if (in_array($status, [TamaraService::STATUS_AUTHORISED, ...self::CAPTURED_ORDER_STATUSES], true)) {
                return [$status, $order];
            }

            throw $exception;
        }

        $status = strtolower((string) ($authorised['status'] ?? TamaraService::STATUS_AUTHORISED));

        // Auto-capture merchants get a captured order straight away; the
        // capture id is only on the order, so read it back.
        if (in_array($status, self::CAPTURED_ORDER_STATUSES, true)) {
            $order = $this->tamaraService->getOrder((string) $attempt->provider_charge_id);
        }

        return [$status, $order];
    }

    /**
     * @param  array{fulfilment_status: string, stage: string, message: string}|null  $review
     */
    private function finalisePaid(PaymentAttempt $attempt, string $status, ?array $review, ?string $captureId): bool
    {
        return DB::transaction(function () use ($attempt, $status, $review, $captureId): bool {
            $locked = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($locked->status === PaymentAttempt::STATUS_PAID) {
                return false;
            }

            $booking = FlightBookings::query()->lockForUpdate()->findOrFail($locked->booking_id);
            $review = $review ?? $this->flightReviewReason($locked, $booking);

            $locked->update([
                'status' => PaymentAttempt::STATUS_PAID,
                'provider_status' => $status,
                'provider_capture_id' => $captureId ?? $locked->provider_capture_id,
                'captured_at' => $locked->captured_at ?? now(),
                'paid_at' => $locked->paid_at ?? now(),
                'fulfilment_status' => $review['fulfilment_status'] ?? $locked->fulfilment_status,
                'fulfilment_error' => $review['message'] ?? $locked->fulfilment_error,
            ]);

            $this->providerBookingEventService->record(
                $booking,
                PaymentAttempt::PROVIDER_TAMARA,
                $review['stage'] ?? 'payment_paid',
                [
                    'payment_attempt_uuid' => $locked->uuid,
                    'tamara_order_id' => $locked->provider_charge_id,
                    'tamara_capture_id' => $locked->provider_capture_id,
                    'amount' => $locked->amount,
                    'currency' => $locked->currency,
                    'provider_amount' => $locked->provider_amount,
                    'provider_currency' => $locked->provider_currency,
                ],
                $locked->reference_id,
            );

            if ($review) {
                return false;
            }

            // Hakimi is booked with the supplier before checkout begins, so
            // only the local booking needs to be ticketed (same as Nomod/Tabby).
            if (strtolower((string) $booking->flight_provider) === 'hakimi') {
                $booking->update([
                    'status' => 'ticketed',
                    'issuance_date' => $booking->issuance_date ?? now(),
                ]);
                $locked->update([
                    'fulfilment_status' => PaymentAttempt::FULFILMENT_COMPLETED,
                    'fulfilment_completed_at' => now(),
                    'fulfilment_error' => null,
                ]);
                $this->providerBookingEventService->record(
                    $booking,
                    'hakimi',
                    'payment_confirmed',
                    [
                        'payment_attempt_uuid' => $locked->uuid,
                        'amount' => $locked->amount,
                        'currency' => $locked->currency,
                    ],
                    $booking->itinerary_ref,
                );

                return false;
            }

            return strtolower((string) $booking->flight_provider) === 'at';
        });
    }

    /**
     * The order was cancelled at Tamara because it must not be fulfilled; the
     * customer is not charged. Record why so operations can follow up.
     *
     * @param  array{fulfilment_status: string, stage: string, message: string}  $review
     */
    private function finaliseCancelled(PaymentAttempt $attempt, array $review): PaymentAttempt
    {
        DB::transaction(function () use ($attempt, $review): void {
            $locked = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if (in_array($locked->status, self::SETTLED_STATUSES, true)) {
                return;
            }

            $booking = FlightBookings::query()->lockForUpdate()->findOrFail($locked->booking_id);

            $locked->update([
                'status' => PaymentAttempt::STATUS_FAILED,
                'provider_status' => TamaraService::STATUS_CANCELED,
                'failed_at' => now(),
                'fulfilment_status' => $review['fulfilment_status'],
                'fulfilment_error' => $review['message'],
            ]);

            $this->providerBookingEventService->record(
                $booking,
                PaymentAttempt::PROVIDER_TAMARA,
                $review['stage'],
                [
                    'payment_attempt_uuid' => $locked->uuid,
                    'tamara_order_id' => $locked->provider_charge_id,
                    'action' => 'order_cancelled_not_captured',
                    'amount' => $locked->amount,
                    'currency' => $locked->currency,
                    'provider_amount' => $locked->provider_amount,
                    'provider_currency' => $locked->provider_currency,
                ],
                $locked->reference_id,
            );
        });

        return $attempt->fresh();
    }

    private function markFailed(PaymentAttempt $attempt, string $providerStatus): PaymentAttempt
    {
        $attempt->newQuery()
            ->whereKey($attempt->id)
            ->whereNotIn('status', self::SETTLED_STATUSES)
            ->update([
                'status' => PaymentAttempt::STATUS_FAILED,
                'provider_status' => $providerStatus,
                'failed_at' => now(),
                'updated_at' => now(),
            ]);

        return $attempt->fresh();
    }

    /** @param array<string, mixed> $order */
    private function captureIdFrom(array $order): ?string
    {
        $captureId = data_get($order, 'transactions.captures.0.capture_id');

        return is_string($captureId) && $captureId !== '' ? $captureId : null;
    }

    /** @return array{fulfilment_status: string, stage: string, message: string}|null */
    private function flightReviewReason(PaymentAttempt $attempt, FlightBookings $booking): ?array
    {
        $hasAnotherPaidAttempt = PaymentAttempt::query()
            ->where('booking_id', $booking->id)
            ->where('status', PaymentAttempt::STATUS_PAID)
            ->whereKeyNot($attempt->id)
            ->exists();

        if ($hasAnotherPaidAttempt) {
            return [
                'fulfilment_status' => PaymentAttempt::FULFILMENT_DUPLICATE_PAYMENT_REVIEW,
                'stage' => 'payment_duplicate_review',
                'message' => 'Another successful payment exists for this booking. The Tamara order was not fulfilled (cancelled when still uncaptured); review it before any supplier action.',
            ];
        }

        if ($booking->payment_expires_at && ! $booking->payment_expires_at->isFuture()) {
            return [
                'fulfilment_status' => PaymentAttempt::FULFILMENT_RECONCILIATION_REQUIRED,
                'stage' => 'payment_after_expiry',
                'message' => 'Tamara order was approved after the booking payment window expired. It was not fulfilled (cancelled when still uncaptured); review is required before any supplier action.',
            ];
        }

        return null;
    }

    /** @param array<string, mixed> $order */
    private function assertOrderMatchesAttempt(array $order, PaymentAttempt $attempt): void
    {
        if (! hash_equals((string) $attempt->provider_charge_id, (string) ($order['order_id'] ?? ''))
            || ! hash_equals($attempt->reference_id, (string) ($order['order_reference_id'] ?? ''))
            || strtoupper((string) data_get($order, 'total_amount.currency', '')) !== strtoupper((string) $attempt->provider_currency)
            || number_format((float) data_get($order, 'total_amount.amount', -1), 2, '.', '')
                !== number_format((float) $attempt->provider_amount, 2, '.', '')) {
            throw new TamaraCheckoutException('Tamara order data did not match the payment attempt.');
        }
    }
}
