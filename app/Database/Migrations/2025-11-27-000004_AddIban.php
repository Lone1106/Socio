<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/** Optional IBAN (encrypted, see App\Libraries\Iban). */
class AddIban extends Migration
{
    public function up(): void
    {
        $this->transaction('ALTER TABLE members ADD COLUMN iban TEXT;');
    }

    public function down(): void
    {
        $this->transaction('ALTER TABLE members DROP COLUMN iban;');
    }
}
