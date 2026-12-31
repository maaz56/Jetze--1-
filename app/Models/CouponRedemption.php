<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CouponRedemption extends Model
{
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_RELEASED = 'released';

    /** A booking in one of these can no longer be paid. */
    public const DEAD_BOOKING_STATUSES = ['canceled', 'cancelled', 'booking_failed', 'expired', 'rejected'];

    /** How long a use is held while the provider booking is still running. */
    private const UNBOOKED_HOLD_MINUTES = 15;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['aed_amount' => 'decimal:8'];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(FlightBookings::class, 'booking_id');
    }

    /**
     * Uses that count against the limits. A reservation is judged by what its
     * booking can still do, because some expiry paths do not fire model events.
     */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('status', self::STATUS_CONFIRMED)
            ->orWhere(fn (Builder $query) => $query
                ->where('status', self::STATUS_RESERVED)
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $unbooked) => $unbooked
                        ->whereNull('booking_id')
                        ->where('created_at', '>', now()->subMinutes(self::UNBOOKED_HOLD_MINUTES)))
                    ->orWhereHas('booking', fn (Builder $booking) => $booking
                        ->whereNotIn('status', self::DEAD_BOOKING_STATUSES)
                        ->where(fn (Builder $open) => $open
                            ->whereNull('payment_expires_at')
                            ->orWhere('payment_expires_at', '>', now())
                            // Paid in time, still waiting for the ticket.
                            ->orWhereExists(fn ($paid) => $paid->selectRaw('1')
                                ->from('payment_attempts')
                                ->whereColumn('payment_attempts.booking_id', 'flight_bookings.id')
                                ->where('payment_attempts.status', PaymentAttempt::STATUS_PAID)))))));
    }

    /** Confirm or release a booking's coupon use when its status changes. */
    public static function syncWithBooking(FlightBookings $booking): void
    {
        $uses = static::query()->where('booking_id', $booking->id);

        if (in_array($booking->status, FlightBookings::WALLET_DEBIT_STATUSES, true)) {
            // Paid: a later void or refund does not give the use back.
            $uses->update(['status' => self::STATUS_CONFIRMED]);
        } elseif (in_array($booking->status, self::DEAD_BOOKING_STATUSES, true)) {
            $uses->where('status', self::STATUS_RESERVED)->update(['status' => self::STATUS_RELEASED]);
        } else {
            $uses->where('status', self::STATUS_RELEASED)->update(['status' => self::STATUS_RESERVED]);
        }
    }
}
