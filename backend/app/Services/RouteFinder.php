<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Models\Route;

final class RouteFinder
{
    private const MAX_WALK_KM = 1.5;
    private const WALK_KMH = 4.5;

    public static function find(float $fLat, float $fLng, float $tLat, float $tLng, bool $discount = false): array
    {
        $results = [];
        $avgSpeed = Settings::num('avg_speed_kmh', 20);
        foreach (Database::all('SELECT * FROM routes WHERE is_active=1') as $route) {
            $stops = Route::stops((int) $route['id']);
            $g = Route::geometry((int) $route['id']);
            if (count($stops) < 2 || count($g['pts']) < 2) continue;

            $board = null; $bd = INF;
            foreach ($stops as $s) {
                $d = Geo::haversine($fLat, $fLng, (float) $s['lat'], (float) $s['lng']);
                if ($d < $bd) { $bd = $d; $board = $s; }
            }
            if (!$board || $bd > self::MAX_WALK_KM) continue;

            $alight = null; $ad = INF;
            foreach ($stops as $s) {
                if ((int) $s['stop_order'] <= (int) $board['stop_order']) continue;
                $d = Geo::haversine($tLat, $tLng, (float) $s['lat'], (float) $s['lng']);
                if ($d < $ad) { $ad = $d; $alight = $s; }
            }
            if (!$alight || $ad > self::MAX_WALK_KM) continue;

            $bp = Geo::project($g['pts'], $g['cum'], (float) $board['lat'], (float) $board['lng']);
            $ap = Geo::project($g['pts'], $g['cum'], (float) $alight['lat'], (float) $alight['lng']);
            $rideKm = max(0.0, $ap['along'] - $bp['along']);
            if ($rideKm < 0.05) continue;

            $eta = EtaService::forStop((int) $board['id']);
            $waitSec = $eta['arrivals'][0]['eta_seconds'] ?? null;
            $travelMin = $rideKm / $avgSpeed * 60;
            $walkMin = ($bd + $ad) / self::WALK_KMH * 60;
            $score = $walkMin + ($waitSec !== null ? $waitSec / 60 : 12) + $travelMin;

            $results[] = [
                'route' => ['id' => (int) $route['id'], 'code' => $route['code'], 'name' => $route['name'], 'color' => $route['color']],
                'boarding_stop' => $board, 'alighting_stop' => $alight,
                'walk_to_boarding_m' => (int) round($bd * 1000), 'walk_from_alighting_m' => (int) round($ad * 1000),
                'ride_km' => round($rideKm, 2),
                'estimated_wait_sec' => $waitSec, 'next_vehicle' => $eta['arrivals'][0] ?? null,
                'last_passed_minutes' => $eta['last_passed_minutes'],
                'estimated_travel_min' => (int) round($travelMin),
                'fare' => FareService::forRoute($route, $rideKm, $discount),
                'score' => round($score, 1),
            ];
        }
        usort($results, fn ($a, $b) => $a['score'] <=> $b['score']);
        return $results;
    }
}
