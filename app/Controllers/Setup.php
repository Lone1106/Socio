<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Auth;
use App\Libraries\EncryptionKey;
use App\Models\SettingModel;
use App\Models\UserModel;
use Config\Socio;

/**
 * First-run installer: only reachable while no user exists. Only whoever can edit .env may run it (setup password,
 * socio.setupPassword) – otherwise any visitor could claim a fresh installation (or one whose database went missing,
 * e.g. after changing socio.dataDir without moving socio.sqlite).
 */
class Setup extends BaseController
{
    public function index()
    {
        $users = model(UserModel::class);
        if ($users->total() > 0) {
            return $this->redirectTo('login');
        }
        // Language switch for the setup screen itself (stored in the session until setup is complete)
        if (isset(LANGUAGES[query('lang')])) {
            session()->set('lang', query('lang'));

            return $this->redirectTo('setup');
        }

        $setupPassword = config(Socio::class)->setupPassword;
        $setupReady    = mb_strlen($setupPassword) >= Auth::MIN_PASSWORD_LENGTH;
        $errors        = [];
        $v             = ['club_name' => '', 'name' => '', 'email' => '', 'language' => ui_lang()];

        if ($this->isPost() && $setupReady) {
            $v        = ['club_name' => post('club_name'), 'name' => post('name'), 'email' => mb_strtolower(post('email')), 'language' => post('language')];
            $password = post_raw('password');

            $ip = $this->auth->clientIpKey();
            if ($this->auth->throttleLocked($ip) || ! hash_equals($setupPassword, post_raw('setup_password'))) {
                if (! $this->auth->throttleLocked($ip)) {
                    $this->auth->throttleHit($ip, Auth::IP_MAX_FAILS);
                }
                $errors['setup_password'] = t('The setup password is incorrect. After repeated failed attempts, the setup is blocked for {minutes} minutes.',
                    ['minutes' => intdiv(Auth::LOCK_SECONDS, 60)]);
            }
            $errors += $this->validationErrors($v + ['password' => $password, 'password_confirm' => post_raw('password_confirm')], [
                'club_name' => ['rules' => 'required|max_length[120]', 'errors' => array_fill_keys(['required', 'max_length'],
                    t('Please enter a club name (max. 120 characters).'))],
                'name'     => ['rules' => 'required|max_length[120]', 'errors' => array_fill_keys(['required', 'max_length'], t('Please enter a name.'))],
                'email'    => ['rules' => 'valid_email', 'errors' => ['valid_email' => t('Please enter a valid e-mail address.')]],
                'language' => ['rules' => 'in_list[' . implode(',', array_keys(LANGUAGES)) . ']', 'errors' => ['in_list' => t('Invalid selection.')]],
                'password' => self::passwordRules('password_confirm'),
            ]);

            // The key for IBANs is created now, before anything depends on it
            $keyCreated = config('Encryption')->key === '';
            if (! $errors && ($manualKey = EncryptionKey::ensure()) !== null) {
                $errors['encryption_key'] = $manualKey;
            }

            if (! $errors) {
                // Re-check inside the write transaction, so two simultaneous setup requests cannot both create an admin
                $created = transaction(static function () use ($users, $v, $password): bool {
                    if ($users->total() > 0) {
                        return false;
                    }
                    $settings = model(SettingModel::class);
                    $settings->store('club_name', $v['club_name']);
                    $settings->store('language', $v['language']);
                    $users->createUser($v['name'], $v['email'], password_hash($password, PASSWORD_DEFAULT), 'admin');

                    return true;
                });
                if (! $created) {
                    return $this->redirectTo('login');
                }
                session()->remove('lang');
                flash('success', t('Setup complete. Please sign in – a login code will be sent to your e-mail address.')
                    . ($keyCreated ? ' ' . t('An encryption key was added to .env – keep a copy of that file in a safe place: without it, stored IBANs are lost.') : ''));

                return $this->redirectTo('login');
            }
        }

        return view('auth/setup', ['title' => t('Welcome – initial setup'), 'setupReady' => $setupReady, 'errors' => $errors, 'v' => $v]);
    }
}
