<?php
declare(strict_types=1);

if (is_post()) {
    logout();
    flash('success', t('You have been signed out.'));
    redirect('login');
}
redirect('dashboard');
