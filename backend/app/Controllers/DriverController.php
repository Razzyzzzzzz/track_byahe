<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Auth, Database, HttpException, RateLimiter, Request, Response, Validator};
use App\Models\Trip;
use App\Services\{Geo, Notifier, Settings};

final class DriverController extends Controller
{
    public function vehicles(Request $r, array $p): void
    {
        $u = Auth::requireRole('driver');
        $v = Database::all("SELECT id,plate_no,type,capacity,color,status FROM vehicles WHERE driver_id=? ORDER BY id", [$u['id']]);
        $routes = Database::all('SELECT id,name,code,color FROM routes WHERE is_active=1 ORDER BY code');
        $active = Trip::activeForDriver((int) $u['id']);
        Response::ok(['vehicles' => $v, 'routes' => $routes, 'active_trip' => $active]);
    }

    public function start(Request $r, array $p): void
    {
        $u = Auth::requireRole('driver');
        $d = $this->validate($r, ['vehicle_id' => 'required|int', 'route_id' => 'required|int']);
        if (Trip::activeForDriver((int) $u['id'])) throw new HttpException('You already have an active trip. End it first.', 409);
        $v = Database::one('SELECT * FROM vehicles WHERE id=? AND driver_id=?', [$d['vehicle_id'], $u['id']]);
        if (!$v) throw new HttpException('That vehicle is not assigned to you.', 403);
        if ($v['status'] !== 'verified') throw new HttpException('This vehicle has not been verified by an admin yet.', 403);
        if (Database::val("SELECT 1 FROM trips WHERE vehicle_id=? AND status='active'", [$d['vehicle_id']])) throw new HttpException('This vehicle is already on a trip.', 409);
        if (!Database::val('SELECT 1 FROM routes WHERE id=? AND is_active=1', [$d['route_id']])) throw new HttpException('Route not available.', 422);
        $id = Database::insert("INSERT INTO trips (vehicle_id,driver_id,route_id,status,seat_status,started_at) VALUES (?,?,?,'active','empty',NOW())", [$d['vehicle_id'], $u['id'], $d['route_id']]);
        Response::created(['trip' => Trip::find($id), 'interval_sec' => (int) Settings::num('location_interval_sec', 4)], 'Trip started.');
    }

    public function end(Request $r, array $p): void
    {
        $u = Auth::requireRole('driver');
        $trip = Trip::activeForDriver((int) $u['id']);
        if (!$trip) throw new HttpException('No active trip.', 404);
        Database::transaction(function () use ($trip) {
            Database::exec("UPDATE trips SET status='completed', ended_at=NOW() WHERE id=?", [$trip['id']]);
            Database::exec('DELETE FROM live_locations WHERE trip_id=?', [$trip['id']]);
        });
        $t = Database::one('SELECT id,started_at,ended_at,distance_km,TIMESTAMPDIFF(MINUTE,started_at,ended_at) minutes FROM trips WHERE id=?', [$trip['id']]);
        $rt = Database::one('SELECT COUNT(*) n, ROUND(AVG(stars),1) avg FROM ratings WHERE trip_id=?', [$trip['id']]);
        Response::ok(['trip' => $t, 'ratings_count' => (int) $rt['n'], 'ratings_avg' => $rt['avg'] !== null ? (float) $rt['avg'] : null], 'Trip ended.');
    }

    /**
     * POST /api/location — one point or a batch (offline sync).
     * Body: { trip_id?, points: [{lat,lng,speed(km/h),heading,accuracy,recorded_at(ms|ISO)}] } or a single point's fields.
     * Validation: ranges, accuracy cap, speed cap, teleport rejection (implied speed between fixes).
     */
    public function location(Request $r, array $p): void
    {
        $u = Auth::requireRole('driver');
        RateLimiter::guard('loc:' . $u['id'], 120, 60);
        $trip = Trip::activeForDriver((int) $u['id']);
        if (!$trip) throw new HttpException('No active trip. Start a trip first.', 409);
        $cfg = require BASE_PATH . '/config/app.php';
        $raw = $r->body['points'] ?? [$r->body];
        if (!is_array($raw) || !$raw) throw new HttpException('No points.', 422);
        if (count($raw) > 200) $raw = array_slice($raw, -200);

        $pts = [];
        foreach ($raw as $pt) {
            try {
                $v = Validator::validate((array) $pt, [
                    'lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180',
                    'speed' => 'nullable|numeric|between:0,400', 'heading' => 'nullable|numeric|between:0,360',
                    'accuracy' => 'nullable|numeric|between:0,100000',
                ]);
            } catch (HttpException) { continue; }
            $ts = $pt['recorded_at'] ?? null;
            $t = is_numeric($ts) ? (int) round(((float) $ts) / ($ts > 1e11 ? 1000 : 1)) : (is_string($ts) ? (strtotime($ts) ?: time()) : time());
            if ($t > time() + 60 || $t < time() - 86400) $t = time();
            $v['t'] = $t;
            $pts[] = $v;
        }
        usort($pts, fn ($a, $b) => $a['t'] <=> $b['t']);

        $live = Database::one('SELECT lat,lng,UNIX_TIMESTAMP(updated_at) ts FROM live_locations WHERE trip_id=?', [$trip['id']]);
        $last = $live ? ['lat' => (float) $live['lat'], 'lng' => (float) $live['lng'], 't' => (int) $live['ts']] : null;
        $accepted = 0; $ignored = 0; $dist = 0.0; $newest = null;

        Database::transaction(function () use ($pts, $trip, $cfg, &$last, &$accepted, &$ignored, &$dist, &$newest) {
            foreach ($pts as $v) {
                if (isset($v['accuracy']) && $v['accuracy'] > $cfg['max_accuracy_m']) { $ignored++; continue; }
                $speed = min((float) ($v['speed'] ?? 0), $cfg['max_speed_kmh']);
                $heading = $v['heading'] ?? null;
                $isNewest = !$last || $v['t'] >= $last['t'];
                if ($last && $isNewest) {
                    $d = Geo::haversine($last['lat'], $last['lng'], $v['lat'], $v['lng']);
                    $dt = max(1, $v['t'] - $last['t']);
                    if ($d > 0.03 && ($d / $dt * 3600) > $cfg['max_jump_kmh']) { $ignored++; continue; } // teleport
                    if ($d < 0.5) $dist += $d;
                    if ($heading === null && $d > 0.005) $heading = Geo::bearing($last['lat'], $last['lng'], $v['lat'], $v['lng']);
                }
                $heading = $heading ?? 0;
                $when = date('Y-m-d H:i:s', $v['t']);
                Database::exec('INSERT INTO location_history (trip_id,lat,lng,speed,heading,recorded_at) VALUES (?,?,?,?,?,?)', [$trip['id'], $v['lat'], $v['lng'], $speed, $heading, $when]);
                if ($isNewest) {
                    Database::exec('INSERT INTO live_locations (trip_id,lat,lng,speed,heading,accuracy,updated_at) VALUES (?,?,?,?,?,?,?)
                                    ON DUPLICATE KEY UPDATE lat=VALUES(lat),lng=VALUES(lng),speed=VALUES(speed),heading=VALUES(heading),accuracy=VALUES(accuracy),updated_at=VALUES(updated_at)',
                        [$trip['id'], $v['lat'], $v['lng'], $speed, $heading, $v['accuracy'] ?? null, $when]);
                    $last = ['lat' => $v['lat'], 'lng' => $v['lng'], 't' => $v['t']];
                }
                $accepted++;
            }
            if ($dist > 0) Database::exec('UPDATE trips SET distance_km = distance_km + ? WHERE id=?', [round($dist, 3), $trip['id']]);
        });
        Response::ok(['accepted' => $accepted, 'ignored' => $ignored]);
    }

    public function seats(Request $r, array $p): void
    {
        $u = Auth::requireRole('driver');
        $d = $this->validate($r, ['seat_status' => 'required|in:empty,few,full']);
        $n = Database::exec("UPDATE trips SET seat_status=? WHERE id=? AND driver_id=? AND status='active'", [$d['seat_status'], $p['id'], $u['id']]);
        $trip = Trip::find((int) $p['id']);
        if (!$trip || (int) $trip['driver_id'] !== (int) $u['id']) throw new HttpException('Trip not found.', 404);
        if ($trip['status'] !== 'active') throw new HttpException('Trip is not active.', 409);
        Response::ok(['seat_status' => $trip['seat_status']], 'Seats updated.');
    }

    public function sos(Request $r, array $p): void
    {
        $u = Auth::requireRole('driver');
        RateLimiter::guard('sos:' . $u['id'], 5, 600);
        $d = $this->validate($r, ['lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180']);
        $trip = Trip::activeForDriver((int) $u['id']);
        if (!$trip) throw new HttpException('SOS works during an active trip.', 409);
        $id = Database::insert('INSERT INTO sos_alerts (trip_id,driver_id,lat,lng) VALUES (?,?,?,?)', [$trip['id'], $u['id'], $d['lat'], $d['lng']]);
        $plate = Database::val('SELECT plate_no FROM vehicles WHERE id=?', [$trip['vehicle_id']]);
        Notifier::toAdmins('SOS from driver', "{$u['name']} ({$plate}) needs help.", 'sos');
        foreach (Database::all('SELECT om.user_id FROM operator_members om JOIN vehicles v ON v.operator_id=om.operator_id JOIN users x ON x.id=om.user_id AND x.role=\'operator\' WHERE v.id=?', [$trip['vehicle_id']]) as $o) {
            Notifier::push((int) $o['user_id'], 'SOS from driver', "{$u['name']} ({$plate}) needs help.", 'sos');
        }
        Response::created(['id' => $id], 'SOS sent. Help is being notified.');
    }

    public function history(Request $r, array $p): void
    {
        $u = Auth::requireRole('driver');
        [$page, $per, $off] = $this->paging($r);
        $rows = Database::all(
            "SELECT t.id,t.started_at,t.ended_at,t.distance_km,t.status,TIMESTAMPDIFF(MINUTE,t.started_at,COALESCE(t.ended_at,NOW())) minutes,
                    rt.code route_code,v.plate_no,(SELECT ROUND(AVG(stars),1) FROM ratings x WHERE x.trip_id=t.id) rating
               FROM trips t JOIN routes rt ON rt.id=t.route_id JOIN vehicles v ON v.id=t.vehicle_id
              WHERE t.driver_id=? ORDER BY t.id DESC LIMIT $per OFFSET $off", [$u['id']]);
        $monthly = Database::all(
            "SELECT DATE_FORMAT(started_at,'%Y-%m') month, COUNT(*) trips, ROUND(SUM(distance_km),1) km, SUM(TIMESTAMPDIFF(MINUTE,started_at,COALESCE(ended_at,NOW()))) minutes
               FROM trips WHERE driver_id=? GROUP BY month ORDER BY month DESC LIMIT 6", [$u['id']]);
        $ratings = Database::one('SELECT COUNT(*) n, ROUND(AVG(stars),2) avg FROM ratings WHERE driver_id=?', [$u['id']]);
        Response::ok(['trips' => $rows, 'monthly' => $monthly, 'rating' => ['count' => (int) $ratings['n'], 'average' => $ratings['avg'] !== null ? (float) $ratings['avg'] : null]]);
    }

    public function ratings(Request $r, array $p): void
    {
        $u = Auth::requireRole('driver');
        $rows = Database::all('SELECT stars,tags,comment,created_at FROM ratings WHERE driver_id=? ORDER BY id DESC LIMIT 50', [$u['id']]);
        foreach ($rows as &$x) $x['tags'] = json_decode($x['tags'] ?? '[]', true) ?: [];
        Response::ok($rows);
    }
}
