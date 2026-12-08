<div lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
<h3>{{ \App\Localization\WidgetTranslations::label('Hello Admin!') }}</h3>
<p>{{$log_data['message']}}</p>
<p>{{ \App\Localization\WidgetTranslations::label('Thank you') }}</p>
</div>