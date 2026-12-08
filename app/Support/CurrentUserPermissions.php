<?php

namespace App\Support;

use App\Services\PermissionService;
use Illuminate\Support\Facades\Auth;

/**
 * Permission names of the signed-in user, resolved on the server.
 * List endpoints used to read them from a browser-sent "all_permission"
 * field, which a user could change and which caused a 500 when missing.
 */
final class CurrentUserPermissions
{
    public static function all(): array
    {
        $user = Auth::user();
        if (!$user) {
            return [];
        }

        // List pages ask once per row; resolve once per request.
        $request = app()->bound('request') ? app('request') : null;
        $key = 'current_user_permissions.'.$user->getAuthIdentifier();
        if ($request && $request->attributes->has($key)) {
            return $request->attributes->get($key);
        }
        $permissions = app(PermissionService::class)->permissionsForUser($user);
        $request?->attributes->set($key, $permissions);

        return $permissions;
    }
}
