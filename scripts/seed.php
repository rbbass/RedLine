<?php
declare(strict_types=1);
// Creates a demo course so the prototype can be tried end to end.
//   php scripts/seed.php          (only if the database is empty)
//   php scripts/seed.php --reset  (deletes the database and uploads first)
//
// Every demo account uses this password (or use /dev/accounts to switch without one):
const DEMO_PASSWORD = 'RedLine-demo-2026';

if (in_array('--reset', $argv, true)) {
    $root = dirname(__DIR__);
    foreach (['/storage/redline.sqlite', '/storage/redline.sqlite-wal', '/storage/redline.sqlite-shm', '/storage/mail.log'] as $f) {
        if (is_file($root . $f)) unlink($root . $f);
    }
    if (is_dir($root . '/storage/uploads')) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/storage/uploads', FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

if ((int)Db::val('SELECT COUNT(*) FROM users') > 0) {
    echo "Database already has data; nothing seeded. Use --reset to start over.\n";
    exit(0);
}

/** A small but realistic engineering drawing: border, title block, part views and dimensions. */
function demo_pdf(string $title, string $dwgNo, string $rev, bool $fixed = false): string
{
    $W = 792; $H = 612; // 11 x 8.5 in, landscape
    $s = "1 w 0 0 0 RG\n";
    $s .= "18 18 756 576 re S\n24 24 744 564 re S\n";                         // border
    $s .= "528 24 240 96 re S\n528 72 m 768 72 l S\n528 48 m 768 48 l S\n648 24 m 648 72 l S\n"; // title block
    $txt = function (float $x, float $y, float $size, string $t) {
        $t = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $t);
        return "BT /F1 $size Tf $x $y Td ($t) Tj ET\n";
    };
    $s .= $txt(536, 100, 13, $title) . $txt(536, 84, 8, 'PORTLAND STATE UNIVERSITY - MECHANICAL & MATERIALS ENG.');
    $s .= $txt(536, 56, 8, "DWG NO. $dwgNo") . $txt(656, 56, 8, "REV $rev") . $txt(536, 32, 8, 'SCALE 1:1   UNITS: mm') . $txt(656, 32, 8, 'SHEET 1 OF 1');
    // front view: L-bracket
    $s .= "2 w\n100 200 m 100 460 l 160 460 l 160 260 l 400 260 l 400 200 l h S\n";
    // holes (circles drawn with Bezier curves)
    $circle = function (float $cx, float $cy, float $r) {
        $k = 0.5523 * $r;
        return sprintf("%.1f %.1f m %.1f %.1f %.1f %.1f %.1f %.1f c %.1f %.1f %.1f %.1f %.1f %.1f c %.1f %.1f %.1f %.1f %.1f %.1f c %.1f %.1f %.1f %.1f %.1f %.1f c S\n",
            $cx + $r, $cy, $cx + $r, $cy + $k, $cx + $k, $cy + $r, $cx, $cy + $r, $cx - $k, $cy + $r, $cx - $r, $cy + $k, $cx - $r, $cy,
            $cx - $r, $cy - $k, $cx - $k, $cy - $r, $cx, $cy - $r, $cx + $k, $cy - $r, $cx + $r, $cy - $k, $cx + $r, $cy);
    };
    $s .= "1.2 w\n" . $circle(130, 400, 12) . $circle(340, 230, 12);
    // centerlines
    $s .= "0.5 w [6 3 1 3] 0 d\n110 400 m 150 400 l S\n130 380 m 130 420 l S\n320 230 m 360 230 l S\n340 210 m 340 250 l S\n[] 0 d\n";
    // dimensions
    $s .= "0.6 w\n100 170 m 400 170 l S\n100 165 m 100 195 l S\n400 165 m 400 195 l S\n" . $txt(235, 174, 9, '150');
    $s .= "70 200 m 70 460 l S\n65 200 m 95 200 l S\n65 460 m 95 460 l S\n" . $txt(50, 325, 9, '130');
    $s .= $txt(150, 420, 9, $fixed ? '2X %%12 THRU +/-0.1' : '2X %%12 THRU');
    $s .= $txt(410, 228, 9, '30');
    // side view
    $s .= "2 w\n470 200 m 470 460 l 500 460 l 500 200 l h S\n";
    $s .= $txt(100, 520, 11, 'NOTES:') . $txt(100, 505, 9, '1. MATERIAL: 6061-T6 ALUMINUM') . $txt(100, 492, 9, '2. BREAK ALL SHARP EDGES');
    if ($fixed) $s .= $txt(100, 479, 9, '3. GENERAL TOLERANCE +/-0.2 UNLESS NOTED');
    $s = str_replace('%%', 'DIA ', $s);

    $objs = [];
    $objs[] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objs[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
    $objs[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $W $H] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>";
    $objs[] = '<< /Length ' . strlen($s) . " >>\nstream\n" . $s . "endstream";
    $objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objs as $i => $o) { $offsets[] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n$o\nendobj\n"; }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $off) $pdf .= sprintf("%010d 00000 n \n", $off);
    $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    return $pdf;
}

function store_demo_pdf(int $submissionId, string $filename, string $bytes, int $uploader): void
{
    $tmp = tempnam(sys_get_temp_dir(), 'rl');
    file_put_contents($tmp, $bytes);
    $r = Store::savePdf(['name' => $filename, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($bytes)]);
    if (is_file($tmp)) unlink($tmp);
    if (is_string($r)) throw new RuntimeException($r);
    Db::insert('documents', ['submission_id' => $submissionId, 'filename' => $r['name'], 'storage_key' => $r['key'],
        'size' => $r['size'], 'sha256' => $r['sha256'], 'uploaded_by' => $uploader, 'created_at' => now()]);
}

$ago = fn(int $hours) => gmdate('Y-m-d H:i:s', time() - $hours * 3600);
$user = function (string $first, string $last, string $email, array $extra = []) {
    return Auth::createUser($extra + ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'password' => DEMO_PASSWORD,
        'role' => 'student', 'instructor_status' => 'none'], true);
};

Db::tx(function () use ($user, $ago) {
    $admin = $user('Avery', 'Admin', 'demo-admin@pdx.edu', ['is_admin' => 1, 'instructor_status' => 'approved']);
    $prof = $user('Morgan', 'Lee', 'demo-instructor@pdx.edu', ['instructor_status' => 'approved']);
    $ta = $user('Riley', 'Chen', 'demo-ta@pdx.edu');
    $user('Casey', 'Newfaculty', 'demo-newfaculty@pdx.edu', ['instructor_status' => 'pending']);

    $course = Db::insert('courses', ['code' => 'ME 491', 'title' => 'Engineering Design Capstone', 'term' => 'Winter 2027', 'created_by' => $prof, 'created_at' => $ago(240)]);
    $s1 = Db::insert('sections', ['course_id' => $course, 'label' => '001']);
    $s2 = Db::insert('sections', ['course_id' => $course, 'label' => '002']);
    Db::insert('enrollments', ['course_id' => $course, 'user_id' => $prof, 'email' => 'demo-instructor@pdx.edu', 'full_name' => 'Morgan Lee', 'role' => 'instructor', 'created_at' => $ago(240)]);
    Db::insert('enrollments', ['course_id' => $course, 'user_id' => $ta, 'email' => 'demo-ta@pdx.edu', 'full_name' => 'Riley Chen', 'role' => 'ta', 'created_at' => $ago(240)]);

    // Students: the first seven have accounts; the eighth is on the roster but hasn't signed up.
    $students = [
        ['Jamie', 'Ortiz', $s1], ['Taylor', 'Nguyen', $s1], ['Quinn', 'Brooks', $s1], ['Drew', 'Kim', $s1],
        ['Skyler', 'Haddad', $s2], ['Rowan', 'Silva', $s2], ['Emerson', 'Patel', $s2], ['Harper', 'Jones', $s2],
    ];
    $enr = []; $uid = [];
    foreach ($students as $i => [$first, $last, $sec]) {
        $email = 'demo-student' . ($i + 1) . '@pdx.edu';
        $uid[$i] = $i < 7 ? $user($first, $last, $email) : null;
        $enr[$i] = Db::insert('enrollments', ['course_id' => $course, 'user_id' => $uid[$i], 'email' => $email, 'full_name' => "$first $last",
            'sortable_name' => "$last, $first", 'canvas_user_id' => (string)(90000 + $i), 'sis_id' => (string)(900000100 + $i),
            'section_id' => $sec, 'role' => 'student', 'created_at' => $ago(230)]);
    }

    $alpha = Db::insert('teams', ['course_id' => $course, 'name' => 'Team Alpha', 'created_at' => $ago(220)]);
    $bravo = Db::insert('teams', ['course_id' => $course, 'name' => 'Team Bravo', 'created_at' => $ago(220)]);
    $charlie = Db::insert('teams', ['course_id' => $course, 'name' => 'Team Charlie (mixed sections)', 'created_at' => $ago(220)]);
    $join = fn($team, $e, $at, $left = null) => Db::insert('team_memberships', ['team_id' => $team, 'enrollment_id' => $e, 'joined_at' => $at, 'left_at' => $left]);
    foreach ([0, 1, 2] as $i) $join($alpha, $enr[$i], $ago(220));
    $join($alpha, $enr[3], $ago(220), $ago(20));   // Drew moved from Alpha to Bravo after Rev A
    $join($bravo, $enr[3], $ago(20));
    foreach ([4, 5] as $i) $join($bravo, $enr[$i], $ago(220));
    foreach ([6, 7] as $i) $join($charlie, $enr[$i], $ago(220));
    $join($charlie, $enr[2], $ago(220), $ago(200)); // a short-lived early assignment, kept as history

    $p1 = Db::insert('projects', ['course_id' => $course, 'title' => 'P1: Mounting Bracket', 'instructions' => 'Submit a fully dimensioned detail drawing of the mounting bracket, with a title block, per the drafting standard handout.',
        'due_at' => $ago(-24 * 5), 'required_docs' => json_encode(['Detail drawing']), 'created_at' => $ago(210)]);
    Db::insert('projects', ['course_id' => $course, 'title' => 'P2: Gearbox Assembly', 'instructions' => 'Assembly drawing with balloons and a bill of materials, plus detail drawings of every custom part.',
        'due_at' => $ago(-24 * 30), 'required_docs' => json_encode(['Assembly drawing', 'Detail drawings', 'BOM']), 'created_at' => $ago(200)]);

    // Team Alpha, Rev A: submitted, reviewed by the TA, released, with student replies.
    $subA = Db::insert('submissions', ['project_id' => $p1, 'team_id' => $alpha, 'rev' => 'A', 'note' => 'First pass at the bracket. Not sure about the hole callout.',
        'status' => 'returned', 'created_by' => $uid[0], 'submitted_by' => $uid[0], 'submitted_at' => $ago(72),
        'member_snapshot' => json_encode([$uid[0], $uid[1], $uid[2], $uid[3]]), 'created_at' => $ago(80)]);
    store_demo_pdf($subA, 'P1-bracket-detail.pdf', demo_pdf('MOUNTING BRACKET', 'ME491-P1-01', 'A'), $uid[0]);
    $docA = (int)Db::val('SELECT id FROM documents WHERE submission_id = ?', [$subA]);
    $rev = Db::insert('reviews', ['submission_id' => $subA, 'reviewer_id' => $ta, 'disposition' => 'revise_resubmit',
        'summary' => 'Good start. Fix the hole tolerance, remove the duplicate dimension and add a general tolerance note, then resubmit as Rev B.',
        'released_at' => $ago(48), 'created_at' => $ago(60)]);
    $mk = function (int $n, string $pen, string $tool, array $g, string $text, string $status = 'open', ?string $resp = null) use ($rev, $docA, $ago) {
        return Db::insert('markups', ['review_id' => $rev, 'document_id' => $docA, 'page' => 1, 'pen' => $pen, 'tool' => $tool,
            'geometry' => json_encode($g), 'text' => $text, 'number' => $n, 'status' => $status, 'team_response' => $resp, 'created_at' => $ago(55)]);
    };
    $m1 = $mk(1, 'red', 'cloud', ['x' => 0.175, 'y' => 0.27, 'w' => 0.2, 'h' => 0.06], 'Add a tolerance to the hole callout: 2X Ø12 THRU ±0.1.', 'open', 'fixed');
    $m2 = $mk(2, 'yellow', 'rect', ['x' => 0.505, 'y' => 0.6, 'w' => 0.04, 'h' => 0.04], 'Delete this "30": it duplicates a dimension that is already implied.', 'open', 'disagree');
    $mk(3, 'blue', 'arrow', ['x1' => 0.62, 'y1' => 0.2, 'x2' => 0.62, 'y2' => 0.33], 'Is the side view needed? Consider a section view instead.');
    $mk(4, 'red', 'pen', ['points' => [[0.13, 0.13], [0.2, 0.125], [0.3, 0.13], [0.38, 0.128]]], 'Add note 3: GENERAL TOLERANCE ±0.2 UNLESS NOTED.', 'open', 'will_fix');
    $c = fn($m, $author, $body, $resp, $h) => Db::insert('comments', ['markup_id' => $m, 'author_id' => $author, 'body' => $body, 'response' => $resp, 'created_at' => $ago($h)]);
    $c($m1, $uid[0], 'Added ±0.1 in Rev B.', 'fixed', 30);
    $c($m2, $uid[1], 'We think the 30 is needed to locate the second hole from the edge.', 'disagree', 28);
    $c($m2, $ta, 'Fair point. Keep it, but dimension both holes from the same datum.', null, 26);

    // Team Bravo, Rev A: submitted and waiting for review.
    $subB = Db::insert('submissions', ['project_id' => $p1, 'team_id' => $bravo, 'rev' => 'A', 'note' => null,
        'status' => 'submitted', 'created_by' => $uid[4], 'submitted_by' => $uid[4], 'submitted_at' => $ago(10),
        'member_snapshot' => json_encode([$uid[3], $uid[4], $uid[5]]), 'created_at' => $ago(12)]);
    store_demo_pdf($subB, 'Bravo-bracket.pdf', demo_pdf('BRACKET, MOUNTING', 'ME491-P1-B', 'A'), $uid[4]);

    // A message to every team.
    Db::insert('messages', ['course_id' => $course, 'author_id' => $prof, 'body' => "Welcome to RedLine! Upload P1 as a PDF and submit it when your team agrees it's ready.\nRemember: red = add, yellow = delete, blue = comment.", 'created_at' => $ago(200)]);
});

// A spare drawing for trying the upload flow.
file_put_contents(config('storage') . '/demo-rev-B.pdf', demo_pdf('MOUNTING BRACKET', 'ME491-P1-01', 'B', true));

echo "Seeded the demo course ME 491. Demo password: " . DEMO_PASSWORD . "\n";
echo "Accounts: demo-admin, demo-instructor, demo-ta, demo-student1..7, demo-newfaculty (all @pdx.edu).\n";
echo "A Rev B drawing to try uploading is at storage/demo-rev-B.pdf.\n";
