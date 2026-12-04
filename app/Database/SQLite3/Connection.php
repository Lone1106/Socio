<?php

declare(strict_types=1);

namespace App\Database\SQLite3;

use App\Database\Schema;
use App\Libraries\Text;
use CodeIgniter\Database\SQLite3\Connection as BaseConnection;
use RuntimeException;

/**
 * CodeIgniter's SQLite3 driver with three additions for Socio (Config\Database: DBDriver = App\Database\SQLite3):
 *
 * - Transactions start with BEGIN IMMEDIATE: they take the write lock right away, so a check and the write that follows
 *   (is this member number still free? → save the member) can't be interleaved with another request.
 * - SQL helpers: fold() – lower case for every alphabet (SQLite's own LIKE and lower() only know A–Z, so "über" wouldn't
 *   find "Über"); collation ALPHA – alphabetical order with umlauts next to their base letter (Text::compareAlphabetically()).
 *   Only used in queries, never in the schema, so the database stays readable by any SQLite tool.
 * - On the first connection the schema is brought up to date (App\Database\Schema) – simple webhosting has no
 *   command line for `spark migrate`.
 */
class Connection extends BaseConnection
{
    public function connect(bool $persistent = false)
    {
        $dir = dirname($this->database);
        if ($this->database !== ':memory:' && ! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Cannot create data directory: ' . $dir);
        }

        return parent::connect($persistent);
    }

    public function initialize()
    {
        if ($this->connID) {
            return;
        }
        parent::initialize();

        $this->connID->createFunction('fold', static fn (mixed $s): ?string => $s === null ? null : mb_strtolower((string) $s), 1, SQLITE3_DETERMINISTIC);
        $this->connID->createCollation('ALPHA', [Text::class, 'compareAlphabetically']);
        // Overwrite deleted content with zeros – otherwise erased member data stays readable in the database file
        $this->connID->exec('PRAGMA secure_delete = ON');

        if ($this->database !== ':memory:') {
            Schema::update($this);
        }
    }

    protected function _transBegin(): bool
    {
        return $this->connID->exec('BEGIN IMMEDIATE');
    }
}
