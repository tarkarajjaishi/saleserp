<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Some legacy routes change data over GET (delete links, status toggles), so
 * Laravel's CSRF check does not cover them. Refuse such requests when the
 * browser reports they came from another site (a crafted link, image or
 * email). Same-site clicks, typed URLs and AJAX from the app still work.
 */
class RequireSameOriginRequest
{
    public function handle(Request $request, Closure $next)
    {
        $site = strtolower((string) $request->headers->get('Sec-Fetch-Site', ''));
        if ($site !== '') {
            abort_unless(in_array($site, ['same-origin', 'none'], true), 403, __('db.Sorry! You are not allowed to access this module'));
            return $next($request);
        }

        // Browsers without Fetch Metadata: fall back to the Referer host.
        $referer = (string) $request->headers->get('referer', '');
        if ($referer !== '') {
            $refererHost = strtolower((string) parse_url($referer, PHP_URL_HOST));
            abort_unless($refererHost === strtolower($request->getHost()), 403, __('db.Sorry! You are not allowed to access this module'));
        }

        return $next($request);
    }
}
