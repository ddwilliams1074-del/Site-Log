<?php
declare(strict_types=1);

final class Auth
{
    private const MAX_FAILS = 8;          // per IP
    private const FAIL_WINDOW = 900;      // seconds

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $days = (int) config('session_days');
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $dir = data_dir() . '/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        session_save_path($dir);
        ini_set('session.gc_maxlifetime', (string) ($days * 86400));
        ini_set('session.use_strict_mode', '1');
        session_name('sitelog');
        session_set_cookie_params([
            'lifetime' => $days * 86400,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function user(): ?array
    {
        self::startSession();
        $id = $_SESSION['uid'] ?? null;
        if (!$id) {
            return null;
        }
        $st = Db::get()->prepare('SELECT u.id, u.name, u.email, u.role, u.org_id, o.name AS org_name, o.status AS org_status
            FROM users u JOIN organizations o ON o.id = u.org_id WHERE u.id = ? AND u.active = 1');
        $st->execute([$id]);
        $u = $st->fetch();
        return $u ?: null;
    }

    public static function require(): array
    {
        $u = self::user();
        if (!$u) {
            fail(401, 'not_signed_in', 'Please sign in.');
        }
        return $u;
    }

    public static function requireAdmin(): array
    {
        $u = self::require();
        if (!in_array($u['role'], ['owner', 'admin'], true)) {
            fail(403, 'forbidden', 'Only an owner or admin can do that.');
        }
        return $u;
    }

    public static function login(string $email, string $password): array
    {
        $pdo = Db::get();
        $ip = client_ip();
        $pdo->prepare('DELETE FROM login_attempts WHERE at < ?')->execute([time() - self::FAIL_WINDOW]);
        $st = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ?');
        $st->execute([$ip]);
        if ((int) $st->fetchColumn() >= self::MAX_FAILS) {
            fail(429, 'too_many_attempts', 'Too many wrong passwords. Wait 15 minutes and try again.');
        }
        $st = $pdo->prepare('SELECT * FROM users WHERE email = ? AND active = 1');
        $st->execute([trim($email)]);
        $u = $st->fetch();
        if (!$u || !password_verify($password, $u['password_hash'])) {
            $pdo->prepare('INSERT INTO login_attempts (ip, at) VALUES (?, ?)')->execute([$ip, time()]);
            usleep(400000);
            fail(401, 'bad_login', 'That email and password do not match.');
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }
        self::startSession();
        session_regenerate_id(true);
        $_SESSION['uid'] = $u['id'];
        return self::user() ?? fail(500, 'server_error', 'Signed in, but the account could not be loaded.');
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        session_destroy();
    }

    public static function createUser(string $name, string $email, string $password, string $role, string $orgId): array
    {
        $name = trim($name);
        $email = trim($email);
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            fail(400, 'bad_user', 'Enter a name and a valid email address.');
        }
        if (strlen($password) < 10) {
            fail(400, 'weak_password', 'Use a password of at least 10 characters.');
        }
        if (!in_array($role, ['owner', 'admin', 'member'], true)) {
            fail(400, 'bad_role', 'Unknown role.');
        }
        $id = new_id();
        $t = now_iso();
        try {
            Db::get()->prepare('INSERT INTO users (id, org_id, name, email, password_hash, role, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$id, $orgId, $name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $t, $t]);
        } catch (PDOException $e) {
            fail(409, 'email_taken', 'Someone already uses that email address.');
        }
        return ['id' => $id, 'name' => $name, 'email' => $email, 'role' => $role, 'active' => true];
    }

    public static function createOrg(string $name): string
    {
        $id = new_id();
        $t = now_iso();
        Db::get()->prepare('INSERT INTO organizations (id, name, created_at, updated_at) VALUES (?,?,?,?)')
            ->execute([$id, trim($name) ?: 'My Company', $t, $t]);
        return $id;
    }

    /** Number of active owners left in an organization if $exceptId were removed or demoted. */
    public static function ownersLeft(string $orgId, string $exceptId): int
    {
        $st = Db::get()->prepare("SELECT COUNT(*) FROM users WHERE org_id = ? AND role = 'owner' AND active = 1 AND id <> ?");
        $st->execute([$orgId, $exceptId]);
        return (int) $st->fetchColumn();
    }

    public static function changePassword(array $user, string $current, string $new): void
    {
        $st = Db::get()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$user['id']]);
        if (!password_verify($current, (string) $st->fetchColumn())) {
            fail(400, 'bad_password', 'Your current password is not right.');
        }
        if (strlen($new) < 10) {
            fail(400, 'weak_password', 'Use a password of at least 10 characters.');
        }
        Db::get()->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), now_iso(), $user['id']]);
    }

    public static function userCount(): int
    {
        return (int) Db::get()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }
}
