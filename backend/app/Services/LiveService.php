<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

final class LiveService
{
    /**
     * @param array $f  type, route_id, only_available(bool)
     * @param bool $includeStale admin monitoring view: include stale/offline active trips with a computed status
     */
    public static function vehicles(array $f = [], bool $includeStale = false): array
    {
        $thr = (int) Settings::num('offline_threshold_sec', 60);
        $where = ["t.status='active'"]; $p = [];
        if (!$includeStale) { $where[] = 'll.updated_at >= NOW() - INTERVAL ? SECOND'; $p[] = $thr; }
        if (!empty($f['type'])) { $where[] = 'v.type = ?'; $p[] = $f['type']; }
        if (!empty($f['route_id'])) { $where[] = 't.route_id = ?'; $p[] = (int) $f['route_id']; }
        if (!empty($f['only_available'])) { $where[] = "t.seat_status <> 'full'"; }
        $rows = Database::all(
            "SELECT t.id trip_id, ll.lat, ll.lng, ll.speed, ll.heading, ll.accuracy, ll.updated_at,
                    TIMESTAMPDIFF(SECOND, ll.updated_at, NOW()) age_sec,
                    t.seat_status, t.route_id, v.id vehicle_id, v.plate_no, v.type, v.capacity, v.color,
                    u.id driver_id, u.name driver_name, r.code route_code, r.name route_name, r.color route_color,
                    (SELECT ROUND(AVG(stars),1) FROM ratings WHERE driver_id = u.id) rating
               FROM live_locations ll
               JOIN trips t ON t.id = ll.trip_id
               JOIN vehicles v ON v.id = t.vehicle_id
               JOIN users u ON u.id = t.driver_id
               JOIN routes r ON r.id = t.route_id
              WHERE " . implode(' AND ', $where) . ' ORDER BY t.id',
            $p
        );
        foreach ($rows as &$r) {
            $r['trip_id'] = (int) $r['trip_id']; $r['vehicle_id'] = (int) $r['vehicle_id']; $r['route_id'] = (int) $r['route_id'];
            $r['lat'] = (float) $r['lat']; $r['lng'] = (float) $r['lng'];
            $r['speed'] = (float) $r['speed']; $r['heading'] = (float) $r['heading'];
            $r['age_sec'] = (int) $r['age_sec'];
            $r['rating'] = $r['rating'] !== null ? (float) $r['rating'] : null;
            $r['conn'] = $r['age_sec'] > $thr ? 'offline' : ($r['speed'] < 2 ? 'idle' : 'moving');
        }
        return $rows;
    }
}
