<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CreateAiAssistantAgentsTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('ai_assistant_agents')) {
            Schema::create('ai_assistant_agents', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('capability_key', 50);
                $table->text('description')->nullable();
                $table->string('avatar', 100)->nullable();
                $table->boolean('is_enabled')->default(true);
                $table->integer('sort_order')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('tenant_id')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['capability_key', 'is_enabled']);
                $table->index('tenant_id');
            });
        }

        // Add agent tracking columns to ai_conversations if not present
        if (Schema::hasTable('ai_conversations')) {
            Schema::table('ai_conversations', function (Blueprint $table) {
                if (!Schema::hasColumn('ai_conversations', 'agent_id')) {
                    $table->unsignedBigInteger('agent_id')->nullable()->after('user_id');
                }
                if (!Schema::hasColumn('ai_conversations', 'specialist_key')) {
                    $table->string('specialist_key', 50)->nullable()->after('agent_id');
                }
            });
        }

        $this->seedPermissionAndDefaults();

        // Support for stancl/tenancy if active
        if (function_exists('tenancy') && Schema::hasTable('tenants')) {
            $tenants = DB::table('tenants')->get();
            foreach ($tenants as $tenant) {
                try {
                    tenancy()->initialize($tenant);
                    $this->seedPermissionAndDefaults();
                } catch (\Throwable) {
                    // Continue across tenants gracefully
                } finally {
                    tenancy()->end();
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Safe rollback
        Schema::dropIfExists('ai_assistant_agents');

        if (Schema::hasTable('ai_conversations')) {
            Schema::table('ai_conversations', function (Blueprint $table) {
                if (Schema::hasColumn('ai_conversations', 'agent_id')) {
                    $table->dropColumn('agent_id');
                }
                if (Schema::hasColumn('ai_conversations', 'specialist_key')) {
                    $table->dropColumn('specialist_key');
                }
            });
        }
    }

    protected function seedPermissionAndDefaults(): void
    {
        // 1. Seed management permission
        $permission = Permission::firstOrCreate([
            'name' => 'ai-assistant-agent-manage',
            'guard_name' => 'web',
        ]);

        $adminRole = Role::where('id', 1)->first() ?? Role::where('name', 'Admin')->first();
        if ($adminRole) {
            $adminRole->givePermissionTo($permission);
        }

        app()->make(PermissionRegistrar::class)->forgetCachedPermissions();

        // 2. Seed default agents idempotently (never overwrite user customizations/renames)
        $defaults = [
            [
                'name' => 'Salama',
                'capability_key' => 'business',
                'description' => 'Executive overview of your overall business, performance, and key alerts.',
                'avatar' => 'dripicons-briefcase',
                'sort_order' => 1,
            ],
            [
                'name' => 'Jason',
                'capability_key' => 'sales',
                'description' => 'Sales performance, quotations, customers, returns, exchanges, and revenue metrics.',
                'avatar' => 'dripicons-cart',
                'sort_order' => 2,
            ],
            [
                'name' => 'Abdul',
                'capability_key' => 'supply',
                'description' => 'Inventory tracking, stockout risk, purchase orders, suppliers, and landed cost batches.',
                'avatar' => 'dripicons-box',
                'sort_order' => 3,
            ],
            [
                'name' => 'Nora',
                'capability_key' => 'finance',
                'description' => 'Cash & bank accounts, receivables, payables, expenses, and financial health.',
                'avatar' => 'dripicons-wallet',
                'sort_order' => 4,
            ],
            [
                'name' => 'Maya',
                'capability_key' => 'people',
                'description' => 'Employee attendance, leaves, overtime, and workforce summary.',
                'avatar' => 'dripicons-user-group',
                'sort_order' => 5,
            ],
            [
                'name' => 'Rami',
                'capability_key' => 'restaurant',
                'description' => 'Dining tables, kitchen orders, reservations, and dining floor occupancy.',
                'avatar' => 'dripicons-store',
                'sort_order' => 6,
            ],
        ];

        $now = now();
        foreach ($defaults as $agent) {
            $exists = DB::table('ai_assistant_agents')
                ->where('capability_key', $agent['capability_key'])
                ->whereNull('deleted_at')
                ->exists();

            if (!$exists) {
                DB::table('ai_assistant_agents')->insert([
                    'name' => $agent['name'],
                    'capability_key' => $agent['capability_key'],
                    'description' => $agent['description'],
                    'avatar' => $agent['avatar'],
                    'is_enabled' => true,
                    'sort_order' => $agent['sort_order'],
                    'created_by' => null,
                    'tenant_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
