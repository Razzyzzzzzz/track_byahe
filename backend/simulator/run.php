<?php
declare(strict_types=1);
/**
 * BiyaheTrack fake-vehicle simulator.
 *   php simulator/run.php                 # run forever (Ctrl+C to stop)
 *   php simulator/run.php --mult=3        # 3x faster than real time
 *   php simulator/run.php --stop          # end all simulated trips and exit
 * Writes straight to MySQL (same tables the real driver endpoint uses), so the live map, SSE stream,
 * ETAs and arrival alerts behave exactly as with real GPS.
 */
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(function (string $c): void {
    if (str_starts_with($c, 'App\\')) { $f = BASE_PATH . '/app/' . str_replace('\\', '/', substr($c, 4)) . '.php'; if (is_file($f)) require $f; }
});

use App\Core\{Auth, Database, Env};
use App\Models\Route;
use App\Services\Geo;

Env::load(BASE_PATH . '/.env');
date_default_timezone_set('Asia/Manila');
$opts = getopt('', ['mult::', 'stop', 'help']);
$mult = max(0.5, (float) ($opts['mult'] ?? 1));

function endAll(): void
{
    Database::exec("UPDATE trips t JOIN users u ON u.id=t.driver_id SET t.status='completed', t.ended_at=NOW() WHERE t.status='active' AND (u.email LIKE 'sim%@biyahetrack.test' OR t.vehicle_id IN (SELECT id FROM vehicles))");
    Database::exec("DELETE FROM live_locations WHERE trip_id NOT IN (SELECT id FROM trips WHERE status='active')");
}
if (isset($opts['stop'])) { endAll(); echo "Simulated trips ended.\n"; exit(0); }

// ---- ensure every vehicle has a driver (create demo "sim" drivers where missing) ----
$vehicles = Database::all("SELECT * FROM vehicles WHERE status='verified' ORDER BY id");
if (!$vehicles) { fwrite(STDERR, "No verified vehicles. Import database/seed.sql first.\n"); exit(1); }
$n = 1;
foreach ($vehicles as &$v) {
    if (!$v['driver_id']) {
        $email = "sim{$n}@biyahetrack.test"; $n++;
        $u = Database::one('SELECT id FROM users WHERE email=?', [$email]);
        $uid = $u ? (int) $u['id'] : Database::insert("INSERT INTO users (name,email,password_hash,role,status) VALUES (?,?,?,'driver','active')", ["Sim Driver " . ($n - 1), $email, Auth::hash('password123')]);
        Database::exec('UPDATE vehicles SET driver_id=? WHERE id=?', [$uid, $v['id']]);
        $v['driver_id'] = $uid;
    }
}
unset($v);

endAll(); // reset any leftovers
$routes = Database::all('SELECT id FROM routes WHERE is_active=1 ORDER BY id');
if (!$routes) { fwrite(STDERR, "No active routes.\n"); exit(1); }

$geo = []; $stopAlong = [];
foreach ($routes as $r) {
    $rid = (int) $r['id'];
    $geo[$rid] = Route::geometry($rid);
    foreach (Route::stops($rid) as $s) {
        $stopAlong[$rid][] = Geo::project($geo[$rid]['pts'], $geo[$rid]['cum'], (float) $s['lat'], (float) $s['lng'])['along'];
    }
}

function newTrip(array $v, int $rid): int
{
    return Database::insert("INSERT INTO trips (vehicle_id,driver_id,route_id,status,seat_status,started_at) VALUES (?,?,?,'active','empty',NOW())", [$v['id'], $v['driver_id'], $rid]);
}

$sim = [];
foreach ($vehicles as $i => $v) {
    $rid = (int) $routes[$i % count($routes)]['id'];
    $len = $geo[$rid]['length'];
    $along = $len * fmod($i * 0.37, 0.85);                       // spread vehicles out
    $sim[] = [
        'v' => $v, 'rid' => $rid, 'trip' => newTrip($v, $rid), 'along' => $along, 'speed' => 0.0,
        'target' => mt_rand(18, 34), 'dwell' => 0.0, 'passed' => -1, 'seat' => 'empty', 'dist' => 0.0, 'tick' => 0,
        'base' => $v['type'] === 'tricycle' || $v['type'] === 'etrike' ? 0.75 : ($v['type'] === 'bus' ? 1.1 : 1.0),
    ];
}
unset($v);
register_shutdown_function(fn () => @endAll());
if (function_exists('pcntl_signal')) { pcntl_async_signals(true); pcntl_signal(SIGINT, fn () => exit(0)); pcntl_signal(SIGTERM, fn () => exit(0)); }

printf("Simulating %d vehicles on %d routes (x%.1f). Ctrl+C to stop.\n", count($sim), count($routes), $mult);
$dt = 1.0;
while (true) {
    $t0 = microtime(true);
    foreach ($sim as &$s) {
        $rid = $s['rid']; $g = $geo[$rid];
        if ($s['dwell'] > 0) { $s['dwell'] -= $dt * $mult; $s['speed'] = max(0, $s['speed'] - 12); }
        else {
            // ease towards target speed, wander a little
            $s['speed'] += max(-6, min(4, $s['target'] * $s['base'] - $s['speed']));
            if (mt_rand(0, 25) === 0) $s['target'] = mt_rand(16, 36);
            $s['along'] += $s['speed'] / 3600 * $dt * $mult;
            $s['dist'] += $s['speed'] / 3600 * $dt * $mult;
            foreach ($stopAlong[$rid] as $k => $sa) {
                if ($k > $s['passed'] && $s['along'] >= $sa) {
                    $s['passed'] = $k;
                    if (mt_rand(0, 99) < 70) {
                        $s['dwell'] = mt_rand(6, 14);
                        $load = $k / max(1, count($stopAlong[$rid]) - 1);
                        $roll = mt_rand(0, 99) / 100;
                        $s['seat'] = $roll < 0.25 + 0.45 * $load ? ($roll < 0.18 * $load + 0.1 ? 'full' : 'few') : 'empty';
                        Database::exec('UPDATE trips SET seat_status=? WHERE id=?', [$s['seat'], $s['trip']]);
                    }
                }
            }
        }
        if ($s['along'] >= $g['length'] - 0.01) {   // reached the end: close trip, start a new one from the beginning
            Database::exec("UPDATE trips SET status='completed', ended_at=NOW(), distance_km=distance_km+? WHERE id=?", [round($s['dist'], 3), $s['trip']]);
            Database::exec('DELETE FROM live_locations WHERE trip_id=?', [$s['trip']]);
            $s['trip'] = newTrip($s['v'], $rid); $s['along'] = 0.0; $s['passed'] = -1; $s['dist'] = 0.0; $s['seat'] = 'empty'; $s['dwell'] = 8;
            continue;
        }
        [$lat, $lng, $idx] = Geo::pointAt($g['pts'], $g['cum'], $s['along']);
        [$aLat, $aLng] = Geo::pointAt($g['pts'], $g['cum'], $s['along'] + 0.03);
        $heading = Geo::bearing($lat, $lng, $aLat, $aLng);
        $jit = 0.000008;
        $lat += (mt_rand(-100, 100) / 100) * $jit; $lng += (mt_rand(-100, 100) / 100) * $jit;
        $now = date('Y-m-d H:i:s');
        Database::exec('INSERT INTO live_locations (trip_id,lat,lng,speed,heading,accuracy,updated_at) VALUES (?,?,?,?,?,?,?)
                        ON DUPLICATE KEY UPDATE lat=VALUES(lat),lng=VALUES(lng),speed=VALUES(speed),heading=VALUES(heading),accuracy=VALUES(accuracy),updated_at=VALUES(updated_at)',
            [$s['trip'], $lat, $lng, round($s['speed'], 1), round($heading, 1), mt_rand(5, 15), $now]);
        if (++$s['tick'] % 3 === 0) {
            Database::exec('INSERT INTO location_history (trip_id,lat,lng,speed,heading,recorded_at) VALUES (?,?,?,?,?,?)', [$s['trip'], $lat, $lng, round($s['speed'], 1), round($heading, 1), $now]);
            Database::exec('UPDATE trips SET distance_km = distance_km + ? WHERE id=?', [round($s['dist'], 3), $s['trip']]);
            $s['dist'] = 0.0;
        }
    }
    unset($s);
    $spent = microtime(true) - $t0;
    usleep((int) max(0, ($dt - $spent) * 1_000_000));
}
