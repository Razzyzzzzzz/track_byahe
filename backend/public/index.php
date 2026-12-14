<?php
declare(strict_types=1);

use App\Core\{Env, Router, Request, Response, Auth, Logger};

define('BASE_PATH', dirname(__DIR__));

if (is_file(BASE_PATH . '/vendor/autoload.php')) {
    require BASE_PATH . '/vendor/autoload.php';
} else {
    spl_autoload_register(function (string $class): void {
        if (str_starts_with($class, 'App\\')) {
            $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
            if (is_file($file)) require $file;
        }
    });
}

Env::load(BASE_PATH . '/.env');
date_default_timezone_set('Asia/Manila');

$debug = Env::bool('APP_DEBUG', false) && Env::get('APP_ENV', 'production') !== 'production';
ini_set('display_errors', '0');
error_reporting(E_ALL);

set_exception_handler(function (Throwable $e) use ($debug) {
    if ($e instanceof App\Core\HttpException) {
        Response::error($e->getMessage(), $e->status, $e->errors);
    }
    Logger::error($e->getMessage(), ['file' => $e->getFile() . ':' . $e->getLine(), 'trace' => $e->getTraceAsString()]);
    Response::error($debug ? $e->getMessage() : 'Server error', 500, $debug ? ['trace' => explode("\n", $e->getTraceAsString())] : []);
});
set_error_handler(function ($no, $str, $file, $line) {
    if (!(error_reporting() & $no)) return false;
    throw new ErrorException($str, 0, $no, $file, $line);
});

// ---- CORS locked to the frontend origin ----
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = Env::get('FRONTEND_ORIGIN', '');
if ($origin !== '' && $origin === $allowed) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
    header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
    header('Vary: Origin');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

Auth::startSession();
$request = new Request();
$router = new Router();
require BASE_PATH . '/routes/api.php';
$router->dispatch($request);
