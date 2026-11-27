<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

if (current_user()) {
    redirect('dashboard');
}
if (empty($_SESSION['2fa_uid'])) {
    redirect('login');
}
$user = find_user((int)$_SESSION['2fa_uid']);
if (!$user) {
    clear_pending_login();
    redirect('login');
}

$error = null;

if (is_post()) {
    if (post('action') === 'resend') {
        $wait = CODE_RESEND_WAIT - (time() - (int)($_SESSION['2fa_sent'] ?? 0));
        if (is_locked($user)) {
            clear_pending_login();
            flash('error', login_failed_message());
            redirect('login');
        } elseif ((int)($_SESSION['2fa_sends'] ?? 0) >= CODE_MAX_SENDS) {
            clear_pending_login();
            flash('error', t('Too many codes requested. Please sign in again.'));
            redirect('login');
        } elseif ($wait > 0) {
            flash('error', t('Please wait {seconds} seconds before requesting a new code.', ['seconds' => $wait]));
        } else {
            try {
                send_login_code($user);
                flash('success', t('A new code has been sent.'));
            } catch (Throwable $ex) {
                log_error('Resending login code failed', $ex);
                flash('error', t('The code could not be sent. Please try again later.'));
            }
        }
        redirect('verify');
    }

    $result = verify_login_code(preg_replace('/\D/', '', post('code')));
    if ($result === true) {
        flash('success', t('Welcome back, {name}!', ['name' => $user['name']]));
        redirect('dashboard');
    }
    if (empty($_SESSION['2fa_uid'])) {
        flash('error', $result);
        redirect('login');
    }
    $error = $result;
}

auth_header(t('Enter login code'));
?>
<p class="muted" id="code-hint"><?= t('We sent a 6-digit code to {email}. It is valid for {minutes} minutes.', [
    'email' => '<strong>' . e(mask_email($user['email'])) . '</strong>', 'minutes' => intdiv(CODE_TTL, 60)]) ?></p>
<?php if (IS_DEV): ?>
    <div class="alert alert-info">DDEV: <code>ddev launch -m</code> → Mailpit</div>
<?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert" id="code-error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="stack">
    <?= csrf_field() ?>
    <div class="field">
        <label for="code"><?= e(t('Login code')) ?></label>
        <input id="code" name="code" class="code-input" aria-describedby="code-hint<?= $error ? ' code-error' : '' ?>"<?= $error ? ' aria-invalid="true"' : '' ?> inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
               autocomplete="one-time-code" required autofocus placeholder="000000">
    </div>
    <button type="submit" class="btn btn-primary btn-block"><?= e(t('Sign in')) ?></button>
</form>
<div class="row-between small mt">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resend">
        <button type="submit" class="link-button"><?= e(t('Send new code')) ?></button>
    </form>
    <a href="<?= e(url('login')) ?>"><?= e(t('Back to sign in')) ?></a>
</div>
<?php auth_footer();
