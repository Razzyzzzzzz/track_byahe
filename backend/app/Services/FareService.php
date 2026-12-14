<?php
declare(strict_types=1);
namespace App\Services;

/**
 * fare = base_fare + per_km_fare × max(0, distance_km − base_km)
 * discounted fare (student / senior / PWD) = fare × (1 − discount_percent/100)
 * Result rounded to centavos (2 decimals).
 */
final class FareService
{
    public static function compute(float $baseFare, float $perKm, float $km, float $baseKm = 4.0, bool $discount = false, float $discountPercent = 20.0): float
    {
        $extra = max(0.0, $km - $baseKm);
        $fare = $baseFare + $perKm * $extra;
        if ($discount) $fare *= (1 - $discountPercent / 100);
        return round($fare, 2);
    }
    public static function forRoute(array $route, float $km, bool $discount = false): array
    {
        $baseKm = Settings::num('base_km', 4);
        $pct = Settings::num('discount_percent', 20);
        return [
            'regular' => self::compute((float) $route['base_fare'], (float) $route['per_km_fare'], $km, $baseKm),
            'discounted' => self::compute((float) $route['base_fare'], (float) $route['per_km_fare'], $km, $baseKm, true, $pct),
            'applied' => self::compute((float) $route['base_fare'], (float) $route['per_km_fare'], $km, $baseKm, $discount, $pct),
        ];
    }
}
