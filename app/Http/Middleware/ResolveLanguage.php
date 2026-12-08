<?php

namespace App\Http\Middleware;

use App\Localization\LocalizationStore;
use App\Localization\PackCatalog;
use Closure;
use Illuminate\Http\Request;

class ResolveLanguage
{
    public function handle(Request $request, Closure $next)
    {
        // The installer runs before a database is selected. An old login
        // session must not trigger a users query or bind translation state to
        // the empty connection before installProcess switches databases.
        if ($request->routeIs('install-*', 'saas-install-*')) {
            return $next($request);
        }

        if (\App\Localization\LocalizationRuntime::isLandlord()) {
            \App\Localization\LocalizationRuntime::reset();
            $oldLocale = app()->getLocale();
            $oldDirection = config('localization.direction', 'ltr');
            $locale = \App\Localization\LocalizationRuntime::landlordLocale($request);
            app()->setLocale($locale);
            config(['localization.direction' => in_array($locale, ['ar', 'fa', 'ur'], true) ? 'rtl' : 'ltr']);
            try { return $next($request); }
            finally {
                app()->setLocale($oldLocale);
                config(['localization.direction' => $oldDirection]);
                \App\Localization\LocalizationRuntime::reset();
            }
        }

        $store = app(LocalizationStore::class);
        $store->reset();
        $translator = app('translator'); $translator->setLoaded([]);
        $oldLocale = app()->getLocale(); $oldDirection = config('localization.direction', 'ltr');
        $sessionKey = 'localization.'.$store->context->identity();
        $candidates = [$store->userLocale(auth()->id()), $request->session()->get($sessionKey)];
        // Legacy cookie is used only for supported, installed languages, after preferences/session.
        $candidates[] = app(PackCatalog::class)->canonical((string) $request->cookie('language', ''));
        $locale = $store->defaultLocale();
        foreach ($candidates as $candidate) {
            if ($candidate && $store->installed($candidate)) { $locale = $candidate; break; }
        }
        app()->setLocale($locale);
        config(['localization.direction' => config('localization.languages.'.$locale.'.direction', 'ltr')]);
        try { return $next($request); }
        finally {
            app()->setLocale($oldLocale); config(['localization.direction' => $oldDirection]);
            $translator->setLoaded([]); $store->reset();
            app()->forgetInstance(\App\Localization\LocalizationContext::class);
            app()->forgetInstance(LocalizationStore::class);
        }
    }
}
