<?php
declare(strict_types=1);
/** @var Router $router */

/**
 * Put a student on a team (or none). Old memberships are closed, not deleted, so the history of
 * who was on which team is kept (SPEC §5.2, step 6).
 */
function move_student(int $enrollmentId, ?int $teamId): bool
{
    $current = Db::one('SELECT tm.* FROM team_memberships tm JOIN teams t ON t.id = tm.team_id
                        WHERE tm.enrollment_id = ? AND tm.left_at IS NULL AND t.archived_at IS NULL', [$enrollmentId]);
    if ($current && (int)$current['team_id'] === $teamId) return false;
    if (!$current && $teamId === null) return false;
    Db::run('UPDATE team_memberships SET left_at = ? WHERE enrollment_id = ? AND left_at IS NULL', [now(), $enrollmentId]);
    if ($teamId) Db::insert('team_memberships', ['team_id' => $teamId, 'enrollment_id' => $enrollmentId, 'joined_at' => now()]);
    return true;
}

function team_or_404(int $id): array
{
    return Db::one('SELECT * FROM teams WHERE id = ?', [$id]) ?? abort(404, 'That team doesn\'t exist.');
}

$router->get('/courses/{id}/teams', function (int $id) {
    $course = course_or_404($id);
    $role = Perm::requireReviewer($id);
    $teams = Db::all('SELECT * FROM teams WHERE course_id = ? AND archived_at IS NULL ORDER BY name', [$id]);
    foreach ($teams as &$t) {
        $t['members'] = team_members((int)$t['id']);
        $t['past'] = Db::all('SELECT e.full_name, tm.joined_at, tm.left_at FROM team_memberships tm JOIN enrollments e ON e.id = tm.enrollment_id
                              WHERE tm.team_id = ? AND tm.left_at IS NOT NULL ORDER BY tm.left_at DESC', [$t['id']]);
        $t['sections'] = array_values(array_unique(array_filter(array_column($t['members'], 'section_label'))));
    }
    unset($t);
    $students = Db::all("SELECT e.*, s.label AS section_label,
            (SELECT tm.team_id FROM team_memberships tm JOIN teams t ON t.id = tm.team_id
             WHERE tm.enrollment_id = e.id AND tm.left_at IS NULL AND t.archived_at IS NULL) AS team_id
        FROM enrollments e LEFT JOIN sections s ON s.id = e.section_id
        WHERE e.course_id = ? AND e.role = 'student' AND e.dropped_at IS NULL
        ORDER BY s.label, COALESCE(e.sortable_name, e.full_name)", [$id]);
    render('courses/teams', ['title' => 'Teams · ' . $course['code'], 'course' => $course, 'role' => $role,
        'teams' => $teams, 'students' => $students, 'sections' => course_sections($id), 'wide' => true]);
});

$router->post('/courses/{id}/teams', function (int $id) {
    Perm::requireReviewer($id);
    Perm::requireNotArchived($id);
    $names = array_values(array_filter(array_map('trim', preg_split('/\R|,/', post('names')))));
    foreach ($names as $n) {
        $tid = Db::insert('teams', ['course_id' => $id, 'name' => mb_substr($n, 0, 60), 'created_at' => now()]);
        Audit::log('team_created', 'team', $tid, $id);
    }
    flash($names ? count($names) . ' team' . (count($names) > 1 ? 's' : '') . ' created.' : 'Enter at least one team name.', $names ? 'ok' : 'error');
    redirect('courses/' . $id . '/teams');
});

$router->post('/courses/{id}/teams/assign', function (int $id) {
    Perm::requireReviewer($id);
    Perm::requireNotArchived($id);
    $assign = $_POST['assign'] ?? [];
    if (!is_array($assign)) abort(400);
    $validTeams = array_map('intval', array_column(Db::all('SELECT id FROM teams WHERE course_id = ? AND archived_at IS NULL', [$id]), 'id'));
    $moved = Db::tx(function () use ($assign, $id, $validTeams) {
        $moved = 0;
        foreach ($assign as $eid => $tid) {
            $eid = (int)$eid; $tid = (int)$tid;
            if (!Db::val("SELECT 1 FROM enrollments WHERE id = ? AND course_id = ? AND role = 'student'", [$eid, $id])) continue;
            if ($tid && !in_array($tid, $validTeams, true)) continue;
            if (move_student($eid, $tid ?: null)) $moved++;
        }
        return $moved;
    });
    if ($moved) Audit::log('teams_assigned', 'course', $id, $id, "$moved changes");
    flash($moved ? "$moved team change" . ($moved > 1 ? 's' : '') . ' saved.' : 'No changes to save.');
    redirect('courses/' . $id . '/teams');
});

$router->post('/courses/{id}/teams/random', function (int $id) {
    Perm::requireReviewer($id);
    Perm::requireNotArchived($id);
    $size = max(2, min(8, (int)post('size', '4')));
    $scope = post('scope') === 'course' ? 'course' : 'section';
    $unassigned = Db::all("SELECT e.id, e.section_id, s.label FROM enrollments e LEFT JOIN sections s ON s.id = e.section_id
        WHERE e.course_id = ? AND e.role = 'student' AND e.dropped_at IS NULL
        AND NOT EXISTS (SELECT 1 FROM team_memberships tm JOIN teams t ON t.id = tm.team_id WHERE tm.enrollment_id = e.id AND tm.left_at IS NULL AND t.archived_at IS NULL)", [$id]);
    if (!$unassigned) { flash('Every student is already on a team.', 'error'); redirect('courses/' . $id . '/teams'); }
    $groups = [];
    foreach ($unassigned as $u) $groups[$scope === 'course' ? 'all' : ($u['label'] ?? 'none')][] = (int)$u['id'];
    $made = 0;
    Db::tx(function () use ($groups, $size, $id, $scope, &$made) {
        $n = (int)Db::val('SELECT COUNT(*) FROM teams WHERE course_id = ?', [$id]);
        foreach ($groups as $label => $ids) {
            shuffle($ids);
            $teamCount = max(1, (int)round(count($ids) / $size));
            $buckets = array_fill(0, $teamCount, []);
            foreach ($ids as $i => $eid) $buckets[$i % $teamCount][] = $eid; // balanced sizes
            foreach ($buckets as $b) {
                $n++;
                $name = 'Team ' . $n . ($scope === 'section' && $label !== 'none' ? " (Sec $label)" : '');
                $tid = Db::insert('teams', ['course_id' => $id, 'name' => $name, 'created_at' => now()]);
                foreach ($b as $eid) move_student($eid, $tid);
                $made++;
            }
        }
    });
    Audit::log('teams_generated', 'course', $id, $id, "$made teams of about $size");
    flash("$made random team" . ($made === 1 ? '' : 's') . ' created. Adjust them below if you need to.');
    redirect('courses/' . $id . '/teams');
});

$router->post('/courses/{id}/teams/csv', function (int $id) {
    Perm::requireReviewer($id);
    Perm::requireNotArchived($id);
    $files = Store::files('teams_csv');
    if (!$files || $files[0]['error'] !== UPLOAD_ERR_OK) { flash('Choose a CSV file with Email and Team columns.', 'error'); redirect('courses/' . $id . '/teams'); }
    $parsed = Roster::parse($files[0]['tmp_name']);
    if ($parsed['error']) { flash($parsed['error'], 'error'); redirect('courses/' . $id . '/teams'); }
    $moved = $missing = 0;
    Db::tx(function () use ($parsed, $id, &$moved, &$missing) {
        foreach ($parsed['rows'] as $r) {
            if ($r['team'] === '' || $r['email'] === '') continue;
            $eid = Db::val("SELECT id FROM enrollments WHERE course_id = ? AND email = ? AND role = 'student' AND dropped_at IS NULL", [$id, $r['email']]);
            if (!$eid) { $missing++; continue; }
            $tid = Db::val('SELECT id FROM teams WHERE course_id = ? AND name = ? AND archived_at IS NULL', [$id, $r['team']])
                ?: Db::insert('teams', ['course_id' => $id, 'name' => mb_substr($r['team'], 0, 60), 'created_at' => now()]);
            if (move_student((int)$eid, (int)$tid)) $moved++;
        }
    });
    Audit::log('teams_csv_imported', 'course', $id, $id, "$moved moved, $missing not on roster");
    flash("Teams updated from CSV: $moved students placed" . ($missing ? ", $missing emails not found on the roster" : '') . '.', $missing ? 'error' : 'ok');
    redirect('courses/' . $id . '/teams');
});

$router->post('/teams/{id}/rename', function (int $tid) {
    $team = team_or_404($tid);
    Perm::requireReviewer((int)$team['course_id']);
    $name = post('name');
    if ($name !== '') Db::run('UPDATE teams SET name = ? WHERE id = ?', [mb_substr($name, 0, 60), $tid]);
    flash('Team renamed.');
    redirect('courses/' . $team['course_id'] . '/teams');
});

$router->post('/teams/{id}/archive', function (int $tid) {
    $team = team_or_404($tid);
    Perm::requireReviewer((int)$team['course_id']);
    Db::run('UPDATE team_memberships SET left_at = ? WHERE team_id = ? AND left_at IS NULL', [now(), $tid]);
    Db::run('UPDATE teams SET archived_at = ? WHERE id = ?', [now(), $tid]);
    Audit::log('team_archived', 'team', $tid, (int)$team['course_id']);
    flash("{$team['name']} removed. Its members are unassigned; its past submissions are kept, and its former members can still read them.");
    redirect('courses/' . $team['course_id'] . '/teams');
});

// ---- Team page -----------------------------------------------------------------------------
$router->get('/teams/{id}', function (int $tid) {
    $team = team_or_404($tid);
    $access = Perm::requireTeam($team);
    $cid = (int)$team['course_id'];
    $course = course_or_404($cid);
    $projects = Db::all('SELECT p.*,
            (SELECT s.status FROM submissions s WHERE s.project_id = p.id AND s.team_id = ? ORDER BY s.id DESC LIMIT 1) AS status,
            (SELECT s.rev FROM submissions s WHERE s.project_id = p.id AND s.team_id = ? AND s.status != \'draft\' ORDER BY s.id DESC LIMIT 1) AS rev
        FROM projects p WHERE p.course_id = ? ORDER BY p.due_at IS NULL, p.due_at', [$tid, $tid, $cid]);
    $sectionIds = array_filter(array_column(team_members($tid), 'section_id'));
    $secIn = $sectionIds ? implode(',', array_map('intval', $sectionIds)) : '0';
    $messages = Db::all("SELECT m.*, u.first_name, u.last_name FROM messages m JOIN users u ON u.id = m.author_id
        WHERE m.course_id = ? AND (m.team_id = ? OR (m.team_id IS NULL AND (m.section_id IS NULL OR m.section_id IN ($secIn))))
        ORDER BY m.id DESC LIMIT 30", [$cid, $tid]);
    $activity = Db::all("SELECT 'submitted' AS kind, s.submitted_at AS at, s.rev, p.title, s.id AS sid, u.first_name || ' ' || u.last_name AS who
            FROM submissions s JOIN projects p ON p.id = s.project_id JOIN users u ON u.id = s.submitted_by
            WHERE s.team_id = ? AND s.submitted_at IS NOT NULL
        UNION ALL
        SELECT 'released', r.released_at, s.rev, p.title, s.id, u.first_name || ' ' || u.last_name
            FROM reviews r JOIN submissions s ON s.id = r.submission_id JOIN projects p ON p.id = s.project_id JOIN users u ON u.id = r.reviewer_id
            WHERE s.team_id = ? AND r.released_at IS NOT NULL
        ORDER BY at DESC LIMIT 15", [$tid, $tid]);
    render('teams/show', ['title' => $team['name'] . ' · ' . $course['code'], 'team' => $team, 'course' => $course,
        'access' => $access, 'members' => team_members($tid), 'projects' => $projects, 'messages' => $messages, 'activity' => $activity]);
});
