<?php

declare(strict_types=1);

namespace App\Core;

use PDOStatement;
use ReflectionMethod;

/**
 * Tiny route collector with {param} placeholders.
 */
final class Router
{
    private array $routes = [];

    public function get(string $path, array|callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, array|callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function put(string $path, array|callable $handler): void
    {
        $this->add('PUT', $path, $handler);
    }

    public function patch(string $path, array|callable $handler): void
    {
        $this->add('PATCH', $path, $handler);
    }

    public function delete(string $path, array|callable $handler): void
    {
        $this->add('DELETE', $path, $handler);
    }

    public function add(string $method, string $path, array|callable $handler): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => '/' . trim($path, '/'),
            'handler' => $this->resolveHandler($handler),
        ];
    }

    private function resolveHandler(array|callable $handler): callable
    {
        if (is_array($handler) && isset($handler[0], $handler[1]) && is_string($handler[0]) && is_string($handler[1])) {
            $class = $handler[0];
            $method = $handler[1];
            if (class_exists($class)) {
                return static function (array $params, Request $request) use ($class, $method): void {
                    $object = new $class();
                    $reflection = new ReflectionMethod($class, $method);
                    $args = [];
                    foreach ($reflection->getParameters() as $parameter) {
                        $name = $parameter->getName();
                        if ($name === 'request') {
                            $args[] = $request;
                            continue;
                        }
                        if ($name === 'params') {
                            $args[] = $params;
                            continue;
                        }
                        if ($parameter->isOptional()) {
                            break;
                        }
                        $args[] = $params[$name] ?? $params['id'] ?? null;
                    }
                    $object->{$method}(...$args);
                };
            }
        }
        return $handler;
    }

    public function dispatch(string $method, string $path): void
    {
        $method = strtoupper($method);
        $path = '/' . trim($path, '/');
        if ($path === '/') {
            $path = '/';
        }

        $allowed = [];
        foreach ($this->routes as $route) {
            $pattern = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $route['path']);
            $pattern = '#^' . $pattern . '$#';
            if (preg_match($pattern, $path, $matches)) {
                if ($route['method'] !== $method) {
                    $allowed[] = $route['method'];
                    continue;
                }
                $params = [];
                foreach ($matches as $key => $value) {
                    if (is_string($key)) {
                        $params[$key] = rawurldecode($value);
                    }
                }
                ($route['handler'])($params, new Request());
                return;
            }
        }

        if ($allowed !== []) {
            Response::json(['success' => false, 'error' => 'Method not allowed'], 405);
        }

        Response::abort(404, 'Không tìm thấy trang hoặc tài nguyên bạn yêu cầu.');
    }
}
