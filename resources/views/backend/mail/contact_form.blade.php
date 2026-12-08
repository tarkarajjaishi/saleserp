<div lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
<p><strong>{{ \App\Localization\WidgetTranslations::label('Name') }}:</strong> {{$contact_data['name']}}</p>
<p><strong>{{ \App\Localization\WidgetTranslations::label('Phone Number') }}:</strong> {{$contact_data['phone']}}</p>
<p><strong>{{ \App\Localization\WidgetTranslations::label('Email') }}:</strong> {{$contact_data['email']}}</p>
<p><strong>{{ \App\Localization\WidgetTranslations::label('Message') }}:</strong> {{$contact_data['message']}}</p>
</div>