<?php

namespace App\Support\Stock;

/**
 * Exact fixed-point quantity arithmetic for the stock module (audit finding L-2).
 *
 * Stock quantities are stored as DECIMAL(12,2). Doing the arithmetic in PHP `float` and rounding
 * can drift (0.1 + 0.2, fractional units, repeated adds). These helpers use bcmath (already
 * installed, no new dependency) at scale 2, so sums, differences and comparisons are exact and
 * match the stored decimal values.
 *
 * Money/financial storage is unchanged: this only governs stock quantity math, whose storage was
 * and remains DECIMAL(12,2).
 */
final class Quantity
{
    public const SCALE = 2;

    public static function of(float|int|string|null $value): string
    {
        // Normalize any input to a scale-2 decimal string. bcmath reads numeric strings exactly.
        return bcadd(self::toNumericString($value), '0', self::SCALE);
    }

    public static function add(float|int|string|null $a, float|int|string|null $b): string
    {
        return bcadd(self::of($a), self::of($b), self::SCALE);
    }

    public static function sub(float|int|string|null $a, float|int|string|null $b): string
    {
        return bcsub(self::of($a), self::of($b), self::SCALE);
    }

    /**
     * -1 if $a < $b, 0 if equal, 1 if $a > $b, at scale 2.
     */
    public static function cmp(float|int|string|null $a, float|int|string|null $b): int
    {
        return bccomp(self::of($a), self::of($b), self::SCALE);
    }

    public static function gt(float|int|string|null $a, float|int|string|null $b): bool
    {
        return self::cmp($a, $b) > 0;
    }

    public static function gte(float|int|string|null $a, float|int|string|null $b): bool
    {
        return self::cmp($a, $b) >= 0;
    }

    public static function lt(float|int|string|null $a, float|int|string|null $b): bool
    {
        return self::cmp($a, $b) < 0;
    }

    public static function min(float|int|string|null $a, float|int|string|null $b): string
    {
        return self::cmp($a, $b) <= 0 ? self::of($a) : self::of($b);
    }

    public static function max(float|int|string|null $a, float|int|string|null $b): string
    {
        return self::cmp($a, $b) >= 0 ? self::of($a) : self::of($b);
    }

    public static function isPositive(float|int|string|null $value): bool
    {
        return self::cmp($value, 0) > 0;
    }

    /**
     * Clamp $value into [$min, $max].
     */
    public static function clamp(float|int|string|null $value, float|int|string|null $min, float|int|string|null $max): string
    {
        return self::min(self::max($value, $min), $max);
    }

    private static function toNumericString(float|int|string|null $value): string
    {
        if ($value === null) {
            return '0';
        }

        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? '0' : $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        // Floats are rendered with enough decimals; bcmath then rounds to the requested scale.
        $rendered = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');

        return $rendered === '' ? '0' : $rendered;
    }
}
