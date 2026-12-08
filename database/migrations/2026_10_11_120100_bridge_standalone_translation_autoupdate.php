<?php

use App\Localization\StandaloneTranslationUpgrade;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    // The adapter creates private backups before its own atomic data import.
    public $withinTransaction = false;

    public function up(): void
    {
        // Compatibility bridge for the old, already-loaded updater controller.
        // Ordinary CLI migrations and the fresh installer remain schema-only.
        if (!app()->bound('request') || !request()->routeIs('version-upgrade')) return;
        if (config('database.connections.saleprosaas_landlord')) return;
        \App\Localization\TranslationUpgradeBootstrap::prepare();
        (new StandaloneTranslationUpgrade())->run($this->getConnection());
    }

    public function down(): void
    {
        // A rollback must not delete preserved customer translations/defaults.
    }
};
