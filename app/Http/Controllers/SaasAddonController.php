<?php

namespace App\Http\Controllers;

use App\Services\Addons\AddonPackageException;
use App\Services\Addons\SaasAddonInstaller;
use App\Services\Addons\SaasInstallationDomain;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Turns a standalone SalePro installation into SalePro SaaS from an uploaded
 * add-on package. The SaaS setup wizard (shipped in the package) then checks
 * the purchase code and creates the landlord database.
 */
class SaasAddonController extends Controller
{
    public function __construct()
    {
        $this->middleware(function (Request $request, $next) {
            // Already SaaS: the standalone conversion no longer applies.
            abort_if((bool) config('database.connections.saleprosaas_landlord'), 404);
            // Converting the whole installation is reserved for the owner role.
            abort_unless($request->user() && (int) $request->user()->role_id === 1, 403);

            return $next($request);
        });
    }

    public function install(Request $request, SaasAddonInstaller $installer)
    {
        if (!config('app.user_verified')) {
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));
        }

        if ($problem = SaasInstallationDomain::problem(url('/'))) {
            return redirect()->back()->with('not_permitted', $problem);
        }

        $request->validate([
            'source' => ['required', 'in:upload,server'],
            'package' => ['required_if:source,upload', 'nullable', 'file', 'mimes:zip', 'max:' . (int) config('addon.saas_upload_max_kb', 512000)],
            'confirm_backup' => ['accepted'],
        ], [
            'confirm_backup.accepted' => __('Confirm that you have a backup of the files and the database.'),
        ]);

        $archive = $request->input('source') === 'server'
            ? storage_path((string) config('addon.saas_server_copy'))
            : $request->file('package')->getRealPath();

        if ($request->input('source') === 'server' && !is_file($archive)) {
            return redirect()->back()->with('not_permitted', __('No package was found at :path', [
                'path' => 'storage/' . config('addon.saas_server_copy'),
            ]));
        }

        try {
            $result = $installer->install($archive, (string) config('addon.core_version'));
        } catch (AddonPackageException $e) {
            Log::warning('SaaS add-on package refused.', ['reason' => $e->getMessage()]);

            return redirect()->back()->with('not_permitted', $e->getMessage());
        }

        Log::info('SaaS add-on installed.', $result);
        if ($request->input('source') === 'server') {
            @unlink($archive);
        }

        // New service providers and routes load on the next request.
        return redirect(url('saas/install/step-1'));
    }
}
