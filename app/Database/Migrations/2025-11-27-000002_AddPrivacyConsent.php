<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Migration;

/** Privacy policy consent date + unique member numbers. (Pre-release databases still had a birth_date column, which is removed here.) */
class AddPrivacyConsent extends Migration
{
    public function up(): void
    {
        $this->transaction(function (): void {
            $columns = array_column($this->db->query('PRAGMA table_info(members)')->getResultArray(), 'name');
            if (in_array('birth_date', $columns, true)) {
                $this->db->connID->exec('ALTER TABLE members DROP COLUMN birth_date');
            }
            $this->db->connID->exec('ALTER TABLE members ADD COLUMN privacy_accepted_at TEXT;
                CREATE UNIQUE INDEX idx_members_no ON members (member_no) WHERE member_no IS NOT NULL;');
        });
    }

    public function down(): void
    {
        $this->transaction('DROP INDEX idx_members_no; ALTER TABLE members DROP COLUMN privacy_accepted_at;');
    }
}
