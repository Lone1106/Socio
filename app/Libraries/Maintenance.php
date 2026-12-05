<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AuditModel;
use App\Models\MemberModel;
use App\Models\SettingModel;
use App\Models\ThrottleModel;
use Config\Socio;

/**
 * Housekeeping that would normally be a cron job. Runs at most once per hour, triggered by a normal page request of
 * a signed-in user (see App\Filters\PageAccess) – so it works on simple webhosting without cron. It runs after that
 * user's page has been sent (AfterResponse), so nobody waits for it and an error in it never breaks a page.
 * With a cron job (php spark socio:maintenance, or bin/cron.php) it runs on time even when nobody visits – the visits
 * then rarely find anything left to do.
 * A test version (socio.testMode – a public dummy) keeps its data as it is: only the technical clean-up runs (sign-in
 * blocks, log files, the logo's icons), nothing that changes members, the recycle bin or the change log.
 */
final class Maintenance
{
    public const INTERVAL        = 3600;
    public const LOG_KEEP_MONTHS = 12;  // error log files are kept this long
    public const CRON_GAP        = 300; // a cron run is skipped if the housekeeping ran less than this ago (seconds)

    private static bool $scheduled = false;

    /** Run the housekeeping (if due) once the current page has been sent. If it fails, the next run (in an hour) tries again. */
    public static function schedule(): void
    {
        if (self::$scheduled || time() - (int) setting('maintenance_at', '0') < self::INTERVAL) {
            return;
        }
        self::$scheduled = true;
        AfterResponse::run(static fn () => self::run(), 'Maintenance');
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
        if (test_mode()) {
            self::cleanupTechnical();

            return true;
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

        // 3. Old change log entries
        model(AuditModel::class)->cleanup();

        // 4. Expired sign-in blocks, old log files, backup copies left behind
        self::cleanupTechnical();

        return true;
    }

    /** The clean-up that touches no member data – also in a test version. */
    private static function cleanupTechnical(): void
    {
        Logo::addMissingIcons(); // for a logo uploaded before there were tab, home screen and app icons
        model(ThrottleModel::class)->cleanup(Auth::THROTTLE_DAY);
        self::cleanupLogs();
        self::cleanupBackups();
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
