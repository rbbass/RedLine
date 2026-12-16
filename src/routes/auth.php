<?php
declare(strict_types=1);
/** @var Router $router */

$router->get('/', function () {
    if (Auth::user()) redirect('dashboard');
    render('landing', ['title' => 'RedLine · Portland State University']);
});

$router->get('/login', function () {
    if (Auth::user()) redirect('dashboard');
    render('auth/login', ['title' => 'Sign in · RedLine', 'email' => query('email')]);
});

$router->post('/login', function () {
    $email = post('email');
    $err = Auth::attempt($email, (string)($_POST['password'] ?? ''));
    if ($err) {
        http_response_code(422);
        render('auth/login', ['title' => 'Sign in · RedLine', 'email' => $email, 'error' => $err]);
    }
    Audit::log('login', 'user', (int)Auth::user()['id']);
    $next = (string)($_SESSION['after_login'] ?? '');
    unset($_SESSION['after_login']);
    if ($next !== '' && str_starts_with($next, base_path() . '/') && !str_starts_with($next, '//')) {
        header('Location: ' . $next);
        exit;
    }
    redirect('dashboard');
});

$router->post('/logout', function () {
    Auth::logout();
    flash('You\'re signed out.');
    redirect('login');
});

$router->get('/signup', function () {
    render('auth/signup', ['title' => 'Create an account · RedLine', 'in' => ['role' => 'student'], 'errors' => []]);
});

$router->post('/signup', function () {
    $in = [
        'first_name' => post('first_name'), 'last_name' => post('last_name'),
        'email' => strtolower(post('email')), 'psu_id' => post('psu_id'),
        'password' => (string)($_POST['password'] ?? ''), 'password2' => (string)($_POST['password2'] ?? ''),
        'role' => post('role', 'student'),
    ];
    $errors = Auth::validateSignup($in);
    if ($errors) {
        http_response_code(422);
        unset($in['password'], $in['password2']);
        render('auth/signup', ['title' => 'Create an account · RedLine', 'in' => $in, 'errors' => $errors]);
    }
    $id = Auth::createUser($in);
    Audit::log('signup', 'user', $id, null, null, $id);
    render('auth/check_email', ['title' => 'Check your email · RedLine', 'email' => $in['email']]);
});

$router->get('/verify', function () {
    $u = Auth::verify(query('token'));
    if (!$u) {
        flash('That confirmation link is invalid or was already used. Try signing in.', 'error');
        redirect('login');
    }
    Auth::loginAs((int)$u['id']);
    Audit::log('email_verified', 'user', (int)$u['id']);
    flash($u['instructor_status'] === 'pending'
        ? 'Email confirmed. An administrator will review your instructor account; until then you have student access.'
        : 'Email confirmed. Welcome to RedLine.');
    redirect('dashboard');
});

$router->get('/forgot', fn() => render('auth/forgot', ['title' => 'Reset your password · RedLine']));

$router->post('/forgot', function () {
    Auth::startReset(post('email'));
    flash('If that address has an account, we\'ve emailed a reset link. It works for one hour.');
    redirect('login');
});

$router->get('/reset', function () {
    $token = query('token');
    if (!Auth::findReset($token)) {
        flash('That reset link is invalid or has expired. Ask for a new one.', 'error');
        redirect('forgot');
    }
    render('auth/reset', ['title' => 'Choose a new password · RedLine', 'token' => $token]);
});

$router->post('/reset', function () {
    $token = post('token');
    $u = Auth::findReset($token);
    if (!$u) { flash('That reset link has expired. Ask for a new one.', 'error'); redirect('forgot'); }
    $pw = (string)($_POST['password'] ?? '');
    if (mb_strlen($pw) < 10 || $pw !== ($_POST['password2'] ?? '')) {
        http_response_code(422);
        render('auth/reset', ['title' => 'Choose a new password · RedLine', 'token' => $token,
            'error' => 'Use at least 10 characters, typed the same way twice.']);
    }
    Auth::completeReset((int)$u['id'], $pw);
    Audit::log('password_reset', 'user', (int)$u['id'], null, null, (int)$u['id']);
    flash('Your password is changed. Sign in with it now.');
    redirect('login?email=' . rawurlencode($u['email']));
});

// ---- Developer helpers: only when env=dev -------------------------------------------------
if (is_dev()) {
    $router->get('/dev/outbox', function () {
        $file = config('storage') . '/mail.log';
        $mails = [];
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $m = json_decode($line, true);
                if ($m) $mails[] = $m;
            }
        }
        render('dev/outbox', ['title' => 'Email outbox (dev) · RedLine', 'mails' => array_reverse(array_slice($mails, -50))]);
    });
    $router->get('/dev/accounts', function () {
        $users = Db::all('SELECT id, first_name, last_name, email, is_admin, instructor_status FROM users
                          WHERE email_verified_at IS NOT NULL ORDER BY is_admin DESC, instructor_status = \'approved\' DESC, last_name');
        render('dev/accounts', ['title' => 'Demo accounts (dev) · RedLine', 'users' => $users]);
    });
    $router->post('/dev/login-as', function () {
        $id = (int)post('user_id');
        if (!Db::val('SELECT 1 FROM users WHERE id = ?', [$id])) abort(404);
        Auth::loginAs($id);
        Audit::log('dev_login_as', 'user', $id);
        redirect('dashboard');
    });
}
