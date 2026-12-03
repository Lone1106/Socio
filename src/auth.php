<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

const MAX_LOGIN_FAILS     = 5;     // wrong login codes + wrong passwords in re-checks per account within 24 h → locked for 24 h
const IP_MAX_FAILS        = 10;    // failed sign-in attempts from one IP address before it is blocked
const ACCOUNT_MAX_PW_FAILS = 50;   // wrong passwords for one account (from all IP addresses) before it is locked
const LOCK_SECONDS        = 900;   // block duration for IP addresses (15 min)
const CODE_TTL            = 600;   // 2FA code lifetime (10 min)
const CODE_MAX_ATTEMPTS   = 5;     // wrong codes before the code is invalidated
const CODE_RESEND_WAIT    = 60;    // seconds between code e-mails
const CODE_MAX_SENDS      = 5;     // codes per login attempt
const SESSION_IDLE        = 3600;  // auto logout after 60 min of inactivity
const MIN_PASSWORD_LENGTH = 10;
const THROTTLE_DAY        = 86400; // window of the daily account lock (the longest throttling window)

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
    return t('Sign-in failed. Please check your e-mail address and password. After repeated failed attempts, sign-in is blocked temporarily – for up to a day.');
}

/**
 * Account locked – by MAX_LOGIN_FAILS wrong codes / password re-checks within a day, or by many wrong passwords from
 * different IP addresses? (users.locked_until is no longer set by the app; it is still honoured for older locks.)
 */
function is_locked(array $user): bool
{
    return ($user['locked_until'] && (int)$user['locked_until'] > time())
        || (isset($user['id']) && (throttle_locked('pw:' . $user['id']) || throttle_locked('fail:' . $user['id'])));
}

/**
 * Count a wrong login code or a wrong password in a re-check. After MAX_LOGIN_FAILS within 24 hours the account is
 * locked for 24 hours – a 6-digit code then allows a handful of guesses a day. A successful sign-in resets the count.
 */
function register_login_failure(int $userId): void
{
    throttle_hit('fail:' . $userId, MAX_LOGIN_FAILS, THROTTLE_DAY);
}

// ---------------------------------------------------------------- throttling
//
// Wrong passwords block the IP address they come from, not the account – otherwise anyone who knows an
// administrator's e-mail address could keep them locked out. Only many wrong passwords from different
// addresses (ACCOUNT_MAX_PW_FAILS) lock the account itself. Wrong login codes count against the account itself
// (MAX_LOGIN_FAILS within a day lock it for a day), since entering a code requires the password.
// Behind a proxy/CDN all visitors would share the proxy's address – see 'client_ip_header' in config.php.

/** The visitor's IP address: REMOTE_ADDR, or the header named in config.php → client_ip_header (proxy/CDN). */
function client_ip(): string
{
    $header = (string)config('client_ip_header', '');
    if ($header !== '') {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', preg_replace('/^HTTP_/i', '', $header)));
        // With several addresses (X-Forwarded-For: client, proxy …) the last one is the one the proxy added itself –
        // the ones before it come from the client and could be forged
        $list = array_map('trim', explode(',', (string)($_SERVER[$key] ?? '')));
        $ip = (string)end($list);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

/** Throttling key of the client address; IPv6 addresses are grouped by /64 (one connection usually owns a whole /64). */
function client_ip_key(): string
{
    $ip = client_ip();
    $bin = @inet_pton($ip);
    return 'ip:' . ($bin !== false && strlen($bin) === 16 ? bin2hex(substr($bin, 0, 8)) . '/64' : $ip);
}

function throttle_locked(string $key): bool
{
    $st = db()->prepare('SELECT locked_until FROM login_throttle WHERE key = ?');
    $st->execute([$key]);
    return (int)$st->fetchColumn() > time();
}

/**
 * Count a failure for $key; it is blocked for $window seconds when $max failures happen within $window.
 * Returns true if this hit blocked it.
 */
function throttle_hit(string $key, int $max, int $window = LOCK_SECONDS): bool
{
    $now = time();
    $db = db();
    $db->prepare('INSERT OR IGNORE INTO login_throttle (key, fails, window_start) VALUES (?, 0, ?)')->execute([$key, $now]);
    $db->prepare('UPDATE login_throttle SET fails = 0, window_start = ? WHERE key = ? AND window_start < ?')
        ->execute([$now, $key, $now - $window]);
    $db->prepare('UPDATE login_throttle SET fails = fails + 1 WHERE key = ?')->execute([$key]);
    $st = $db->prepare('UPDATE login_throttle SET fails = 0, window_start = ?, locked_until = ? WHERE key = ? AND fails >= ?');
    $st->execute([$now, $now + $window, $key, $max]);
    return $st->rowCount() > 0;
}

function throttle_clear(string $key): void
{
    db()->prepare('DELETE FROM login_throttle WHERE key = ?')->execute([$key]);
}

/**
 * Step 1: check e-mail + password. Returns the user row on success, an error message otherwise.
 * The failure counters are NOT reset here – only after the e-mail code was entered correctly.
 */
function attempt_login(string $email, string $password): array|string
{
    $ip = client_ip_key();
    if (throttle_locked($ip)) {
        return login_failed_message(); // blocked address: the password isn't even checked
    }
    $st = db()->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $user = $st->fetch();

    if (!$user) {
        password_hash($password, PASSWORD_DEFAULT); // costs about the same as a verify → no timing hint
        throttle_hit($ip, IP_MAX_FAILS);
        return login_failed_message();
    }
    $valid = password_verify($password, $user['password_hash']); // always verify → equal timing for locked accounts
    if (is_locked($user) || !$valid) {
        throttle_hit($ip, IP_MAX_FAILS);
        if (!$valid) {
            throttle_hit('pw:' . $user['id'], ACCOUNT_MAX_PW_FAILS);
        }
        return login_failed_message();
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    return $user;
}

/** Random 6-digit code (login codes, e-mail confirmation). */
function random_code(): string
{
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/**
 * Step 2a: create a one-time code, e-mail it and remember the pending login in the session.
 * Throws if the mail could not be sent.
 */
function send_login_code(array $user): void
{
    $code = random_code();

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
    if (throttle_locked(client_ip_key())) {
        return login_failed_message();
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
        throttle_hit(client_ip_key(), IP_MAX_FAILS);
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
    throttle_clear('fail:' . $uid);
    throttle_clear('pw:' . $uid);
    throttle_clear(client_ip_key());
    audit('user.login', 'user', $uid, $user['name'], [], $user);
    return true;
}

/**
 * Re-check the signed-in user's password before sensitive actions (users, backup, own account).
 * Wrong entries count towards the account lock like wrong login codes, so a hijacked session can't be used to
 * guess the password; when the lock is reached, the session ends.
 */
function verify_current_password(string $password): bool
{
    $user = current_user();
    if (password_verify($password, $user['password_hash'])) {
        return true;
    }
    register_login_failure((int)$user['id']);
    if (is_locked(find_user((int)$user['id']) ?? ['locked_until' => PHP_INT_MAX])) {
        logout();
        flash('error', login_failed_message());
        redirect('login');
    }
    return false;
}

function logout(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}
