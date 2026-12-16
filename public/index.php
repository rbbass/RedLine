<?php
declare(strict_types=1);

// Front controller. With PHP's built-in server this file is also the router script:
//   php -S localhost:8000 -t public public/index.php
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($file !== __DIR__ . '/' && is_file($file)) {
        if (str_ends_with($file, '.mjs')) { header('Content-Type: text/javascript'); readfile($file); return true; }
        if (str_ends_with($file, '.wasm')) { header('Content-Type: application/wasm'); readfile($file); return true; }
        return false; // let the built-in server send the static file
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

$GLOBALS['BASE_PATH'] = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (base_path() !== '' && str_starts_with($path, base_path())) $path = substr($path, strlen(base_path()));
$path = '/' . trim($path, '/');
if ($path === '/index.php') $path = '/';
$GLOBALS['REQ_PATH'] = $path;

send_security_headers();
start_web_session();

set_exception_handler(function (Throwable $e) {
    error_log((string)$e);
    if (is_dev()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo "RedLine error (shown because env=dev):\n\n" . $e;
        exit;
    }
    abort(500, 'Something went wrong. Please try again, or report the problem.');
});

$router = new Router();
foreach (glob(ROOT . '/src/routes/*.php') as $routeFile) require $routeFile;
$router->dispatch($_SERVER['REQUEST_METHOD'], $path);
