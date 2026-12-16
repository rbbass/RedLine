<?php
declare(strict_types=1);

/** Append-only record of who did what (SPEC §8). */
final class Audit
{
    public static function log(string $action, ?string $targetType = null, ?int $targetId = null,
                               ?int $courseId = null, ?string $reason = null, ?int $actorId = null): void
    {
        Db::insert('audit_log', [
            'actor_id'    => $actorId ?? (Auth::user()['id'] ?? null),
            'action'      => $action,
            'target_type' => $targetType,
            'target_id'   => $targetId,
            'course_id'   => $courseId,
            'ip'          => client_ip(),
            'reason'      => $reason,
            'created_at'  => now(),
        ]);
    }
}
