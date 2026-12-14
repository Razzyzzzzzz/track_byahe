<?php
declare(strict_types=1);
namespace App\Services;

/**
 * Geometry helpers.
 *
 * Haversine:  a = sin²(Δφ/2) + cos φ1 · cos φ2 · sin²(Δλ/2);  d = 2R · asin(√a),  R = 6371.0088 km
 * Polyline projection uses a local equirectangular plane (accurate to <0.1% at municipality scale).
 */
final class Geo
{
    public const R = 6371.0088;

    public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $p1 = deg2rad($lat1); $p2 = deg2rad($lat2);
        $dp = $p2 - $p1; $dl = deg2rad($lng2 - $lng1);
        $a = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
        return 2 * self::R * asin(min(1.0, sqrt($a)));
    }

    /** Initial bearing 0-360 degrees from point 1 to point 2. */
    public static function bearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $p1 = deg2rad($lat1); $p2 = deg2rad($lat2); $dl = deg2rad($lng2 - $lng1);
        $y = sin($dl) * cos($p2);
        $x = cos($p1) * sin($p2) - sin($p1) * cos($p2) * cos($dl);
        return fmod(rad2deg(atan2($y, $x)) + 360, 360);
    }

    /** @param array<int,array{0:float,1:float}> $pts  @return float[] cumulative km at each vertex */
    public static function cumulative(array $pts): array
    {
        $cum = [0.0];
        for ($i = 1; $i < count($pts); $i++) {
            $cum[$i] = $cum[$i - 1] + self::haversine($pts[$i - 1][0], $pts[$i - 1][1], $pts[$i][0], $pts[$i][1]);
        }
        return $cum;
    }

    /**
     * Snap a point to the polyline.
     * @return array{along:float,offset:float,index:int} along = km from polyline start, offset = km off the line
     */
    public static function project(array $pts, array $cum, float $lat, float $lng): array
    {
        $best = ['along' => 0.0, 'offset' => INF, 'index' => 0];
        $kx = 111.320 * cos(deg2rad($lat)); $ky = 110.574;
        for ($i = 0; $i < count($pts) - 1; $i++) {
            $ax = ($pts[$i][1] - $lng) * $kx;     $ay = ($pts[$i][0] - $lat) * $ky;
            $bx = ($pts[$i + 1][1] - $lng) * $kx; $by = ($pts[$i + 1][0] - $lat) * $ky;
            $dx = $bx - $ax; $dy = $by - $ay;
            $len2 = $dx * $dx + $dy * $dy;
            $t = $len2 > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $len2)) : 0.0;
            $px = $ax + $t * $dx; $py = $ay + $t * $dy;
            $off = sqrt($px * $px + $py * $py);
            if ($off < $best['offset']) {
                $best = ['along' => $cum[$i] + $t * sqrt($len2), 'offset' => $off, 'index' => $i];
            }
        }
        return $best;
    }

    /** Position (lat,lng) at a distance along the polyline. */
    public static function pointAt(array $pts, array $cum, float $km): array
    {
        $n = count($pts);
        if ($km <= 0) return [$pts[0][0], $pts[0][1], 0];
        if ($km >= $cum[$n - 1]) return [$pts[$n - 1][0], $pts[$n - 1][1], $n - 2];
        for ($i = 0; $i < $n - 1; $i++) {
            if ($km <= $cum[$i + 1]) {
                $seg = $cum[$i + 1] - $cum[$i];
                $t = $seg > 0 ? ($km - $cum[$i]) / $seg : 0;
                return [$pts[$i][0] + ($pts[$i + 1][0] - $pts[$i][0]) * $t, $pts[$i][1] + ($pts[$i + 1][1] - $pts[$i][1]) * $t, $i];
            }
        }
        return [$pts[$n - 1][0], $pts[$n - 1][1], $n - 2];
    }
}
