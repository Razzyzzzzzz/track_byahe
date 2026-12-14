<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Auth, Database, HttpException, Request, Response};
use App\Models\Route;
use App\Services\{Audit, LiveService, Notifier, Pdf, Settings};

final class AdminController extends Controller
{
    /* ===================== Dashboard / monitoring ===================== */
    public function dashboard(Request $r, array $p): void
    {
        $thr = (int) Settings::num('offline_threshold_sec', 60);
        $c = Database::one(
            "SELECT
              (SELECT COUNT(*) FROM live_locations ll JOIN trips t ON t.id=ll.trip_id AND t.status='active' WHERE ll.updated_at >= NOW() - INTERVAL $thr SECOND) active_vehicles,
              (SELECT COUNT(DISTINCT driver_id) FROM trips WHERE status='active') active_drivers,
              (SELECT COUNT(*) FROM trips WHERE DATE(started_at)=CURDATE()) trips_today,
              (SELECT COUNT(*) FROM users WHERE role='commuter') total_commuters,
              (SELECT ROUND(AVG(stars),2) FROM ratings) avg_rating,
              (SELECT COUNT(*) FROM reports WHERE status<>'resolved') open_reports,
              (SELECT COUNT(*) FROM users WHERE role='driver' AND status='pending') pending_drivers,
              (SELECT COUNT(*) FROM sos_alerts WHERE status='open') open_sos");
        $perDay = Database::all("SELECT DATE(started_at) d, COUNT(*) n FROM trips WHERE started_at >= CURDATE() - INTERVAL 6 DAY GROUP BY d ORDER BY d");
        $byRoute = Database::all("SELECT rt.code, COUNT(t.id) n FROM routes rt LEFT JOIN trips t ON t.route_id=rt.id AND t.started_at >= NOW() - INTERVAL 7 DAY GROUP BY rt.id ORDER BY rt.code");
        Response::ok(['cards' => $c, 'trips_per_day' => $perDay, 'trips_by_route' => $byRoute]);
    }

    public function live(Request $r, array $p): void
    {
        $v = LiveService::vehicles(['type' => $r->input('type'), 'route_id' => $r->input('route_id')], true);
        $status = $r->input('status');
        if (in_array($status, ['moving', 'idle', 'offline'], true)) $v = array_values(array_filter($v, fn ($x) => $x['conn'] === $status));
        Response::ok($v);
    }

    /* ===================== Routes & stops ===================== */
    public function routes(Request $r, array $p): void
    {
        Response::ok(Database::all('SELECT r.*, (SELECT COUNT(*) FROM stops s WHERE s.route_id=r.id) stop_count FROM routes r ORDER BY r.code'));
    }
    public function routeShow(Request $r, array $p): void
    {
        $x = Route::find((int) $p['id']);
        if (!$x) throw new HttpException('Route not found.', 404);
        Response::ok(Route::withDetails($x));
    }
    private function routeRules(bool $create): array
    {
        $req = $create ? 'required|' : 'nullable|';
        return [
            'name' => $req . 'string|max:150', 'code' => $req . 'string|max:20', 'origin_name' => $req . 'string|max:120',
            'destination_name' => $req . 'string|max:120', 'color' => 'nullable|regex:/^#[0-9A-Fa-f]{6}$/',
            'base_fare' => 'nullable|numeric|between:0,9999', 'per_km_fare' => 'nullable|numeric|between:0,999', 'is_active' => 'nullable|bool',
            'points' => 'nullable|array', 'stops' => 'nullable|array',
        ];
    }
    private function savePointsStops(int $routeId, ?array $points, ?array $stops): void
    {
        if ($points !== null) {
            Database::exec('DELETE FROM route_points WHERE route_id=?', [$routeId]);
            $seq = 1;
            foreach ($points as $pt) {
                $lat = (float) ($pt['lat'] ?? 999); $lng = (float) ($pt['lng'] ?? 999);
                if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) throw new HttpException('A route point has invalid coordinates.', 422);
                Database::exec('INSERT INTO route_points (route_id,seq,lat,lng) VALUES (?,?,?,?)', [$routeId, $seq++, $lat, $lng]);
            }
        }
        if ($stops !== null) {
            $keep = [];
            $order = 1;
            foreach ($stops as $s) {
                $name = trim((string) ($s['name'] ?? ''));
                $lat = (float) ($s['lat'] ?? 999); $lng = (float) ($s['lng'] ?? 999);
                if ($name === '' || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) throw new HttpException('Every stop needs a name and valid coordinates.', 422);
                $lm = isset($s['landmark']) ? mb_substr((string) $s['landmark'], 0, 190) : null;
                if (!empty($s['id']) && Database::val('SELECT 1 FROM stops WHERE id=? AND route_id=?', [$s['id'], $routeId])) {
                    Database::exec('UPDATE stops SET name=?,landmark=?,lat=?,lng=?,stop_order=? WHERE id=?', [mb_substr($name, 0, 150), $lm, $lat, $lng, $order, $s['id']]);
                    $keep[] = (int) $s['id'];
                } else {
                    $keep[] = Database::insert('INSERT INTO stops (route_id,name,landmark,lat,lng,stop_order) VALUES (?,?,?,?,?,?)', [$routeId, mb_substr($name, 0, 150), $lm, $lat, $lng, $order]);
                }
                $order++;
            }
            if ($keep) {
                $in = implode(',', array_fill(0, count($keep), '?'));
                Database::exec("DELETE FROM stops WHERE route_id=? AND id NOT IN ($in)", array_merge([$routeId], $keep));
            } else {
                Database::exec('DELETE FROM stops WHERE route_id=?', [$routeId]);
            }
        }
    }
    public function routeCreate(Request $r, array $p): void
    {
        $d = $this->validate($r, $this->routeRules(true));
        if (Database::val('SELECT 1 FROM routes WHERE code=?', [$d['code']])) throw new HttpException('Route code already exists.', 422, ['code' => ['Already used.']]);
        $id = Database::transaction(function () use ($d) {
            $id = Database::insert('INSERT INTO routes (name,code,origin_name,destination_name,color,base_fare,per_km_fare,is_active) VALUES (?,?,?,?,?,?,?,?)', [
                $d['name'], strtoupper($d['code']), $d['origin_name'], $d['destination_name'], $d['color'] ?? '#F2B705',
                $d['base_fare'] ?? Settings::num('default_base_fare', 13), $d['per_km_fare'] ?? Settings::num('default_per_km_fare', 1.8), (int) ($d['is_active'] ?? true)]);
            $this->savePointsStops($id, $d['points'] ?? [], $d['stops'] ?? []);
            return $id;
        });
        Audit::log('create', 'route', $id);
        Response::created(Route::withDetails(Route::find($id)), 'Route created.');
    }
    public function routeUpdate(Request $r, array $p): void
    {
        $id = (int) $p['id'];
        if (!Route::find($id)) throw new HttpException('Route not found.', 404);
        $d = $this->validate($r, $this->routeRules(false));
        Database::transaction(function () use ($id, $d, $r) {
            $sets = []; $args = [];
            foreach (['name', 'code', 'origin_name', 'destination_name', 'color', 'base_fare', 'per_km_fare'] as $f) {
                if (array_key_exists($f, $d) && $d[$f] !== null) { $sets[] = "$f=?"; $args[] = $f === 'code' ? strtoupper($d[$f]) : $d[$f]; }
            }
            if (array_key_exists('is_active', $d) && $d['is_active'] !== null) { $sets[] = 'is_active=?'; $args[] = (int) $d['is_active']; }
            if ($sets) { $args[] = $id; Database::exec('UPDATE routes SET ' . implode(',', $sets) . ' WHERE id=?', $args); }
            $this->savePointsStops($id, array_key_exists('points', $r->body) ? ($d['points'] ?? []) : null, array_key_exists('stops', $r->body) ? ($d['stops'] ?? []) : null);
        });
        Audit::log('update', 'route', $id);
        Response::ok(Route::withDetails(Route::find($id)), 'Route saved.');
    }
    public function routeDelete(Request $r, array $p): void
    {
        $id = (int) $p['id'];
        if (Database::val("SELECT 1 FROM trips WHERE route_id=? LIMIT 1", [$id])) {
            Database::exec('UPDATE routes SET is_active=0 WHERE id=?', [$id]);
            Audit::log('deactivate', 'route', $id);
            Response::ok(null, 'Route has trip history, so it was deactivated instead of deleted.');
        }
        Database::exec('DELETE FROM routes WHERE id=?', [$id]);
        Audit::log('delete', 'route', $id);
        Response::ok(null, 'Route deleted.');
    }
    public function stopCreate(Request $r, array $p): void
    {
        $d = $this->validate($r, ['route_id' => 'required|int', 'name' => 'required|string|max:150', 'landmark' => 'nullable|string|max:190', 'lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180']);
        if (!Route::find($d['route_id'])) throw new HttpException('Route not found.', 404);
        $order = (int) Database::val('SELECT COALESCE(MAX(stop_order),0)+1 FROM stops WHERE route_id=?', [$d['route_id']]);
        $id = Database::insert('INSERT INTO stops (route_id,name,landmark,lat,lng,stop_order) VALUES (?,?,?,?,?,?)', [$d['route_id'], $d['name'], $d['landmark'] ?? null, $d['lat'], $d['lng'], $order]);
        Audit::log('create', 'stop', $id);
        Response::created(['id' => $id]);
    }
    public function stopUpdate(Request $r, array $p): void
    {
        $d = $this->validate($r, ['name' => 'nullable|string|max:150', 'landmark' => 'nullable|string|max:190', 'lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180', 'stop_order' => 'nullable|int|min:1']);
        $sets = []; $args = [];
        foreach ($d as $k => $v) if ($v !== null) { $sets[] = "$k=?"; $args[] = $v; }
        if ($sets) { $args[] = $p['id']; Database::exec('UPDATE stops SET ' . implode(',', $sets) . ' WHERE id=?', $args); }
        Audit::log('update', 'stop', (int) $p['id']);
        Response::ok(null, 'Stop saved.');
    }
    public function stopDelete(Request $r, array $p): void
    {
        Database::exec('DELETE FROM stops WHERE id=?', [$p['id']]);
        Audit::log('delete', 'stop', (int) $p['id']);
        Response::ok(null, 'Stop deleted.');
    }

    /* ===================== Vehicles ===================== */
    public function vehicles(Request $r, array $p): void
    {
        Response::ok(Database::all(
            'SELECT v.*, u.name driver_name, o.name operator_name FROM vehicles v LEFT JOIN users u ON u.id=v.driver_id LEFT JOIN operators o ON o.id=v.operator_id ORDER BY v.id DESC LIMIT 300'));
    }
    private function vehicleRules(bool $create): array
    {
        $req = $create ? 'required|' : 'nullable|';
        return ['plate_no' => $req . 'string|max:20', 'type' => $req . 'in:jeep,tricycle,bus,van,etrike', 'capacity' => 'nullable|int|between:1,80', 'color' => 'nullable|string|max:30',
                'driver_id' => 'nullable|int', 'operator_id' => 'nullable|int', 'status' => 'nullable|in:pending,verified,suspended'];
    }
    public function vehicleCreate(Request $r, array $p): void
    {
        $d = $this->validate($r, $this->vehicleRules(true));
        $plate = strtoupper($d['plate_no']);
        if (Database::val('SELECT 1 FROM vehicles WHERE plate_no=?', [$plate])) throw new HttpException('Plate number already exists.', 422, ['plate_no' => ['Already registered.']]);
        $id = Database::insert('INSERT INTO vehicles (driver_id,operator_id,plate_no,type,capacity,color,status) VALUES (?,?,?,?,?,?,?)',
            [$d['driver_id'] ?? null, $d['operator_id'] ?? null, $plate, $d['type'], $d['capacity'] ?? 16, $d['color'] ?? null, $d['status'] ?? 'verified']);
        Audit::log('create', 'vehicle', $id);
        Response::created(['id' => $id], 'Vehicle added.');
    }
    public function vehicleUpdate(Request $r, array $p): void
    {
        $d = $this->validate($r, $this->vehicleRules(false));
        $sets = []; $args = [];
        foreach ($d as $k => $v) if ($v !== null) { $sets[] = "$k=?"; $args[] = $k === 'plate_no' ? strtoupper($v) : $v; }
        if ($sets) { $args[] = $p['id']; Database::exec('UPDATE vehicles SET ' . implode(',', $sets) . ' WHERE id=?', $args); }
        Audit::log('update', 'vehicle', (int) $p['id']);
        Response::ok(null, 'Vehicle saved.');
    }
    public function vehicleDelete(Request $r, array $p): void
    {
        if (Database::val('SELECT 1 FROM trips WHERE vehicle_id=? LIMIT 1', [$p['id']])) {
            Database::exec("UPDATE vehicles SET status='suspended' WHERE id=?", [$p['id']]);
            Response::ok(null, 'Vehicle has trip history, so it was suspended instead of deleted.');
        }
        Database::exec('DELETE FROM vehicles WHERE id=?', [$p['id']]);
        Audit::log('delete', 'vehicle', (int) $p['id']);
        Response::ok(null, 'Vehicle deleted.');
    }

    /* ===================== Drivers & users ===================== */
    public function drivers(Request $r, array $p): void
    {
        $status = $r->input('status');
        $sql = "SELECT u.id,u.name,u.email,u.phone,u.status,u.created_at,
                       (SELECT GROUP_CONCAT(plate_no SEPARATOR ', ') FROM vehicles v WHERE v.driver_id=u.id) plates,
                       (SELECT ROUND(AVG(stars),1) FROM ratings x WHERE x.driver_id=u.id) rating
                  FROM users u WHERE u.role='driver'";
        $args = [];
        if (in_array($status, ['pending', 'active', 'suspended'], true)) { $sql .= ' AND u.status=?'; $args[] = $status; }
        Response::ok(Database::all($sql . ' ORDER BY FIELD(u.status,\'pending\',\'active\',\'suspended\'), u.id DESC LIMIT 300', $args));
    }
    public function driverApprove(Request $r, array $p): void
    {
        $u = Database::one("SELECT id,name FROM users WHERE id=? AND role='driver'", [$p['id']]);
        if (!$u) throw new HttpException('Driver not found.', 404);
        Database::transaction(function () use ($u) {
            Database::exec("UPDATE users SET status='active' WHERE id=?", [$u['id']]);
            Database::exec("UPDATE vehicles SET status='verified' WHERE driver_id=? AND status='pending'", [$u['id']]);
        });
        Notifier::push((int) $u['id'], 'Application approved', 'You can now start trips from the Driver tab.', 'approval');
        Audit::log('approve', 'driver', (int) $u['id']);
        Response::ok(null, 'Driver approved and vehicle verified.');
    }
    public function driverReject(Request $r, array $p): void
    {
        $u = Database::one("SELECT id FROM users WHERE id=? AND role='driver'", [$p['id']]);
        if (!$u) throw new HttpException('Driver not found.', 404);
        Database::exec("UPDATE users SET status='suspended' WHERE id=?", [$u['id']]);
        Database::exec("UPDATE vehicles SET status='suspended' WHERE driver_id=? AND status='pending'", [$u['id']]);
        Audit::log('reject', 'driver', (int) $u['id']);
        Response::ok(null, 'Application rejected.');
    }
    public function users(Request $r, array $p): void
    {
        [$page, $per, $off] = $this->paging($r, 25);
        $where = ['1=1']; $args = [];
        if ($r->input('role')) { $where[] = 'role=?'; $args[] = $r->input('role'); }
        if ($r->input('q')) { $where[] = '(name LIKE ? OR email LIKE ?)'; $like = '%' . addcslashes((string) $r->input('q'), '%_') . '%'; array_push($args, $like, $like); }
        $w = implode(' AND ', $where);
        $total = (int) Database::val("SELECT COUNT(*) FROM users WHERE $w", $args);
        $rows = Database::all("SELECT id,name,email,phone,role,status,created_at FROM users WHERE $w ORDER BY id DESC LIMIT $per OFFSET $off", $args);
        Response::ok(['items' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $per]);
    }
    public function userCreate(Request $r, array $p): void
    {
        $d = $this->validate($r, ['name' => 'required|string|max:120', 'email' => 'required|email', 'password' => 'required|string|min:8', 'role' => 'required|in:commuter,driver,operator,admin', 'phone' => 'nullable|phone']);
        if (Database::val('SELECT 1 FROM users WHERE email=?', [strtolower($d['email'])])) throw new HttpException('Email already registered.', 422, ['email' => ['Already registered.']]);
        $id = Database::insert('INSERT INTO users (name,email,phone,password_hash,role,status) VALUES (?,?,?,?,?,?)', [$d['name'], strtolower($d['email']), $d['phone'] ?? null, Auth::hash($d['password']), $d['role'], 'active']);
        Audit::log('create', 'user', $id);
        Response::created(['id' => $id], 'User created.');
    }
    public function userUpdate(Request $r, array $p): void
    {
        $d = $this->validate($r, ['name' => 'nullable|string|max:120', 'phone' => 'nullable|phone', 'role' => 'nullable|in:commuter,driver,operator,admin', 'status' => 'nullable|in:pending,active,suspended']);
        if ((int) $p['id'] === Auth::id() && (($d['status'] ?? 'active') !== 'active' || (isset($d['role']) && $d['role'] !== 'admin'))) throw new HttpException('You cannot demote or suspend yourself.', 422);
        $sets = []; $args = [];
        foreach ($d as $k => $v) if ($v !== null) { $sets[] = "$k=?"; $args[] = $v; }
        if ($sets) { $args[] = $p['id']; Database::exec('UPDATE users SET ' . implode(',', $sets) . ' WHERE id=?', $args); }
        Audit::log('update', 'user', (int) $p['id']);
        Response::ok(null, 'User saved.');
    }
    public function userDelete(Request $r, array $p): void
    {
        if ((int) $p['id'] === Auth::id()) throw new HttpException('You cannot delete yourself.', 422);
        try { Database::exec('DELETE FROM users WHERE id=?', [$p['id']]); }
        catch (\PDOException) { throw new HttpException('This user has trip history. Suspend the account instead.', 409); }
        Audit::log('delete', 'user', (int) $p['id']);
        Response::ok(null, 'User deleted.');
    }
    public function operators(Request $r, array $p): void
    {
        Response::ok(Database::all('SELECT o.*, (SELECT COUNT(*) FROM vehicles v WHERE v.operator_id=o.id) vehicle_count FROM operators o ORDER BY o.name'));
    }
    public function operatorCreate(Request $r, array $p): void
    {
        $d = $this->validate($r, ['name' => 'required|string|max:150', 'type' => 'required|in:TODA,cooperative,company', 'contact' => 'nullable|string|max:120', 'address' => 'nullable|string|max:255', 'member_user_id' => 'nullable|int']);
        $id = Database::insert('INSERT INTO operators (name,type,contact,address) VALUES (?,?,?,?)', [$d['name'], $d['type'], $d['contact'] ?? null, $d['address'] ?? null]);
        if (!empty($d['member_user_id'])) Database::exec('INSERT IGNORE INTO operator_members (operator_id,user_id) VALUES (?,?)', [$id, $d['member_user_id']]);
        Audit::log('create', 'operator', $id);
        Response::created(['id' => $id]);
    }

    /* ===================== Announcements ===================== */
    public function announcements(Request $r, array $p): void
    {
        Response::ok(Database::all('SELECT a.*, rt.code route_code FROM announcements a LEFT JOIN routes rt ON rt.id=a.route_id ORDER BY a.starts_at DESC LIMIT 100'));
    }
    private function annRules(): array
    {
        return ['title' => 'required|string|max:150', 'body' => 'required|string|max:600', 'route_id' => 'nullable|int', 'starts_at' => 'required|string', 'ends_at' => 'required|string'];
    }
    private function annDates(array $d): array
    {
        $s = strtotime($d['starts_at']); $e = strtotime($d['ends_at']);
        if (!$s || !$e || $e <= $s) throw new HttpException('End date must be after the start date.', 422, ['ends_at' => ['Must be after start.']]);
        return [date('Y-m-d H:i:s', $s), date('Y-m-d H:i:s', $e)];
    }
    public function announcementCreate(Request $r, array $p): void
    {
        $d = $this->validate($r, $this->annRules()); [$s, $e] = $this->annDates($d);
        $id = Database::insert('INSERT INTO announcements (title,body,route_id,starts_at,ends_at,created_by) VALUES (?,?,?,?,?,?)', [$d['title'], $d['body'], $d['route_id'] ?? null, $s, $e, Auth::id()]);
        Audit::log('create', 'announcement', $id);
        Response::created(['id' => $id], 'Announcement published.');
    }
    public function announcementUpdate(Request $r, array $p): void
    {
        $d = $this->validate($r, $this->annRules()); [$s, $e] = $this->annDates($d);
        Database::exec('UPDATE announcements SET title=?,body=?,route_id=?,starts_at=?,ends_at=? WHERE id=?', [$d['title'], $d['body'], $d['route_id'] ?? null, $s, $e, $p['id']]);
        Audit::log('update', 'announcement', (int) $p['id']);
        Response::ok(null, 'Saved.');
    }
    public function announcementDelete(Request $r, array $p): void
    {
        Database::exec('DELETE FROM announcements WHERE id=?', [$p['id']]);
        Audit::log('delete', 'announcement', (int) $p['id']);
        Response::ok(null, 'Deleted.');
    }

    /* ===================== Reports, SOS ===================== */
    public function reports(Request $r, array $p): void
    {
        $w = ['1=1']; $a = [];
        if (in_array($r->input('status'), ['open', 'investigating', 'resolved'], true)) { $w[] = 'r.status=?'; $a[] = $r->input('status'); }
        Response::ok(Database::all('SELECT r.*, u.name reporter_name, v.plate_no FROM reports r JOIN users u ON u.id=r.reporter_id LEFT JOIN trips t ON t.id=r.trip_id LEFT JOIN vehicles v ON v.id=t.vehicle_id WHERE ' . implode(' AND ', $w) . ' ORDER BY FIELD(r.status,\'open\',\'investigating\',\'resolved\'), r.id DESC LIMIT 200', $a));
    }
    public function reportUpdate(Request $r, array $p): void
    {
        $d = $this->validate($r, ['status' => 'required|in:open,investigating,resolved', 'admin_note' => 'nullable|string|max:1000']);
        $rep = Database::one('SELECT * FROM reports WHERE id=?', [$p['id']]);
        if (!$rep) throw new HttpException('Report not found.', 404);
        Database::exec('UPDATE reports SET status=?, admin_note=? WHERE id=?', [$d['status'], $d['admin_note'] ?? $rep['admin_note'], $p['id']]);
        Notifier::push((int) $rep['reporter_id'], 'Report update', "Your report #{$rep['id']} is now {$d['status']}." . (!empty($d['admin_note']) ? " Note: {$d['admin_note']}" : ''), 'report');
        Audit::log('update', 'report', (int) $p['id']);
        Response::ok(null, 'Report updated.');
    }
    public function reportPhoto(Request $r, array $p): void
    {
        $name = basename((string) $p['name']);
        $file = BASE_PATH . '/storage/uploads/' . $name;
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name) || !is_file($file)) throw new HttpException('Not found.', 404);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($file)); header('X-Content-Type-Options: nosniff');
        readfile($file); exit;
    }
    public function sos(Request $r, array $p): void
    {
        Response::ok(Database::all('SELECT s.*, u.name driver_name, v.plate_no FROM sos_alerts s JOIN users u ON u.id=s.driver_id JOIN trips t ON t.id=s.trip_id JOIN vehicles v ON v.id=t.vehicle_id ORDER BY FIELD(s.status,\'open\',\'acknowledged\',\'resolved\'), s.id DESC LIMIT 100'));
    }
    public function sosUpdate(Request $r, array $p): void
    {
        $d = $this->validate($r, ['status' => 'required|in:open,acknowledged,resolved']);
        Database::exec('UPDATE sos_alerts SET status=? WHERE id=?', [$d['status'], $p['id']]);
        Audit::log('update', 'sos', (int) $p['id']);
        Response::ok(null, 'Updated.');
    }

    /* ===================== Analytics & replay ===================== */
    public function analytics(Request $r, array $p): void
    {
        $heat = Database::all("SELECT DAYOFWEEK(started_at) dow, HOUR(started_at) hr, COUNT(*) n FROM trips WHERE started_at >= NOW() - INTERVAL 30 DAY GROUP BY dow, hr");
        $busiest = Database::all(
            "SELECT * FROM (
               SELECT s.id, s.name, rt.code route_code,
                      (SELECT COUNT(*) FROM trips t WHERE t.route_id=s.route_id AND t.started_at >= NOW() - INTERVAL 30 DAY) trips_30d,
                      (SELECT COUNT(*) FROM favorites f WHERE f.stop_id=s.id) favorites
                 FROM stops s JOIN routes rt ON rt.id=s.route_id) x
              ORDER BY (trips_30d + favorites * 3) DESC, name LIMIT 8");
        $active = Database::all("SELECT rt.code, rt.name, COUNT(t.id) trips, ROUND(SUM(t.distance_km),1) km FROM routes rt LEFT JOIN trips t ON t.route_id=rt.id AND t.started_at >= NOW() - INTERVAL 30 DAY GROUP BY rt.id ORDER BY trips DESC");
        // average wait ≈ mean headway: minutes between consecutive trip starts on the same route (last 7 days)
        $headway = Database::all(
            "SELECT code, ROUND(AVG(gap),1) avg_wait_min FROM (
               SELECT rt.code, TIMESTAMPDIFF(MINUTE, LAG(t.started_at) OVER (PARTITION BY t.route_id ORDER BY t.started_at), t.started_at) gap
                 FROM trips t JOIN routes rt ON rt.id=t.route_id WHERE t.started_at >= NOW() - INTERVAL 7 DAY) x
              WHERE gap IS NOT NULL AND gap BETWEEN 1 AND 180 GROUP BY code");
        $board = Database::all("SELECT u.id,u.name, COUNT(r.id) reviews, ROUND(AVG(r.stars),2) avg FROM users u JOIN ratings r ON r.driver_id=u.id GROUP BY u.id HAVING reviews >= 1 ORDER BY avg DESC, reviews DESC LIMIT 10");
        Response::ok(['heatmap' => $heat, 'busiest_stops' => $busiest, 'active_routes' => $active, 'avg_wait' => $headway, 'leaderboard' => $board]);
    }
    public function trips(Request $r, array $p): void
    {
        [$page, $per, $off] = $this->paging($r, 25);
        $rows = Database::all(
            "SELECT t.id,t.status,t.started_at,t.ended_at,t.distance_km,rt.code route_code,v.plate_no,u.name driver_name
               FROM trips t JOIN routes rt ON rt.id=t.route_id JOIN vehicles v ON v.id=t.vehicle_id JOIN users u ON u.id=t.driver_id
              ORDER BY t.id DESC LIMIT $per OFFSET $off");
        Response::ok(['items' => $rows, 'total' => (int) Database::val('SELECT COUNT(*) FROM trips'), 'page' => $page, 'per_page' => $per]);
    }
    public function replay(Request $r, array $p): void
    {
        $t = Database::one('SELECT t.*, rt.code route_code, rt.color route_color, v.plate_no, v.type FROM trips t JOIN routes rt ON rt.id=t.route_id JOIN vehicles v ON v.id=t.vehicle_id WHERE t.id=?', [$p['id']]);
        if (!$t) throw new HttpException('Trip not found.', 404);
        $pts = Database::all('SELECT lat,lng,speed,heading,recorded_at FROM location_history WHERE trip_id=? ORDER BY recorded_at, id LIMIT 20000', [$p['id']]);
        foreach ($pts as &$x) { $x['lat'] = (float) $x['lat']; $x['lng'] = (float) $x['lng']; $x['speed'] = (float) $x['speed']; $x['heading'] = (float) $x['heading']; }
        Response::ok(['trip' => $t, 'points' => $pts, 'route' => Route::withDetails(Route::find((int) $t['route_id']))]);
    }

    /* ===================== Export / audit / settings ===================== */
    public function export(Request $r, array $p): void
    {
        $type = $r->input('type', 'trips'); $fmt = $r->input('format', 'csv');
        if (!in_array($type, ['trips', 'reports'], true) || !in_array($fmt, ['csv', 'pdf'], true)) throw new HttpException('Unsupported export.', 422);
        $from = $r->input('from') ? date('Y-m-d 00:00:00', strtotime((string) $r->input('from'))) : '2000-01-01 00:00:00';
        $to = $r->input('to') ? date('Y-m-d 23:59:59', strtotime((string) $r->input('to'))) : '2999-12-31 23:59:59';
        if ($type === 'trips') {
            $headers = ['ID', 'Route', 'Plate', 'Driver', 'Status', 'Started', 'Ended', 'Distance (km)'];
            $rows = array_map('array_values', Database::all("SELECT t.id, rt.code, v.plate_no, u.name, t.status, t.started_at, t.ended_at, t.distance_km FROM trips t JOIN routes rt ON rt.id=t.route_id JOIN vehicles v ON v.id=t.vehicle_id JOIN users u ON u.id=t.driver_id WHERE t.started_at BETWEEN ? AND ? ORDER BY t.id DESC LIMIT 5000", [$from, $to]));
        } else {
            $headers = ['ID', 'Type', 'Status', 'Reporter', 'Plate', 'Created', 'Description'];
            $rows = array_map('array_values', Database::all("SELECT r.id, r.type, r.status, u.name, v.plate_no, r.created_at, r.description FROM reports r JOIN users u ON u.id=r.reporter_id LEFT JOIN trips t ON t.id=r.trip_id LEFT JOIN vehicles v ON v.id=t.vehicle_id WHERE r.created_at BETWEEN ? AND ? ORDER BY r.id DESC LIMIT 5000", [$from, $to]));
        }
        Audit::log('export', $type . '.' . $fmt);
        $name = "biyahetrack-$type-" . date('Ymd-His');
        if ($fmt === 'pdf') {
            $pdf = Pdf::table('BiyaheTrack - ' . ucfirst($type) . ' report', $headers, $rows);
            header('Content-Type: application/pdf'); header("Content-Disposition: attachment; filename=\"$name.pdf\""); header('Content-Length: ' . strlen($pdf));
            echo $pdf; exit;
        }
        header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename=\"$name.csv\"");
        $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, $headers);
        foreach ($rows as $row) {
            // neutralise spreadsheet formula injection
            fputcsv($out, array_map(fn ($c) => is_string($c) && preg_match('/^[=+\-@]/', $c) ? "'" . $c : $c, $row));
        }
        fclose($out); exit;
    }
    public function audit(Request $r, array $p): void
    {
        [$page, $per, $off] = $this->paging($r, 50);
        Response::ok(Database::all("SELECT a.id,a.action,a.entity,a.entity_id,a.ip,a.created_at,u.name user_name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT $per OFFSET $off"));
    }
    public function settings(Request $r, array $p): void { Response::ok(Settings::all()); }
    public function settingsUpdate(Request $r, array $p): void
    {
        $allowed = ['location_interval_sec' => [2, 30], 'offline_threshold_sec' => [15, 600], 'default_base_fare' => [0, 999], 'default_per_km_fare' => [0, 99], 'base_km' => [0, 20],
                    'discount_percent' => [0, 100], 'avg_speed_kmh' => [5, 80], 'min_speed_kmh' => [1, 30], 'history_retention_days' => [1, 365]];
        foreach ($r->body as $k => $v) {
            if (!isset($allowed[$k])) continue;
            if (!is_numeric($v) || $v < $allowed[$k][0] || $v > $allowed[$k][1]) throw new HttpException("Invalid value for $k.", 422, [$k => ["Must be between {$allowed[$k][0]} and {$allowed[$k][1]}."]]);
            Settings::set($k, (string) $v);
        }
        Audit::log('update', 'settings');
        Response::ok(Settings::all(), 'Settings saved.');
    }
}
