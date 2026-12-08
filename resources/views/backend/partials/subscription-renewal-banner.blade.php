@if (!empty($subscriptionRenewalReminder) && (int) Auth::user()->role_id <= 2)
    <div class="col-12">
        <div class="subscription-renewal-banner bg-danger text-white rounded p-3 mb-3 d-flex flex-wrap align-items-center justify-content-between" role="alert">
            <span class="mr-3">
                @if ($subscriptionRenewalReminder['days'] === 0)
                    {{ __('db.subscription_expires_today') }}
                @else
                    {{ __('db.subscription_expires_in_days') }} <strong>{{ $subscriptionRenewalReminder['days'] }}</strong>.
                @endif
                {{ __('db.subscription_renew_uninterrupted') }}
            </span>
            <a class="btn btn-light btn-sm my-1" href="{{ $subscriptionRenewalReminder['url'] }}">{{ __('db.subscription_renew_now') }}</a>
        </div>
    </div>
@endif
