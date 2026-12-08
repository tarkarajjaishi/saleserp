<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer social sign-in keys live in external_services, like payment
 * gateway keys, so each store (and each SaaS tenant database) keeps its own.
 */
return new class extends Migration {
    private const ROWS = ['Google Login', 'Facebook Login'];

    public function up(): void
    {
        if (!Schema::hasTable('external_services')) {
            return;
        }

        foreach (self::ROWS as $name) {
            $exists = DB::table('external_services')->where('type', 'social_login')->where('name', $name)->exists();
            if (!$exists) {
                DB::table('external_services')->insert([
                    'name' => $name,
                    'type' => 'social_login',
                    'details' => 'Client ID,Client Secret;,',
                    'active' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('external_services')) {
            DB::table('external_services')->where('type', 'social_login')->whereIn('name', self::ROWS)->delete();
        }
    }
};
