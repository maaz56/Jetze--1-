<?php

namespace App\Jobs;

use App\Models\HotelBooking;
use App\Services\HotelBookingDetailSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

/**
 * Calls TBO BookingDetail by BookingReferenceId 120 seconds after the Book response
 * (or after the Book cut-off when Book gave no answer), as TBO certification requires.
 */
class SyncTboHotelBookingDetailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public function __construct(public int $bookingId) {}

    /** Seconds to wait before each retry when TBO could not be reached. */
    public function backoff(): array
    {
        return [30, 60, 120];
    }

    public function handle(HotelBookingDetailSyncService $syncService): void
    {
        $booking = HotelBooking::query()->find($this->bookingId);

        // Nothing to reconcile for bookings that never reached TBO or are already final.
        if (! $booking || in_array($booking->status, ['payment_pending', 'failed', 'expired'], true)) {
            return;
        }

        if ($booking->status === 'cancelled' && $booking->booking_details_checked_at !== null) {
            return;
        }

        $result = $syncService->sync($booking, 'delayed_job');

        if (! $result['reached']) {
            throw new RuntimeException('TBO BookingDetail could not be reached for hotel booking '.$booking->uuid);
        }
    }
}
