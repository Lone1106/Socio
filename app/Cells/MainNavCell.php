<?php

declare(strict_types=1);

namespace App\Cells;

use CodeIgniter\View\Cells\Cell;

/**
 * The sidebar menu (template: main_nav.php). Read-only users only see the pages they may open
 * (see Auth::pageAllowed()).
 */
class MainNavCell extends Cell
{
    /** Page name of the highlighted item. */
    public string $active = '';

    /** @var array<string, array<string, string>> group label => [page => label] */
    public array $groups = [];

    public function mount(): void
    {
        $admin        = service('auth')->isAdmin();
        $this->groups = [
            t('Club management') => $admin
                ? ['dashboard' => t('Dashboard'), 'members' => t('Members'), 'trash' => t('Recycle bin')]
                : ['dashboard' => t('Dashboard'), 'members' => t('Members')],
            t('Settings') => $admin
                ? ['settings' => t('General'), 'users' => t('Users'), 'log' => t('Change log'), 'account' => t('My account')]
                : ['account' => t('My account')],
        ];
    }
}
