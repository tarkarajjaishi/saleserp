<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Roles;
use App\Models\User;
use Auth;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Traits\TenantInfo;
use App\Services\ModuleAccessService;
use App\Services\ModuleRegistry;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    use TenantInfo;
    public function index()
    {
        $this->authorizeRoleAdministration();
        $lims_role_all = Roles::where('is_active', true)->get();
        return view('backend.role.create', compact('lims_role_all'));
    }

    public function store(Request $request)
    {
        $this->authorizeRoleAdministration();

        $this->validate($request, [
            'name' => [
                'required',
                'string',
                'max:255',
                    Rule::unique('roles')->where(function ($query) {
                    return $query->where('is_active', 1);
                }),
            ],
        ]);

        $data = $request->only(['name', 'description']);
        $data['guard_name'] = 'web';
        $data['is_active'] = true;
        Roles::create($data);
        return redirect('role')->with('message', __('db.Data inserted successfully'));
    }

    public function edit($id)
    {
        $this->authorizeRoleAdministration();
        return Roles::findOrFail($id);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeRoleAdministration();

        $this->validate($request, [
            'role_id' => ['required', 'integer', Rule::in([(int) $id])],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles')->ignore($id)->where(function ($query) {
                    return $query->where('is_active', 1);
                }),
            ],
        ]);

        $input = $request->only(['name', 'description']);
        $lims_role_data = Roles::findOrFail($id);
        $lims_role_data->update($input);
        return redirect('role')->with('message', __('db.Data updated successfully'));
    }

    public function permission($id)
    {
        $this->authorizeRoleAdministration();
        $all_features = $this->features();
        $lims_role_data = Roles::findOrFail($id);
        $all_permission = Role::findByName($lims_role_data->name)->permissions->pluck('name')->all();
        if(empty($all_permission))
            $all_permission[] = 'dummy text';
        return view('backend.role.permission', compact('lims_role_data', 'all_permission', 'all_features'));
    }

    public function setPermission(Request $request)
    {
        $this->authorizeRoleAdministration();
        if(!config('app.user_verified'))
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));

        $moduleAccess = app(ModuleAccessService::class);
        $availableModules = array_values(array_filter(
            array_keys(ModuleRegistry::all()),
            fn (string $module): bool => $moduleAccess->isInstalled($module)
                && $moduleAccess->isCodeEnabled($module)
                && $moduleAccess->tenantCanAccess($module)
                && $moduleAccess->businessEnabled($module)
        ));

        $validatedModules = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'modules' => ['sometimes', 'array'],
            'modules.*' => ['string', 'distinct', Rule::in($availableModules)],
        ])['modules'] ?? [];

        $targetRoleId = (int) $request->input('role_id');
        if ($targetRoleId === 5) {
            $validatedModules = [];
        }

        $lims_permissions = Permission::pluck('name')->toArray();

        $selected_permissions = array_keys($request->except('_token', 'role_id', 'permissions', 'modules'));
        $selected_permissions = array_merge($selected_permissions, (array) $request->input('permissions', []));
        $selected_permissions = array_unique($selected_permissions);
        $selected_permissions = array_values(array_diff($selected_permissions, array_values(ModuleRegistry::accessPermissions())));
        foreach ($validatedModules as $module) {
            $selected_permissions[] = ModuleRegistry::get($module)['access_permission'];
        }

        // Modules unavailable in this installation or business settings have no
        // controls on this form. Preserve their existing role permissions.
        $existingRolePermissionNames = Role::findOrFail($targetRoleId)->permissions->pluck('name')->all();
        foreach (ModuleRegistry::all() as $slug => $definition) {
            if (!in_array($slug, $availableModules, true)) {
                $preserve = array_intersect($existingRolePermissionNames, ModuleRegistry::permissionNames($slug));
                $selected_permissions = array_merge($selected_permissions, $preserve);
            }
        }
        $selected_permissions = array_values(array_unique($selected_permissions));

        $lims_new_request_permissions = array_diff(
            $selected_permissions,
            $lims_permissions
        );

        abort_if($lims_new_request_permissions !== [], 422, __('db.Unknown permission submitted'));

        $role = Role::findOrFail($targetRoleId);

        DB::transaction(function () use ($lims_permissions, $selected_permissions, $role) {
            foreach ($lims_permissions as $permission_name) {
                $permission = Permission::firstOrCreate(['name' => $permission_name]);

                if(in_array($permission_name, $selected_permissions)) {
                    if(!$role->hasPermissionTo($permission_name)) {
                        $role->givePermissionTo($permission);
                    }
                }
                else {
                    if($permission) $role->revokePermissionTo($permission_name);
                }
            }
        });

        cache()->forget('permissions');
        cache()->forget('role_has_permissions_list' . $request['role_id']);
        app(\App\Services\PermissionService::class)->clearRolePermissionsCache($request['role_id']);

        return redirect('role')->with('message', __('db.Permission updated successfully'));
    }

    public function destroy($id)
    {
        $this->authorizeRoleAdministration();

        if(!config('app.user_verified'))
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));
        abort_if(in_array((int) $id, [1, 2, 5], true), 422, __('db.Protected roles cannot be deleted'));
        abort_if(User::where('role_id', $id)->exists(), 422, __('db.Roles assigned to users cannot be deleted'));
        $lims_role_data = Roles::findOrFail($id);
        $lims_role_data->is_active = false;
        $lims_role_data->save();
        return redirect('role')->with('not_permitted', __('db.Data deleted successfully'));
    }

    private function authorizeRoleAdministration(): void
    {
        abort_unless(Auth::check() && (int) Auth::user()->role_id <= 2, 403);
    }
}
