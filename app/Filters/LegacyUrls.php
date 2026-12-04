<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Addresses from before the move to CodeIgniter (index.php?p=member_view&id=12, e.g. bookmarks) lead to the current
 * address of the page (/member-view/12).
 */
class LegacyUrls implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $page = $request->getGet('p');
        if (! is_string($page) || $request->getMethod() !== 'GET' || ! in_array(trim($request->getUri()->getRoutePath(), '/'), ['', 'index.php'], true)) {
            return null;
        }
        $params = $request->getGet();
        unset($params['p']);
        $target = preg_match('/^[a-z_-]+$/', $page) ? url(str_replace('-', '_', $page), $params) : base_url();

        return redirect()->to($target);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
