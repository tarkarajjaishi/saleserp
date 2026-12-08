<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

class VerifyCsrfToken extends Middleware
{
    public function handle($request, \Closure $next)
    {
        try { return parent::handle($request, $next); }
        catch (\Illuminate\Session\TokenMismatchException $error) {
            // Preserve the correct expired-session status for the localization
            // editor even with SalePro's generic JSON exception handler.
            if ($request->is('languages*', 'language/*', 'language_switch/*')) {
                throw new \Symfony\Component\HttpKernel\Exception\HttpException(419, 'Your session expired. Reload before saving.', $error);
            }
            throw $error;
        }
    }

    /**
     * Indicates whether the XSRF-TOKEN cookie should be set on the response.
     *
     * @var bool
     */
    protected $addHttpCookie = true;

    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array
     */
    protected $except = [
        'payment/razorpay/webhook',
    ];
}
