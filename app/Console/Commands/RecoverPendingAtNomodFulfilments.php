<?php

namespace App\Console\Commands;

use App\Jobs\FulfilAtNomodPayment;
use App\Models\PaymentAttempt;
use App\Services\ProviderBookingEventService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecoverPendingAtNomodFulfilments extends Command
{
    protected $signature = 'payments:nomod:recover-at-fulfilments';

    protected $description = 'Dispatch durable pending AT Nomod fulfilments and quarantine stale supplier requests.';

    public function handle(ProviderBookingEventService $providerBookingEventService): int
    {
        $expired = 0;
        PaymentAttempt::query()
            ->whereIn('provider', [PaymentAttempt::PROVIDER_NOMOD, PaymentAttempt::PROVIDER_TABBY, PaymentAttempt::PROVIDER_TAMARA])
            ->whereIn('status', [PaymentAttempt::STATUS_CREATED, PaymentAttempt::STATUS_INITIATING])
            ->whereHas('booking', fn ($query) => $query
                ->whereNotNull('payment_expires_at')
                ->where('payment_expires_at', '<=', now()))
            ->orderBy('id')
            ->eachById(function (PaymentAttempt $attempt) use (&$expired): void {
                $expired += PaymentAttempt::query()
                    ->whereKey($attempt->id)
                    ->whereIn('status', [PaymentAttempt::STATUS_CREATED, PaymentAttempt::STATUS_INITIATING])
                    ->update([
                        'status' => PaymentAttempt::STATUS_CANCELLED,
                        'failed_at' => now(),
                        'fulfilment_error' => 'Payment window expired before Nomod checkout completion.',
                    ]);
            });

        $pendingIds = PaymentAttempt::query()
            ->whereIn('provider', [PaymentAttempt::PROVIDER_NOMOD, PaymentAttempt::PROVIDER_TABBY, PaymentAttempt::PROVIDER_TAMARA])
            ->where('status', PaymentAttempt::STATUS_PAID)
            ->where('fulfilment_status', PaymentAttempt::FULFILMENT_PENDING)
            ->whereHas('booking', fn ($query) => $query->whereRaw('LOWER(flight_provider) = ?', ['at']))
            ->pluck('id');

        foreach ($pendingIds as $paymentAttemptId) {
            FulfilAtNomodPayment::dispatch((int) $paymentAttemptId);
        }

        $quarantined = 0;
        PaymentAttempt::query()
            ->whereIn('provider', [PaymentAttempt::PROVIDER_NOMOD, PaymentAttempt::PROVIDER_TABBY, PaymentAttempt::PROVIDER_TAMARA])
            ->where('status', PaymentAttempt::STATUS_PAID)
            ->where('fulfilment_status', PaymentAttempt::FULFILMENT_PROCESSING)
            ->where('fulfilment_started_at', '<=', now()->subMinutes(10))
            ->whereHas('booking', fn ($query) => $query->whereRaw('LOWER(flight_provider) = ?', ['at']))
            ->orderBy('id')
            ->eachById(function (PaymentAttempt $candidate) use ($providerBookingEventService, &$quarantined): void {
                DB::transaction(function () use ($candidate, $providerBookingEventService, &$quarantined): void {
                    $attempt = PaymentAttempt::query()
                        ->with('booking')
                        ->lockForUpdate()
                        ->find($candidate->id);

                    if (! $attempt || $attempt->fulfilment_status !== PaymentAttempt::FULFILMENT_PROCESSING) {
                        return;
                    }

                    $attempt->update([
                        'fulfilment_status' => PaymentAttempt::FULFILMENT_RECONCILIATION_REQUIRED,
                        'fulfilment_error' => 'The worker stopped while AT supplier settlement was in progress. Reconcile with AT before any retry.',
                        'fulfilment_failed_at' => now(),
                    ]);

                    if ($attempt->booking) {
                        $providerBookingEventService->record(
                            $attempt->booking,
                            'at',
                            'ticket_payment_reconciliation_required',
                            [
                                'reason' => 'Stale in-progress fulfilment recovered by scheduler.',
                                'payment_attempt_uuid' => $attempt->uuid,
                            ],
                            $attempt->booking->itinerary_ref,
                        );
                    }

                    $quarantined++;
                });
            });

        $this->info(sprintf('Expired %d pending payment attempt(s); dispatched %d pending AT Nomod fulfilment(s); quarantined %d uncertain request(s).', $expired, $pendingIds->count(), $quarantined));

        return self::SUCCESS;
    }
}
