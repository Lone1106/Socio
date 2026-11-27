<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/**
 * Member field definitions (labels in English = translation keys).
 * The form, validation, CSV export and CSV import are all generated from this list.
 * To add a field: add a migration in db.php (ALTER TABLE members ADD COLUMN …), an entry here
 * and the German label in src/lang/de.php.
 */
function member_field_definitions(): array
{
    return [
        'member_no'           => ['label' => 'Member no.', 'type' => 'text', 'span' => 6, 'help' => 'Assigned automatically.'],
        'status'              => ['label' => 'Status', 'type' => 'select', 'required' => true, 'span' => 6],
        'first_name'          => ['label' => 'First name', 'type' => 'text', 'required' => true, 'span' => 6],
        'last_name'           => ['label' => 'Last name', 'type' => 'text', 'required' => true, 'span' => 6],
        'email'               => ['label' => 'E-mail', 'type' => 'email', 'required' => true, 'span' => 7],
        'phone'               => ['label' => 'Phone', 'type' => 'tel', 'span' => 5],
        'joined_at'           => ['label' => 'Member since', 'type' => 'date', 'span' => 6],
        'left_at'             => ['label' => 'Exit date', 'type' => 'date', 'span' => 6, 'help' => 'From this date on, the status is set to "Former".'],
        'privacy_accepted_at' => ['label' => 'Privacy policy accepted on', 'type' => 'date', 'today_button' => true, 'span' => 6,
                                  'help' => 'Empty = not accepted yet.'],
        'street'              => ['label' => 'Street', 'type' => 'text', 'span' => 12],
        'zip'                 => ['label' => 'ZIP code', 'type' => 'text', 'span' => 4],
        'city'                => ['label' => 'City', 'type' => 'text', 'span' => 8],
        // Internal: never shown to read-only users
        'notes'               => ['label' => 'Notes', 'type' => 'textarea', 'span' => 12, 'hide_label' => true, 'admin_only' => true],
        // Sensitive: stored encrypted (src/crypto.php), shown masked, never exported/imported or written to the change log
        'iban'                => ['label' => 'IBAN', 'type' => 'iban', 'span' => 12, 'sensitive' => true],
    ];
}

/** Field definitions with labels/help translated into the current language. */
function member_fields(): array
{
    $fields = member_field_definitions();
    foreach ($fields as $key => &$f) {
        $f['label'] = t($f['label']);
        if (isset($f['help'])) {
            $f['help'] = t($f['help']);
        }
        if ($key === 'status') {
            $f['options'] = member_statuses();
        }
    }
    return $fields;
}

/** Grouping of the member form (the field order above is used for the CSV export). */
function member_sections(): array
{
    return [
        [t('Personal data'), t('Name of the member.'), ['first_name', 'last_name']],
        [t('Contact & address'), t('How the club can reach the member.'), ['email', 'phone', 'street', 'zip', 'city']],
        [t('Membership'), t('Member number, status, dates and privacy consent.'), ['member_no', 'status', 'joined_at', 'left_at', 'privacy_accepted_at']],
        [t('Bank details'), t('Optional. Stored encrypted and shown masked.'), ['iban']],
        [t('Notes'), t('Internal notes, only visible to administrators.'), ['notes']],
    ];
}

/** Status keys with their English labels (translation keys). */
const MEMBER_STATUSES = ['active' => 'Active', 'passive' => 'Passive', 'honorary' => 'Honorary', 'former' => 'Former'];

function member_statuses(): array
{
    return array_map('t', MEMBER_STATUSES);
}

function status_label(string $status): string
{
    return member_statuses()[$status] ?? $status;
}

/** Find an active member (not in the recycle bin). */
function find_member(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM members WHERE id = ? AND deleted_at IS NULL');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Find a member in the recycle bin. */
function find_trashed_member(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM members WHERE id = ? AND deleted_at IS NOT NULL');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Display name ("Anna Müller"), or a placeholder for anonymised members. */
function member_name(array $m): string
{
    return $m['anonymised_at'] ? t('Anonymised member') : trim($m['first_name'] . ' ' . $m['last_name']);
}

/** Link to a member's detail view (editing only via the explicit "Edit" button). */
function member_url(int $id): string
{
    return url('member_view', ['id' => $id]);
}

/** Retention period expired for this (former) member? */
function member_retention_due(array $m): bool
{
    return retention_years() > 0 && $m['status'] === 'former' && $m['left_at'] && !$m['anonymised_at']
        && $m['left_at'] <= date('Y-m-d', strtotime('-' . retention_years() . ' years'));
}

/** Next free numeric member number (highest numeric number + 1). */
function next_member_no(): string
{
    $max = db()->query("SELECT MAX(CAST(member_no AS INTEGER)) FROM members WHERE member_no GLOB '[0-9]*'")->fetchColumn();
    return (string)((int)$max + 1);
}

/** Read and validate member data from the POSTed form. Returns [data, errors]. */
function member_from_post(?int $id = null): array
{
    $input = [];
    foreach (array_keys(member_field_definitions()) as $key) {
        $input[$key] = post($key);
    }
    // IBAN: the form never shows the stored value – empty input keeps it, the checkbox removes it
    if ($input['iban'] === '' && $id && post('iban_remove') !== '1') {
        $input['iban'] = (string)(find_member($id)['iban'] ?? '');
    }
    return validate_member($input, $id);
}

/**
 * Validate member data (used by the form and the CSV import). Returns [data, errors].
 * $checkMemberNo: check that the member number is not used by another member (the import handles this itself).
 */
function validate_member(array $input, ?int $id = null, bool $checkMemberNo = true): array
{
    $data = [];
    $errors = [];
    foreach (member_fields() as $key => $f) {
        $value = trim((string)($input[$key] ?? ''));
        $data[$key] = $value;
        $max = $f['type'] === 'textarea' ? 5000 : 255;

        if ($value === '') {
            if (!empty($f['required'])) {
                $errors[$key] = t('{field} is required.', ['field' => $f['label']]);
            }
            continue;
        }
        if (mb_strlen($value) > $max) {
            $errors[$key] = t('{field} must not exceed {max} characters.', ['field' => $f['label'], 'max' => $max]);
        } elseif ($f['type'] === 'email' && !valid_email($value)) {
            $errors[$key] = t('Please enter a valid e-mail address.');
        } elseif ($f['type'] === 'date' && !valid_date($value)) {
            $errors[$key] = t('Please enter a valid date.');
        } elseif ($f['type'] === 'select' && !isset($f['options'][$value])) {
            $errors[$key] = t('Invalid selection.');
        } elseif ($f['type'] === 'iban' && is_encrypted($value)) {
            // Encrypted values pass unchanged only if they are the one already stored for this member
            // (an empty IBAN field keeps it) – never an "enc1:…" string typed into the form
            $st = db()->prepare('SELECT iban FROM members WHERE id = ?');
            $st->execute([$id ?? 0]);
            if ($value !== (string)$st->fetchColumn()) {
                $errors[$key] = t('Please enter a valid IBAN.');
            }
        } elseif ($f['type'] === 'iban') {
            $data[$key] = iban_normalize($value);
            if (!iban_valid($value)) {
                $errors[$key] = t('Please enter a valid IBAN.');
            } elseif (!crypto_available()) {
                $errors[$key] = t('The IBAN cannot be stored because encryption is not available (see error log).');
            }
        }
    }

    // Exit date reached → the member is "former"
    if ($data['left_at'] !== '' && !isset($errors['left_at']) && $data['left_at'] <= date('Y-m-d')) {
        $data['status'] = 'former';
    }

    if (!$checkMemberNo) {
        return [$data, $errors];
    }
    if ($data['member_no'] === '') {
        $data['member_no'] = next_member_no();
    } elseif (!isset($errors['member_no'])) {
        $st = db()->prepare('SELECT 1 FROM members WHERE member_no = ? AND id != ?');
        $st->execute([$data['member_no'], $id ?? 0]);
        if ($st->fetchColumn()) {
            $errors['member_no'] = t('This member number is already taken.');
        }
    }
    return [$data, $errors];
}

function save_member(array $data, ?int $id = null): int
{
    $cols = array_keys(member_fields());
    $values = array_map(function ($c) use ($data) {
        $v = $data[$c] ?? '';
        if ($v === '') {
            return null;
        }
        // Sensitive fields are encrypted before they reach the database
        return member_field_definitions()[$c]['type'] === 'iban' && !is_encrypted($v) ? encrypt_value($v) : $v;
    }, $cols);

    if ($id) {
        $set = implode(', ', array_map(fn($c) => "$c = ?", $cols));
        db()->prepare("UPDATE members SET $set, updated_at = ? WHERE id = ?")
            ->execute([...$values, now(), $id]);
        return $id;
    }
    $placeholders = implode(', ', array_fill(0, count($cols) + 2, '?'));
    db()->prepare('INSERT INTO members (' . implode(', ', $cols) . ", created_at, updated_at) VALUES ($placeholders)")
        ->execute([...$values, now(), now()]);
    return (int)db()->lastInsertId();
}

/** Build the WHERE clause for the member search/filter. Returns [sql, params]. Members in the recycle bin are never included. */
function member_filter_sql(string $q, string $status, string $privacy = '', bool $retentionDue = false): array
{
    $where = ['deleted_at IS NULL'];
    $args = [];
    if ($retentionDue) {
        [$sql, $params] = retention_due_sql();
        $where[] = $sql;
        $args += $params;
    }
    if ($q !== '') {
        $where[] = "(first_name LIKE :q OR last_name LIKE :q OR (first_name || ' ' || last_name) LIKE :q
                     OR email LIKE :q OR member_no LIKE :q OR city LIKE :q OR phone LIKE :q)";
        $args[':q'] = '%' . $q . '%';
    }
    if ($status !== '' && isset(member_statuses()[$status])) {
        $where[] = 'status = :status';
        $args[':status'] = $status;
    }
    if ($privacy === 'accepted') {
        $where[] = 'privacy_accepted_at IS NOT NULL';
    } elseif ($privacy === 'missing') {
        $where[] = 'privacy_accepted_at IS NULL';
    }
    return ['WHERE ' . implode(' AND ', $where), $args];
}

// ------------------------------------------------------------------------------------------- duplicates

/** Other active members with the same e-mail address or the same first + last name. */
function find_duplicates(array $data, ?int $excludeId = null): array
{
    $st = db()->prepare("SELECT * FROM members
        WHERE deleted_at IS NULL AND anonymised_at IS NULL AND id != :id
          AND ((:email != '' AND lower(email) = lower(:email))
               OR (lower(first_name) = lower(:first) AND lower(last_name) = lower(:last)))
        LIMIT 5");
    $st->execute([':id' => $excludeId ?? 0, ':email' => $data['email'] ?? '', ':first' => $data['first_name'] ?? '', ':last' => $data['last_name'] ?? '']);
    return $st->fetchAll();
}

// ------------------------------------------------------------------------------------------- lifecycle

const TRASH_DAYS = 30; // members stay in the recycle bin this long before they are deleted permanently

/** Move a member to the recycle bin. */
function trash_member(array $m): void
{
    db()->prepare('UPDATE members SET deleted_at = ? WHERE id = ?')->execute([now(), $m['id']]);
    audit('member.deleted', 'member', (int)$m['id'], member_name($m));
}

function restore_member(array $m): void
{
    db()->prepare('UPDATE members SET deleted_at = NULL WHERE id = ?')->execute([$m['id']]);
    audit('member.restored', 'member', (int)$m['id'], member_name($m));
}

/** Delete permanently and remove personal data from the change log. */
function purge_member(array $m, ?array $by = null): void
{
    db()->prepare('DELETE FROM members WHERE id = ?')->execute([$m['id']]);
    audit_scrub_member((int)$m['id']);
    audit('member.purged', 'member', (int)$m['id'], null, [], $by);
}

/**
 * Anonymise: erase all personal data, keep member number, status and dates for statistics.
 * Anonymised members can no longer be edited.
 */
function anonymise_member(array $m): void
{
    db()->prepare("UPDATE members SET first_name = '', last_name = '', email = NULL, phone = NULL, street = NULL,
                   zip = NULL, city = NULL, notes = NULL, iban = NULL, privacy_accepted_at = NULL, status = 'former',
                   anonymised_at = ?, updated_at = ? WHERE id = ?")
        ->execute([now(), now(), $m['id']]);
    audit_scrub_member((int)$m['id']);
    audit('member.anonymised', 'member', (int)$m['id'], null);
}

// ------------------------------------------------------------------------------------------- retention (GDPR)

/** Selectable retention periods (years → English label). */
const RETENTION_OPTIONS = [0 => 'Off', 1 => '1 year', 2 => '2 years', 3 => '3 years', 5 => '5 years', 10 => '10 years'];

/** Years after the exit date until a former member's data should be anonymised (0 = off). */
function retention_years(): int
{
    return max(0, (int)setting('retention_years', '2'));
}

/** SQL condition for former members whose retention period has expired. */
function retention_due_sql(): array
{
    $years = retention_years();
    if ($years === 0) {
        return ['0', []];
    }
    $cutoff = date('Y-m-d', strtotime("-$years years"));
    return ["status = 'former' AND anonymised_at IS NULL AND left_at IS NOT NULL AND left_at <= :cutoff", [':cutoff' => $cutoff]];
}

function retention_due_count(): int
{
    [$sql, $args] = retention_due_sql();
    $st = db()->prepare("SELECT COUNT(*) FROM members WHERE deleted_at IS NULL AND $sql");
    $st->execute($args);
    return (int)$st->fetchColumn();
}
