<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('warehouse_id');
            $table->unsignedInteger('category_id')->nullable();
            $table->string('code')->unique();
            $table->string('name');
            $table->unsignedInteger('quantity');
            $table->string('model')->nullable();
            $table->string('serial_no')->nullable();
            $table->date('purchase_date')->nullable();
            $table->string('ownership_type')->nullable();
            $table->decimal('unit_cost', 18, 4);
            $table->string('image')->nullable();
            $table->boolean('is_allocatable')->default(true);
            $table->text('description')->nullable();
            $table->unsignedInteger('created_by');
            $table->timestamps();
            $table->foreign('warehouse_id')->references('id')->on('warehouses');
            $table->foreign('category_id')->references('id')->on('asset_categories');
            $table->index(['warehouse_id', 'category_id']);
        });

        Schema::create('asset_warranties', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('asset_id');
            $table->date('starts_on');
            $table->unsignedInteger('months');
            $table->decimal('additional_cost', 18, 4)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->foreign('asset_id')->references('id')->on('assets');
        });

        Schema::create('asset_allocations', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('asset_id');
            $table->unsignedInteger('warehouse_id');
            $table->string('code')->unique();
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('quantity');
            $table->date('allocated_from');
            $table->date('allocated_until')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedInteger('allocated_by');
            $table->timestamps();
            $table->foreign('asset_id')->references('id')->on('assets');
            $table->index(['warehouse_id', 'asset_id']);
        });

        Schema::create('asset_revocations', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('asset_id');
            $table->unsignedInteger('allocation_id');
            $table->unsignedInteger('warehouse_id');
            $table->string('code')->unique();
            $table->unsignedInteger('quantity');
            $table->date('revoked_at');
            $table->text('reason');
            $table->unsignedInteger('revoked_by');
            $table->timestamps();
            $table->foreign('asset_id')->references('id')->on('assets');
            $table->foreign('allocation_id')->references('id')->on('asset_allocations');
            $table->index(['warehouse_id', 'asset_id']);
        });

        Schema::create('asset_maintenances', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('asset_id');
            $table->unsignedInteger('allocation_id')->nullable();
            $table->unsignedInteger('warehouse_id');
            $table->string('code')->unique();
            $table->unsignedInteger('quantity');
            $table->string('status')->default('new');
            $table->string('priority')->default('medium');
            $table->text('details');
            $table->text('resolution')->nullable();
            $table->unsignedInteger('assigned_to')->nullable();
            $table->unsignedInteger('requested_by');
            $table->string('attachment')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->foreign('asset_id')->references('id')->on('assets');
            $table->foreign('allocation_id')->references('id')->on('asset_allocations');
            $table->index(['warehouse_id', 'status']);
        });

        Schema::create('asset_events', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('asset_id');
            $table->unsignedInteger('warehouse_id');
            $table->string('event_type');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('actor_id');
            $table->string('reference_type');
            $table->unsignedInteger('reference_id');
            $table->text('details')->nullable();
            $table->timestamps();
            $table->foreign('asset_id')->references('id')->on('assets');
            $table->index(['warehouse_id', 'asset_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['asset_events', 'asset_maintenances', 'asset_revocations', 'asset_allocations', 'asset_warranties', 'assets', 'asset_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
