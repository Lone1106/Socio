<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/** Exit date, recycle bin, anonymisation, read-only role, change log. */
class AddRecycleBinAndChangeLog extends Migration
{
    public function up(): void
    {
        $this->transaction(<<<'SQL'
            ALTER TABLE members ADD COLUMN left_at TEXT;
            ALTER TABLE members ADD COLUMN deleted_at TEXT;
            ALTER TABLE members ADD COLUMN anonymised_at TEXT;
            CREATE INDEX idx_members_deleted ON members (deleted_at);

            ALTER TABLE users ADD COLUMN role TEXT NOT NULL DEFAULT 'admin';

            CREATE TABLE audit_log (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                created_at   TEXT    NOT NULL,
                user_id      INTEGER,
                user_name    TEXT,
                action       TEXT    NOT NULL,
                entity_type  TEXT,
                entity_id    INTEGER,
                entity_label TEXT,
                details      TEXT
            );
            CREATE INDEX idx_audit_entity ON audit_log (entity_type, entity_id);
            CREATE INDEX idx_audit_created ON audit_log (created_at);
            SQL);
    }

    public function down(): void
    {
        $this->transaction(<<<'SQL'
            DROP TABLE audit_log;
            ALTER TABLE users DROP COLUMN role;
            DROP INDEX idx_members_deleted;
            ALTER TABLE members DROP COLUMN anonymised_at;
            ALTER TABLE members DROP COLUMN deleted_at;
            ALTER TABLE members DROP COLUMN left_at;
            SQL);
    }
}
