<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ecommerce_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('ecommerce_settings', 'google_login_enabled')) {
                $table->boolean('google_login_enabled')->default(false);
            }
            if (!Schema::hasColumn('ecommerce_settings', 'facebook_login_enabled')) {
                $table->boolean('facebook_login_enabled')->default(false);
            }
        });

        if (Schema::hasTable('ecommerce_customer_social_identities')) {
            return;
        }

        Schema::create('ecommerce_customer_social_identities', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->string('provider', 20);
            $table->string('provider_user_id');
            $table->timestamps();
            $table->unique(['provider', 'provider_user_id'], 'ecommerce_social_provider_identity_unique');
            $table->unique(['user_id', 'provider'], 'ecommerce_social_user_provider_unique');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_customer_social_identities');
        Schema::table('ecommerce_settings', function (Blueprint $table) {
            $table->dropColumn(['google_login_enabled', 'facebook_login_enabled']);
        });
    }
};
