<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

$me = current_user();
$errors = [];
$codeError = null;
$v = ['name' => $me['name'], 'email' => $me['email']];

// A new e-mail address only takes effect after it was confirmed with a code sent to it: it receives the login codes,
// so a typo would lock the user out. The pending change is kept in the session.
$pending = $_SESSION['email_change'] ?? null;
if ($pending && ((int)$pending['user_id'] !== (int)$me['id'] || (int)$pending['expires'] < time())) {
    unset($_SESSION['email_change']);
    $pending = null;
}

/** Is the address used by another user? */
$emailTaken = function (string $email) use ($me): bool {
    $st = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id != ?');
    $st->execute([$email, $me['id']]);
    return (bool)$st->fetchColumn();
};

if (is_post()) {
    $action = post('action');

    if ($action === 'cancel_email') {
        unset($_SESSION['email_change']);
        redirect('account');
    }

    if ($action === 'confirm_email' && $pending) {
        $code = preg_replace('/\D/', '', post('code'));
        if (preg_match('/^\d{6}$/', $code) && password_verify($code, $pending['hash'])) {
            unset($_SESSION['email_change']);
            if ($emailTaken($pending['email'])) {
                flash('error', t('This e-mail is already used by another administrator.'));
            } else {
                db()->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$pending['email'], $me['id']]);
                flash('success', t('Your e-mail address has been changed to {email}.', ['email' => $pending['email']]));
            }
            redirect('account');
        }
        $pending['attempts'] = (int)$pending['attempts'] + 1;
        $left = CODE_MAX_ATTEMPTS - $pending['attempts'];
        if ($left <= 0) {
            unset($_SESSION['email_change']);
            flash('error', t('Too many wrong codes. Your e-mail address was not changed.'));
            redirect('account');
        }
        $_SESSION['email_change'] = $pending;
        $codeError = t('Invalid code. {left} attempt(s) left.', ['left' => $left]);
    }

    if ($action === 'save') {
        $v = ['name' => post('name'), 'email' => mb_strtolower(post('email'))];
        $new = (string)($_POST['new_password'] ?? '');

        if (!verify_current_password((string)($_POST['current_password'] ?? ''))) {
            $errors['current_password'] = t('Your current password is incorrect.');
        }
        if ($v['name'] === '' || mb_strlen($v['name']) > 120) $errors['name'] = t('Please enter a name.');
        if (!valid_email($v['email'])) {
            $errors['email'] = t('Please enter a valid e-mail address.');
        } elseif ($emailTaken($v['email'])) {
            $errors['email'] = t('This e-mail is already used by another administrator.');
        }
        if ($new !== '' && ($p = password_problem($new, (string)($_POST['new_password_confirm'] ?? '')))) {
            $errors['new_password'] = $p;
        }
        // Confirmation codes are limited like login codes, so the form can't be used to send e-mails in bulk
        if (!isset($errors['email']) && $v['email'] !== mb_strtolower($me['email'])) {
            $wait = CODE_RESEND_WAIT - (time() - (int)($_SESSION['email_change_sent'] ?? 0));
            if ((int)($_SESSION['email_change_sends'] ?? 0) >= CODE_MAX_SENDS) {
                $errors['email'] = t('Too many codes requested. Please sign out and in again to change your e-mail address.');
            } elseif ($wait > 0) {
                $errors['email'] = t('Please wait {seconds} seconds before requesting a new code.', ['seconds' => $wait]);
            }
        }

        if (!$errors) {
            db()->prepare('UPDATE users SET name = ? WHERE id = ?')->execute([$v['name'], $me['id']]);
            if ($new !== '') {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
                // New session ID; other sessions of this account are invalidated via the password fingerprint
                session_regenerate_id(true);
                $_SESSION['pwfp'] = password_fingerprint(find_user((int)$me['id']));
            }
            flash('success', t('Your account has been updated.'));

            if ($v['email'] !== mb_strtolower($me['email'])) {
                $code = random_code();
                $_SESSION['email_change_sent'] = time();
                $_SESSION['email_change_sends'] = (int)($_SESSION['email_change_sends'] ?? 0) + 1;
                try {
                    send_mail($v['email'], t('Confirm your new e-mail address for {club}', ['club' => club_name()]), [
                        'title'    => t('Confirm your new e-mail address'),
                        'greeting' => t('Hello {name},', ['name' => $v['name']]),
                        'lines'    => [t('please enter the following code under "My account" in the member management of {club} to confirm this address:', ['club' => club_name()])],
                        'code'     => $code,
                        'after'    => [t('The code is valid for {minutes} minutes and can only be used once.', ['minutes' => intdiv(CODE_TTL, 60)])],
                        'note'     => t('If you did not request this, you can ignore this e-mail.'),
                    ]);
                    $_SESSION['email_change'] = ['user_id' => (int)$me['id'], 'email' => $v['email'],
                        'hash' => password_hash($code, PASSWORD_DEFAULT), 'expires' => time() + CODE_TTL, 'attempts' => 0];
                    flash('info', t('We sent a code to {email}. Your new e-mail address takes effect once you have entered it.', ['email' => $v['email']]));
                } catch (Throwable $ex) {
                    log_error('Sending e-mail confirmation code failed', $ex);
                    flash('error', t('The confirmation code could not be sent to {email}. Your e-mail address was not changed.', ['email' => $v['email']]));
                }
            }
            redirect('account');
        }
    }
}

layout_header(t('My account'), 'account');
?>
<?php if ($pending): ?>
    <form method="post" class="card card-form" aria-labelledby="confirm-email-title">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="confirm_email">
        <h2 id="confirm-email-title"><?= e(t('Confirm your new e-mail address')) ?></h2>
        <p class="muted" id="email-code-hint"><?= t('We sent a 6-digit code to {email}. It is valid for {minutes} minutes.', [
            'email' => '<strong>' . e($pending['email']) . '</strong>', 'minutes' => intdiv(CODE_TTL, 60)]) ?></p>
        <?php if ($codeError): ?><div class="alert alert-error" role="alert" id="email-code-error"><?= e($codeError) ?></div><?php endif; ?>
        <div class="field">
            <label for="email-code"><?= e(t('Code')) ?></label>
            <input id="email-code" name="code" class="code-input" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" required
                   autocomplete="one-time-code" placeholder="000000"
                   aria-describedby="email-code-hint<?= $codeError ? ' email-code-error' : '' ?>"<?= $codeError ? ' aria-invalid="true"' : '' ?>>
        </div>
        <div class="form-actions bar">
            <button type="submit" class="btn btn-primary"><?= e(t('Confirm e-mail address')) ?></button>
            <button type="submit" form="cancel-email" class="btn btn-ghost"><?= e(t('Cancel')) ?></button>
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

    <?php form_section_start(t('Account'), t('Your name and the address for login codes. A new address must be confirmed with a code sent to it.')); ?>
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
