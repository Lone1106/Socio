<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\MemberModel;
use Config\Socio;

/** Start page: member numbers per status, recently added members, members without privacy policy consent. */
class Dashboard extends BaseController
{
    public function index()
    {
        $members = model(MemberModel::class);
        $admin   = $this->auth->isAdmin();
        $counts  = $members->countsByStatus();

        return view('pages/dashboard', [
            'title'               => t('Dashboard'),
            'active'              => 'dashboard',
            'admin'               => $admin,
            'counts'              => $counts,
            'total'               => array_sum($counts),
            'joinedThisYear'      => $members->joinedSince(date('Y') . '-01-01'),
            'recent'              => $members->recentlyAdded(8),
            'missingPrivacyCount' => $members->missingPrivacyCount(),
            'missingPrivacy'      => $members->missingPrivacy(8),
            'retentionDue'        => $admin ? $members->retentionDueCount() : 0,
            'dataUrl'             => $admin ? $this->exposureCheckUrl() : null,
        ]);
    }

    /**
     * Address of the database file as seen from the web, if the data folder is inside the app folder: the admin's
     * browser requests it (public/assets/js/exposure.js) and shows a warning if it can be downloaded – the case when the
     * app folder itself is the web root and the web server ignores .htaccess files. Null if the folder is elsewhere.
     */
    private function exposureCheckUrl(): ?string
    {
        $dataDir = str_replace('\\', '/', config(Socio::class)->dataDir());
        $root    = str_replace('\\', '/', rtrim(ROOTPATH, '/\\'));
        if (! str_starts_with($dataDir . '/', $root . '/')) {
            return null;
        }
        // The app folder's address: the base path without "public/" if that is part of the visible addresses
        $base     = rtrim((string) parse_url(base_url(), PHP_URL_PATH), '/') . '/';
        $rootPath = str_ends_with($base, '/public/') ? substr($base, 0, -strlen('public/')) : $base;
        $relative = implode('/', array_map('rawurlencode', explode('/', substr($dataDir, strlen($root) + 1))));

        return $rootPath . $relative . '/socio.sqlite';
    }
}
