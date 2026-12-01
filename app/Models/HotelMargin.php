<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HotelMargin extends Model
{
    public const TYPE_PERCENTAGE = 'percentage';

    public const TYPE_AMOUNT = 'amount';

    public const BASIS_PER_BOOKING = 'per_booking';

    public const BASIS_PER_ROOM = 'per_room';

    public const BASIS_PER_ROOM_NIGHT = 'per_room_night';

    /** Every guest (adults + children) in every room. */
    public const BASIS_PER_PAX = 'per_pax';

    public const BASIS_PER_PAX_NIGHT = 'per_pax_night';

    protected $guarded = [];

    protected $casts = [
        'margin_value' => 'decimal:2',
        'country_codes' => 'array',
        'city_codes' => 'array',
        'hotel_codes' => 'array',
        'star_ratings' => 'array',
        'booking_start_date' => 'date',
        'booking_end_date' => 'date',
        'stay_start_date' => 'date',
        'stay_end_date' => 'date',
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];
}
