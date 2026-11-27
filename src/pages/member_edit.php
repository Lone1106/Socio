<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

$id = (int)query('id');
$member = $id ? find_member($id) : null;
if ($id && !$member) {
    flash('error', t('Member not found.'));
    redirect('members');
}
if ($member && $member['anonymised_at']) {
    redirect('member_view', ['id' => $id]); // anonymised members can't be edited
}

$fields = member_fields();
$data = $member ?? array_fill_keys(array_keys($fields), '');
if (!$member) {
    $data['member_no'] = next_member_no();
    $data['status'] = 'active';
    $data['joined_at'] = date('Y-m-d');
}
$errors = [];
$duplicates = [];

if (is_post()) {
    $action = post('action');

    // Lifecycle actions from the action bar
    if ($member && $action === 'delete') {
        trash_member($member);
        flash('success', t('"{name}" was moved to the recycle bin.', ['name' => member_name($member)]));
        redirect('members');
    }
    if ($member && $action === 'anonymise' && $member['status'] === 'former') {
        anonymise_member($member);
        flash('success', t('Member no. {no} has been anonymised.', ['no' => $member['member_no']]));
        redirect('members');
    }

    [$data, $errors] = member_from_post($member ? $id : null);

    // Possible duplicate → ask before saving (unless the user already confirmed)
    if (!$errors && post('confirm_duplicate') !== '1') {
        $duplicates = find_duplicates($data, $member ? $id : null);
    }

    if (!$errors && !$duplicates) {
        try {
            $savedId = save_member($data, $member ? $id : null);
            $label = $data['first_name'] . ' ' . $data['last_name'];
            // IBAN is logged as added/changed/removed only – never with its value
            $plainFields = array_keys(array_filter($fields, fn($f) => empty($f['sensitive'])));
            $ibanChange = audit_iban_change($member['iban'] ?? null, $data['iban']);
            if ($member) {
                $diff = audit_diff($member, $data, $plainFields) + ($ibanChange ? ['iban' => $ibanChange] : []);
                if ($diff) {
                    audit('member.updated', 'member', $savedId, $label, $diff);
                }
            } else {
                audit('member.created', 'member', $savedId, $label, $ibanChange ? ['iban' => $ibanChange] : []);
            }
            flash('success', t('Member "{name}" saved.', ['name' => $label]));
            if (post('next') === 'new') {
                redirect('member_edit');
            }
            redirect('member_view', ['id' => $savedId]);
        } catch (PDOException $ex) {
            // Unique index on member_no (e.g. two admins saving at the same time)
            if (!str_contains($ex->getMessage(), 'UNIQUE')) {
                throw $ex;
            }
            $errors['member_no'] = t('This member number is already taken.');
        }
    }
}

layout_header($member ? t('Edit: {name}', ['name' => member_name($member)]) : t('New member'), 'members');
?>

<form method="post" class="card card-form">
    <?= csrf_field() ?>
    <?php if ($errors): ?><div class="alert alert-error" role="alert"><?= e(t('Please correct the highlighted fields.')) ?></div><?php endif; ?>

    <?php if ($duplicates): ?>
        <div class="alert alert-warning" role="alert">
            <strong><?= e(t('Possible duplicate:')) ?></strong>
            <?= e(t('A member with the same name or e-mail address already exists.')) ?>
            <ul>
                <?php foreach ($duplicates as $d): ?>
                    <li><a href="<?= e(member_url((int)$d['id'])) ?>" target="_blank" rel="noopener"><?= e(member_name($d)) ?><span class="visually-hidden"> (<?= e(t('opens in a new tab')) ?>)</span></a>
                        <span>– <?= e(t('Member no.')) ?> <?= e($d['member_no']) ?><?= $d['email'] ? ' · ' . e($d['email']) : '' ?></span></li>
                <?php endforeach; ?>
            </ul>
            <input type="hidden" name="confirm_duplicate" value="1">
            <?php if (post('next') === 'new'): ?><input type="hidden" name="next" value="new"><?php endif; ?>
            <button type="submit" class="btn btn-sm"><?= e(t('Save anyway')) ?></button>
        </div>
    <?php endif; ?>

    <?php foreach (member_sections() as [$title, $description, $keys]): ?>
        <?php form_section_start($title, $description); ?>
        <?php foreach ($keys as $key): ?>
            <?php if ($fields[$key]['type'] === 'iban'): ?>
                <?php iban_field($fields[$key], $member, $errors[$key] ?? null,
                    is_post() && !is_encrypted($data['iban'] ?? '') ? iban_format((string)($data['iban'] ?? '')) : ''); ?>
            <?php else: ?>
                <?php form_field($key, $fields[$key], (string)($data[$key] ?? ''), $errors[$key] ?? null); ?>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php form_section_end(); ?>
    <?php endforeach; ?>

    <div class="form-actions bar">
        <button type="submit" class="btn btn-primary"><?= e(t('Save')) ?></button>
        <?php if (!$member): ?>
            <button type="submit" name="next" value="new" class="btn"><?= e(t('Save & add another')) ?></button>
        <?php endif; ?>
        <a href="<?= e($member ? member_url($id) : url('members')) ?>" class="btn btn-ghost"><?= e(t('Cancel')) ?></a>
        <?php if ($member): ?>
            <span class="form-meta push-right"><?= e(t('Created {created} · Updated {updated}', [
                'created' => format_datetime($member['created_at']), 'updated' => format_datetime($member['updated_at'])])) ?></span>
            <?php if ($member['status'] === 'former'): ?>
                <button type="submit" form="anonymise-member" class="btn"><?= e(t('Anonymise')) ?></button>
            <?php endif; ?>
            <button type="submit" form="delete-member" class="btn btn-danger"><?= e(t('Delete')) ?><span class="visually-hidden">: <?= e(member_name($member)) ?></span></button>
        <?php endif; ?>
    </div>
</form>

<?php if ($member): ?>
    <form method="post" id="delete-member" hidden
          data-confirm="<?= e(t('Move {name} to the recycle bin? It can be restored within {days} days.', ['name' => member_name($member), 'days' => TRASH_DAYS])) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
    </form>
    <form method="post" id="anonymise-member" hidden
          data-confirm="<?= e(t('Anonymise {name}? All personal data will be erased permanently. Member number, status and dates are kept for statistics.', ['name' => member_name($member)])) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="anonymise">
    </form>

<?php endif; ?>
<?php layout_footer();
