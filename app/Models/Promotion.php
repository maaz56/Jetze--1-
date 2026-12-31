<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Promotion extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $attributes = [
        'promotion_type' => 'all',
        'departure_type' => 'all',
        'arrival_type' => 'all',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'priority' => 'integer',
            'commission_value' => 'decimal:2',
            'departure_airports' => 'array',
            'departure_countries' => 'array',
            'arrival_airports' => 'array',
            'arrival_countries' => 'array',
            'travel_start_date' => 'date:Y-m-d',
            'travel_end_date' => 'date:Y-m-d',
            'ticketing_start_date' => 'date:Y-m-d',
            'ticketing_end_date' => 'date:Y-m-d',
        ];
    }

    /** Return the airline targeted by this promotion, when one is configured. */
    public function airline()
    {
        return $this->belongsTo(Airline::class);
    }
}
