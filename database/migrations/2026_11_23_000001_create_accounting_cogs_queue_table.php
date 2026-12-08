<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-sale COGS journals are posted separately from the revenue journal.
     * accounting_sync_queue is unique on (source_type, source_id) and already
     * tracks the revenue journal of the same sale, so COGS outcomes need their
     * own row. Only failures (and their later resolution) are recorded here.
     */
    public function up(): void
    {
        if (Schema::hasTable('accounting_cogs_queue')) {
            return;
        }

        Schema::create('accounting_cogs_queue', function (Blueprint $table) {
            $table->id();
            $table->string('source_type');
            $table->unsignedBigInteger('source_id');
            $table->string('status', 16)->default('failed');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['source_type', 'source_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_cogs_queue');
    }
};
