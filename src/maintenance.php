<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Housekeeping that would normally be a cron job. Runs at most once per hour, triggered by a normal
 * page request of a signed-in user – so it works on simple webhosting without cron.
 */

const MAINTENANCE_INTERVAL = 3600;

function run_maintenance(): void
{
    if (time() - (int)setting('maintenance_at', '0') < MAINTENANCE_INTERVAL) {
        return;
    }
    // Claim the run atomically, so two simultaneous requests can't both run it
    $db = db();
    $now = time();
    $db->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('maintenance_at', '0')");
    $st = $db->prepare("UPDATE settings SET value = ? WHERE key = 'maintenance_at' AND CAST(value AS INTEGER) <= ?");
    $st->execute([(string)$now, $now - MAINTENANCE_INTERVAL]);
    settings_all(true);
    if ($st->rowCount() === 0) {
        return;
    }
    $system = ['id' => null, 'name' => 'System'];

    // 1. Exit date reached → status "former"
    $st = $db->prepare("SELECT * FROM members WHERE deleted_at IS NULL AND status != 'former' AND left_at IS NOT NULL AND left_at <= ?");
    $st->execute([date('Y-m-d')]);
    foreach ($st->fetchAll() as $m) {
        $db->prepare("UPDATE members SET status = 'former', updated_at = ? WHERE id = ?")->execute([now(), $m['id']]);
        audit('member.updated', 'member', (int)$m['id'], member_name($m), ['status' => [$m['status'], 'former']], $system);
    }

    // 2. Empty the recycle bin after TRASH_DAYS
    $st = $db->prepare('SELECT * FROM members WHERE deleted_at IS NOT NULL AND deleted_at < ?');
    $st->execute([date('Y-m-d H:i:s', strtotime('-' . TRASH_DAYS . ' days'))]);
    foreach ($st->fetchAll() as $m) {
        purge_member($m, $system);
    }

    // 3. Old change log entries, expired login codes and sign-in blocks
    $db->prepare('DELETE FROM audit_log WHERE created_at < ?')->execute([date('Y-m-d H:i:s', strtotime('-' . AUDIT_RETENTION_DAYS . ' days'))]);
    $db->prepare('DELETE FROM login_codes WHERE expires_at < ?')->execute([time()]);
    $db->prepare('DELETE FROM login_throttle WHERE COALESCE(locked_until, 0) < ? AND window_start < ?')
        ->execute([time(), time() - LOCK_SECONDS]);

    // 4. Old error log files and backup copies left behind
    log_cleanup();
    backup_cleanup();
}
