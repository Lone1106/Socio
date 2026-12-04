<?php

declare(strict_types=1);

namespace App\Database;

use CodeIgniter\Database\Migration as BaseMigration;
use Throwable;

/**
 * Base class of the Socio migrations. The schema is written in plain SQLite SQL rather than with Forge: it uses
 * partial unique indexes (… WHERE member_no IS NOT NULL) and COLLATE NOCASE columns, which Forge can't
 * express, and it has to match databases created before the move to CodeIgniter exactly.
 * Each migration runs in one transaction – it is applied completely or not at all.
 */
abstract class Migration extends BaseMigration
{
    /** Run SQL statements (several, separated by ";") or a callback in one transaction. */
    protected function transaction(string|callable $work): void
    {
        $this->db->transBegin();

        try {
            is_string($work) ? $this->db->connID->exec($work) : $work();
            $this->db->transCommit();
        } catch (Throwable $ex) {
            $this->db->transRollback();

            throw $ex;
        }
    }
}
