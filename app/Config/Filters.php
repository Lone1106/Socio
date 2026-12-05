<?php

declare(strict_types=1);

namespace Config;

use App\Filters\PageAccess;
use App\Filters\LegacyUrls;
use App\Filters\SecurityHeaders;
use CodeIgniter\Config\Filters as BaseFilters;
use CodeIgniter\Filters\CSRF;
use CodeIgniter\Filters\ForceHTTPS;

class Filters extends BaseFilters
{
    /**
     * Configures aliases for Filter classes to
     * make reading things nicer and simpler.
     *
     * @var array<string, class-string|list<class-string>>
     */
    public array $aliases = [
        'csrf'       => CSRF::class,
        'forcehttps' => ForceHTTPS::class,
        'headers'    => SecurityHeaders::class,
        'legacyurls' => LegacyUrls::class,
        // Sign-in and permissions, with the page name as argument: 'auth:members' (see App\Filters\PageAccess)
        'auth' => PageAccess::class,
    ];

    /**
     * Always applied, also when no route matches (404 pages).
     *
     * @var array{before: list<string>, after: list<string>}
     */
    public array $required = [
        'before' => [
            'forcehttps', // redirect to HTTPS (app.forceGlobalSecureRequests)
            'headers',    // security headers – also on error pages
        ],
        'after' => [
            'headers', // security headers, no caching of personal data
        ],
    ];

    /**
     * Applied to every route.
     *
     * @var array{before: array<string, array{except: list<string>|string}>|list<string>, after: array<string, array{except: list<string>|string}>|list<string>}
     */
    public array $globals = [
        'before' => [
            'legacyurls', // old index.php?p=… addresses (bookmarks)
            // every form carries csrf_field(); not the manifest: its token would start a session at every fetch
            'csrf'        => ['except' => ['manifest.webmanifest']],
        ],
        'after' => [],
    ];

    /**
     * @var array<string, list<string>>
     */
    public array $methods = [];

    /**
     * @var array<string, array<string, list<string>>>
     */
    public array $filters = [];
}
