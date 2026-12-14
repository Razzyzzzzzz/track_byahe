<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

final class Notifier
{
    public static function push(int $userId, string $title, string $body, string $type = 'info'): void
    {
        Database::exec('INSERT INTO notifications (user_id,title,body,type) VALUES (?,?,?,?)', [$userId, mb_substr($title, 0, 150), mb_substr($body, 0, 400), mb_substr($type, 0, 80)]);
    }
    public static function toAdmins(string $title, string $body, string $type = 'info'): void
    {
        foreach (Database::all("SELECT id FROM users WHERE role='admin' AND status='active'") as $a) self::push((int) $a['id'], $title, $body, $type);
    }
    /**
     * "Alert me when a vehicle is N minutes away from my stop" — evaluated lazily when the commuter polls
     * notifications (no cron needed). Deduped by type "arrival:{trip}:{stop}".
     */
    public static function checkArrivalAlerts(int $userId): void
    {
        $favs = Database::all('SELECT stop_id, alert_minutes FROM favorites WHERE user_id=? AND stop_id IS NOT NULL AND alert_minutes IS NOT NULL', [$userId]);
        foreach ($favs as $f) {
            $stop = Database::one('SELECT name FROM stops WHERE id=?', [$f['stop_id']]);
            foreach (EtaService::forStop((int) $f['stop_id'])['arrivals'] as $a) {
                if ($a['eta_seconds'] > (int) $f['alert_minutes'] * 60) continue;
                $key = "arrival:{$a['trip_id']}:{$f['stop_id']}";
                $exists = Database::val('SELECT 1 FROM notifications WHERE user_id=? AND type=? LIMIT 1', [$userId, $key]);
                if ($exists) continue;
                $min = max(1, (int) ceil($a['eta_seconds'] / 60));
                self::push($userId, 'Vehicle arriving', "{$a['plate_no']} is about {$min} min from {$stop['name']}.", $key);
            }
        }
    }
}
