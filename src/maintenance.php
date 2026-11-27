<?php
declare(strict_types=1);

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
    set_setting('maintenance_at', (string)time());
    $system = ['id' => null, 'name' => 'System'];
    $db = db();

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

    // 3. Old change log entries and expired login codes
    $db->prepare('DELETE FROM audit_log WHERE created_at < ?')->execute([date('Y-m-d H:i:s', strtotime('-' . AUDIT_RETENTION_DAYS . ' days'))]);
    $db->prepare('DELETE FROM login_codes WHERE expires_at < ?')->execute([time()]);

    // 4. Old error log files
    log_cleanup();
}
