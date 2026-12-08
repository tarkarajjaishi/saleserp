<?php
namespace App\Providers;
class DatabaseTranslationServiceProvider extends \Illuminate\Translation\TranslationServiceProvider
{
    protected function registerLoader()
    {
        $this->app->singleton('translation.loader', fn ($app) => new \App\Localization\DatabaseTranslationLoader(
            $app['files'], [base_path('vendor/laravel/framework/src/Illuminate/Translation/lang'), $app['path.lang']]
        ));
    }
}
