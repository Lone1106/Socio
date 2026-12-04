<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Club settings stored in the database (settings table): name, language, logo, accent colour, retention …
 * Server configuration (mail, security) lives in .env instead – see .env.example.
 */
class SettingModel extends Model
{
    protected $table            = 'settings';
    protected $primaryKey       = 'key';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $allowedFields    = ['key', 'value'];

    /** @var array<string, string>|null */
    private ?array $cache = null;

    /** @return array<string, string> */
    public function allSettings(bool $reload = false): array
    {
        if ($this->cache === null || $reload) {
            $this->cache = array_map('strval', array_column($this->select('key, value')->findAll(), 'value', 'key'));
        }

        return $this->cache;
    }

    /** A setting, or $default if it is missing or empty. */
    public function value(string $key, string $default = ''): string
    {
        $all = $this->allSettings();

        return isset($all[$key]) && $all[$key] !== '' ? $all[$key] : $default;
    }

    public function store(string $key, string $value): void
    {
        $this->builder()->replace(['key' => $key, 'value' => $value]);
        $this->allSettings(true);
    }

    /** Claim the hourly maintenance run atomically, so two simultaneous requests can't both run it. */
    public function claimMaintenance(int $now, int $interval): bool
    {
        $this->builder()->ignore()->insert(['key' => 'maintenance_at', 'value' => '0']);
        $this->builder()->where('key', 'maintenance_at')->where('CAST(value AS INTEGER) <=', $now - $interval)
            ->update(['value' => (string) $now]);
        $claimed = $this->db->affectedRows() > 0;
        $this->allSettings(true);

        return $claimed;
    }
}
