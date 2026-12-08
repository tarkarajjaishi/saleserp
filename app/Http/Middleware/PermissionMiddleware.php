<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PermissionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, $permission)
    {
        $user = Auth::user();

        if (!$user) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => __('db.Sorry! You are not allowed to access this module'),
                ], 401);
            }
            return redirect('/')->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
        }

        $requestedPermissions = array_map('trim', explode('|', (string) $permission));
        $hasMalformedPermission = trim((string) $permission) === ''
            || in_array('', $requestedPermissions, true);
        $isAllowed = false;

        if (!$hasMalformedPermission) {
            // Authorize against the current tenant connection. A role-ID-only cache
            // can retain revoked access or reuse another tenant's permission list.
            $isAllowed = DB::table('permissions')
                ->join('role_has_permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('role_has_permissions.role_id', $user->role_id)
                ->whereIn('permissions.name', $requestedPermissions)
                ->where(function ($query) {
                    $query->where('permissions.guard_name', 'web')->orWhereNull('permissions.guard_name');
                })
                ->exists();
        }

        if (!$isAllowed) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => __('db.Sorry! You are not allowed to access this module'),
                ], 403);
            }
            return redirect('/')->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
        }

        return $next($request);
    }
}
