<?php
/**
 * Member details (read-only) and history. Clicking a member anywhere opens this page; editing only via the "Edit" button.
 *
 * @var array       $member
 * @var int         $id
 * @var bool        $admin
 * @var array       $fields        MemberModel::fields()
 * @var string|null $revealedIban  full IBAN after "Show" (logged)
 * @var bool        $editable
 * @var list<array> $history       change log entries about the member
 */

use App\Libraries\Iban;
use App\Models\MemberModel;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<div class="toolbar">
    <div class="member-meta">
        <?php if ($member['member_no'] !== null && $member['member_no'] !== ''): ?>
            <span class="muted"><?= esc(t('Member no.')) ?> <?= esc($member['member_no']) ?></span>
        <?php endif; ?>
        <span class="badge badge-<?= esc($member['status']) ?>"><?= esc(status_label($member['status'])) ?></span>
    </div>
    <div class="actions">
        <a href="<?= esc(url('members')) ?>" class="btn btn-ghost"><?= esc(t('Back to the list')) ?></a>
        <?php if ($editable): ?>
            <a href="<?= esc(url('member_edit', ['id' => $id])) ?>" class="btn btn-primary"><?= esc(t('Edit')) ?></a>
        <?php endif; ?>
    </div>
</div>

<?php if ($member['anonymised_at']): ?>
    <div class="alert alert-info" role="status">
        <?= esc(t('This member was anonymised on {date}. Personal data has been erased.', ['date' => format_date($member['anonymised_at'])])) ?>
    </div>
<?php elseif ($admin && MemberModel::retentionDue($member)): ?>
    <div class="alert alert-info" role="status">
        <?= esc(t('This member left more than {years} year(s) ago. Unless there is a legal reason to keep the data (e.g. tax records), it should be anonymised.', ['years' => MemberModel::retentionYears()])) ?>
    </div>
<?php endif; ?>

<section class="card card-form" aria-label="<?= esc(t('Member details')) ?>">
    <?php foreach (MemberModel::sections() as [$title, $description, $keys]):
        // Internal fields (notes) only for administrators
        $keys = array_filter($keys, fn($k) => $admin || empty($fields[$k]['admin_only']));
        if (! $keys) continue; ?>
        <div class="form-section">
            <div class="form-section-head"><h2><?= esc($title) ?></h2></div>
            <dl class="detail-list">
                <?php foreach ($keys as $key): $f = $fields[$key]; $v = (string)($member[$key] ?? ''); ?>
                    <div class="<?= $f['type'] === 'textarea' || ($f['span'] ?? 6) === 12 ? 'wide' : '' ?>">
                        <dt<?= !empty($f['hide_label']) ? ' class="visually-hidden"' : '' ?>><?= esc($f['label']) ?></dt>
                        <dd><?php
                            if ($v === '') {
                                echo '<span class="muted">–</span>';
                            } elseif ($f['type'] === 'iban') {
                                echo '<span class="iban-current"><span class="iban-value">'
                                   . esc($revealedIban !== null ? Iban::format($revealedIban) : member_iban_masked($member)) . '</span>';
                                if ($admin && $revealedIban === null) {
                                    echo '<button type="submit" form="reveal-iban" class="btn btn-sm">' . esc(t('Show'))
                                       . '<span class="visually-hidden"> ' . esc(t('full IBAN')) . '</span></button>';
                                }
                                echo '</span>';
                            } elseif ($key === 'status') {
                                echo '<span class="badge badge-' . esc($v) . '">' . esc(status_label($v)) . '</span>';
                            } elseif ($f['type'] === 'date') {
                                echo esc(format_date($v));
                            } elseif ($f['type'] === 'email') {
                                echo '<a href="mailto:' . esc($v) . '">' . esc($v) . '</a>';
                            } elseif ($f['type'] === 'tel') {
                                echo '<a href="tel:' . esc(preg_replace('/[^0-9+]/', '', $v)) . '">' . esc($v) . '</a>';
                            } else {
                                echo nl2br(esc($v));
                            }
                        ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </div>
    <?php endforeach; ?>
    <div class="form-actions bar">
        <?php if ($editable): ?>
            <a href="<?= esc(url('member_edit', ['id' => $id])) ?>" class="btn btn-primary"><?= esc(t('Edit')) ?><span class="visually-hidden">: <?= esc(member_name($member)) ?></span></a>
        <?php endif; ?>
        <a href="<?= esc(url('members')) ?>" class="btn btn-ghost"><?= esc(t('Back to the list')) ?></a>
        <span class="form-meta push-right"><?= esc(t('Created {created} · Updated {updated}', [
            'created' => format_datetime($member['created_at']), 'updated' => format_datetime($member['updated_at'])])) ?></span>
    </div>
</section>

<?php if ($admin && $member['iban']): ?>
    <form method="post" id="reveal-iban" data-test-allowed hidden>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reveal_iban">
    </form>
<?php endif; ?>

<?php if ($history): ?>
    <section class="card card-form" aria-labelledby="history-title">
        <h2 id="history-title"><?= esc(t('History')) ?></h2>
        <?= view_cell(\App\Cells\AuditListCell::class, ['entries' => $history, 'showEntity' => false]) ?>
    </section>
<?php endif; ?>
<?= $this->endSection() ?>
