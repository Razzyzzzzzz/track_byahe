<?php
declare(strict_types=1);
namespace App\Core;

/**
 * Auth = PHP sessions (HttpOnly + SameSite cookie) + per-session CSRF token.
 * Why sessions over JWT: same-site PWA, instant revocation (suspend a driver = next request fails),
 * no token storage in JS (XSS can't steal it), and trivial on XAMPP/shared hosting.
 */
final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        $secure = Env::bool('COOKIE_SECURE', false);
        $same = Env::get('COOKIE_SAMESITE', 'Lax');
        session_name(Env::get('SESSION_NAME', 'biyahetrack_sid'));
        session_set_cookie_params([
            'lifetime' => (int) Env::get('SESSION_LIFETIME', '604800'),
            'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => $same,
        ]);
        ini_set('session.use_strict_mode', '1');
        @session_start();
    }

    public static function hash(string $password): string
    {
        return defined('PASSWORD_ARGON2ID') && in_array('argon2id', password_algos(), true)
            ? password_hash($password, PASSWORD_ARGON2ID)
            : password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
    public static function verify(string $password, string $hash): bool { return password_verify($password, $hash); }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::$user = $user; self::$loaded = true;
    }
    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
        }
        @session_destroy();
        self::$user = null; self::$loaded = true;
    }
    /** Fresh user row each request so suspensions apply immediately. */
    public static function user(): ?array
    {
        if (self::$loaded) return self::$user;
        self::$loaded = true;
        $id = $_SESSION['uid'] ?? null;
        if (!$id) return self::$user = null;
        $u = Database::one('SELECT id,name,email,phone,role,status,avatar,language,created_at FROM users WHERE id=?', [$id]);
        if (!$u || $u['status'] === 'suspended') { $_SESSION = []; return self::$user = null; }
        return self::$user = $u;
    }
    public static function id(): ?int { return ($u = self::user()) ? (int) $u['id'] : null; }
    public static function check(): bool { return self::user() !== null; }
    public static function requireUser(): array
    {
        $u = self::user();
        if (!$u) throw new HttpException('Please log in.', 401);
        return $u;
    }
    public static function requireRole(string ...$roles): array
    {
        $u = self::requireUser();
        if (!in_array($u['role'], $roles, true)) throw new HttpException('You are not allowed to do that.', 403);
        if ($u['role'] === 'driver' && $u['status'] !== 'active') throw new HttpException('Your driver account is awaiting approval.', 403);
        return $u;
    }
    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf'];
    }
    public static function validateCsrf(?string $token): bool
    {
        return $token !== null && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    }
}
