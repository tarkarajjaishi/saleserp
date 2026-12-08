<?php

namespace Modules\Ecommerce\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Customer;
use Modules\Ecommerce\Mail\VerifyCode;
use App\Models\MailSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Ecommerce\Services\CustomerEmailConflict;
use Illuminate\Support\Str;
use Modules\Ecommerce\Services\CustomerVerificationService;
use Mail;
use Session;

class AuthController extends Controller
{
    use \App\Traits\MailInfo;

    public function register()
    {
        return view('ecommerce::frontend.registration');
    }

    public function processRegisterCustomer(Request $request)
    {
        $this->validate($request, [
            'email'       => 'required|email|max:255|unique:users,email',
            'password'    => 'required|min:6|confirmed'
        ]);

        try {
            $user = DB::transaction(function () use ($request) {
                $data =  [
                    'name'        => trim(htmlspecialchars($request->input('name'))),
                    'email'       => trim(htmlspecialchars($request->input('email'))),
                    'password'    => trim(bcrypt($request->input('password'))),
                    'phone'       => '',
                    'role_id'     => 5,
                    'is_active'   => 0,
                    'is_deleted'  => 0
                ];

                $user = User::create($data);

                $id = $user->id;

                $customerData =  [
                    'name'               => trim(htmlspecialchars($request->input('name'))),
                    'email'              => trim(htmlspecialchars($request->input('email'))),
                    'phone_number'       => '',
                    'address'            => '',
                    'city'               => '',
                    'user_id'            => $id,
                    'customer_group_id'  => 1,
                    'is_active'          => 0,
                ];

                Customer::create($customerData);

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            CustomerEmailConflict::rethrow($exception, 'email');
        }

        $this->sendVerificationEmail($user);

        return redirect()->route('customer.login', ['verify' => 0]);
    }

    public function verify(Request $request, $id)
    {
        abort_unless($request->hasValidSignature(), 403);

        DB::transaction(function () use ($id) {
            $user = User::where('role_id', 5)
                ->where('is_deleted', false)
                ->lockForUpdate()
                ->findOrFail($id);
            $customer = Customer::where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$user->is_active || !$customer->is_active) {
                $user->update(['is_active' => true]);
                $customer->update(['is_active' => true]);
            }
        });

        $social = $request->session()->pull('ecommerce_social_verification');
        $provider = is_array($social) ? ($social['provider'] ?? null) : null;
        // Same source as the social controller: this store's saved keys,
        // not config('services.*'), which is only filled during OAuth requests.
        $socialEnabled = in_array($provider, ['google', 'facebook'], true)
            && app(\Modules\Ecommerce\Services\SocialLoginCredentials::class)->enabled($provider);
        if ($socialEnabled && (int) ($social['user_id'] ?? 0) === (int) $id) {
            abort_if(auth()->check() && auth()->id() !== (int) $id, 403);
            $user = User::findOrFail($id);
            $providerUserId = $social['provider_user_id'] ?? null;
            if (is_string($providerUserId) && $providerUserId !== '') {
                try {
                    DB::table('ecommerce_customer_social_identities')->insert([
                        'user_id' => $user->id,
                        'provider' => $provider,
                        'provider_user_id' => $providerUserId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException $exception) {
                    return redirect()->route('customer.login', ['verify' => 1]);
                }
            }
            auth()->login($user);
            $request->session()->regenerate();
            return redirect($this->socialDestination($social['destination'] ?? null));
        }

        return redirect()->route('customer.login', ['verify' => 1]);
    }

    public function resendVerification(Request $request)
    {
        $email = Str::lower(trim($request->validate([
            'email' => ['required', 'email', 'max:255'],
        ])['email']));

        $user = User::where('email', $email)
            ->where('role_id', 5)
            ->where('is_active', false)
            ->where('is_deleted', false)
            ->whereIn('id', Customer::query()->select('user_id')->where('is_active', false))
            ->first();

        if ($user) {
            $this->sendVerificationEmail($user);
        }

        return back()->with(
            'verification_status',
            'If an unverified customer account matches that email, a new verification link has been sent.'
        );
    }

    public function login($verify='')
    {
        return view('ecommerce::frontend.login', compact('verify'));
    }

    public function processLogin(Request $request)
    {
        $validated = $request->validate([
            'email' => ['nullable', 'email', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'required_without:email'],
            'password' => ['required', 'string', 'min:6'],
        ]);

        $field = !empty($validated['phone']) ? 'phone' : 'email';
        $identifier = $validated[$field];
        $user = User::where($field, $identifier)
            ->where('role_id', 5)
            ->where('is_active', true)
            ->where('is_deleted', false)
            ->first();

        $customerIsActive = $user && Customer::where('user_id', $user->id)
            ->where('is_active', true)
            ->exists();

        if ($user && $customerIsActive && Hash::check($validated['password'], $user->password)) {
            auth()->login($user);

            if ($request->boolean('checkout')) {
                return redirect()->back();
            }

            return redirect()->route('customer.profile');
        }

        Session::flash('message', 'Invalid login credentials');
        Session::flash('type', 'danger');

        return view('ecommerce::frontend.login');
    }

    public function getEmail()
    {
        return view('ecommerce::frontend.forgot-password');
    }

    public function checkEmail(Request $request)
    {
        $email = $request->validate(['email' => ['required', 'email']])['email'];
        $user = User::where('email', $email)
            ->where('role_id', 5)
            ->where('is_deleted', false)
            ->first();
        if(!empty($user)) {
            $mail_setting = MailSetting::latest()->first();
            $this->setMailInfo($mail_setting);

            $data = [
                'code' => random_int(100000, 999999),
                'id'   => $user->id
            ];

            Mail::to($email)->send(new VerifyCode($data));

            session()->put('ecommerce_password_reset_challenge', [
                'user_id' => $user->id,
                'code_hash' => hash('sha256', (string) $data['code']),
                'expires_at' => now()->addMinutes(15)->timestamp,
            ]);

            return view('ecommerce::frontend.verify-code',compact('user'));
        } else {
            Session::flash('message', 'This email is not in our system!');
            Session::flash('type', 'danger');

            return view('ecommerce::frontend.forgot-password');
        }
    }

    public function getPass(Request $request)
    {
        $validated = $request->validate([
            'id' => ['required', 'integer'],
            'code' => ['required', 'digits:6'],
        ]);
        $challenge = session('ecommerce_password_reset_challenge');
        $valid = is_array($challenge)
            && (int) ($challenge['user_id'] ?? 0) === (int) $validated['id']
            && (int) ($challenge['expires_at'] ?? 0) >= now()->timestamp
            && hash_equals((string) ($challenge['code_hash'] ?? ''), hash('sha256', $validated['code']));

        if (!$valid) {
            return back()->withErrors(['code' => 'The verification code is invalid or expired.']);
        }

        session()->forget('ecommerce_password_reset_challenge');
        session()->put('ecommerce_password_reset_authorization', [
            'user_id' => (int) $validated['id'],
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->route('customer.changePasswordForm');
    }

    public function showChangePassword()
    {
        $authorization = session('ecommerce_password_reset_authorization');
        abort_unless(
            is_array($authorization)
                && (int) ($authorization['expires_at'] ?? 0) >= now()->timestamp,
            403
        );

        $id = (int) $authorization['user_id'];
        return view('ecommerce::frontend.change-password', compact('id'));
    }

    public function changePass(Request $request)
    {
        $validated = $request->validate([
            'id' => ['required', 'integer'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);
        $authorization = session('ecommerce_password_reset_authorization');
        $valid = is_array($authorization)
            && (int) ($authorization['user_id'] ?? 0) === (int) $validated['id']
            && (int) ($authorization['expires_at'] ?? 0) >= now()->timestamp;

        if (!$valid) {
            return back()->withErrors(['code' => 'Password reset authorization is missing or expired.']);
        }

        session()->forget('ecommerce_password_reset_authorization');

        $user = User::where('role_id', 5)
            ->where('is_deleted', false)
            ->findOrFail($validated['id']);
        $user->password = bcrypt($validated['password']);
        $user->save();

        Session::flash('message', 'Your password has been updated.');
        Session::flash('type', 'danger');

        return redirect()->route('customer.login');
    }

    public function logout(Request $request)
    {
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/customer/login');
    }
    //customer mobile otp login
    public function mobileLogin(Request $request){
        return $this->processLogin($request);
    }

    // Retained for legacy clients, but deliberately does not reveal account existence.
    public function mobileExistStatus(Request $request)
    {
        $this->validatedPhone($request, 'phone');

        return response()->json([
            'status' => true,
            'message' => 'Mobile number request accepted.',
        ]);
    }

    public function mobileSignUp(Request $request)
    {
        $phone = $this->normalizePhone((string) $request->input('guest_phone'));
        $email = Str::lower(trim((string) $request->input('guest_email')));
        $request->merge(['guest_phone' => $phone, 'guest_email' => $email]);

        $validated = $request->validate([
            'guest_name' => ['required', 'string', 'max:255'],
            'guest_phone' => ['required', 'regex:/^\+?[0-9]{7,20}$/', 'unique:users,phone'],
            'guest_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'guest_password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'guest_name.required' => 'The Name field is required',
            'guest_phone.required' => 'The Mobile Number field is required',
        ]);

        try {
            $user = DB::transaction(function () use ($validated) {
                $user = User::create([
                    'name' => trim($validated['guest_name']),
                    'email' => $validated['guest_email'],
                    'password' => Hash::make($validated['guest_password']),
                    'phone' => $validated['guest_phone'],
                    'role_id' => 5,
                    'is_active' => false,
                    'is_deleted' => false,
                ]);

                Customer::create([
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone_number' => $user->phone,
                    'address' => '',
                    'city' => '',
                    'user_id' => $user->id,
                    'customer_group_id' => 1,
                    'is_active' => false,
                ]);

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            CustomerEmailConflict::rethrow($exception, 'guest_email');
        }

        $this->sendVerificationEmail($user);

        return redirect()->back()->with([
            'success' => 'Registration received. Check your email to verify your account.',
        ]);
    }


    public function getMobileLogin(){

        $user = auth()->user();
        $id = $user->id;
        $customer = Customer::where('user_id', $user->id)->first(); dd($customer);
        return view('ecommerce::frontend.dashboard', compact('customer'));

    }

    private function sendVerificationEmail(User $user): void
    {
        app(CustomerVerificationService::class)->send($user);
    }

    private function validatedPhone(Request $request, string $field): string
    {
        $phone = $this->normalizePhone((string) $request->input($field));
        $request->merge([$field => $phone]);

        return $request->validate([
            $field => ['required', 'regex:/^\+?[0-9]{7,20}$/'],
        ])[$field];
    }

    private function normalizePhone(string $phone): string
    {
        return preg_replace('/[\s\-().]+/', '', trim($phone)) ?? '';
    }

    private function socialDestination(?string $path): string
    {
        if ($path === '/checkout' || (is_string($path) && preg_match('#^/product/[a-zA-Z0-9_%.-]+/[0-9]+$#D', $path))) {
            return $path;
        }
        return route('customer.profile');
    }
}
