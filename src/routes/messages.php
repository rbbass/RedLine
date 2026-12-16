<?php
declare(strict_types=1);
/** @var Router $router */

/** Students (with accounts) who should receive a message. */
function message_recipients(int $courseId, ?int $teamId, ?int $sectionId): array
{
    if ($teamId) {
        return Db::all('SELECT e.user_id, u.email FROM team_memberships tm JOIN enrollments e ON e.id = tm.enrollment_id
                        JOIN users u ON u.id = e.user_id WHERE tm.team_id = ? AND tm.left_at IS NULL', [$teamId]);
    }
    $sql = "SELECT e.user_id, u.email FROM enrollments e JOIN users u ON u.id = e.user_id
            WHERE e.course_id = ? AND e.role = 'student' AND e.dropped_at IS NULL";
    $params = [$courseId];
    if ($sectionId) { $sql .= ' AND e.section_id = ?'; $params[] = $sectionId; }
    return Db::all($sql, $params);
}

$router->post('/courses/{id}/messages', function (int $id) {
    Perm::requireReviewer($id);
    Perm::requireNotArchived($id);
    $course = course_or_404($id);
    $body = post('body');
    $back = post('back') === 'team' ? 'teams/' . (int)post('team_id') : 'courses/' . $id;
    if ($body === '') { flash('Write a message first.', 'error'); redirect($back); }
    $target = post('target', 'all');
    $teamId = $sectionId = null;
    if (str_starts_with($target, 'team:')) {
        $teamId = (int)substr($target, 5);
        if (!Db::val('SELECT 1 FROM teams WHERE id = ? AND course_id = ?', [$teamId, $id])) abort(400);
    } elseif (str_starts_with($target, 'section:')) {
        $sectionId = (int)substr($target, 8);
        if (!Db::val('SELECT 1 FROM sections WHERE id = ? AND course_id = ?', [$sectionId, $id])) abort(400);
    }
    $mid = Db::insert('messages', ['course_id' => $id, 'team_id' => $teamId, 'section_id' => $sectionId,
        'author_id' => Auth::user()['id'], 'body' => mb_substr($body, 0, 5000), 'created_at' => now()]);
    Audit::log('message_sent', 'message', $mid, $id);
    $link = $teamId ? abs_url('teams/' . $teamId) : abs_url('courses/' . $id);
    Mail::notify(message_recipients($id, $teamId, $sectionId), "New message in {$course['code']}",
        "There's a new message for you in {$course['code']}. Read it in RedLine:\n$link");
    flash('Message sent.');
    redirect($back);
});
