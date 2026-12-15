<?php

namespace App\Services;

use App\Jobs\SyncTboHotelBookingDetailJob;
use App\Models\HotelBooking;
use App\Models\HotelBookingEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Single place that calls TBO BookingDetail by BookingReferenceId and applies the
 * provider's final status to the local booking.
 */
class HotelBookingDetailSyncService
{
    public function __construct(private readonly TboHotelService $tboHotelService) {}

    /** TBO requires BookingDetail to run this long after the Book response. */
    public static function delaySeconds(): int
    {
        return max(0, (int) config('tbohotel.booking_detail_delay', 120));
    }

    /** Queue the BookingDetail lookup to run 120 seconds after the Book response (or Book cut-off). */
    public static function scheduleAfterBook(HotelBooking $booking): void
    {
        SyncTboHotelBookingDetailJob::dispatch($booking->id)
            ->delay(now()->addSeconds(self::delaySeconds()));
    }

    /** Queue a BookingDetail lookup that settles an unresolved cancellation. */
    public static function scheduleRecheck(HotelBooking $booking, ?int $seconds = null): void
    {
        SyncTboHotelBookingDetailJob::dispatch($booking->id)
            ->delay(now()->addSeconds($seconds ?? self::delaySeconds()));
    }

    /** Map a TBO BookingStatus onto the local status. */
    public static function localStatusForProviderBooking(?string $providerStatus, string $currentStatus): string
    {
        $status = strtolower((string) $providerStatus);

        if (str_contains($status, 'cancel')) {
            return 'cancelled';
        }

        if (str_contains($status, 'confirm') || str_contains($status, 'voucher')) {
            return 'confirmed';
        }

        return $currentStatus;
    }

    /** @return array<string, mixed> */
    public function payload(HotelBooking $booking): array
    {
        $booking->loadMissing('prebook');
        $payload = [];

        if ($booking->booking_reference_id) {
            $payload['BookingReferenceId'] = $booking->booking_reference_id;
        }

        if ($booking->confirmation_number) {
            $payload['ConfirmationNumber'] = $booking->confirmation_number;
        }

        $payload['PaymentMode'] = $booking->prebook?->payment_mode ?? 'Limit';

        return $payload;
    }

    /**
     * Read the booking's final status from TBO and store it.
     *
     * @param  bool  $preservePendingCancellation  Keep "cancellation_pending" when TBO still shows the booking as confirmed.
     * @return array{reached: bool, code: int|null, provider_status: string|null}
     */
    public function sync(HotelBooking $booking, string $trigger, bool $preservePendingCancellation = false): array
    {
        $booking->loadMissing('prebook');
        $payload = $this->payload($booking);

        if (! isset($payload['BookingReferenceId']) && ! isset($payload['ConfirmationNumber'])) {
            Log::warning('TBO hotel BookingDetail skipped: booking has no provider reference.', [
                'hotel_booking_id' => $booking->uuid,
                'trigger' => $trigger,
            ]);

            return ['reached' => false, 'code' => null, 'provider_status' => null];
        }

        $this->event($booking, 'detail_request', ['trigger' => $trigger] + $payload);

        try {
            $response = $this->tboHotelService->bookingDetail($payload);
        } catch (Throwable $e) {
            $this->event($booking, 'detail_transport_error', [
                'trigger' => $trigger,
                'message' => 'No response was received from the provider.',
            ]);
            Log::error('TBO hotel BookingDetail failed', [
                'hotel_booking_id' => $booking->uuid,
                'trigger' => $trigger,
                'message' => $e->getMessage(),
            ]);

            return ['reached' => false, 'code' => null, 'provider_status' => null];
        }

        $code = (int) data_get($response, 'Status.Code', 500);
        $details = data_get($response, 'BookingDetail', []);
        $providerStatus = $code === 200 ? data_get($details, 'BookingStatus') : null;

        DB::transaction(function () use ($booking, $response, $code, $details, $providerStatus, $preservePendingCancellation): void {
            $locked = HotelBooking::query()->lockForUpdate()->findOrFail($booking->id);
            $updates = [
                'tbo_booking_detail_response' => $response,
                'booking_details_checked_at' => now(),
            ];

            if ($code === 200) {
                $newStatus = self::localStatusForProviderBooking($providerStatus, $locked->status);
                if ($preservePendingCancellation && $locked->status === 'cancellation_pending' && $newStatus === 'confirmed') {
                    $newStatus = 'cancellation_pending';
                }

                $updates += [
                    'status' => $newStatus,
                    'booking_reference_id' => data_get($details, 'BookingReferenceId')
                        ?? data_get($response, 'BookingReferenceId')
                        ?? $locked->booking_reference_id,
                    'confirmation_number' => data_get($details, 'ConfirmationNumber') ?? $locked->confirmation_number,
                    'hotel_confirmation_number' => data_get($details, 'HotelConfirmationNumber') ?? $locked->hotel_confirmation_number,
                ];

                if ($newStatus === 'cancelled' && ! $locked->cancelled_at) {
                    $updates['cancelled_at'] = now();
                }
            }

            $locked->update($updates);
            $this->event($locked, 'detail', $response, $code);
        });

        return ['reached' => true, 'code' => $code, 'provider_status' => $providerStatus];
    }

    /** @param array<string, mixed> $data */
    private function event(HotelBooking $booking, string $stage, array $data, ?int $code = null): void
    {
        $payloadColumn = $stage === 'detail_request' ? 'request_data' : 'response_data';

        HotelBookingEvent::create([
            'hotel_prebook_id' => $booking->hotel_prebook_id,
            'hotel_booking_id' => $booking->id,
            'provider' => 'tbo',
            'stage' => $stage,
            'provider_status_code' => $code,
            'provider_reference' => $booking->confirmation_number ?: $booking->booking_reference_id,
            $payloadColumn => $data,
            'occurred_at' => now(),
        ]);
    }
}
