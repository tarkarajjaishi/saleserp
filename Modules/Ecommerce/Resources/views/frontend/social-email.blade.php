@extends('ecommerce::frontend.layout.main')

@section('content')
<section class="user-login-section">
    <div class="container">
        <div class="row"><div class="col-md-4 offset-md-4">
            <h2>{{ __('Verify your email') }}</h2>
            <p>{{ __('Enter your email address. We will send you a verification link to activate your account.') }}</p>
            <form action="{{ route('customer.social.email.submit') }}" method="post">
                @csrf
                <label for="social-email">{{ __('Email') }}</label>
                <input id="social-email" name="email" type="email" class="form-control" value="{{ old('email', $pending['email'] ?? '') }}" required>
                @error('email')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                <button type="submit" class="button style1 d-block mt-3">{{ __('Send verification email') }}</button>
            </form>
        </div></div>
    </div>
</section>
@endsection
