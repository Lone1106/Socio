<?php
/**
 * Add a user (administrator or read-only).
 *
 * @var array $errors
 * @var array $v            values entered
 * @var array $roleOptions  role => label
 */

use App\Libraries\Auth;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<form method="post" class="card card-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">

    <?= form_section_start(t('Account'), t('The new user receives login codes at this address.'), 3) ?>
        <?= form_field('name', ['label' => t('Name'), 'type' => 'text', 'required' => true], $v['name'], $errors['name'] ?? null) ?>
        <?= form_field('email', ['label' => t('E-mail'), 'type' => 'email', 'required' => true], $v['email'], $errors['email'] ?? null) ?>
        <?= form_field('role', ['label' => t('Role'), 'type' => 'select', 'options' => $roleOptions, 'required' => true,
            'help' => t('Read-only users can view members but not change anything, export or see settings.')], $v['role'], $errors['role'] ?? null) ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Login data'), t('At least {min} characters.', ['min' => Auth::MIN_PASSWORD_LENGTH]), 3) ?>
        <?= form_field('password', ['label' => t('Initial password'), 'type' => 'password', 'required' => true], '', $errors['password'] ?? null) ?>
        <?= form_field('password_confirm', ['label' => t('Repeat password'), 'type' => 'password', 'required' => true], '') ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Confirmation'), '', 3) ?>
        <?= form_field('current_password', ['label' => t('Your current password'), 'type' => 'password', 'required' => true], '', $errors['current_password'] ?? null) ?>
    <?= form_section_end() ?>

    <div class="form-actions bar">
        <button type="submit" class="btn btn-primary"><?= esc(t('Add user')) ?></button>
        <a href="<?= esc(url('users')) ?>" class="btn btn-ghost"><?= esc(t('Cancel')) ?></a>
    </div>
</form>
<?= $this->endSection() ?>
