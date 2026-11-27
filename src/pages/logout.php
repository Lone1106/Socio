<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

if (is_post()) {
    logout();
    flash('success', t('You have been signed out.'));
    redirect('login');
}
redirect('dashboard');
