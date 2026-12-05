<?php
/**
 * Edit another user: name, e-mail and role, or delete them. Both need the current password.
 *
 * @var array $target       the user being edited
 * @var array $v            values shown in the form
 * @var array $errors
 * @var array $roleOptions  role => label
 */
?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<?php /* One form for saving and deleting – they share the password field. Enter = the first button (Save). */ ?>
<form method="post" class="card card-form" action="<?= esc(url('user_edit', ['id' => $target['id']])) ?>">
    <?= csrf_field() ?>
    <?php if ($errors): ?><div class="alert alert-error" role="alert"><?= esc(t('Please correct the highlighted fields.')) ?></div><?php endif; ?>

    <?= form_section_start(t('Account'), t('Login codes are sent to this address.'), 3) ?>
        <?= form_field('name', ['label' => t('Name'), 'type' => 'text', 'required' => true], $v['name'], $errors['name'] ?? null) ?>
        <?= form_field('email', ['label' => t('E-mail'), 'type' => 'email', 'required' => true], $v['email'], $errors['email'] ?? null) ?>
        <?= form_field('role', ['label' => t('Role'), 'type' => 'select', 'options' => $roleOptions, 'required' => true,
            'help' => t('Read-only users can view members but not change anything, export or see settings.')], $v['role'], $errors['role'] ?? null) ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Confirmation'), t('Changing or deleting a user needs your own password.'), 3) ?>
        <?= form_field('current_password', ['label' => t('Your current password'), 'type' => 'password', 'required' => true], '', $errors['current_password'] ?? null) ?>
    <?= form_section_end() ?>

    <div class="form-actions bar">
        <button type="submit" name="action" value="save" class="btn btn-primary"><?= esc(t('Save')) ?></button>
        <a href="<?= esc(url('users')) ?>" class="btn btn-ghost"><?= esc(t('Cancel')) ?></a>
        <span class="form-meta push-right"><?= esc(t('Last login') . ': ' . format_datetime($target['last_login_at'])) ?></span>
        <button type="submit" name="action" value="delete" class="btn btn-danger"
                data-confirm="<?= esc(t('Really delete user {name}?', ['name' => $target['name']])) ?>"><?= esc(t('Delete user')) ?></button>
    </div>
</form>
<?= $this->endSection() ?>
