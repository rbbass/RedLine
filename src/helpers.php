<?php
declare(strict_types=1);

function config(string $key): mixed { return $GLOBALS['CONFIG'][$key] ?? null; }
function is_dev(): bool { return config('env') === 'dev'; }

function h(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function base_path(): string { return $GLOBALS['BASE_PATH'] ?? ''; }
function url(string $path = ''): string { return base_path() . '/' . ltrim($path, '/'); }

/** Absolute URL, for links in emails. */
function abs_url(string $path): string
{
    $base = (string)config('base_url');
    if ($base === '') {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $base = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . base_path();
    }
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function csrf_check(): void
{
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        abort(419, 'Your session expired. Go back, reload the page and try again.');
    }
}

function flash(?string $msg = null, string $type = 'ok'): array
{
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return []; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/** Render templates/$tpl.php inside the layout and stop. */
function render(string $tpl, array $vars = []): never
{
    $vars['title'] ??= config('app_name');
    extract($vars, EXTR_SKIP);
    ob_start();
    require ROOT . '/templates/' . $tpl . '.php';
    $content = ob_get_clean();
    require ROOT . '/templates/layout.php';
    exit;
}

function json_out(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function is_api(): bool { return str_starts_with($GLOBALS['REQ_PATH'] ?? '', '/api/'); }

function abort(int $code, string $msg = ''): never
{
    http_response_code($code);
    if (is_api()) json_out(['error' => $msg ?: 'Request failed'], $code);
    $titles = [403 => 'Not allowed', 404 => 'Not found', 419 => 'Session expired', 400 => 'Bad request'];
    render('error', ['title' => $titles[$code] ?? "Error $code", 'code' => $code, 'message' => $msg]);
}

function now(): string { return gmdate('Y-m-d H:i:s'); }
function post(string $k, string $default = ''): string
{
    $v = $_POST[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}
function query(string $k, string $default = ''): string
{
    $v = $_GET[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

/** Format a stored UTC time for display in Pacific time. */
function fmt_time(?string $utc, bool $withTime = true): string
{
    if (!$utc) return '';
    $d = new DateTime($utc, new DateTimeZone('UTC'));
    $d->setTimezone(new DateTimeZone((string)config('timezone')));
    return $d->format($withTime ? 'M j, Y g:i a' : 'M j, Y');
}
/** Convert a datetime-local value (Pacific) to stored UTC. */
function local_to_utc(string $local): ?string
{
    if ($local === '') return null;
    try {
        $d = new DateTime($local, new DateTimeZone((string)config('timezone')));
    } catch (Exception) { return null; }
    $d->setTimezone(new DateTimeZone('UTC'));
    return $d->format('Y-m-d H:i:s');
}
function utc_to_local_input(?string $utc): string
{
    if (!$utc) return '';
    $d = new DateTime($utc, new DateTimeZone('UTC'));
    $d->setTimezone(new DateTimeZone((string)config('timezone')));
    return $d->format('Y-m-d\TH:i');
}

function initials(string $first, string $last): string
{
    return mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

function is_pdx_email(string $email): bool
{
    $domain = preg_quote((string)config('email_domain'), '/');
    return (bool)preg_match('/^[A-Za-z0-9._%+\-]+@' . $domain . '$/i', $email);
}

function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); }

const STATUS_LABELS = [
    'draft' => 'Draft', 'submitted' => 'Submitted', 'in_review' => 'In review',
    'returned' => 'Returned', 'approved' => 'Approved',
];
const DISPOSITION_LABELS = [
    'approved' => 'Approved', 'approved_with_comments' => 'Approved with comments',
    'revise_resubmit' => 'Revise & resubmit',
];
const RESPONSE_LABELS = ['will_fix' => 'Will fix', 'fixed' => 'Fixed in next revision', 'disagree' => 'Disagree'];
const ROLE_LABELS = ['instructor' => 'Instructor', 'ta' => 'TA', 'student' => 'Student'];

function status_badge(string $status, bool $resubmitted = false): string
{
    $label = STATUS_LABELS[$status] ?? $status;
    if ($status === 'submitted' && $resubmitted) $label = 'Resubmitted';
    return '<span class="badge st-' . h($status) . '">' . h($label) . '</span>';
}
