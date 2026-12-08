<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ (config('localization.direction') === 'rtl' || gen_setting()->is_rtl) ? 'rtl' : 'ltr' }}">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="icon" type="image/png"
        href="{{ url('logo', gen_setting()->favicon ?? gen_setting()->site_logo) }}" />
    <title>{{ gen_setting()->site_title }}</title>
    <meta name="description" content="">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="all,follow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <!-- Bootstrap CSS-->
    <link rel="stylesheet" href="{{ global_asset('vendor/bootstrap/css/bootstrap.min.css') }}" type="text/css">

    <link rel="preload" href="{{ global_asset('vendor/bootstrap/css/bootstrap-datepicker.min.css') }}" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript>
        <link href="{{ global_asset('vendor/bootstrap/css/bootstrap-datepicker.min.css') }}" rel="stylesheet">
    </noscript>

    <link rel="preload" href="{{ global_asset('vendor/bootstrap/css/bootstrap-select.min.css') }}" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript>
        <link href="{{ global_asset('vendor/bootstrap/css/bootstrap-select.min.css') }}" rel="stylesheet">
    </noscript>
    <!-- Icons CSS-->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/dist/tabler-icons.min.css" />

    @if (optional(Route::current())->getName() != '/')
        <link rel="preload" href="{{ global_asset('vendor/bootstrap/css/awesome-bootstrap-checkbox.css') }}" as="style" onload="this.onload=null;this.rel='stylesheet'">
        <noscript>
            <link href="{{ global_asset('vendor/bootstrap/css/awesome-bootstrap-checkbox.css') }}" rel="stylesheet">
        </noscript>
        <!-- date range stylesheet-->
        <link rel="preload" href="{{ global_asset('vendor/daterange/css/daterangepicker.min.css') }}" as="style"
            onload="this.onload=null;this.rel='stylesheet'">
        <noscript>
            <link href="{{ global_asset('vendor/daterange/css/daterangepicker.min.css') }}" rel="stylesheet">
        </noscript>
    @endif

    <link rel="stylesheet" href="{{ global_asset('css/style.default.css') }}" id="theme-stylesheet" type="text/css">
    <link rel="stylesheet" href="{{ global_asset('css/omr-symbol.css') }}" type="text/css">
    


    @if (config('localization.direction') === 'rtl' || gen_setting()->is_rtl)
        <!-- RTL css -->
        <link rel="stylesheet" href="{{ global_asset('vendor/bootstrap/css/bootstrap-rtl.min.css') }}" type="text/css">
        <link rel="stylesheet" href="{{ global_asset('css/custom-rtl.css') }}" type="text/css" id="custom-style">
    @endif

    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="preconnect" href="https://cdn.datatables.net" crossorigin>
    <!-- Google fonts -->
    @if (gen_setting()->font_css)
        {!! gen_setting()->font_css !!}
    @else
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,100..900&display=swap"
            rel="stylesheet">
    @endif

    @stack('css')
    @php
        $coreUxPage = request()->is('report/product_report', 'report/stock-ledger', 'setting/general_setting');
    @endphp
    @if ($coreUxPage)
        <link rel="stylesheet" href="{{ global_asset('css/core-ux-responsive.css') }}?v=1">
    @endif

    @php
        // The shared backend UI theme is a light/dark string. Child views must not be able
        // to break the layout if they happen to use a local variable named $theme.
        $backendUiTheme = is_string($theme ?? null) ? $theme : 'light';
    @endphp

    <style>
        .language-search-item {
            position: sticky;
            top: 0;
            z-index: 1;
            padding: 10px 15px !important;
            line-height: normal !important;
            background-color: #fff;
        }

        .language-search-input {
            width: 100%;
            min-width: 220px;
            padding: 8px 10px;
            border: 1px solid #e4e6fc;
            border-radius: 5px;
            background-color: #fdfdff;
            color: #495057;
        }

        .language-search-input:focus {
            border-color: var(--theme-color);
            outline: 0;
        }

        .dark-mode .language-search-item,
        .dark-mode .language-search-input {
            background-color: #283046;
            border-color: #404656;
            color: #d0d2d6;
        }

        .salepro-global-search {
            position: relative;
            flex: 1 1 360px;
            max-width: 520px;
            margin: 0 auto;
            padding: 0 24px;
        }

        .salepro-global-search-box {
            position: relative;
        }

        .salepro-global-search-icon {
            position: absolute;
            top: 50%;
            left: 15px;
            z-index: 2;
            color: #8a92a6;
            font-size: 17px;
            line-height: 1;
            transform: translateY(-50%);
            pointer-events: none;
        }

        .salepro-global-search-input {
            width: 100%;
            height: 42px;
            padding: 9px 44px 9px 42px;
            border: 1px solid #dde2ea;
            border-radius: 6px;
            background: #fff;
            color: #303030;
            font-size: 14px;
            transition: border-color .15s ease, box-shadow .15s ease;
        }

        .salepro-global-search-input:focus {
            border-color: var(--theme-color);
            outline: 0;
            box-shadow: 0 0 0 3px rgba(124, 92, 196, .12);
        }

        .salepro-global-search-shortcut {
            position: absolute;
            top: 50%;
            right: 10px;
            color: #9aa1b2;
            font-size: 11px;
            line-height: 1;
            transform: translateY(-50%);
            pointer-events: none;
        }

        [dir="rtl"] .salepro-global-search-icon {
            right: 15px;
            left: auto;
        }

        [dir="rtl"] .salepro-global-search-input {
            padding-right: 42px;
            padding-left: 44px;
        }

        [dir="rtl"] .salepro-global-search-shortcut {
            right: auto;
            left: 10px;
        }

        .salepro-global-search-results {
            position: absolute;
            top: calc(100% + 8px);
            left: 24px;
            right: 24px;
            z-index: 1050;
            max-height: min(430px, 65vh);
            overflow-y: auto;
            border: 1px solid #e4e6fc;
            border-radius: 8px;
            background: #fff;
            box-shadow: 0 12px 30px rgba(37, 83, 185, .16);
        }

        .salepro-global-search-results:empty {
            display: none;
        }

        .salepro-global-search-results .list-group-item {
            border-right: 0;
            border-left: 0;
        }

        .salepro-global-search-results .list-group-item:first-child {
            border-top: 0;
            border-radius: 8px 8px 0 0;
        }

        .salepro-global-search-results .list-group-item:last-child {
            border-bottom: 0;
            border-radius: 0 0 8px 8px;
        }

        .dark-mode .salepro-global-search-input,
        .dark-mode .salepro-global-search-results,
        .dark-mode .salepro-global-search-results .list-group-item {
            border-color: #404656;
            background: #343d55;
            color: #d0d2d6;
        }

        @media (max-width: 1199px) {
            .salepro-global-search {
                max-width: 400px;
                padding: 0 12px;
            }

            .salepro-global-search-results {
                left: 12px;
                right: 12px;
            }
        }

        @media (max-width: 767px) {
            .salepro-global-search {
                order: 3;
                flex-basis: 100%;
                max-width: none;
                margin-top: 8px;
                padding: 0;
            }

            .salepro-global-search-results {
                left: 0;
                right: 0;
            }
        }
    </style>

    <!-- Custom CSS from general settings -->
    {!! gen_setting()->custom_css !!}
    @include('backend.partials.party_label_js')
</head>

<body class="@if ($coreUxPage) core-ux-page @endif @if ($backendUiTheme === 'dark') dark-mode @endif  @if (optional(Route::current())->getName() == 'sale.pos') pos-page @endif">
    <!-- Side Navbar -->
    <nav id="main-navigation" class="side-navbar shrink d-print-none" aria-label="{{ __('Main navigation') }}">
        @if ($coreUxPage)
            <button type="button" class="c2-nav-close" aria-label="{{ __('Close navigation') }}">&times;</button>
        @endif
        <span class="brand-big">
            <a href="{{ url('/dashboard') }}">
                @if (gen_setting()->site_logo)
                    <img src="{{ url('logo', gen_setting()->site_logo) }}" width="115">
                @else
                    <h1 class="d-inline">{{ gen_setting()->site_title }}</h1>
                @endif
            </a>
        </span>
        @include('backend.layout.sidebar')
    </nav>

    <div class="page">
        <!-- navbar-->
        @if (optional(Route::current())->getName() != 'sale.pos')
            <header class="container-fluid">
                <nav class="navbar">
                    @if ($coreUxPage)
                        <button id="toggle-btn" class="menu-btn" type="button" aria-controls="main-navigation" aria-expanded="false" aria-label="{{ __('Toggle navigation') }}"><span aria-hidden="true">&#9776;</span></button>
                    @else
                        <a id="toggle-btn" class="menu-btn" href="#" role="button" aria-controls="main-navigation" aria-expanded="false" aria-label="{{ __('Toggle navigation') }}"><i class="ti ti-menu-deep" aria-hidden="true"></i></a>
                    @endif

                    <div id="salepro-global-search" class="salepro-global-search d-print-none"
                        data-url="{{ route('global-quick-search') }}">
                        <div class="salepro-global-search-box">
                            <i class="ti ti-search salepro-global-search-icon" aria-hidden="true"></i>
                            <label class="sr-only" for="salepro-global-search-input">{{ __('Search products and records') }}</label>
                            <input id="salepro-global-search-input" class="salepro-global-search-input" type="search"
                                autocomplete="off" placeholder="{{ __('Search here') }}"
                                aria-label="{{ __('Search products and records') }}"
                                aria-controls="salepro-global-search-results" aria-expanded="false">
                            <span class="salepro-global-search-shortcut d-none d-lg-inline" aria-hidden="true">Ctrl K</span>
                        </div>
                        <div id="salepro-global-search-results" class="salepro-global-search-results list-group"
                            role="listbox" aria-label="{{ __('Search results') }}" aria-live="polite"></div>
                    </div>
                    <ul class="nav-menu list-unstyled d-flex flex-md-row align-items-md-center">
                        @php
                            $role_has_permissions_list = $role_has_permissions_list ?? collect();
                        @endphp
                        <div class="dropdown d-none d-lg-block">

                            <a class="btn-pos btn-sm" type="button" data-toggle="dropdown" aria-expanded="false">
                                <i class="ti ti-plus"></i>
                            </a>
                            <ul class="dropdown-menu">
                                <?php
                                $category_permission_active = $role_has_permissions_list->where('name', 'category')->first();
                                ?>
                                @if ($category_permission_active)
                                    <li class="dropdown-item"><a data-toggle="modal"
                                            data-target="#category-modal">{{ __('db.Add Category') }}</a></li>
                                @endif
                                <?php
                                $add_permission_active = $role_has_permissions_list->where('name', 'products-add')->first();
                                ?>
                                @if ($add_permission_active)
                                    <li class="dropdown-item"><a
                                            href="{{ route('products.create') }}">{{ __('db.add_product') }}</a></li>
                                @endif
                                <?php
                                $add_permission_active = $role_has_permissions_list->where('name', 'purchases-add')->first();
                                ?>
                                @if ($add_permission_active)
                                    <li class="dropdown-item"><a
                                            href="{{ route('purchases.create') }}">{{ __('db.Add Purchase') }}</a>
                                    </li>
                                @endif
                                <?php
                                $sale_add_permission_active = $role_has_permissions_list->where('name', 'sales-add')->first();
                                ?>
                                @if ($sale_add_permission_active)
                                    <li class="dropdown-item"><a
                                            href="{{ route('sales.create') }}">{{ __('db.Add Sale') }}</a></li>
                                @endif
                                <?php
                                $expense_add_permission_active = $role_has_permissions_list->where('name', 'expenses-add')->first();
                                ?>
                                @if ($expense_add_permission_active)
                                    <li class="dropdown-item"><a data-toggle="modal" data-target="#expense-modal">
                                            {{ __('db.Add Expense') }}</a></li>
                                @endif
                                <?php
                                $quotation_add_permission_active = $role_has_permissions_list->where('name', 'quotes-add')->first();
                                ?>
                                @if ($quotation_add_permission_active)
                                    <li class="dropdown-item"><a
                                            href="{{ route('quotations.create') }}">{{ __('db.Add Quotation') }}</a>
                                    </li>
                                @endif
                                <?php
                                $transfer_add_permission_active = $role_has_permissions_list->where('name', 'transfers-add')->first();
                                ?>
                                @if ($transfer_add_permission_active)
                                    <li class="dropdown-item"><a
                                            href="{{ route('transfers.create') }}">{{ __('db.Add Transfer') }}</a>
                                    </li>
                                @endif
                                <?php
                                $return_add_permission_active = $role_has_permissions_list->where('name', 'returns-add')->first();
                                ?>
                                @if ($return_add_permission_active)
                                    <li class="dropdown-item"><a href="#" data-toggle="modal"
                                            data-target="#add-sale-return"> {{ __('db.Add Return') }}</a></li>
                                @endif
                                <?php
                                $purchase_return_add_permission_active = $role_has_permissions_list->where('name', 'purchase-return-add')->first();
                                ?>
                                @if ($purchase_return_add_permission_active)
                                    <li class="dropdown-item"><a href="#" data-toggle="modal"
                                            data-target="#add-purchase-return"> {{ __('db.Add Purchase Return') }}</a>
                                    </li>
                                @endif
                                <?php
                                $user_add_permission_active = $role_has_permissions_list->where('name', 'users-add')->first();
                                ?>
                                @if ($user_add_permission_active)
                                    <li class="dropdown-item"><a
                                            href="{{ route('user.create') }}">{{ __('db.Add User') }}</a></li>
                                @endif
                                <?php
                                $customer_add_permission_active = $role_has_permissions_list->where('name', 'customers-add')->first();
                                ?>
                                @if ($customer_add_permission_active)
                                    <li class="dropdown-item"><a
                                            href="{{ route('customer.create') }}">{{ __('db.Add Customer') }}</a>
                                    </li>
                                @endif
                                <?php
                                $biller_add_permission_active = $role_has_permissions_list->where('name', 'billers-add')->first();
                                ?>
                                @if ($biller_add_permission_active)
                                    <li class="dropdown-item"><a
                                            href="{{ route('biller.create') }}">{{ __('db.Add Biller') }}</a></li>
                                @endif
                                <?php
                                $supplier_add_permission_active = $role_has_permissions_list->where('name', 'suppliers-add')->first();
                                ?>
                                @if ($supplier_add_permission_active)
                                    <li class="dropdown-item"><a
                                            href="{{ route('supplier.create') }}">{{ __('db.Add Supplier') }}</a>
                                    </li>
                                @endif
                            </ul>
                        </div>
                        <?php
                        $business_reset_permission_active = $role_has_permissions_list->where('name', 'business_reset')->first();

                        $sale_add_permission_active = $role_has_permissions_list->where('name', 'sales-add')->first();

                        $product_qty_alert_active = $role_has_permissions_list->where('name', 'product-qty-alert')->first();

                        $general_setting_permission_active = $role_has_permissions_list->where('name', 'general_setting')->first();

                        $language_setting_active = $role_has_permissions_list->where('name', 'language_setting')->first();

                        ?>
                        @if ($sale_add_permission_active)
                            <li class="nav-item"><a class="btn-pos btn-sm" href="{{ route('sale.pos') }}"><i
                                        class="ti ti-shopping-bag"></i><span> POS</span></a></li>
                        @endif

                        @if (config('database.connections.saleprosaas_landlord'))
                            @if (tenant('subscription_type') === 'profit_commission' && (int) optional(\Auth::user())->role_id === 1)
                                <li class="nav-item"><a href="{{ route('subscription.billing') }}">{{ __('Subscription Billing') }}</a></li>
                            @else
                            <li class="nav-item"><a target="_blank"
                                    href="{{ 'https://' . env('CENTRAL_DOMAIN') . '/contact-for-renewal?id=' . $subdomain }}"
                                    data-toggle="tooltip" title="{{ __('Renew Subscription') }}"><i
                                        class="ti ti-clockwise"></i></a></li>
                            @endif
                        @endif
                        <li class="nav-item d-none d-lg-block"><a id="btnFullscreen" data-toggle="tooltip"
                                title="{{ __('Full Screen') }}"><i class="ti ti-arrows-maximize"></i></a></li>
                        @if (optional(\Auth::user())->role_id <= 2)
                            <li class="nav-item d-none d-lg-block"><a href="{{ route('cashRegister.index') }}" data-toggle="tooltip"
                                    title="{{ __('Cash Register List') }}"><i class="ti ti-archive"></i></a></li>
                        @endif

                        @include('backend.layout.partials.notification_menu')
                        <li class="nav-item">
                            @php
                                $headerLanguages = collect($languages ?? []);
                            @endphp
                            <a rel="nofollow" title="{{ __('db.language') }}" data-toggle="tooltip"
                                class="nav-link dropdown-item"><i class="ti ti-world"></i></a>
                            <ul id="header-language-options" class="right-sidebar" data-language-menu>
                                @if ($headerLanguages->count() > 10)
                                    <li class="language-search-item">
                                        <label class="sr-only" for="header-language-search">{{ __('db.Search') }}</label>
                                        <input id="header-language-search" class="language-search-input" type="search"
                                            placeholder="{{ __('db.Search') }}..." autocomplete="off"
                                            data-language-search aria-controls="header-language-options">
                                    </li>
                                @endif

                                @foreach ($headerLanguages as $language)
                                    <li data-language-option data-language-name="{{ $language->name }}">
                                        <form method="POST" action="{{ route('language.switch', $language->locale) }}">@csrf<button class="btn btn-link" type="submit">{{ $language->native_name }}</button></form>
                                    </li>
                                @endforeach

                                @if (!config('app.user_verified'))
                                    @if ($language_setting_active)
                                        <li id="languages"
                                            style="background-color: #f0f0f0; padding: 10px; border-radius: 5px;">
                                            <a href="{{ route('languages') }}"> {{ __('db.Languages') }} <span
                                                    style="font-size: 16px;">→</span></i></a>
                                        </li>
                                    @endif
                                @endif
                            </ul>
                        </li>
                        <li class="nav-item">
                            <a rel="nofollow" data-toggle="tooltip" class="nav-link dropdown-item"><i
                                    class="ti ti-user"></i> <span>{{ ucfirst(optional(Auth::user())->name) }}</span> <i
                                    class="ti ti-angle-down"></i>
                            </a>
                            <ul class="right-sidebar">
                                <li>
                                    <a href="{{ route('user.profile', ['id' => Auth::id() ?: 1]) }}"><i
                                            class="ti ti-user"></i> {{ __('db.profile') }}</a>
                                </li>
                                @if ($general_setting_permission_active)
                                    <li>
                                        <a href="{{ route('setting.general') }}"><i class="ti ti-settings"></i>
                                            {{ __('db.settings') }}</a>
                                    </li>
                                @endif
                                <li>
                                    <a href="{{ url('my-transactions/' . date('Y') . '/' . date('m')) }}"><i
                                            class="ti ti-calendar-dollar"></i> {{ __('db.My Transaction') }}</a>
                                </li>
                                @if (optional(Auth::user())->role_id != 5)
                                    <li>
                                        <a href="{{ url('holidays/my-holiday/' . date('Y') . '/' . date('m')) }}"><i
                                                class="ti ti-luggage"></i> {{ __('db.My Holiday') }}</a>
                                    </li>
                                @endif
                                @if ($business_reset_permission_active)

                                    <li><a href="{{ route('setting.freshBusinessReset') }}"><i class="ti ti-alert-triangle"></i> {{ __('db.fresh_reset_title') }}</a></li>
                                @endif
                                <li>
                                    <a href="{{ route('logout') }}"
                                        onclick="event.preventDefault();
                                        document.getElementById('logout-form').submit();"><i
                                            class="ti ti-power"></i>
                                        {{ __('db.logout') }}
                                    </a>
                                    <form id="logout-form" action="{{ route('logout') }}" method="POST"
                                        style="display: none;">
                                        @csrf
                                    </form>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </nav>
            </header>
        @endif


        <div id="content" class="animate-bottom">
            @yield('content')
        </div>

        <footer class="main-footer">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-sm-12">
                        <p>&copy; {{ gen_setting()->site_title }} | {{ __('Developed') }} {{ __('By') }}
                            <span class="external">{{ gen_setting()->developed_by }}</span> | V
                            {{ env('VERSION') }}</p>
                    </div>
                </div>
                @if (config('app.user_verified') != true)
                <a href="https://wa.me/8801924756759" target="_blank">
                    <div class="contact-button" style="display: flex;justify-content: center;align-items: center;background-color: #9fe870;border-radius: 50%;bottom: 20px;height: 70px;right: 20px;width: 70px;font-size: 30px;color: #f5f6f7;text-align: center;line-height: 64px;position: fixed;z-index: 999;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" fill="#101010" class="bi bi-whatsapp" viewBox="0 0 16 16">
                            <path d="M13.601 2.326A7.85 7.85 0 0 0 7.994 0C3.627 0 .068 3.558.064 7.926c0 1.399.366 2.76 1.057 3.965L0 16l4.204-1.102a7.9 7.9 0 0 0 3.79.965h.004c4.368 0 7.926-3.558 7.93-7.93A7.9 7.9 0 0 0 13.6 2.326zM7.994 14.521a6.6 6.6 0 0 1-3.356-.92l-.24-.144-2.494.654.666-2.433-.156-.251a6.56 6.56 0 0 1-1.007-3.505c0-3.626 2.957-6.584 6.591-6.584a6.56 6.56 0 0 1 4.66 1.931 6.56 6.56 0 0 1 1.928 4.66c-.004 3.639-2.961 6.592-6.592 6.592m3.615-4.934c-.197-.099-1.17-.578-1.353-.646-.182-.065-.315-.099-.445.099-.133.197-.513.646-.627.775-.114.133-.232.148-.43.05-.197-.1-.836-.308-1.592-.985-.59-.525-.985-1.175-1.103-1.372-.114-.198-.011-.304.088-.403.087-.088.197-.232.296-.346.1-.114.133-.198.198-.33.065-.134.034-.248-.015-.347-.05-.099-.445-1.076-.612-1.47-.16-.389-.323-.335-.445-.34-.114-.007-.247-.007-.38-.007a.73.73 0 0 0-.529.247c-.182.198-.691.677-.691 1.654s.71 1.916.81 2.049c.098.133 1.394 2.132 3.383 2.992.47.205.84.326 1.129.418.475.152.904.129 1.246.08.38-.058 1.171-.48 1.338-.943.164-.464.164-.86.114-.943-.049-.084-.182-.133-.38-.232"></path>
                        </svg>
                    </div>
                    <span style="background-color: #9fe870;border-radius: 15px;bottom: 10px;height: 18px;right: 5px;width: 100px;font-size: 12px;font-weight:600;color: #111;text-align: center;line-height: 1.5;position: fixed;z-index: 999;">Have Questions?</span>
                </a>
                @endif
            </div>
        </footer>

        @include('backend.layout.modals.notification')

        @include('backend.layout.modals.category')

        @include('backend.layout.modals.expense')
        @include('backend.layout.modals.income')

        @include('backend.layout.modals.sale_return')

        @include('backend.layout.modals.sale_exchange')

        @include('backend.layout.modals.purchase_return')

        @include('backend.layout.modals.account')

        @if(app(\App\Services\AccountingModeService::class)->isLegacy())
            @include('backend.layout.modals.account_statement')
        @endif

        @include('backend.layout.modals.warehouse')

        @include('backend.layout.modals.user')

        @include('backend.layout.modals.biller')

        @include('backend.layout.modals.customer')

        @include('backend.layout.modals.customer_group')

        @include('backend.layout.modals.supplier')
    </div>

    <script type="text/javascript" src="{{ global_asset('vendor/jquery/jquery.min.js') }}"></script>
    <script type="text/javascript" src="{{ global_asset('vendor/jquery/jquery-ui.min.js') }}"></script>
    <script type="text/javascript" src="{{ global_asset('vendor/jquery/bootstrap-datepicker.min.js') }}"></script>
    <script type="text/javascript" src="{{ global_asset('vendor/popper.js/umd/popper.min.js') }}"></script>
    <script type="text/javascript" src="{{ global_asset('vendor/bootstrap/js/bootstrap.min.js') }}"></script>
    <script type="text/javascript" src="{{ global_asset('vendor/bootstrap/js/bootstrap-select.min.js') }}"></script>

    <script type="text/javascript" src="{{ global_asset('vendor/jquery.cookie/jquery.cookie.js') }}"></script>
    <script type="text/javascript" src="{{ global_asset('vendor/jquery-validation/jquery.validate.min.js') }}"></script>
    @include('localization.widgets')
    <script type="text/javascript" src="{{ global_asset('js/front.js') }}?v={{ filemtime(public_path('js/front.js')) }}"></script>
    @if ($coreUxPage)
        <script src="{{ global_asset('js/core-ux-responsive.js') }}?v=1"></script>
    @endif

    @if (optional(Route::current())->getName() != '/')
        <script type="text/javascript" src="{{ global_asset('vendor/daterange/js/moment.min.js') }}"></script>
        <script type="text/javascript" src="{{ global_asset('vendor/daterange/js/knockout-3.4.2.js') }}"></script>
        <script type="text/javascript" src="{{ global_asset('vendor/daterange/js/daterangepicker.min.js') }}"></script>
        <script type="text/javascript" src="{{ global_asset('vendor/tinymce/js/tinymce/tinymce.min.js') }}"></script>

    @endif

        <script>
        window.SaleproConfig = {
            theme: @json($backendUiTheme),
            alertProduct: <?php echo json_encode(((int) ($alert_product ?? 0)) + ((int) ($dso_alert_product_no ?? 0)) + ((int) ($expire_alert_products ?? 0)) + ((int) ($pending_ecommerce_orders ?? 0))); ?>,
            switchThemeDarkUrl: '{{ route("switchTheme", "dark") }}',
            switchThemeLightUrl: '{{ route("switchTheme", "light") }}',
            currency: "{{ config('currency') }}",
            currency_position: "{{ config('currency_position') }}",
            decimal: {{ config('decimal') }},
            starting_date: '{{ $starting_date ?? $start_date ?? "" }}',
            ending_date: '{{ $ending_date ?? $end_date ?? "" }}',
            markAsReadUrl: '{{ url("notifications/mark-as-read") }}',
            isRtl: {{ (config('localization.direction') === 'rtl' || gen_setting()->is_rtl) ? 'true' : 'false' }}
        };
    </script>
    <script src="{{ global_asset('js/layout-custom.js') }}?v={{ filemtime(public_path('js/layout-custom.js')) }}"></script>
    <script>
        $(document).on('focus', '.cheque-date', function () {
            if (!$(this).data('datepicker')) {
                $(this).datepicker({format: 'yyyy-mm-dd', autoclose: true, todayHighlight: true});
            }
            $(this).datepicker('show');
        });
    </script>
    <script src="{{ global_asset('js/global-quick-search.js') }}?v=2"></script>

    @include('backend.layout.theme_customizer')
    <x-toast />
    <x-confirm-dialog />
    @include('backend.layout.partials.accounting_date_notice')
    @stack('scripts')
</body>
</html>
