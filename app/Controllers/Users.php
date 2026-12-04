<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Auth;
use App\Models\UserModel;

/**
 * Users: administrators and read-only users. Adding, deleting and changing roles require the current password, so a
 * hijacked session alone can't create a backdoor account, promote one or remove the real administrators.
 * Administrators only.
 */
class Users extends BaseController
{
    public function index()
    {
        $users = model(UserModel::class);
        $me    = $this->auth->user();

        if ($this->isPost()) {
            $action = post('action');
            $target = in_array($action, ['delete', 'role'], true) ? $users->findUser((int) post('id')) : null;
            if ($target && (int) $target['id'] === (int) $me['id']) {
                flash('error', t('You cannot change or delete your own account here.'));

                return $this->redirectTo('users');
            }

            if ($action === 'delete' && $target) {
                if (! $this->auth->verifyCurrentPassword(post_raw('current_password'))) {
                    flash('error', t('Your current password is incorrect.'));

                    return $this->redirectTo('users');
                }
                $users->remove((int) $target['id']);
                audit('user.deleted', 'user', (int) $target['id'], $target['name']);
                flash('success', t('User "{name}" deleted.', ['name' => $target['name']]));

                return $this->redirectTo('users');
            }

            if ($action === 'role' && $target) {
                $role = post('role');
                if (! isset(Auth::ROLES[$role])) {
                    flash('error', t('Invalid selection.'));
                } elseif (! $this->auth->verifyCurrentPassword(post_raw('current_password'))) {
                    flash('error', t('Your current password is incorrect.'));
                } elseif ($role !== $target['role']) {
                    $users->setFields((int) $target['id'], ['role' => $role]);
                    audit('user.role_changed', 'user', (int) $target['id'], $target['name'], ['role' => [$target['role'], $role]]);
                    flash('success', t('{name} is now: {role}.', ['name' => $target['name'], 'role' => Auth::roleLabel($role)]));
                }

                return $this->redirectTo('users');
            }
        }

        return view('pages/users', [
            'title'       => t('Users'),
            'active'      => 'users',
            'me'          => $me,
            'users'       => $users->listing(),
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
