<?php
declare(strict_types=1);
namespace App\Core;

final class Response
{
    /** Consistent envelope: { success, data, message, errors } */
    public static function json(mixed $data = null, string $message = '', int $status = 200, array $errors = []): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode([
            'success' => $status < 400,
            'data' => $data,
            'message' => $message,
            'errors' => (object) $errors,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }
    public static function ok(mixed $data = null, string $message = ''): never { self::json($data, $message, 200); }
    public static function created(mixed $data = null, string $message = 'Created'): never { self::json($data, $message, 201); }
    public static function error(string $message, int $status = 400, array $errors = []): never { self::json(null, $message, $status, $errors); }
}
