<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Logo;
use App\Libraries\Theme;
use App\Models\AuditModel;
use App\Models\MemberModel;
use App\Models\SettingModel;
use Config\Socio;
use RuntimeException;
use Throwable;

/** Settings: club, data protection, legal notices, logo; test e-mail and backup. */
class Settings extends BaseController
{
    public function index()
    {
        $errors = [];

        if ($this->isPost()) {
            $action = post('action');
            if ($action === 'general') {
                $errors = $this->saveGeneral();
                if (! $errors) {
                    flash('success', t('Settings saved.'));

                    return $this->redirectTo('settings');
                }
            }
            if ($action === 'backup') {
                if ($this->auth->verifyCurrentPassword(post_raw('backup_password'))) {
                    return $this->backup();
                }
                $errors['backup_password'] = t('Your current password is incorrect.');
            }
            if ($action === 'test_mail') {
                $this->testMail();

                return $this->redirectTo('settings');
            }
        }

        $mailer = service('mailer');
        $email  = config('Email');

        return view('pages/settings', [
            'title'     => t('Settings'),
            'active'    => 'settings',
            'errors'    => $errors,
            'values'    => $this->formValues(),
            'logo'      => logo_url(),
            'transport' => config(Socio::class)->testMode ? t('Test version – e-mails are not sent') : ($mailer->transport() === 'smtp'
                ? 'SMTP · ' . ($email->SMTPHost ?: '–') . ':' . $email->SMTPPort . ' · ' . ($email->SMTPCrypto !== '' ? strtoupper($email->SMTPCrypto) : t('unencrypted'))
                : t('PHP mail() function')),
            'sender'    => $mailer->fromName() . ' <' . $mailer->fromAddress() . '>',
        ]);
    }

    /** Values shown in the form: as entered after a failed save, otherwise as stored. */
    private function formValues(): array
    {
        $stored = ['club_name' => setting('club_name'), 'language' => ui_lang(), 'primary_color' => setting('primary_color', Theme::DEFAULT_COLOR),
            'retention_years' => setting('retention_years', '2')];
        foreach (array_keys(LEGAL_LINKS) as $key) {
            $stored[$key] = setting($key);
        }
        if (! $this->isPost() || post('action') !== 'general') {
            return $stored;
        }
        foreach ($stored as $key => &$value) {
            $value = $this->request->getPost($key) !== null ? post($key) : $value;
        }

        return $stored;
    }

    /** Validate and store the general settings. Returns the errors (empty if saved). */
    private function saveGeneral(): array
    {
        $input = $this->request->getPost(['club_name', 'primary_color', 'language', 'retention_years', ...array_keys(LEGAL_LINKS)]);
        $input = array_map(static fn ($v) => trim((string) $v), $input);
        $rules = [
            'club_name'       => ['rules' => 'required|max_length[120]', 'errors' => array_fill_keys(['required', 'max_length'],
                t('Please enter a club name (max. 120 characters).'))],
            // Any colour works: Theme::accentColors() uses it at a fixed lightness, so text stays readable
            'primary_color'   => ['rules' => 'hex_color', 'errors' => ['hex_color' => t('Invalid colour.')]],
            'language'        => ['rules' => 'in_list[' . implode(',', array_keys(LANGUAGES)) . ']', 'errors' => ['in_list' => t('Invalid selection.')]],
            'retention_years' => ['rules' => 'in_list[' . implode(',', array_keys(MemberModel::RETENTION_OPTIONS)) . ']', 'errors' => ['in_list' => t('Invalid selection.')]],
        ];
        // Links to the club's imprint and privacy policy (shown on the login page)
        foreach (array_keys(LEGAL_LINKS) as $key) {
            $rules[$key] = ['rules' => 'permit_empty|max_length[500]|valid_url_strict', 'errors' => array_fill_keys(['max_length', 'valid_url_strict'],
                t('Please enter a complete web address starting with https://'))];
        }
        $logoFile = $this->request->getFile('logo');
        $errors   = $this->validationErrors($input, $rules);
        if ($logoRules = Logo::rules($logoFile)) {
            $errors += $this->uploadErrors($logoRules);
        }
        if ($errors) {
            return $errors;
        }
        $newLogo = $logoRules ? Logo::store($logoFile) : null;
        if ($logoRules && $newLogo === null) {
            return ['logo' => t('Could not store the uploaded file. Is the uploads/ folder writable?')];
        }

        $new = ['club_name' => $input['club_name'], 'primary_color' => strtolower($input['primary_color']), 'language' => $input['language'],
            'retention_years' => $input['retention_years']] + array_intersect_key($input, LEGAL_LINKS);
        $old = array_map(static fn ($k) => setting($k, $k === 'retention_years' ? '2' : ''), array_combine(array_keys($new), array_keys($new)));
        $oldLogo  = setting('logo');
        $settings = model(SettingModel::class);
        foreach ($new as $key => $value) {
            $settings->store($key, $value);
        }
        $diff = AuditModel::diff($old, $new, array_keys($new));
        if ($newLogo || (post('remove_logo') === '1' && $oldLogo !== '')) {
            Logo::replace($newLogo);
            $diff['logo'] = [$oldLogo !== '' ? t('previous logo') : '', $newLogo ? t('new logo') : ''];
        }
        if ($diff) {
            audit('settings.updated', null, null, null, $diff);
        }

        return [];
    }

    private function testMail(): void
    {
        $user = $this->auth->user();

        try {
            service('mailer')->send($user['email'], t('Test e-mail from {club}', ['club' => club_name()]), [
                'title'    => t('Test e-mail'),
                'greeting' => t('Hello {name},', ['name' => $user['name']]),
                'lines'    => [t('this is a test e-mail. If you can read it, the mail configuration works.')],
            ]);
            flash('success', t('Test e-mail sent to {email}.', ['email' => $user['email']]));
        } catch (Throwable $ex) {
            log_error('Test mail failed', $ex);
            // Only show technical details in development – they may contain server internals
            flash('error', t('Sending failed.') . (ENVIRONMENT === 'development' ? ' ' . $ex->getMessage() : ' ' . t('Details have been written to the error log.')));
        }
    }

    /**
     * Database backup: a consistent copy of the SQLite database, sent as a download. The copy is created with
     * VACUUM INTO (safe while the app is in use) and deleted right after sending – also when the download is aborted.
     */
    private function backup()
    {
        $tmp = config(Socio::class)->dataDir() . '/backup-' . bin2hex(random_bytes(8)) . '.sqlite';
        // The copy contains all personal data: delete it in any case
        ignore_user_abort(true);
        register_shutdown_function(static function () use ($tmp): void {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        });

        try {
            db_connect()->query('VACUUM INTO ?', [$tmp]);
        } catch (Throwable $ex) {
            // Very old SQLite without VACUUM INTO → plain file copy
            if (! copy(config(Socio::class)->databasePath(), $tmp)) {
                throw new RuntimeException('Backup failed: ' . $ex->getMessage());
            }
        }
        audit('backup.downloaded');

        return $this->response->download($tmp, null)
            ->setFileName(club_file_name() . '-backup-' . date('Y-m-d-His') . '.sqlite')
            ->setContentType('application/vnd.sqlite3');
    }
}
