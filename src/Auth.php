<?php
declare(strict_types=1);

/**
 * Local accounts for the prototype (SPEC §5.1). Everything that knows how a person signs in lives
 * here, so moving to the shared ECE tools sign-in or university SSO later replaces this class only.
 */
final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $uid = (int)($_SESSION['uid'] ?? 0);
            self::$user = $uid ? Db::one('SELECT * FROM users WHERE id = ?', [$uid]) : null;
        }
        return self::$user;
    }

    public static function require(): array
    {
        $u = self::user();
        if (!$u) {
            if (is_api()) abort(401, 'Please sign in again.');
            $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
            redirect('login');
        }
        return $u;
    }

    public static function requireAdmin(): array
    {
        $u = self::require();
        if (!$u['is_admin']) abort(403, 'This page is for RedLine administrators.');
        return $u;
    }

    public static function isApprovedInstructor(?array $u = null): bool
    {
        $u ??= self::user();
        return $u !== null && $u['instructor_status'] === 'approved';
    }

    public static function loginAs(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION = ['uid' => $userId];
        self::$loaded = false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::$loaded = false;
        self::$user = null;
    }

    /** @return string|null error message, or null on success */
    public static function attempt(string $email, string $password): ?string
    {
        $email = strtolower(trim($email));
        $since = gmdate('Y-m-d H:i:s', time() - 15 * 60);
        $fails = (int)Db::val('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND created_at > ?', [$email, $since]);
        if ($fails >= 5) return 'Too many failed attempts. Wait 15 minutes, or reset your password.';

        $u = Db::one('SELECT * FROM users WHERE email = ?', [$email]);
        if (!$u || !password_verify($password, $u['password_hash'])) {
            Db::insert('login_attempts', ['email' => $email, 'ip' => client_ip(), 'created_at' => now()]);
            return 'That email and password don\'t match an account.';
        }
        if (!$u['email_verified_at']) {
            return 'Confirm your email address first. We sent a link to ' . $u['email'] . '.';
        }
        Db::run('DELETE FROM login_attempts WHERE email = ?', [$email]);
        self::loginAs((int)$u['id']);
        return null;
    }

    /** @return array<string,string> field => error; empty on success */
    public static function validateSignup(array $in): array
    {
        $e = [];
        if ($in['first_name'] === '' || mb_strlen($in['first_name']) > 40) $e['first_name'] = 'Enter your first name (up to 40 characters).';
        if ($in['last_name'] === '' || mb_strlen($in['last_name']) > 40) $e['last_name'] = 'Enter your last name (up to 40 characters).';
        if (!is_pdx_email($in['email'])) {
            $e['email'] = 'Use your @' . config('email_domain') . ' email address.';
        } elseif (Db::val('SELECT 1 FROM users WHERE email = ?', [$in['email']])) {
            $e['email'] = 'An account with this email already exists. Sign in, or reset your password.';
        }
        if (mb_strlen($in['password']) < 10) $e['password'] = 'Use at least 10 characters.';
        elseif ($in['password'] !== $in['password2']) $e['password2'] = 'The passwords don\'t match.';
        if (!in_array($in['role'], ['student', 'instructor'], true)) $e['role'] = 'Choose student or instructor.';
        return $e;
    }

    public static function createUser(array $in, bool $verified = false): int
    {
        $token = $verified ? null : bin2hex(random_bytes(20));
        $id = Db::insert('users', [
            'email'             => strtolower($in['email']),
            'first_name'        => $in['first_name'],
            'last_name'         => $in['last_name'],
            'password_hash'     => password_hash($in['password'], PASSWORD_ARGON2ID),
            'psu_id'            => ($in['psu_id'] ?? '') !== '' ? $in['psu_id'] : null,
            'is_admin'          => (int)($in['is_admin'] ?? 0),
            'instructor_status' => $in['instructor_status'] ?? ($in['role'] === 'instructor' ? 'pending' : 'none'),
            'email_verified_at' => $verified ? now() : null,
            'verify_token'      => $token,
            'created_at'        => now(),
        ]);
        if ($verified) self::linkEnrollments($id);
        else {
            Mail::send(strtolower($in['email']), 'Confirm your email address',
                "Hello {$in['first_name']},\n\nConfirm your RedLine account by opening this link:\n" .
                abs_url('verify?token=' . $token) . "\n\nIf you didn't sign up, ignore this email.");
        }
        return $id;
    }

    /** Connect roster rows that were imported before this person had an account. */
    public static function linkEnrollments(int $userId): void
    {
        $email = (string)Db::val('SELECT email FROM users WHERE id = ?', [$userId]);
        Db::run('UPDATE enrollments SET user_id = ? WHERE email = ? AND user_id IS NULL', [$userId, $email]);
    }

    public static function verify(string $token): ?array
    {
        if ($token === '') return null;
        $u = Db::one('SELECT * FROM users WHERE verify_token = ?', [$token]);
        if (!$u) return null;
        Db::run('UPDATE users SET email_verified_at = ?, verify_token = NULL WHERE id = ?', [now(), $u['id']]);
        self::linkEnrollments((int)$u['id']);
        if ($u['instructor_status'] === 'pending') {
            $admins = Db::all('SELECT id, email FROM users WHERE is_admin = 1');
            Mail::notify($admins, 'Instructor account waiting for approval',
                "{$u['first_name']} {$u['last_name']} ({$u['email']}) asked for an instructor account.\n\nReview it here:\n" . abs_url('admin'));
        }
        return $u;
    }

    public static function startReset(string $email): void
    {
        $u = Db::one('SELECT * FROM users WHERE email = ?', [strtolower(trim($email))]);
        if (!$u) return; // don't reveal whether the account exists
        $token = bin2hex(random_bytes(20));
        Db::run('UPDATE users SET reset_token_hash = ?, reset_expires_at = ? WHERE id = ?',
            [hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 3600), $u['id']]);
        Mail::send($u['email'], 'Reset your password',
            "Open this link within an hour to choose a new password:\n" . abs_url('reset?token=' . $token) .
            "\n\nIf you didn't ask for this, ignore this email.");
    }

    public static function findReset(string $token): ?array
    {
        if ($token === '') return null;
        return Db::one('SELECT * FROM users WHERE reset_token_hash = ? AND reset_expires_at > ?', [hash('sha256', $token), now()]);
    }

    public static function completeReset(int $userId, string $password): void
    {
        Db::run('UPDATE users SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL,
                 email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?',
            [password_hash($password, PASSWORD_ARGON2ID), now(), $userId]);
        self::linkEnrollments($userId);
    }
}
