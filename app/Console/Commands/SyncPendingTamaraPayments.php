<?php

namespace App\Console\Commands;

use App\Models\PaymentAttempt;
use App\Services\TamaraPaymentReconciler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncPendingTamaraPayments extends Command
{
    protected $signature = 'payments:tamara:sync-pending';

    protected $description = 'Verify unsettled Tamara payments against the Tamara API in case a webhook and the customer return were both missed.';

    public function handle(TamaraPaymentReconciler $reconciler): int
    {
        $synced = 0;
        $failed = 0;

        // Tamara expires an order that is not authorised within 72 hours.
        $since = now()->subDays(3);

        PaymentAttempt::query()
            ->where('provider', PaymentAttempt::PROVIDER_TAMARA)
            ->whereIn('status', [PaymentAttempt::STATUS_CREATED, PaymentAttempt::STATUS_CANCELLED])
            ->whereNotNull('provider_charge_id')
            ->where('created_at', '>=', $since)
            ->where('updated_at', '<=', now()->subMinutes(2))
            ->orderBy('id')
            ->eachById(function (PaymentAttempt $attempt) use ($reconciler, &$synced, &$failed): void {
                try {
                    $reconciler->syncFlight($attempt);
                    $synced++;
                } catch (Throwable $exception) {
                    $failed++;
                    Log::warning('Scheduled Tamara payment sync failed.', [
                        'payment_attempt_uuid' => $attempt->uuid,
                        'message' => $exception->getMessage(),
                    ]);
                }
            });

        $this->info(sprintf('Synced %d pending Tamara payment(s); %d failed.', $synced, $failed));

        return self::SUCCESS;
    }
}
