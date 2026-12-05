<?php
/**
 * Settings.
 *
 * @var array       $errors
 * @var array       $values     values to show: as entered after a failed save, otherwise as stored
 * @var string|null $logo       logo address
 * @var string      $transport  mail transport for display
 * @var string      $sender     sender for display
 */

use App\Libraries\Logo;
use App\Models\MemberModel;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<form method="post" enctype="multipart/form-data" class="card card-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="general">

    <?= form_section_start(t('Club')) ?>
        <?= form_field('club_name', ['label' => t('Club name'), 'type' => 'text', 'required' => true, 'span' => 12], $values['club_name'], $errors['club_name'] ?? null) ?>
        <?= form_field('language', ['label' => t('Language'), 'type' => 'select', 'options' => LANGUAGES, 'option_lang' => ['en' => 'en', 'de' => 'de'], 'required' => true, 'span' => 6], $values['language'], $errors['language'] ?? null) ?>
        <?= form_field('primary_color', ['label' => t('Accent colour'), 'type' => 'color', 'span' => 6], $values['primary_color'], $errors['primary_color'] ?? null) ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Data protection')) ?>
        <?= form_field('retention_years', ['label' => t('Retention period'), 'type' => 'select', 'span' => 6,
            'options' => array_map('t', MemberModel::RETENTION_OPTIONS) ,
            'help' => t('After this time (counted from the exit date) former members are listed on the dashboard for anonymisation. Check legal retention periods, e.g. for tax records.')],
            $values['retention_years'], $errors['retention_years'] ?? null) ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Legal notices'), t('Links to the imprint and privacy policy, e.g. on your website. Shown on the login page. Leave empty to hide a link.')) ?>
        <?php foreach (LEGAL_LINKS as $key => $label): ?>
            <?= form_field($key, ['label' => t($label), 'type' => 'url', 'span' => 12, 'placeholder' => 'https://'], $values[$key], $errors[$key] ?? null) ?>
        <?php endforeach; ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Logo'), t('Shown in the sidebar, on the login page and as the icon in the browser tab.')) ?>
        <div class="field span-12<?= isset($errors['logo']) ? ' has-error' : '' ?>">
            <div class="logo-field">
                <?php $initial = '<span class="brand-initial">' . esc(mb_strtoupper(mb_substr(club_name(), 0, 1))) . '</span>'; ?>
                <div class="upload-preview-frame">
                    <div class="logo-preview" data-upload-preview>
                        <?= $logo ? '<img src="' . esc($logo) . '" alt="' . esc(t('Current logo')) . '">' : $initial ?>
                    </div>
                    <?php /* Shown after "remove": the sidebar shows the initial instead of a logo */ ?>
                    <template data-upload-empty><?= $initial ?></template>
                    <?= upload_remove_button(t('Remove current logo'), $logo ? 'remove_logo' : null) ?>
                </div>
                <label class="dropzone" data-dropzone>
                    <input type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp" class="visually-hidden" aria-describedby="logo-hint<?= isset($errors['logo']) ? ' logo-error' : '' ?>">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 16V4m0 0l-4 4m4-4l4 4"/><path d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2"/>
                    </svg>
                    <span class="dz-title"><strong><?= esc(t('Click to upload')) ?></strong> <?= esc(t('or drag and drop')) ?></span>
                    <span class="dz-hint" id="logo-hint"><?= esc(t('PNG, JPG, GIF or WebP · max. {size} · square works best', ['size' => Logo::maxLabel()])) ?></span>
                    <span class="dz-file" data-filename aria-live="polite"></span>
                </label>
            </div>
            <?php if (isset($errors['logo'])): ?><div class="error" id="logo-error" role="alert"><?= esc($errors['logo']) ?></div><?php endif; ?>
        </div>
    <?= form_section_end() ?>

    <div class="form-actions bar"><button type="submit" class="btn btn-primary"><?= esc(t('Save')) ?></button></div>
</form>

<details class="card card-form collapsible">
    <summary><h2><?= esc(t('E-mail')) ?></h2><?= icon('chevron-right', 'collapsible-icon') ?></summary>
    <p class="muted small"><?= t('The mail server is configured in the file {file} on the server (see {sample}).', [
        'file' => '<code>.env</code>', 'sample' => '<code>.env.example</code>']) ?></p>
    <dl class="info-list">
        <dt><?= esc(t('Transport')) ?></dt>
        <dd><?= esc($transport) ?></dd>
        <dt><?= esc(t('Sender')) ?></dt>
        <dd><?= esc($sender) ?></dd>
        <dt><?= esc(t('Error log')) ?></dt>
        <dd><code><?= esc('writable/logs/') ?></code> <span class="muted small">– <?= esc(t('readable via SFTP/FTP only, not via the web')) ?></span></dd>
    </dl>
    <form method="post" class="form-actions">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test_mail">
        <button type="submit" class="btn"><?= esc(t('Send test e-mail to me')) ?></button>
    </form>
</details>
<details class="card card-form collapsible"<?= isset($errors['backup_password']) ? ' open' : '' ?>>
    <summary><h2><?= esc(t('Backup')) ?></h2><?= icon('chevron-right', 'collapsible-icon') ?></summary>
<form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="backup">
    <?= form_section_start('', t('Download a complete copy of the database (all members, users, settings and the change log). Store it securely – it contains personal data.')) ?>
        <p class="help span-12 field"><?= t('IBANs in the backup are encrypted. To restore them you also need the encryption key ({key} in {file}) – keep a copy of it in a safe place, separate from the backups.', ['key' => '<code>encryption.key</code>', 'file' => '<code>.env</code>']) ?></p>
        <?= form_field('backup_password', ['label' => t('Your current password'), 'type' => 'password', 'required' => true],
            '', $errors['backup_password'] ?? null) ?>
    <?= form_section_end() ?>
    <div class="form-actions bar"><button type="submit" class="btn"><?= esc(t('Download backup')) ?></button></div>
</form>
</details>
<?= $this->endSection() ?>
