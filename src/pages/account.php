<?php
declare(strict_types=1);

$me = current_user();
$errors = [];
$v = ['name' => $me['name'], 'email' => $me['email']];

if (is_post()) {
    $v = ['name' => post('name'), 'email' => mb_strtolower(post('email'))];
    $new = (string)($_POST['new_password'] ?? '');

    if (!password_verify((string)($_POST['current_password'] ?? ''), $me['password_hash'])) {
        $errors['current_password'] = t('Your current password is incorrect.');
    }
    if ($v['name'] === '' || mb_strlen($v['name']) > 120) $errors['name'] = t('Please enter a name.');
    if (!valid_email($v['email'])) {
        $errors['email'] = t('Please enter a valid e-mail address.');
    } else {
        $st = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id != ?');
        $st->execute([$v['email'], $me['id']]);
        if ($st->fetchColumn()) $errors['email'] = t('This e-mail is already used by another administrator.');
    }
    if ($new !== '' && ($p = password_problem($new, (string)($_POST['new_password_confirm'] ?? '')))) {
        $errors['new_password'] = $p;
    }

    if (!$errors) {
        db()->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')->execute([$v['name'], $v['email'], $me['id']]);
        if ($new !== '') {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
            // New session ID; other sessions of this account are invalidated via the password fingerprint
            session_regenerate_id(true);
            $_SESSION['pwfp'] = password_fingerprint(find_user((int)$me['id']));
        }
        flash('success', t('Your account has been updated.'));
        redirect('account');
    }
}

layout_header(t('My account'), 'account');
?>
<form method="post" class="card card-form">
    <?= csrf_field() ?>

    <?php form_section_start(t('Account'), t('Your name and the address for login codes.')); ?>
        <?php form_field('name', ['label' => t('Name'), 'type' => 'text', 'required' => true], $v['name'], $errors['name'] ?? null); ?>
        <?php form_field('email', ['label' => t('E-mail'), 'type' => 'email', 'required' => true], $v['email'], $errors['email'] ?? null); ?>
    <?php form_section_end(); ?>

    <?php form_section_start(t('Change password'), t('Leave empty to keep your current password.')); ?>
        <?php form_field('new_password', ['label' => t('New password'), 'type' => 'password', 'help' => t('At least {min} characters.', ['min' => MIN_PASSWORD_LENGTH])], '', $errors['new_password'] ?? null); ?>
        <?php form_field('new_password_confirm', ['label' => t('Repeat new password'), 'type' => 'password'], ''); ?>
    <?php form_section_end(); ?>

    <?php form_section_start(t('Confirmation'), t('Required to save changes.')); ?>
        <?php form_field('current_password', ['label' => t('Current password'), 'type' => 'password', 'required' => true], '', $errors['current_password'] ?? null); ?>
    <?php form_section_end(); ?>

    <div class="form-actions bar"><button type="submit" class="btn btn-primary"><?= e(t('Save changes')) ?></button></div>
</form>
<?php layout_footer();
