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
										<h1>{{ \App\Localization\WidgetTranslations::label('Transfer Details') }}</h1>
										<p><strong>{{ \App\Localization\WidgetTranslations::label('Date') }}:</strong>{{$mailData['date']}}</p>
										<p><strong>{{ \App\Localization\WidgetTranslations::label('Reference') }}:</strong>{{$mailData['reference_no']}}</p>
										<p>
											<strong>{{ \App\Localization\WidgetTranslations::label('Transfer Status') }}:</strong>
											@if($mailData['status']==1){{ \App\Localization\WidgetTranslations::label('Completed') }}
											@elseif($mailData['status']==2){{ \App\Localization\WidgetTranslations::label('Pending') }}
											@elseif($mailData['status']==2){{ \App\Localization\WidgetTranslations::label('Sent') }}
											@endif
										</p>
										<p>
											<strong>{{ \App\Localization\WidgetTranslations::label('Transfer From') }}:</strong> {{ $mailData['from_warehouse']}} <br>
											<strong>{{ \App\Localization\WidgetTranslations::label('Transfer To') }}:</strong> {{ $mailData['to_warehouse']}}
										</p>

										<h3>{{ \App\Localization\WidgetTranslations::label('Transfer Table') }}</h3>
										<table style="border-collapse: collapse; width: 100%;">
											<thead>
												<th style="border: 1px solid #000; padding: 5px">#</th>
												<th style="border: 1px solid #000; padding: 5px">{{ \App\Localization\WidgetTranslations::label('Product') }}</th>
												<th style="border: 1px solid #000; padding: 5px">{{ \App\Localization\WidgetTranslations::label('Qty') }}</th>
												<th style="border: 1px solid #000; padding: 5px">{{ \App\Localization\WidgetTranslations::label('Unit Cost') }}</th>
												<th style="border: 1px solid #000; padding: 5px">{{ \App\Localization\WidgetTranslations::label('Tax') }}</th>
												<th style="border: 1px solid #000; padding: 5px">{{ \App\Localization\WidgetTranslations::label('SubTotal') }}</th>
											</thead>
											<tbody>
												@php
												$i = 0;
												@endphp
												@foreach($mailData['products'] as $key=>$product)
												<tr>
													<td style="border: 1px solid #000; padding: 5px">{{ ++$i }}</td>
													<td style="border: 1px solid #000; padding: 5px">{{$product}}</td>
													<td style="border: 1px solid #000; padding: 5px">{{$mailData['qty'][$key].' '.$mailData['unit'][$key]}}</td>
													<td style="border: 1px solid #000; padding: 5px">{{number_format((float)($mailData['total'][$key] / $mailData['qty'][$key]), gen_setting()->decimal, '.', '')}}</td>
													<td style="border: 1px solid #000; padding: 5px">{{$mailData['tax'][$key]}} ({{ $mailData['tax_rate'][$key]}} %)</td>
													<td style="border: 1px solid #000; padding: 5px">{{$mailData['total'][$key]}}</td>
												</tr>
												@endforeach
												<tr>
													<td colspan="3" style="border: 1px solid #000; padding: 5px"><strong>{{ \App\Localization\WidgetTranslations::label('Total') }}</strong></td>
													<td style="border: 1px solid #000; padding: 5px"></td>
													<td style="border: 1px solid #000; padding: 5px"></td>
													<td style="border: 1px solid #000; padding: 5px">{{$mailData['total_cost']}}</td>
												</tr>
												@if($mailData['shipping_cost'])
												<tr>
													<td colspan="3" style="border: 1px solid #000; padding: 5px"><strong>{{ \App\Localization\WidgetTranslations::label('Shipping Cost') }}</strong></td>
													<td style="border: 1px solid #000; padding: 5px"></td>
													<td style="border: 1px solid #000; padding: 5px"></td>
													<td style="border: 1px solid #000; padding: 5px">{{$mailData['shipping_cost']}}</td>
												</tr>
												@endif
												<tr>
													<td colspan="3" style="border: 1px solid #000; padding: 5px"><strong>{{ \App\Localization\WidgetTranslations::label('Grand Total') }}</strong></td>
													<td style="border: 1px solid #000; padding: 5px"></td>
													<td style="border: 1px solid #000; padding: 5px"></td>
													<td style="border: 1px solid #000; padding: 5px">{{$mailData['grand_total']}}</td>
												</tr>
											</tbody>
										</table>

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