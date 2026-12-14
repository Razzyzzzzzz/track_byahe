<?php
declare(strict_types=1);
namespace App\Models;

use App\Core\Database;

final class User
{
    public static function find(int $id): ?array
    {
        return Database::one('SELECT id,name,email,phone,role,status,avatar,language,created_at FROM users WHERE id=?', [$id]);
    }
    public static function byEmail(string $email): ?array { return Database::one('SELECT * FROM users WHERE email=?', [strtolower($email)]); }
    public static function admins(): array { return Database::all("SELECT id FROM users WHERE role='admin' AND status='active'"); }
}
