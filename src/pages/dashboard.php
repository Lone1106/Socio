<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Members in the recycle bin are not counted anywhere
$counts = db()->query('SELECT status, COUNT(*) AS n FROM members WHERE deleted_at IS NULL GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$total = array_sum($counts);

$st = db()->prepare('SELECT COUNT(*) FROM members WHERE deleted_at IS NULL AND joined_at >= ?');
$st->execute([date('Y') . '-01-01']);
$joinedThisYear = (int)$st->fetchColumn();

$recent = db()->query('SELECT * FROM members WHERE deleted_at IS NULL AND anonymised_at IS NULL ORDER BY id DESC LIMIT 8')->fetchAll();

$missingPrivacyCount = (int)db()->query("SELECT COUNT(*) FROM members WHERE deleted_at IS NULL AND privacy_accepted_at IS NULL AND status != 'former'")->fetchColumn();
$missingPrivacy = db()->query("SELECT * FROM members
    WHERE deleted_at IS NULL AND privacy_accepted_at IS NULL AND status != 'former'
    ORDER BY last_name COLLATE NOCASE, first_name COLLATE NOCASE LIMIT 8")->fetchAll();

$retentionDue = is_admin() ? retention_due_count() : 0;

// Is the data folder inside the web root? Then the admin's browser checks that the database can't be downloaded
// (it can, if the web server ignores the .htaccess files) – see assets/js/exposure.js
$dataUrl = is_admin() && str_starts_with(DATA_DIR . '/', APP_ROOT . '/')
    ? implode('/', array_map('rawurlencode', explode('/', substr(DATA_DIR, strlen(APP_ROOT) + 1)))) . '/socio.sqlite'
    : null;

layout_header(t('Dashboard'), 'dashboard');
?>
<?php if ($dataUrl): ?>
    <div class="alert alert-error" role="alert" data-exposure-check="<?= e($dataUrl) ?>" hidden>
        <strong><?= e(t('Security warning: the database can be downloaded from the internet.')) ?></strong>
        <?= t('Your web server ignores the {htaccess} files that protect the folder {folder}. Set {key} in {file} to a folder outside the web root and move {db} and {keyfile} there.', [
            'htaccess' => '<code>.htaccess</code>', 'folder' => '<code>' . e(dirname($dataUrl)) . '/</code>', 'key' => '<code>data_dir</code>',
            'file' => '<code>config.php</code>', 'db' => '<code>socio.sqlite</code>', 'keyfile' => '<code>encryption.key</code>']) ?>
    </div>
<?php endif; ?>
<?php if ($retentionDue): ?>
    <div class="alert alert-warning row-between" role="status">
        <span><?= e(t('{count} former member(s) left more than {years} year(s) ago – their data should be anonymised.', ['count' => $retentionDue, 'years' => retention_years()])) ?></span>
        <a class="btn btn-sm" href="<?= e(url('members', ['retention' => 'due'])) ?>"><?= e(t('Review')) ?></a>
    </div>
<?php endif; ?>
<div class="stats">
    <a class="stat" href="<?= e(url('members')) ?>">
        <span class="stat-value"><?= $total ?></span><span class="stat-label"><?= e(t('Members total')) ?></span>
    </a>
    <?php foreach (member_statuses() as $key => $label): ?>
        <a class="stat" href="<?= e(url('members', ['status' => $key])) ?>">
            <span class="stat-value"><?= (int)($counts[$key] ?? 0) ?></span><span class="stat-label"><?= e($label) ?></span>
        </a>
    <?php endforeach; ?>
    <div class="stat">
        <span class="stat-value"><?= $joinedThisYear ?></span><span class="stat-label"><?= e(t('Joined in {year}', ['year' => date('Y')])) ?></span>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="row-between card-head">
            <h2><?= e(t('Recently added')) ?></h2>
            <?php if (is_admin()): ?>
                <a class="btn btn-primary btn-sm" href="<?= e(url('member_edit')) ?>"><span aria-hidden="true">+</span> <?= e(t('New member')) ?></a>
            <?php endif; ?>
        </div>
        <?php if (!$recent): ?>
            <p class="muted"><?= e(t('No members yet.')) ?></p>
        <?php else: ?>
            <table class="table">
                <caption class="visually-hidden"><?= e(t('Recently added')) ?></caption>
                <?php foreach ($recent as $m): ?>
                    <tr>
                        <td class="muted small"><?= e($m['member_no']) ?></td>
                        <td><a href="<?= e(member_url((int)$m['id'])) ?>"><?= e($m['last_name'] . ', ' . $m['first_name']) ?></a></td>
                        <td><span class="badge badge-<?= e($m['status']) ?>"><?= e(status_label($m['status'])) ?></span></td>
                        <td class="muted small right"><?= e(format_date($m['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="row-between card-head">
            <h2><?= e(t('Privacy policy missing')) ?> <span class="badge badge-warn"><?= $missingPrivacyCount ?></span></h2>
            <?php if ($missingPrivacyCount): ?>
                <a class="btn btn-sm" href="<?= e(url('members', ['privacy' => 'missing'])) ?>"><?= e(t('Show all')) ?></a>
            <?php endif; ?>
        </div>
        <?php if (!$missingPrivacy): ?>
            <p class="muted"><?= e(t('All members have accepted the privacy policy.')) ?></p>
        <?php else: ?>
            <table class="table">
                <caption class="visually-hidden"><?= e(t('Privacy policy missing')) ?></caption>
                <?php foreach ($missingPrivacy as $m): ?>
                    <tr>
                        <td class="muted small"><?= e($m['member_no']) ?></td>
                        <td><a href="<?= e(member_url((int)$m['id'])) ?>"><?= e($m['last_name'] . ', ' . $m['first_name']) ?></a></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </section>
</div>
<?php layout_footer();
