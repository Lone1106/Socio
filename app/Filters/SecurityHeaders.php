<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Socio;

/**
 * Security headers on every response: no framing, no MIME sniffing, a strict Content-Security-Policy (only files
 * from this server, no inline scripts), no search engine indexing, and no caching – pages contain personal data.
 */
class SecurityHeaders implements FilterInterface
{
    /** The headers every page gets (Cache-Control and HSTS are added by apply()). */
    private const HEADERS = [
        'X-Frame-Options'         => 'DENY',
        'X-Content-Type-Options'  => 'nosniff',
        'Referrer-Policy'         => 'same-origin',
        'X-Robots-Tag'            => 'noindex, nofollow',
        'Permissions-Policy'      => 'camera=(), microphone=(), geolocation=(), payment=()',
        'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; "
            . "script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'",
    ];

    /** Before routing: the shared response gets the headers too – the 404 page is built on it. */
    public function before(RequestInterface $request, $arguments = null)
    {
        self::apply(service('response'));

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return self::apply($response);
    }

    public static function apply(ResponseInterface $response): ResponseInterface
    {
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }
        foreach (self::HEADERS as $name => $value) {
            $response->setHeader($name, $value);
        }
        // Personal data must not end up in browser or proxy caches (downloads set their own, equally strict header)
        if (! $response instanceof DownloadResponse) {
            $response->setHeader('Cache-Control', 'no-store, private');
        }
        if (config(Socio::class)->hsts && service('request')->isSecure()) {
            $response->setHeader('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    /**
     * The same headers for error pages (403, 500 …): CodeIgniter prints them directly, without the response object.
     * Called at the top of the views in app/Views/errors/html/.
     */
    public static function sendForErrorPage(): void
    {
        if (headers_sent()) {
            return;
        }
        header_remove('X-Powered-By');
        foreach (self::HEADERS + ['Cache-Control' => 'no-store, private'] as $name => $value) {
            header($name . ': ' . $value);
        }
    }
}
