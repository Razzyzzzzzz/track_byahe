<?php
declare(strict_types=1);
/**
 * Deletes location_history older than settings.history_retention_days (default 30) and expired share links.
 * Cron (daily 03:00):   0 3 * * * php /path/to/backend/scripts/cleanup_history.php
 * Windows Task Scheduler: php.exe C:\xampp\htdocs\biyahetrack-backend\scripts\cleanup_history.php
 */
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(function (string $c): void {
    if (str_starts_with($c, 'App\\')) { $f = BASE_PATH . '/app/' . str_replace('\\', '/', substr($c, 4)) . '.php'; if (is_file($f)) require $f; }
});
use App\Core\{Database, Env};
Env::load(BASE_PATH . '/.env');
date_default_timezone_set('Asia/Manila');

$days = (int) (Database::val("SELECT `value` FROM settings WHERE `key`='history_retention_days'") ?? 30);
$total = 0;
do { // delete in chunks to avoid long table locks
    $n = Database::exec('DELETE FROM location_history WHERE recorded_at < NOW() - INTERVAL ? DAY LIMIT 5000', [$days]);
    $total += $n;
} while ($n === 5000);
$shares = Database::exec('DELETE FROM shared_rides WHERE expires_at < NOW() - INTERVAL 1 DAY');
Database::exec("DELETE FROM live_locations WHERE trip_id IN (SELECT id FROM trips WHERE status<>'active')");
// close trips that have been 'active' with no signal for 6 hours
$stale = Database::exec("UPDATE trips t LEFT JOIN live_locations ll ON ll.trip_id=t.id SET t.status='cancelled', t.ended_at=NOW()
                          WHERE t.status='active' AND COALESCE(ll.updated_at, t.started_at) < NOW() - INTERVAL 6 HOUR");
echo date('c') . " cleanup: {$total} history rows, {$shares} share links, {$stale} stale trips\n";
