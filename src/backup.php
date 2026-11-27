<?php
declare(strict_types=1);

/*
 * Database backup: a consistent copy of the SQLite database, streamed as a download.
 * The copy is created with VACUUM INTO (safe while the app is in use) and deleted right after sending.
 */

function send_database_backup(): never
{
    $tmp = DATA_DIR . '/backup-' . bin2hex(random_bytes(8)) . '.sqlite';
    try {
        db()->prepare('VACUUM INTO ?')->execute([$tmp]);
    } catch (PDOException $ex) {
        // Very old SQLite without VACUUM INTO → plain file copy
        if (!copy(DATA_DIR . '/socio.sqlite', $tmp)) {
            throw new RuntimeException('Backup failed: ' . $ex->getMessage());
        }
    }
    audit('backup.downloaded');

    $name = trim(preg_replace('/[^a-z0-9]+/i', '-', club_name()), '-') ?: 'club';
    header('Content-Type: application/vnd.sqlite3');
    header('Content-Disposition: attachment; filename="' . $name . '-backup-' . date('Y-m-d-His') . '.sqlite"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store, private');
    readfile($tmp);
    @unlink($tmp);
    exit;
}
