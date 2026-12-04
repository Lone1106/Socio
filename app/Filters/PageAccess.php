<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\Auth;
use App\Libraries\Maintenance;
use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Sign-in and permissions for every page, with the page name as argument (Routes.php: 'filter' => 'auth:members').
 * Who may open which page: Auth::pageAllowed(). Also starts the hourly housekeeping for signed-in users.
 */
class PageAccess implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $page = (string) ($arguments[0] ?? '');
        $auth = service('auth');

        // A fresh installation: everything leads to the setup
        if ($page !== 'setup' && model(UserModel::class)->total() === 0) {
            return self::redirect(url('setup'));
        }
        if (in_array($page, Auth::PUBLIC_PAGES, true)) {
            return null;
        }
        if (! $auth->user()) {
            return self::redirect(url('login'));
        }
        if (! $auth->pageAllowed($page, $request->getMethod() === 'POST')) {
            // Read-only users who follow an edit link see the member instead
            $id = (string) (service('router')->params()[0] ?? '');
            if ($page === 'member_edit' && $id !== '') {
                return self::redirect(url('member_view', ['id' => $id]));
            }
            flash('error', t('You do not have permission for this action.'));

            return self::redirect(url('dashboard'));
        }
        Maintenance::schedule(); // housekeeping, after this page has been sent

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    /** A redirect from a filter – with the cookies set so far and the security headers (after filters don't run). */
    private static function redirect(string $url): ResponseInterface
    {
        return SecurityHeaders::apply(redirect()->to($url)->withCookies());
    }
}
