<?php
/**
 * @var bool                  $setupReady  a setup password is set in .env
 * @var array<string, string> $errors
 * @var array<string, string> $v           values entered
 */

use App\Libraries\Auth;

?>
<?= $this->extend('layouts/auth') ?>
<?= $this->section('content') ?>
<nav class="lang-switch small" aria-label="<?= esc(t('Language')) ?>">
    <?php foreach (LANGUAGES as $code => $label): ?>
        <a href="<?= esc(url('setup', ['lang' => $code])) ?>" lang="<?= esc($code) ?>" hreflang="<?= esc($code) ?>"<?= ui_lang() === $code ? ' aria-current="true"' : '' ?>><?= esc($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php if (! $setupReady): ?>
    <div class="alert alert-info" role="status">
        <?= t('To start the setup, enter a setup password (at least {min} characters) as {key} in the file {file} on the server, then reload this page.', [
            'min' => Auth::MIN_PASSWORD_LENGTH, 'key' => '<code>socio.setupPassword</code>', 'file' => '<code>.env</code>']) ?>
    </div>
<?php else: ?>
<p class="muted"><?= esc(t('Create the club and the first administrator account. Sign-in requires a code sent by e-mail, so make sure the address is reachable.')) ?></p>
<?php if (isset($errors['encryption_key'])): ?>
    <div class="alert alert-error" role="alert">
        <p><?= t('The encryption key could not be written to {file}. Add this line to {file} on the server, then submit the form again:', ['file' => '<code>.env</code>']) ?></p>
        <p><code><?= esc($errors['encryption_key']) ?></code></p>
        <p><?= esc(t('Keep a copy of .env in a safe place: without this key, stored IBANs are lost.')) ?></p>
    </div>
<?php endif; ?>
<form method="post" data-test-allowed class="stack">
    <?= csrf_field() ?>
    <?= form_field('setup_password', ['label' => t('Setup password'), 'type' => 'password', 'required' => true,
        'help' => t('As entered in .env on the server.')], '', $errors['setup_password'] ?? null) ?>
    <?= form_field('club_name', ['label' => t('Club name'), 'type' => 'text', 'required' => true], $v['club_name'], $errors['club_name'] ?? null) ?>
    <?= form_field('language', ['label' => t('Language'), 'type' => 'select', 'options' => LANGUAGES, 'option_lang' => ['en' => 'en', 'de' => 'de'], 'required' => true], $v['language'], $errors['language'] ?? null) ?>
    <?= form_field('name', ['label' => t('Your name'), 'type' => 'text', 'required' => true], $v['name'], $errors['name'] ?? null) ?>
    <?= form_field('email', ['label' => t('E-mail'), 'type' => 'email', 'required' => true], $v['email'], $errors['email'] ?? null) ?>
    <?= form_field('password', ['label' => t('Password'), 'type' => 'password', 'required' => true, 'help' => t('At least {min} characters.', ['min' => Auth::MIN_PASSWORD_LENGTH])], '', $errors['password'] ?? null) ?>
    <?= form_field('password_confirm', ['label' => t('Repeat password'), 'type' => 'password', 'required' => true], '') ?>
    <button type="submit" class="btn btn-primary btn-block"><?= esc(t('Create administrator')) ?></button>
</form>
<?php endif; ?>
<?= $this->endSection() ?>
