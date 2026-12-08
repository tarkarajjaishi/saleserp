<div lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
<h1>Congratulation {{$biller_data['name']}}!</h1>
<h3>{{ \App\Localization\WidgetTranslations::label('Hope that you will be dedicated and honest with your job') }}</h3>
<p>{{ \App\Localization\WidgetTranslations::label('Thank you') }}</p>
</div>