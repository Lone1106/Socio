<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Change log (audit trail): who changed what and when.
 *
 * Entries store the action key, the affected record and – for updates – old and new values.
 * Because those values are personal data, they are scrubbed when a member is deleted permanently
 * or anonymised, and entries older than AUDIT_RETENTION_DAYS are removed (see maintenance.php).
 */

const AUDIT_RETENTION_DAYS = 3 * 365;

/** Action keys → English labels (translation keys). */
const AUDIT_ACTIONS = [
    'member.created'    => 'Member created',
    'member.updated'    => 'Member updated',
    'member.deleted'    => 'Member moved to recycle bin',
    'member.restored'   => 'Member restored',
    'member.purged'     => 'Member deleted permanently',
    'member.anonymised' => 'Member anonymised',
    'member.iban_viewed' => 'IBAN viewed',
    'members.imported'  => 'CSV import',
    'members.exported'  => 'CSV export',
    'backup.downloaded' => 'Backup downloaded',
    'log.exported'      => 'Change log downloaded',
    'user.login'        => 'Signed in',
    'user.created'      => 'User added',
    'user.deleted'      => 'User deleted',
    'user.role_changed' => 'Role changed',
    'settings.updated'  => 'Settings changed',
];

/**
 * Write a log entry. $details: free key/value data; for changes use ['field' => [old, new]].
 * $user defaults to the signed-in user; pass ['id' => null, 'name' => 'System'] for automatic actions.
 */
function audit(string $action, ?string $entityType = null, ?int $entityId = null, ?string $entityLabel = null,
               array $details = [], ?array $user = null): void
{
    $user ??= current_user();
    db()->prepare('INSERT INTO audit_log (created_at, user_id, user_name, action, entity_type, entity_id, entity_label, details)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([now(), $user['id'] ?? null, $user['name'] ?? 'System', $action, $entityType, $entityId, $entityLabel,
                   $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null]);
}

/**
 * IBAN change for the log – only "added / changed / removed", never the value itself.
 * $old: stored (encrypted) value, $new: value about to be saved (plain = newly entered, encrypted = unchanged).
 */
function audit_iban_change(?string $old, string $new): ?string
{
    $old = (string)$old;
    return match (true) {
        $new === '' && $old !== ''                   => 'removed',
        $new !== '' && !is_encrypted($new) && $old === '' => 'added',
        $new !== '' && !is_encrypted($new)           => 'changed',
        default                                      => null,
    };
}

/** Field-by-field differences between two records: ['field' => [old, new]] (only changed fields). */
function audit_diff(array $old, array $new, array $fields): array
{
    $diff = [];
    foreach ($fields as $f) {
        $a = (string)($old[$f] ?? '');
        $b = (string)($new[$f] ?? '');
        if ($a !== $b) {
            $diff[$f] = [$a, $b];
        }
    }
    return $diff;
}

/** Remove personal data about a member from the log (after permanent deletion or anonymisation). */
function audit_scrub_member(int $memberId): void
{
    db()->prepare("UPDATE audit_log SET entity_label = NULL, details = NULL WHERE entity_type = 'member' AND entity_id = ?")
        ->execute([$memberId]);
}

/** Load log entries, newest first. */
function audit_entries(int $limit, int $offset = 0, ?string $entityType = null, ?int $entityId = null): array
{
    $where = $entityType ? 'WHERE entity_type = ? AND entity_id = ?' : '';
    $st = db()->prepare("SELECT * FROM audit_log $where ORDER BY id DESC LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset);
    $st->execute($entityType ? [$entityType, $entityId] : []);
    return $st->fetchAll();
}

function audit_action_label(string $action): string
{
    return t(AUDIT_ACTIONS[$action] ?? $action);
}

/** Human-readable details of an entry, e.g. ["E-mail: old@x → new@x", "3 added"]. */
function audit_details(array $entry): array
{
    $details = $entry['details'] ? json_decode($entry['details'], true) : [];
    if (!is_array($details) || !$details) {
        return [];
    }
    $labels = array_map(fn($f) => $f['label'], member_fields()) + [
        'club_name' => t('Club name'), 'language' => t('Language'), 'primary_color' => t('Accent colour'),
        'logo' => t('Logo'), 'retention_years' => t('Retention period'), 'role' => t('Role'),
        'created' => t('Added'), 'updated' => t('Updated'), 'skipped' => t('Skipped'), 'count' => t('Members'),
    ];
    $short = fn(string $v) => $v === '' ? '–' : (mb_strlen($v) > 60 ? mb_substr($v, 0, 60) . '…' : $v);

    $lines = [];
    foreach ($details as $key => $value) {
        $label = $labels[$key] ?? (string)$key;
        if (is_array($value) && count($value) === 2 && array_is_list($value)) {
            [$old, $new] = array_map(fn($v) => audit_value((string)$key, (string)$v), $value);
            $lines[] = $label . ': ' . $short($old) . ' → ' . $short($new);
        } else {
            $lines[] = $label . ': ' . $short(audit_value((string)$key, (string)$value));
        }
    }
    return $lines;
}

/** Display a stored value (translate status/role keys). */
function audit_value(string $key, string $value): string
{
    return match ($key) {
        'status' => $value === '' ? '' : status_label($value),
        'role'   => $value === '' ? '' : role_label($value),
        'iban'   => match ($value) { 'added' => t('added'), 'changed' => t('changed'), 'removed' => t('removed'), default => '•••' },
        default  => $value,
    };
}
