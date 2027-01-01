<?php

namespace App\Console\Commands;

use App\Exceptions\TamaraCheckoutException;
use App\Models\PaymentAttempt;
use App\Services\ProviderBookingEventService;
use App\Services\TamaraService;
use Illuminate\Console\Command;

class RefundTamaraPayment extends Command
{
    protected $signature = 'payments:tamara:refund
        {attemptUuid : UUID of the Tamara payment attempt}
        {--amount= : Amount to refund in the Tamara settlement currency (defaults to the full captured amount)}
        {--comment= : Reason recorded with the refund}
        {--cancel : Cancel an authorised (uncaptured) order instead of refunding}';

    protected $description = 'Refund a captured Tamara payment, or cancel an authorised one.';

    public function handle(TamaraService $tamaraService, ProviderBookingEventService $events): int
    {
        $attempt = PaymentAttempt::query()
            ->with('booking')
            ->where('uuid', (string) $this->argument('attemptUuid'))
            ->where('provider', PaymentAttempt::PROVIDER_TAMARA)
            ->first();

        if (! $attempt || ! $attempt->provider_charge_id) {
            $this->error('No Tamara payment attempt found for that UUID.');

            return self::FAILURE;
        }

        try {
            return $this->option('cancel')
                ? $this->cancel($tamaraService, $attempt)
                : $this->refund($tamaraService, $events, $attempt);
        } catch (TamaraCheckoutException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function cancel(TamaraService $tamaraService, PaymentAttempt $attempt): int
    {
        $order = $tamaraService->getOrder((string) $attempt->provider_charge_id);
        if (strtolower((string) ($order['status'] ?? '')) !== TamaraService::STATUS_AUTHORISED) {
            $this->error('Only an authorised order can be cancelled; this order is '.($order['status'] ?? 'unknown').'.');

            return self::FAILURE;
        }

        $result = $tamaraService->cancelOrder(
            (string) $attempt->provider_charge_id,
            $attempt->provider_amount,
            (string) $attempt->provider_currency,
            $attempt->reference_id.'-CANCEL',
        );

        $this->info('Cancelled Tamara order '.$attempt->provider_charge_id.': '.($result['status'] ?? ''));

        return self::SUCCESS;
    }

    private function refund(TamaraService $tamaraService, ProviderBookingEventService $events, PaymentAttempt $attempt): int
    {
        if ($attempt->status !== PaymentAttempt::STATUS_PAID || ! $attempt->provider_capture_id) {
            $this->error('Only a paid and captured Tamara payment can be refunded. Use --cancel for an authorised order.');

            return self::FAILURE;
        }

        $paid = number_format((float) $attempt->provider_amount, 2, '.', '');
        $requested = $this->option('amount');
        $amount = $requested === null || $requested === '' ? $paid : $requested;

        if (! is_numeric($amount) || (float) $amount < 0.1 || (float) $amount > (float) $paid) {
            $this->error(sprintf('The refund amount must be a number between 0.10 and the paid amount %s.', $paid));

            return self::FAILURE;
        }

        $amount = number_format((float) $amount, 2, '.', '');
        $result = $tamaraService->refundOrder(
            (string) $attempt->provider_charge_id,
            $amount,
            (string) $attempt->provider_currency,
            (string) ($this->option('comment') ?: 'Refund requested by Jetze operations'),
            $attempt->reference_id.'-REFUND-'.$amount,
        );

        if ($attempt->booking) {
            $events->record(
                $attempt->booking,
                PaymentAttempt::PROVIDER_TAMARA,
                'payment_refunded',
                [
                    'payment_attempt_uuid' => $attempt->uuid,
                    'tamara_order_id' => $attempt->provider_charge_id,
                    'tamara_refund_id' => $result['refund_id'] ?? null,
                    'refunded_amount' => $amount,
                    'currency' => $attempt->provider_currency,
                    'status' => $result['status'] ?? null,
                ],
                $attempt->reference_id,
            );
        }

        $this->info(sprintf('Refunded %s %s on Tamara order %s: %s', $amount, $attempt->provider_currency, $attempt->provider_charge_id, $result['status'] ?? ''));

        return self::SUCCESS;
    }
}
