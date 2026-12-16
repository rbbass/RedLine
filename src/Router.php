<?php
declare(strict_types=1);

/** Minimal router: patterns like /courses/{id}; every {param} is a positive integer. */
final class Router
{
    private array $routes = [];

    public function get(string $pattern, callable $handler): void { $this->add('GET', $pattern, $handler); }
    public function post(string $pattern, callable $handler): void { $this->add('POST', $pattern, $handler); }

    private function add(string $method, string $pattern, callable $handler): void
    {
        $re = '#^' . preg_replace('#\{\w+\}#', '(\d+)', $pattern) . '$#';
        $this->routes[] = [$method, $re, $handler];
    }

    public function dispatch(string $method, string $path): never
    {
        if ($method === 'HEAD') $method = 'GET';
        $allowed = false;
        foreach ($this->routes as [$m, $re, $handler]) {
            if (!preg_match($re, $path, $mm)) continue;
            $allowed = true;
            if ($m !== $method) continue;
            array_shift($mm);
            if ($method === 'POST') csrf_check();
            $handler(...array_map('intval', $mm));
            exit;
        }
        abort($allowed ? 405 : 404, $allowed ? 'That action isn\'t allowed here.' : 'That page doesn\'t exist.');
    }
}
