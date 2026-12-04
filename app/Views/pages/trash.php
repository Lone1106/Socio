<?php
/**
 * Recycle bin.
 *
 * @var list<array> $members  members in the recycle bin
 */

use App\Models\MemberModel;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<p class="muted"><?= esc(t('Deleted members stay here for {days} days and can be restored. After that they are deleted permanently.', ['days' => MemberModel::TRASH_DAYS])) ?></p>

<div class="card card-flush">
    <?php if (! $members): ?>
        <p class="muted pad"><?= esc(t('The recycle bin is empty.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="trash-caption" tabindex="0">
            <table class="table">
                <caption id="trash-caption" class="visually-hidden"><?= esc(t('Recycle bin')) ?></caption>
                <thead><tr>
                    <th scope="col"><?= esc(t('Member no.')) ?></th>
                    <th scope="col"><?= esc(t('Name')) ?></th>
                    <th scope="col"><?= esc(t('Deleted on')) ?></th>
                    <th scope="col"><?= esc(t('Deleted permanently in')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= esc(t('Actions')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($members as $m):
                    $daysLeft = max(0, MemberModel::TRASH_DAYS - (int)floor((time() - strtotime($m['deleted_at'])) / 86400)); ?>
                    <tr>
                        <td class="muted"><?= esc($m['member_no']) ?></td>
                        <td><?= esc(member_name($m)) ?></td>
                        <td><?= esc(format_datetime($m['deleted_at'])) ?></td>
                        <td><?= esc(t('{days} days', ['days' => $daysLeft])) ?></td>
                        <td class="right nowrap">
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="restore">
                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                <button type="submit" class="btn btn-sm"><?= esc(t('Restore')) ?><span class="visually-hidden">: <?= esc(member_name($m)) ?></span></button>
                            </form>
                            <form method="post" data-confirm="<?= esc(t('Delete {name} permanently? This cannot be undone.', ['name' => member_name($m)])) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="purge">
                                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm"><?= esc(t('Delete permanently')) ?><span class="visually-hidden">: <?= esc(member_name($m)) ?></span></button>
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
    <form method="post" class="right" data-confirm="<?= esc(t('Delete all {count} members in the recycle bin permanently? This cannot be undone.', ['count' => count($members)])) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="empty">
        <button type="submit" class="btn btn-danger"><?= esc(t('Empty recycle bin')) ?></button>
    </form>
<?php endif; ?>
<?= $this->endSection() ?>
