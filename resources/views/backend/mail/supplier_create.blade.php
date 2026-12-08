<div lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
<h1>Congratulation {{$supplier_data['name']}}!</h1>
<h3>{{ \App\Localization\WidgetTranslations::label('Hope that our deal will be prosperous') }}</h3>
<p>{{ \App\Localization\WidgetTranslations::label('Thank you') }}</p>
</div>