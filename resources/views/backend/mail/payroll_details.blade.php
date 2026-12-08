<div lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}">
<h1>Hey {{$payroll_data['name']}}!</h1>
<p>Reference No: {{$payroll_data['reference_no']}}</p>
<p>Your salary {{$payroll_data['currency']}} {{$payroll_data['amount']}} is paid.</p>
<p>{{ \App\Localization\WidgetTranslations::label('Thank you') }}</p>
</div>