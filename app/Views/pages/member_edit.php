<?php
/**
 * New member or edit a member.
 *
 * @var array|null  $member      the member being edited (null = new)
 * @var int         $id
 * @var array       $fields      MemberModel::fields()
 * @var array       $data        form values
 * @var array       $errors
 * @var list<array> $duplicates  members with the same name or e-mail address (asked before saving)
 * @var bool        $posted      the form was sent (show the IBAN as entered)
 * @var string      $next        'new': "Save & add another" was chosen
 */

use App\Libraries\Iban;
use App\Models\MemberModel;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>

<form method="post" class="card card-form">
    <?= csrf_field() ?>
    <?php if ($errors): ?><div class="alert alert-error" role="alert"><?= esc(t('Please correct the highlighted fields.')) ?></div><?php endif; ?>

    <?php if ($duplicates): ?>
        <div class="alert alert-warning" role="alert">
            <strong><?= esc(t('Possible duplicate:')) ?></strong>
            <?= esc(t('A member with the same name or e-mail address already exists.')) ?>
            <ul>
                <?php foreach ($duplicates as $d): ?>
                    <li><a href="<?= esc(member_url((int) $d['id'])) ?>" target="_blank" rel="noopener"><?= esc(member_name($d)) ?><span class="visually-hidden"> (<?= esc(t('opens in a new tab')) ?>)</span></a>
                        <span>– <?= esc(t('Member no.')) ?> <?= esc($d['member_no']) ?><?= $d['email'] ? ' · ' . esc($d['email']) : '' ?></span></li>
                <?php endforeach; ?>
            </ul>
            <input type="hidden" name="confirm_duplicate" value="1">
            <?php if ($next === 'new'): ?><input type="hidden" name="next" value="new"><?php endif; ?>
            <button type="submit" class="btn btn-sm"><?= esc(t('Save anyway')) ?></button>
        </div>
    <?php endif; ?>

    <?php foreach (MemberModel::sections() as [$title, $description, $keys]): ?>
        <?= form_section_start($title, $description) ?>
        <?php foreach ($keys as $key): ?>
            <?php if ($fields[$key]['type'] === 'iban'): ?>
                <?= iban_field($fields[$key], $member, $errors[$key] ?? null,
                    $posted && ! Iban::isEncrypted($data['iban'] ?? '') ? Iban::format((string) ($data['iban'] ?? '')) : '') ?>
            <?php else: ?>
                <?= form_field($key, $fields[$key], (string) ($data[$key] ?? ''), $errors[$key] ?? null) ?>
            <?php endif; ?>
        <?php endforeach; ?>
        <?= form_section_end() ?>
    <?php endforeach; ?>

    <div class="form-actions bar">
        <button type="submit" class="btn btn-primary"><?= esc(t('Save')) ?></button>
        <?php if (! $member): ?>
            <button type="submit" name="next" value="new" class="btn"><?= esc(t('Save & add another')) ?></button>
        <?php endif; ?>
        <a href="<?= esc($member ? member_url($id) : url('members')) ?>" class="btn btn-ghost"><?= esc(t('Cancel')) ?></a>
        <?php if ($member): ?>
            <span class="form-meta push-right"><?= esc(t('Created {created} · Updated {updated}', [
                'created' => format_datetime($member['created_at']), 'updated' => format_datetime($member['updated_at'])])) ?></span>
            <?php if ($member['status'] === 'former'): ?>
                <button type="submit" form="anonymise-member" class="btn"><?= esc(t('Anonymise')) ?></button>
            <?php endif; ?>
            <button type="submit" form="delete-member" class="btn btn-danger"><?= esc(t('Delete')) ?><span class="visually-hidden">: <?= esc(member_name($member)) ?></span></button>
        <?php endif; ?>
    </div>
</form>

<?php if ($member): ?>
    <form method="post" id="delete-member" hidden
          data-confirm="<?= esc(t('Move {name} to the recycle bin? It can be restored within {days} days.', ['name' => member_name($member), 'days' => MemberModel::TRASH_DAYS])) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
    </form>
    <form method="post" id="anonymise-member" hidden
          data-confirm="<?= esc(t('Anonymise {name}? All personal data will be erased permanently. Member number, status and dates are kept for statistics.', ['name' => member_name($member)])) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="anonymise">
    </form>

<?php endif; ?>
<?= $this->endSection() ?>
