<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

final class Settings
{
    private static ?array $cache = null;
    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Database::all('SELECT `key`,`value` FROM settings') as $r) self::$cache[$r['key']] = $r['value'];
        }
        return self::$cache;
    }
    public static function get(string $key, string|float|int|null $default = null): string|float|int|null { return self::all()[$key] ?? $default; }
    public static function num(string $key, float $default = 0.0): float { return (float) (self::all()[$key] ?? $default); }
    public static function set(string $key, string $value): void
    {
        Database::exec('INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)', [$key, $value]);
        self::$cache = null;
    }
}
