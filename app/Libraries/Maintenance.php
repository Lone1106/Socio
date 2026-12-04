<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AuditModel;
use App\Models\LoginCodeModel;
use App\Models\MemberModel;
use App\Models\SettingModel;
use App\Models\ThrottleModel;
use Config\Socio;
use Throwable;

/**
 * Housekeeping that would normally be a cron job. Runs at most once per hour, triggered by a normal page request of
 * a signed-in user (see App\Filters\PageAccess) – so it works on simple webhosting without cron. It runs after that
 * user's page has been sent, so nobody waits for it and an error in it never breaks a page.
 * With a cron job (php spark socio:maintenance, or bin/cron.php) it runs on time even when nobody visits – the visits
 * then rarely find anything left to do.
 */
final class Maintenance
{
    public const INTERVAL        = 3600;
    public const LOG_KEEP_MONTHS = 12;  // error log files are kept this long
    public const CRON_GAP        = 300; // a cron run is skipped if the housekeeping ran less than this ago (seconds)

    private static bool $scheduled = false;

    /**
     * Run the housekeeping (if due) once the current page has been sent. With PHP-FPM or LiteSpeed the visitor gets the
     * page right away; elsewhere it has arrived completely, only the connection stays open a little longer.
     */
    public static function schedule(): void
    {
        if (self::$scheduled || time() - (int) setting('maintenance_at', '0') < self::INTERVAL) {
            return;
        }
        self::$scheduled = true;
        register_shutdown_function(static function (): void {
            // Release the session first – it is locked while open, so the visitor's next click would wait for us
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            ignore_user_abort(true);

            try {
                self::run();
            } catch (Throwable $ex) {
                log_error('Maintenance failed', $ex); // the next run (in an hour) tries again
            }
        });
    }

    /**
     * Run the housekeeping unless it ran less than $gap seconds ago (visits: an hour; cron: CRON_GAP – so an hourly cron
     * job isn't skipped because a visit came first). Returns whether it ran.
     */
    public static function run(int $gap = self::INTERVAL): bool
    {
        if (time() - (int) setting('maintenance_at', '0') < $gap
            || ! model(SettingModel::class)->claimMaintenance(time(), $gap)) {
            return false;
        }
        $system  = ['id' => null, 'name' => 'System'];
        $members = model(MemberModel::class);

        // 1. Exit date reached → status "former"
        foreach ($members->exitDateReached() as $m) {
            $members->setFormer((int) $m['id']);
            audit('member.updated', 'member', (int) $m['id'], MemberModel::displayName($m), ['status' => [$m['status'], 'former']], $system);
        }

        // 2. Empty the recycle bin after TRASH_DAYS
        foreach ($members->trashedBefore(date('Y-m-d H:i:s', strtotime('-' . MemberModel::TRASH_DAYS . ' days'))) as $m) {
            $members->purge($m, $system);
        }

        // 3. Old change log entries, expired login codes and sign-in blocks
        model(AuditModel::class)->cleanup();
        model(LoginCodeModel::class)->deleteExpired();
        model(ThrottleModel::class)->cleanup(Auth::THROTTLE_DAY);

        // 4. Old error log files and backup copies left behind
        self::cleanupLogs();
        self::cleanupBackups();

        return true;
    }

    /** Delete log files older than LOG_KEEP_MONTHS. */
    private static function cleanupLogs(): void
    {
        $cutoff = date('Y-m-d', strtotime('-' . self::LOG_KEEP_MONTHS . ' months'));
        foreach (glob(WRITEPATH . 'logs/log-*.log') ?: [] as $file) {
            if (preg_match('/log-(\d{4}-\d{2}-\d{2})\.log$/', $file, $m) && $m[1] < $cutoff) {
                @unlink($file);
            }
        }
    }

    /** Delete backup copies left behind, e.g. after a server crash during a download. */
    private static function cleanupBackups(): void
    {
        foreach (glob(config(Socio::class)->dataDir() . '/backup-*.sqlite') ?: [] as $file) {
            if (filemtime($file) < time() - 3600) {
                @unlink($file);
            }
        }
    }
}
