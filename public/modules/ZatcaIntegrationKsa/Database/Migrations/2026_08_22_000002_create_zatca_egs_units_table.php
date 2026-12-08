<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('zatca_egs_units')) {
            return;
        }

        Schema::create('zatca_egs_units', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('warehouse_id')->unique();
            $table->string('environment', 20)->default('sandbox');
            $table->string('status', 30)->default('not_configured');
            $table->string('invoice_types', 4)->default('1100');
            $table->uuid('egs_uuid')->unique();
            $table->string('egs_serial_number')->nullable();
            $table->string('solution_version', 30)->default('1.0');
            $table->string('organization_name');
            $table->string('organization_unit_name');
            $table->string('common_name');
            $table->string('vat_number', 15);
            $table->string('seller_name');
            $table->string('seller_name_ar')->nullable();
            $table->string('crn', 20);
            $table->string('business_category', 100);
            $table->string('street');
            $table->string('building_number', 4);
            $table->string('additional_number', 4)->nullable();
            $table->string('district');
            $table->string('city');
            $table->string('postal_code', 5);
            $table->string('country_code', 2)->default('SA');
            $table->unsignedBigInteger('current_icv')->default(0);
            $table->text('previous_invoice_hash')->nullable();
            $table->dateTime('activation_at')->nullable();
            $table->text('csr')->nullable();
            $table->text('private_key')->nullable();
            $table->text('public_key')->nullable();
            $table->longText('compliance_certificate')->nullable();
            $table->text('compliance_secret')->nullable();
            $table->string('compliance_request_id')->nullable();
            $table->json('compliance_checks')->nullable();
            $table->dateTime('compliance_passed_at')->nullable();
            $table->longText('production_certificate')->nullable();
            $table->text('production_secret')->nullable();
            $table->dateTime('certificate_issued_at')->nullable();
            $table->dateTime('certificate_expires_at')->nullable();
            $table->dateTime('last_onboarded_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['environment', 'status']);
            $table->index('activation_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zatca_egs_units');
    }
};
