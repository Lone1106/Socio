<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/** Sign-in throttling per IP address and per account (see App\Models\ThrottleModel). */
class CreateLoginThrottle extends Migration
{
    public function up(): void
    {
        $this->transaction(<<<'SQL'
            CREATE TABLE login_throttle (
                key           TEXT    PRIMARY KEY,
                fails         INTEGER NOT NULL DEFAULT 0,
                window_start  INTEGER NOT NULL,
                locked_until  INTEGER
            );
            SQL);
    }

    public function down(): void
    {
        $this->transaction('DROP TABLE login_throttle;');
    }
}
