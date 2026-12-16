<?php
declare(strict_types=1);
/** @var Router $router */

function course_or_404(int $id): array
{
    return Db::one('SELECT * FROM courses WHERE id = ?', [$id]) ?? abort(404, 'That course doesn\'t exist.');
}

function course_sections(int $courseId): array
{
    return Db::all('SELECT * FROM sections WHERE course_id = ? ORDER BY label', [$courseId]);
}

/** Current members of a team, with their section. */
function team_members(int $teamId): array
{
    return Db::all('SELECT e.*, s.label AS section_label, tm.joined_at FROM team_memberships tm
                    JOIN enrollments e ON e.id = tm.enrollment_id LEFT JOIN sections s ON s.id = e.section_id
                    WHERE tm.team_id = ? AND tm.left_at IS NULL ORDER BY COALESCE(e.sortable_name, e.full_name)', [$teamId]);
}

/** Course staff (instructors + TAs) with accounts, for notifications. */
function course_staff(int $courseId): array
{
    return Db::all("SELECT e.user_id, u.email FROM enrollments e JOIN users u ON u.id = e.user_id
                    WHERE e.course_id = ? AND e.role IN ('instructor','ta') AND e.dropped_at IS NULL", [$courseId]);
}

$router->get('/courses/new', function () {
    $me = Auth::require();
    if (!Auth::isApprovedInstructor($me)) abort(403, 'An administrator must approve your instructor account before you can create courses.');
    render('courses/new', ['title' => 'New course · RedLine', 'in' => [], 'errors' => []]);
});

$router->post('/courses', function () {
    $me = Auth::require();
    if (!Auth::isApprovedInstructor($me)) abort(403);
    $in = ['code' => post('code'), 'title' => post('title'), 'term' => post('term'), 'sections' => post('sections')];
    $errors = [];
    if ($in['code'] === '') $errors['code'] = 'Enter the course code, e.g. ME 491.';
    if ($in['title'] === '') $errors['title'] = 'Enter the course title.';
    if ($in['term'] === '') $errors['term'] = 'Enter the term, e.g. Winter 2027.';
    $labels = array_values(array_unique(array_filter(array_map('trim', explode(',', $in['sections'] ?: '001')))));
    if (count($labels) > 4) $errors['sections'] = 'A course can have up to four sections.';
    if ($errors) { http_response_code(422); render('courses/new', ['title' => 'New course · RedLine', 'in' => $in, 'errors' => $errors]); }

    $id = Db::tx(function () use ($in, $labels, $me) {
        $id = Db::insert('courses', ['code' => $in['code'], 'title' => $in['title'], 'term' => $in['term'], 'created_by' => $me['id'], 'created_at' => now()]);
        foreach ($labels as $l) Db::insert('sections', ['course_id' => $id, 'label' => $l]);
        Db::insert('enrollments', ['course_id' => $id, 'user_id' => $me['id'], 'email' => $me['email'],
            'full_name' => $me['first_name'] . ' ' . $me['last_name'], 'role' => 'instructor', 'created_at' => now()]);
        return $id;
    });
    Audit::log('course_created', 'course', $id, $id);
    flash('Course created. Next, upload the Canvas roster.');
    redirect('courses/' . $id . '/roster');
});

$router->get('/courses/{id}', function (int $id) {
    $course = course_or_404($id);
    $role = Perm::requireCourse($id);
    $projects = Db::all('SELECT * FROM projects WHERE course_id = ? ORDER BY due_at IS NULL, due_at', [$id]);
    $messages = [];

    if ($role === 'student') {
        $myTeams = Perm::myTeamIds($id);
        $teams = $myTeams ? Db::all('SELECT * FROM teams WHERE id IN (' . implode(',', $myTeams) . ')') : [];
        $pastTeams = ($p = Perm::myPastTeamIds($id)) ? Db::all('SELECT * FROM teams WHERE id IN (' . implode(',', $p) . ')') : [];
        $sectionId = Perm::enrollment($id)['section_id'];
        $teamIn = $myTeams ? implode(',', $myTeams) : '0';
        $messages = Db::all("SELECT m.*, u.first_name, u.last_name, t.name AS team_name FROM messages m
            JOIN users u ON u.id = m.author_id LEFT JOIN teams t ON t.id = m.team_id
            WHERE m.course_id = ? AND (m.team_id IN ($teamIn) OR (m.team_id IS NULL AND (m.section_id IS NULL OR m.section_id = ?)))
            ORDER BY m.id DESC LIMIT 20", [$id, $sectionId]);
        render('courses/student', compact('course', 'projects', 'teams', 'pastTeams', 'messages') + ['title' => $course['code'] . ' · RedLine']);
    }

    $stats = [
        'students' => (int)Db::val("SELECT COUNT(*) FROM enrollments WHERE course_id = ? AND role = 'student' AND dropped_at IS NULL", [$id]),
        'teams' => (int)Db::val('SELECT COUNT(*) FROM teams WHERE course_id = ? AND archived_at IS NULL', [$id]),
        'waiting' => (int)Db::val("SELECT COUNT(*) FROM submissions s JOIN teams t ON t.id = s.team_id WHERE t.course_id = ? AND s.status IN ('submitted','in_review')", [$id]),
        'unassigned' => (int)Db::val("SELECT COUNT(*) FROM enrollments e WHERE e.course_id = ? AND e.role = 'student' AND e.dropped_at IS NULL
                 AND NOT EXISTS (SELECT 1 FROM team_memberships tm JOIN teams t ON t.id = tm.team_id WHERE tm.enrollment_id = e.id AND tm.left_at IS NULL AND t.archived_at IS NULL)", [$id]),
    ];
    $staff = Db::all("SELECT e.*, u.id AS uid FROM enrollments e LEFT JOIN users u ON u.id = e.user_id
                      WHERE e.course_id = ? AND e.role IN ('instructor','ta') AND e.dropped_at IS NULL ORDER BY e.role, e.full_name", [$id]);
    $adminLog = in_array($role, ['instructor', 'admin'], true) ? Db::all(
        "SELECT a.*, u.first_name, u.last_name FROM audit_log a JOIN users u ON u.id = a.actor_id
         WHERE a.course_id = ? AND a.action IN ('admin_access_opened','admin_view') ORDER BY a.id DESC LIMIT 25", [$id]) : [];
    render('courses/staff', compact('course', 'role', 'projects', 'stats', 'staff', 'adminLog') + ['title' => $course['code'] . ' · RedLine']);
});

// ---- Staff: TAs ----------------------------------------------------------------------------
$router->post('/courses/{id}/staff', function (int $id) {
    Perm::requireInstructor($id);
    Perm::requireNotArchived($id);
    $email = strtolower(post('email'));
    if (!is_pdx_email($email)) { flash('TAs need a @' . config('email_domain') . ' address.', 'error'); redirect('courses/' . $id); }
    $user = Db::one('SELECT * FROM users WHERE email = ? AND email_verified_at IS NOT NULL', [$email]);
    $existing = Db::one('SELECT * FROM enrollments WHERE course_id = ? AND email = ?', [$id, $email]);
    if ($existing) {
        Db::run("UPDATE enrollments SET role = 'ta', dropped_at = NULL WHERE id = ?", [$existing['id']]);
        Db::run('UPDATE team_memberships SET left_at = ? WHERE enrollment_id = ? AND left_at IS NULL', [now(), $existing['id']]);
    } else {
        Db::insert('enrollments', ['course_id' => $id, 'user_id' => $user['id'] ?? null, 'email' => $email,
            'full_name' => $user ? $user['first_name'] . ' ' . $user['last_name'] : post('name', $email),
            'role' => 'ta', 'created_at' => now()]);
    }
    Audit::log('ta_added', 'course', $id, $id, $email);
    $course = course_or_404($id);
    Mail::send($email, "You're a TA for {$course['code']}",
        "You've been added as a TA for {$course['code']}: {$course['title']} in RedLine.\n\n" .
        ($user ? abs_url('courses/' . $id) : "Create your account with this address to get started:\n" . abs_url('signup')));
    flash($user ? 'TA added.' : 'TA added. They\'ll get access when they create an account with that email.');
    redirect('courses/' . $id);
});

$router->post('/courses/{id}/staff/{eid}/remove', function (int $id, int $eid) {
    Perm::requireInstructor($id);
    Db::run("UPDATE enrollments SET dropped_at = ? WHERE id = ? AND course_id = ? AND role = 'ta'", [now(), $eid, $id]);
    Audit::log('ta_removed', 'enrollment', $eid, $id);
    flash('TA removed from the course.');
    redirect('courses/' . $id);
});

$router->post('/courses/{id}/archive', function (int $id) {
    Perm::requireInstructor($id);
    $days = (int)config('retention_days');
    Db::run('UPDATE courses SET archived_at = ?, purge_after = ? WHERE id = ? AND archived_at IS NULL',
        [now(), gmdate('Y-m-d H:i:s', time() + $days * 86400), $id]);
    Audit::log('course_archived', 'course', $id, $id);
    flash("Course archived. It's now read-only, and its content will be deleted in $days days.");
    redirect('courses/' . $id);
});

// ---- Projects ------------------------------------------------------------------------------
$router->post('/courses/{id}/projects', function (int $id) {
    Perm::requireReviewer($id);
    Perm::requireNotArchived($id);
    $title = post('title');
    if ($title === '') { flash('Give the project a title.', 'error'); redirect('courses/' . $id); }
    $docs = array_values(array_filter(array_map('trim', preg_split('/\R|,/', post('required_docs')))));
    $pid = Db::insert('projects', ['course_id' => $id, 'title' => $title, 'instructions' => post('instructions'),
        'due_at' => local_to_utc(post('due_at')), 'required_docs' => json_encode($docs), 'created_at' => now()]);
    Audit::log('project_created', 'project', $pid, $id);
    flash("Project \"$title\" created. Every team now has a folder for it.");
    redirect('courses/' . $id);
});

// ---- Roster --------------------------------------------------------------------------------
$router->get('/courses/{id}/roster', function (int $id) {
    $course = course_or_404($id);
    Perm::requireReviewer($id);
    $students = Db::all("SELECT e.*, s.label AS section_label, u.email_verified_at,
            (SELECT GROUP_CONCAT(t.name, ', ') FROM team_memberships tm JOIN teams t ON t.id = tm.team_id
             WHERE tm.enrollment_id = e.id AND tm.left_at IS NULL AND t.archived_at IS NULL) AS team_names
        FROM enrollments e LEFT JOIN sections s ON s.id = e.section_id LEFT JOIN users u ON u.id = e.user_id
        WHERE e.course_id = ? AND e.role = 'student' ORDER BY e.dropped_at IS NOT NULL, s.label, COALESCE(e.sortable_name, e.full_name)", [$id]);
    render('courses/roster', ['title' => 'Roster · ' . $course['code'], 'course' => $course, 'role' => Perm::requireCourse($id),
        'sections' => course_sections($id), 'students' => $students, 'preview' => $_SESSION['roster_preview'][$id] ?? null]);
});

$router->post('/courses/{id}/sections', function (int $id) {
    Perm::requireInstructor($id);
    Perm::requireNotArchived($id);
    $label = post('label');
    if ($label === '' || count(course_sections($id)) >= 4) { flash('Enter a section label. A course can have up to four sections.', 'error'); redirect('courses/' . $id . '/roster'); }
    Roster::sectionId($id, $label);
    flash("Section $label added.");
    redirect('courses/' . $id . '/roster');
});

$router->post('/courses/{id}/roster/preview', function (int $id) {
    Perm::requireInstructor($id);
    Perm::requireNotArchived($id);
    $files = Store::files('roster');
    if (!$files || $files[0]['error'] !== UPLOAD_ERR_OK) { flash('Choose the roster CSV file to upload.', 'error'); redirect('courses/' . $id . '/roster'); }
    $parsed = Roster::parse($files[0]['tmp_name']);
    if ($parsed['error']) { flash($parsed['error'], 'error'); redirect('courses/' . $id . '/roster'); }
    $sectionId = (int)post('section_id') ?: null;
    if ($sectionId && !Db::val('SELECT 1 FROM sections WHERE id = ? AND course_id = ?', [$sectionId, $id])) $sectionId = null;
    foreach ($parsed['rows'] as &$r) {
        $r['exists'] = (bool)Db::val('SELECT 1 FROM enrollments WHERE course_id = ? AND email = ?', [$id, $r['email']]);
    }
    unset($r);
    $_SESSION['roster_preview'][$id] = [
        'rows' => $parsed['rows'], 'section_id' => $sectionId, 'filename' => basename($files[0]['name']),
        'missing' => Roster::missing($id, $parsed['rows'], $sectionId),
    ];
    redirect('courses/' . $id . '/roster#preview');
});

$router->post('/courses/{id}/roster/import', function (int $id) {
    Perm::requireInstructor($id);
    Perm::requireNotArchived($id);
    $preview = $_SESSION['roster_preview'][$id] ?? null;
    if (!$preview) { flash('Upload the roster file again.', 'error'); redirect('courses/' . $id . '/roster'); }
    unset($_SESSION['roster_preview'][$id]);
    if (post('cancel') !== '') { flash('Import cancelled. Nothing was changed.'); redirect('courses/' . $id . '/roster'); }
    $result = Roster::import($id, $preview['rows'], $preview['section_id'], post('mark_missing') === '1');
    Audit::log('roster_imported', 'course', $id, $id, json_encode($result));
    flash(sprintf('Roster imported: %d added, %d updated, %d marked dropped, %d skipped.',
        $result['added'], $result['updated'], $result['dropped'], $result['skipped']));
    redirect('courses/' . $id . '/roster');
});
