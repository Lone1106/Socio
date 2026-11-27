<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Member details (read-only). Clicking a member anywhere opens this page; editing only via the "Edit" button.
$member = find_member((int)query('id'));
if (!$member) {
    flash('error', t('Member not found.'));
    redirect('members');
}
$id = (int)$member['id'];
$admin = is_admin();
$fields = member_fields();

// Reveal the full IBAN (administrators only – read-only users can't send forms here, see index.php). Logged.
$revealedIban = null;
if (is_post() && post('action') === 'reveal_iban' && $member['iban']) {
    $revealedIban = decrypt_value($member['iban']);
    audit('member.iban_viewed', 'member', $id, member_name($member));
}

$editable = $admin && !$member['anonymised_at'];
$history = $admin ? audit_entries(10, 0, 'member', $id) : [];

layout_header(member_name($member), 'members');
?>
<div class="toolbar">
    <div class="member-meta">
        <?php if ($member['member_no'] !== null && $member['member_no'] !== ''): ?>
            <span class="muted"><?= e(t('Member no.')) ?> <?= e($member['member_no']) ?></span>
        <?php endif; ?>
        <span class="badge badge-<?= e($member['status']) ?>"><?= e(status_label($member['status'])) ?></span>
    </div>
    <div class="actions">
        <a href="<?= e(url('members')) ?>" class="btn btn-ghost"><?= e(t('Back to the list')) ?></a>
        <?php if ($editable): ?>
            <a href="<?= e(url('member_edit', ['id' => $id])) ?>" class="btn btn-primary"><?= e(t('Edit')) ?></a>
        <?php endif; ?>
    </div>
</div>

<?php if ($member['anonymised_at']): ?>
    <div class="alert alert-info" role="status">
        <?= e(t('This member was anonymised on {date}. Personal data has been erased.', ['date' => format_date($member['anonymised_at'])])) ?>
    </div>
<?php elseif ($admin && member_retention_due($member)): ?>
    <div class="alert alert-info" role="status">
        <?= e(t('This member left more than {years} year(s) ago. Unless there is a legal reason to keep the data (e.g. tax records), it should be anonymised.', ['years' => retention_years()])) ?>
    </div>
<?php endif; ?>

<section class="card card-form" aria-label="<?= e(t('Member details')) ?>">
    <?php foreach (member_sections() as [$title, $description, $keys]):
        // Internal fields (notes) only for administrators
        $keys = array_filter($keys, fn($k) => $admin || empty($fields[$k]['admin_only']));
        if (!$keys) continue; ?>
        <div class="form-section">
            <div class="form-section-head"><h2><?= e($title) ?></h2></div>
            <dl class="detail-list">
                <?php foreach ($keys as $key): $f = $fields[$key]; $v = (string)($member[$key] ?? ''); ?>
                    <div class="<?= $f['type'] === 'textarea' || ($f['span'] ?? 6) === 12 ? 'wide' : '' ?>">
                        <dt<?= !empty($f['hide_label']) ? ' class="visually-hidden"' : '' ?>><?= e($f['label']) ?></dt>
                        <dd><?php
                            if ($v === '') {
                                echo '<span class="muted">–</span>';
                            } elseif ($f['type'] === 'iban') {
                                echo '<span class="iban-current"><span class="iban-value">'
                                   . e($revealedIban !== null ? iban_format($revealedIban) : member_iban_masked($member)) . '</span>';
                                if ($admin && $revealedIban === null) {
                                    echo '<button type="submit" form="reveal-iban" class="btn btn-sm">' . e(t('Show'))
                                       . '<span class="visually-hidden"> ' . e(t('full IBAN')) . '</span></button>';
                                }
                                echo '</span>';
                            } elseif ($key === 'status') {
                                echo '<span class="badge badge-' . e($v) . '">' . e(status_label($v)) . '</span>';
                            } elseif ($f['type'] === 'date') {
                                echo e(format_date($v));
                            } elseif ($f['type'] === 'email') {
                                echo '<a href="mailto:' . e($v) . '">' . e($v) . '</a>';
                            } elseif ($f['type'] === 'tel') {
                                echo '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', $v)) . '">' . e($v) . '</a>';
                            } else {
                                echo nl2br(e($v));
                            }
                        ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </div>
    <?php endforeach; ?>
    <div class="form-actions bar">
        <?php if ($editable): ?>
            <a href="<?= e(url('member_edit', ['id' => $id])) ?>" class="btn btn-primary"><?= e(t('Edit')) ?><span class="visually-hidden">: <?= e(member_name($member)) ?></span></a>
        <?php endif; ?>
        <a href="<?= e(url('members')) ?>" class="btn btn-ghost"><?= e(t('Back to the list')) ?></a>
        <span class="form-meta push-right"><?= e(t('Created {created} · Updated {updated}', [
            'created' => format_datetime($member['created_at']), 'updated' => format_datetime($member['updated_at'])])) ?></span>
    </div>
</section>

<?php if ($admin && $member['iban']): ?>
    <form method="post" id="reveal-iban" hidden>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reveal_iban">
    </form>
<?php endif; ?>

<?php if ($history): ?>
    <section class="card card-form" aria-labelledby="history-title">
        <h2 id="history-title"><?= e(t('History')) ?></h2>
        <?php render_audit_list($history, false); ?>
    </section>
<?php endif; ?>
<?php layout_footer();
