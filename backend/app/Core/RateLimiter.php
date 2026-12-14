<?php
declare(strict_types=1);
namespace App\Core;

/** File-based sliding window limiter (works on XAMPP/shared hosting, no Redis needed). */
final class RateLimiter
{
    private static function file(string $key): string
    {
        $dir = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2)) . '/storage/ratelimit';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        return $dir . '/' . hash('sha256', $key) . '.json';
    }
    /** Record a hit; returns true if still within limit. */
    public static function hit(string $key, int $max, int $windowSec): bool
    {
        $f = self::file($key);
        $fh = fopen($f, 'c+');
        if (!$fh) return true;
        flock($fh, LOCK_EX);
        $raw = stream_get_contents($fh);
        $now = time();
        $hits = array_values(array_filter(json_decode($raw ?: '[]', true) ?: [], fn ($t) => $t > $now - $windowSec));
        $hits[] = $now;
        ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($hits));
        flock($fh, LOCK_UN); fclose($fh);
        return count($hits) <= $max;
    }
    public static function count(string $key, int $windowSec): int
    {
        $f = self::file($key);
        if (!is_file($f)) return 0;
        $now = time();
        return count(array_filter(json_decode(@file_get_contents($f) ?: '[]', true) ?: [], fn ($t) => $t > $now - $windowSec));
    }
    public static function clear(string $key): void { $f = self::file($key); if (is_file($f)) @unlink($f); }
    /** Throws 429 when exceeded. */
    public static function guard(string $key, int $max, int $windowSec): void
    {
        if (!self::hit($key, $max, $windowSec)) throw new HttpException('Too many requests. Please slow down.', 429);
    }
}
