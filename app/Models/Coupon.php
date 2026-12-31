<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    protected $guarded = [];

    protected $attributes = [
        'is_active' => true,
        'first_booking_only' => false,
        'reservation_type' => 'ALL-SECTORS',
        'promotion_type' => 'all',
        'departure_type' => 'all',
        'arrival_type' => 'all',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'first_booking_only' => 'boolean',
            'discount_value' => 'decimal:2',
            'max_discount_aed' => 'decimal:2',
            'min_fare_aed' => 'decimal:2',
            'usage_limit' => 'integer',
            'per_user_limit' => 'integer',
            'starts_at' => 'date:Y-m-d',
            'expires_at' => 'date:Y-m-d',
            'travel_start_date' => 'date:Y-m-d',
            'travel_end_date' => 'date:Y-m-d',
            'departure_airports' => 'array',
            'departure_countries' => 'array',
            'arrival_airports' => 'array',
            'arrival_countries' => 'array',
        ];
    }

    /** Codes are stored and compared in uppercase. */
    protected function code(): Attribute
    {
        return Attribute::set(fn (string $value): string => strtoupper(trim($value)));
    }

    public function airline(): BelongsTo
    {
        return $this->belongsTo(Airline::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** Uses that count against the limits. */
    public function activeRedemptions(): HasMany
    {
        return $this->redemptions()->counted();
    }
}
