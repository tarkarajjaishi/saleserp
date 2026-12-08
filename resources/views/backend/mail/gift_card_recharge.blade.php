<div lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
<h1>Hey {{$name}}!</h1>
<h3>{{$amount}} {{gen_setting()->currency}} has successfully recharged in your GiftCard. Card no: {{$card_no}}.</h3>
<p>Your current balance is: {{$balance}}</p>
<p>{{ \App\Localization\WidgetTranslations::label('Thank you') }}</p>
</div>