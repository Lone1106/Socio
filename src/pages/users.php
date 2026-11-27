<?php
declare(strict_types=1);

// User management: administrators and read-only users. Adding users and changing roles require
// the current password, so a hijacked session alone can't create or promote a backdoor account.

$me = current_user();
$errors = [];
$v = ['name' => '', 'email' => '', 'role' => 'admin'];
$reauthOk = fn() => password_verify((string)($_POST['current_password'] ?? ''), $me['password_hash']);

if (is_post()) {
    $action = post('action');
    $target = in_array($action, ['delete', 'role'], true) ? find_user((int)post('id')) : null;

    if ($target && (int)$target['id'] === (int)$me['id']) {
        flash('error', t('You cannot change or delete your own account here.'));
        redirect('users');
    }

    if ($action === 'delete' && $target) {
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$target['id']]);
        audit('user.deleted', 'user', (int)$target['id'], $target['name']);
        flash('success', t('User "{name}" deleted.', ['name' => $target['name']]));
        redirect('users');
    }

    if ($action === 'role' && $target) {
        $role = post('role');
        if (!isset(ROLES[$role])) {
            flash('error', t('Invalid selection.'));
        } elseif (!$reauthOk()) {
            flash('error', t('Your current password is incorrect.'));
        } elseif ($role !== $target['role']) {
            db()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $target['id']]);
            audit('user.role_changed', 'user', (int)$target['id'], $target['name'], ['role' => [$target['role'], $role]]);
            flash('success', t('{name} is now: {role}.', ['name' => $target['name'], 'role' => role_label($role)]));
        }
        redirect('users');
    }

    if ($action === 'create') {
        $v = ['name' => post('name'), 'email' => mb_strtolower(post('email')), 'role' => post('role')];
        $password = (string)($_POST['password'] ?? '');
        if ($v['name'] === '' || mb_strlen($v['name']) > 120) $errors['name'] = t('Please enter a name.');
        if (!valid_email($v['email'])) {
            $errors['email'] = t('Please enter a valid e-mail address.');
        } else {
            $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
            $st->execute([$v['email']]);
            if ($st->fetchColumn()) $errors['email'] = t('A user with this e-mail already exists.');
        }
        if (!isset(ROLES[$v['role']])) $errors['role'] = t('Invalid selection.');
        if ($p = password_problem($password, (string)($_POST['password_confirm'] ?? ''))) $errors['password'] = $p;
        if (!$reauthOk()) $errors['current_password'] = t('Your current password is incorrect.');

        if (!$errors) {
            db()->prepare('INSERT INTO users (name, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$v['name'], $v['email'], password_hash($password, PASSWORD_DEFAULT), $v['role'], now()]);
            audit('user.created', 'user', (int)db()->lastInsertId(), $v['name'], ['role' => $v['role']]);
            flash('success', t('User "{name}" created.', ['name' => $v['name']]));
            redirect('users');
        }
    }
}

$users = db()->query('SELECT id, name, email, role, last_login_at FROM users ORDER BY name COLLATE NOCASE')->fetchAll();
$roleOptions = array_map('t', ROLES);

layout_header(t('Users'), 'users');
?>
<div class="card card-flush card-form">
    <div class="table-scroll" role="region" aria-labelledby="users-caption" tabindex="0">
    <table class="table">
        <caption id="users-caption" class="visually-hidden"><?= e(t('Users')) ?></caption>
        <thead><tr>
            <th scope="col"><?= e(t('Name')) ?></th>
            <th scope="col"><?= e(t('E-mail')) ?></th>
            <th scope="col"><?= e(t('Role')) ?></th>
            <th scope="col"><?= e(t('Last login')) ?></th>
            <th scope="col"><span class="visually-hidden"><?= e(t('Actions')) ?></span></th>
        </tr></thead>
        <tbody>
        <?php foreach ($users as $u): $self = (int)$u['id'] === (int)$me['id']; ?>
            <tr>
                <td><?= e($u['name']) ?><?= $self ? ' <span class="badge">' . e(t('you')) . '</span>' : '' ?></td>
                <td><?= e($u['email']) ?></td>
                <td>
                    <?php if ($self): ?>
                        <span class="badge badge-passive"><?= e(role_label($u['role'])) ?></span>
                    <?php else: ?>
                        <details class="role-details">
                            <summary>
                                <span class="badge <?= $u['role'] === 'admin' ? 'badge-passive' : '' ?>"><?= e(role_label($u['role'])) ?></span>
                                <span class="role-change"><?= e(t('Change role')) ?><span class="visually-hidden">: <?= e($u['name']) ?></span></span>
                            </summary>
                            <form method="post" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="role">
                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                <label for="role-<?= (int)$u['id'] ?>"><?= e(t('Role')) ?></label>
                                <select id="role-<?= (int)$u['id'] ?>" name="role">
                                    <?php foreach ($roleOptions as $key => $label): ?>
                                        <option value="<?= e($key) ?>"<?= $u['role'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <label for="pw-<?= (int)$u['id'] ?>"><?= e(t('Your current password')) ?></label>
                                <input id="pw-<?= (int)$u['id'] ?>" type="password" name="current_password" required autocomplete="current-password">
                                <button type="submit" class="btn btn-primary btn-sm"><?= e(t('Save')) ?></button>
                            </form>
                        </details>
                    <?php endif; ?>
                </td>
                <td class="muted"><?= e(format_datetime($u['last_login_at'])) ?></td>
                <td class="right">
                    <?php if (!$self): ?>
                        <form method="post" data-confirm="<?= e(t('Really delete user {name}?', ['name' => $u['name']])) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm"><?= e(t('Delete')) ?><span class="visually-hidden">: <?= e($u['name']) ?></span></button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<form method="post" class="card card-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <h2><?= e(t('Add user')) ?></h2>

    <?php form_section_start(t('Account'), t('The new user receives login codes at this address.'), 3); ?>
        <?php form_field('name', ['label' => t('Name'), 'type' => 'text', 'required' => true], $v['name'], $errors['name'] ?? null); ?>
        <?php form_field('email', ['label' => t('E-mail'), 'type' => 'email', 'required' => true], $v['email'], $errors['email'] ?? null); ?>
        <?php form_field('role', ['label' => t('Role'), 'type' => 'select', 'options' => $roleOptions, 'required' => true,
            'help' => t('Read-only users can view members but not change anything, export or see settings.')], $v['role'], $errors['role'] ?? null); ?>
    <?php form_section_end(); ?>

    <?php form_section_start(t('Login data'), t('At least {min} characters.', ['min' => MIN_PASSWORD_LENGTH]), 3); ?>
        <?php form_field('password', ['label' => t('Initial password'), 'type' => 'password', 'required' => true], '', $errors['password'] ?? null); ?>
        <?php form_field('password_confirm', ['label' => t('Repeat password'), 'type' => 'password', 'required' => true], ''); ?>
    <?php form_section_end(); ?>

    <?php form_section_start(t('Confirmation'), t('Required to confirm this action.'), 3); ?>
        <?php form_field('current_password', ['label' => t('Your current password'), 'type' => 'password', 'required' => true], '', $errors['current_password'] ?? null); ?>
    <?php form_section_end(); ?>

    <div class="form-actions bar"><button type="submit" class="btn btn-primary"><?= e(t('Add user')) ?></button></div>
</form>
<?php layout_footer();
