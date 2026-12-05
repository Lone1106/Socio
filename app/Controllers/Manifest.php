<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Logo;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * The web app manifest (linked in layouts/head.php): what a phone shows when the site is added to its home screen or
 * installed as an app – the club's name, its logo (Logo::iconNames()) or Socio's icon, and the accent colour.
 * Open to everyone and without a session: browsers fetch it without cookies.
 */
class Manifest extends Controller
{
    public function index(): ResponseInterface
    {
        $logo  = logo_icons();
        $icons = [];
        foreach (Logo::APP_SIZES as $size) {
            $src = $logo ? $logo['app' . $size] : asset("favicon/web-app-manifest-{$size}x{$size}.png");
            // Both are full squares: fine as they are ("any") and when cut to a circle or squircle ("maskable")
            foreach (['any', 'maskable'] as $purpose) {
                $icons[] = ['src' => $src, 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose];
            }
        }
        $manifest = [
            'name'             => club_name(),
            'short_name'       => club_name(), // shortened by the phone where it has to be
            'lang'             => setting('language') ?: 'en',
            'start_url'        => rtrim(base_url(), '/') . '/',
            'display'          => 'standalone',
            'theme_color'      => primary_color(),
            'background_color' => '#ffffff',
            'icons'            => $icons,
        ];

        // Not cached (SecurityHeaders): a new name or logo shows the next time the phone looks
        return $this->response
            ->setContentType('application/manifest+json', 'utf-8')
            ->setBody(json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
