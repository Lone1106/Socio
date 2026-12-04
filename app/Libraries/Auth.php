<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\LoginCodeModel;
use App\Models\ThrottleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\Exceptions\RedirectException;

/**
 * Sign-in, the signed-in user and permissions. Service: service('auth').
 *
 * Roles: 'admin' can do everything, 'viewer' (read-only) can only look at the dashboard, the members and their details
 * and manage their own account. Enforced for every page by App\Filters\PageAccess via pageAllowed().
 *
 * Sign-in: password + a code sent by e-mail (2FA).
 *
 * Throttling: wrong passwords block the IP address they come from, not the account – otherwise anyone who knows an
 * administrator's e-mail address could keep them locked out. Only many wrong passwords from different addresses
 * (ACCOUNT_MAX_PW_FAILS) lock the account itself. Wrong login codes count against the account itself (MAX_LOGIN_FAILS
 * within a day lock it for a day – otherwise a 6-digit code could be guessed slowly), since entering a code requires
 * the password. Behind a proxy/CDN all visitors would share the proxy's address – see socio.trustedProxies in .env.
 */
final class Auth
{
    public const MAX_LOGIN_FAILS      = 5;     // wrong login codes + wrong passwords in re-checks per account within 24 h → locked for 24 h
    public const IP_MAX_FAILS         = 10;    // failed sign-in attempts from one IP address before it is blocked
    public const ACCOUNT_MAX_PW_FAILS = 50;    // wrong passwords for one account (from all IP addresses) before it is locked
    public const LOCK_SECONDS         = 900;   // block duration for IP addresses (15 min)
    public const CODE_TTL             = 600;   // 2FA code lifetime (10 min)
    public const CODE_MAX_ATTEMPTS    = 5;     // wrong codes before the code is invalidated
    public const CODE_RESEND_WAIT     = 60;    // seconds between code e-mails
    public const CODE_MAX_SENDS       = 5;     // codes per login attempt
    public const SESSION_IDLE         = 3600;  // auto logout after 60 min of inactivity
    public const MIN_PASSWORD_LENGTH  = 10;
    public const THROTTLE_DAY         = 86400; // window of the daily account lock (the longest throttling window)

    public const ROLES = ['admin' => 'Administrator', 'viewer' => 'Read-only'];

    /** Pages a read-only user may open (everything else requires the administrator role). */
    private const VIEWER_PAGES = ['dashboard', 'members', 'member_view', 'account', 'logout'];

    /** Pages read-only users may send forms to. */
    private const VIEWER_POST_PAGES = ['account', 'logout'];

    /** Pages open without signing in. */
    public const PUBLIC_PAGES = ['login', 'verify', 'setup'];

    /** false = not loaded yet */
    private array|false|null $user = false;

    private UserModel $users;

    private ThrottleModel $throttle;

    public function __construct()
    {
        $this->users    = model(UserModel::class);
        $this->throttle = model(ThrottleModel::class);
    }

    public static function roleLabel(string $role): string
    {
        return t(self::ROLES[$role] ?? $role);
    }

    // ------------------------------------------------------------------------------------------- the signed-in user

    public function user(bool $reload = false): ?array
    {
        $session = session();
        $uid     = (int) $session->get('uid');
        if ($uid === 0) {
            return $this->user = null;
        }
        if ($this->user !== false && $this->user !== null && ! $reload && (int) $this->user['id'] === $uid) {
            return $this->user;
        }
        if (time() - (int) $session->get('last_seen') > self::SESSION_IDLE) {
            $this->clearSession();
            flash('info', t('You have been signed out due to inactivity.'));

            return $this->user = null;
        }
        $user = $this->users->findUser($uid);
        // Deleted user or password changed elsewhere → end this session
        if (! $user || ! hash_equals($this->passwordFingerprint($user), (string) $session->get('pwfp'))) {
            $this->logout();

            return $this->user = null;
        }
        $session->set('last_seen', time());

        return $this->user = $user;
    }

    /** Is the (signed-in) user a full administrator? */
    public function isAdmin(?array $user = null): bool
    {
        $user ??= $this->user();

        return ($user['role'] ?? '') === 'admin';
    }

    /** May the signed-in user open $page (and send a form to it)? */
    public function pageAllowed(string $page, bool $post): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }
        if ($this->isAdmin($user)) {
            return true;
        }

        return in_array($page, self::VIEWER_PAGES, true) && (! $post || in_array($page, self::VIEWER_POST_PAGES, true));
    }

    // ------------------------------------------------------------------------------------------- sessions

    /** Short fingerprint of the password hash – sessions die when the password changes. */
    public function passwordFingerprint(array $user): string
    {
        return hash('sha256', 'socio-session|' . $user['id'] . '|' . $user['password_hash']);
    }

    /** Start the signed-in session for $user (after the e-mail code). */
    public function startSession(array $user): void
    {
        $session = session();
        $session->regenerate(true);
        $session->set(['uid' => (int) $user['id'], 'pwfp' => $this->passwordFingerprint($user), 'last_seen' => time()]);
        // A new CSRF token for the signed-in session (also used by the forms on this very page)
        service('security')->generateHash();
        $this->user = $user;
    }

    /** Remove all data from the session and give it a new ID. */
    public function clearSession(): void
    {
        $session = session();
        $session->remove(array_keys($session->get() ?? []));
        $session->regenerate(true);
        $this->user = false;
    }

    public function logout(): void
    {
        $this->clearSession();
        $this->user = null;
    }

    /** New session ID and fingerprint after the user changed their password – other sessions of the account end. */
    public function passwordChanged(int $userId): void
    {
        session()->regenerate(true);
        $user = $this->users->findUser($userId);
        session()->set('pwfp', $this->passwordFingerprint($user));
        $this->user = $user;
    }

    // ------------------------------------------------------------------------------------------- passwords and locks

    /** One generic message for every failure so attackers can't tell whether an account exists or is locked. */
    public static function loginFailedMessage(): string
    {
        return t('Sign-in failed. Please check your e-mail address and password. After repeated failed attempts, sign-in is blocked temporarily – for up to a day.');
    }

    /**
     * Account locked – by MAX_LOGIN_FAILS wrong codes / password re-checks within a day, or by many wrong passwords from
     * different IP addresses? (users.locked_until is no longer set by the app; it is still honoured for older locks.)
     */
    public function isLocked(array $user): bool
    {
        return ($user['locked_until'] && (int) $user['locked_until'] > time())
            || (isset($user['id']) && ($this->throttle->locked('pw:' . $user['id']) || $this->throttle->locked('fail:' . $user['id'])));
    }

    /**
     * Count a wrong login code or a wrong password in a re-check. After MAX_LOGIN_FAILS within 24 hours the account is
     * locked for 24 hours – a 6-digit code then allows a handful of guesses a day. A successful sign-in resets the count.
     */
    private function registerLoginFailure(int $userId): void
    {
        $this->throttle->hit('fail:' . $userId, self::MAX_LOGIN_FAILS, self::THROTTLE_DAY);
    }

    /** Throttling key of the client address; IPv6 addresses are grouped by /64 (one connection usually owns a whole /64). */
    public function clientIpKey(): string
    {
        $ip  = service('request')->getIPAddress(); // behind a proxy: see socio.trustedProxies
        $bin = @inet_pton($ip);

        return 'ip:' . ($bin !== false && strlen($bin) === 16 ? bin2hex(substr($bin, 0, 8)) . '/64' : $ip);
    }

    public function throttleLocked(string $key): bool
    {
        return $this->throttle->locked($key);
    }

    public function throttleHit(string $key, int $max, int $window = self::LOCK_SECONDS): bool
    {
        return $this->throttle->hit($key, $max, $window);
    }

    /**
     * Re-check the signed-in user's password before sensitive actions (users, backup, own account).
     * Wrong entries count towards the account lock like wrong login codes, so a hijacked session can't be used to
     * guess the password; when the lock is reached, the session ends (redirect to the sign-in page).
     *
     * @throws RedirectException when the account got locked
     */
    public function verifyCurrentPassword(string $password): bool
    {
        $user = $this->user();
        if (password_verify($password, $user['password_hash'])) {
            return true;
        }
        $this->registerLoginFailure((int) $user['id']);
        if ($this->isLocked($this->users->findUser((int) $user['id']) ?? ['locked_until' => PHP_INT_MAX])) {
            $this->logout();
            flash('error', self::loginFailedMessage());

            throw new RedirectException(redirect()->to(url('login'))->withCookies());
        }

        return false;
    }

    // ------------------------------------------------------------------------------------------- signing in

    /**
     * Step 1: check e-mail + password. Returns the user row on success, an error message otherwise.
     * The failure counters are NOT reset here – only after the e-mail code was entered correctly.
     */
    public function attemptLogin(string $email, string $password): array|string
    {
        $ip = $this->clientIpKey();
        if ($this->throttle->locked($ip)) {
            return self::loginFailedMessage(); // blocked address: the password isn't even checked
        }
        $user = $this->users->findByEmail($email);
        if (! $user) {
            password_hash($password, PASSWORD_DEFAULT); // costs about the same as a verify → no timing hint
            $this->throttle->hit($ip, self::IP_MAX_FAILS, self::LOCK_SECONDS);

            return self::loginFailedMessage();
        }
        $valid = password_verify($password, $user['password_hash']); // always verify → equal timing for locked accounts
        if ($this->isLocked($user) || ! $valid) {
            $this->throttle->hit($ip, self::IP_MAX_FAILS, self::LOCK_SECONDS);
            if (! $valid) {
                $this->throttle->hit('pw:' . $user['id'], self::ACCOUNT_MAX_PW_FAILS, self::LOCK_SECONDS);
            }

            return self::loginFailedMessage();
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->setFields((int) $user['id'], ['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
        }

        return $user;
    }

    /** Random 6-digit code (login codes, e-mail confirmation). */
    public static function randomCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Step 2a: create a one-time code, e-mail it and remember the pending login in the session.
     * Throws if the mail could not be sent.
     */
    public function sendLoginCode(array $user): void
    {
        $code = self::randomCode();

        model(LoginCodeModel::class)->replaceFor((int) $user['id'], password_hash($code, PASSWORD_DEFAULT), time() + self::CODE_TTL);

        service('mailer')->send($user['email'], t('Your login code for {club}', ['club' => club_name()]), [
            'title'    => t('Your login code'),
            'greeting' => t('Hello {name},', ['name' => $user['name']]),
            'lines'    => [t('please use the following code to sign in to the member management of {club}:', ['club' => club_name()])],
            'code'     => $code,
            'after'    => [t('The code is valid for {minutes} minutes and can only be used once.', ['minutes' => intdiv(self::CODE_TTL, 60)])],
            'note'     => t('If you did not try to sign in, you can ignore this e-mail. Someone may know your password – please change it in that case.'),
        ]);

        session()->set(['2fa_uid' => (int) $user['id'], '2fa_sent' => time(), '2fa_sends' => (int) session('2fa_sends') + 1]);
    }

    public function clearPendingLogin(): void
    {
        session()->remove(['2fa_uid', '2fa_sent', '2fa_sends']);
    }

    /** Is a sign-in waiting for its e-mail code? */
    public function hasPendingLogin(): bool
    {
        return (int) session('2fa_uid') > 0;
    }

    /**
     * Step 2b: check the code. Returns true on success or an error message.
     * When the pending login is no longer usable, the 2FA session is cleared.
     */
    public function verifyLoginCode(string $code): true|string
    {
        if (! $this->hasPendingLogin()) {
            return t('Your login session has expired. Please sign in again.');
        }
        $uid = (int) session('2fa_uid');
        $ip  = $this->clientIpKey();
        if ($this->throttle->locked($ip)) {
            return self::loginFailedMessage();
        }
        $codes = model(LoginCodeModel::class);
        $user  = $this->users->findUser($uid);
        if (! $user || $this->isLocked($user)) {
            $codes->deleteFor($uid);
            $this->clearPendingLogin();

            return self::loginFailedMessage();
        }
        $row = $codes->latestFor($uid);

        if (! $row || (int) $row['expires_at'] < time() || (int) $row['attempts'] >= self::CODE_MAX_ATTEMPTS) {
            $codes->deleteFor($uid);
            $this->clearPendingLogin();

            return t('The code has expired or too many wrong codes were entered. Please sign in again.');
        }
        if (! preg_match('/^\d{6}$/', $code) || ! password_verify($code, $row['code_hash'])) {
            $codes->countAttempt((int) $row['id']);
            $this->registerLoginFailure($uid);
            $this->throttle->hit($ip, self::IP_MAX_FAILS, self::LOCK_SECONDS);
            if ($this->isLocked($this->users->findUser($uid) ?? ['locked_until' => PHP_INT_MAX])) {
                $codes->deleteFor($uid);
                $this->clearPendingLogin();

                return self::loginFailedMessage();
            }
            $left = self::CODE_MAX_ATTEMPTS - (int) $row['attempts'] - 1;
            if ($left <= 0) {
                $codes->deleteFor($uid);
                $this->clearPendingLogin();

                return t('Too many wrong codes. Please sign in again.');
            }

            return t('Invalid code. {left} attempt(s) left.', ['left' => $left]);
        }

        $codes->deleteFor($uid);
        $this->clearPendingLogin();

        $this->startSession($user);
        $this->users->setFields($uid, ['last_login_at' => datetime_now(), 'failed_logins' => 0, 'locked_until' => null]);
        $this->throttle->clear('fail:' . $uid);
        $this->throttle->clear('pw:' . $uid);
        $this->throttle->clear($ip);
        audit('user.login', 'user', $uid, $user['name'], [], $user);

        return true;
    }
}
