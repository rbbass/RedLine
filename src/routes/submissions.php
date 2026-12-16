<?php
declare(strict_types=1);
/** @var Router $router */

function submission_or_404(int $id): array
{
    return Db::one('SELECT * FROM submissions WHERE id = ?', [$id]) ?? abort(404, 'That submission doesn\'t exist.');
}

function next_rev_label(int $teamId, int $projectId): string
{
    $n = (int)Db::val('SELECT COUNT(*) FROM submissions WHERE team_id = ? AND project_id = ?', [$teamId, $projectId]);
    $label = '';
    do { $label = chr(65 + $n % 26) . $label; $n = intdiv($n, 26) - 1; } while ($n >= 0);
    return $label;
}

function submission_context(array $sub): array
{
    $team = Db::one('SELECT * FROM teams WHERE id = ?', [$sub['team_id']]);
    $project = Db::one('SELECT * FROM projects WHERE id = ?', [$sub['project_id']]);
    $course = Db::one('SELECT * FROM courses WHERE id = ?', [$team['course_id']]);
    return [$team, $project, $course];
}

$router->get('/teams/{tid}/projects/{pid}', function (int $tid, int $pid) {
    $team = team_or_404($tid);
    $access = Perm::requireTeam($team);
    $project = Db::one('SELECT * FROM projects WHERE id = ? AND course_id = ?', [$pid, $team['course_id']]) ?? abort(404, 'That project doesn\'t exist.');
    $course = course_or_404((int)$team['course_id']);
    $subs = Db::all('SELECT s.*, u.first_name, u.last_name,
            (SELECT COUNT(*) FROM documents d WHERE d.submission_id = s.id) AS doc_count,
            (SELECT COUNT(*) FROM markups m JOIN reviews r ON r.id = m.review_id WHERE r.submission_id = s.id AND r.released_at IS NOT NULL AND m.status = \'open\') AS open_items
        FROM submissions s LEFT JOIN users u ON u.id = s.submitted_by
        WHERE s.team_id = ? AND s.project_id = ? ORDER BY s.id DESC', [$tid, $pid]);
    $me = (int)Auth::user()['id'];
    $subs = array_values(array_filter($subs, function ($s) use ($access, $me) {
        if ($access === 'full') return true;
        if ($s['status'] === 'draft') return false;
        if ($access === 'staff') return true;
        return in_array($me, array_map('intval', json_decode((string)$s['member_snapshot'], true) ?: []), true);
    }));
    $draft = null;
    foreach ($subs as $s) if ($s['status'] === 'draft') { $draft = $s; break; }
    $draftDocs = $draft ? Db::all('SELECT * FROM documents WHERE submission_id = ? ORDER BY id', [$draft['id']]) : [];
    $canUpload = $access === 'full' && !$course['archived_at'] && !$team['archived_at'];
    render('submissions/folder', [
        'title' => $project['title'] . ' · ' . $team['name'], 'team' => $team, 'project' => $project, 'course' => $course,
        'access' => $access, 'subs' => $subs, 'draft' => $draft, 'draftDocs' => $draftDocs, 'canUpload' => $canUpload,
        'nextRev' => $draft ? $draft['rev'] : next_rev_label($tid, $pid),
        'docs' => json_decode((string)$project['required_docs'], true) ?: [],
    ]);
});

$router->post('/teams/{tid}/projects/{pid}/upload', function (int $tid, int $pid) {
    $team = team_or_404($tid);
    if (Perm::requireTeam($team) !== 'full') abort(403, 'Only current team members can upload.');
    Perm::requireNotArchived((int)$team['course_id']);
    Db::one('SELECT id FROM projects WHERE id = ? AND course_id = ?', [$pid, $team['course_id']]) ?? abort(404);
    $back = 'teams/' . $tid . '/projects/' . $pid;

    $files = Store::files('files');
    if (!$files) {
        $tooBig = empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
        flash($tooBig ? 'The upload was too large. Each file can be up to ' . config('max_upload_mb') . ' MB.' : 'Choose one or more PDF files to upload.', 'error');
        redirect($back);
    }
    $me = Auth::user();
    $stored = [];
    foreach ($files as $f) {
        $r = Store::savePdf($f);
        if (is_string($r)) flash($r, 'error'); else $stored[] = $r;
    }
    if (!$stored) redirect($back); // nothing valid: don't create an empty draft
    $draft = Db::one("SELECT * FROM submissions WHERE team_id = ? AND project_id = ? AND status = 'draft'", [$tid, $pid]);
    if (!$draft) {
        $rev = preg_replace('/[^A-Za-z0-9.\- ]/', '', post('rev')) ?: next_rev_label($tid, $pid);
        $id = Db::insert('submissions', ['project_id' => $pid, 'team_id' => $tid, 'rev' => mb_substr($rev, 0, 10),
            'note' => post('note'), 'status' => 'draft', 'created_by' => $me['id'], 'created_at' => now()]);
        $draft = submission_or_404($id);
    }
    foreach ($stored as $r) {
        Db::insert('documents', ['submission_id' => $draft['id'], 'filename' => $r['name'], 'storage_key' => $r['key'],
            'size' => $r['size'], 'sha256' => $r['sha256'], 'uploaded_by' => $me['id'], 'created_at' => now()]);
    }
    $saved = count($stored);
    if ($saved) {
        Audit::log('documents_uploaded', 'submission', (int)$draft['id'], (int)$team['course_id'], "$saved files");
        flash("$saved file" . ($saved > 1 ? 's' : '') . " added to the Rev {$draft['rev']} draft. Submit when the package is complete.");
    }
    redirect($back);
});

$router->post('/documents/{id}/delete', function (int $id) {
    $doc = Db::one('SELECT * FROM documents WHERE id = ?', [$id]) ?? abort(404);
    $sub = submission_or_404((int)$doc['submission_id']);
    if ($sub['status'] !== 'draft') abort(403, 'Files in a submitted revision can\'t be removed.');
    if (Perm::requireSubmission($sub) !== 'full') abort(403);
    Db::run('DELETE FROM documents WHERE id = ?', [$id]);
    Store::delete($doc['storage_key']);
    flash("{$doc['filename']} removed from the draft.");
    redirect('teams/' . $sub['team_id'] . '/projects/' . $sub['project_id']);
});

$router->post('/submissions/{id}/submit', function (int $id) {
    $sub = submission_or_404($id);
    if ($sub['status'] !== 'draft') abort(400, 'This revision was already submitted.');
    if (Perm::requireSubmission($sub) !== 'full') abort(403);
    [$team, $project, $course] = submission_context($sub);
    Perm::requireNotArchived((int)$course['id']);
    if (!Db::val('SELECT COUNT(*) FROM documents WHERE submission_id = ?', [$id])) {
        flash('Add at least one PDF before submitting.', 'error');
        redirect('teams/' . $team['id'] . '/projects/' . $project['id']);
    }
    $members = team_members((int)$team['id']);
    $snapshot = array_values(array_filter(array_map(fn($m) => $m['user_id'] ? (int)$m['user_id'] : null, $members)));
    $note = post('note');
    Db::run("UPDATE submissions SET status = 'submitted', submitted_by = ?, submitted_at = ?, member_snapshot = ?, note = COALESCE(NULLIF(?, ''), note) WHERE id = ?",
        [Auth::user()['id'], now(), json_encode($snapshot), $note, $id]);
    Audit::log('submitted', 'submission', $id, (int)$course['id']);
    $link = abs_url('submissions/' . $id);
    Mail::notify(course_staff((int)$course['id']), "{$team['name']} submitted {$project['title']} Rev {$sub['rev']}",
        "{$team['name']} submitted {$project['title']}, Rev {$sub['rev']}, for review:\n$link");
    Mail::notify(array_map(fn($m) => ['user_id' => $m['user_id'], 'email' => $m['email']], array_filter($members, fn($m) => $m['user_id'])),
        "Your team submitted {$project['title']} Rev {$sub['rev']}", "Your team's submission is waiting for review:\n$link");
    flash("Rev {$sub['rev']} submitted for review. Your team and the reviewers were notified.");
    redirect('teams/' . $team['id'] . '/projects/' . $project['id']);
});

// Every file download goes through here, after a permission check (SPEC §8).
$router->get('/files/{id}', function (int $id) {
    $doc = Db::one('SELECT * FROM documents WHERE id = ?', [$id]) ?? abort(404);
    $sub = submission_or_404((int)$doc['submission_id']);
    Perm::requireSubmission($sub);
    $path = Store::path($doc['storage_key']);
    if (!is_file($path)) abort(404, 'The file is missing from storage.');
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . (query('download') ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', $doc['filename']) . '"');
    header('Cache-Control: private, max-age=300');
    readfile($path);
    exit;
});
