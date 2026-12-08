<?php
namespace App\Http\Middleware;

use App\Localization\LocalizationStore;
use Closure;
use Illuminate\Http\Request;

/** SalePro's language_setting permission, queried in the trusted current DB. */
class ManageTranslations
{
    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user(); abort_unless($user, 401);
        $allowed = app(LocalizationStore::class)->db()->table('permissions')
            ->join('role_has_permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('role_has_permissions.role_id', $user->role_id)->where('permissions.name', 'language_setting')->exists();
        abort_unless($allowed, 403, 'You do not have the language_setting permission.');
        return $next($request);
    }
}
