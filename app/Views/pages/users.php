<?php
/**
 * Users.
 *
 * @var array       $me           the signed-in user
 * @var list<array> $users        editing on user_edit
 */

use App\Libraries\Auth;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<div class="toolbar">
    <div class="actions push-right">
        <a class="btn btn-primary" href="<?= esc(url('user_new')) ?>"><span aria-hidden="true">+</span> <?= esc(t('Add user')) ?></a>
    </div>
</div>
<div class="card card-flush">
    <div class="table-scroll" role="region" aria-labelledby="users-caption" tabindex="0">
    <table class="table table-nowrap">
        <caption id="users-caption" class="visually-hidden"><?= esc(t('Users')) ?></caption>
        <thead><tr>
            <th scope="col"><?= esc(t('Name')) ?></th>
            <th scope="col"><?= esc(t('E-mail')) ?></th>
            <th scope="col"><?= esc(t('Role')) ?></th>
            <th scope="col"><?= esc(t('Last login')) ?></th>
            <th scope="col"><span class="visually-hidden"><?= esc(t('Actions')) ?></span></th>
        </tr></thead>
        <tbody>
        <?php foreach ($users as $u): $self = (int) $u['id'] === (int) $me['id']; ?>
            <tr>
                <td><?= $self ? esc($u['name']) : '<a href="' . esc(url('user_edit', ['id' => $u['id']])) . '">' . esc($u['name']) . '</a>' ?><?= $self ? ' <span class="badge">' . esc(t('you')) . '</span>' : '' ?></td>
                <td><?= esc($u['email']) ?></td>
                <td><span class="badge<?= $u['role'] === 'admin' ? ' badge-passive' : '' ?>"><?= esc(Auth::roleLabel($u['role'])) ?></span></td>
                <td class="muted"><?= esc(format_datetime($u['last_login_at'])) ?></td>
                <td class="right">
                    <?php if ($self): ?>
                        <a class="btn btn-ghost btn-sm" href="<?= esc(url('account')) ?>"><?= esc(t('My account')) ?></a>
                    <?php else: ?>
                        <a class="btn btn-ghost btn-sm" href="<?= esc(url('user_edit', ['id' => $u['id']])) ?>"><?= esc(t('Edit')) ?><span class="visually-hidden">: <?= esc($u['name']) ?></span></a>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?= $this->endSection() ?>
