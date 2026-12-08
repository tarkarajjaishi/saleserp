<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Optional /api mobile controllers were written before the authoritative
 * SalePro stock/accounting commands. Treat them as read/form adapters only.
 *
 * Every mutation must use an explicitly supported, separately authenticated
 * /api/v1 command. Do not let a previously unknown resource or 'safe looking'
 * configuration endpoint silently become writable after a module update.
 */
final class BlockLegacyMobileFinancialWrites
{
    private const MUTATING_GET_PATTERNS = [
        '#^accounts/make-default/\d+$#D',
        '#^holidays/\d+/approve$#D',
        '#^stock-counts/\d+/finalize$#D',
        '#^notifications/mark-as-read$#D',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $path = trim($request->path(), '/');
        if (!str_starts_with($path, 'api/')) {
            return $next($request);
        }
        $relativePath = substr($path, 4);
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            foreach (self::MUTATING_GET_PATTERNS as $pattern) {
                if (preg_match($pattern, $relativePath)) {
                    return $this->blocked();
                }
            }
            return $next($request);
        }

        // This middleware is attached ONLY to the optional legacy resource
        // group, not to the supported v1 API or the separately secured login.
        // Includes unknown/custom module endpoints and unsafe non-financial
        // writes such as invoice-setting, message, language and role changes.
        return $this->blocked();
    }

    private function blocked(): Response
    {
        return response()->json([
            'success' => false,
            'code' => 'mobile_command_not_enabled',
            'message' => 'This legacy mobile write is disabled. Use the supported SalePro mobile commands or the web application.',
        ], 403)->header('Cache-Control', 'no-store, private');
    }
}
