<?php
declare(strict_types=1);
namespace App\Middleware;

use App\Core\{Auth, HttpException, Request};

final class CsrfMiddleware
{
    public static function handle(Request $req): void
    {
        if (!Auth::validateCsrf($req->header('X-CSRF-Token'))) {
            throw new HttpException('Invalid or missing CSRF token. Refresh and try again.', 419);
        }
    }
}
