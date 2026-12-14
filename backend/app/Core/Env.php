<?php
declare(strict_types=1);
namespace App\Core;

final class Env
{
    private static array $vars = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) return;
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
            [$k, $v] = explode('=', $line, 2);
            $v = trim($v);
            // strip trailing inline comment (  # ...) when value is unquoted
            if ($v !== '' && $v[0] !== '"' && $v[0] !== "'") $v = trim(preg_replace('/\s+#.*$/', '', $v));
            self::$vars[trim($k)] = trim($v, "\"'");
        }
    }
    public static function get(string $key, ?string $default = null): ?string
    {
        return self::$vars[$key] ?? ($_ENV[$key] ?? (getenv($key) !== false ? getenv($key) : $default));
    }
    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        return $v === null ? $default : in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
    }
    public static function set(string $key, string $value): void { self::$vars[$key] = $value; }
}
