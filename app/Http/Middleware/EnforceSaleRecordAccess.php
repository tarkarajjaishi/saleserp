<?php

namespace App\Http\Middleware;

use App\Services\SaleAccessService;
use Closure;
use Illuminate\Http\Request;

/**
 * Route middleware: sale.access:{source},{key}
 *
 *   route,id        sale id in route parameter "id"
 *   route,sale      sale id in route parameter "sale" (resource routes)
 *   input,sale_id   sale id(s) in a request field
 *   payment_route,id / payment_input,payment_id   a payment id whose sale is checked
 */
class EnforceSaleRecordAccess
{
    public function handle(Request $request, Closure $next, string $source = 'route', string $key = 'id')
    {
        $access = app(SaleAccessService::class);

        $value = str_ends_with($source, 'route') ? $request->route($key) : $request->input($key);
        $ids = is_array($value) ? $value : [$value];

        if (str_starts_with($source, 'payment')) {
            $access->authorizePaymentIds($ids);
        } else {
            $access->authorizeSaleIds($ids);
        }

        return $next($request);
    }
}
