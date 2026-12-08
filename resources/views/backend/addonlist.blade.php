@php
    $db_str = '';
    $isLandlord = 0;
    if (!config('database.connections.saleprosaas_landlord')) {
        $layout = 'backend.layout.main';
        $db_str = 'db.';
    }
    else {
        $isLandlord = 1;
        $layout = 'landlord.layout.main';
    }
@endphp

@extends($layout)
@section('content')

@push('css')
<style>
.table td {
    background: #FFF;
}
</style>
@endpush

<x-success-message key="message" />
<x-error-message key="not_permitted" />
@if ($errors->any())
    <div class="alert alert-danger alert-dismissible text-center"><button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>{{ $errors->first() }}</div>
@endif

<section>
    <div class="container-fluid">
        <div class="card-header mt-2">
            <h3 class="text-center">{{__($db_str.'Addon List')}}</h3>
        </div>
    </div>
    <div class="table-responsive container-fluid mt-5">
        <table id="department-table" class="table">
            <thead>
                <tr>
                    <th>{{__($db_str.'name')}}</th>
                    <th style="width:65%">{{__($db_str.'Description')}}</th>
                    <th style="width:200px" class="not-exported">{{__($db_str.'action')}}</th>
                </tr>
            </thead>
            <tbody>
                @if (!config('database.connections.saleprosaas_landlord'))
                <tr>
                    <td>SaleProSaaS</td>
                    <td>It's a standalone application to start subscription business with SalePro. It is a multi tenant system and each client will have their separate database. This application comes with free landing page, unlimited custom pages, blog, payment gateway and lots more.</td>
                    <td>
                        <div class="btn-group">
                            <a target="_blank" href="https://lion-coders.com/software/salepro-saas-pos-inventory-saas-php-script" class="btn btn-primary btn-sm" title="SalePro Saas"><i class="ti ti-basket"></i> Buy Now</a>&nbsp;&nbsp;
                            <button type="button" class="btn btn-info btn-sm" data-toggle="modal" data-target="#installSaasModal">
                                <i class="ti ti-download"></i> Install
                            </button>
                        </div>
                    </td>
                </tr>
                @endif
                <tr>
                    <td>SalePro{{$isLandlord ? 'SaaS' : ''}} eCommerce</td>
                    <td>Start an eCommerce store and manage all aspects of your eCommerce site from within SalePro{{$isLandlord ? 'SaaS' : ''}}. From inventories, customers, deliveries to CMS website, SEO and everything in between!</td>
                    <td>
                        <div class="btn-group">
                        @php
                        $ecommerceInstalled = app(\App\Services\ModuleAccessService::class)->isInstalled('ecommerce');
                        $ecommerceEnabled = $ecommerceInstalled && optional(\Nwidart\Modules\Facades\Module::find('Ecommerce'))->isEnabled();
                        @endphp

                        @if (!$ecommerceEnabled)
                            <form action="{{ route('ecommerce.install') }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-info btn-sm"><i class="ti ti-power"></i> Enable included module</button>
                            </form>
                        @else
                            <span class="badge badge-success">Included and enabled</span>
                        @endif
                        </div>
                    </td>
                </tr>
                <tr>
                    <td>SalePro{{$isLandlord ? 'SaaS' : ''}} Mobile App</td>
                    <td>SalePro{{$isLandlord ? 'SaaS' : ''}} Mobile App - All-in-one mobile POS, inventory, HRM & accounting management app.</td>
                    <td>
                        <div class="btn-group">
                            @php
                            $apiInstalled = $isLandlord
                                ? file_exists(base_path('app/Http/Controllers/Api'))
                                : in_array('api', explode(',', gen_setting()->modules));

                            $buyNowUrl = $isLandlord
                                ? 'https://lion-coders.com/software/saleprosaas-mobile-app-for-tenant-with-source-code'
                                : 'https://lion-coders.com/software/salepro-mobile-app-with-source-code';
                            @endphp

                            @if (!$apiInstalled)
                                <a target="_blank" href="{{ $buyNowUrl }}" class="btn btn-primary btn-sm" title="Mobile App - All-in-one mobile POS">
                                    <i class="ti ti-basket"></i> Buy Now
                                </a>&nbsp;&nbsp;
                                <button type="button" class="btn btn-info btn-sm" data-toggle="modal" data-target="#installApiModal">
                                    <i class="ti ti-download"></i> Install
                                </button>
                            @else
                                <button type="button" class="btn btn-info btn-sm" data-toggle="modal" data-target="#installApiModal">
                                    <i class="ti ti-download"></i> Update
                                </button>
                            @endif
                        </div>
                    </td>
                </tr>
                <tr>
                    <td>SalePro{{$isLandlord ? 'SaaS' : ''}} WooCommerce</td>
                    <td>An addon to integrate SalePro{{$isLandlord ? 'SaaS' : ''}} with your existing WooCommerce website.</td>
                    <td>
                        <div class="btn-group">
                            @php
                        $woocommerceInstalled = app(\App\Services\ModuleAccessService::class)->isInstalled('woocommerce');
                        $woocommerceEnabled = $woocommerceInstalled && optional(\Nwidart\Modules\Facades\Module::find('Woocommerce'))->isEnabled();
                            @endphp

                        @if (!$woocommerceEnabled)
                            <form action="{{ route('woocommerce.install') }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-info btn-sm"><i class="ti ti-power"></i> Enable included module</button>
                            </form>
                        @else
                            <span class="badge badge-success">Included and enabled</span>
                        @endif

                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

@if (!$isLandlord)
@php
    $saasDomainProblem = \App\Services\Addons\SaasInstallationDomain::problem(url('/'));
    $saasUploadLimit = ini_get('upload_max_filesize') . ' / ' . ini_get('post_max_size');
    $saasServerCopy = 'storage/' . config('addon.saas_server_copy');
@endphp
<div id="installSaasModal" tabindex="-1" role="dialog" aria-labelledby="installSaasTitle" aria-hidden="true" class="modal fade text-left">
    <div role="document" class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="{{ route('saas.install') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="installSaasTitle">{{ __('Install SalePro SaaS add-on') }}</h5>
                    <button type="button" data-dismiss="modal" aria-label="Close" class="close"><span aria-hidden="true"><i class="ti ti-x"></i></span></button>
                </div>
                <div class="modal-body">
                    @if ($saasDomainProblem)
                        <div class="alert alert-danger">{{ $saasDomainProblem }}</div>
                    @endif
                    <p>{{ __('This turns this installation into SalePro SaaS. Upload the salepro-saas-addon.zip that matches this SalePro version (:version). After the files are installed, the SaaS setup wizard opens. There you enter your SaaS purchase code and a new, empty landlord database.', ['version' => config('addon.core_version') ?: '?']) }}</p>
                    <ol class="small">
                        <li>{{ __('Back up the application folder and the database first.') }}</li>
                        <li>{{ __('Your current business data stays in its database. It is not moved automatically. After setup, create a tenant and import your data into the tenant database.') }}</li>
                        <li>{{ __('Every file the add-on replaces is backed up to storage/app/addon-installations. If anything fails, all changes are undone.') }}</li>
                    </ol>
                    <div class="form-group">
                        <div class="custom-control custom-radio">
                            <input type="radio" id="saasSourceUpload" name="source" value="upload" class="custom-control-input" checked>
                            <label class="custom-control-label" for="saasSourceUpload">{{ __('Upload the package') }} <small class="text-muted">({{ __('PHP upload limit: :limit', ['limit' => $saasUploadLimit]) }})</small></label>
                        </div>
                        <input type="file" name="package" accept=".zip,application/zip" class="form-control-file mt-2">
                    </div>
                    <div class="form-group">
                        <div class="custom-control custom-radio">
                            <input type="radio" id="saasSourceServer" name="source" value="server" class="custom-control-input">
                            <label class="custom-control-label" for="saasSourceServer">{{ __('Use a package already copied to :path', ['path' => $saasServerCopy]) }}</label>
                        </div>
                        <small class="form-text text-muted">{{ __('Use this when the package is larger than the PHP upload limit.') }}</small>
                    </div>
                    <div class="form-group">
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" id="saasConfirmBackup" name="confirm_backup" value="1" class="custom-control-input" required>
                            <label class="custom-control-label" for="saasConfirmBackup">{{ __('I have a backup of the files and the database.') }}</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn-primary" @if ($saasDomainProblem) disabled @endif>{{ __('Install add-on') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

<div id="installApiModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true" class="modal fade text-left">
    <div role="document" class="modal-dialog">
        <div class="modal-content">
            <form action="{{ $isLandlord ? route('saas.api.install') : route('api.install') }}" method="POST">
                @csrf
            <div class="modal-header">
                <h5 class="modal-title">Install API Add-on</h5>
                <button type="button" data-dismiss="modal" aria-label="Close" class="close"><span aria-hidden="true"><i class="ti ti-x"></i></span></button>
            </div>
            <div class="modal-body">
                <p class="italic"><small>{{__($db_str.'The field labels marked with are required input fields')}}.</small></p>
                <form>
                    <div class="form-group">
                        <label>Purchase Code *</label>
                        <input type="text" name="purchase_code" required class="form-control" placeholder="{{ __($db_str.'Type purchase code') }}">
                    </div>
                    <div class="form-group">
                        <input type="submit" value="{{__($db_str.'submit')}}" class="btn btn-primary">
                    </div>
                </form>
            </div>
            </form>
        </div>
    </div>
</div>


@endsection

@push('scripts')
<script type="text/javascript">
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });

</script>
@endpush
