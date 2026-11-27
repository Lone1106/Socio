<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

if (current_user()) {
    redirect('dashboard');
}

$error = null;
$email = '';

if (is_post()) {
    $email = mb_strtolower(post('email'));
    $result = attempt_login($email, (string)($_POST['password'] ?? ''));

    if (is_array($result)) {
        clear_pending_login();
        try {
            send_login_code($result);
            redirect('verify');
        } catch (Throwable $ex) {
            log_error('Sending login code failed', $ex);
            $error = t('The login code could not be sent by e-mail. Please check the mail configuration or contact your administrator.');
        }
    } else {
        $error = $result;
    }
}

auth_header(t('Sign in'));
?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="stack">
    <?= csrf_field() ?>
    <div class="field">
        <label for="email"><?= e(t('E-mail')) ?></label>
        <input id="email" type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username">
    </div>
    <div class="field">
        <label for="password"><?= e(t('Password')) ?></label>
        <input id="password" type="password" name="password" required autocomplete="current-password">
    </div>
    <button type="submit" class="btn btn-primary btn-block"><?= e(t('Continue')) ?></button>
</form>
<?php auth_footer();
