<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ config('localization.direction', 'ltr') }}" xmlns="http://www.w3.org/1999/xhtml" xmlns:o="urn:schemas-microsoft-com:office:office">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title></title>
    <!--[if mso]>
  <noscript>
    <xml>
      <o:OfficeDocumentSettings>
        <o:PixelsPerInch>96</o:PixelsPerInch>
      </o:OfficeDocumentSettings>
    </xml>
  </noscript>
  <![endif]-->
    <style>
        table,
        td,
        div,
        h1,
        p {
            font-family: Arial, sans-serif;
        }
    </style>
</head>

<body style="margin:0;padding:0;">
    <table role="presentation" style="width:100%;border-collapse:collapse;border:0;border-spacing:0;background:#ffffff;">
        <tr>
            <td align="center" style="padding:0;">
                <table role="presentation" style="width:602px;border-collapse:collapse;border:1px solid #cccccc;border-spacing:0;text-align:{{ config('localization.direction') === 'rtl' ? 'right' : 'left' }};">
                    <tr>
                        <td align="center" style="padding:40px 0 30px 0;background:#CCC;">
                            @if(gen_setting()->site_logo)
                            <a href="{{url('/')}}"><img src="{{url('logo', gen_setting()->site_logo)}}" width="200" style="height:auto;display:block;"></a>
                            @else
                            <a href="{{url('/')}}">
                                <h1 class="d-inline">{{gen_setting()->site_title}}</h1>
                            </a>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:36px 30px 42px 30px;">
                            <table role="presentation" style="width:100%;border-collapse:collapse;border:0;border-spacing:0;">
                                <tr>
                                    <td style="padding:0 0 36px 0;color:#153643;">
                                        <h1>{{ \App\Localization\WidgetTranslations::label('Payment Details') }}</h1>
                                        <p><strong>{{ \App\Localization\WidgetTranslations::label('Sale Reference') }}:</strong>{{$payment_data['sale_reference']}}</p>
                                        <p><strong>{{ \App\Localization\WidgetTranslations::label('Payment Reference') }}:</strong>{{$payment_data['payment_reference']}}</p>
                                        <p><strong>{{ \App\Localization\WidgetTranslations::label('Payment Method') }}:</strong>{{$payment_data['payment_method']}}</p>
                                        <p><strong>{{ \App\Localization\WidgetTranslations::label('Grand Total') }}:</strong>{{$payment_data['currency']}} {{$payment_data['grand_total']}}</p>
                                        <p><strong>{{ \App\Localization\WidgetTranslations::label('Paid Amount') }}:</strong>{{$payment_data['currency']}} {{$payment_data['paid_amount']}}</p>
                                        <p><strong>{{ \App\Localization\WidgetTranslations::label('Due') }}:</strong>{{$payment_data['currency']}} {{number_format((float)($payment_data['due']), gen_setting()->decimal, '.', '')}}</p>
                                        <p>{{ \App\Localization\WidgetTranslations::label('Thank You') }}</p>

                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:30px;background:#333;">
                            <table role="presentation" style="width:100%;border-collapse:collapse;border:0;border-spacing:0;font-size:9px;font-family:Arial,sans-serif;">
                                <tr>
                                    <td style="padding:0;width:50%;" align="center">
                                        <p style="margin:0;font-size:14px;line-height:16px;font-family:Arial,sans-serif;color:#ffffff;">
                                            &copy; {{gen_setting()->site_title}} {{date('Y')}}<br />
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>