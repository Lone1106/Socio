<?php
/**
 * @var bool             $admin
 * @var array<string,int> $counts               status => number of members
 * @var int              $total
 * @var int              $joinedThisYear
 * @var list<array>      $recent
 * @var int              $missingPrivacyCount
 * @var list<array>      $missingPrivacy
 * @var int              $retentionDue
 * @var string|null      $dataUrl              see Dashboard::exposureCheckUrl()
 */

use App\Models\MemberModel;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<?php if ($dataUrl): ?>
    <div class="alert alert-error" role="alert" data-exposure-check="<?= esc($dataUrl) ?>" hidden>
        <strong><?= esc(t('Security warning: the database can be downloaded from the internet.')) ?></strong>
        <?= t('Your web server ignores the {htaccess} files that protect the folder {folder}. Set the web root (document root) of your domain to the folder {public} of the app – or set {key} in {file} to a folder outside the web root and move {db} there.', [
            'htaccess' => '<code>.htaccess</code>', 'folder' => '<code>' . esc(dirname(rawurldecode($dataUrl))) . '/</code>', 'public' => '<code>public/</code>',
            'key'      => '<code>socio.dataDir</code>', 'file' => '<code>.env</code>', 'db' => '<code>socio.sqlite</code>']) ?>
    </div>
<?php endif; ?>
<?php if ($retentionDue): ?>
    <div class="alert alert-warning row-between" role="status">
        <span><?= esc(t('{count} former member(s) left more than {years} year(s) ago – their data should be anonymised.', ['count' => $retentionDue, 'years' => MemberModel::retentionYears()])) ?></span>
        <a class="btn btn-sm" href="<?= esc(url('members', ['retention' => 'due'])) ?>"><?= esc(t('Review')) ?></a>
    </div>
<?php endif; ?>
<div class="stats">
    <a class="stat" href="<?= esc(url('members')) ?>">
        <span class="stat-value"><?= $total ?></span><span class="stat-label"><?= esc(t('Members total')) ?></span>
    </a>
    <?php foreach (MemberModel::statuses() as $key => $label): ?>
        <a class="stat" href="<?= esc(url('members', ['status' => $key])) ?>">
            <span class="stat-value"><?= (int) ($counts[$key] ?? 0) ?></span><span class="stat-label"><?= esc($label) ?></span>
        </a>
    <?php endforeach; ?>
    <div class="stat">
        <span class="stat-value"><?= $joinedThisYear ?></span><span class="stat-label"><?= esc(t('Joined in {year}', ['year' => date('Y')])) ?></span>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="row-between card-head">
            <h2><?= esc(t('Recently added')) ?></h2>
            <?php if ($admin): ?>
                <a class="btn btn-primary btn-sm" href="<?= esc(url('member_edit')) ?>"><span aria-hidden="true">+</span> <?= esc(t('New member')) ?></a>
            <?php endif; ?>
        </div>
        <?php if (! $recent): ?>
            <p class="muted"><?= esc(t('No members yet.')) ?></p>
        <?php else: ?>
            <table class="table">
                <caption class="visually-hidden"><?= esc(t('Recently added')) ?></caption>
                <?php foreach ($recent as $m): ?>
                    <tr>
                        <td class="muted small"><?= esc($m['member_no']) ?></td>
                        <td><a href="<?= esc(member_url((int) $m['id'])) ?>"><?= esc($m['last_name'] . ', ' . $m['first_name']) ?></a></td>
                        <td><span class="badge badge-<?= esc($m['status']) ?>"><?= esc(status_label($m['status'])) ?></span></td>
                        <td class="muted small right"><?= esc(format_date($m['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="row-between card-head">
            <h2><?= esc(t('Privacy policy missing')) ?> <span class="badge badge-warn"><?= $missingPrivacyCount ?></span></h2>
            <?php if ($missingPrivacyCount): ?>
                <a class="btn btn-sm" href="<?= esc(url('members', ['privacy' => 'missing'])) ?>"><?= esc(t('Show all')) ?></a>
            <?php endif; ?>
        </div>
        <?php if (! $missingPrivacy): ?>
            <p class="muted"><?= esc(t('All members have accepted the privacy policy.')) ?></p>
        <?php else: ?>
            <table class="table">
                <caption class="visually-hidden"><?= esc(t('Privacy policy missing')) ?></caption>
                <?php foreach ($missingPrivacy as $m): ?>
                    <tr>
                        <td class="muted small"><?= esc($m['member_no']) ?></td>
                        <td><a href="<?= esc(member_url((int) $m['id'])) ?>"><?= esc($m['last_name'] . ', ' . $m['first_name']) ?></a></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </section>
</div>
<?= $this->endSection() ?>
