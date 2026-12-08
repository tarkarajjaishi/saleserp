<?php

namespace Modules\ZatcaIntegrationKsa\Database\Seeders;

use Illuminate\Database\Seeder;

class ZatcaIntegrationKsaDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ZatcaIntegrationKsaPermissionSeeder::class);
    }
}
