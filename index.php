<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

$page = $_GET['p'] ?? 'dashboard';
$public = ['login', 'verify', 'setup'];

/** Pages a read-only user may open (everything else requires the administrator role). */
const VIEWER_PAGES = ['dashboard', 'members', 'member_view', 'account', 'logout'];

if (!is_string($page) || !preg_match('/^[a-z_]+$/', $page) || !is_file(__DIR__ . "/src/pages/$page.php")) {
    http_response_code(404);
    exit('Page not found.');
}

if (user_count() === 0 && $page !== 'setup') {
    redirect('setup');
}

if (!in_array($page, $public, true)) {
    if (!current_user()) {
        redirect('login');
    }
    // Read-only users may only view these pages – and may only send forms to logout/account
    if (!is_admin() && (!in_array($page, VIEWER_PAGES, true) || (is_post() && !in_array($page, ['logout', 'account'], true)))) {
        if ($page === 'member_edit' && query('id') !== '') {
            redirect('member_view', ['id' => query('id')]);
        }
        flash('error', t('You do not have permission for this action.'));
        redirect('dashboard');
    }
    schedule_maintenance(); // housekeeping, after this page has been sent
}

if (is_post()) {
    verify_csrf();
}

require __DIR__ . "/src/pages/$page.php";
