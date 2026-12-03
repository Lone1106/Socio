<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

const PER_PAGE = 25;

$q = mb_substr(query('q'), 0, 100);
$status = query('status');
$privacy = in_array(query('privacy'), ['accepted', 'missing'], true) ? query('privacy') : '';
$retention = query('retention') === 'due' && is_admin() ? 'due' : '';
$admin = is_admin();

// Bulk action: anonymise all former members whose retention period has expired
if (is_post() && post('action') === 'anonymise_due') {
    [$dueSql, $dueArgs] = member_filter_sql('', '', '', true);
    $st = db()->prepare("SELECT * FROM members $dueSql");
    $st->execute($dueArgs);
    $due = $st->fetchAll();
    foreach ($due as $m) {
        anonymise_member($m);
    }
    flash('success', t('{count} former members have been anonymised.', ['count' => count($due)]));
    redirect('members');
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
$dir = query('dir') === 'desc' ? 'desc' : 'asc';

[$whereSql, $args] = member_filter_sql($q, $status, $privacy, $retention === 'due');

$st = db()->prepare("SELECT COUNT(*) FROM members $whereSql");
$st->execute($args);
$total = (int)$st->fetchColumn();
$pages = max(1, (int)ceil($total / PER_PAGE));
$page = min($pages, max(1, (int)query('page')));

// $sort and $dir are whitelisted above
// Text alphabetically (umlauts with their base letter), dates and status keys as stored
$sortExpr = match ($sort) {
    'member_no'                => "CAST(member_no AS INTEGER) $dir, member_no",
    'last_name', 'email', 'city' => "$sort COLLATE ALPHA",
    default                    => $sort,
};
$order = "$sortExpr $dir" . ($sort !== 'last_name' ? ', last_name COLLATE ALPHA' : '') . ', first_name COLLATE ALPHA';
$st = db()->prepare("SELECT * FROM members $whereSql ORDER BY $order LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE));
$st->execute($args);
$members = $st->fetchAll();

$filterParams = array_filter(['q' => $q, 'status' => $status, 'privacy' => $privacy, 'retention' => $retention]);
$baseParams = $filterParams + ['sort' => $sort, 'dir' => $dir];

function sort_link(string $col, string $label, string $sort, string $dir, array $params): string
{
    $newDir = ($sort === $col && $dir === 'asc') ? 'desc' : 'asc';
    $arrow = $sort === $col ? '<span aria-hidden="true">' . ($dir === 'asc' ? '▲' : '▼') . '</span>' : '';
    return '<a href="' . e(url('members', ['sort' => $col, 'dir' => $newDir] + $params)) . '">' . e($label) . $arrow . '</a>';
}

layout_header(t('Members'), 'members');
?>
<div class="toolbar">
    <form method="get" class="filters" role="search" aria-label="<?= e(t('Filter members')) ?>">
        <input type="hidden" name="p" value="members">
        <?php if ($retention): ?><input type="hidden" name="retention" value="due"><?php endif; ?>
        <label for="filter-q" class="visually-hidden"><?= e(t('Search')) ?></label>
        <input type="search" id="filter-q" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search name, e-mail, city …')) ?>">
        <label for="filter-status" class="visually-hidden"><?= e(t('Status')) ?></label>
        <select id="filter-status" name="status">
            <option value=""><?= e(t('All statuses')) ?></option>
            <?php foreach (member_statuses() as $k => $label): ?>
                <option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="filter-privacy" class="visually-hidden"><?= e(t('Privacy policy')) ?></label>
        <select id="filter-privacy" name="privacy">
            <option value=""><?= e(t('Privacy policy: all')) ?></option>
            <option value="accepted"<?= $privacy === 'accepted' ? ' selected' : '' ?>><?= e(t('Privacy policy: accepted')) ?></option>
            <option value="missing"<?= $privacy === 'missing' ? ' selected' : '' ?>><?= e(t('Privacy policy: missing')) ?></option>
        </select>
        <button type="submit" class="btn"><?= e(t('Filter')) ?></button>
        <?php if ($filterParams): ?><a href="<?= e(url('members')) ?>" class="btn btn-ghost"><?= e(t('Reset')) ?></a><?php endif; ?>
    </form>
    <?php if ($admin): ?>
        <div class="actions">
            <a class="btn" href="<?= e(url('members_import')) ?>"><?= e(t('Import CSV')) ?></a>
            <a class="btn" href="<?= e(url('members_export', $filterParams)) ?>"><?= e(t('Export CSV')) ?></a>
            <a class="btn btn-primary" href="<?= e(url('member_edit')) ?>"><span aria-hidden="true">+</span> <?= e(t('New member')) ?></a>
        </div>
    <?php endif; ?>
</div>

<?php if ($retention === 'due'): ?>
    <div class="alert alert-info" role="status">
        <?= e(t('Former members who left more than {years} year(s) ago. Unless there is a legal reason to keep their data (e.g. tax records), anonymise them.', ['years' => retention_years()])) ?>
        <?php if ($total): ?>
            <form method="post" class="mt" data-confirm="<?= e(t('Anonymise all {count} members? All their personal data will be erased permanently.', ['count' => $total])) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="anonymise_due">
                <button type="submit" class="btn btn-sm"><?= e(t('Anonymise all {count}', ['count' => $total])) ?></button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="card card-flush">
    <?php if (!$members): ?>
        <p class="muted pad"><?= e(t('No members found.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="members-caption" tabindex="0">
        <table class="table table-hover">
            <caption id="members-caption" class="visually-hidden"><?= e(t('Members')) ?> – <?= e(t('{count} member(s)', ['count' => $total])) ?></caption>
            <thead>
            <tr>
                <?php foreach ($sortable as $col => $label): ?>
                    <th scope="col"<?= $sort === $col ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '' ?>><?= sort_link($col, $label, $sort, $dir, $filterParams) ?></th>
                <?php endforeach; ?>
                <th scope="col"><span class="visually-hidden"><?= e(t('Actions')) ?></span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($members as $m): $view = member_url((int)$m['id']); $fullName = member_name($m);
                  $canEdit = $admin && !$m['anonymised_at']; ?>
                <tr>
                    <td class="muted"><?= e($m['member_no']) ?></td>
                    <td><a href="<?= e($view) ?>"><?php if ($m['anonymised_at']): ?><em><?= e($fullName) ?></em><?php else: ?><strong><?= e($m['last_name']) ?></strong>, <?= e($m['first_name']) ?><?php endif; ?></a></td>
                    <td><?php if ($m['email']): ?><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a><?php endif; ?></td>
                    <td><?= e(trim($m['zip'] . ' ' . $m['city'])) ?></td>
                    <td><?= e(format_date($m['joined_at'])) ?></td>
                    <td>
                        <?php if ($m['privacy_accepted_at']): ?>
                            <span class="check" aria-hidden="true">✓</span> <?= e(format_date($m['privacy_accepted_at'])) ?>
                        <?php else: ?>
                            <span class="badge badge-warn"><?= e(t('missing')) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge badge-<?= e($m['status']) ?>"><?= e(status_label($m['status'])) ?></span></td>
                    <td class="right"><a class="btn btn-sm" href="<?= e($canEdit ? url('member_edit', ['id' => $m['id']]) : $view) ?>"><?= e($canEdit ? t('Edit') : t('View')) ?><span class="visually-hidden">: <?= e($fullName) ?></span></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>

<div class="row-between">
    <span class="muted small" role="status"><?= e(t('{count} member(s)', ['count' => $total])) ?></span>
    <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="<?= e(t('Pages')) ?>">
            <?php for ($i = 1; $i <= $pages; $i++): ?>
                <a href="<?= e(url('members', ['page' => $i] + $baseParams)) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><span class="visually-hidden"><?= e(t('Page')) ?> </span><?= $i ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</div>
<?php layout_footer();
