<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/**
 * Login codes are kept (hashed) in the session of the sign-in they belong to (App\Libraries\Auth), no longer in the
 * database – so a code only works in the browser that asked for it. Codes still waiting are dropped: whoever was
 * signing in asks for a new one.
 */
class LoginCodesInSession extends Migration
{
    public function up(): void
    {
        $this->transaction('DROP TABLE login_codes');
    }

    public function down(): void
    {
        $this->transaction(<<<'SQL'
            CREATE TABLE login_codes (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                code_hash   TEXT    NOT NULL,
                expires_at  INTEGER NOT NULL,
                attempts    INTEGER NOT NULL DEFAULT 0
            );
            SQL);
    }
}
