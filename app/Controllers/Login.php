<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Auth;
use App\Models\UserModel;
use Throwable;

/** Signing in (password, then a code by e-mail) and out. Throttling and the code checks are in App\Libraries\Auth. */
class Login extends BaseController
{
    public function login()
    {
        if ($this->auth->user()) {
            return $this->redirectTo('dashboard');
        }
        $error = null;
        $email = '';

        if ($this->isPost()) {
            $email  = mb_strtolower(post('email'));
            $result = $this->auth->attemptLogin($email, post_raw('password'));
            if (is_array($result)) {
                $this->auth->clearPendingLogin();

                try {
                    $this->auth->sendLoginCode($result);

                    return $this->redirectTo('verify');
                } catch (Throwable $ex) {
                    log_error('Sending login code failed', $ex);
                    $error = t('The login code could not be sent by e-mail. Please check the mail configuration or contact your administrator.');
                }
            } else {
                $error = $result;
            }
        }

        return view('auth/login', ['title' => t('Sign in'), 'error' => $error, 'email' => $email]);
    }

    /** Step 2 of signing in: enter the code sent by e-mail. */
    public function verify()
    {
        if ($this->auth->user()) {
            return $this->redirectTo('dashboard');
        }
        if (! $this->auth->hasPendingLogin()) {
            return $this->redirectTo('login');
        }
        $session = session();
        $user    = model(UserModel::class)->findUser((int) $session->get('2fa_uid'));
        if (! $user) {
            $this->auth->clearPendingLogin();

            return $this->redirectTo('login');
        }
        $error = null;

        if ($this->isPost()) {
            if (post('action') === 'resend') {
                $wait = Auth::CODE_RESEND_WAIT - (time() - (int) $session->get('2fa_sent'));
                if ($this->auth->isLocked($user)) {
                    $this->auth->clearPendingLogin();
                    flash('error', Auth::loginFailedMessage());

                    return $this->redirectTo('login');
                }
                if ((int) $session->get('2fa_sends') >= Auth::CODE_MAX_SENDS) {
                    $this->auth->clearPendingLogin();
                    flash('error', t('Too many codes requested. Please sign in again.'));

                    return $this->redirectTo('login');
                }
                if ($wait > 0) {
                    flash('error', t('Please wait {seconds} seconds before requesting a new code.', ['seconds' => $wait]));
                } else {
                    try {
                        $this->auth->sendLoginCode($user);
                        flash('success', t('A new code has been sent.'));
                    } catch (Throwable $ex) {
                        log_error('Resending login code failed', $ex);
                        flash('error', t('The code could not be sent. Please try again later.'));
                    }
                }

                return $this->redirectTo('verify');
            }

            $result = $this->auth->verifyLoginCode((string) preg_replace('/\D/', '', post('code')));
            if ($result === true) {
                flash('success', t('Welcome back, {name}!', ['name' => $user['name']]));

                return $this->redirectTo('dashboard');
            }
            if (! $this->auth->hasPendingLogin()) {
                flash('error', $result);

                return $this->redirectTo('login');
            }
            $error = $result;
        }

        return view('auth/verify', [
            'title' => t('Enter login code'),
            'email' => mask_email((string) $user['email']),
            'error' => $error,
        ]);
    }

    public function logout()
    {
        if (! $this->isPost()) {
            return $this->redirectTo('dashboard');
        }
        $this->auth->logout();
        flash('success', t('You have been signed out.'));

        return $this->redirectTo('login');
    }
}
