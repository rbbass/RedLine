<?php
declare(strict_types=1);
/** @var Router $router */

$router->get('/admin', function () {
    Auth::requireAdmin();
    render('admin/index', [
        'title' => 'Admin · RedLine',
        'pending' => Db::all("SELECT * FROM users WHERE instructor_status = 'pending' AND email_verified_at IS NOT NULL ORDER BY created_at"),
        'admins' => Db::all('SELECT * FROM users WHERE is_admin = 1 ORDER BY last_name'),
        'courses' => Db::all('SELECT c.*, (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id AND e.role = \'student\' AND e.dropped_at IS NULL) AS students
                              FROM courses c ORDER BY c.created_at DESC'),
        'log' => Db::all('SELECT a.*, u.first_name, u.last_name, c.code FROM audit_log a
                          LEFT JOIN users u ON u.id = a.actor_id LEFT JOIN courses c ON c.id = a.course_id
                          ORDER BY a.id DESC LIMIT 200'),
    ]);
});

$router->post('/admin/instructors/{id}/approve', function (int $id) {
    Auth::requireAdmin();
    $u = Db::one("SELECT * FROM users WHERE id = ? AND instructor_status = 'pending'", [$id]) ?? abort(404);
    Db::run("UPDATE users SET instructor_status = 'approved' WHERE id = ?", [$id]);
    Audit::log('instructor_approved', 'user', $id);
    Mail::send($u['email'], 'Your instructor account is approved',
        "Hello {$u['first_name']},\n\nYou can now create courses in RedLine:\n" . abs_url('dashboard'));
    flash("{$u['first_name']} {$u['last_name']} can now create courses.");
    redirect('admin');
});

$router->post('/admin/instructors/{id}/deny', function (int $id) {
    Auth::requireAdmin();
    $u = Db::one("SELECT * FROM users WHERE id = ? AND instructor_status = 'pending'", [$id]) ?? abort(404);
    Db::run("UPDATE users SET instructor_status = 'denied' WHERE id = ?", [$id]);
    Audit::log('instructor_denied', 'user', $id);
    flash("{$u['first_name']} {$u['last_name']} keeps student access only.");
    redirect('admin');
});

$router->post('/admin/admins', function () {
    Auth::requireAdmin();
    $u = Db::one('SELECT * FROM users WHERE email = ? AND email_verified_at IS NOT NULL', [strtolower(post('email'))]);
    if (!$u) { flash('No confirmed RedLine account uses that email. Ask the person to sign up first.', 'error'); redirect('admin'); }
    Db::run('UPDATE users SET is_admin = 1 WHERE id = ?', [$u['id']]);
    Audit::log('admin_granted', 'user', (int)$u['id']);
    flash("{$u['first_name']} {$u['last_name']} is now an administrator.");
    redirect('admin');
});

$router->post('/admin/admins/{id}/remove', function (int $id) {
    Auth::requireAdmin();
    if ((int)Db::val('SELECT COUNT(*) FROM users WHERE is_admin = 1') <= 1) {
        flash('RedLine needs at least one administrator.', 'error');
        redirect('admin');
    }
    Db::run('UPDATE users SET is_admin = 0 WHERE id = ?', [$id]);
    Audit::log('admin_removed', 'user', $id);
    flash('Administrator role removed.');
    redirect('admin');
});

// An admin must give a reason before opening a course's class data; every page view is then logged.
$router->get('/admin/access/{id}', function (int $courseId) {
    Auth::requireAdmin();
    $course = Db::one('SELECT * FROM courses WHERE id = ?', [$courseId]) ?? abort(404);
    render('admin/access', ['title' => 'Open course data · RedLine', 'course' => $course, 'next' => query('next')]);
});

$router->post('/admin/access/{id}', function (int $courseId) {
    Auth::requireAdmin();
    Db::one('SELECT id FROM courses WHERE id = ?', [$courseId]) ?? abort(404);
    $reason = post('reason');
    if (mb_strlen($reason) < 5) { flash('Give a short reason for opening this course\'s data.', 'error'); redirect('admin/access/' . $courseId); }
    $_SESSION['admin_access'][$courseId] = true;
    Audit::log('admin_access_opened', 'course', $courseId, $courseId, $reason);
    $next = post('next');
    if ($next !== '' && str_starts_with($next, base_path() . '/') && !str_starts_with($next, '//')) { header('Location: ' . $next); exit; }
    redirect('courses/' . $courseId);
});
