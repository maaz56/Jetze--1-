<?php

namespace App\Jobs;

use App\Models\FlightBookings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExpirePendingFlightBooking implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly int $bookingId)
    {
    }

    /**
     * Expire only an unpaid instant-ticketing booking. This conditional update
     * makes a late queue execution safe after successful payment/ticketing.
     */
    public function handle(): void
    {
        FlightBookings::query()
            ->whereKey($this->bookingId)
            ->where('status', 'pending_payment')
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '<=', now())
            ->update(['status' => 'expired']);
    }
}
