<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mpesa_payment_attempts', function (Blueprint $table) {
            $table->char('initiation_key', 64)->nullable()->unique();
        });

        Schema::create('mpesa_callback_inbox', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('checkout_request_id', 191)->unique();
            $table->json('payload');
            $table->unsignedSmallInteger('replay_attempts')->default(0);
            $table->timestamp('last_replayed_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index(['processed_at', 'last_replayed_at'], 'mpesa_callback_replay_candidates');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_callback_inbox');
        Schema::table('mpesa_payment_attempts', function (Blueprint $table) {
            $table->dropUnique(['initiation_key']);
            $table->dropColumn('initiation_key');
        });
    }
};
