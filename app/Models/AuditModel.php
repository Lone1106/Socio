<?php

declare(strict_types=1);

namespace App\Models;

use App\Libraries\Auth;
use App\Libraries\Iban;
use CodeIgniter\Model;

/**
 * Change log (audit trail): who changed what and when.
 *
 * Entries store the action key, the affected record and – for updates – old and new values.
 * Because those values are personal data, they are scrubbed when a member is deleted permanently
 * or anonymised, and entries older than RETENTION_DAYS are removed (see App\Libraries\Maintenance).
 */
class AuditModel extends Model
{
    protected $table         = 'audit_log';
    protected $returnType    = 'array';
    protected $allowedFields = ['user_id', 'user_name', 'action', 'entity_type', 'entity_id', 'entity_label', 'details'];
    protected $useTimestamps = true;
    protected $updatedField  = '';

    public const RETENTION_DAYS = 3 * 365;

    /** Action keys → English labels (translation keys). */
    public const ACTIONS = [
        'member.created'     => 'Member created',
        'member.updated'     => 'Member updated',
        'member.deleted'     => 'Member moved to recycle bin',
        'member.restored'    => 'Member restored',
        'member.purged'      => 'Member deleted permanently',
        'member.anonymised'  => 'Member anonymised',
        'member.iban_viewed' => 'IBAN viewed',
        'members.imported'   => 'CSV import',
        'members.exported'   => 'CSV export',
        'backup.downloaded'  => 'Backup downloaded',
        'log.exported'       => 'Change log downloaded',
        'user.login'         => 'Signed in',
        'user.created'       => 'User added',
        'user.deleted'       => 'User deleted',
        'user.updated'       => 'User changed',
        'user.role_changed'  => 'Role changed',
        'settings.updated'   => 'Settings changed',
    ];

    /**
     * Write a log entry. $details: free key/value data; for changes use ['field' => [old, new]].
     * $user defaults to the signed-in user; pass ['id' => null, 'name' => 'System'] for automatic actions.
     */
    public function write(string $action, ?string $entityType = null, ?int $entityId = null, ?string $entityLabel = null,
        array $details = [], ?array $user = null): void
    {
        $user ??= current_user();
        $this->insert([
            'user_id'      => $user['id'] ?? null,
            'user_name'    => $user['name'] ?? 'System',
            'action'       => $action,
            'entity_type'  => $entityType,
            'entity_id'    => $entityId,
            'entity_label' => $entityLabel,
            'details'      => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }

    /** Remove personal data about a member from the log (after permanent deletion or anonymisation). */
    public function scrubMember(int $memberId): void
    {
        $this->builder()->where('entity_type', 'member')->where('entity_id', $memberId)
            ->update(['entity_label' => null, 'details' => null]);
    }

    /** Log entries, newest first – all, or those about one record. */
    public function entries(int $limit, int $offset = 0, ?string $entityType = null, ?int $entityId = null): array
    {
        if ($entityType) {
            $this->where('entity_type', $entityType)->where('entity_id', $entityId);
        }

        return $this->orderBy('id', 'DESC')->findAll($limit, $offset);
    }

    /** All entries, newest first (CSV download). */
    public function allEntries(): array
    {
        return $this->orderBy('id', 'DESC')->findAll();
    }

    /** Delete entries older than RETENTION_DAYS (maintenance). */
    public function cleanup(): void
    {
        $this->where('created_at <', date('Y-m-d H:i:s', strtotime('-' . self::RETENTION_DAYS . ' days')))->delete();
    }

    // ------------------------------------------------------------------------------------------- recording changes

    /** Field-by-field differences between two records: ['field' => [old, new]] (only changed fields). */
    public static function diff(array $old, array $new, array $fields): array
    {
        $diff = [];
        foreach ($fields as $f) {
            $a = (string) ($old[$f] ?? '');
            $b = (string) ($new[$f] ?? '');
            if ($a !== $b) {
                $diff[$f] = [$a, $b];
            }
        }

        return $diff;
    }

    /**
     * IBAN change for the log – only "added / changed / removed", never the value itself.
     * $old: stored (encrypted) value, $new: value about to be saved (plain = newly entered, encrypted = unchanged).
     */
    public static function ibanChange(?string $old, string $new): ?string
    {
        $old = (string) $old;

        return match (true) {
            $new === '' && $old !== ''                                => 'removed',
            $new !== '' && ! Iban::isEncrypted($new) && $old === '' => 'added',
            $new !== '' && ! Iban::isEncrypted($new)                => 'changed',
            default                                                   => null,
        };
    }

    // ------------------------------------------------------------------------------------------- display

    /** Who made an entry: the user's name or "System". */
    public static function userLabel(array $entry): string
    {
        return $entry['user_name'] === 'System' ? t('System') : (string) $entry['user_name'];
    }

    public static function actionLabel(string $action): string
    {
        return t(self::ACTIONS[$action] ?? $action);
    }

    /** Human-readable details of an entry, e.g. ["E-mail: old@x → new@x", "3 added"]. */
    public static function details(array $entry): array
    {
        $details = $entry['details'] ? json_decode($entry['details'], true) : [];
        if (! is_array($details) || ! $details) {
            return [];
        }
        $labels = array_map(static fn ($f) => $f['label'], MemberModel::fields()) + [
            'club_name'   => t('Club name'), 'language' => t('Language'), 'primary_color' => t('Accent colour'),
            'logo'        => t('Logo'), 'retention_years' => t('Retention period'), 'role' => t('Role'),
            'imprint_url' => t('Imprint'), 'privacy_url' => t('Privacy policy'),
            'created'     => t('Added'), 'updated' => t('Updated'), 'skipped' => t('Skipped'), 'count' => t('Members'),
        ];
        $short = static fn (string $v) => $v === '' ? '–' : (mb_strlen($v) > 60 ? mb_substr($v, 0, 60) . '…' : $v);

        $lines = [];
        foreach ($details as $key => $value) {
            $label = $labels[$key] ?? (string) $key;
            if (is_array($value) && count($value) === 2 && array_is_list($value)) {
                [$old, $new] = array_map(static fn ($v) => self::value((string) $key, (string) $v), $value);
                $lines[]     = $label . ': ' . $short($old) . ' → ' . $short($new);
            } else {
                $lines[] = $label . ': ' . $short(self::value((string) $key, (string) $value));
            }
        }

        return $lines;
    }

    /** Display a stored value (translate status/role keys). */
    private static function value(string $key, string $value): string
    {
        return match ($key) {
            'status' => $value === '' ? '' : MemberModel::statusLabel($value),
            'role'   => $value === '' ? '' : Auth::roleLabel($value),
            'iban'   => match ($value) { 'added' => t('added'), 'changed' => t('changed'), 'removed' => t('removed'), default => '•••' },
            default  => $value,
        };
    }
}
