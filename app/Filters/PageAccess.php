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
    /**
     * Test version (socio.testMode): everyone knows the demo sign-in, so the app can only be looked at. Forms that
     * change nothing stored stay usable: signing in and out, showing an IBAN. Everything else that is sent is refused
     * here; assets/js/testmode.js disables those forms and says why. Allowed: page => actions (null = any).
     */
    private const TEST_ALLOWED_POSTS = [
        'login' => null, 'verify' => null, 'setup' => null, 'logout' => null, 'member_view' => ['reveal_iban'],
    ];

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
        if ($request->getMethod() === 'POST' && test_mode() && ! self::testPostAllowed($page)) {
            flash('info', t('Disabled in the test version – you can look around, but not change anything.'));

            return self::redirect(current_url(true)->setQuery('')->__toString());
        }
        Maintenance::schedule(); // housekeeping, after this page has been sent

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    private static function testPostAllowed(string $page): bool
    {
        if (! array_key_exists($page, self::TEST_ALLOWED_POSTS)) {
            return false;
        }
        $actions = self::TEST_ALLOWED_POSTS[$page];

        return $actions === null || in_array(post('action'), $actions, true);
    }

    /** A redirect from a filter – with the cookies set so far and the security headers (after filters don't run). */
    private static function redirect(string $url): ResponseInterface
    {
        return SecurityHeaders::apply(redirect()->to($url)->withCookies());
    }
}
