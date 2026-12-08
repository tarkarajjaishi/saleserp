<?php

namespace Modules\Ecommerce\Services;

use App\Models\Customer;
use Illuminate\Support\Facades\Auth;

class CustomerAccessService
{
    public function current(): Customer
    {
        $user = Auth::user();
        abort_unless(
            $user && (int) $user->role_id === 5 && (bool) $user->is_active && !(bool) $user->is_deleted,
            403,
            ($user && (int) $user->role_id !== 5)
                ? __('You are signed in as staff. Sign out, or open the store in a private window, to shop as a customer.')
                : __('Your customer account is not active.')
        );

        $customer = Customer::where('user_id', $user->id)->where('is_active', true)->first();
        abort_unless($customer, 403);

        return $customer;
    }
}
