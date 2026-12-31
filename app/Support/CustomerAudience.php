<?php

namespace App\Support;

/**
 * Resolves whether the current shopper is a B2C or B2B customer, and whether a
 * commercial rule (promotion / segment margin) is meant for them.
 */
class CustomerAudience
{
    public const ALL = 'ALL';
    public const B2C = 'B2C';
    public const B2B = 'B2B';

    /** The shopper's mode: their account mode, or B2C for guests, jobs and the console. */
    public static function current(): string
    {
        $user = null;

        try {
            $user = auth('sanctum')->user() ?? auth()->user();
        } catch (\Throwable $e) {
            $user = null;
        }

        return strtoupper((string) ($user->mode ?? '')) === self::B2B ? self::B2B : self::B2C;
    }

    /** Normalise a stored rule value; anything unknown behaves as "all customers". */
    public static function normalize(?string $value): string
    {
        $value = strtoupper(trim((string) $value));

        return in_array($value, [self::B2C, self::B2B], true) ? $value : self::ALL;
    }

    /** True when the rule targets everyone, or targets exactly the current shopper's mode. */
    public static function ruleApplies(?string $ruleMode, ?string $shopperMode = null): bool
    {
        $ruleMode = self::normalize($ruleMode);

        return $ruleMode === self::ALL || $ruleMode === ($shopperMode ?? self::current());
    }

    /** A rule limited to one mode outranks an "all customers" rule that is otherwise equal. */
    public static function specificity(?string $ruleMode): int
    {
        return self::normalize($ruleMode) === self::ALL ? 0 : 1;
    }
}
