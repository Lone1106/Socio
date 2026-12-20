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
        $admin = service('auth')->isAdmin();
        // "My account" is not in the menu: the name at the bottom of the sidebar links to it (layouts/staff.php)
        $this->groups = [
            t('Club management') => $admin
                ? ['dashboard' => t('Dashboard'), 'members' => t('Members'), 'trash' => t('Recycle bin')]
                : ['dashboard' => t('Dashboard'), 'members' => t('Members')],
        ];
        if ($admin) {
            $this->groups[t('Settings')] = ['settings' => t('General'), 'users' => t('Users'), 'log' => t('Change log')];
        }
    }
}
