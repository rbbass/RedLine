<?php
declare(strict_types=1);

/**
 * The single place that decides who may see what (SPEC §8). Every route that touches class data
 * calls one of the require* methods before reading it.
 */
final class Perm
{
    /** Active enrollment of the signed-in user in a course, or null. */
    public static function enrollment(int $courseId): ?array
    {
        $u = Auth::user();
        if (!$u) return null;
        static $cache = [];
        $key = $u['id'] . ':' . $courseId;
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = Db::one('SELECT * FROM enrollments WHERE course_id = ? AND user_id = ? AND dropped_at IS NULL',
                [$courseId, $u['id']]);
        }
        return $cache[$key];
    }

    public static function role(int $courseId): ?string { return self::enrollment($courseId)['role'] ?? null; }

    public static function isReviewer(int $courseId): bool
    {
        return in_array(self::role($courseId), ['instructor', 'ta'], true) || self::adminAccess($courseId);
    }

    public static function isInstructor(int $courseId): bool { return self::role($courseId) === 'instructor'; }

    /** An admin who has given a reason for opening this course's data during this session. */
    public static function adminAccess(int $courseId): bool
    {
        $u = Auth::user();
        return $u && $u['is_admin'] && isset($_SESSION['admin_access'][$courseId]) && self::role($courseId) === null;
    }

    /**
     * Require any access to a course. Returns 'instructor' | 'ta' | 'student' | 'admin'.
     * Admin access is logged on every page (SPEC §3).
     */
    public static function requireCourse(int $courseId): string
    {
        $u = Auth::require();
        $course = Db::one('SELECT id FROM courses WHERE id = ?', [$courseId]);
        if (!$course) abort(404, 'That course doesn\'t exist.');
        $role = self::role($courseId);
        if ($role) return $role;
        if ($u['is_admin']) {
            if (!self::adminAccess($courseId)) {
                if (is_api()) abort(403, 'Open this course from the admin page first.');
                redirect('admin/access/' . $courseId . '?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? ''));
            }
            Audit::log('admin_view', 'page', null, $courseId, $_SERVER['REQUEST_METHOD'] . ' ' . ($GLOBALS['REQ_PATH'] ?? ''));
            return 'admin';
        }
        abort(403, 'You aren\'t a member of this course.');
    }

    public static function requireReviewer(int $courseId): string
    {
        $role = self::requireCourse($courseId);
        if (!in_array($role, ['instructor', 'ta', 'admin'], true)) abort(403, 'Only the instructor and TAs can do that.');
        return $role;
    }

    public static function requireInstructor(int $courseId): string
    {
        $role = self::requireCourse($courseId);
        if (!in_array($role, ['instructor', 'admin'], true)) abort(403, 'Only the course instructor can do that.');
        return $role;
    }

    /** Current team ids of the signed-in user in a course. */
    public static function myTeamIds(int $courseId): array
    {
        $e = self::enrollment($courseId);
        if (!$e) return [];
        return array_map('intval', array_column(Db::all(
            'SELECT tm.team_id FROM team_memberships tm JOIN teams t ON t.id = tm.team_id
             WHERE tm.enrollment_id = ? AND tm.left_at IS NULL AND t.archived_at IS NULL', [$e['id']]), 'team_id'));
    }

    /** Teams the user used to be on (left_at set), for read-only access. */
    public static function myPastTeamIds(int $courseId): array
    {
        $e = self::enrollment($courseId);
        if (!$e) return [];
        $current = self::myTeamIds($courseId);
        $past = array_map('intval', array_column(Db::all(
            'SELECT DISTINCT team_id FROM team_memberships WHERE enrollment_id = ? AND left_at IS NOT NULL', [$e['id']]), 'team_id'));
        return array_values(array_diff($past, $current));
    }

    /**
     * Access to a team: 'staff' (reviewer/admin), 'full' (current member), 'read' (past member), or abort.
     */
    public static function requireTeam(array $team): string
    {
        $courseId = (int)$team['course_id'];
        $role = self::requireCourse($courseId);
        if ($role !== 'student') return 'staff';
        if (in_array((int)$team['id'], self::myTeamIds($courseId), true)) return 'full';
        if (in_array((int)$team['id'], self::myPastTeamIds($courseId), true)) return 'read';
        abort(403, 'You can only see your own team\'s work.');
    }

    /**
     * Access to one submission: 'staff', 'full' (current team member), 'read' (was on the team when it
     * was submitted), or abort. Past members never see drafts.
     */
    public static function requireSubmission(array $sub): string
    {
        $team = Db::one('SELECT * FROM teams WHERE id = ?', [$sub['team_id']]);
        $courseId = (int)$team['course_id'];
        $role = self::requireCourse($courseId);
        if ($role !== 'student') {
            if ($sub['status'] === 'draft') abort(403, 'This revision hasn\'t been submitted yet.');
            return 'staff';
        }
        if (in_array((int)$team['id'], self::myTeamIds($courseId), true)) return 'full';
        $snapshot = json_decode((string)$sub['member_snapshot'], true) ?: [];
        if ($sub['status'] !== 'draft' && in_array((int)Auth::user()['id'], array_map('intval', $snapshot), true)) return 'read';
        abort(403, 'You can only see your own team\'s work.');
    }

    public static function courseArchived(int $courseId): bool
    {
        return (bool)Db::val('SELECT archived_at IS NOT NULL FROM courses WHERE id = ?', [$courseId]);
    }

    public static function requireNotArchived(int $courseId): void
    {
        if (self::courseArchived($courseId)) abort(403, 'This course is archived, so it can\'t be changed.');
    }
}
