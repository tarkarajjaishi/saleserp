@php
    $socialReturnTo = $returnTo ?? null;
    $socialCredentials = app(\Modules\Ecommerce\Services\SocialLoginCredentials::class);
    $socialProviders = array_filter([
        'google' => __('Continue with Google'),
        'facebook' => __('Continue with Facebook'),
    ], fn ($label, $provider) => $socialCredentials->enabled($provider, $ecommerce_setting ?? null), ARRAY_FILTER_USE_BOTH);
@endphp
@foreach($socialProviders as $socialProvider => $socialLabel)
    <a class="button style1 d-block text-center mt-2" href="{{ route('customer.social.redirect', ['provider' => $socialProvider, 'return_to' => $socialReturnTo]) }}">{{ $socialLabel }}</a>
@endforeach
