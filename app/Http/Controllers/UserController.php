<?php

namespace App\Http\Controllers;

use Hash;
use Mail;
use Keygen;
use App\Models\User;
use App\Models\Roles;
use App\Models\Biller;
use App\Models\Account;
use App\Models\Customer;
use App\Mail\UserDetails;
use App\Models\Warehouse;
use App\Models\MailSetting;
use Illuminate\Http\Request;
use App\Models\CustomerGroup;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    use \App\Traits\MailInfo;

    public function index()
    {
        $role = $this->authorizePermission('users-index');
        $all_permission = $role->permissions->pluck('name')->all();
        $lims_user_list = User::where('is_deleted', false)->get();
        $numberOfUserAccount = User::where('is_active', true)->count();
        return view('backend.user.index', compact('lims_user_list', 'all_permission', 'numberOfUserAccount'));
    }

    public function create()
    {
        $this->authorizePermission('users-add');
        $lims_role_list = Roles::where('is_active', true)->get();
        $lims_biller_list = Biller::where('is_active', true)->get();
        $lims_warehouse_list = Warehouse::where('is_active', true)->get();
        $lims_customer_group_list = CustomerGroup::where('is_active', true)->get();
        $numberOfUserAccount = User::where('is_active', true)->count();
        $lims_account_list = app(\App\Services\PaymentAccountService::class)->validOperationalAccounts();
        return view('backend.user.create', compact('lims_role_list', 'lims_biller_list', 'lims_warehouse_list', 'lims_account_list', 'lims_customer_group_list', 'numberOfUserAccount'));
    }

    public function generatePassword()
    {
        $id = Keygen::numeric(6)->generate();
        return $id;
    }

    public function store(Request $request)
    {
        $this->authorizePermission('users-add');

        if ($request->filled('account_id')) {
            app(\App\Services\PaymentAccountService::class)->assertValidId((int) $request->account_id);
        }
        $this->validate($request, [
            'name' => [
                'required',
                'string',
                'max:255',
                    Rule::unique('users')->where(function ($query) {
                    return $query->where('is_deleted', false);
                }),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                    Rule::unique('users')->where(function ($query) {
                    return $query->where('is_deleted', false);
                }),
            ],
            'password' => ['required', 'string', 'min:6'],
            'phone_number' => ['required', 'string', 'max:255'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if($request->role_id == 5) {
            $this->validate($request, [
                'phone_number' => [
                    'max:255',
                        Rule::unique('customers')->where(function ($query) {
                        return $query->where('is_active', 1);
                    }),
                ],
            ]);
        }
        $data = $request->only([
            'name', 'email', 'password', 'phone_number', 'company_name', 'role_id',
            'biller_id', 'warehouse_id', 'account_id', 'kitchen_id', 'service_staff',
            'is_active', 'customer_name', 'customer_group_id', 'address', 'city',
        ]);
        $toast_notify = [
            'type' => 'success',
            'message' => 'User created successfully',
            'action' => null,
        ];
        $mail_setting = MailSetting::latest()->first();
        if($mail_setting) {
            $this->setMailInfo($mail_setting);
            try {
                Mail::to($data['email'])->send(new UserDetails($data));
            }
            catch(\Exception $e){
                 $toast_notify['message'] = 'User created successfully, but email failed to send.';
                $toast_notify['action'] = [
                    'label' => 'Fix Mail Settings',
                    'url' => route('setting.mail'),
                ];
            }
        }
        if(!isset($data['is_active']))
            $data['is_active'] = false;
        $data['is_deleted'] = false;
        $data['password'] = bcrypt($data['password']);
        $data['phone'] = $data['phone_number'];
        app(\App\Services\WarehouseAccessService::class)->assertValidUserAssignment(
            (int) $data['role_id'],
            $data['warehouse_id'] ?? null,
            (int) $data['role_id'] === 5
        );
        $user_data = User::create($data);
        if($data['role_id'] == 5) {
            $data['user_id'] = $user_data->id;
            $data['name'] = $data['customer_name'];
            $data['phone_number'] = $data['phone'];
            $data['is_active'] = true;
            Customer::create($data);
        }
        return redirect('user')->with('toast_notify', $toast_notify);
    }

    public function edit($id)
    {
        $this->authorizePermission('users-edit');
        $lims_user_data = User::findOrFail($id);
        $lims_role_list = Roles::where('is_active', true)->get();
        $lims_biller_list = Biller::where('is_active', true)->get();
        $lims_warehouse_list = Warehouse::where('is_active', true)->get();
        $lims_account_list = app(\App\Services\PaymentAccountService::class)->validOperationalAccounts();
        return view('backend.user.edit', compact('lims_user_data', 'lims_role_list', 'lims_biller_list', 'lims_warehouse_list', 'lims_account_list'));
    }

    public function update(Request $request, $id)
    {
        $this->authorizePermission('users-edit');

        if(!config('app.user_verified'))
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));

        if ($request->filled('account_id')) {
            app(\App\Services\PaymentAccountService::class)->assertValidId((int) $request->account_id);
        }

        $this->validate($request, [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('users')->ignore($id)->where(function ($query) {
                    return $query->where('is_deleted', false);
                }),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                    Rule::unique('users')->ignore($id)->where(function ($query) {
                    return $query->where('is_deleted', false);
                }),
            ],
            'role_id' => ['sometimes', 'integer', 'exists:roles,id'],
            'is_active' => ['sometimes', 'boolean'],
            'service_staff' => ['sometimes', 'boolean'],
        ]);

        $input = $request->only([
            'name', 'email', 'phone', 'company_name', 'role_id', 'biller_id',
            'warehouse_id', 'account_id', 'kitchen_id', 'service_staff', 'is_active',
        ]);
        $input['service_staff'] = $request->boolean('service_staff');
        if(!isset($input['is_active']))
            $input['is_active'] = false;
        if(!empty($request['password']))
            $input['password'] = bcrypt($request['password']);
        $lims_user_data = User::findOrFail($id);
        $roleId = (int) ($input['role_id'] ?? $lims_user_data->role_id);
        $warehouseId = $input['warehouse_id'] ?? null;
        app(\App\Services\WarehouseAccessService::class)->assertValidUserAssignment(
            $roleId,
            $warehouseId,
            false,
            $lims_user_data
        );
        DB::transaction(function () use ($lims_user_data, $input, $warehouseId) {
            $lims_user_data->update($input);
            if ($employee = \App\Models\Employee::withoutGlobalScope('authorized_warehouse')->where('user_id', $lims_user_data->id)->first()) {
                $employee->warehouse_id = $warehouseId ?: null;
                $employee->saveQuietly();
            }

            if (isset($input['password'])) {
                $this->createActivityLog([
                    'date' => now()->toDateString(),
                    'user_id' => Auth::id(),
                    'action' => 'User Password Changed',
                    'reference_no' => (string) $lims_user_data->id,
                    'item_description' => 'Affected user: '.e($lims_user_data->name).' ('.e($lims_user_data->email).', ID '.$lims_user_data->id.')',
                ]);
            }
        });

        cache()->forget('user_role');
        return redirect('user')->with('message2', __('db.Data updated successfullly'));
    }

    public function toggleStatus(Request $request)
    {
        $this->authorizePermission('users-edit');

        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:users,id'],
            'is_active' => ['required', 'boolean'],
        ]);

        if(!config('app.user_verified'))
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));
        
        $user = User::find($validated['id']);

        if ($user) {
            $user->is_active = $validated['is_active'];
            $user->save();

            return response()->json(['success' => true, 'message' => 'User status updated successfully.']);
        }

        return response()->json(['success' => false, 'message' => 'User not found.']);
    } 

    public function superadminProfile($id)
    {
        $lims_user_data = User::find($id);
        return view('landlord.profile', compact('lims_user_data'));
    }

    public function profile($id)
    {
        $this->authorizeSelf($id);
        $lims_user_data = User::findOrFail($id);
        return view('backend.user.profile', compact('lims_user_data'));
    }

    public function profileUpdate(Request $request, $id)
    {
        $this->authorizeSelf($id);

        if(!config('app.user_verified'))
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($id)],
            'phone' => ['required', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
        ]);
        $lims_user_data = User::findOrFail($id);
        $lims_user_data->update($input);
        return redirect()->back()->with('message3', __('db.Data updated successfullly'));
    }

    public function changePassword(Request $request, $id)
    {
        $this->authorizeSelf($id);

        if(!config('app.user_verified'))
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));

        $input = $request->all();
        $lims_user_data = User::findOrFail($id);
        if($input['new_pass'] != $input['confirm_pass'])
            return redirect("user/" .  "profile/" . $id )->with('message2', __("db.Please Confirm your new password"));

        if (Hash::check($input['current_pass'], $lims_user_data->password)) {
            DB::transaction(function () use ($lims_user_data, $input) {
                $lims_user_data->password = bcrypt($input['new_pass']);
                $lims_user_data->save();
                $this->createActivityLog([
                    'date' => now()->toDateString(),
                    'user_id' => Auth::id(),
                    'action' => 'User Password Changed',
                    'reference_no' => (string) $lims_user_data->id,
                    'item_description' => 'Affected user: '.e($lims_user_data->name).' ('.e($lims_user_data->email).', ID '.$lims_user_data->id.')',
                ]);
            });
        }
        else {
            return redirect("user/" .  "profile/" . $id )->with('message1', __("db.Current Password does not match"));
        }
        auth()->logout();
        return redirect('/');
    }

    public function deleteBySelection(Request $request)
    {
        $this->authorizePermission('users-delete');
        $user_id = $request->validate([
            'userIdArray' => ['required', 'array'],
            'userIdArray.*' => ['integer', 'exists:users,id'],
        ])['userIdArray'];
        
        foreach ($user_id as $id) {
            $lims_user_data = User::find($id);
            $lims_user_data->is_deleted = true;
            $lims_user_data->is_active = false;
            $lims_user_data->save();
        }
        return 'User deleted successfully!';
    }

    public function destroy($id)
    {
        $this->authorizePermission('users-delete');

        if(!config('app.user_verified'))
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));

        $lims_user_data = User::find($id);
        $lims_user_data->is_deleted = true;
        $lims_user_data->is_active = false;
        $lims_user_data->save();
        if(Auth::id() == $id){
            auth()->logout();
            return redirect('/login');
        }
        else
            return redirect('user')->with('message3', __('db.Data deleted successfullly'));
    }

    public function notificationUsers()
    {
        $notification_users = DB::table('users')->where([
            ['is_active', true],
            ['id', '!=', Auth::user()->id],
            ['role_id', '!=', '5']
        ])->get();

        $html = '';
        foreach($notification_users as $user){
            $html .='<option value="'.$user->id.'">'.$user->name . ' (' . $user->email. ')'.'</option>';
        }

        return response()->json($html);
    }

    public function allUsers()
    {
        $lims_user_list = DB::table('users')->where('is_active', true)->get();

        $html = '';
        foreach($lims_user_list as $user){
            $html .='<option value="'.$user->id.'">'.$user->name . ' (' . $user->phone. ')'.'</option>';
        }

        return response()->json($html);
    }

    private function authorizePermission(string $permission): Role
    {
        $role = Auth::check() ? Role::find(Auth::user()->role_id) : null;
        abort_unless($role && $role->permissions->contains('name', $permission), 403);

        return $role;
    }

    private function authorizeSelf($id): void
    {
        abort_unless(Auth::check() && (int) Auth::id() === (int) $id, 403);
    }
}
