<?php
declare(strict_types=1);
/** @var Router $router */

// ---- Review queue --------------------------------------------------------------------------
$router->get('/reviews', function () {
    $me = Auth::require();
    $courses = Db::all("SELECT c.* FROM courses c JOIN enrollments e ON e.course_id = c.id
                        WHERE e.user_id = ? AND e.role IN ('instructor','ta') AND e.dropped_at IS NULL ORDER BY c.code", [$me['id']]);
    if (!$courses) abort(403, 'The review queue is for instructors and TAs.');
    $courseIds = array_map('intval', array_column($courses, 'id'));
    $f = ['course' => (int)query('course'), 'section' => (int)query('section'), 'project' => (int)query('project'), 'status' => query('status', 'waiting')];
    $where = ['t.course_id IN (' . implode(',', $courseIds) . ')', "s.status != 'draft'"];
    $params = [];
    if ($f['course'] && in_array($f['course'], $courseIds, true)) { $where[] = 't.course_id = ?'; $params[] = $f['course']; }
    if ($f['project']) { $where[] = 's.project_id = ?'; $params[] = $f['project']; }
    if ($f['section']) {
        $where[] = 'EXISTS (SELECT 1 FROM team_memberships tm JOIN enrollments e ON e.id = tm.enrollment_id
                    WHERE tm.team_id = t.id AND tm.left_at IS NULL AND e.section_id = ?)';
        $params[] = $f['section'];
    }
    $statusSql = ['waiting' => "s.status IN ('submitted','in_review')", 'returned' => "s.status = 'returned'", 'approved' => "s.status = 'approved'", 'all' => '1'];
    $where[] = $statusSql[$f['status']] ?? $statusSql['waiting'];
    $rows = Db::all('SELECT s.*, t.name AS team_name, p.title AS project_title, p.due_at, c.code, c.id AS course_id,
            (SELECT COUNT(*) FROM submissions s2 WHERE s2.team_id = s.team_id AND s2.project_id = s.project_id AND s2.id < s.id AND s2.status != \'draft\') AS earlier,
            (SELECT GROUP_CONCAT(u.first_name, \', \') FROM reviews r JOIN users u ON u.id = r.reviewer_id WHERE r.submission_id = s.id) AS reviewers
        FROM submissions s JOIN teams t ON t.id = s.team_id JOIN projects p ON p.id = s.project_id JOIN courses c ON c.id = t.course_id
        WHERE ' . implode(' AND ', $where) . ' ORDER BY s.submitted_at ASC LIMIT 300', $params);
    $sections = $f['course'] ? course_sections($f['course']) : [];
    $projects = $f['course'] ? Db::all('SELECT id, title FROM projects WHERE course_id = ? ORDER BY title', [$f['course']]) : [];
    render('reviews/queue', ['title' => 'Review queue · RedLine', 'courses' => $courses, 'rows' => $rows,
        'f' => $f, 'sections' => $sections, 'projects' => $projects]);
});

// ---- Viewer page ---------------------------------------------------------------------------
$router->get('/submissions/{id}', function (int $id) {
    $sub = submission_or_404($id);
    $access = Perm::requireSubmission($sub);
    [$team, $project, $course] = submission_context($sub);
    $docs = Db::all('SELECT * FROM documents WHERE submission_id = ? ORDER BY id', [$id]);
    $revisions = Db::all("SELECT id, rev, status FROM submissions WHERE team_id = ? AND project_id = ? AND status != 'draft' ORDER BY id", [$team['id'], $project['id']]);
    render('reviews/viewer', ['title' => "{$project['title']} Rev {$sub['rev']} · {$team['name']}", 'sub' => $sub,
        'team' => $team, 'project' => $project, 'course' => $course, 'access' => $access, 'docs' => $docs,
        'revisions' => $revisions, 'wide' => true, 'bodyClass' => 'viewer-page']);
});

$router->post('/reviews/{id}/release', function (int $id) {
    $review = Db::one('SELECT * FROM reviews WHERE id = ?', [$id]) ?? abort(404);
    $sub = submission_or_404((int)$review['submission_id']);
    [$team, $project, $course] = submission_context($sub);
    Perm::requireReviewer((int)$course['id']);
    Perm::requireNotArchived((int)$course['id']);
    if ((int)$review['reviewer_id'] !== (int)Auth::user()['id']) abort(403, 'You can only release your own review.');
    if ($review['released_at']) abort(400, 'This review was already released.');
    $disp = post('disposition');
    if (!isset(DISPOSITION_LABELS[$disp])) { flash('Choose a disposition before releasing the review.', 'error'); redirect('submissions/' . $sub['id'] . '#release'); }
    Db::run('UPDATE reviews SET disposition = ?, summary = ?, released_at = ? WHERE id = ?', [$disp, post('summary'), now(), $id]);
    Db::run('UPDATE submissions SET status = ? WHERE id = ?', [$disp === 'approved' ? 'approved' : 'returned', $sub['id']]);
    Audit::log('review_released', 'review', $id, (int)$course['id'], $disp);
    $members = Db::all('SELECT e.user_id, u.email FROM team_memberships tm JOIN enrollments e ON e.id = tm.enrollment_id
                        JOIN users u ON u.id = e.user_id WHERE tm.team_id = ? AND tm.left_at IS NULL', [$team['id']]);
    Mail::notify($members, "Review released: {$project['title']} Rev {$sub['rev']}",
        "A reviewer released redlines for {$project['title']}, Rev {$sub['rev']}. Read them and respond to each item in RedLine:\n" . abs_url('submissions/' . $sub['id']));
    flash('Review released to ' . $team['name'] . '. The team was notified.');
    redirect('submissions/' . $sub['id']);
});

// ---- JSON API used by the viewer -----------------------------------------------------------
function api_body(): array
{
    $data = json_decode((string)file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function api_markup(int $id): array
{
    $m = Db::one('SELECT m.*, r.reviewer_id, r.released_at, r.submission_id FROM markups m JOIN reviews r ON r.id = m.review_id WHERE m.id = ?', [$id]);
    return $m ?? abort(404, 'That item doesn\'t exist.');
}

/** Validate markup geometry: page-relative numbers only, bounded size. */
function clean_geometry(string $tool, mixed $g): ?array
{
    if (!is_array($g)) return null;
    $num = fn($v) => is_int($v) || is_float($v) ? max(-0.05, min(1.05, (float)$v)) : null;
    switch ($tool) {
        case 'pen':
            $pts = $g['points'] ?? null;
            if (!is_array($pts) || count($pts) < 2 || count($pts) > 3000) return null;
            $out = [];
            foreach ($pts as $p) {
                if (!is_array($p) || count($p) !== 2) return null;
                [$x, $y] = [$num($p[0]), $num($p[1])];
                if ($x === null || $y === null) return null;
                $out[] = [round($x, 5), round($y, 5)];
            }
            return ['points' => $out];
        case 'rect': case 'cloud':
            $r = [];
            foreach (['x', 'y', 'w', 'h'] as $k) { $r[$k] = $num($g[$k] ?? null); if ($r[$k] === null) return null; }
            return ($r['w'] > 0.002 && $r['h'] > 0.002) ? $r : null;
        case 'arrow':
            $r = [];
            foreach (['x1', 'y1', 'x2', 'y2'] as $k) { $r[$k] = $num($g[$k] ?? null); if ($r[$k] === null) return null; }
            return $r;
        case 'pin':
            $r = ['x' => $num($g['x'] ?? null), 'y' => $num($g['y'] ?? null)];
            return $r['x'] === null || $r['y'] === null ? null : $r;
    }
    return null;
}

function viewer_state(array $sub, string $access): array
{
    [$team, $project, $course] = submission_context($sub);
    $me = Auth::user();
    $isStaff = $access === 'staff';
    $reviews = Db::all('SELECT r.*, u.first_name, u.last_name FROM reviews r JOIN users u ON u.id = r.reviewer_id
                        WHERE r.submission_id = ? ' . ($isStaff ? '' : 'AND r.released_at IS NOT NULL') . ' ORDER BY r.released_at IS NULL, r.released_at, r.id', [$sub['id']]);
    $staffIds = array_map('intval', array_column(Db::all("SELECT user_id FROM enrollments WHERE course_id = ? AND role IN ('instructor','ta') AND user_id IS NOT NULL", [$course['id']]), 'user_id'));
    $out = [];
    foreach ($reviews as $r) {
        $markups = Db::all('SELECT * FROM markups WHERE review_id = ? ORDER BY number', [$r['id']]);
        foreach ($markups as &$m) {
            $m['geometry'] = json_decode($m['geometry'], true);
            $m['comments'] = array_map(fn($c) => [
                'id' => (int)$c['id'], 'author' => $c['first_name'] . ' ' . $c['last_name'], 'initials' => initials($c['first_name'], $c['last_name']),
                'is_staff' => in_array((int)$c['author_id'], $staffIds, true), 'body' => $c['body'], 'response' => $c['response'],
                'created_at' => fmt_time($c['created_at']), 'mine' => (int)$c['author_id'] === (int)$me['id'],
            ], Db::all('SELECT c.*, u.first_name, u.last_name FROM comments c JOIN users u ON u.id = c.author_id WHERE c.markup_id = ? ORDER BY c.id', [$m['id']]));
            foreach (['id', 'review_id', 'document_id', 'page', 'number'] as $k) $m[$k] = (int)$m[$k];
        }
        unset($m);
        $out[] = [
            'id' => (int)$r['id'], 'reviewer' => $r['first_name'] . ' ' . $r['last_name'], 'initials' => initials($r['first_name'], $r['last_name']),
            'mine' => (int)$r['reviewer_id'] === (int)$me['id'], 'released_at' => $r['released_at'] ? fmt_time($r['released_at']) : null,
            'disposition' => $r['disposition'], 'disposition_label' => DISPOSITION_LABELS[$r['disposition']] ?? null,
            'summary' => $r['summary'], 'markups' => $markups,
        ];
    }
    $archived = (bool)$course['archived_at'];
    return [
        'submission' => ['id' => (int)$sub['id'], 'rev' => $sub['rev'], 'status' => $sub['status'], 'status_label' => STATUS_LABELS[$sub['status']]],
        'me' => ['id' => (int)$me['id'], 'access' => $access, 'initials' => initials($me['first_name'], $me['last_name']),
                 'canReview' => $isStaff && !$archived, 'canRespond' => $access === 'full' && !$archived,
                 'canComment' => ($isStaff || $access === 'full') && !$archived],
        'documents' => array_map(fn($d) => ['id' => (int)$d['id'], 'filename' => $d['filename'], 'url' => url('files/' . $d['id'])],
            Db::all('SELECT * FROM documents WHERE submission_id = ? ORDER BY id', [$sub['id']])),
        'reviews' => $out,
        'dispositions' => DISPOSITION_LABELS,
        'responses' => RESPONSE_LABELS,
    ];
}

$router->get('/api/submissions/{id}', function (int $id) {
    $sub = submission_or_404($id);
    json_out(viewer_state($sub, Perm::requireSubmission($sub)));
});

/** Get or create the signed-in reviewer's draft review for a submission. */
$router->post('/api/submissions/{id}/review', function (int $id) {
    $sub = submission_or_404($id);
    if (Perm::requireSubmission($sub) !== 'staff') abort(403, 'Only reviewers can add redlines.');
    [, , $course] = submission_context($sub);
    Perm::requireNotArchived((int)$course['id']);
    $me = Auth::user();
    $review = Db::one('SELECT * FROM reviews WHERE submission_id = ? AND reviewer_id = ?', [$id, $me['id']]);
    if (!$review) {
        $rid = Db::insert('reviews', ['submission_id' => $id, 'reviewer_id' => $me['id'], 'created_at' => now()]);
        if ($sub['status'] === 'submitted') Db::run("UPDATE submissions SET status = 'in_review' WHERE id = ?", [$id]);
        Audit::log('review_started', 'review', $rid, (int)$course['id']);
    }
    json_out(viewer_state(submission_or_404($id), 'staff'));
});

$router->post('/api/reviews/{id}/markups', function (int $id) {
    $review = Db::one('SELECT * FROM reviews WHERE id = ?', [$id]) ?? abort(404);
    $sub = submission_or_404((int)$review['submission_id']);
    if (Perm::requireSubmission($sub) !== 'staff' || (int)$review['reviewer_id'] !== (int)Auth::user()['id']) abort(403, 'You can only add to your own review.');
    if ($review['released_at']) abort(400, 'This review was already released, so it can\'t be changed.');
    [, , $course] = submission_context($sub);
    Perm::requireNotArchived((int)$course['id']);
    $in = api_body();
    $tool = (string)($in['tool'] ?? '');
    $pen = (string)($in['pen'] ?? '');
    $geometry = clean_geometry($tool, $in['geometry'] ?? null);
    $docId = (int)($in['document_id'] ?? 0);
    $page = (int)($in['page'] ?? 0);
    if (!in_array($pen, ['red', 'yellow', 'blue'], true) || !$geometry || $page < 1 || $page > 2000) abort(400, 'That markup couldn\'t be saved.');
    if (!Db::val('SELECT 1 FROM documents WHERE id = ? AND submission_id = ?', [$docId, $sub['id']])) abort(400, 'Unknown document.');
    $number = (int)Db::val('SELECT COALESCE(MAX(number), 0) + 1 FROM markups WHERE review_id = ?', [$id]);
    $mid = Db::insert('markups', ['review_id' => $id, 'document_id' => $docId, 'page' => $page, 'pen' => $pen, 'tool' => $tool,
        'geometry' => json_encode($geometry), 'text' => mb_substr(trim((string)($in['text'] ?? '')), 0, 2000), 'number' => $number, 'created_at' => now()]);
    json_out(['id' => $mid, 'state' => viewer_state($sub, 'staff')]);
});

$router->post('/api/markups/{id}/update', function (int $id) {
    $m = api_markup($id);
    $sub = submission_or_404((int)$m['submission_id']);
    if (Perm::requireSubmission($sub) !== 'staff' || (int)$m['reviewer_id'] !== (int)Auth::user()['id'] || $m['released_at']) abort(403, 'This item can\'t be edited.');
    $in = api_body();
    Db::run('UPDATE markups SET text = ? WHERE id = ?', [mb_substr(trim((string)($in['text'] ?? '')), 0, 2000), $id]);
    json_out(['state' => viewer_state($sub, 'staff')]);
});

$router->post('/api/markups/{id}/delete', function (int $id) {
    $m = api_markup($id);
    $sub = submission_or_404((int)$m['submission_id']);
    if (Perm::requireSubmission($sub) !== 'staff' || (int)$m['reviewer_id'] !== (int)Auth::user()['id'] || $m['released_at']) abort(403, 'This item can\'t be deleted.');
    Db::tx(function () use ($m, $id) {
        Db::run('DELETE FROM markups WHERE id = ?', [$id]);
        Db::run('UPDATE markups SET number = number - 1 WHERE review_id = ? AND number > ?', [$m['review_id'], $m['number']]);
    });
    json_out(['state' => viewer_state($sub, 'staff')]);
});

$router->post('/api/markups/{id}/comments', function (int $id) {
    $m = api_markup($id);
    $sub = submission_or_404((int)$m['submission_id']);
    $access = Perm::requireSubmission($sub);
    [, , $course] = submission_context($sub);
    Perm::requireNotArchived((int)$course['id']);
    if ($access === 'read') abort(403, 'You can read this, but only the current team can reply.');
    if ($access === 'full' && !$m['released_at']) abort(404);
    $in = api_body();
    $body = mb_substr(trim((string)($in['body'] ?? '')), 0, 4000);
    $response = $access === 'full' ? (string)($in['response'] ?? '') : '';
    if ($response !== '' && !isset(RESPONSE_LABELS[$response])) abort(400, 'Unknown response.');
    if ($response === 'disagree' && $body === '') abort(422, 'Explain why you disagree.');
    if ($body === '' && $response === '') abort(422, 'Write a reply or choose a response.');
    Db::insert('comments', ['markup_id' => $id, 'author_id' => Auth::user()['id'], 'body' => $body !== '' ? $body : RESPONSE_LABELS[$response] . '.',
        'response' => $response ?: null, 'created_at' => now()]);
    if ($response) Db::run('UPDATE markups SET team_response = ? WHERE id = ?', [$response, $id]);
    json_out(['state' => viewer_state($sub, $access)]);
});

$router->post('/api/markups/{id}/status', function (int $id) {
    $m = api_markup($id);
    $sub = submission_or_404((int)$m['submission_id']);
    if (Perm::requireSubmission($sub) !== 'staff') abort(403, 'Only reviewers can close items.');
    $status = (string)(api_body()['status'] ?? '');
    if (!in_array($status, ['open', 'closed'], true)) abort(400);
    Db::run('UPDATE markups SET status = ? WHERE id = ?', [$status, $id]);
    json_out(['state' => viewer_state($sub, 'staff')]);
});
