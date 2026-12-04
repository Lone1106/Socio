<?php
/**
 * The signed-in user's account: name, e-mail address (confirmed with a code), password.
 *
 * @var array|null  $pending    e-mail change waiting for its code
 * @var string|null $codeError
 * @var array       $errors
 * @var array       $v          values shown in the form
 */

use App\Libraries\Auth;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<?php if ($pending): ?>
    <form method="post" class="card card-form" aria-labelledby="confirm-email-title">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="confirm_email">
        <h2 id="confirm-email-title"><?= esc(t('Confirm your new e-mail address')) ?></h2>
        <p class="muted" id="email-code-hint"><?= t('We sent a 6-digit code to {email}. It is valid for {minutes} minutes.', [
            'email' => '<strong>' . esc($pending['email']) . '</strong>', 'minutes' => intdiv(Auth::CODE_TTL, 60)]) ?></p>
        <?php if ($codeError): ?><div class="alert alert-error" role="alert" id="email-code-error"><?= esc($codeError) ?></div><?php endif; ?>
        <div class="field">
            <label for="email-code"><?= esc(t('Code')) ?></label>
            <input id="email-code" name="code" class="code-input" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" required
                   autocomplete="one-time-code" placeholder="000000"
                   aria-describedby="email-code-hint<?= $codeError ? ' email-code-error' : '' ?>"<?= $codeError ? ' aria-invalid="true"' : '' ?>>
        </div>
        <div class="form-actions bar">
            <button type="submit" class="btn btn-primary"><?= esc(t('Confirm e-mail address')) ?></button>
            <button type="submit" form="cancel-email" class="btn btn-ghost"><?= esc(t('Cancel')) ?></button>
        </div>
    </form>
    <form method="post" id="cancel-email" hidden>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="cancel_email">
    </form>
<?php endif; ?>

<form method="post" class="card card-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">

    <?= form_section_start(t('Account'), t('A new address must be confirmed with a code sent to it.')) ?>
        <?= form_field('name', ['label' => t('Name'), 'type' => 'text', 'required' => true], $v['name'], $errors['name'] ?? null) ?>
        <?= form_field('email', ['label' => t('E-mail'), 'type' => 'email', 'required' => true], $v['email'], $errors['email'] ?? null) ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Change password'), t('Leave empty to keep your current password.')) ?>
        <?= form_field('new_password', ['label' => t('New password'), 'type' => 'password', 'help' => t('At least {min} characters.', ['min' => Auth::MIN_PASSWORD_LENGTH])], '', $errors['new_password'] ?? null) ?>
        <?= form_field('new_password_confirm', ['label' => t('Repeat new password'), 'type' => 'password'], '') ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Confirmation')) ?>
        <?= form_field('current_password', ['label' => t('Current password'), 'type' => 'password', 'required' => true], '', $errors['current_password'] ?? null) ?>
    <?= form_section_end() ?>

    <div class="form-actions bar"><button type="submit" class="btn btn-primary"><?= esc(t('Save changes')) ?></button></div>
</form>
<?= $this->endSection() ?>
