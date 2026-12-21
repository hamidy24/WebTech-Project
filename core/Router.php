<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Regex HTTP router supporting page views, REST API endpoints, middleware guards,
 * route parameters, 404 Not Found, and 405 Method Not Allowed handling.
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, handler: callable, middleware: array<int, callable>}> */
    private array $routes = [];

    public function add(string $method, string $path, callable $handler, array $middleware = []): void
    {
        $clean = trim($path, '/');
        $regex = preg_replace('#\{([a-zA-Z0-9_]+)\}#', '(?P<$1>[^/]+)', $clean);
        $this->routes[] = [
            'method'     => strtoupper($method),
            'pattern'    => '#^' . $regex . '$#',
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }

    public function get(string $path, callable $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, callable $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    public function put(string $path, callable $handler, array $middleware = []): void
    {
        $this->add('PUT', $path, $handler, $middleware);
    }

    public function patch(string $path, callable $handler, array $middleware = []): void
    {
        $this->add('PATCH', $path, $handler, $middleware);
    }

    public function delete(string $path, callable $handler, array $middleware = []): void
    {
        $this->add('DELETE', $path, $handler, $middleware);
    }

    public function dispatch(string $method, string $routePath, array $context = []): never
    {
        $method = strtoupper($method);
        $clean  = trim($routePath, '/');
        if (str_starts_with($clean, 'v1/')) {
            $clean = substr($clean, 3);
        }

        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['pattern'], $clean, $matches) !== 1) {
                continue;
            }
            if ($route['method'] !== $method) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            $params = [];
            foreach ($matches as $k => $v) {
                if (is_string($k)) {
                    $params[$k] = urldecode($v);
                }
            }
            $context['params'] = $params;
            foreach ($route['middleware'] as $mw) {
                $res = $mw($context);
                if (is_array($res)) {
                    $context = $res;
                }
            }
            ($route['handler'])($context);
            JsonResponse::error('Route handler completed without emitting a response.', 500);
        }

        if ($allowedMethods !== []) {
            $allowed = implode(', ', array_values(array_unique($allowedMethods)));
            if (!headers_sent()) {
                header('Allow: ' . $allowed);
            }
            JsonResponse::error("Method '{$method}' is not allowed on '/api/v1/{$clean}'. Allowed: {$allowed}.", 405);
        }

        JsonResponse::error("Endpoint '{$method} /api/v1/{$clean}' was not found.", 404);
    }

    public function dispatchPage(string $method, string $routePath, array $context = []): never
    {
        $method = strtoupper($method);
        $effectiveMethod = $method === 'HEAD' ? 'GET' : $method;
        $clean = trim($routePath, '/');
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['pattern'], $clean, $matches) !== 1) {
                continue;
            }
            if ($route['method'] !== $effectiveMethod) {
                $allowedMethods[] = $route['method'];
                continue;
            }

            $params = [];
            foreach ($matches as $k => $v) {
                if (is_string($k)) {
                    $params[$k] = urldecode($v);
                }
            }
            $context['params'] = $params;
            foreach ($route['middleware'] as $mw) {
                $res = $mw($context);
                if (is_array($res)) {
                    $context = $res;
                }
            }
            ($route['handler'])($context);
            View::render('errors/500', [
                'pageTitle' => 'Server Error | BRUTBOX & CO.',
                'message'   => 'Page controller finished without emitting HTML.',
            ], null, 500, $context);
        }

        if ($allowedMethods !== []) {
            $allowed = implode(', ', array_values(array_unique($allowedMethods)));
            if (!headers_sent()) {
                header('Allow: ' . $allowed);
            }
            View::render('errors/403', [
                'pageTitle'   => 'Method Not Allowed | BRUTBOX & CO.',
                'statusCode'  => 405,
                'heading'     => '405 · Method Not Allowed',
                'description' => "HTTP {$method} is not permitted for this page. Allowed methods: {$allowed}.",
            ], null, 405, $context);
        }

        View::render('errors/404', [
            'pageTitle' => 'Page Not Found | BRUTBOX & CO.',
            'path'      => '/' . $clean,
        ], null, 404, $context);
    }
}
