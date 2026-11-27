<?php
declare(strict_types=1);

const MAX_LOGIN_FAILS     = 8;     // failed attempts (wrong passwords + wrong codes) before lock
const LOCK_SECONDS        = 900;   // lock duration (15 min)
const CODE_TTL            = 600;   // 2FA code lifetime (10 min)
const CODE_MAX_ATTEMPTS   = 5;     // wrong codes before the code is invalidated
const CODE_RESEND_WAIT    = 60;    // seconds between code e-mails
const CODE_MAX_SENDS      = 5;     // codes per login attempt
const SESSION_IDLE        = 3600;  // auto logout after 60 min of inactivity
const MIN_PASSWORD_LENGTH = 10;

/**
 * Roles: 'admin' can do everything, 'viewer' can only look at the dashboard, members and member details
 * and manage their own account. Enforced centrally in index.php (VIEWER_PAGES).
 */
const ROLES = ['admin' => 'Administrator', 'viewer' => 'Read-only'];

function role_label(string $role): string
{
    return t(ROLES[$role] ?? $role);
}

/** Is the (signed-in) user a full administrator? */
function is_admin(?array $user = null): bool
{
    $user ??= current_user();
    return ($user['role'] ?? '') === 'admin';
}

function user_count(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
}

function find_user(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function current_user(bool $reload = false): ?array
{
    static $cache = null;
    if (empty($_SESSION['uid'])) {
        return $cache = null;
    }
    if ($cache !== null && !$reload && (int)$cache['id'] === (int)$_SESSION['uid']) {
        return $cache;
    }
    if (time() - (int)($_SESSION['last_seen'] ?? 0) > SESSION_IDLE) {
        logout();
        flash('info', t('You have been signed out due to inactivity.'));
        return null;
    }
    $user = find_user((int)$_SESSION['uid']);
    // Deleted user or password changed elsewhere → end this session
    if (!$user || !hash_equals(password_fingerprint($user), (string)($_SESSION['pwfp'] ?? ''))) {
        logout();
        return null;
    }
    $_SESSION['last_seen'] = time();
    return $cache = $user;
}

/** Short fingerprint of the password hash – sessions die when the password changes. */
function password_fingerprint(array $user): string
{
    return hash('sha256', 'socio-session|' . $user['id'] . '|' . $user['password_hash']);
}

function password_problem(string $password, string $confirm): ?string
{
    if (mb_strlen($password) < MIN_PASSWORD_LENGTH) {
        return t('The password must be at least {min} characters long.', ['min' => MIN_PASSWORD_LENGTH]);
    }
    if ($password !== $confirm) {
        return t('The passwords do not match.');
    }
    return null;
}

/** One generic message for every failure so attackers can't tell whether an account exists or is locked. */
function login_failed_message(): string
{
    return t('Sign-in failed. Please check your e-mail address and password. After repeated failed attempts, sign-in is blocked for {minutes} minutes.',
        ['minutes' => intdiv(LOCK_SECONDS, 60)]);
}

function is_locked(array $user): bool
{
    return $user['locked_until'] && (int)$user['locked_until'] > time();
}

/** Count a failed password or code attempt; locks the account when the limit is reached. */
function register_login_failure(int $userId): void
{
    db()->prepare('UPDATE users SET failed_logins = failed_logins + 1 WHERE id = ?')->execute([$userId]);
    db()->prepare('UPDATE users SET failed_logins = 0, locked_until = ? WHERE id = ? AND failed_logins >= ?')
        ->execute([time() + LOCK_SECONDS, $userId, MAX_LOGIN_FAILS]);
}

/**
 * Step 1: check e-mail + password. Returns the user row on success, an error message otherwise.
 * The failure counter is NOT reset here – only after the e-mail code was entered correctly.
 */
function attempt_login(string $email, string $password): array|string
{
    $st = db()->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $user = $st->fetch();

    if (!$user) {
        password_hash($password, PASSWORD_DEFAULT); // costs about the same as a verify → no timing hint
        return login_failed_message();
    }
    $valid = password_verify($password, $user['password_hash']); // always verify → equal timing for locked accounts
    if (is_locked($user)) {
        return login_failed_message();
    }
    if (!$valid) {
        register_login_failure((int)$user['id']);
        return login_failed_message();
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    return $user;
}

/**
 * Step 2a: create a one-time code, e-mail it and remember the pending login in the session.
 * Throws if the mail could not be sent.
 */
function send_login_code(array $user): void
{
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);

    db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$user['id']]);
    db()->prepare('INSERT INTO login_codes (user_id, code_hash, expires_at) VALUES (?, ?, ?)')
        ->execute([$user['id'], password_hash($code, PASSWORD_DEFAULT), time() + CODE_TTL]);

    send_mail($user['email'], t('Your login code for {club}', ['club' => club_name()]), [
        'title'    => t('Your login code'),
        'greeting' => t('Hello {name},', ['name' => $user['name']]),
        'lines'    => [t('please use the following code to sign in to the member management of {club}:', ['club' => club_name()])],
        'code'     => $code,
        'after'    => [t('The code is valid for {minutes} minutes and can only be used once.', ['minutes' => intdiv(CODE_TTL, 60)])],
        'note'     => t('If you did not try to sign in, you can ignore this e-mail. Someone may know your password – please change it in that case.'),
    ]);

    $_SESSION['2fa_uid']   = (int)$user['id'];
    $_SESSION['2fa_sent']  = time();
    $_SESSION['2fa_sends'] = (int)($_SESSION['2fa_sends'] ?? 0) + 1;
}

function clear_pending_login(): void
{
    unset($_SESSION['2fa_uid'], $_SESSION['2fa_sent'], $_SESSION['2fa_sends']);
}

/**
 * Step 2b: check the code. Returns true on success or an error message.
 * When the pending login is no longer usable, the 2FA session is cleared.
 */
function verify_login_code(string $code): true|string
{
    $uid = (int)($_SESSION['2fa_uid'] ?? 0);
    if (!$uid) {
        return t('Your login session has expired. Please sign in again.');
    }
    $user = find_user($uid);
    if (!$user || is_locked($user)) {
        db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$uid]);
        clear_pending_login();
        return login_failed_message();
    }
    $st = db()->prepare('SELECT * FROM login_codes WHERE user_id = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$uid]);
    $row = $st->fetch();

    if (!$row || (int)$row['expires_at'] < time() || (int)$row['attempts'] >= CODE_MAX_ATTEMPTS) {
        db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$uid]);
        clear_pending_login();
        return t('The code has expired or too many wrong codes were entered. Please sign in again.');
    }
    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $row['code_hash'])) {
        db()->prepare('UPDATE login_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
        register_login_failure($uid);
        if (is_locked(find_user($uid) ?? ['locked_until' => PHP_INT_MAX])) {
            db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$uid]);
            clear_pending_login();
            return login_failed_message();
        }
        $left = CODE_MAX_ATTEMPTS - (int)$row['attempts'] - 1;
        if ($left <= 0) {
            db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$uid]);
            clear_pending_login();
            return t('Too many wrong codes. Please sign in again.');
        }
        return t('Invalid code. {left} attempt(s) left.', ['left' => $left]);
    }

    db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$uid]);
    clear_pending_login();

    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    $_SESSION['pwfp'] = password_fingerprint($user);
    $_SESSION['last_seen'] = time();
    unset($_SESSION['csrf']);
    db()->prepare('UPDATE users SET last_login_at = ?, failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([now(), $uid]);
    audit('user.login', 'user', $uid, $user['name'], [], $user);
    return true;
}

function logout(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}
