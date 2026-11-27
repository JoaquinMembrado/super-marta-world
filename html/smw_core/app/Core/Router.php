<?php
declare(strict_types=1);

namespace SMW\Core;

use InvalidArgumentException;

final class Router
{
    private const ALLOWED_METHODS = ['GET', 'POST', 'PATCH', 'DELETE'];

    /** @var array<int, array{method: string, pattern: string, regex: string, params: array<int, string>, handler: callable|array{0: class-string, 1: string}}> */
    private array $routes = [];

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     */
    public function add(string $method, string $path, callable|array $handler): void
    {
        $httpMethod = strtoupper(trim($method));
        if (!in_array($httpMethod, self::ALLOWED_METHODS, true)) {
            throw new InvalidArgumentException("Método HTTP no soportado: {$httpMethod}");
        }

        $normalized = $this->normalizeRoutePath($path);
        [$regex, $paramNames] = $this->compilePattern($normalized);

        $this->routes[] = [
            'method' => $httpMethod,
            'pattern' => $normalized,
            'regex' => $regex,
            'params' => $paramNames,
            'handler' => $handler,
        ];
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function get(string $path, callable|array $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function post(string $path, callable|array $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function patch(string $path, callable|array $handler): void
    {
        $this->add('PATCH', $path, $handler);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function delete(string $path, callable|array $handler): void
    {
        $this->add('DELETE', $path, $handler);
    }

    /**
     * @param callable(int, string, array<string, string>, array<int, string>): Response|null $fallbackResolver
     */
    public function dispatch(Request $request, ?callable $fallbackResolver = null): Response
    {
        $method = $request->method();
        $path = $request->path();

        /** @var array<int, string> $matchedMethods */
        $matchedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) === 1) {
                $matchedMethods[] = $route['method'];

                if ($route['method'] === $method) {
                    $params = [];
                    foreach ($route['params'] as $paramName) {
                        $params[$paramName] = (string) ($matches[$paramName] ?? '');
                    }

                    $response = $this->invokeHandler($route['handler'], $request, $params);
                    if ($response instanceof Response) {
                        return $response;
                    }
                    return Response::html((string) $response);
                }
            }
        }

        if ($matchedMethods !== []) {
            $uniqueMethods = array_values(array_unique($matchedMethods));
            if ($fallbackResolver !== null) {
                $custom = $fallbackResolver(405, $path, [], $uniqueMethods);
                if ($custom instanceof Response) {
                    return $custom;
                }
            }

            return Response::html(
                $this->defaultErrorHtml(405, 'Método no permitido'),
                405,
                ['Allow' => implode(', ', $uniqueMethods)]
            );
        }

        if ($fallbackResolver !== null) {
            $custom = $fallbackResolver(404, $path, [], []);
            if ($custom instanceof Response) {
                return $custom;
            }
        }

        return Response::html($this->defaultErrorHtml(404, 'Ruta no encontrada'), 404);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param array<string, string> $params
     */
    private function invokeHandler(callable|array $handler, Request $request, array $params): mixed
    {
        if (is_array($handler)) {
            [$class, $action] = $handler;
            $controller = new $class();
            return $controller->{$action}($request, $params);
        }

        return ($handler)($request, $params);
    }

    private function normalizeRoutePath(string $path): string
    {
        $clean = '/' . ltrim(trim($path), '/');
        return $clean === '/' ? '/' : rtrim($clean, '/');
    }

    /**
     * @return array{0: string, 1: array<int, string>}
     */
    private function compilePattern(string $pattern): array
    {
        if ($pattern === '/') {
            return ['#^/$#', []];
        }

        $paramNames = [];
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static function (array $m) use (&$paramNames): string {
                $paramNames[] = $m[1];
                return '(?P<' . $m[1] . '>[a-zA-Z0-9_-]+)';
            },
            $pattern
        );

        return ['#^' . $regex . '$#', $paramNames];
    }

    private function defaultErrorHtml(int $code, string $label): string
    {
        $safeCode = htmlspecialchars((string) $code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeLabel = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return "<!DOCTYPE html><html lang=\"es\"><head><meta charset=\"UTF-8\"><title>{$safeCode}</title></head><body><h1>{$safeCode} — {$safeLabel}</h1></body></html>";
    }
}
