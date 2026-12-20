<?php
/**
 * @var string      $email  masked address the code was sent to
 * @var string|null $error
 */

use App\Libraries\Auth;

?>
<?= $this->extend('layouts/auth') ?>
<?= $this->section('content') ?>
<p class="muted" id="code-hint"><?= t('We sent a 6-digit code to {email}. It is valid for {minutes} minutes.', [
    'email' => '<strong>' . esc($email) . '</strong>', 'minutes' => intdiv(Auth::CODE_TTL, 60)]) ?></p>
<?php if (ENVIRONMENT === 'development' && ! test_mode()): // a test version sends no e-mails: the code shows on the page ?>
    <div class="alert alert-info">DDEV: <code>ddev launch -m</code> → Mailpit</div>
<?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert" id="code-error"><?= esc($error) ?></div><?php endif; ?>
<form method="post" data-test-allowed class="stack">
    <?= csrf_field() ?>
    <div class="field">
        <label for="code"><?= esc(t('Login code')) ?></label>
        <input id="code" name="code" class="code-input" aria-describedby="code-hint<?= $error ? ' code-error' : '' ?>"<?= $error ? ' aria-invalid="true"' : '' ?> inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
               autocomplete="one-time-code" required autofocus placeholder="000000">
    </div>
    <button type="submit" class="btn btn-primary btn-block"><?= esc(t('Sign in')) ?></button>
</form>
<div class="row-between small mt auth-links">
    <form method="post" data-test-allowed>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resend">
        <button type="submit" class="link-button"><?= esc(t('Send new code')) ?></button>
    </form>
    <a href="<?= esc(url('login')) ?>"><?= esc(t('Back to sign in')) ?></a>
</div>
<?= $this->endSection() ?>
