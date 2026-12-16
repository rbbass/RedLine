<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
$GLOBALS['CONFIG'] = require ROOT . '/config.php';
date_default_timezone_set('UTC');

require ROOT . '/src/helpers.php';
foreach (['Db', 'Auth', 'Perm', 'Audit', 'Mail', 'Router', 'Roster', 'Store'] as $class) {
    require ROOT . '/src/' . $class . '.php';
}

foreach (['', '/uploads'] as $dir) {
    $d = config('storage') . $dir;
    if (!is_dir($d)) mkdir($d, 0770, true);
}

function start_web_session(): void
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('redline');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => (base_path() ?: '') . '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/** Security headers on every response. CSP blocks anything not served by RedLine itself (SPEC §8). */
function send_security_headers(): void
{
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self'; " .
        "img-src 'self' data: blob:; font-src 'self' data:; worker-src 'self' blob:; connect-src 'self'; " .
        "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}
