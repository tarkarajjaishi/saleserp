<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Modules\Woocommerce\Services\WooP0MigrationGuard;

return new class extends Migration {
    public function up(): void
    {
        $guard = app(WooP0MigrationGuard::class);
        if ($guard->assertReadyForInstallation() === WooP0MigrationGuard::ALREADY_INSTALLED) {
            return;
        }
        Schema::create('woo_p0_profiles',function(Blueprint $t) {
            $t->unsignedBigInteger('setting_id')->primary();$t->unsignedBigInteger('actor_id');
            $t->boolean('enabled')->default(false);$t->boolean('stock_enabled')->default(false);
            $t->boolean('allow_customer_creation')->default(false);$t->decimal('cod_credit_limit',20,4)->default(0);
            $t->dateTime('cutover_at');$t->unsignedInteger('version')->default(1);
            $t->dateTime('probe_at')->nullable();$t->string('probe_state')->default('unknown');
            $t->dateTime('heartbeat_at')->nullable();$t->timestamps();
        });
        Schema::create('woo_p0_product_maps',function(Blueprint $t) {
            $t->id();$t->unsignedBigInteger('setting_id');$t->unsignedBigInteger('remote_product_id');$t->unsignedBigInteger('remote_variation_id')->default(0);
            $t->unsignedBigInteger('product_id');$t->unsignedBigInteger('product_variant_id')->default(0);$t->unsignedBigInteger('variant_id')->default(0);
            $t->unsignedBigInteger('warehouse_id');$t->unsignedBigInteger('unit_id');$t->string('remote_sku');
            $t->boolean('enabled')->default(true);$t->unsignedInteger('version')->default(1);$t->unsignedInteger('safety_buffer')->default(0);
            $t->decimal('observed_remote_qty',20,4)->nullable();$t->dateTime('baseline_reviewed_at')->nullable();$t->timestamps();
            $t->unique(['setting_id','remote_product_id','remote_variation_id'],'woo_p0_remote_identity');
            $t->unique(['setting_id','product_id','product_variant_id'],'woo_p0_local_identity');
        });
        Schema::create('woo_p0_customer_maps',function(Blueprint $t) {
            $t->id();$t->unsignedBigInteger('setting_id');$t->string('remote_identity',100);$t->unsignedBigInteger('customer_id');$t->char('contact_hash',64);$t->timestamps();
            $t->unique(['setting_id','remote_identity'],'woo_p0_customer_identity');
        });
        Schema::create('woo_p0_orders',function(Blueprint $t) {
            $t->id();$t->unsignedBigInteger('setting_id');$t->unsignedBigInteger('remote_id');$t->string('state')->default('pending');
            $t->string('code')->nullable();$t->string('message')->nullable();$t->uuid('claim')->nullable();$t->dateTime('lease_until')->nullable();
            $t->unsignedInteger('attempts')->default(0);$t->dateTime('next_attempt_at')->nullable();$t->dateTime('observed_at')->nullable();
            $t->dateTime('source_modified_at')->nullable();$t->longText('snapshot')->nullable();$t->char('economic_hash',64)->nullable();
            $t->json('result')->nullable();$t->unsignedBigInteger('sale_id')->nullable();$t->unsignedBigInteger('customer_id')->nullable();$t->timestamps();
            $t->unique(['setting_id','remote_id'],'woo_p0_order_identity');$t->index(['state','next_attempt_at']);
        });
        Schema::create('woo_p0_stock',function(Blueprint $t) {
            $t->unsignedBigInteger('mapping_id')->primary();$t->unsignedBigInteger('generation')->default(1);$t->unsignedBigInteger('published_generation')->default(0);
            $t->string('state')->default('pending');$t->string('code')->nullable();$t->uuid('claim')->nullable();$t->dateTime('lease_until')->nullable();
            $t->decimal('target_qty',20,4)->nullable();$t->decimal('observed_qty',20,4)->nullable();$t->unsignedInteger('attempts')->default(0);
            $t->dateTime('next_attempt_at')->nullable();$t->dateTime('verified_at')->nullable();$t->timestamps();
        });
        Schema::create('woo_p0_scans',function(Blueprint $t) {
            $t->id();$t->unsignedBigInteger('setting_id');$t->string('state')->default('pending');$t->unsignedInteger('next_page')->default(1);
            $t->unsignedInteger('observed_count')->default(0);$t->string('code')->nullable();$t->dateTime('completed_at')->nullable();$t->timestamps();
        });
        // MySQL row triggers cover ORM and bulk/raw SQL writers in the same stock transaction.
        // They only mark mapped identities dirty; they never call a provider or alter stock.
        foreach (['INSERT'=>'NEW','UPDATE'=>'NEW','DELETE'=>'OLD'] as $event=>$row) {
            $where="m.product_id = {$row}.product_id AND m.warehouse_id = {$row}.warehouse_id AND m.variant_id = COALESCE({$row}.variant_id,0)";
            if ($event==='UPDATE') $where="($where) OR (m.product_id = OLD.product_id AND m.warehouse_id = OLD.warehouse_id AND m.variant_id = COALESCE(OLD.variant_id,0))";
            DB::unprepared("CREATE TRIGGER woo_p0_stock_".strtolower($event)." AFTER $event ON product_warehouse FOR EACH ROW INSERT INTO woo_p0_stock (mapping_id,generation,state,created_at,updated_at) SELECT m.id,1,'pending',NOW(),NOW() FROM woo_p0_product_maps m WHERE $where ON DUPLICATE KEY UPDATE generation = generation + 1, updated_at = NOW()");
        }

        $guard->assertInstallationComplete();
    }

    public function down(): void
    {
        throw new RuntimeException('P0 integration identities require a reviewed archival rollback; destructive down is disabled.');
    }
};
