<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Error log: one file per month in data/logs/ (error-YYYY-MM.log).
 *
 * - data/ is blocked from web access (data/.htaccess, plus logs/.htaccess as a second layer), so the logs
 *   can only be read via SFTP/FTP – or move data_dir outside the web root in config.php.
 * - PHP errors/warnings and uncaught exceptions end up here automatically; app code uses log_error().
 * - Entries contain the page, HTTP method and user ID, but no names, e-mail addresses or form data.
 * - Files older than LOG_KEEP_MONTHS are deleted by the hourly maintenance.
 */

const LOG_KEEP_MONTHS = 12;

define('LOG_DIR', DATA_DIR . '/logs');

/** Point PHP's error_log at the monthly log file (called once in bootstrap). */
function log_init(): void
{
    if (!is_dir(LOG_DIR) && !@mkdir(LOG_DIR, 0750, true) && !is_dir(LOG_DIR)) {
        return; // not writable → PHP keeps logging to the server's default error log
    }
    if (!is_file(LOG_DIR . '/.htaccess')) {
        @file_put_contents(LOG_DIR . '/.htaccess', "Require all denied\n");
    }
    ini_set('error_log', LOG_DIR . '/error-' . date('Y-m') . '.log');
    // Stack traces without function arguments – they could contain passwords or member data
    ini_set('zend.exception_ignore_args', '1');
}

/** Write an error to the log with request context. */
function log_error(string $message, ?Throwable $ex = null): void
{
    $context = sprintf('[%s %s user=%s]',
        $_SERVER['REQUEST_METHOD'] ?? 'CLI',
        preg_replace('/[^a-z_]/', '', (string)($_GET['p'] ?? '-')) ?: '-',
        isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : '-');
    $line = $context . ' ' . $message;
    if ($ex) {
        $line .= ' | ' . get_class($ex) . ': ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine()
               . "\n" . $ex->getTraceAsString();
    }
    error_log($line);
}

/** Delete log files older than LOG_KEEP_MONTHS (called by maintenance). */
function log_cleanup(): void
{
    $cutoff = date('Y-m', strtotime('-' . LOG_KEEP_MONTHS . ' months'));
    foreach (glob(LOG_DIR . '/error-*.log') ?: [] as $file) {
        if (preg_match('/error-(\d{4}-\d{2})\.log$/', $file, $m) && $m[1] < $cutoff) {
            @unlink($file);
        }
    }
}

/** Log folder for display in the settings: relative to the app if inside it, otherwise absolute. */
function log_dir_display(): string
{
    return str_starts_with(LOG_DIR, APP_ROOT . '/') ? substr(LOG_DIR, strlen(APP_ROOT) + 1) . '/' : LOG_DIR . '/';
}
