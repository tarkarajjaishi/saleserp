<?php

namespace Modules\Ecommerce\Http\Controllers;

use App\Models\Customer;
use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Modules\Ecommerce\Services\CustomerVerificationService;
use Modules\Ecommerce\Services\SocialLoginCredentials;

class CustomerSocialLoginController extends Controller
{
    public function redirect(Request $request, string $provider)
    {
        $this->available($provider);
        abort_if(auth()->check(), 403);

        $validated = $request->validate(['return_to' => ['nullable', 'string', 'max:500']]);
        $destination = $this->destination($validated['return_to'] ?? null);
        $request->session()->put('ecommerce_social_attempt', [
            'provider' => $provider,
            'destination' => $destination,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return Socialite::driver($provider)->redirectUrl(route('customer.social.callback', $provider))
            ->scopes($provider === 'google' ? ['openid', 'email', 'profile'] : ['email'])
            ->redirect();
    }

    public function callback(Request $request, string $provider)
    {
        $this->available($provider);
        abort_if(auth()->check(), 403);
        $attempt = $request->session()->pull('ecommerce_social_attempt');
        $destination = $this->destination($attempt['destination'] ?? null);
        if (!is_array($attempt) || ($attempt['provider'] ?? null) !== $provider
            || ($attempt['expires_at'] ?? 0) < now()->timestamp) {
            return redirect($destination)->with('social_message', __('Your sign-in attempt expired. Please try again.'));
        }
        if ($request->filled('error')) {
            return redirect($destination)->with('social_message', __('Social sign-in was cancelled. You can still sign in with a password or check out as a guest.'));
        }

        try {
            $profile = Socialite::driver($provider)->redirectUrl(route('customer.social.callback', $provider))->user();
        } catch (InvalidStateException $exception) {
            return redirect($destination)->with('social_message', __('Your sign-in attempt expired. Please try again.'));
        } catch (GuzzleException $exception) {
            return redirect($destination)->with('social_message', __('The sign-in provider could not complete this request. Please try again.'));
        }

        $providerId = (string) $profile->getId();
        if ($providerId === '' || strlen($providerId) > 255) {
            return redirect($destination)->with('social_message', __('The sign-in provider did not return an account ID.'));
        }
        $identity = DB::table('ecommerce_customer_social_identities')
            ->where('provider', $provider)->where('provider_user_id', $providerId)->first();
        if ($identity) {
            $user = User::find($identity->user_id);
            return $this->signIn($request, $user, $destination);
        }

        $email = Str::lower(trim((string) $profile->getEmail()));
        $verified = $provider === 'google' && filter_var($profile->user['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $request->session()->put('ecommerce_social_pending', [
            'provider' => $provider,
            'provider_user_id' => $providerId,
            'name' => mb_substr(trim(strip_tags((string) $profile->getName())) ?: __('Customer'), 0, 255),
            'email' => $email,
            'verified_email' => $verified ? $email : null,
            'destination' => $destination,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        if (!$verified || strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->route('customer.social.email');
        }

        return $this->finish($request, $email);
    }

    public function email(Request $request)
    {
        $pending = $this->pending($request);
        if (!$pending) {
            return redirect()->route('customer.login')->with('social_message', __('Your sign-in attempt expired. Please try again.'));
        }
        return view('ecommerce::frontend.social-email', compact('pending'));
    }

    public function submitEmail(Request $request)
    {
        $email = Str::lower(trim($request->validate(['email' => ['required', 'email', 'max:255']])['email']));
        if (!$this->pending($request)) {
            return redirect()->route('customer.login')->with('social_message', __('Your sign-in attempt expired. Please try again.'));
        }
        return $this->finish($request, $email);
    }

    public function link(Request $request)
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
            'confirm_link' => ['accepted'],
        ]);
        $pending = $this->pending($request);
        if (!$pending || empty($pending['email'])) {
            return redirect()->route('customer.login')->with('social_message', __('Your sign-in attempt expired. Please try again.'));
        }
        $this->available($pending['provider']);
        abort_if(auth()->check() && (int) auth()->user()->role_id !== 5, 403);
        $user = User::where('email', $pending['email'])->where('role_id', 5)
            ->where('is_active', true)->where('is_deleted', false)->first();
        if (!$this->activeCustomer($user) || !Hash::check($validated['password'], $user->password)) {
            return back()->withErrors(['password' => __('The customer password is incorrect or the account is inactive.')]);
        }
        if (auth()->check() && auth()->id() !== $user->id) {
            abort(403);
        }

        try {
            DB::transaction(function () use ($pending, $user) {
                DB::table('ecommerce_customer_social_identities')->insert([
                    'user_id' => $user->id,
                    'provider' => $pending['provider'],
                    'provider_user_id' => $pending['provider_user_id'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            return back()->withErrors(['password' => __('This provider account is already linked. Sign in again.')]);
        }

        $request->session()->forget('ecommerce_social_pending');
        return $this->signIn($request, $user, $this->destination($pending['destination']));
    }

    private function finish(Request $request, string $email)
    {
        $pending = $this->pending($request);
        if (!$pending) {
            return redirect()->route('customer.login')->with('social_message', __('Your sign-in attempt expired. Please try again.'));
        }
        $this->available($pending['provider']);
        $request->session()->put('ecommerce_social_pending.email', $email);
        if (User::where('email', $email)->exists()) {
            return redirect()->route('customer.social.link');
        }

        $providerVerifiedEmail = filled($pending['verified_email'] ?? null) && $pending['verified_email'] === $email;

        try {
            $user = DB::transaction(function () use ($pending, $email, $providerVerifiedEmail) {
                $user = User::create([
                    'name' => $pending['name'],
                    'email' => $email,
                    'password' => Hash::make(Str::random(64)),
                    'phone' => '',
                    'role_id' => 5,
                    'is_active' => false,
                    'is_deleted' => false,
                ]);
                Customer::create([
                    'name' => $user->name,
                    'email' => $email,
                    'phone_number' => '',
                    'address' => '',
                    'city' => '',
                    'user_id' => $user->id,
                    'customer_group_id' => 1,
                    'is_active' => false,
                ]);
                // Link now only when the provider itself verified this email.
                // A typed email is linked after its owner opens the verification
                // link in this browser (AuthController::verify), so nobody can
                // attach their provider account to someone else's address.
                if ($providerVerifiedEmail) {
                    DB::table('ecommerce_customer_social_identities')->insert([
                        'user_id' => $user->id,
                        'provider' => $pending['provider'],
                        'provider_user_id' => $pending['provider_user_id'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $request->session()->forget('ecommerce_social_pending');
            return redirect()->route('customer.login')->with('social_message', __('This account was registered during sign-in. Please try again.'));
        }

        $request->session()->put('ecommerce_social_verification', [
            'user_id' => $user->id,
            'provider' => $pending['provider'],
            'provider_user_id' => $providerVerifiedEmail ? null : $pending['provider_user_id'],
            'destination' => $this->destination($pending['destination']),
        ]);
        $request->session()->forget('ecommerce_social_pending');
        app(CustomerVerificationService::class)->send($user);

        return redirect()->route('customer.login', ['verify' => 0]);
    }

    public function linkForm(Request $request)
    {
        $pending = $this->pending($request);
        if (!$pending) {
            return redirect()->route('customer.login')->with('social_message', __('Your sign-in attempt expired. Please try again.'));
        }
        return view('ecommerce::frontend.social-link', compact('pending'));
    }

    private function signIn(Request $request, ?User $user, string $destination)
    {
        if (!$this->activeCustomer($user)) {
            return redirect($destination)->with('social_message', __('This customer account is inactive or unavailable.'));
        }
        if (auth()->check() && auth()->id() !== $user->id) {
            abort(403);
        }
        auth()->login($user);
        $request->session()->regenerate();
        return redirect($destination);
    }

    private function activeCustomer(?User $user): bool
    {
        return $user && (int) $user->role_id === 5 && (bool) $user->is_active
            && !(bool) $user->is_deleted && Customer::where('user_id', $user->id)
                ->where('is_active', true)->exists();
    }

    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get('ecommerce_social_pending');
        return is_array($pending) && ($pending['expires_at'] ?? 0) >= now()->timestamp ? $pending : null;
    }

    private function available(string $provider): void
    {
        abort_unless(in_array($provider, ['google', 'facebook'], true), 404);
        $credentials = app(SocialLoginCredentials::class);
        abort_unless($credentials->enabled($provider), 404);
        $credentials->apply($provider);
    }

    private function destination(?string $path): string
    {
        if ($path === '/checkout' || (is_string($path) && preg_match('#^/product/[a-zA-Z0-9_%.-]+/[0-9]+$#D', $path))) {
            return $path;
        }
        return route('customer.profile');
    }
}
