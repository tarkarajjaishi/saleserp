@extends('ecommerce::frontend.layout.main')

@section('content')
<section class="my-5">
    <div class="container">
        <div class="col-lg-6 mx-auto text-center">
            @if($attempt->state === \Modules\Ecommerce\Services\StorefrontPaymentService::FAILED)
                <h1>{{ __('db.Payment failed') }}</h1>
                <p>{{ __('db.The payment was not completed. You can retry payment for the same order.') }}</p>
            @else
                <h1>{{ __('db.Payment pending') }}</h1>
                <p>
                    @if($cancelled ?? false)
                        {{ __('db.The payment checkout was closed. No payment will be recorded until the provider confirms it.') }}
                    @else
                        {{ __('db.We are waiting for secure confirmation from the payment provider.') }}
                    @endif
                </p>
            @endif

            <p class="lead">
                {{ $attempt->currency_code }}
                {{ number_format((float) $attempt->provider_amount, $attempt->minor_unit) }}
            </p>

            <div id="payment-state" class="alert {{ $attempt->state === 'failed' ? 'alert-danger' : 'alert-info' }}">
                {{ ucfirst($attempt->state) }}
            </div>

            @if($attempt->state === \Modules\Ecommerce\Services\StorefrontPaymentService::FAILED)
                <form method="POST" action="{{ route('ecommerce.payment.retry', $attempt->provider) }}">
                    @csrf
                    <button class="button style1 w-100" type="submit">{{ __('db.Try payment again') }}</button>
                </form>
            @else
                <a class="button style1 d-block w-100" href="{{ route('online.payment') }}">
                    {{ __('db.Continue to payment') }}
                </a>
            @endif
        </div>
    </div>
</section>
@endsection

@section('script')
@if($attempt->state === \Modules\Ecommerce\Services\StorefrontPaymentService::PENDING)
<script>
(() => {
    const stateBox = document.getElementById('payment-state');
    const statusUrl = @json($statusUrl);
    let checks = 0;
    const timer = setInterval(async () => {
        checks++;
        try {
            const response = await fetch(statusUrl, {headers: {'Accept': 'application/json'}});
            if (!response.ok) return;
            const result = await response.json();
            stateBox.textContent = result.state ? result.state.charAt(0).toUpperCase() + result.state.slice(1) : 'Pending';
            if (result.redirect) {
                clearInterval(timer);
                window.location.assign(result.redirect);
                return;
            }
            if (result.state === 'failed') {
                clearInterval(timer);
                window.location.reload();
                return;
            }
        } catch (error) {
            // A temporary polling failure must never change payment state.
        }
        if (checks >= 45) clearInterval(timer);
    }, 2000);
})();
</script>
@endif
@endsection
