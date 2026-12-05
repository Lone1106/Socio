<?php
/**
 * Member list with search, filters and sorting.
 *
 * @var bool        $admin
 * @var string      $q
 * @var string      $status
 * @var string      $privacy
 * @var string      $retention       'due': former members whose retention period has expired
 * @var array       $sortable        column => label
 * @var string      $sort
 * @var string      $dir
 * @var int         $total
 * @var string      $pagination      page links (CodeIgniter Pager)
 * @var list<array> $members
 * @var array       $filterParams
 * @var array       $baseParams
 * @var int         $retentionYears
 */

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<div class="toolbar">
    <form method="get" action="<?= esc(page_url('members')) ?>" class="filters" role="search" aria-label="<?= esc(t('Filter members')) ?>">
        <?php if ($retention): ?><input type="hidden" name="retention" value="due"><?php endif; ?>
        <label for="filter-q" class="visually-hidden"><?= esc(t('Search')) ?></label>
        <input type="search" id="filter-q" name="q" value="<?= esc($q) ?>" placeholder="<?= esc(t('Search name, e-mail, city …')) ?>">
        <label for="filter-status" class="visually-hidden"><?= esc(t('Status')) ?></label>
        <select id="filter-status" name="status">
            <option value=""><?= esc(t('All statuses')) ?></option>
            <?php foreach (\App\Models\MemberModel::statuses() as $k => $label): ?>
                <option value="<?= esc($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="filter-privacy" class="visually-hidden"><?= esc(t('Privacy policy')) ?></label>
        <select id="filter-privacy" name="privacy">
            <option value=""><?= esc(t('Privacy policy: all')) ?></option>
            <option value="accepted"<?= $privacy === 'accepted' ? ' selected' : '' ?>><?= esc(t('Privacy policy: accepted')) ?></option>
            <option value="missing"<?= $privacy === 'missing' ? ' selected' : '' ?>><?= esc(t('Privacy policy: missing')) ?></option>
        </select>
        <button type="submit" class="btn btn-icon" title="<?= esc(t('Filter')) ?>"><?= icon('search') ?><span class="visually-hidden"><?= esc(t('Filter')) ?></span></button>
        <?php if ($filterParams): ?><a href="<?= esc(url('members')) ?>" class="btn btn-ghost"><?= esc(t('Reset')) ?></a><?php endif; ?>
    </form>
    <?php if ($admin): ?>
        <div class="actions">
            <a class="btn" href="<?= esc(url('members_import')) ?>"><?= esc(t('Import CSV')) ?></a>
            <a class="btn" href="<?= esc(url('members_export', $filterParams)) ?>"><?= esc(t('Export CSV')) ?></a>
            <a class="btn btn-primary" href="<?= esc(url('member_edit')) ?>"><span aria-hidden="true">+</span> <?= esc(t('New member')) ?></a>
        </div>
    <?php endif; ?>
</div>

<?php if ($retention === 'due'): ?>
    <div class="alert alert-info" role="status">
        <?= esc(t('Former members who left more than {years} year(s) ago. Unless there is a legal reason to keep their data (e.g. tax records), anonymise them.', ['years' => $retentionYears])) ?>
        <?php if ($total): ?>
            <form method="post" class="mt" data-confirm="<?= esc(t('Anonymise all {count} members? All their personal data will be erased permanently.', ['count' => $total])) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="anonymise_due">
                <button type="submit" class="btn btn-sm"><?= esc(t('Anonymise all {count}', ['count' => $total])) ?></button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="card card-flush">
    <?php if (! $members): ?>
        <p class="muted pad"><?= esc(t('No members found.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="members-caption" tabindex="0">
        <table class="table table-hover table-nowrap">
            <caption id="members-caption" class="visually-hidden"><?= esc(t('Members')) ?> – <?= esc(t('{count} member(s)', ['count' => $total])) ?></caption>
            <thead>
            <tr>
                <?php foreach ($sortable as $col => $label): ?>
                    <th scope="col"<?= $sort === $col ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '' ?>><?= sort_link('members', $col, $label, $sort, $dir, $filterParams) ?></th>
                <?php endforeach; ?>
                <th scope="col"><span class="visually-hidden"><?= esc(t('Actions')) ?></span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($members as $m): $view = member_url((int) $m['id']); $fullName = member_name($m);
                  $canEdit = $admin && !$m['anonymised_at']; ?>
                <tr>
                    <td class="muted"><?= esc($m['member_no']) ?></td>
                    <td><a href="<?= esc($view) ?>"><?php if ($m['anonymised_at']): ?><em><?= esc($fullName) ?></em><?php else: ?><strong><?= esc($m['last_name']) ?></strong>, <?= esc($m['first_name']) ?><?php endif; ?></a></td>
                    <td><?php if ($m['email']): ?><a href="mailto:<?= esc($m['email']) ?>"><?= esc($m['email']) ?></a><?php endif; ?></td>
                    <td><?= esc(trim($m['zip'] . ' ' . $m['city'])) ?></td>
                    <td><?= esc(format_date($m['joined_at'])) ?></td>
                    <td>
                        <?php if ($m['privacy_accepted_at']): ?>
                            <span class="check" aria-hidden="true">✓</span> <?= esc(format_date($m['privacy_accepted_at'])) ?>
                        <?php else: ?>
                            <span class="badge badge-warn"><?= esc(t('missing')) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge badge-<?= esc($m['status']) ?>"><?= esc(status_label($m['status'])) ?></span></td>
                    <td class="right"><a class="btn btn-sm" href="<?= esc($canEdit ? url('member_edit', ['id' => $m['id']]) : $view) ?>"><?= esc($canEdit ? t('Edit') : t('View')) ?><span class="visually-hidden">: <?= esc($fullName) ?></span></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>

<div class="row-between">
    <span class="muted small" role="status"><?= esc(t('{count} member(s)', ['count' => $total])) ?></span>
    <?= $pagination ?>
</div>
<?= $this->endSection() ?>
