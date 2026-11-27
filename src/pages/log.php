<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Change log: who changed what and when (newest first).
const LOG_PER_PAGE = 50;

$total = (int)db()->query('SELECT COUNT(*) FROM audit_log')->fetchColumn();
$pages = max(1, (int)ceil($total / LOG_PER_PAGE));
$page = min($pages, max(1, (int)query('page')));
$entries = audit_entries(LOG_PER_PAGE, ($page - 1) * LOG_PER_PAGE);

layout_header(t('Change log'), 'log');
?>
<div class="toolbar">
    <p class="muted intro"><?= e(t('All changes to members, users and settings. Entries are kept for {years} years; personal data is removed when a member is deleted permanently or anonymised.', ['years' => intdiv(AUDIT_RETENTION_DAYS, 365)])) ?></p>
    <?php if ($total): ?>
        <div class="actions"><a class="btn" href="<?= e(url('log_export')) ?>" download><?= icon('download') ?> <?= e(t('Download CSV')) ?></a></div>
    <?php endif; ?>
</div>

<section class="card card-form">
    <?php if (!$entries): ?>
        <p class="muted"><?= e(t('No entries yet.')) ?></p>
    <?php else: ?>
        <?php render_audit_list($entries); ?>
    <?php endif; ?>
</section>

<?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="<?= e(t('Pages')) ?>">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
            <a href="<?= e(url('log', ['page' => $i])) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><span class="visually-hidden"><?= e(t('Page')) ?> </span><?= $i ?></a>
        <?php endfor; ?>
    </nav>
<?php endif; ?>
<?php layout_footer();
