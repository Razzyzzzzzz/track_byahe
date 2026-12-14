<?php
declare(strict_types=1);
namespace App\Middleware;

use App\Core\Auth;

final class RoleMiddleware
{
    /** @param string[] $roles */
    public static function handle(array $roles): void { Auth::requireRole(...$roles); }
}
