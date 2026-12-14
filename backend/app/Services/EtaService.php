<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Models\Route;

/**
 * ETA = remaining_distance_along_route / vehicle_speed
 *   remaining_distance = along(stop) − along(vehicle)     (both snapped onto the route polyline, Haversine segments)
 *   vehicle_speed      = mean of the last 5 recorded moving speeds (km/h); never below `min_speed_kmh` (default 8)
 *                        and falls back to `avg_speed_kmh` (default 20) when there is no history yet.
 *   eta_seconds        = remaining_distance / speed × 3600
 * Vehicles already past the stop (remaining < −50 m) are skipped. Polylines are defined in the direction of travel
 * (create a second route for the return direction).
 */
final class EtaService
{
    public static function avgSpeedKmh(int $tripId): float
    {
        $min = Settings::num('min_speed_kmh', 8);
        $rows = Database::all('SELECT speed FROM location_history WHERE trip_id=? AND speed>1 ORDER BY recorded_at DESC LIMIT 5', [$tripId]);
        if (!$rows) return max($min, Settings::num('avg_speed_kmh', 20));
        $avg = array_sum(array_map(fn ($r) => (float) $r['speed'], $rows)) / count($rows);
        return max($min, $avg);
    }

    /** Fresh vehicles on a route. */
    public static function liveOnRoute(int $routeId): array
    {
        $thr = (int) Settings::num('offline_threshold_sec', 60);
        return Database::all(
            "SELECT t.id trip_id, ll.lat, ll.lng, ll.speed, t.seat_status, v.plate_no, v.type
               FROM trips t JOIN live_locations ll ON ll.trip_id=t.id JOIN vehicles v ON v.id=t.vehicle_id
              WHERE t.status='active' AND t.route_id=? AND ll.updated_at >= NOW() - INTERVAL ? SECOND",
            [$routeId, $thr]
        );
    }

    /** @return array{arrivals:array,last_passed_minutes:?int} */
    public static function forStop(int $stopId): array
    {
        $stop = Database::one('SELECT * FROM stops WHERE id=?', [$stopId]);
        if (!$stop) return ['arrivals' => [], 'last_passed_minutes' => null];
        $rid = (int) $stop['route_id'];
        $g = Route::geometry($rid);
        if (count($g['pts']) < 2) return ['arrivals' => [], 'last_passed_minutes' => null];
        $sp = Geo::project($g['pts'], $g['cum'], (float) $stop['lat'], (float) $stop['lng']);
        $out = [];
        foreach (self::liveOnRoute($rid) as $v) {
            $vp = Geo::project($g['pts'], $g['cum'], (float) $v['lat'], (float) $v['lng']);
            $remaining = $sp['along'] - $vp['along'];
            if ($remaining < -0.05) continue;
            $speed = self::avgSpeedKmh((int) $v['trip_id']);
            $out[] = [
                'trip_id' => (int) $v['trip_id'], 'plate_no' => $v['plate_no'], 'type' => $v['type'], 'seat_status' => $v['seat_status'],
                'distance_km' => round(max(0, $remaining), 3), 'speed_kmh' => round($speed, 1),
                'eta_seconds' => (int) round(max(0, $remaining) / $speed * 3600),
            ];
        }
        usort($out, fn ($a, $b) => $a['eta_seconds'] <=> $b['eta_seconds']);
        $last = null;
        if (!$out) {
            // "No vehicles right now, last one passed N min ago"
            $d = 0.0008; // ~90 m box
            $row = Database::one(
                'SELECT TIMESTAMPDIFF(MINUTE, h.recorded_at, NOW()) m FROM location_history h JOIN trips t ON t.id=h.trip_id
                  WHERE t.route_id=? AND h.lat BETWEEN ? AND ? AND h.lng BETWEEN ? AND ? ORDER BY h.recorded_at DESC LIMIT 1',
                [$rid, $stop['lat'] - $d, $stop['lat'] + $d, $stop['lng'] - $d, $stop['lng'] + $d]
            );
            $last = $row ? (int) $row['m'] : null;
        }
        return ['arrivals' => $out, 'last_passed_minutes' => $last];
    }
}
