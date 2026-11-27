<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

$errors = [];

if (is_post()) {
    $action = post('action');

    if ($action === 'general') {
        $name = post('club_name');
        $color = post('primary_color');
        $language = post('language');
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['club_name'] = t('Please enter a club name (max. 120 characters).');
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $errors['primary_color'] = t('Invalid colour.');
        } elseif (($ratio = contrast_ratio($color, '#ffffff')) < 4.5) {
            // Buttons use white text on the accent colour – keep it readable (WCAG AA)
            $errors['primary_color'] = t('This colour is too light: white text on it has a contrast of only {ratio}:1 (at least 4.5:1 is required). Please choose a darker colour.',
                ['ratio' => number_format($ratio, 1)]);
        }
        if (!isset(LANGUAGES[$language])) {
            $errors['language'] = t('Invalid selection.');
        }

        $retention = post('retention_years');
        if (!isset(RETENTION_OPTIONS[$retention])) {
            $errors['retention_years'] = t('Invalid selection.');
        }

        [$newLogo, $logoError] = store_logo_upload($_FILES['logo'] ?? null);
        if ($logoError) {
            $errors['logo'] = $logoError;
        }

        if (!$errors) {
            $new = ['club_name' => $name, 'primary_color' => strtolower($color), 'language' => $language, 'retention_years' => $retention];
            $old = array_map(fn($k) => setting($k, $k === 'retention_years' ? '2' : ''), array_combine(array_keys($new), array_keys($new)));
            $oldLogo = setting('logo');
            foreach ($new as $key => $value) {
                set_setting($key, $value);
            }
            $diff = audit_diff($old, $new, array_keys($new));
            if ($newLogo || (post('remove_logo') === '1' && $oldLogo !== '')) {
                replace_logo($newLogo);
                $diff['logo'] = [$oldLogo !== '' ? t('previous logo') : '', $newLogo ? t('new logo') : ''];
            }
            if ($diff) {
                audit('settings.updated', null, null, null, $diff);
            }
            flash('success', t('Settings saved.'));
            redirect('settings');
        }
        if ($newLogo) {
            delete_logo_file($newLogo); // other fields invalid → don't keep the uploaded file
        }
    }

    if ($action === 'backup') {
        if (!verify_current_password((string)($_POST['backup_password'] ?? ''))) {
            $errors['backup_password'] = t('Your current password is incorrect.');
        } else {
            send_database_backup();
        }
    }

    if ($action === 'test_mail') {
        $user = current_user();
        try {
            send_mail($user['email'], t('Test e-mail from {club}', ['club' => club_name()]), [
                'title'    => t('Test e-mail'),
                'greeting' => t('Hello {name},', ['name' => $user['name']]),
                'lines'    => [t('this is a test e-mail. If you can read it, the mail configuration works.')],
            ]);
            flash('success', t('Test e-mail sent to {email}.', ['email' => $user['email']]));
        } catch (Throwable $ex) {
            log_error('Test mail failed', $ex);
            // Only show technical details in development – they may contain server internals
            flash('error', t('Sending failed.') . (IS_DEV ? ' ' . $ex->getMessage() : ' ' . t('Details have been written to the error log.')));
        }
        redirect('settings');
    }
}

$val = fn(string $k, string $default = '') => is_post() && isset($_POST[$k]) ? post($k) : setting($k, $default);
$logo = logo_url();

layout_header(t('Settings'), 'settings');
?>
<form method="post" enctype="multipart/form-data" class="card card-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="general">

    <?php form_section_start(t('Club'), t('Club name, language and accent colour.')); ?>
        <?php form_field('club_name', ['label' => t('Club name'), 'type' => 'text', 'required' => true, 'span' => 12], $val('club_name'), $errors['club_name'] ?? null); ?>
        <?php form_field('language', ['label' => t('Language'), 'type' => 'select', 'options' => LANGUAGES, 'option_lang' => ['en' => 'en', 'de' => 'de'], 'required' => true, 'span' => 6], $val('language', lang()), $errors['language'] ?? null); ?>
        <?php form_field('primary_color', ['label' => t('Accent colour'), 'type' => 'color', 'span' => 6], $val('primary_color', DEFAULT_COLOR), $errors['primary_color'] ?? null); ?>
    <?php form_section_end(); ?>

    <?php form_section_start(t('Data protection'), t('How long data of former members is kept.')); ?>
        <?php form_field('retention_years', ['label' => t('Retention period'), 'type' => 'select', 'span' => 6,
            'options' => array_map('t', RETENTION_OPTIONS) ,
            'help' => t('After this time (counted from the exit date) former members are listed on the dashboard for anonymisation. Check legal retention periods, e.g. for tax records.')],
            $val('retention_years', '2'), $errors['retention_years'] ?? null); ?>
    <?php form_section_end(); ?>

    <?php form_section_start(t('Logo'), t('Shown in the sidebar and on the login page.')); ?>
        <div class="field span-12<?= isset($errors['logo']) ? ' has-error' : '' ?>">
            <div class="logo-field">
                <div class="logo-preview" data-logo-preview>
                    <?php if ($logo): ?>
                        <img src="<?= e($logo) ?>" alt="<?= e(t('Current logo')) ?>">
                    <?php else: ?>
                        <span class="brand-initial"><?= e(mb_strtoupper(mb_substr(club_name(), 0, 1))) ?></span>
                    <?php endif; ?>
                </div>
                <label class="dropzone" data-dropzone>
                    <input type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp" class="visually-hidden" aria-describedby="logo-hint<?= isset($errors['logo']) ? ' logo-error' : '' ?>">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 16V4m0 0l-4 4m4-4l4 4"/><path d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2"/>
                    </svg>
                    <span class="dz-title"><strong><?= e(t('Click to upload')) ?></strong> <?= e(t('or drag and drop')) ?></span>
                    <span class="dz-hint" id="logo-hint"><?= e(t('PNG, JPG, GIF or WebP · max. 2 MB · square works best')) ?></span>
                    <span class="dz-file" data-filename aria-live="polite"></span>
                </label>
            </div>
            <?php if ($logo): ?>
                <label class="checkbox remove-logo"><input type="checkbox" name="remove_logo" value="1" data-remove-logo> <?= e(t('Remove current logo')) ?></label>
            <?php endif; ?>
            <?php if (isset($errors['logo'])): ?><div class="error" id="logo-error" role="alert"><?= e($errors['logo']) ?></div><?php endif; ?>
        </div>
    <?php form_section_end(); ?>

    <div class="form-actions bar"><button type="submit" class="btn btn-primary"><?= e(t('Save')) ?></button></div>
</form>

<section class="card card-form">
    <h2><?= e(t('E-mail')) ?></h2>
    <p class="muted small"><?= t('The mail server is configured in the file {file} on the server (see {sample}).', [
        'file' => '<code>config.php</code>', 'sample' => '<code>config.sample.php</code>']) ?></p>
    <dl class="info-list">
        <dt><?= e(t('Transport')) ?></dt>
        <dd><?= mail_transport() === 'smtp'
                ? e('SMTP · ' . config('mail.smtp.host', '–') . ':' . config('mail.smtp.port', 587) . ' · ' . strtoupper((string)config('mail.smtp.encryption', 'tls')))
                : e(t('PHP mail() function')) ?></dd>
        <dt><?= e(t('Sender')) ?></dt>
        <dd><?= e(mail_from_name() . ' <' . mail_from_address() . '>') ?></dd>
        <dt><?= e(t('Error log')) ?></dt>
        <dd><code><?= e(log_dir_display()) ?></code> <span class="muted small">– <?= e(t('readable via SFTP/FTP only, not via the web')) ?></span></dd>
    </dl>
    <form method="post" class="form-actions">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test_mail">
        <button type="submit" class="btn"><?= e(t('Send test e-mail to me')) ?></button>
    </form>
</section>
<form method="post" class="card card-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="backup">
    <?php form_section_start(t('Backup'), t('Download a complete copy of the database (all members, users, settings and the change log). Store it securely – it contains personal data.')); ?>
        <p class="help span-12 field"><?= e(t('IBANs in the backup are encrypted. To restore them you also need the key file {file} – keep a copy of it in a safe place, separate from the backups.', ['file' => str_replace(APP_ROOT . '/', '', crypto_key_file())])) ?></p>
        <?php form_field('backup_password', ['label' => t('Your current password'), 'type' => 'password', 'required' => true],
            '', $errors['backup_password'] ?? null); ?>
    <?php form_section_end(); ?>
    <div class="form-actions bar"><button type="submit" class="btn"><?= e(t('Download backup')) ?></button></div>
</form>
<?php layout_footer();
