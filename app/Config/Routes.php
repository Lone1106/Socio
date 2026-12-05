<?php

use CodeIgniter\Router\RouteCollection;

/**
 * Every page has a short address: /members, /member-view/12 (without working rewrite rules: index.php/members).
 * The page name in the auth filter decides who may open it – see App\Libraries\Auth::pageAllowed().
 * Links are built by url() in app/Helpers/app_helper.php from the same page names ("_" in the name, "-" in the address).
 *
 * @var RouteCollection $routes
 */

$routes->setAutoRoute(false);

$page = static fn (string $name): array => ['filter' => 'auth:' . $name];

// The site address itself: the dashboard
$routes->get('/', 'Dashboard::index', $page('dashboard'));
// Old addresses (index.php?p=…) when the app folder itself is the web root and forwards to public/ – see App\Filters\LegacyUrls
$routes->get('index.php', 'Dashboard::index', $page('dashboard'));

// Web app manifest (name and icon on a phone's home screen) – browsers fetch it without cookies, so no page filter
$routes->get('manifest.webmanifest', 'Manifest::index');

// Signing in (no account needed)
$routes->match(['GET', 'POST'], 'login', 'Login::login', $page('login'));
$routes->match(['GET', 'POST'], 'verify', 'Login::verify', $page('verify'));
$routes->match(['GET', 'POST'], 'setup', 'Setup::index', $page('setup'));
$routes->match(['GET', 'POST'], 'logout', 'Login::logout', $page('logout'));

// Club management
$routes->get('dashboard', 'Dashboard::index', $page('dashboard'));
$routes->match(['GET', 'POST'], 'members', 'Members::index', $page('members'));
$routes->match(['GET', 'POST'], 'member-view/(:num)', 'Members::view/$1', $page('member_view'));
$routes->match(['GET', 'POST'], 'member-edit', 'Members::edit', $page('member_edit'));
$routes->match(['GET', 'POST'], 'member-edit/(:num)', 'Members::edit/$1', $page('member_edit'));
$routes->get('members-export', 'Members::export', $page('members_export'));
$routes->match(['GET', 'POST'], 'members-import', 'Members::import', $page('members_import'));
$routes->match(['GET', 'POST'], 'trash', 'Trash::index', $page('trash'));

// Settings
$routes->match(['GET', 'POST'], 'settings', 'Settings::index', $page('settings'));
$routes->match(['GET', 'POST'], 'users', 'Users::index', $page('users'));
$routes->match(['GET', 'POST'], 'user-new', 'Users::create', $page('user_new'));
$routes->match(['GET', 'POST'], 'user-edit/(:num)', 'Users::edit/$1', $page('user_edit'));
$routes->match(['GET', 'POST'], 'account', 'Account::index', $page('account'));
$routes->get('log', 'Log::index', $page('log'));
$routes->get('log-export', 'Log::export', $page('log_export'));
