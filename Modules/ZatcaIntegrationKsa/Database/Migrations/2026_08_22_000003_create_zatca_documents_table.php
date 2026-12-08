<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('zatca_ksa_documents')) {
            return;
        }

        Schema::create('zatca_ksa_documents', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('egs_unit_id')->constrained('zatca_egs_units')->cascadeOnDelete();
            $table->unsignedInteger('warehouse_id');
            $table->string('source_type', 20);
            $table->unsignedBigInteger('source_id');
            $table->string('invoice_number');
            $table->string('document_type', 20);
            $table->string('invoice_subtype', 20);
            $table->string('environment', 20);
            $table->unsignedBigInteger('icv');
            $table->text('previous_hash');
            $table->text('invoice_hash')->nullable();
            $table->string('status', 30)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->json('snapshot');
            $table->longText('unsigned_xml')->nullable();
            $table->longText('signed_xml')->nullable();
            $table->longText('cleared_xml')->nullable();
            $table->longText('qr_code')->nullable();
            $table->json('zatca_response')->nullable();
            $table->json('warnings')->nullable();
            $table->json('errors')->nullable();
            $table->text('last_error')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['egs_unit_id', 'icv']);
            $table->unique(['source_type', 'source_id', 'environment'], 'zatca_source_environment_unique');
            $table->index(['status', 'created_at']);
            $table->index(['warehouse_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zatca_ksa_documents');
    }
};
