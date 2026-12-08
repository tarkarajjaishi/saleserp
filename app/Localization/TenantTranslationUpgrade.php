<?php

namespace App\Localization;

/** Explicit upgrade of the tenant selected by Stancl, never the landlord. */
class TenantTranslationUpgrade extends StandaloneTranslationUpgrade
{
    public function run(?string $connection = null): array
    {
        if (!config('database.connections.saleprosaas_landlord') || !function_exists('tenancy')
            || !tenancy()->initialized || config('database.default') !== 'tenant'
            || ($connection !== null && $connection !== 'tenant')) {
            throw new \RuntimeException('A translation upgrade requires an initialized SaaS tenant connection.');
        }
        return $this->runForConnection('tenant', 'tenant');
    }
}
