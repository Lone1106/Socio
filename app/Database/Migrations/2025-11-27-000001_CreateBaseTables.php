<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/** Users with login codes, members, settings. */
class CreateBaseTables extends Migration
{
    public function up(): void
    {
        $this->transaction(<<<'SQL'
            CREATE TABLE users (
                id             INTEGER PRIMARY KEY AUTOINCREMENT,
                name           TEXT    NOT NULL,
                email          TEXT    NOT NULL UNIQUE COLLATE NOCASE,
                password_hash  TEXT    NOT NULL,
                failed_logins  INTEGER NOT NULL DEFAULT 0,
                locked_until   INTEGER,
                last_login_at  TEXT,
                created_at     TEXT    NOT NULL
            );

            CREATE TABLE login_codes (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                code_hash   TEXT    NOT NULL,
                expires_at  INTEGER NOT NULL,
                attempts    INTEGER NOT NULL DEFAULT 0
            );

            CREATE TABLE members (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                member_no   TEXT,
                first_name  TEXT NOT NULL,
                last_name   TEXT NOT NULL,
                email       TEXT,
                phone       TEXT,
                street      TEXT,
                zip         TEXT,
                city        TEXT,
                joined_at   TEXT,
                status      TEXT NOT NULL DEFAULT 'active',
                notes       TEXT,
                created_at  TEXT NOT NULL,
                updated_at  TEXT NOT NULL
            );
            CREATE INDEX idx_members_name ON members (last_name, first_name);

            CREATE TABLE settings (
                key    TEXT PRIMARY KEY,
                value  TEXT NOT NULL DEFAULT ''
            );
            SQL);
    }

    public function down(): void
    {
        $this->transaction('DROP TABLE settings; DROP TABLE members; DROP TABLE login_codes; DROP TABLE users;');
    }
}
