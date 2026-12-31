<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One address per page, so Google doesn't split a page's ranking between
 * copies: /index.php/blog and /hotels/ loaded the same page as /blog and
 * /hotels, and Google had indexed both kinds (Search Console, 2026-12-29).
 * Sent permanently (301) to the clean address, query string kept.
 *
 * Only GET/HEAD: a redirected POST (a form, a payment webhook) would lose
 * its data, so those are left alone.
 */
class RedirectToCleanPath
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $uri = $request->getRequestUri();
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $query = (string) parse_url($uri, PHP_URL_QUERY);

        $clean = preg_replace('#^/index\.php(?=/|$)#i', '', $path);
        $clean = $clean === '' ? '/' : $clean;
        if ($clean !== '/') {
            $clean = rtrim($clean, '/') ?: '/';
        }

        if ($clean === $path) {
            return $next($request);
        }

        return redirect()->to(rtrim($request->getSchemeAndHttpHost(), '/').$clean.($query !== '' ? '?'.$query : ''), 301);
    }
}
