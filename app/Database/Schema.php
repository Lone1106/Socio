<?php

declare(strict_types=1);

namespace App\Database;

use CodeIgniter\Database\SQLite3\Connection;
use Config\Services;

/**
 * Keeps the database schema up to date on every request – simple webhosting has no command line for `spark migrate`.
 *
 * The migrations in app/Database/Migrations run in order; afterwards PRAGMA user_version holds their number, so a
 * request only has to compare two numbers. Databases from before the move to CodeIgniter kept their schema version
 * in user_version only (1–5): the matching migrations are recorded as applied instead of being run again.
 *
 * To change the schema, add a migration (php spark make:migration) – never edit one that has been released.
 */
final class Schema
{
    public static function update(Connection $db): void
    {
        $files   = glob(APPPATH . 'Database/Migrations/*.php') ?: [];
        $version = (int) $db->connID->querySingle('PRAGMA user_version');
        if ($version >= count($files)) {
            return;
        }

        $runner = Services::migrations(null, $db, false);
        $runner->setNamespace('App');

        if ($version > 0 && ! $db->tableExists('migrations')) {
            self::adoptLegacySchema($runner, $db, $version);
        }

        $runner->latest();

        $applied = count($runner->getHistory());
        $db->connID->exec('PRAGMA user_version = ' . $applied);
    }

    /** Record the first $version migrations as applied (databases created before the move to CodeIgniter). */
    private static function adoptLegacySchema(\CodeIgniter\Database\MigrationRunner $runner, Connection $db, int $version): void
    {
        $runner->ensureTable();
        $rows = [];
        foreach (array_slice($runner->findMigrations(), 0, $version) as $migration) {
            $rows[] = [
                'version'   => $migration->version,
                'class'     => $migration->class,
                'group'     => 'default',
                'namespace' => $migration->namespace,
                'time'      => time(),
                'batch'     => 1,
            ];
        }
        if ($rows !== []) {
            $db->table('migrations')->insertBatch($rows);
        }
    }
}
