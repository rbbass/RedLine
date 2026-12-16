<?php
declare(strict_types=1);

/**
 * Outgoing email. In the prototype (env=dev) messages are appended to storage/mail.log and shown
 * at /dev/outbox. Emails carry links only, never feedback text (SPEC §5.6).
 */
final class Mail
{
    public static function send(string $to, string $subject, string $body): void
    {
        $subject = 'RedLine: ' . $subject;
        $body .= "\n\n--\nRedLine, Portland State University. For PSU use only.";
        if (is_dev()) {
            $entry = json_encode(['at' => now(), 'to' => $to, 'subject' => $subject, 'body' => $body]) . "\n";
            file_put_contents(config('storage') . '/mail.log', $entry, FILE_APPEND | LOCK_EX);
            return;
        }
        $headers = 'From: ' . config('mail_from') . "\r\nContent-Type: text/plain; charset=utf-8";
        mail($to, $subject, $body, $headers);
    }

    /** Notify a list of users (rows with an email column), skipping duplicates and the current user. */
    public static function notify(array $users, string $subject, string $body): void
    {
        $me = Auth::user()['id'] ?? 0;
        $seen = [];
        foreach ($users as $u) {
            $email = strtolower((string)($u['email'] ?? ''));
            if ($email === '' || isset($seen[$email]) || (int)($u['user_id'] ?? $u['id'] ?? 0) === $me) continue;
            $seen[$email] = true;
            self::send($email, $subject, $body);
        }
    }
}
