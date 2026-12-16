<?php
declare(strict_types=1);

/**
 * Canvas roster CSV import (SPEC §5.2). Only the columns RedLine needs are read; grade and activity
 * columns in the Canvas export are ignored and never stored.
 */
final class Roster
{
    /** Canvas header => our field. Several spellings are accepted. */
    private const COLUMNS = [
        'full name' => 'full_name', 'name' => 'full_name', 'student' => 'full_name',
        'sortable name' => 'sortable_name',
        'canvas user id' => 'canvas_user_id', 'id' => 'canvas_user_id',
        'email' => 'email', 'email address' => 'email',
        'sis id' => 'sis_id', 'sis user id' => 'sis_id',
        'section' => 'section', 'team' => 'team',
    ];

    /**
     * Parse a CSV file. Returns ['rows' => [...], 'error' => ?string]. Each row has full_name,
     * sortable_name, canvas_user_id, email, sis_id, section, team, and 'problems' (list of strings).
     */
    public static function parse(string $path): array
    {
        $fh = fopen($path, 'r');
        if (!$fh) return ['rows' => [], 'error' => 'The file couldn\'t be read.'];
        $header = fgetcsv($fh, null, ',', '"', '');
        if (!$header) return ['rows' => [], 'error' => 'The file is empty.'];
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]); // strip BOM
        $map = [];
        foreach ($header as $i => $name) {
            $key = strtolower(trim((string)$name));
            if (isset(self::COLUMNS[$key]) && !in_array(self::COLUMNS[$key], $map, true)) $map[$i] = self::COLUMNS[$key];
        }
        if (!in_array('email', $map, true)) {
            fclose($fh);
            return ['rows' => [], 'error' => 'The file needs an "Email" column. Export the roster from Canvas with email addresses included.'];
        }

        $rows = [];
        $seen = [];
        while (($cells = fgetcsv($fh, null, ',', '"', '')) !== false) {
            $r = ['full_name' => '', 'sortable_name' => '', 'canvas_user_id' => '', 'email' => '', 'sis_id' => '', 'section' => '', 'team' => ''];
            foreach ($map as $i => $field) $r[$field] = trim((string)($cells[$i] ?? ''));
            if (implode('', $r) === '' || stripos($r['full_name'], 'points possible') !== false) continue;
            $r['email'] = strtolower($r['email']);
            if ($r['full_name'] === '' && $r['sortable_name'] !== '') {
                $parts = array_map('trim', explode(',', $r['sortable_name'], 2));
                $r['full_name'] = trim(($parts[1] ?? '') . ' ' . $parts[0]);
            }
            $problems = [];
            if ($r['email'] === '') $problems[] = 'No email';
            elseif (!is_pdx_email($r['email'])) $problems[] = 'Not a @' . config('email_domain') . ' address';
            if ($r['full_name'] === '') $problems[] = 'No name';
            if ($r['email'] !== '' && isset($seen[$r['email']])) $problems[] = 'Duplicate row';
            $seen[$r['email']] = true;
            $r['problems'] = $problems;
            $rows[] = $r;
        }
        fclose($fh);
        if (!$rows) return ['rows' => [], 'error' => 'The file has a header row but no students.'];
        return ['rows' => $rows, 'error' => null];
    }

    /** Find a section by label, creating it if needed (courses have at most a few). */
    public static function sectionId(int $courseId, string $label): ?int
    {
        $label = trim($label);
        if ($label === '') return null;
        $id = Db::val('SELECT id FROM sections WHERE course_id = ? AND label = ?', [$courseId, $label]);
        return $id ? (int)$id : Db::insert('sections', ['course_id' => $courseId, 'label' => $label]);
    }

    /**
     * Import parsed rows into a course. $sectionId applies to rows without their own Section value.
     * Students in that section who are missing from the file are marked dropped (their work is kept).
     */
    public static function import(int $courseId, array $rows, ?int $sectionId, bool $markMissing): array
    {
        return Db::tx(function () use ($courseId, $rows, $sectionId, $markMissing) {
            $added = $updated = $dropped = $skipped = 0;
            $inFile = [];
            foreach ($rows as $r) {
                if ($r['problems']) { $skipped++; continue; }
                $sec = $r['section'] !== '' ? self::sectionId($courseId, $r['section']) : $sectionId;
                $inFile[$r['email']] = true;
                $existing = Db::one('SELECT * FROM enrollments WHERE course_id = ? AND email = ?', [$courseId, $r['email']]);
                $userId = Db::val('SELECT id FROM users WHERE email = ? AND email_verified_at IS NOT NULL', [$r['email']]);
                if ($existing) {
                    if ($existing['role'] !== 'student') { $skipped++; continue; }
                    Db::run('UPDATE enrollments SET full_name = ?, sortable_name = ?, canvas_user_id = ?, sis_id = ?,
                             section_id = COALESCE(?, section_id), dropped_at = NULL, user_id = COALESCE(user_id, ?) WHERE id = ?',
                        [$r['full_name'], $r['sortable_name'] ?: null, $r['canvas_user_id'] ?: null, $r['sis_id'] ?: null,
                         $sec, $userId ?: null, $existing['id']]);
                    $updated++;
                } else {
                    Db::insert('enrollments', [
                        'course_id' => $courseId, 'user_id' => $userId ?: null, 'email' => $r['email'],
                        'full_name' => $r['full_name'], 'sortable_name' => $r['sortable_name'] ?: null,
                        'canvas_user_id' => $r['canvas_user_id'] ?: null, 'sis_id' => $r['sis_id'] ?: null,
                        'section_id' => $sec, 'role' => 'student', 'created_at' => now(),
                    ]);
                    $added++;
                }
            }
            if ($markMissing) {
                $params = [$courseId];
                $sql = 'SELECT id, email FROM enrollments WHERE course_id = ? AND role = \'student\' AND dropped_at IS NULL';
                if ($sectionId) { $sql .= ' AND section_id = ?'; $params[] = $sectionId; }
                foreach (Db::all($sql, $params) as $e) {
                    if (!isset($inFile[strtolower($e['email'])])) {
                        Db::run('UPDATE enrollments SET dropped_at = ? WHERE id = ?', [now(), $e['id']]);
                        Db::run('UPDATE team_memberships SET left_at = ? WHERE enrollment_id = ? AND left_at IS NULL', [now(), $e['id']]);
                        $dropped++;
                    }
                }
            }
            return compact('added', 'updated', 'dropped', 'skipped');
        });
    }

    /** Students in the course (or one section) who are not in the file. */
    public static function missing(int $courseId, array $rows, ?int $sectionId): array
    {
        $inFile = array_flip(array_column($rows, 'email'));
        $params = [$courseId];
        $sql = 'SELECT full_name, email FROM enrollments WHERE course_id = ? AND role = \'student\' AND dropped_at IS NULL';
        if ($sectionId) { $sql .= ' AND section_id = ?'; $params[] = $sectionId; }
        return array_values(array_filter(Db::all($sql, $params), fn($e) => !isset($inFile[strtolower($e['email'])])));
    }
}
