<div lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
<h1>Congratulation {{$holiday_data['name']}}!</h1>
<h3>{{ \App\Localization\WidgetTranslations::label('Your requested holiday has just approved.') }}</h3>
<p>{{ \App\Localization\WidgetTranslations::label('Thank you') }}</p>
</div>