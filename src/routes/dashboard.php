<?php
declare(strict_types=1);
/** @var Router $router */

$router->get('/dashboard', function () {
    $me = Auth::require();
    $enrollments = Db::all(
        'SELECT e.*, c.code, c.title AS course_title, c.term, c.archived_at, s.label AS section_label
         FROM enrollments e JOIN courses c ON c.id = e.course_id LEFT JOIN sections s ON s.id = e.section_id
         WHERE e.user_id = ? AND e.dropped_at IS NULL ORDER BY c.archived_at IS NOT NULL, c.created_at DESC', [$me['id']]);

    $studentCourses = $staffCourses = [];
    foreach ($enrollments as $e) {
        $cid = (int)$e['course_id'];
        if ($e['role'] === 'student') {
            $teams = Db::all('SELECT t.* FROM teams t JOIN team_memberships tm ON tm.team_id = t.id
                              WHERE tm.enrollment_id = ? AND tm.left_at IS NULL AND t.archived_at IS NULL', [$e['id']]);
            foreach ($teams as &$t) {
                $t['projects'] = Db::all(
                    'SELECT p.id, p.title, p.due_at,
                       (SELECT s.status FROM submissions s WHERE s.project_id = p.id AND s.team_id = ? ORDER BY s.id DESC LIMIT 1) AS status,
                       (SELECT COUNT(*) FROM markups m JOIN reviews r ON r.id = m.review_id JOIN submissions s ON s.id = r.submission_id
                         WHERE s.project_id = p.id AND s.team_id = ? AND r.released_at IS NOT NULL AND m.status = \'open\') AS open_items
                     FROM projects p WHERE p.course_id = ? ORDER BY p.due_at IS NULL, p.due_at', [$t['id'], $t['id'], $cid]);
            }
            unset($t);
            $e['teams'] = $teams;
            $studentCourses[] = $e;
        } else {
            $e['waiting'] = (int)Db::val(
                "SELECT COUNT(*) FROM submissions s JOIN teams t ON t.id = s.team_id
                 WHERE t.course_id = ? AND s.status IN ('submitted','in_review')", [$cid]);
            $staffCourses[] = $e;
        }
    }
    $pendingInstructors = $me['is_admin'] ? (int)Db::val("SELECT COUNT(*) FROM users WHERE instructor_status = 'pending' AND email_verified_at IS NOT NULL") : 0;

    render('dashboard', [
        'title' => 'Dashboard · RedLine', 'me' => $me,
        'studentCourses' => $studentCourses, 'staffCourses' => $staffCourses,
        'pendingInstructors' => $pendingInstructors,
    ]);
});
