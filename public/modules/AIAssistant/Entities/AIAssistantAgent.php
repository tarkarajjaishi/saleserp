<?php

namespace Modules\AIAssistant\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AIAssistant\Services\AgentCapabilityRegistry;

class AIAssistantAgent extends Model
{
    use SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'ai_assistant_agents';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'capability_key',
        'description',
        'avatar',
        'is_enabled',
        'sort_order',
        'created_by',
        'tenant_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_enabled' => 'boolean',
        'sort_order' => 'integer',
        'created_by' => 'integer',
        'tenant_id'  => 'integer',
    ];

    /**
     * The user who created this agent.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Conversations assigned to this agent.
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(AIConversation::class, 'agent_id');
    }

    protected static function booted(): void
    {
        static::deleting(function (AIAssistantAgent $agent) {
            if (\Illuminate\Support\Facades\Schema::hasTable('ai_assistant_active_agents')) {
                \Illuminate\Support\Facades\DB::table('ai_assistant_active_agents')->where('agent_id', $agent->id)->delete();
            }
        });

        static::saved(function (AIAssistantAgent $agent) {
            if (!$agent->is_enabled && \Illuminate\Support\Facades\Schema::hasTable('ai_assistant_active_agents')) {
                \Illuminate\Support\Facades\DB::table('ai_assistant_active_agents')->where('agent_id', $agent->id)->delete();
            }
        });
    }

    /**
     * Scope query to authoritative active responders only (backed by ai_assistant_active_agents).
     */
    public function scopeEnabled(Builder $query): Builder
    {
        return $this->scopeActiveResponder($query);
    }

    /**
     * Scope query to authoritative active responder agents only.
     */
    public function scopeActiveResponder(Builder $query, ?string $tenantId = null): Builder
    {
        $query->where('is_enabled', true);

        if (!\Illuminate\Support\Facades\Schema::hasTable('ai_assistant_active_agents')) {
            return $query;
        }

        return $query->whereIn('ai_assistant_agents.id', function ($sub) use ($tenantId) {
            $q = $sub->select('agent_id')->from('ai_assistant_active_agents');
            if ($tenantId !== null) {
                $q->where('tenant_id', $tenantId);
            }
        });
    }

    /**
     * Check if this agent is the authoritative active responder for its capability.
     */
    public function isAuthoritativeActive(): bool
    {
        if (!$this->is_enabled) {
            return false;
        }

        if (!\Illuminate\Support\Facades\Schema::hasTable('ai_assistant_active_agents')) {
            return true;
        }

        $tenantId = (string) ($this->tenant_id ?? '');
        return \Illuminate\Support\Facades\DB::table('ai_assistant_active_agents')
            ->where('agent_id', $this->id)
            ->where('capability_key', $this->capability_key)
            ->where('tenant_id', $tenantId)
            ->exists();
    }

    /**
     * Scope query by capability key.
     */
    public function scopeForCapability(Builder $query, string $capabilityKey): Builder
    {
        return $query->where('capability_key', $capabilityKey);
    }

    /**
     * Get 1-2 character initials for display avatar fallback.
     */
    public function getInitialsAttribute(): string
    {
        $words = preg_split('/\s+/u', trim($this->name ?? ''));
        if (empty($words) || $words[0] === '') {
            return 'AI';
        }

        if (count($words) === 1) {
            return mb_strtoupper(mb_substr($words[0], 0, 2, 'UTF-8'), 'UTF-8');
        }

        return mb_strtoupper(mb_substr($words[0], 0, 1, 'UTF-8') . mb_substr($words[1], 0, 1, 'UTF-8'), 'UTF-8');
    }

    /**
     * Get human-readable department label from capability registry.
     */
    public function getDepartmentAttribute(): string
    {
        $capability = AgentCapabilityRegistry::get($this->capability_key);
        return $capability['department'] ?? ucfirst($this->capability_key);
    }
}
