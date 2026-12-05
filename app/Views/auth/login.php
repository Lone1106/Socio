<?php
/**
 * @var string|null $error
 * @var string      $email
 */
?>
<?= $this->extend('layouts/auth') ?>
<?= $this->section('content') ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= esc($error) ?></div><?php endif; ?>
<form method="post" data-test-allowed class="stack" action="<?= esc(url('login')) ?>">
    <?= csrf_field() ?>
    <div class="field">
        <label for="email"><?= esc(t('E-mail')) ?></label>
        <input id="email" type="email" name="email" value="<?= esc($email) ?>" required autofocus autocomplete="username">
    </div>
    <div class="field">
        <label for="password"><?= esc(t('Password')) ?></label>
        <input id="password" type="password" name="password" required autocomplete="current-password">
    </div>
    <button type="submit" class="btn btn-primary btn-block"><?= esc(t('Continue')) ?></button>
</form>
<?php if (test_mode()): // test version: the demo account (README → Test version) ?>
    <p class="small muted test-login-hint">
        <?= esc(t('Test version – administrator: {email}, password {password}', ['email' => 'login@admin.de', 'password' => 'Admin12345'])) ?>
    </p>
<?php endif; ?>
<?= $this->endSection() ?>
