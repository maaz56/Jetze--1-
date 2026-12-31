<?php

namespace App\Support;

/** Validation and normalisation of sector / region targeting sent by an admin form. */
class RouteTargetingInput
{
    public static function rules(): array
    {
        return [
            'promotion_type' => 'nullable|in:all,sector,region',
            'departure_airports' => 'nullable|array',
            'departure_airports.*' => 'string|max:10',
            'departure_countries' => 'nullable|array',
            'departure_countries.*' => 'string|max:10',
            'arrival_airports' => 'nullable|array',
            'arrival_airports.*' => 'string|max:10',
            'arrival_countries' => 'nullable|array',
            'arrival_countries.*' => 'string|max:10',
        ];
    }

    /** Keep only the lists the chosen scope uses and derive the departure/arrival types. */
    public static function normalize(array $validated): array
    {
        $type = $validated['promotion_type'] ?? 'all';
        $validated['promotion_type'] = $type;
        $codes = static fn (array $values): array => array_values(array_unique(array_filter(array_map(
            static fn ($value): string => strtoupper(trim((string) $value)),
            $values,
        ))));

        foreach (['departure', 'arrival'] as $end) {
            $airports = $type === 'sector' ? $codes($validated[$end . '_airports'] ?? []) : [];
            $countries = $type === 'all' ? [] : $codes($validated[$end . '_countries'] ?? []);

            $validated[$end . '_airports'] = $airports;
            $validated[$end . '_countries'] = $countries;
            $validated[$end . '_type'] = match (true) {
                $airports !== [] && $countries !== [] => 'both',
                $airports !== [] => 'airports',
                $countries !== [] => 'countries',
                default => 'all',
            };
        }

        return $validated;
    }
}
