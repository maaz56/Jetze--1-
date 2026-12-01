<?php

namespace App\Console\Commands;

use App\Models\FlightBookings;
use Illuminate\Console\Command;

class ExpirePendingFlightBookings extends Command
{
    protected $signature = 'bookings:expire-pending-flights';

    protected $description = 'Expire unpaid flight bookings after their payment window closes.';

    /**
     * A durable fallback for delayed jobs that were unavailable or missed.
     */
    public function handle(): int
    {
        $expired = FlightBookings::query()
            ->where('status', 'pending_payment')
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '<=', now())
            ->update(['status' => 'expired']);

        $this->info("Expired {$expired} pending flight booking(s).");

        return self::SUCCESS;
    }
}
