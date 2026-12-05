<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Auth;
use App\Models\UserModel;
use Throwable;

/**
 * The signed-in user's own account: name, e-mail address, password. The current password is required to save; a new
 * e-mail address only takes effect after it was confirmed with a code sent to it – it receives the login codes, so a
 * typo would lock the user out. Read-only users may use this page too.
 */
class Account extends BaseController
{
    public function index()
    {
        $me        = $this->auth->user();
        $session   = session();
        $users     = model(UserModel::class);
        $errors    = [];
        $codeError = null;
        $v         = ['name' => $me['name'], 'email' => $me['email']];

        // The pending address change is kept in the session
        $pending = $session->get('email_change');
        if ($pending && ((int) $pending['user_id'] !== (int) $me['id'] || (int) $pending['expires'] < time())) {
            $session->remove('email_change');
            $pending = null;
        }

        if ($this->isPost()) {
            $action = post('action');

            if ($action === 'cancel_email') {
                $session->remove('email_change');

                return $this->redirectTo('account');
            }

            if ($action === 'confirm_email' && $pending) {
                $code = (string) preg_replace('/\D/', '', post('code'));
                if (preg_match('/^\d{6}$/', $code) && password_verify($code, $pending['hash'])) {
                    $session->remove('email_change');
                    if ($users->emailTaken($pending['email'], (int) $me['id'])) {
                        flash('error', t('This e-mail is already used by another administrator.'));
                    } else {
                        $users->setFields((int) $me['id'], ['email' => $pending['email']]);
                        // This session goes on; the account's other sessions end (see Auth::sessionFingerprint())
                        $this->auth->credentialsChanged((int) $me['id']);
                        flash('success', t('Your e-mail address has been changed to {email}.', ['email' => $pending['email']]));
                    }

                    return $this->redirectTo('account');
                }
                $pending['attempts'] = (int) $pending['attempts'] + 1;
                $left                = Auth::CODE_MAX_ATTEMPTS - $pending['attempts'];
                if ($left <= 0) {
                    $session->remove('email_change');
                    flash('error', t('Too many wrong codes. Your e-mail address was not changed.'));

                    return $this->redirectTo('account');
                }
                $session->set('email_change', $pending);
                $codeError = t('Invalid code. {left} attempt(s) left.', ['left' => $left]);
            }

            if ($action === 'save') {
                $v   = ['name' => post('name'), 'email' => mb_strtolower(post('email'))];
                $new = post_raw('new_password');

                if (! $this->auth->verifyCurrentPassword(post_raw('current_password'))) {
                    $errors['current_password'] = t('Your current password is incorrect.');
                }
                $errors += $this->validationErrors($v + ['id' => (string) $me['id'], 'new_password' => $new, 'new_password_confirm' => post_raw('new_password_confirm')], [
                    'name'         => ['rules' => 'required|max_length[120]', 'errors' => array_fill_keys(['required', 'max_length'], t('Please enter a name.'))],
                    'email'        => ['rules' => 'valid_email|is_unique[users.email,id,{id}]', 'errors' => [
                        'valid_email' => t('Please enter a valid e-mail address.'),
                        'is_unique'   => t('This e-mail is already used by another administrator.'),
                    ]],
                    'new_password' => self::passwordRules('new_password_confirm', true),
                    'id'           => 'is_natural', // CodeIgniter validates placeholder values too
                ]);
                // Confirmation codes are limited like login codes, so the form can't be used to send e-mails in bulk
                $emailChanged = $v['email'] !== mb_strtolower($me['email']);
                if (! isset($errors['email']) && $emailChanged) {
                    $wait = Auth::CODE_RESEND_WAIT - (time() - (int) $session->get('email_change_sent'));
                    if ((int) $session->get('email_change_sends') >= Auth::CODE_MAX_SENDS) {
                        $errors['email'] = t('Too many codes requested. Please sign out and in again to change your e-mail address.');
                    } elseif ($wait > 0) {
                        $errors['email'] = t('Please wait {seconds} seconds before requesting a new code.', ['seconds' => $wait]);
                    }
                }

                if (! $errors) {
                    $users->setFields((int) $me['id'], ['name' => $v['name']]);
                    if ($new !== '') {
                        $users->setFields((int) $me['id'], ['password_hash' => password_hash($new, PASSWORD_DEFAULT)]);
                        // New session ID; other sessions of this account end (see Auth::sessionFingerprint())
                        $this->auth->credentialsChanged((int) $me['id']);
                    }
                    flash('success', t('Your account has been updated.'));
                    if ($emailChanged) {
                        $this->sendConfirmationCode($me, $v);
                    }

                    return $this->redirectTo('account');
                }
            }
        }

        return view('pages/account', [
            'title'     => t('My account'),
            'active'    => 'account',
            'pending'   => $pending,
            'codeError' => $codeError,
            'errors'    => $errors,
            'v'         => $v,
        ]);
    }

    /** E-mail a code to the new address; the change waits in the session until it is entered. */
    private function sendConfirmationCode(array $me, array $v): void
    {
        $session = session();
        $code    = Auth::randomCode();
        $session->set(['email_change_sent' => time(), 'email_change_sends' => (int) $session->get('email_change_sends') + 1]);

        try {
            service('mailer')->send($v['email'], t('Confirm your new e-mail address for {club}', ['club' => club_name()]), [
                'title'    => t('Confirm your new e-mail address'),
                'greeting' => t('Hello {name},', ['name' => $v['name']]),
                'lines'    => [t('please enter the following code under "My account" in the member management of {club} to confirm this address:', ['club' => club_name()])],
                'code'     => $code,
                'after'    => [t('The code is valid for {minutes} minutes and can only be used once.', ['minutes' => intdiv(Auth::CODE_TTL, 60)])],
                'note'     => t('If you did not request this, you can ignore this e-mail.'),
            ]);
            $session->set('email_change', ['user_id' => (int) $me['id'], 'email' => $v['email'],
                'hash' => password_hash($code, PASSWORD_DEFAULT), 'expires' => time() + Auth::CODE_TTL, 'attempts' => 0]);
            flash('info', t('We sent a code to {email}. Your new e-mail address takes effect once you have entered it.', ['email' => $v['email']]));
        } catch (Throwable $ex) {
            log_error('Sending e-mail confirmation code failed', $ex);
            flash('error', t('The confirmation code could not be sent to {email}. Your e-mail address was not changed.', ['email' => $v['email']]));
        }
    }
}
