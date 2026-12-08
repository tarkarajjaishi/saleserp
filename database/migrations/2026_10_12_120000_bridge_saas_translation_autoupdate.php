<?php

use App\Localization\TenantTranslationUpgrade;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public $withinTransaction = false;

    public function up(): void
    {
        // The first ZIP extraction leaves the old DashboardController in memory.
        // Its tenants:migrate reaches this new migration inside each tenant.
        // Ordinary CLI migrations and new tenant creation remain schema-only.
        if (!config('database.connections.saleprosaas_landlord') || !function_exists('tenancy')
            || !tenancy()->initialized || !app()->bound('request')
            || !request()->routeIs('saas-version-upgrade')) return;
        \App\Localization\TranslationUpgradeBootstrap::prepare();
        (new TenantTranslationUpgrade())->run($this->getConnection());
    }

    public function down(): void
    {
        // Preserved customer languages, edits and defaults must survive rollback.
    }
};
