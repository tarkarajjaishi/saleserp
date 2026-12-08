<?php

namespace Modules\VCardNfc\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\VCardNfc\Entities\VCardProfile;
use Modules\VCardNfc\Support\TemplateCatalog;

class VCardDesignController extends Controller
{
    public function index(Request $request)
    {
        $profiles = VCardProfile::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $selectedProfile = null;
        if ($request->filled('profile')) {
            $selectedProfile = $profiles->firstWhere('id', (int) $request->query('profile'));
            abort_unless($selectedProfile, 404);
        } elseif ($profiles->count() === 1) {
            $selectedProfile = $profiles->first();
        }

        return view('vcardnfc::designs.index', [
            'profiles' => $profiles,
            'selectedProfile' => $selectedProfile,
            'templates' => TemplateCatalog::all(),
        ]);
    }
}
