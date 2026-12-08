<?php

namespace Modules\AIAssistant\Security;

use App\Models\User;
use App\Services\ModuleAccessService;
use App\Services\WarehouseAccessService;
use Illuminate\Support\Facades\Cache;
use Modules\AIAssistant\DTO\WarehouseScope;
use Nwidart\Modules\Facades\Module;

/**
 * Immutable server-side access and security context for the SalePro AI Assistant.
 *
 * Resolves authorization, warehouse scoping, module enablement, and tenant boundaries
 * directly from authoritative SalePro services. Fail-closed by default.
 */
final readonly class AssistantAccessContext
{
    /**
     * @param User|null $user The authenticated user executing the assistant request
     * @param string|null $tenantId Current tenant identifier if tenancy applies
     * @param string $warehouseClassification Classification from WarehouseAccessService
     * @param bool $isGlobalWarehouseAccess True if user has unrestricted multi-warehouse access
     * @param bool $isRestrictedWarehouseAccess True if restricted to a specific warehouse set
     * @param array<int> $allowedWarehouseIds List of allowed warehouse IDs (empty if no access or global)
     * @param bool $isPortalUser True if user is a customer portal identity (role_id = 5)
     * @param int|null $portalCustomerId Linked customer record ID for portal identity
     * @param int|null $ownUserId Set if staff_access is 'own' and user is not global
     * @param array<string, mixed> $pageContext Validated page/entity context from request
     */
    public function __construct(
        public ?User $user,
        public ?string $tenantId,
        public string $warehouseClassification,
        public bool $isGlobalWarehouseAccess,
        public bool $isRestrictedWarehouseAccess,
        public array $allowedWarehouseIds = [],
        public bool $isPortalUser = false,
        public ?int $portalCustomerId = null,
        public ?int $ownUserId = null,
        public array $pageContext = [],
    ) {}

    /**
     * Build an immutable AssistantAccessContext from authoritative SalePro services.
     */
    public static function fromUser(
        ?User $user,
        array $pageContext = [],
        ?string $tenantId = null,
        ?WarehouseAccessService $warehouseAccess = null,
        ?ModuleAccessService $moduleAccess = null
    ): self {
        $warehouseAccess ??= app(WarehouseAccessService::class);

        $resolvedTenantId = $tenantId;
        if ($resolvedTenantId === null && function_exists('tenant') && tenant('id')) {
            $resolvedTenantId = (string) tenant('id');
        }

        if (!$user) {
            return new self(
                user: null,
                tenantId: $resolvedTenantId,
                warehouseClassification: WarehouseAccessService::INVALID_OPERATIONAL,
                isGlobalWarehouseAccess: false,
                isRestrictedWarehouseAccess: true,
                allowedWarehouseIds: [],
                isPortalUser: false,
                portalCustomerId: null,
                ownUserId: null,
                pageContext: $pageContext
            );
        }

        $isSuperAdminOrOwner = false;
        $roleId = (int) ($user?->role_id ?? 0);
        if ($roleId > 0) {
            if ($roleId <= 2) {
                $isSuperAdminOrOwner = true;
            } else {
                try {
                    $roleName = strtolower(trim((string) \Illuminate\Support\Facades\DB::table('roles')->where('id', $roleId)->value('name')));
                    if (in_array($roleName, ['admin', 'owner', 'super admin'], true)) {
                        $isSuperAdminOrOwner = true;
                    }
                } catch (\Throwable) {}
            }
        }

        $classification = $isSuperAdminOrOwner ? WarehouseAccessService::GLOBAL_OPERATIONAL : $warehouseAccess->classification($user);
        $isGlobal = $isSuperAdminOrOwner || $warehouseAccess->isGlobal($user);
        $isPortal = !$isSuperAdminOrOwner && $warehouseAccess->isPortalIdentity($user);
        $portalCustomerId = $warehouseAccess->portalCustomerId($user);

        $allowedWarehouseIds = [];
        $isRestricted = false;
        $ownUserId = null;

        if ($isGlobal) {
            $isGlobalWarehouseAccess = true;
            $isRestricted = false;
            $allowedWarehouseIds = [];
        } elseif ($isPortal) {
            $isGlobalWarehouseAccess = false;
            $isRestricted = true;
            $allowedWarehouseIds = []; // Portal identity cannot view warehouse internal operations
        } elseif ($classification === WarehouseAccessService::WAREHOUSE_OPERATIONAL) {
            $isGlobalWarehouseAccess = false;
            $isRestricted = true;
            $whId = $warehouseAccess->warehouseId($user);
            $allowedWarehouseIds = $whId ? [(int) $whId] : [];
        } else {
            // INVALID_OPERATIONAL or unrecognized: fail closed with empty allowed IDs
            $isGlobalWarehouseAccess = false;
            $isRestricted = true;
            $allowedWarehouseIds = [];
        }

        // Check staff_access == 'own' for non-global staff
        if (!$isGlobal && !$isPortal) {
            $generalSetting = function_exists('gen_setting') ? gen_setting() : (Cache::get('general_setting') ?? \Illuminate\Support\Facades\DB::table('general_settings')->latest()->first());
            $staffAccess = optional($generalSetting)->staff_access ?? 'all';
            if ($staffAccess === 'own') {
                $ownUserId = $user->id;
            }
        }

        $trustedPageContext = app(\Modules\AIAssistant\Services\PageContextResolver::class)->resolve(
            $user,
            $isRestricted,
            $allowedWarehouseIds,
            $pageContext
        );

        return new self(
            user: $user,
            tenantId: $resolvedTenantId,
            warehouseClassification: $classification,
            isGlobalWarehouseAccess: $isGlobalWarehouseAccess,
            isRestrictedWarehouseAccess: $isRestricted,
            allowedWarehouseIds: $allowedWarehouseIds,
            isPortalUser: $isPortal,
            portalCustomerId: $portalCustomerId,
            ownUserId: $ownUserId,
            pageContext: $trustedPageContext
        );
    }

    /**
     * Check if the authenticated user is an Admin, Super Admin, or Owner.
     */
    public function isSuperAdminOrOwner(): bool
    {
        if (!$this->user) {
            return false;
        }

        $roleId = (int) ($this->user->role_id ?? 0);
        if ($roleId > 0 && $roleId <= 2) {
            return true;
        }

        if ($roleId > 0) {
            try {
                $roleName = strtolower(trim((string) \Illuminate\Support\Facades\DB::table('roles')->where('id', $roleId)->value('name')));
                return in_array($roleName, ['admin', 'owner', 'super admin'], true);
            } catch (\Throwable) {}
        }

        return false;
    }

    /**
     * Check if the authenticated user has a specific permission. Fail-closed.
     */
    public function hasPermission(string $permission): bool
    {
        if (!$this->user) {
            return false;
        }

        // Admin / Owner roles have all permissions by system policy
        if ($this->isSuperAdminOrOwner()) {
            return true;
        }

        return $this->user->can($permission);
    }

    /**
     * Check if the authenticated user has ANY of the specified permissions. Fail-closed.
     *
     * @param array<string> $permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        if (!$this->user) {
            return false;
        }

        if (empty($permissions)) {
            return true;
        }

        if ($this->isSuperAdminOrOwner()) {
            return true;
        }

        foreach ($permissions as $perm) {
            if ($this->user->can($perm)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if the authenticated user has ALL of the specified permissions. Fail-closed.
     *
     * @param array<string> $permissions
     */
    public function hasAllPermissions(array $permissions): bool
    {
        if (!$this->user) {
            return false;
        }

        if (empty($permissions)) {
            return true;
        }

        if ($this->isSuperAdminOrOwner()) {
            return true;
        }

        foreach ($permissions as $perm) {
            if (!$this->user->can($perm)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check whether a specific SalePro module is installed and operational.
     */
    public function isModuleAvailable(string $module): bool
    {
        $slug = strtolower(trim($module));
        if ($slug === '') {
            return true;
        }

        // Authoritative ModuleAccessService check for modules registered in ModuleRegistry
        if (\App\Services\ModuleRegistry::get($slug) !== null) {
            /** @var \App\Services\ModuleAccessService $moduleAccess */
            $moduleAccess = app(\App\Services\ModuleAccessService::class);
            if (!$moduleAccess->businessEnabled($slug)) {
                return false;
            }
            if (in_array($slug, ['ecommerce', 'woocommerce'], true)) {
                return $moduleAccess->isOperational($slug);
            }
            return true;
        }

        // Other Nwidart modules (Manufacturing, Restaurant, Repair, etc.)
        $discovered = Module::find($module);
        if (!$discovered || !$discovered->isEnabled()) {
            return false;
        }

        // Check general_settings.disabled_modules
        if (\Illuminate\Support\Facades\Schema::hasTable('general_settings') && \Illuminate\Support\Facades\Schema::hasColumn('general_settings', 'disabled_modules')) {
            $disabled = \Illuminate\Support\Facades\DB::table('general_settings')->latest('id')->value('disabled_modules');
            if ($disabled) {
                $trimmed = trim((string) $disabled);
                $disabledList = [];
                if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
                    $decoded = json_decode($trimmed, true);
                    if (is_array($decoded)) {
                        $disabledList = array_map(fn($item) => strtolower(trim((string) $item)), $decoded);
                    }
                } else {
                    $disabledList = array_values(array_filter(array_map('trim', explode(',', strtolower($trimmed)))));
                }
                if (in_array($slug, $disabledList, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Convert this access context into a WarehouseScope value object for legacy skill compatibility.
     */
    public function toWarehouseScope(): WarehouseScope
    {
        $selectedWarehouseId = isset($this->pageContext['warehouse_id'])
            ? (int) $this->pageContext['warehouse_id']
            : null;

        // PageContextResolver has already authorized this value.  A selected
        // warehouse must narrow global users too; it must never be discarded
        // merely because staff_access also limits rows to the current user.
        if ($selectedWarehouseId > 0) {
            return new WarehouseScope(
                isRestricted: true,
                warehouseIds: [$selectedWarehouseId],
                ownUserId: $this->ownUserId
            );
        }

        if ($this->isGlobalWarehouseAccess) {
            return new WarehouseScope(isRestricted: false, warehouseIds: [], ownUserId: null);
        }

        return new WarehouseScope(
            isRestricted: $this->isRestrictedWarehouseAccess,
            warehouseIds: $this->allowedWarehouseIds,
            ownUserId: $this->ownUserId
        );
    }

    /**
     * Export business context array for AssistantContextData.
     *
     * @return array<string, mixed>
     */
    public function toBusinessContext(): array
    {
        $ctx = [];
        if ($this->ownUserId !== null) {
            $ctx['own_user_id'] = $this->ownUserId;
        }
        if ($this->isRestrictedWarehouseAccess) {
            $ctx['warehouse_ids'] = $this->allowedWarehouseIds;
        }
        if ($this->isPortalUser && $this->portalCustomerId !== null) {
            $ctx['customer_id'] = $this->portalCustomerId;
        }
        if (!empty($this->pageContext)) {
            $ctx['page_context'] = $this->pageContext;
        }

        return $ctx;
    }
}
