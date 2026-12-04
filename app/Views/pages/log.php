<?php
/**
 * Change log.
 *
 * @var int         $total
 * @var list<array> $entries
 * @var string      $pagination  page links (CodeIgniter Pager)
 */

use App\Models\AuditModel;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<div class="toolbar">
    <p class="muted intro"><?= esc(t('All changes to members, users and settings. Entries are kept for {years} years; personal data is removed when a member is deleted permanently or anonymised.',
        ['years' => intdiv(AuditModel::RETENTION_DAYS, 365)])) ?></p>
    <?php if ($total): ?>
        <div class="actions"><a class="btn" href="<?= esc(url('log_export')) ?>" download><?= icon('download') ?> <?= esc(t('Download CSV')) ?></a></div>
    <?php endif; ?>
</div>

<section class="card card-form">
    <?php if (! $entries): ?>
        <p class="muted"><?= esc(t('No entries yet.')) ?></p>
    <?php else: ?>
        <?= view_cell(\App\Cells\AuditListCell::class, ['entries' => $entries]) ?>
    <?php endif; ?>
</section>

<?= $pagination ?>
<?= $this->endSection() ?>
