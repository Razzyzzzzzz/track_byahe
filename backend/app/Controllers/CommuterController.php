<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Auth, Database, HttpException, RateLimiter, Request, Response};
use App\Models\Trip;
use App\Services\{Notifier, RouteFinder, UploadService};

final class CommuterController extends Controller
{
    /* ---------- Favorites ---------- */
    public function favorites(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        Response::ok(Database::all(
            'SELECT f.id,f.route_id,f.stop_id,f.alert_minutes, rt.code route_code, rt.name route_name, rt.color route_color,
                    s.name stop_name, s.lat stop_lat, s.lng stop_lng
               FROM favorites f LEFT JOIN routes rt ON rt.id=f.route_id LEFT JOIN stops s ON s.id=f.stop_id
              WHERE f.user_id=? ORDER BY f.id DESC', [$u['id']]));
    }
    public function addFavorite(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        $d = $this->validate($r, ['route_id' => 'nullable|int', 'stop_id' => 'nullable|int', 'alert_minutes' => 'nullable|int|between:1,60']);
        if (empty($d['route_id']) && empty($d['stop_id'])) throw new HttpException('Choose a route or a stop.', 422);
        if (!empty($d['stop_id'])) {
            $s = Database::one('SELECT route_id FROM stops WHERE id=?', [$d['stop_id']]);
            if (!$s) throw new HttpException('Stop not found.', 404);
            $d['route_id'] = $d['route_id'] ?? (int) $s['route_id'];
        }
        // UNIQUE(user,route,stop) can't dedupe NULLs in MySQL, so check manually
        $ex = Database::one('SELECT id FROM favorites WHERE user_id=? AND route_id <=> ? AND stop_id <=> ?', [$u['id'], $d['route_id'] ?? null, $d['stop_id'] ?? null]);
        if ($ex) {
            Database::exec('UPDATE favorites SET alert_minutes=? WHERE id=?', [$d['alert_minutes'] ?? null, $ex['id']]);
            Response::ok(['id' => (int) $ex['id']], 'Favorite updated.');
        }
        $id = Database::insert('INSERT INTO favorites (user_id,route_id,stop_id,alert_minutes) VALUES (?,?,?,?)',
            [$u['id'], $d['route_id'] ?? null, $d['stop_id'] ?? null, $d['alert_minutes'] ?? null]);
        Response::created(['id' => $id], 'Saved to favorites.');
    }
    public function deleteFavorite(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        $n = Database::exec('DELETE FROM favorites WHERE id=? AND user_id=?', [$p['id'], $u['id']]);
        if (!$n) throw new HttpException('Favorite not found.', 404);
        Response::ok(null, 'Removed.');
    }

    /* ---------- Route finder ---------- */
    public function routeFinder(Request $r, array $p): void
    {
        $d = $this->validate($r, [
            'from_lat' => 'required|numeric|between:-90,90', 'from_lng' => 'required|numeric|between:-180,180',
            'to_lat' => 'required|numeric|between:-90,90', 'to_lng' => 'required|numeric|between:-180,180',
            'discount' => 'nullable|bool', 'from_label' => 'nullable|string|max:150', 'to_label' => 'nullable|string|max:150',
        ]);
        $res = RouteFinder::find($d['from_lat'], $d['from_lng'], $d['to_lat'], $d['to_lng'], (bool) ($d['discount'] ?? false));
        if (($u = Auth::user())) {
            Database::exec('INSERT INTO search_history (user_id,from_label,to_label,from_lat,from_lng,to_lat,to_lng) VALUES (?,?,?,?,?,?,?)',
                [$u['id'], $d['from_label'] ?? null, $d['to_label'] ?? null, $d['from_lat'], $d['from_lng'], $d['to_lat'], $d['to_lng']]);
        }
        Response::ok(['routes' => $res, 'covered' => count($res) > 0],
            $res ? '' : 'No route covers this trip yet. Try a different origin or destination.');
    }
    public function searchHistory(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        Response::ok(Database::all('SELECT id,from_label,to_label,from_lat,from_lng,to_lat,to_lng,created_at FROM search_history WHERE user_id=? ORDER BY id DESC LIMIT 15', [$u['id']]));
    }

    /* ---------- Ratings ---------- */
    public function rate(Request $r, array $p): void
    {
        $u = Auth::requireRole('commuter');
        $d = $this->validate($r, ['trip_id' => 'required|int', 'stars' => 'required|int|between:1,5', 'tags' => 'nullable|array', 'comment' => 'nullable|string|max:500']);
        $trip = Trip::find($d['trip_id']);
        if (!$trip) throw new HttpException('Trip not found.', 404);
        if ($trip['status'] !== 'completed') throw new HttpException('You can rate a trip after it has ended.', 422);
        if (Database::val('SELECT 1 FROM ratings WHERE trip_id=? AND commuter_id=?', [$d['trip_id'], $u['id']])) throw new HttpException('You already rated this trip.', 409);
        $allowed = ['Safe driving', 'Correct fare', 'Clean', 'Friendly', 'On time'];
        $tags = array_values(array_intersect($d['tags'] ?? [], $allowed));
        $id = Database::insert('INSERT INTO ratings (trip_id,commuter_id,driver_id,stars,tags,comment) VALUES (?,?,?,?,?,?)',
            [$d['trip_id'], $u['id'], $trip['driver_id'], $d['stars'], json_encode($tags), $d['comment'] ?? null]);
        Notifier::push((int) $trip['driver_id'], 'New rating', "A passenger gave you {$d['stars']} star(s).", 'rating');
        Response::created(['id' => $id], 'Thanks for your feedback.');
    }
    /** Recently completed trips a commuter can rate (public list, newest first). */
    public function recentTrips(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        Response::ok(Database::all(
            "SELECT t.id,t.ended_at,v.plate_no,v.type,rt.code route_code,rt.color route_color,u.name driver_name,
                    (SELECT 1 FROM ratings x WHERE x.trip_id=t.id AND x.commuter_id=?) rated
               FROM trips t JOIN vehicles v ON v.id=t.vehicle_id JOIN routes rt ON rt.id=t.route_id JOIN users u ON u.id=t.driver_id
              WHERE t.status='completed' AND t.ended_at >= NOW() - INTERVAL 1 DAY ORDER BY t.ended_at DESC LIMIT 20", [$u['id']]));
    }

    /* ---------- Reports ---------- */
    public function report(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        RateLimiter::guard('report:' . $u['id'], 5, 3600);
        $d = $this->validate($r, ['type' => 'required|in:overcharging,reckless,harassment,lost_item,other', 'description' => 'required|string|min:10|max:2000', 'trip_id' => 'nullable|int']);
        if (!empty($d['trip_id']) && !Trip::find($d['trip_id'])) throw new HttpException('Trip not found.', 404);
        $photo = UploadService::storeImage($r->files['photo'] ?? null);
        $id = Database::insert('INSERT INTO reports (trip_id,reporter_id,type,description,photo) VALUES (?,?,?,?,?)',
            [$d['trip_id'] ?? null, $u['id'], $d['type'], $d['description'], $photo]);
        Notifier::toAdmins('New report', ucfirst(str_replace('_', ' ', $d['type'])) . ' report #' . $id, 'report');
        Response::created(['id' => $id], 'Report sent. An admin will review it.');
    }
    public function myReports(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        Response::ok(Database::all('SELECT id,type,description,status,admin_note,created_at FROM reports WHERE reporter_id=? ORDER BY id DESC LIMIT 50', [$u['id']]));
    }

    /* ---------- Lost & found ---------- */
    public function lostCreate(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        RateLimiter::guard('lost:' . $u['id'], 5, 3600);
        $d = $this->validate($r, ['trip_id' => 'required|int', 'description' => 'required|string|min:5|max:500']);
        $trip = Trip::find($d['trip_id']);
        if (!$trip) throw new HttpException('Trip not found.', 404);
        $id = Database::insert('INSERT INTO lost_items (trip_id,reporter_id,description) VALUES (?,?,?)', [$d['trip_id'], $u['id'], $d['description']]);
        Notifier::push((int) $trip['driver_id'], 'Lost item reported', $d['description'], 'lost_item');
        Notifier::toAdmins('Lost item reported', "Trip #{$d['trip_id']}: {$d['description']}", 'lost_item');
        Response::created(['id' => $id], 'Lost item reported. The driver and admin were notified.');
    }
    public function lostList(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        $base = 'SELECT l.id,l.trip_id,l.description,l.status,l.response,l.created_at,v.plate_no FROM lost_items l JOIN trips t ON t.id=l.trip_id JOIN vehicles v ON v.id=t.vehicle_id';
        $rows = match ($u['role']) {
            'admin' => Database::all("$base ORDER BY l.id DESC LIMIT 100"),
            'driver' => Database::all("$base WHERE t.driver_id=? ORDER BY l.id DESC LIMIT 100", [$u['id']]),
            default => Database::all("$base WHERE l.reporter_id=? ORDER BY l.id DESC LIMIT 100", [$u['id']]),
        };
        Response::ok($rows);
    }
    public function lostRespond(Request $r, array $p): void
    {
        $u = Auth::requireRole('driver', 'admin');
        $d = $this->validate($r, ['status' => 'required|in:open,found,closed', 'response' => 'nullable|string|max:500']);
        $row = Database::one('SELECT l.*, t.driver_id FROM lost_items l JOIN trips t ON t.id=l.trip_id WHERE l.id=?', [$p['id']]);
        if (!$row) throw new HttpException('Not found.', 404);
        if ($u['role'] === 'driver' && (int) $row['driver_id'] !== (int) $u['id']) throw new HttpException('Not your trip.', 403);
        Database::exec('UPDATE lost_items SET status=?, response=? WHERE id=?', [$d['status'], $d['response'] ?? null, $p['id']]);
        Notifier::push((int) $row['reporter_id'], 'Lost item update', $d['response'] ?: "Status: {$d['status']}", 'lost_item');
        Response::ok(null, 'Updated.');
    }

    /* ---------- Share my ride ---------- */
    public function shareRide(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        RateLimiter::guard('share:' . $u['id'], 10, 3600);
        $d = $this->validate($r, ['trip_id' => 'required|int']);
        $trip = Trip::find($d['trip_id']);
        if (!$trip || $trip['status'] !== 'active') throw new HttpException('That vehicle is not on an active trip.', 422);
        $cfg = require BASE_PATH . '/config/app.php';
        $token = bin2hex(random_bytes(16));
        $exp = date('Y-m-d H:i:s', time() + $cfg['share_ttl_seconds']);
        Database::insert('INSERT INTO shared_rides (token,user_id,trip_id,expires_at) VALUES (?,?,?,?)', [$token, $u['id'], $d['trip_id'], $exp]);
        Response::created(['token' => $token, 'path' => '/share/' . $token, 'expires_at' => $exp], 'Link ready. It expires in 2 hours.');
    }

    /* ---------- Notifications ---------- */
    public function notifications(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        Notifier::checkArrivalAlerts((int) $u['id']);
        $rows = Database::all('SELECT id,title,body,type,is_read,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 50', [$u['id']]);
        $unread = (int) Database::val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0', [$u['id']]);
        Response::ok(['items' => $rows, 'unread' => $unread]);
    }
    public function readNotifications(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        Database::exec('UPDATE notifications SET is_read=1 WHERE user_id=?', [$u['id']]);
        Response::ok(null, 'All caught up.');
    }
}
