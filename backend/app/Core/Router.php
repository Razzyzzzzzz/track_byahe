<?php
declare(strict_types=1);
namespace App\Core;

use App\Middleware\{CsrfMiddleware, RoleMiddleware};

final class Router
{
    /** @var array<int,array{0:string,1:string,2:array,3:array}> */
    private array $routes = [];

    /** @param array{0:class-string,1:string} $handler  @param array $mw e.g. ['role:admin'] or ['auth'] */
    public function add(string $method, string $pattern, array $handler, array $mw = []): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler, $mw];
    }
    public function get(string $p, array $h, array $mw = []): void { $this->add('GET', $p, $h, $mw); }
    public function post(string $p, array $h, array $mw = []): void { $this->add('POST', $p, $h, $mw); }
    public function patch(string $p, array $h, array $mw = []): void { $this->add('PATCH', $p, $h, $mw); }
    public function put(string $p, array $h, array $mw = []): void { $this->add('PUT', $p, $h, $mw); }
    public function delete(string $p, array $h, array $mw = []): void { $this->add('DELETE', $p, $h, $mw); }

    public function dispatch(Request $req): void
    {
        $methodMismatch = false;
        foreach ($this->routes as [$method, $regex, $handler, $mw]) {
            if (!preg_match($regex, $req->path, $m)) continue;
            if ($method !== $req->method) { $methodMismatch = true; continue; }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

            // CSRF on every state-changing request
            if ($req->isUnsafe()) CsrfMiddleware::handle($req);
            foreach ($mw as $name) {
                if ($name === 'auth') Auth::requireUser();
                elseif (str_starts_with($name, 'role:')) RoleMiddleware::handle(explode(',', substr($name, 5)));
            }
            [$class, $action] = $handler;
            (new $class())->$action($req, $params);
            return;
        }
        Response::error($methodMismatch ? 'Method not allowed' : 'Not found', $methodMismatch ? 405 : 404);
    }
}
