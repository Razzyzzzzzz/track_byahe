<?php
declare(strict_types=1);
namespace App\Core;

final class Request
{
    public string $method;
    public string $path;
    public array $query;
    public array $body = [];
    public array $files;

    public function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        // Allow running in a sub-folder (XAMPP): cut everything before "/api"
        $pos = strpos($uri, '/api/');
        if ($pos === false && str_ends_with($uri, '/api')) $pos = strlen($uri) - 4;
        $this->path = $pos === false ? $uri : substr($uri, $pos);
        $this->path = '/' . trim($this->path, '/');
        $this->query = $_GET;
        $this->files = $_FILES;

        $ctype = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($ctype, 'application/json')) {
            $raw = file_get_contents('php://input') ?: '';
            if (strlen($raw) > 2_000_000) throw new HttpException('Payload too large', 413);
            $decoded = json_decode($raw, true);
            if ($raw !== '' && !is_array($decoded)) throw new HttpException('Invalid JSON body', 400);
            $this->body = $decoded ?? [];
        } else {
            $this->body = $_POST;
        }
    }

    public function input(string $key, mixed $default = null): mixed { return $this->body[$key] ?? $this->query[$key] ?? $default; }
    public function all(): array { return array_merge($this->query, $this->body); }
    public function header(string $name): ?string
    {
        $k = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $_SERVER[$k] ?? null;
    }
    public function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }
    public function isUnsafe(): bool { return !in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true); }
}
