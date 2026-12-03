<?php
declare(strict_types=1);

// Only via index.php – a direct request to this file does nothing
if (get_included_files()[0] === __FILE__) {
    exit;
}

define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', APP_ROOT . '/uploads');
define('APP_NAME', 'Socio');
define('IS_DEV', getenv('IS_DDEV_PROJECT') === 'true');

error_reporting(E_ALL);
ini_set('display_errors', IS_DEV ? '1' : '0');
ini_set('log_errors', '1');
mb_internal_encoding('UTF-8');

require __DIR__ . '/helpers.php';

// Time zone for dates and the change log (config.php → timezone)
$timezone = (string)config('timezone', 'Europe/Berlin');
$timezoneValid = in_array($timezone, timezone_identifiers_list(), true);
date_default_timezone_set($timezoneValid ? $timezone : 'Europe/Berlin');

// Database folder – can be moved outside the web root via config.php ('data_dir')
define('DATA_DIR', rtrim((string)config('data_dir', '') ?: APP_ROOT . '/data', '/'));

// Error log in data/logs/ (not reachable via URL, readable via SFTP)
require __DIR__ . '/logging.php';
log_init();
if (!$timezoneValid) {
    log_error("Unknown time zone '$timezone' in config.php (e.g. 'Europe/Berlin', 'Europe/London') – using Europe/Berlin.");
}

require __DIR__ . '/i18n.php';
require __DIR__ . '/db.php';
require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/mail.php';
require __DIR__ . '/crypto.php';
require __DIR__ . '/members.php';
require __DIR__ . '/csv.php';
require __DIR__ . '/audit.php';
require __DIR__ . '/maintenance.php';
require __DIR__ . '/logo.php';
require __DIR__ . '/backup.php';
require __DIR__ . '/view/icons.php';
require __DIR__ . '/view/forms.php';
require __DIR__ . '/view/audit.php';
require __DIR__ . '/view/layout.php';

// Never show internals to visitors: log the details, show a generic page
set_exception_handler(function (Throwable $ex): void {
    log_error('Uncaught exception', $ex);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo IS_DEV
        ? '<pre>' . htmlspecialchars((string)$ex, ENT_QUOTES, 'UTF-8') . '</pre>'
        : '<!DOCTYPE html><meta charset="utf-8"><title>Error</title><p style="font-family:sans-serif;margin:3rem;text-align:center">'
          . 'An unexpected error occurred. Please try again later. / Ein unerwarteter Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.</p>';
});

// Enforce HTTPS (config.php → 'force_https')
if (config('force_https', false) && !is_https() && PHP_SAPI !== 'cli') {
    // To the host from base_url if configured; otherwise the request's host without the HTTP port
    $host = config('base_url', '') !== '' ? app_host() : preg_replace('/:\d+$/', '', (string)app_host());
    if ($host) {
        header('Cache-Control: private'); // browsers may keep the redirect, shared caches must not
        header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
}

// Security headers
header_remove('X-Powered-By');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
// Personal data must not end up in browser or proxy caches
header('Cache-Control: no-store, private');
if (is_https() && config('hsts', false)) {
    header('Strict-Transport-Security: max-age=31536000');
}

// Session files live in <data_dir>/sessions, not in the server's temp folder, which is often shared on cheap hosting –
// they can contain member data (a pending CSV import). PHP cleans them up itself: some hosts switch that off and use
// a cron job with its own (shorter) lifetime instead, which would also cut the idle timeout below.
$sessionDir = DATA_DIR . '/sessions';
if (is_dir($sessionDir) || @mkdir($sessionDir, 0700, true)) {
    if (!is_file($sessionDir . '/.htaccess')) {
        @file_put_contents($sessionDir . '/.htaccess', "Require all denied\n");
    }
    ini_set('session.save_path', $sessionDir);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
} else {
    log_error('Cannot create the session folder ' . $sessionDir . ' – using the server default.');
}

// Session
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
ini_set('session.gc_maxlifetime', (string)(SESSION_IDLE + 300));
session_name('socio_sid');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
