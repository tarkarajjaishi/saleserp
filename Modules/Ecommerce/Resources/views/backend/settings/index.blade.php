@php
    $asset_prefix = !config('database.connections.saleprosaas_landlord') ? '' : '../../';
@endphp
@extends('backend.layout.main') @section('content')

@push('css')
<style>
    .change-theme-color {
        align-items: center;
        cursor: pointer;
        display: flex;
        line-height:2
    }
    .change-theme-color span {
        border-radius: 3px;
        height:15px;
        margin-right: 10px;
        width:15px;
    }
    .ecommerce-settings-nav {
        background: #fff;
        border-bottom: 1px solid #e9ecef;
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin: 0 0 20px;
        padding: 0 0 12px;
        position: sticky;
        top: 0;
        z-index: 5;
    }
    .ecommerce-settings-nav a {
        border: 1px solid #dee2e6;
        border-radius: 20px;
        color: inherit;
        font-size: 13px;
        padding: 4px 12px;
        text-decoration: none;
    }
    .ecommerce-settings-nav a:hover { border-color: #7c5cc4; color: #7c5cc4; }
    .ecommerce-settings-group {
        border: 1px solid #e9ecef;
        border-radius: 6px;
        margin-bottom: 20px;
        padding: 18px 18px 4px;
        scroll-margin-top: 70px;
    }
    .ecommerce-settings-group > h5 { margin-bottom: 2px; }
    .ecommerce-settings-group > .group-help { color: #6c757d; display: block; font-size: 13px; margin-bottom: 14px; }
    .ecommerce-settings-group .settings-preview { height: auto; margin-right: 15px; max-width: 80px; }
    .ecommerce-settings-group textarea.form-control { min-height: 80px; }
    .social-provider { border-left: 3px solid #e9ecef; padding-left: 14px; }
    .social-provider-warning { background: #fff8e6; border: 1px solid #f5d48a; border-radius: 4px; color: #7a5600; font-size: 13px; padding: 6px 10px; }
</style>
@endpush

@if(session()->has('message'))
<div class="alert alert-success alert-dismissible text-center"><button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>{{ session()->get('message') }}</div>
@endif
@if(session()->has('not_permitted'))
<div class="alert alert-danger alert-dismissible text-center"><button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>{{ session()->get('not_permitted') }}</div>
@endif
@php
    $socialCredentials = app(\Modules\Ecommerce\Services\SocialLoginCredentials::class);
    $socialSetupProviders = [
        'google' => ['name' => 'Google', 'label' => __('Enable Continue with Google'), 'console' => 'Google Cloud Console → APIs & Services → Credentials (OAuth client ID, Web application)'],
        'facebook' => ['name' => 'Facebook', 'label' => __('Enable Continue with Facebook'), 'console' => 'Meta for Developers → your app → Facebook Login → Settings'],
    ];
    $settingsGroups = [
        'store' => __('Store'),
        'appearance' => __('Appearance'),
        'contact' => __('Contact'),
        'checkout' => __('Orders & checkout'),
        'qr' => __('Payment QR codes'),
        'sign-in' => __('Customer sign-in'),
        'marketing' => __('Marketing & tracking'),
        'advanced' => __('Advanced'),
    ];
@endphp
<section class="forms">
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header d-flex align-items-center">
                        <h4>{{__('db.Ecommerce Settings')}}</h4>
                    </div>
                    <div class="card-body">
                        <nav class="ecommerce-settings-nav" aria-label="{{ __('Settings sections') }}">
                            @foreach($settingsGroups as $groupId => $groupTitle)
                                <a href="#settings-{{ $groupId }}">{{ $groupTitle }}</a>
                            @endforeach
                        </nav>
                        <form action="{{ route('setting.ecommerce.update') }}" method="POST" enctype="multipart/form-data">
                            @csrf

                        {{-- Store --}}
                        <fieldset class="ecommerce-settings-group" id="settings-store">
                            <h5>{{ $settingsGroups['store'] }}</h5>
                            <small class="group-help">{{ __('Whether the store is open to the public, and its name, logo and browser icon.') }}</small>
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-check mb-3">
                                        <input type="hidden" name="storefront_enabled" value="0">
                                        <input class="form-check-input" type="checkbox" name="storefront_enabled" value="1" id="storefront_enabled" {{ old('storefront_enabled', $settings->storefront_enabled ?? false) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="storefront_enabled">{{ __('db.Enable public eCommerce storefront') }}</label>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>{{__('db.Site Title')}} *</label>
                                        <input type="text" name="site_title" class="form-control" value="@if($settings){{$settings->site_title}}@endif" required />
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="d-flex align-items-center">
                                        @if(!empty($settings->logo))
                                        <img class="settings-preview" src="{{ asset($asset_prefix . 'frontend/images/' . $settings->logo) }}" alt="" />
                                        @endif
                                        <div class="form-group flex-grow-1">
                                            <label>{{__('db.Site Logo')}} *</label>
                                            <input type="file" name="logo" class="form-control" value="" />
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="d-flex align-items-center">
                                        @if(!empty($settings->favicon))
                                        <img class="settings-preview" style="max-width: 40px" src="{{ asset($asset_prefix . 'frontend/images/' . $settings->favicon) }}" alt="" />
                                        @endif
                                        <div class="form-group flex-grow-1">
                                            <label>{{__('db.Favicon')}} *</label>
                                            <input type="file" name="favicon" class="form-control" value="" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        {{-- Appearance --}}
                        <fieldset class="ecommerce-settings-group" id="settings-appearance">
                            <h5>{{ $settingsGroups['appearance'] }}</h5>
                            <small class="group-help">{{ __('Theme, colours, text direction, home page and how search results are shown.') }}</small>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>{{__('db.Theme')}}</label>
                                        <select name="theme" class="form-control">
                                            @foreach($themes as $themeOption)
                                            <option value="{{ $themeOption['slug'] }}" @selected(($settings->theme ?? 'default') === $themeOption['slug'])>{{ $themeOption['name'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>{{__('db.Font')}}</label>
                                        <select name="theme_font" class="form-control">
                                            <option @if(isset($settings->theme_font) && $settings->theme_font == 'Inter') selected @endif value="Inter">Inter</option>
                                            <option @if(isset($settings->theme_font) && $settings->theme_font == 'Josefin Sans') selected @endif value="Josefin Sans">Josefin Sans</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>{{__('db.Theme Color')}} *</label>
                                        <div class="dropdown">
                                            <button class="btn btn-default btn-block dropdown-toggle" type="button" data-toggle="dropdown"><span id="def_color"><span style="background-color:@if($settings){{$settings->theme_color}}@endif;width:15px;height:15px"></span> @if($settings){{$settings->theme_color}}@endif</span>
                                                <span class="caret"></span></button>
                                            <ul class="dropdown-menu">
                                                <li class="change-theme-color" data-color="#0071df"> <span style="background-color:#0071df;"></span> #0071df</li>
                                                <li class="change-theme-color" data-color="#f51e46"> <span style="background-color:#f51e46;"></span> #f51e46</li>
                                                <li class="change-theme-color" data-color="#fa9928"> <span style="background-color:#fa9928;"></span> #fa9928</li>
                                                <li class="change-theme-color" data-color="#fd6602"> <span style="background-color:#fd6602;"></span> #fd6602</li>
                                                <li class="change-theme-color" data-color="#59b210"> <span style="background-color:#59b210;"></span> #59b210</li>
                                                <li class="change-theme-color" data-color="#ff749f"> <span style="background-color:#ff749f;"></span> #ff749f</li>
                                                <li class="change-theme-color" data-color="#f8008c"> <span style="background-color:#f8008c;"></span> #f8008c</li>
                                                <li class="change-theme-color" data-color="#6453f7"> <span style="background-color:#6453f7;"></span> #6453f7</li>
                                            </ul>
                                        </div>
                                        <input type="hidden" name="theme_color" class="form-control" value="@if($settings){{$settings->theme_color}}@endif" required />
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>{{__('db.RTL')}}</label>
                                        <select name="is_rtl" class="form-control">
                                            <option @if(isset($settings->is_rtl) && $settings->is_rtl == 0) selected @endif value="0">{{__('db.LTR')}}</option>
                                            <option @if(isset($settings->is_rtl) && $settings->is_rtl == 1) selected @endif value="1">{{__('db.RTL')}}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>{{__('db.Home Page')}}</label>
                                        <select name="home_page" class="form-control">
                                            <option></option>
                                            @if($pages)
                                            @foreach($pages as $page)
                                            <option @if(isset($settings->home_page) && $settings->home_page == $page->id) selected @endif value="{{$page->id}}">{{$page->page_name}}</option>
                                            @endforeach
                                            @endif
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>{{__('db.Show search results in')}}</label>
                                        <select name="search" class="form-control">
                                            <option @if(isset($settings->search) && $settings->search == 0) selected @endif value="0">{{__('db.Dropdown')}}</option>
                                            <option @if(isset($settings->search) && $settings->search == 1) selected @endif value="1">{{__('db.Full Page')}}</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        {{-- Contact --}}
                        <fieldset class="ecommerce-settings-group" id="settings-contact">
                            <h5>{{ $settingsGroups['contact'] }}</h5>
                            <small class="group-help">{{ __('Shown to customers on the store, and where contact form messages are sent.') }}</small>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>{{__('db.Store Phone')}}</label>
                                        <input type="text" name="store_phone" class="form-control" value="@if($settings){{$settings->store_phone ?? ''}}@endif" />
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>{{__('db.Store Email')}}</label>
                                        <input type="text" name="store_email" class="form-control" value="@if($settings){{$settings->store_email ?? ''}}@endif" />
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>{{__('db.Store Address')}}</label>
                                        <input type="text" name="store_address" class="form-control" value="@if($settings){{$settings->store_address ?? ''}}@endif" />
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>{{__('db.Contact From Email')}}</label>
                                        <input type="text" name="contact_form_email" class="form-control" value="@if($settings){{$settings->contact_form_email ?? ''}}@endif" />
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        {{-- Orders & checkout --}}
                        <fieldset class="ecommerce-settings-group" id="settings-checkout">
                            <h5>{{ $settingsGroups['checkout'] }}</h5>
                            <small class="group-help">{{ __('Who fulfils online orders, shipping charges and what customers see at checkout.') }}</small>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>{{__('db.Allow customers to order')}}</label>
                                        <select name="online_order" class="form-control">
                                            <option @if(isset($settings->online_order) && $settings->online_order == 1) selected @endif value="1">{{__('db.Yes')}}</option>
                                            <option @if(isset($settings->online_order) && $settings->online_order == 0) selected @endif value="0">{{__('db.No')}}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>{{__('db.Default Warehouse')}}</label>
                                        <select required name="warehouse_id" class="selectpicker form-control" data-live-search="true" data-live-search-style="begins" title="Select warehouse...">
                                            @foreach($warehouse_list as $warehouse)
                                            <option @if(isset($settings) && ($settings->warehouse_id == $warehouse->id)) selected @endif value="{{$warehouse->id}}">{{$warehouse->name}}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>{{__('db.Default Biller')}}</label>
                                        <select required name="biller_id" class="selectpicker form-control" data-live-search="true" data-live-search-style="begins" title="Select Biller...">
                                            @foreach($biller_list as $biller)
                                            <option @if(isset($settings) && ($settings->biller_id == $biller->id)) selected @endif value="{{$biller->id}}">{{ party_label($biller) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>{{__('db.Min amount for free shipping')}}</label>
                                        <input type="text" name="free_shipping_from" class="form-control" value="@if($settings){{$settings->free_shipping_from ?? ''}}@endif" />
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>{{__('db.Flat Rate Shipping')}}</label>
                                        <input type="text" name="flat_rate_shipping" class="form-control" value="@if($settings){{$settings->flat_rate_shipping ?? ''}}@endif" />
                                    </div>
                                </div>
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>{{__('db.Pages to read & accept before checkout')}}</label>
                                        <select name="checkout_pages[]" class="selectpicker form-control" multiple>
                                            @foreach($pages as $page)
                                            <option value="{{$page->id}}" @if(isset($settings) && isset($settings->checkout_pages) && in_array($page->id,json_decode($settings->checkout_pages))) selected @endif>{{$page->page_name}}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="custom-control custom-checkbox mb-3">
                                        <input type="checkbox" class="custom-control-input ml-2" id="gift_card" name="gift_card" value="1" @if(isset($settings) && ($settings->gift_card == 1)) checked @endif>
                                        <label class="custom-control-label fw-500" for="gift_card">{{__('db.Enable Gift Card payment on checkout page')}}</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="custom-control custom-checkbox mb-3">
                                        <input type="checkbox" class="custom-control-input" id="active_whatsapp_order"
                                            name="active_whatsapp_order" value="1"
                                            @if(!isset($settings->active_whatsapp_order) || $settings->active_whatsapp_order == 1) checked @endif>
                                        <label class="custom-control-label fw-500" for="active_whatsapp_order">
                                            {{__('db.Active WhatsApp Order')}}
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        {{-- Payment QR codes --}}
                        <fieldset class="ecommerce-settings-group" id="settings-qr">
                            <h5>{{ $settingsGroups['qr'] }}</h5>
                            <small class="group-help">{{ __('A payment QR code for each currency, shown to customers who pay by QR.') }}</small>
                            <div class="row">
                                @forelse ($currencies as $currency)
                                    @php
                                        $currencyQr = collect($qrCodes)->firstWhere('code', $currency->code);
                                    @endphp
                                    <div class="col-md-6">
                                        <div class="d-flex align-items-center mb-3">
                                            <div class="form-group mb-0 flex-grow-1">
                                                <label>{{ $currency->name }}</label>
                                                <input type="hidden" name="currency_id[]" value="{{ $currency->id }}">
                                                <input type="hidden" name="currency_name[]" value="{{ $currency->name }}">
                                                <input type="hidden" name="currency_code[]" value="{{ $currency->code }}">
                                                <input type="file" name="qr_code[]" class="form-control"/>
                                            </div>
                                            @if(isset($currencyQr['qr_code']))
                                                <img class="ml-3" style="max-width: 50px; height:auto;"
                                                    src="{{ asset($asset_prefix . 'frontend/images/' . $currencyQr['qr_code']) }}"
                                                    alt="{{ $currency->name }} QR Code"/>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <div class="col-md-12"><p>No currencies available.</p></div>
                                @endforelse
                            </div>
                        </fieldset>

                        {{-- Customer sign-in --}}
                        <fieldset class="ecommerce-settings-group" id="settings-sign-in">
                            <h5>{{ $settingsGroups['sign-in'] }}</h5>
                            <small class="group-help">{{ __('Let customers sign in with Google or Facebook. Keys are saved for this store only; the secret is stored encrypted.') }}</small>
                            <div class="row">
                                @foreach($socialSetupProviders as $socialProvider => $socialSetup)
                                    <div class="col-md-6 mb-3">
                                        <div class="social-provider">
                                            <div class="form-check mb-2">
                                                <input class="form-check-input" type="checkbox" name="{{ $socialProvider }}_login_enabled" value="1" id="{{ $socialProvider }}_login_enabled" @checked(old($socialProvider.'_login_enabled', $settings->{$socialProvider.'_login_enabled'} ?? false))>
                                                <label class="form-check-label fw-500" for="{{ $socialProvider }}_login_enabled">{{ $socialSetup['label'] }}</label>
                                            </div>
                                            @if(!empty($settings->{$socialProvider.'_login_enabled'}) && !$socialCredentials->configured($socialProvider))
                                                {{-- Not .alert: the admin layout fades alerts out after a few seconds. --}}
                                                <div class="social-provider-warning mb-2" role="status">{{ __('The button stays hidden on the store until the client ID and secret are saved.') }}</div>
                                            @endif
                                            <div class="form-group mb-2">
                                                <label for="{{ $socialProvider }}_client_id">{{ $socialSetup['name'] }} {{ __('Client ID') }}</label>
                                                <input type="text" class="form-control" name="{{ $socialProvider }}_client_id" id="{{ $socialProvider }}_client_id" value="{{ old($socialProvider.'_client_id', $socialCredentials->clientId($socialProvider)) }}" autocomplete="off">
                                            </div>
                                            <div class="form-group mb-2">
                                                <label for="{{ $socialProvider }}_client_secret">{{ $socialSetup['name'] }} {{ __('Client secret') }}</label>
                                                <input type="password" class="form-control" name="{{ $socialProvider }}_client_secret" id="{{ $socialProvider }}_client_secret" value="" autocomplete="new-password" placeholder="{{ $socialCredentials->hasSecret($socialProvider) ? __('Saved. Leave blank to keep it.') : '' }}">
                                            </div>
                                            <div class="form-group mb-2">
                                                <label for="{{ $socialProvider }}_callback_url">{{ __('Callback (redirect) URL') }}</label>
                                                <input type="text" class="form-control" id="{{ $socialProvider }}_callback_url" value="{{ $socialCredentials->callbackUrl($socialProvider) }}" readonly onclick="this.select()">
                                                <small class="form-text text-muted">{{ __('Add this URL in') }} {{ $socialSetup['console'] }}.</small>
                                            </div>
                                            @if(filled($socialCredentials->clientId($socialProvider)) || $socialCredentials->hasSecret($socialProvider))
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="{{ $socialProvider }}_clear_credentials" value="1" id="{{ $socialProvider }}_clear_credentials">
                                                    <label class="form-check-label" for="{{ $socialProvider }}_clear_credentials">{{ __('Remove the saved client ID and secret') }}</label>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>

                        {{-- Marketing & tracking --}}
                        <fieldset class="ecommerce-settings-group" id="settings-marketing">
                            <h5>{{ $settingsGroups['marketing'] }}</h5>
                            <small class="group-help">{{ __('Analytics, advertising pixels and live chat code added to every store page.') }}</small>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>{{__('db.Google Analytics Code')}}</label>
                                        <textarea name="analytics_code" class="form-control">@if($settings){{$settings->analytics_code}}@endif</textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>{{__('db.Chat Code')}}</label>
                                        <textarea name="chat_code" class="form-control">@if($settings){{$settings->chat_code}}@endif</textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>{{__('db.Facebook Pixel')}}</label>
                                        <textarea name="fb_pixel_code" class="form-control">@if($settings){{$settings->fb_pixel_code}}@endif</textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>{{__('TikTok Pixel')}}</label>
                                        <textarea name="tktk_pixel_code" class="form-control">@if($settings){{$settings->tktk_pixel_code}}@endif</textarea>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        {{-- Advanced --}}
                        <fieldset class="ecommerce-settings-group" id="settings-advanced">
                            <h5>{{ $settingsGroups['advanced'] }}</h5>
                            <small class="group-help">{{ __('Custom CSS and JavaScript added to every store page.') }}</small>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>{{__('db.Custom CSS')}}</label>
                                        <textarea name="custom_css" class="form-control">@if($settings){{$settings->custom_css}}@endif</textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>{{__('db.Custom JS')}}</label>
                                        <textarea name="custom_js" class="form-control">@if($settings){{$settings->custom_js}}@endif</textarea>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        <div class="form-group">
                            <input type="submit" value="{{__('db.submit')}}" class="btn btn-primary">
                        </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

@endsection

@push('scripts')
<script>
    $(document).on('click', '.change-theme-color', function(){
        var color = $(this).data('color');
        var def_color = '<span style="background-color:'+color+';width:15px;height:15px"></span> '+color;
        $('input[name=theme_color]').val(color);
        $('#def_color').html(def_color)
    })
</script>
@endpush
