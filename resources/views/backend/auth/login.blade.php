<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{gen_setting()->site_title}}</title>
    @if(!config('database.connections.saleprosaas_landlord'))
    <link rel="icon" type="image/png" href="{{url('logo', gen_setting()->site_logo)}}" />
    <!-- Bootstrap CSS-->
    <link rel="stylesheet" href="<?php echo global_asset('vendor/bootstrap/css/bootstrap.min.css') ?>" type="text/css">
    @else
    <link rel="icon" type="image/png" href="{{url('../../logo', gen_setting()->site_logo)}}" />
    <!-- Bootstrap CSS-->
    <link rel="stylesheet" href="<?php echo global_asset('vendor/bootstrap/css/bootstrap.min.css') ?>" type="text/css">
    @endif

    <!-- Google fonts -->
    @if(gen_setting()->font_css)
      {!! gen_setting()->font_css !!}
    @else
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,100..900&display=swap" rel="stylesheet">
    @endif

    <!-- Custom CSS from general settings -->
    {!! gen_setting()->auth_css !!}

    <style>
        body { font-size: 14px;font-family: 'Inter', sans-serif;}
        .vh-100 { min-height: 100vh; }
        a{color: #5643d2;}
        
        /* Left Side Styles */
        .login-container { padding: 3% 0; }
        .login-container form { max-width: 400px; margin: auto; }
        .form-control { height: 38px; border-radius: .25rem; border: 1px solid #ddd; }
        .btn-primary { background-color: #5643d2; border: none; height: 40px; border-radius: .25rem; font-weight: 600; }
        .btn-primary:hover { background-color: #6a4bb3; }
        .btn-outline-light { border: 1px solid #ddd; color: #333; height: 38px; border-radius: .25rem; font-weight: 500; }
        .btn-outline-light img { width: 20px; margin-right: 8px; }
        
        /* Right Side Styles */
        .promo-side {
            background-image: url('{{ !config('database.connections.saleprosaas_landlord') ? global_asset('css/promo-bg.svg') : global_asset('css/promo-bg.svg') }}');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            color: white;
            border-radius: 24px;
            margin: 15px;
            overflow: hidden;
            z-index: 1;
            /* Stay one screen tall beside a longer form; the content scrolls inside. */
            position: sticky;
            top: 15px;
            align-self: flex-start;
            height: calc(100vh - 30px);
        }
        .promo-scroll {
            height: 100%;
            overflow-x: hidden;
            overflow-y: auto;
            overscroll-behavior: contain;
            padding: 10% 8%;
            display: flex;
            flex-direction: column;
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, .45) transparent;
        }
        .promo-scroll::-webkit-scrollbar { width: 8px; }
        .promo-scroll::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, .45); border-radius: 8px; }
        .promo-scroll::-webkit-scrollbar-track { background: transparent; }
        .promo-scroll:focus-visible { outline: 3px solid #ffd54f; outline-offset: -3px; }
        /* Auto margins centre short content and fall back to the top when it overflows, so nothing is cut off. */
        .promo-content { margin: auto 0; }
        .dashboard-preview {
            margin-top: 38px;
            box-shadow: 0 20px 38px rgba(0,0,0,0.2);
            border-radius: 12px;
            width: 120%; /* Creates the "peek" effect */
        }
        .footer-text { font-size: 0.85rem; color: #888; }

        /* Dark Mode Variables */
        :root {
            --bg-dark: #0f172a;           /* Deep Navy background */
            --card-dark: #1e293b;         /* Slightly lighter slate for inputs/cards */
            --text-main: #f8fafc;         /* Off-white text */
            --text-muted: #94a3b8;        /* Slate gray for secondary text */
            --input-border: #334155;      /* Border for dark inputs */
        }

        body.dark-mode {
            background-color: var(--bg-dark);
            color: var(--text-main);
        }

        /* Left Side Adjustments */
        .dark-mode .form-control {
            background-color: var(--card-dark);
            border-color: var(--input-border);
            color: var(--text-main);
        }

        .dark-mode .form-control:focus {
            background-color: var(--card-dark);
            color: #fff;
            border-color: #5643d2;
        }

        .dark-mode .input-group-text {
            background-color: var(--card-dark) !important;
            border-color: var(--input-border) !important;
            color: var(--text-muted);
        }

        .dark-mode .text-muted {
            color: var(--text-muted) !important;
        }

        .dark-mode .btn-outline-light {
            border-color: var(--input-border);
            color: var(--text-main);
        }

        .dark-mode .btn-outline-light:hover {
            background-color: var(--input-border);
        }

        /* Horizontal Rule with "Or Login With" */
        .dark-mode hr {
            border-top: 1px solid var(--input-border);
        }

        .dark-mode .bg-white {
            background-color: var(--bg-dark) !important; /* Matches body bg */
        }

        .dark-mode .promo-side {
            opacity:0.9;
        }

        /* Footer Link Adjustments */
        .dark-mode .footer-text a {
            color: var(--text-muted) !important;
        }
        
        button.dropdown-item {display:flex;}
        
        button svg {margin:0 10px; width:20px}

        /* Demo picker (public demo installs only) */
        .dp-title { font-weight: 700; margin: 0 0 14px; }
        .dp-eyebrow { font-size: 12px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; margin: 22px 0 6px; color: #fff; }
        .dp-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        .dp-card { position: relative; display: flex; align-items: center; gap: 10px; min-width: 0; padding: 12px; border-radius: 14px; text-decoration: none; transition: background-color .15s ease, transform .15s ease; }
        a.dp-card:hover, a.dp-card:focus { text-decoration: none; transform: translateY(-1px); }
        .dp-card:focus-visible, .dp-action:focus-visible, .dp-role:focus-visible { outline: 3px solid #ffd54f; outline-offset: 2px; }
        .dp-icon { flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px; border-radius: 10px; }
        .dp-icon svg { width: 20px; height: 20px; }
        .dp-body { display: flex; flex-direction: column; min-width: 0; flex: 1 1 auto; }
        .dp-name { font-size: 13px; line-height: 1.25; }
        .dp-desc { font-size: 12px; line-height: 1.35; margin-top: 2px; }
        .dp-arrow { flex: 0 0 auto; width: 16px; height: 16px; opacity: .9; }
        .dp-arrow svg { width: 16px; height: 16px; }
        .dp-badge, .dp-here { position: absolute; top: 6px; right: 8px; font-size: 10px; font-weight: 700; line-height: 1; padding: 4px 7px; border-radius: 999px; }
        .dp-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 7px; }
        .dp-action { font-size: 12px; font-weight: 600; padding: 4px 9px; border-radius: 999px; text-decoration: none; }
        .dp-action:hover { text-decoration: none; }
        /* Panel: on the purple background. White text on the darkened card keeps contrast above 4.5:1. */
        .dp--panel .dp-title { color: #fff; font-size: 22px; }
        .dp--panel .dp-card { background: rgba(28, 16, 92, .55); border: 1px solid rgba(255, 255, 255, .22); color: #fff; }
        .dp--panel a.dp-card:hover, .dp--panel a.dp-card:focus { background: rgba(28, 16, 92, .75); color: #fff; }
        .dp--panel .dp-icon { background: rgba(255, 255, 255, .16); color: #fff; }
        .dp--panel .dp-desc { color: #ece9ff; }
        .dp--panel .dp-badge { background: #fff; color: #3d2fb0; }
        .dp--panel .dp-here, .dp--compact .dp-here { background: #ffd54f; color: #2b2100; }
        .dp--panel .dp-card--here { border-color: #ffd54f; }
        .dp--panel .dp-action { background: #fff; color: #3d2fb0; }
        .dp--panel .dp-card--split .dp-name, .dp--panel .dp-card .dp-name { padding-right: 58px; }
        /* Compact: phones, on the page background. */
        .dp--compact { margin: 0 auto 26px; max-width: 420px; }
        .dp--compact .dp-title { font-size: 18px; color: #1f1a4d; text-align: center; }
        .dp--compact .dp-card { flex-direction: column; align-items: flex-start; gap: 8px; padding: 10px; background: #f3f1ff; border: 1px solid #ddd8ff; color: #241c63; min-height: 86px; }
        .dp--compact .dp-icon { width: 32px; height: 32px; background: #5643d2; color: #fff; }
        .dp--compact .dp-name { color: #241c63; font-size: 12.5px; }
        .dp--compact .dp-here { position: static; align-self: flex-start; }
        .dp--compact .dp-action { background: #5643d2; color: #fff; padding: 4px 8px; font-size: 11.5px; }
        .dp--compact .dp-card--here { border-color: #b8860b; }
        body.dark-mode .dp--compact .dp-title { color: #f8fafc; }
        body.dark-mode .dp--compact .dp-card { background: #1e293b; border-color: #334155; color: #f8fafc; }
        body.dark-mode .dp--compact .dp-name { color: #f8fafc; }
        body.dark-mode .dp--compact .dp-icon { background: #7c6cf0; color: #0b0820; }
        body.dark-mode .dp--compact .dp-action { background: #a99cff; color: #120d3a; }
        /* Role buttons under the login form */
        .dp-roles { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 10px; }
        .dp-role { height: 38px; border-radius: .25rem; border: 1px solid #5643d2; background: #fff; color: #3d2fb0; font-weight: 600; font-size: 13px; cursor: pointer; }
        .dp-role:hover { background: #f3f1ff; }
        body.dark-mode .dp-role { background: transparent; border-color: #a99cff; color: #d9d3ff; }
        body.dark-mode .dp-role:hover { background: #1e293b; }
        .demo-login-hint { font-size: 12px; text-align: center; margin: 8px 0 0; color: #5c5c6e; }
        body.dark-mode .demo-login-hint { color: #cbd5e1; }
        @media (max-width: 1199.98px) { .dp--panel .dp-desc { display: none; } }
        @media (prefers-reduced-motion: reduce) { .dp-card { transition: none; } }
    </style>
</head>
<body class="">
@php
    $showDemoPicker = !config('app.user_verified') && !config('database.connections.saleprosaas_landlord');
    $demoLogins = (array) config('demo.logins.'.(config('demo.current') ? 'vertical' : 'generic'), []);
@endphp

<div class="container-fluid">
    <div class="row vh-100">
        <div class="col-lg-6 d-flex align-items-center position-relative">
            <div class="login-container w-100">
                <div class="mb-5" style="margin: auto; text-align: center;">
                    @if(gen_setting()->site_logo)
                    <img src="{{url('logo', gen_setting()->site_logo)}}" width="120">
                    @else
                    <span>{{gen_setting()->site_title}}</span>
                    @endif
                </div>

                @if(session()->has('delete_message'))
                <div class="alert alert-danger alert-dismissible text-center"><button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>{{ session()->get('delete_message') }}</div>
                @endif
                @if(session()->has('message'))
                  <div class="alert alert-success alert-dismissible text-center"><button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>{!! session()->get('message') !!}</div>
                @endif
                @if(session()->has('not_permitted'))
                  <div class="alert alert-danger alert-dismissible text-center"><button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>{{ session()->get('not_permitted') }}</div>
                @endif
                @if($showDemoPicker)
                    <div class="d-lg-none">
                        @include('backend.auth.partials.demo-picker', ['compact' => true])
                    </div>
                @endif
                <form method="POST" action="{{ route('login') }}" id="login-form">
                @csrf
                    <div class="form-group">
                        <label class="font-weight-600">{{__('db.username')}}</label>
                        <input type="name" name="name" class="form-control" placeholder="{{__('db.username')}}" @if($showDemoPicker) value="{{ $demoLogins['admin']['name'] ?? 'admin' }}" @elseif(!config('app.user_verified')) value="admin" @endif required>
                        @if(session()->has('error'))
                            <p>
                                <strong>{{ session()->get('error') }}</strong>
                            </p>
                        @endif
                    </div>
                    <div class="form-group">
                        <label class="font-weight-600">{{__('db.Password')}}</label>
                        <div class="input-group">
                            <input type="password" name="password" class="form-control" placeholder="••••••••" @if($showDemoPicker) value="{{ $demoLogins['admin']['password'] ?? 'admin' }}" @elseif(!config('app.user_verified')) value="admin" @endif  required>
                            <div class="input-group-append">
                                <span id="togglePassword" class="input-group-text bg-white border-left-0" style="cursor: pointer;">
                                    <svg id="icon-hidden" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width: 20px; height: 20px;">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
                                    </svg>

                                    <svg id="icon-show" class="d-none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width: 20px; height: 20px;">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                    </svg>
                                </span>
                            </div>
                        </div>
                        @if(session()->has('error'))
                            <p>
                                <strong>{{ session()->get('error') }}</strong>
                            </p>
                        @endif
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-4">

                        @if(gen_setting()->disable_forgot_password == 0)
                        <a href="{{ route('password.request') }}" class="small font-weight-bold">{{__('db.Forgot Password?')}}</a>
                        @endif
                    </div>

                    <button type="submit" class="btn btn-primary btn-block shadow-sm mb-2">{{__('db.LogIn')}}</button>

                    @if($showDemoPicker)
                        <div class="dp-roles" data-demo-roles>
                            @foreach(['admin' => 'Sign in as Admin', 'cashier' => 'Sign in as Cashier'] as $role => $label)
                                @if(!empty($demoLogins[$role]))
                                    <button type="button" class="dp-role" data-demo-name="{{ $demoLogins[$role]['name'] }}" data-demo-password="{{ $demoLogins[$role]['password'] }}">{{ $label }}</button>
                                @endif
                            @endforeach
                        </div>
                    @endif

                    @if(gen_setting()->disable_signup == 0)
                    <p class="text-center mt-5 text-muted">
                        {{__('db.Do not have an account?')}} <a href="{{url('register')}}" class="font-weight-bold">{{__('db.Register')}}</a>
                    </p>
                    @endif
                </form>

                <div class="footer-text w-100 d-flex justify-content-center mt-5">
                    <p>{{__('db.Developed By')}} <span class="external">{{gen_setting()->developed_by}}</span></p>
                </div>
            </div>
        </div>

        <div class="col-lg-6 d-none d-lg-flex">
            <div class="promo-side w-100">
                <div class="promo-scroll" @if($showDemoPicker) tabindex="0" role="region" aria-label="SalePro demos" @endif>
                    <div class="promo-content">
                        <h1 class="font-weight-bold">Welcome Back</h1>
                        <p>Enter your username and password to access your account.</p>
                        {{-- Demo picker: public demo installs only (existing USER_VERIFIED rule). --}}
                        @if($showDemoPicker)
                            @include('backend.auth.partials.demo-picker', ['compact' => false])
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        
        // 1. Landlord Logic
        @if(config('database.connections.saleprosaas_landlord'))
            const storedMessage = localStorage.getItem("message");
            if(storedMessage) {
                SaleProToast.show(storedMessage);
                localStorage.removeItem("message");
            }

            const numberOfUserAccount = @json($numberOfUserAccount);
            
            // Replaces $.ajax
            fetch('{{route("package.fetchData", gen_setting()->package_id)}}')
                .then(response => response.json())
                .then(data => {
                    if(data['number_of_user_account'] > 0 && data['number_of_user_account'] <= numberOfUserAccount) {
                        const registerSection = document.querySelector(".register-section");
                        if(registerSection) registerSection.classList.add('d-none');
                    }
                })
                .catch(error => console.error('Error fetching package data:', error));
        @endif

        // 2. Alert slideUp Replacement
        const alerts = document.querySelectorAll("div.alert");
        alerts.forEach(alert => {
            setTimeout(() => {
                alert.style.transition = "all 0.8s ease";
                alert.style.opacity = "0";
                alert.style.height = "0";
                alert.style.padding = "0";
                alert.style.margin = "0";
                setTimeout(() => alert.remove(), 800);
            }, 4000);
        });

        // 3. Password Toggle Logic
        const toggleBtn = document.getElementById('togglePassword');
        if (toggleBtn) {
            toggleBtn.addEventListener('click', function() {
                const passwordField = document.querySelector("input[name='password']");
                const iconHidden = document.getElementById("icon-hidden");
                const iconShow = document.getElementById("icon-show");

                if (passwordField.type === "password") {
                    passwordField.type = "text";
                    iconHidden.classList.add('d-none');
                    iconShow.classList.remove('d-none');
                } else {
                    passwordField.type = "password";
                    iconHidden.classList.remove('d-none');
                    iconShow.classList.add('d-none');
                }
            });
        }

        // 4. Theme Logic
        const theme = @json($theme);
        const body = document.body;
        const themeIcon = document.querySelector('#switch-theme i');

        if(theme === 'dark') {
            body.classList.add('dark-mode');
            if(themeIcon) themeIcon.classList.add('ti ti-brightness-down');
        } else {
            body.classList.remove('dark-mode');
            if(themeIcon) themeIcon.classList.add('ti ti-brightness-up');
        }

        // 5. Cookie Helper
        function setEnvCookie(cookieValue) {
            const date = new Date();
            date.setTime(date.getTime() + (1 * 24 * 60 * 60 * 1000)); // 1 day
            document.cookie = `env_name=${cookieValue}; expires=${date.toUTCString()}; path=/`;
        }

        // 6. Auto-trigger from /demo/{type} direct URL
        // যখন কেউ সরাসরি /demo/pos লিঙ্ক দিয়ে আসে, তখন index.php
        // ?demo=1&env=...&page=... সহ এই login page এ redirect করে।
        // এই block সেটা detect করে automatically login submit করে।
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('demo') === '1') {
            const env  = urlParams.get('env');
            const page = urlParams.get('page');

            if (env && page) {
                if (env === '.env.ecom' && page === 'ecom_front') {
                    // ecom frontend — নতুন tab এ খোলো, login দরকার নেই
                    window.open("{{ url('/') }}?demo=true", "_blank");
                } else {
                    const nameInput = document.querySelector("input[name='name']");
                    const passInput = document.querySelector("input[name='password']");

                    // page অনুযায়ী username ঠিক করো
                    let val = 'admin';
                    if (page === 'back_staff')    val = 'staff';
                    if (page === 'back_customer') val = 'james';

                    if (nameInput) nameInput.value = val;
                    if (passInput) passInput.value = val;

                    // 200ms পর form auto-submit
                    const form = document.getElementById('login-form');
                    if (form) setTimeout(() => form.submit(), 200);
                }
            }
        }

        // Demo picker role buttons: fill the matching demo login and sign in.
        document.querySelectorAll('[data-demo-roles] .dp-role').forEach(function (button) {
            button.addEventListener('click', function () {
                const nameInput = document.querySelector("input[name='name']");
                const passInput = document.querySelector("input[name='password']");
                if (nameInput) nameInput.value = button.getAttribute('data-demo-name');
                if (passInput) passInput.value = button.getAttribute('data-demo-password');
                const form = document.getElementById('login-form');
                if (form) form.submit();
            });
        });

        // 7. Demo Button Logic (Event Delegation) — login page এর dropdown থেকে
        document.addEventListener('click', function(e) {
            const btn = e.target.closest('.demo-btn');
            if (!btn) return;

            e.preventDefault();
            const env = btn.getAttribute('data-env');
            const page = btn.getAttribute('data-page');
            const href = btn.getAttribute('href');

            setEnvCookie(env);

            if (env === '.env.ecom' && page === 'ecom_front') {
                window.open("{{ url('/') }}?demo=true", "_blank");
            } else {
                const nameInput = document.querySelector("input[name='name']");
                const passInput = document.querySelector("input[name='password']");
                
                let val = 'admin';
                if (page === 'back_staff') val = 'staff';
                else if (page === 'back_customer') val = 'james';

                if(nameInput) { nameInput.value = val; nameInput.focus(); }
                if(passInput) { passInput.value = val; passInput.focus(); }

                const form = document.getElementById('login-form');
                if(form) {
                    if(href) form.action = href;
                    form.submit();
                }
            }
        });
    });

    document.addEventListener('DOMContentLoaded', function() {
        // 1. Toggle the dropdown when the button is clicked
        document.addEventListener('click', function(event) {
            const toggle = event.target.closest('[data-toggle="dropdown"]');
            
            if (toggle) {
                event.preventDefault();
                const parent = toggle.parentElement;
                const menu = parent.querySelector('.dropdown-menu');
                const isOpen = parent.classList.contains('show');

                // Close all other open dropdowns first
                closeAllDropdowns();

                // Toggle the current one
                if (!isOpen) {
                    parent.classList.add('show');
                    menu.classList.add('show');
                    toggle.setAttribute('aria-expanded', 'true');
                }
            } else if (!event.target.closest('.dropdown-menu')) {
                // 2. Close dropdowns if clicking outside the menu or toggle
                closeAllDropdowns();
            }
        });

        // Function to remove 'show' classes from all dropdown elements
        function closeAllDropdowns() {
            document.querySelectorAll('.dropdown, .dropup').forEach(container => {
                container.classList.remove('show');
                const menu = container.querySelector('.dropdown-menu');
                const toggle = container.querySelector('[data-toggle="dropdown"]');
                if (menu) menu.classList.remove('show');
                if (toggle) toggle.setAttribute('aria-expanded', 'false');
            });
        }

        // 3. Handle 'Esc' key to close dropdowns for accessibility
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeAllDropdowns();
            }
        });
    });
</script>

</body>
</html>
