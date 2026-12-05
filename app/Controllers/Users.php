<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Auth;
use App\Models\AuditModel;
use App\Models\UserModel;

/**
 * Users: administrators and read-only users. Adding, changing and deleting them require the current password, so a
 * hijacked session alone can't create a backdoor account, promote one, redirect its login codes or remove the real
 * administrators.
 * Administrators only.
 */
class Users extends BaseController
{
    public function index()
    {
        return view('pages/users', [
            'title'  => t('Users'),
            'active' => 'users',
            'me'     => $this->auth->user(),
            'users'  => model(UserModel::class)->listing(),
        ]);
    }

    /** Edit another user: name, e-mail, role – or delete them. Your own account is changed under "My account". */
    public function edit(?string $id = null)
    {
        $users  = model(UserModel::class);
        $me     = $this->auth->user();
        $target = $id !== null ? $users->findUser((int) $id) : null;
        if (! $target) {
            flash('error', t('User not found.'));

            return $this->redirectTo('users');
        }
        if ((int) $target['id'] === (int) $me['id']) {
            return $this->redirectTo('account');
        }

        $v      = ['name' => $target['name'], 'email' => $target['email'], 'role' => $target['role']];
        $errors = [];

        if ($this->isPost()) {
            $passwordOk = $this->auth->verifyCurrentPassword(post_raw('current_password'));

            if (post('action') === 'delete') {
                if (! $passwordOk) {
                    $errors['current_password'] = t('Your current password is incorrect.');
                } else {
                    $users->remove((int) $target['id']);
                    audit('user.deleted', 'user', (int) $target['id'], $target['name']);
                    flash('success', t('User "{name}" deleted.', ['name' => $target['name']]));

                    return $this->redirectTo('users');
                }
            } else {
                $v      = ['name' => post('name'), 'email' => mb_strtolower(post('email')), 'role' => post('role')];
                $errors = $this->validationErrors($v + ['id' => (string) $target['id']], [
                    'name'  => ['rules' => 'required|max_length[120]', 'errors' => array_fill_keys(['required', 'max_length'], t('Please enter a name.'))],
                    'email' => ['rules' => 'valid_email|is_unique[users.email,id,{id}]', 'errors' => [
                        'valid_email' => t('Please enter a valid e-mail address.'),
                        'is_unique'   => t('A user with this e-mail already exists.'),
                    ]],
                    'role'  => ['rules' => 'in_list[' . implode(',', array_keys(Auth::ROLES)) . ']', 'errors' => ['in_list' => t('Invalid selection.')]],
                    'id'    => 'is_natural', // CodeIgniter validates placeholder values too
                ]);
                if (! $passwordOk) {
                    $errors['current_password'] = t('Your current password is incorrect.');
                }

                if (! $errors) {
                    // A new e-mail address ends the user's sessions (Auth::sessionFingerprint()) – whoever got in
                    // through the old one is out
                    $users->setFields((int) $target['id'], $v);
                    if ($diff = AuditModel::diff($target, $v, ['name', 'email'])) {
                        audit('user.updated', 'user', (int) $target['id'], $v['name'], $diff);
                    }
                    if ($v['role'] !== $target['role']) {
                        audit('user.role_changed', 'user', (int) $target['id'], $v['name'], ['role' => [$target['role'], $v['role']]]);
                    }
                    flash('success', t('User "{name}" saved.', ['name' => $v['name']]));

                    return $this->redirectTo('users');
                }
            }
        }

        return view('pages/user_edit', [
            'title'       => t('Edit: {name}', ['name' => $target['name']]),
            'active'      => 'users',
            'target'      => $target,
            'v'           => $v,
            'errors'      => $errors,
            'roleOptions' => array_map('t', Auth::ROLES),
        ]);
    }

    /** Add a user (administrator or read-only). */
    public function create()
    {
        $users  = model(UserModel::class);
        $errors = [];
        $v      = ['name' => '', 'email' => '', 'role' => 'admin'];

        if ($this->isPost() && post('action') === 'create') {
            $v        = ['name' => post('name'), 'email' => mb_strtolower(post('email')), 'role' => post('role')];
            $password = post_raw('password');
            $errors   = $this->validationErrors($v + ['password' => $password, 'password_confirm' => post_raw('password_confirm')], [
                'name'     => ['rules' => 'required|max_length[120]', 'errors' => array_fill_keys(['required', 'max_length'], t('Please enter a name.'))],
                'email'    => ['rules' => 'valid_email|is_unique[users.email]', 'errors' => [
                    'valid_email' => t('Please enter a valid e-mail address.'),
                    'is_unique'   => t('A user with this e-mail already exists.'),
                ]],
                'role'     => ['rules' => 'in_list[' . implode(',', array_keys(Auth::ROLES)) . ']', 'errors' => ['in_list' => t('Invalid selection.')]],
                'password' => self::passwordRules('password_confirm'),
            ]);
            if (! $this->auth->verifyCurrentPassword(post_raw('current_password'))) {
                $errors['current_password'] = t('Your current password is incorrect.');
            }

            if (! $errors) {
                $id = $users->createUser($v['name'], $v['email'], password_hash($password, PASSWORD_DEFAULT), $v['role']);
                audit('user.created', 'user', $id, $v['name'], ['role' => $v['role']]);
                flash('success', t('User "{name}" created.', ['name' => $v['name']]));

                return $this->redirectTo('users');
            }
        }

        return view('pages/user_new', [
            'title'       => t('Add user'),
            'active'      => 'users',
            'errors'      => $errors,
            'v'           => $v,
            'roleOptions' => array_map('t', Auth::ROLES),
        ]);
    }
}
