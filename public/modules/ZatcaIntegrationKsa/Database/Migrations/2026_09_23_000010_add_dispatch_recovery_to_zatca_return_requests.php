<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('zatca_return_requests', function (Blueprint $table): void {
            $table->unsignedSmallInteger('recovery_attempts')->default(0);
            $table->timestamp('recovery_attempted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('zatca_return_requests', function (Blueprint $table): void {
            $table->dropColumn(['recovery_attempts', 'recovery_attempted_at']);
        });
    }
};
