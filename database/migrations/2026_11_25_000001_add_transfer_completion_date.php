<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guarded: some hostings received this column from a targeted patch first.
        if (!Schema::hasColumn('transfers', 'completed_at')) {
            Schema::table('transfers', function (Blueprint $table) {
                $table->timestamp('completed_at')->nullable()->after('status');
            });
        }

        DB::table('transfers')->where('status', 1)->whereNull('completed_at')
            ->update(['completed_at' => DB::raw('COALESCE(updated_at, created_at)')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('transfers', 'completed_at')) {
            Schema::table('transfers', function (Blueprint $table) {
                $table->dropColumn('completed_at');
            });
        }
    }
};
