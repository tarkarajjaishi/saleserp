<?php

use Illuminate\Database\Migrations\Migration;
use App\Services\LegacyEcommerceMobileCredentialRemediator;

return new class extends Migration
{
    public function up(): void
    {
        app(LegacyEcommerceMobileCredentialRemediator::class)->remediate();
    }

    public function down(): void
    {
        // Security credential rotation is intentionally irreversible.
    }
};
