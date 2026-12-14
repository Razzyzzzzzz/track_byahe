<?php
declare(strict_types=1);
namespace App\Models;

use App\Core\Database;
use App\Services\Geo;

final class Route
{
    private static array $geo = [];

    public static function find(int $id): ?array { return Database::one('SELECT * FROM routes WHERE id=?', [$id]); }

    /** @return array{pts:array,cum:array,length:float} */
    public static function geometry(int $routeId): array
    {
        if (isset(self::$geo[$routeId])) return self::$geo[$routeId];
        $rows = Database::all('SELECT lat,lng FROM route_points WHERE route_id=? ORDER BY seq', [$routeId]);
        $pts = array_map(fn ($r) => [(float) $r['lat'], (float) $r['lng']], $rows);
        $cum = count($pts) > 1 ? Geo::cumulative($pts) : [0.0];
        return self::$geo[$routeId] = ['pts' => $pts, 'cum' => $cum, 'length' => end($cum) ?: 0.0];
    }
    public static function stops(int $routeId): array
    {
        return Database::all('SELECT id,route_id,name,landmark,lat,lng,stop_order FROM stops WHERE route_id=? ORDER BY stop_order', [$routeId]);
    }
    public static function withDetails(array $route): array
    {
        $g = self::geometry((int) $route['id']);
        $route['points'] = $g['pts'];
        $route['length_km'] = round($g['length'], 2);
        $route['stops'] = self::stops((int) $route['id']);
        return $route;
    }
}
