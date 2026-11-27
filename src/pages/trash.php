<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Recycle bin: deleted members can be restored for TRASH_DAYS days, then they are removed automatically.

if (is_post()) {
    $action = post('action');
    if ($action === 'empty') {
        $all = db()->query('SELECT * FROM members WHERE deleted_at IS NOT NULL')->fetchAll();
        foreach ($all as $m) {
            purge_member($m);
        }
        flash('success', t('The recycle bin has been emptied ({count} members deleted permanently).', ['count' => count($all)]));
        redirect('trash');
    }
    $member = find_trashed_member((int)post('id'));
    if ($member && $action === 'restore') {
        restore_member($member);
        flash('success', t('"{name}" has been restored.', ['name' => member_name($member)]));
    } elseif ($member && $action === 'purge') {
        purge_member($member);
        flash('success', t('Member deleted permanently.'));
    }
    redirect('trash');
}

$members = db()->query('SELECT * FROM members WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC')->fetchAll();

layout_header(t('Recycle bin'), 'trash');
?>
<p class="muted"><?= e(t('Deleted members stay here for {days} days and can be restored. After that they are deleted permanently.', ['days' => TRASH_DAYS])) ?></p>

<div class="card card-flush">
    <?php if (!$members): ?>
        <p class="muted pad"><?= e(t('The recycle bin is empty.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="trash-caption" tabindex="0">
            <table class="table">
                <caption id="trash-caption" class="visually-hidden"><?= e(t('Recycle bin')) ?></caption>
                <thead><tr>
                    <th scope="col"><?= e(t('Member no.')) ?></th>
                    <th scope="col"><?= e(t('Name')) ?></th>
                    <th scope="col"><?= e(t('Deleted on')) ?></th>
                    <th scope="col"><?= e(t('Deleted permanently in')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= e(t('Actions')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($members as $m):
                    $daysLeft = max(0, TRASH_DAYS - (int)floor((time() - strtotime($m['deleted_at'])) / 86400)); ?>
                    <tr>
                        <td class="muted"><?= e($m['member_no']) ?></td>
                        <td><?= e(member_name($m)) ?></td>
                        <td><?= e(format_datetime($m['deleted_at'])) ?></td>
                        <td><?= e(t('{days} days', ['days' => $daysLeft])) ?></td>
                        <td class="right nowrap">
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="restore">
                                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                <button type="submit" class="btn btn-sm"><?= e(t('Restore')) ?><span class="visually-hidden">: <?= e(member_name($m)) ?></span></button>
                            </form>
                            <form method="post" data-confirm="<?= e(t('Delete {name} permanently? This cannot be undone.', ['name' => member_name($m)])) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="purge">
                                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm"><?= e(t('Delete permanently')) ?><span class="visually-hidden">: <?= e(member_name($m)) ?></span></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if ($members): ?>
    <form method="post" class="right" data-confirm="<?= e(t('Delete all {count} members in the recycle bin permanently? This cannot be undone.', ['count' => count($members)])) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="empty">
        <button type="submit" class="btn btn-danger"><?= e(t('Empty recycle bin')) ?></button>
    </form>
<?php endif; ?>
<?php layout_footer();
