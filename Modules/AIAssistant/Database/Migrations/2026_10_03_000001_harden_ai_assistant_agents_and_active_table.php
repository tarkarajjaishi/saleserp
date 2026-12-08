<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class HardenAiAssistantAgentsAndActiveTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Create active agents table for hardware-enforced unique concurrency constraint
        if (!Schema::hasTable('ai_assistant_active_agents')) {
            Schema::create('ai_assistant_active_agents', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id', 100)->default('');
                $table->string('capability_key', 50);
                $table->unsignedBigInteger('agent_id');
                $table->timestamps();

                $table->unique(['tenant_id', 'capability_key'], 'unique_active_capability');
                $table->index('agent_id');
                $table->foreign('agent_id')
                    ->references('id')
                    ->on('ai_assistant_agents')
                    ->cascadeOnDelete();
            });
        } else {
            try {
                Schema::table('ai_assistant_active_agents', function (Blueprint $table) {
                    $table->foreign('agent_id')
                        ->references('id')
                        ->on('ai_assistant_agents')
                        ->cascadeOnDelete();
                });
            } catch (\Throwable) {
                // Ignore if constraint already exists
            }
        }

        // 2. Add real nullable foreign key on ai_conversations.agent_id if not present
        if (Schema::hasTable('ai_conversations') && Schema::hasTable('ai_assistant_agents')) {
            try {
                Schema::table('ai_conversations', function (Blueprint $table) {
                    $table->foreign('agent_id')
                        ->references('id')
                        ->on('ai_assistant_agents')
                        ->nullOnDelete();
                });
            } catch (\Throwable) {
                // Constraint may already exist or DB driver may not support
            }
        }

        // 3. Populate ai_assistant_active_agents with current active agents deterministically
        if (Schema::hasTable('ai_assistant_agents') && Schema::hasTable('ai_assistant_active_agents')) {
            try {
                app(\Modules\AIAssistant\Services\AgentService::class)->reconcileActiveAgents();
            } catch (\Throwable) {
                // Fallback deterministic reconciliation
                $capabilities = DB::table('ai_assistant_agents')
                    ->where('is_enabled', true)
                    ->whereNull('deleted_at')
                    ->distinct()
                    ->pluck('capability_key');

                foreach ($capabilities as $capKey) {
                    $winner = DB::table('ai_assistant_agents')
                        ->where('capability_key', $capKey)
                        ->where('is_enabled', true)
                        ->whereNull('deleted_at')
                        ->orderBy('sort_order', 'asc')
                        ->orderBy('id', 'asc')
                        ->first();

                    if ($winner) {
                        $tenantId = (string) ($winner->tenant_id ?? '');
                        DB::table('ai_assistant_active_agents')->updateOrInsert(
                            ['tenant_id' => $tenantId, 'capability_key' => $capKey],
                            ['agent_id' => $winner->id, 'updated_at' => now(), 'created_at' => now()]
                        );
                        DB::table('ai_assistant_agents')
                            ->where('capability_key', $capKey)
                            ->where('id', '!=', $winner->id)
                            ->where('is_enabled', true)
                            ->whereNull('deleted_at')
                            ->update(['is_enabled' => false]);
                    }
                }
            }
        }

        // 4. Grant permission to Owner role as well as Admin
        $permission = Permission::firstOrCreate([
            'name' => 'ai-assistant-agent-manage',
            'guard_name' => 'web',
        ]);

        $ownerRole = Role::where('name', 'Owner')->first() ?? Role::where('id', 2)->first();
        if ($ownerRole) {
            $ownerRole->givePermissionTo($permission);
        }

        $adminRole = Role::where('name', 'Admin')->first() ?? Role::where('id', 1)->first();
        if ($adminRole) {
            $adminRole->givePermissionTo($permission);
        }

        app()->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('ai_conversations')) {
            try {
                Schema::table('ai_conversations', function (Blueprint $table) {
                    $table->dropForeign(['agent_id']);
                });
            } catch (\Throwable) {
                // Ignore if foreign key was not created
            }
        }

        Schema::dropIfExists('ai_assistant_active_agents');
    }
}
