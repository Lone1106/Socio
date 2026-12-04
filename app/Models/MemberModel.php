<?php

declare(strict_types=1);

namespace App\Models;

use App\Libraries\Iban;
use CodeIgniter\Model;

/**
 * Members: personal data, membership, recycle bin (CodeIgniter's soft deletes on deleted_at), anonymisation and
 * retention (GDPR).
 *
 * The form, validation, CSV export and CSV import are all generated from FIELDS. To add a field: add a migration
 * (ALTER TABLE members ADD COLUMN …), an entry in FIELDS and the German label in app/Language/de/App.php.
 */
class MemberModel extends Model
{
    protected $table          = 'members';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;
    protected $allowedFields  = ['member_no', 'status', 'first_name', 'last_name', 'email', 'phone', 'joined_at', 'left_at',
        'privacy_accepted_at', 'street', 'zip', 'city', 'notes', 'iban', 'anonymised_at', 'deleted_at'];

    /** Member field definitions (labels in English = translation keys). */
    public const FIELDS = [
        'member_no'           => ['label' => 'Member no.', 'type' => 'text', 'span' => 6, 'help' => 'Assigned automatically.'],
        'status'              => ['label' => 'Status', 'type' => 'select', 'required' => true, 'span' => 6],
        'first_name'          => ['label' => 'First name', 'type' => 'text', 'required' => true, 'span' => 6],
        'last_name'           => ['label' => 'Last name', 'type' => 'text', 'required' => true, 'span' => 6],
        'email'               => ['label' => 'E-mail', 'type' => 'email', 'required' => true, 'span' => 7],
        'phone'               => ['label' => 'Phone', 'type' => 'tel', 'span' => 5],
        'joined_at'           => ['label' => 'Member since', 'type' => 'date', 'span' => 6],
        'left_at'             => ['label' => 'Exit date', 'type' => 'date', 'span' => 6, 'help' => 'From this date on, the status is set to "Former".'],
        'privacy_accepted_at' => ['label' => 'Privacy policy accepted on', 'type' => 'date', 'today_button' => true, 'span' => 6],
        'street'              => ['label' => 'Street', 'type' => 'text', 'span' => 12],
        'zip'                 => ['label' => 'ZIP code', 'type' => 'text', 'span' => 4],
        'city'                => ['label' => 'City', 'type' => 'text', 'span' => 8],
        // Internal: never shown to read-only users
        'notes' => ['label' => 'Notes', 'type' => 'textarea', 'span' => 12, 'hide_label' => true, 'admin_only' => true],
        // Sensitive: stored encrypted (App\Libraries\Iban), shown masked, never exported/imported or written to the change log
        'iban' => ['label' => 'IBAN', 'type' => 'iban', 'span' => 12, 'sensitive' => true],
    ];

    /** Status keys with their English labels (translation keys). */
    public const STATUSES = ['active' => 'Active', 'passive' => 'Passive', 'honorary' => 'Honorary', 'former' => 'Former'];

    /** Members stay in the recycle bin this long before they are deleted permanently. */
    public const TRASH_DAYS = 30;

    /** Selectable retention periods (years → English label). */
    public const RETENTION_OPTIONS = [0 => 'Off', 1 => '1 year', 2 => '2 years', 3 => '3 years', 5 => '5 years', 10 => '10 years'];

    /** Field definitions with labels/help translated into the current language. */
    public static function fields(): array
    {
        $fields = self::FIELDS;
        foreach ($fields as $key => &$f) {
            $f['label'] = t($f['label']);
            if (isset($f['help'])) {
                $f['help'] = t($f['help']);
            }
            if ($key === 'status') {
                $f['options'] = self::statuses();
            }
        }

        return $fields;
    }

    /** Grouping of the member form (the field order in FIELDS is used for the CSV export). */
    public static function sections(): array
    {
        return [
            [t('Personal data'), '', ['first_name', 'last_name']],
            [t('Contact & address'), '', ['email', 'phone', 'street', 'zip', 'city']],
            [t('Membership'), '', ['member_no', 'status', 'joined_at', 'left_at', 'privacy_accepted_at']],
            [t('Bank details'), t('Optional. Stored encrypted and shown masked.'), ['iban']],
            [t('Notes'), t('Internal notes, only visible to administrators.'), ['notes']],
        ];
    }

    public static function statuses(): array
    {
        return array_map('t', self::STATUSES);
    }

    public static function statusLabel(string $status): string
    {
        return self::statuses()[$status] ?? $status;
    }

    /** Display name ("Anna Müller"), or a placeholder for anonymised members. */
    public static function displayName(array $m): string
    {
        return $m['anonymised_at'] ? t('Anonymised member') : trim($m['first_name'] . ' ' . $m['last_name']);
    }

    // ------------------------------------------------------------------------------------------- finding

    /** An active member (not in the recycle bin). */
    public function findMember(int $id): ?array
    {
        return $this->find($id);
    }

    /** A member in the recycle bin. */
    public function findTrashed(int $id): ?array
    {
        return $this->onlyDeleted()->find($id);
    }

    /** The stored (encrypted) IBAN of a member, also in the recycle bin. */
    public function storedIban(int $id): string
    {
        return (string) ($this->withDeleted()->select('iban')->find($id)['iban'] ?? '');
    }

    /** Next free numeric member number (highest numeric number + 1, members in the recycle bin included). */
    public function nextMemberNo(): string
    {
        // The plain builder: Model::first() would group a soft-delete model by id, which breaks MAX()
        $row = $this->builder()->select('MAX(CAST(member_no AS INTEGER)) AS max_no', false)
            ->where("member_no GLOB '[0-9]*'", null, false)->get()->getRowArray();

        return (string) ((int) ($row['max_no'] ?? 0) + 1);
    }

    /** All members with a member number (CSV import matches by it), also those in the recycle bin. */
    public function withMemberNo(): array
    {
        return $this->withDeleted()->where('member_no IS NOT NULL')->findAll();
    }

    /** Is this member number used by any member (also in the recycle bin)? */
    public function memberNoTaken(string $memberNo): bool
    {
        return $this->withDeleted()->where('member_no', $memberNo)->countAllResults() > 0;
    }

    public function trashed(): array
    {
        return $this->onlyDeleted()->orderBy('deleted_at', 'DESC')->findAll();
    }

    // ------------------------------------------------------------------------------------------- dashboard

    /** Number of members per status (members in the recycle bin are not counted). */
    public function countsByStatus(): array
    {
        $rows = $this->select('status, COUNT(*) AS n')->groupBy('status')->findAll();

        return array_map('intval', array_column($rows, 'n', 'status'));
    }

    /** Members who joined on or after $date. */
    public function joinedSince(string $date): int
    {
        return $this->where('joined_at >=', $date)->countAllResults();
    }

    /** The members added last (not anonymised). */
    public function recentlyAdded(int $limit): array
    {
        return $this->where('anonymised_at', null)->orderBy('id', 'DESC')->findAll($limit);
    }

    /** Not former members without a privacy policy consent date. */
    public function missingPrivacyCount(): int
    {
        return $this->where('privacy_accepted_at', null)->where('status !=', 'former')->countAllResults();
    }

    /** The first of them, alphabetically. */
    public function missingPrivacy(int $limit): array
    {
        return $this->where('privacy_accepted_at', null)->where('status !=', 'former')
            ->orderBy('last_name COLLATE ALPHA, first_name COLLATE ALPHA', '', false)->findAll($limit);
    }

    // ------------------------------------------------------------------------------------------- list, search, filter

    /**
     * Apply the member search/filter to the next query of this model (members in the recycle bin are never included):
     * $members->filter($q, $status)->countAllResults(false), then ->orderBy(…)->findAll().
     */
    public function filter(string $q, string $status, string $privacy = '', bool $retentionDue = false): static
    {
        if ($retentionDue) {
            $this->retentionDueConditions();
        }
        if ($q !== '') {
            $search = mb_strtolower($q);
            $this->groupStart();
            foreach (['first_name', 'last_name', "first_name || ' ' || last_name", 'email', 'member_no', 'city', 'phone'] as $i => $column) {
                $i === 0 ? $this->like("fold({$column})", $search) : $this->orLike("fold({$column})", $search);
            }
            $this->groupEnd();
        }
        if ($status !== '' && isset(self::STATUSES[$status])) {
            $this->where('status', $status);
        }
        if ($privacy === 'accepted') {
            $this->where('privacy_accepted_at IS NOT NULL');
        } elseif ($privacy === 'missing') {
            $this->where('privacy_accepted_at', null);
        }

        return $this;
    }

    /** Other active members with the same e-mail address or the same first + last name. */
    public function duplicates(array $data, ?int $excludeId = null): array
    {
        $this->where('anonymised_at', null)->where('id !=', $excludeId ?? 0)->groupStart();
        if (($data['email'] ?? '') !== '') {
            $this->where('fold(email)', mb_strtolower($data['email']))->orGroupStart();
        } else {
            $this->groupStart();
        }

        return $this->where('fold(first_name)', mb_strtolower($data['first_name'] ?? ''))
            ->where('fold(last_name)', mb_strtolower($data['last_name'] ?? ''))
            ->groupEnd()->groupEnd()->findAll(5);
    }

    // ------------------------------------------------------------------------------------------- validating and saving

    /**
     * Validate member data with CodeIgniter's Validation (used by the form and the CSV import). Returns [data, errors].
     * $checkMemberNo: check that the member number is not used by another member (the import handles this itself).
     */
    public function validateMember(array $input, ?int $id = null, bool $checkMemberNo = true): array
    {
        $data = [];
        foreach (array_keys(self::FIELDS) as $key) {
            $data[$key] = trim((string) ($input[$key] ?? ''));
        }
        // The stored (encrypted) IBAN passes unchanged – an empty IBAN field keeps it
        $keepIban = $data['iban'] !== '' && Iban::isEncrypted($data['iban']) && $data['iban'] === $this->storedIban($id ?? 0);

        $rules    = [];
        $messages = [];
        foreach (self::fields() as $key => $f) {
            $max         = $f['type'] === 'textarea' ? 5000 : 255;
            $rules[$key] = [(empty($f['required']) ? 'permit_empty' : 'required'), "max_length[{$max}]"];
            $messages[$key] = [
                'required'   => t('{field} is required.', ['field' => $f['label']]),
                'max_length' => t('{field} must not exceed {max} characters.', ['field' => $f['label'], 'max' => $max]),
            ];
            [$rule, $message] = match ($f['type']) {
                'email'  => ['valid_email', t('Please enter a valid e-mail address.')],
                'date'   => ['valid_date[Y-m-d]', t('Please enter a valid date.')],
                'select' => ['in_list[' . implode(',', array_keys($f['options'])) . ']', t('Invalid selection.')],
                'iban'   => [$keepIban ? null : 'valid_iban', t('Please enter a valid IBAN.')],
                default  => [null, null],
            };
            if ($rule !== null) {
                $rules[$key][]                                = $rule;
                $messages[$key][strtok($rule, '[')]           = $message;
            }
        }
        if ($checkMemberNo) {
            $rules['id']                         = 'is_natural'; // CodeIgniter validates placeholder values too
            $rules['member_no'][]                = 'is_unique[members.member_no,id,{id}]';
            $messages['member_no']['is_unique']  = t('This member number is already taken.');
        }

        $validation = service('validation', null, false)->setRules($rules, $messages);
        $validation->run($data + ['id' => (string) ($id ?? 0)]);
        $errors = $validation->getErrors();

        if ($data['iban'] !== '' && ! $keepIban && ! isset($errors['iban'])) {
            $data['iban'] = Iban::normalize($data['iban']);
            if (! Iban::encryptionAvailable()) {
                $errors['iban'] = t('The IBAN cannot be stored because encryption is not available (see error log).');
            }
        }
        // Exit date reached → the member is "former"
        if ($data['left_at'] !== '' && ! isset($errors['left_at']) && $data['left_at'] <= date('Y-m-d')) {
            $data['status'] = 'former';
        }
        if ($checkMemberNo && $data['member_no'] === '') {
            $data['member_no'] = $this->nextMemberNo();
        }

        return [$data, $errors];
    }

    /** Insert or update a member. The IBAN is encrypted before it reaches the database. */
    public function saveMember(array $data, ?int $id = null): int
    {
        $row = [];
        foreach (array_keys(self::FIELDS) as $key) {
            $value     = (string) ($data[$key] ?? '');
            $row[$key] = match (true) {
                $value === ''                                       => null,
                $key === 'iban' && ! Iban::isEncrypted($value) => Iban::encrypt($value),
                default                                             => $value,
            };
        }
        if ($id) {
            $this->update($id, $row);

            return $id;
        }

        return (int) $this->insert($row);
    }

    // ------------------------------------------------------------------------------------------- lifecycle

    /** Move a member to the recycle bin. */
    public function trash(array $m): void
    {
        $this->delete($m['id']);
        audit('member.deleted', 'member', (int) $m['id'], self::displayName($m));
    }

    public function restore(array $m): void
    {
        $this->update($m['id'], ['deleted_at' => null]);
        audit('member.restored', 'member', (int) $m['id'], self::displayName($m));
    }

    /** Delete permanently and remove personal data from the change log. */
    public function purge(array $m, ?array $by = null): void
    {
        $this->delete($m['id'], true);
        model(AuditModel::class)->scrubMember((int) $m['id']);
        audit('member.purged', 'member', (int) $m['id'], null, [], $by);
    }

    /**
     * Anonymise: erase all personal data, keep member number, status and dates for statistics.
     * Anonymised members can no longer be edited.
     */
    public function anonymise(array $m): void
    {
        $this->update($m['id'], ['first_name' => '', 'last_name' => '', 'email' => null, 'phone' => null, 'street' => null,
            'zip' => null, 'city' => null, 'notes' => null, 'iban' => null, 'privacy_accepted_at' => null, 'status' => 'former',
            'anonymised_at' => datetime_now()]);
        model(AuditModel::class)->scrubMember((int) $m['id']);
        audit('member.anonymised', 'member', (int) $m['id'], null);
    }

    /** Members whose exit date is reached but who aren't "former" yet (maintenance). */
    public function exitDateReached(): array
    {
        return $this->where('status !=', 'former')->where('left_at IS NOT NULL')->where('left_at <=', date('Y-m-d'))->findAll();
    }

    public function setFormer(int $id): void
    {
        $this->update($id, ['status' => 'former']);
    }

    /** Members in the recycle bin since before $cutoff. */
    public function trashedBefore(string $cutoff): array
    {
        return $this->onlyDeleted()->where('deleted_at <', $cutoff)->findAll();
    }

    // ------------------------------------------------------------------------------------------- retention (GDPR)

    /** Years after the exit date until a former member's data should be anonymised (0 = off). */
    public static function retentionYears(): int
    {
        return max(0, (int) setting('retention_years', '2'));
    }

    /** Retention period expired for this (former) member? */
    public static function retentionDue(array $m): bool
    {
        return self::retentionYears() > 0 && $m['status'] === 'former' && $m['left_at'] && ! $m['anonymised_at']
            && $m['left_at'] <= date('Y-m-d', strtotime('-' . self::retentionYears() . ' years'));
    }

    /** Restrict the next query to former members whose retention period has expired. */
    public function retentionDueConditions(): static
    {
        $years = self::retentionYears();
        if ($years === 0) {
            return $this->where('1 = 0');
        }

        return $this->where('status', 'former')->where('anonymised_at', null)->where('left_at IS NOT NULL')
            ->where('left_at <=', date('Y-m-d', strtotime("-{$years} years")));
    }

    public function retentionDueCount(): int
    {
        return $this->retentionDueConditions()->countAllResults();
    }
}
