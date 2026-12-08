<?php
namespace App\Mail;

use App\Localization\LocalizationStore;
use App\Localization\PackCatalog;
use Illuminate\Mail\Mailable;

/** Keeps localized mail rendering separate from financial/content calculations. */
abstract class LocalizedMailable extends Mailable
{
    public function withLocale($locale, $callback)
    {
        $store = app(LocalizationStore::class); $store->reset();
        // Laravel sets locale automatically for HasLocalePreference recipients.
        // For an email string, use a matching application user's scoped preference.
        if (!$locale && isset($this->to[0]['address']) && $store->db()->getSchemaBuilder()->hasTable('users')) {
            $id = $store->db()->table('users')->where('email', $this->to[0]['address'])->value('id');
            $locale = $store->userLocale($id ? (int) $id : null);
        }
        $locale = app(PackCatalog::class)->canonical((string) $locale);
        $locale = $locale && $store->installed($locale) ? $locale : $store->defaultLocale();
        $oldLocale = app()->getLocale(); $oldDirection = config('localization.direction', 'ltr');
        app('translator')->setLoaded([]); app()->setLocale($locale);
        config(['localization.direction' => config('localization.languages.'.$locale.'.direction', 'ltr')]);
        try { return $callback(); }
        finally {
            app()->setLocale($oldLocale); config(['localization.direction' => $oldDirection]);
            app('translator')->setLoaded([]); $store->reset();
        }
    }
}
