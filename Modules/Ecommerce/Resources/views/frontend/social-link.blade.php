@extends('ecommerce::frontend.layout.main')

@section('content')
<section class="user-login-section">
    <div class="container">
        <div class="row"><div class="col-md-4 offset-md-4">
            <h2>{{ __('Link your customer account') }}</h2>
            <p>{{ __('An account already uses this email. Enter that customer account password and confirm the link to keep its orders and addresses.') }}</p>
            <p>{{ $pending['email'] }}</p>
            <form action="{{ route('customer.social.link.submit') }}" method="post">
                @csrf
                <label for="social-link-password">{{ __('Password') }}</label>
                <input id="social-link-password" name="password" type="password" class="form-control" required>
                @error('password')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                <div class="form-check mt-3">
                    <input id="social-link-confirm" name="confirm_link" type="checkbox" value="1" class="form-check-input" required>
                    <label for="social-link-confirm" class="form-check-label">{{ __('Link this provider to my customer account') }}</label>
                </div>
                @error('confirm_link')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                <button type="submit" class="button style1 d-block mt-3">{{ __('Link and continue') }}</button>
            </form>
            <a href="{{ route('customer.login') }}">{{ __('Use password sign-in instead') }}</a>
        </div></div>
    </div>
</section>
@endsection
