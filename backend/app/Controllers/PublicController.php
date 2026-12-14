<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Database, HttpException, Request, Response};
use App\Models\Route;
use App\Services\{EtaService, LiveService, Settings};

final class PublicController extends Controller
{
    public function config(Request $r, array $p): void
    {
        Response::ok([
            'location_interval_sec' => (int) Settings::num('location_interval_sec', 4),
            'offline_threshold_sec' => (int) Settings::num('offline_threshold_sec', 60),
            'discount_percent' => Settings::num('discount_percent', 20),
            'base_km' => Settings::num('base_km', 4),
        ]);
    }

    public function routes(Request $r, array $p): void
    {
        $rows = Database::all(
            'SELECT r.id,r.name,r.code,r.origin_name,r.destination_name,r.color,r.base_fare,r.per_km_fare,r.is_active,
                    (SELECT COUNT(*) FROM stops s WHERE s.route_id=r.id) stop_count
               FROM routes r WHERE r.is_active=1 ORDER BY r.code'
        );
        foreach ($rows as &$x) {
            $x['length_km'] = round(Route::geometry((int) $x['id'])['length'], 2);
            $x['active_vehicles'] = count(EtaService::liveOnRoute((int) $x['id']));
        }
        Response::ok($rows);
    }

    public function route(Request $r, array $p): void
    {
        $route = Route::find((int) $p['id']);
        if (!$route || !$route['is_active']) throw new HttpException('Route not found.', 404);
        Response::ok(Route::withDetails($route));
    }

    public function routeStops(Request $r, array $p): void
    {
        if (!Route::find((int) $p['id'])) throw new HttpException('Route not found.', 404);
        Response::ok(Route::stops((int) $p['id']));
    }

    public function stops(Request $r, array $p): void
    {
        $q = trim((string) $r->input('q', ''));
        $sql = 'SELECT s.id,s.route_id,s.name,s.landmark,s.lat,s.lng,s.stop_order,rt.code route_code,rt.color route_color
                  FROM stops s JOIN routes rt ON rt.id=s.route_id AND rt.is_active=1';
        $args = [];
        if ($q !== '') { $sql .= ' WHERE s.name LIKE ? OR s.landmark LIKE ?'; $like = '%' . addcslashes($q, '%_') . '%'; $args = [$like, $like]; }
        Response::ok(Database::all($sql . ' ORDER BY s.name LIMIT 60', $args));
    }

    public function stop(Request $r, array $p): void
    {
        $s = Database::one('SELECT s.*, rt.code route_code, rt.name route_name, rt.color route_color FROM stops s JOIN routes rt ON rt.id=s.route_id WHERE s.id=?', [$p['id']]);
        if (!$s) throw new HttpException('Stop not found.', 404);
        Response::ok($s);
    }

    public function arrivals(Request $r, array $p): void
    {
        if (!Database::val('SELECT 1 FROM stops WHERE id=?', [$p['id']])) throw new HttpException('Stop not found.', 404);
        Response::ok(EtaService::forStop((int) $p['id']));
    }

    public function live(Request $r, array $p): void
    {
        Response::ok(LiveService::vehicles([
            'type' => $r->input('type'), 'route_id' => $r->input('route_id'),
            'only_available' => filter_var($r->input('only_available', false), FILTER_VALIDATE_BOOLEAN),
        ]));
    }

    public function announcements(Request $r, array $p): void
    {
        $sql = 'SELECT a.id,a.title,a.body,a.route_id,a.starts_at,a.ends_at, rt.code route_code FROM announcements a
                  LEFT JOIN routes rt ON rt.id=a.route_id WHERE NOW() BETWEEN a.starts_at AND a.ends_at';
        $args = [];
        if ($r->input('route_id')) { $sql .= ' AND (a.route_id IS NULL OR a.route_id=?)'; $args[] = (int) $r->input('route_id'); }
        Response::ok(Database::all($sql . ' ORDER BY a.starts_at DESC LIMIT 10', $args));
    }

    /** Public "Share my ride" view. Exposes only vehicle position + route; nothing about the commuter. */
    public function share(Request $r, array $p): void
    {
        $token = preg_replace('/[^a-f0-9]/', '', (string) $p['token']);
        $row = Database::one('SELECT * FROM shared_rides WHERE token=?', [$token]);
        if (!$row) throw new HttpException('This share link does not exist.', 404);
        if (strtotime($row['expires_at']) < time()) throw new HttpException('This share link has expired.', 410);
        $v = LiveService::vehicles([], true);
        $mine = array_values(array_filter($v, fn ($x) => $x['trip_id'] === (int) $row['trip_id']));
        $trip = Database::one('SELECT status, route_id FROM trips WHERE id=?', [$row['trip_id']]);
        $route = $trip ? Route::withDetails(Route::find((int) $trip['route_id'])) : null;
        $veh = $mine[0] ?? null;
        if ($veh) unset($veh['driver_id']);
        Response::ok(['vehicle' => $veh, 'trip_status' => $trip['status'] ?? 'unknown', 'route' => $route, 'expires_at' => $row['expires_at']]);
    }
}
