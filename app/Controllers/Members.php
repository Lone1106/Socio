<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Csv;
use App\Libraries\Iban;
use App\Models\AuditModel;
use App\Models\MemberModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use RuntimeException;

/**
 * Members: list with search and filters, detail view, form, CSV export and import.
 * Read-only staff may open the list and the detail view; everything else is for administrators (Auth::pageAllowed()).
 */
class Members extends BaseController
{
    private const PER_PAGE = 25;

    public function index()
    {
        $members   = model(MemberModel::class);
        $admin     = $this->auth->isAdmin();
        $q         = mb_substr(query('q'), 0, 100);
        $status    = query('status');
        $privacy   = in_array(query('privacy'), ['accepted', 'missing'], true) ? query('privacy') : '';
        $retention = query('retention') === 'due' && $admin ? 'due' : '';

        // Bulk action: anonymise all former members whose retention period has expired
        if ($this->isPost() && post('action') === 'anonymise_due' && $admin) {
            $due = $members->retentionDueConditions()->findAll();
            foreach ($due as $m) {
                $members->anonymise($m);
            }
            flash('success', t('{count} former members have been anonymised.', ['count' => count($due)]));

            return $this->redirectTo('members');
        }

        $sortable = [
            'member_no'           => t('Member no.'),
            'last_name'           => t('Name'),
            'email'               => t('E-mail'),
            'city'                => t('City'),
            'joined_at'           => t('Member since'),
            'privacy_accepted_at' => t('Privacy policy'),
            'status'              => t('Status'),
        ];
        $sort = array_key_exists(query('sort'), $sortable) ? query('sort') : 'last_name';
        $dir  = query('dir') === 'desc' ? 'desc' : 'asc';

        // $sort and $dir are whitelisted above.
        // Text alphabetically (umlauts with their base letter), dates and status keys as stored
        $sortExpr = match ($sort) {
            'member_no'                  => "CAST(member_no AS INTEGER) {$dir}, member_no",
            'last_name', 'email', 'city' => "{$sort} COLLATE ALPHA",
            default                      => $sort,
        };
        $order        = "{$sortExpr} {$dir}" . ($sort !== 'last_name' ? ', last_name COLLATE ALPHA' : '') . ', first_name COLLATE ALPHA';
        $filterParams = array_filter(['q' => $q, 'status' => $status, 'privacy' => $privacy, 'retention' => $retention]);

        return view('pages/members', [
            'title'          => t('Members'),
            'active'         => 'members',
            'admin'          => $admin,
            'q'              => $q,
            'status'         => $status,
            'privacy'        => $privacy,
            'retention'      => $retention,
            'sortable'       => $sortable,
            'sort'           => $sort,
            'dir'            => $dir,
            'members'        => $members->filter($q, $status, $privacy, $retention === 'due')->orderBy($order, '', false)->paginate(self::PER_PAGE),
            'total'          => $members->pager->getTotal(),
            'pagination'     => $members->pager->links('default', 'socio'),
            'filterParams'   => $filterParams,
            'baseParams'     => $filterParams + ['sort' => $sort, 'dir' => $dir],
            'retentionYears' => MemberModel::retentionYears(),
        ]);
    }

    /** Member details (read-only). Clicking a member anywhere opens this page; editing only via the "Edit" button. */
    public function view(string $id)
    {
        $member = model(MemberModel::class)->findMember((int) $id);
        if (! $member) {
            flash('error', t('Member not found.'));

            return $this->redirectTo('members');
        }
        $id    = (int) $member['id'];
        $admin = $this->auth->isAdmin();

        // Reveal the full IBAN (administrators only – read-only users can't send forms here). Logged.
        $revealedIban = null;
        if ($this->isPost() && post('action') === 'reveal_iban' && $member['iban']) {
            $revealedIban = Iban::decrypt($member['iban']);
            audit('member.iban_viewed', 'member', $id, member_name($member));
        }

        return view('pages/member_view', [
            'title'        => member_name($member),
            'active'       => 'members',
            'member'       => $member,
            'id'           => $id,
            'admin'        => $admin,
            'fields'       => MemberModel::fields(),
            'revealedIban' => $revealedIban,
            'editable'     => $admin && ! $member['anonymised_at'],
            'history'      => $admin ? model(AuditModel::class)->entries(10, 0, 'member', $id) : [],
        ]);
    }

    public function edit(?string $id = null)
    {
        $members = model(MemberModel::class);
        $id      = (int) $id;
        $member  = $id ? $members->findMember($id) : null;
        if ($id && ! $member) {
            flash('error', t('Member not found.'));

            return $this->redirectTo('members');
        }
        if ($member && $member['anonymised_at']) {
            return $this->redirectTo('member_view', ['id' => $id]); // anonymised members can't be edited
        }

        $fields = MemberModel::fields();
        $data   = $member ?? array_fill_keys(array_keys($fields), '');
        if (! $member) {
            $data['member_no'] = $members->nextMemberNo();
            $data['status']    = 'active';
            $data['joined_at'] = date('Y-m-d');
        }
        $errors     = [];
        $duplicates = [];

        if ($this->isPost()) {
            $action = post('action');

            // Lifecycle actions from the action bar
            if ($member && $action === 'delete') {
                $members->trash($member);
                flash('success', t('"{name}" was moved to the recycle bin.', ['name' => member_name($member)]));

                return $this->redirectTo('members');
            }
            if ($member && $action === 'anonymise' && $member['status'] === 'former') {
                $members->anonymise($member);
                flash('success', t('Member no. {no} has been anonymised.', ['no' => $member['member_no']]));

                return $this->redirectTo('members');
            }

            [$data, $errors] = $members->validateMember($this->memberInput($member), $member ? $id : null);
            // Possible duplicate → ask before saving (unless the user already confirmed)
            if (! $errors && post('confirm_duplicate') !== '1') {
                $duplicates = $members->duplicates($data, $member ? $id : null);
            }

            if (! $errors && ! $duplicates) {
                try {
                    $savedId = $members->saveMember($data, $member ? $id : null);
                    $label = $data['first_name'] . ' ' . $data['last_name'];
                    // IBAN is logged as added/changed/removed only – never with its value
                    $plainFields = array_keys(array_filter($fields, static fn ($f) => empty($f['sensitive'])));
                    $ibanChange  = AuditModel::ibanChange($member['iban'] ?? null, $data['iban']);
                    if ($member) {
                        $diff = AuditModel::diff($member, $data, $plainFields) + ($ibanChange ? ['iban' => $ibanChange] : []);
                        if ($diff) {
                            audit('member.updated', 'member', $savedId, $label, $diff);
                        }
                    } else {
                        audit('member.created', 'member', $savedId, $label, $ibanChange ? ['iban' => $ibanChange] : []);
                    }
                    flash('success', t('Member "{name}" saved.', ['name' => $label]));

                    return post('next') === 'new' ? $this->redirectTo('member_edit') : $this->redirectTo('member_view', ['id' => $savedId]);
                } catch (DatabaseException $ex) {
                    // Unique index on member_no (e.g. two admins saving at the same time)
                    if (! str_contains($ex->getMessage(), 'UNIQUE')) {
                        throw $ex;
                    }
                    $errors['member_no'] = t('This member number is already taken.');
                }
            }
        }

        return view('pages/member_edit', [
            'title'      => $member ? t('Edit: {name}', ['name' => member_name($member)]) : t('New member'),
            'active'     => 'members',
            'member'     => $member,
            'id'         => $id,
            'fields'     => $fields,
            'data'       => $data,
            'errors'     => $errors,
            'duplicates' => $duplicates,
            'posted'     => $this->isPost(),
            'next'       => post('next'),
        ]);
    }

    /** The member form's input. The form never shows the stored IBAN: empty input keeps it, the checkbox removes it. */
    private function memberInput(?array $member): array
    {
        $input = [];
        foreach (array_keys(MemberModel::FIELDS) as $key) {
            $input[$key] = post($key);
        }
        if ($input['iban'] === '' && $member && post('iban_remove') !== '1') {
            $input['iban'] = (string) ($member['iban'] ?? '');
        }

        return $input;
    }

    /** CSV export of the (filtered) member list – or, with ?template=1, an empty file with the column names only. */
    public function export()
    {
        $template = query('template') === '1';
        // Sensitive fields (IBAN) are never exported
        $fields = array_filter(MemberModel::fields(), static fn ($f) => empty($f['sensitive']));
        $rows   = [];
        if (! $template) {
            $members = model(MemberModel::class);
            $privacy = in_array(query('privacy'), ['accepted', 'missing'], true) ? query('privacy') : '';
            $list    = $members->filter(mb_substr(query('q'), 0, 100), query('status'), $privacy)
                ->orderBy('CAST(member_no AS INTEGER), member_no, last_name COLLATE ALPHA, first_name COLLATE ALPHA', '', false)->findAll();
            foreach ($list as $m) {
                $row = [];
                foreach ($fields as $key => $f) {
                    $v     = (string) ($m[$key] ?? '');
                    $row[] = match (true) {
                        $key === 'status'     => status_label($v),
                        $f['type'] === 'date' => format_date($v),
                        default               => $v,
                    };
                }
                $rows[] = $row;
            }
            audit('members.exported', null, null, null, ['count' => count($rows)]);
        }
        $filename = $template
            ? club_file_name() . '-' . t('import-template') . '.csv'
            : club_file_name() . '-' . t('members') . '-' . date('Y-m-d') . '.csv';

        return $this->response->download($filename, Csv::build(array_column($fields, 'label'), $rows))
            ->setContentType('text/csv');
    }

    /**
     * CSV import in two steps:
     *   1. Upload: the file is read and validated, nothing is saved yet. The result ("plan") is kept in the session.
     *   2. Preview → "Import now": the plan is written to the database in one transaction.
     * Logic: App\Libraries\Csv
     */
    public function import()
    {
        $session = session();
        $plan    = $session->get('import');
        if ($plan && time() - (int) $plan['created_at'] > Csv::IMPORT_TTL) {
            $session->remove('import');
            $plan = null;
        }
        $error = null;
        $mode  = post('mode') === 'update' ? 'update' : 'skip';

        if ($this->isPost()) {
            $action = post('action');

            if ($action === 'cancel') {
                $session->remove('import');

                return $this->redirectTo('members_import');
            }
            if ($action === 'confirm' && $plan) {
                [$created, $updated, $skipped] = Csv::applyImport($plan);
                $session->remove('import');
                flash('success', t('Import finished: {created} added, {updated} updated, {skipped} skipped.',
                    ['created' => $created, 'updated' => $updated, 'skipped' => $skipped]));

                return $this->redirectTo('members');
            }
            if ($action === 'upload') {
                $file   = $this->request->getFile('csv');
                $failed = $file !== null && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                    ? t('The file must be smaller than 2 MB.') : t('Upload failed. Please try again.');
                $errors = $this->uploadErrors(['csv' => [
                    'rules'  => 'uploaded[csv]|max_size[csv,' . intdiv(Csv::IMPORT_MAX_BYTES, 1024) . ']|ext_in[csv,csv,txt]',
                    'errors' => [
                        'uploaded' => $file === null || $file->getError() === UPLOAD_ERR_NO_FILE ? t('Please choose a CSV file.') : $failed,
                        'max_size' => t('The file must be smaller than 2 MB.'),
                        'ext_in'   => t('Please choose a CSV file.'),
                    ],
                ]]);

                if ($errors) {
                    $error = $errors['csv'];
                } else {
                    try {
                        [$header, $rows]  = Csv::read($file->getTempName());
                        $plan             = Csv::prepareImport($header, $rows, $mode);
                        $plan['filename'] = basename($file->getClientName());
                        $session->set('import', $plan);

                        return $this->redirectTo('members_import');
                    } catch (RuntimeException $ex) {
                        $error = $ex->getMessage(); // file content: empty, too many rows, required columns missing …
                    }
                }
            }
        }

        return view('pages/members_import', [
            'title'  => t('Import members'),
            'active' => 'members',
            'plan'   => $plan,
            'error'  => $error,
            'mode'   => $mode,
            'labels' => array_map(static fn ($f) => $f['label'], MemberModel::fields()),
        ]);
    }
}
