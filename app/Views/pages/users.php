<?php
/**
 * Users.
 *
 * @var array       $me           the signed-in user
 * @var list<array> $users
 * @var array       $roleOptions  role => label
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
    <table class="table">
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
                <td><?= esc($u['name']) ?><?= $self ? ' <span class="badge">' . esc(t('you')) . '</span>' : '' ?></td>
                <td><?= esc($u['email']) ?></td>
                <td><span class="badge<?= $u['role'] === 'admin' ? ' badge-passive' : '' ?>"><?= esc(Auth::roleLabel($u['role'])) ?></span></td>
                <td class="muted"><?= esc(format_datetime($u['last_login_at'])) ?></td>
                <td class="right">
                    <?php if (! $self): ?>
                        <details class="role-details">
                            <summary><span class="role-change"><?= esc(t('Manage')) ?><span class="visually-hidden">: <?= esc($u['name']) ?></span></span></summary>
                            <?php /* One form for both actions – they share the password field. Enter = the first button (Save). */ ?>
                            <form method="post" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <label for="role-<?= (int) $u['id'] ?>"><?= esc(t('Role')) ?></label>
                                <select id="role-<?= (int) $u['id'] ?>" name="role">
                                    <?php foreach ($roleOptions as $key => $label): ?>
                                        <option value="<?= esc($key) ?>"<?= $u['role'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <label for="pw-<?= (int) $u['id'] ?>"><?= esc(t('Your current password')) ?></label>
                                <input id="pw-<?= (int) $u['id'] ?>" type="password" name="current_password" required autocomplete="current-password">
                                <div class="inline-actions">
                                    <button type="submit" name="action" value="role" class="btn btn-primary btn-sm"><?= esc(t('Save role')) ?></button>
                                    <button type="submit" name="action" value="delete" class="btn btn-danger btn-sm"
                                            data-confirm="<?= esc(t('Really delete user {name}?', ['name' => $u['name']])) ?>"><?= esc(t('Delete user')) ?></button>
                                </div>
                            </form>
                        </details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?= $this->endSection() ?>
