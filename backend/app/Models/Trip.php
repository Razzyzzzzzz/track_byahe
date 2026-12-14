<?php
declare(strict_types=1);
namespace App\Models;

use App\Core\Database;

final class Trip
{
    public static function find(int $id): ?array { return Database::one('SELECT * FROM trips WHERE id=?', [$id]); }
    public static function activeForDriver(int $driverId): ?array
    {
        return Database::one("SELECT * FROM trips WHERE driver_id=? AND status='active' LIMIT 1", [$driverId]);
    }
}
