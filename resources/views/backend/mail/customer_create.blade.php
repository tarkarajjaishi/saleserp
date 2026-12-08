<div lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
<h1>Congratulation {{$customer_data['name']}}!</h1>
<h3>{{ \App\Localization\WidgetTranslations::label('Hope that our service will satisfy you') }}</h3>
<p>{{ \App\Localization\WidgetTranslations::label('Thank you') }}</p>
</div>