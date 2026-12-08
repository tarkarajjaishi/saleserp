<?php

namespace Modules\AIAssistant\Services;

use App\Services\ModuleAccessService;
use App\Services\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AIAssistant\Security\AssistantAccessContext;
use Nwidart\Modules\Facades\Module;

class AgentCapabilityRegistry
{
    /**
     * Canonical registry of all AI Assistant capability profiles.
     * Separates the WHO (customizable agent persona) from the WHAT (trusted SalePro capability profile).
     */
    public const CAPABILITIES = [
        'business' => [
            'key' => 'business',
            'department' => 'Business Manager',
            'description' => 'Executive overview of your overall business, performance, and key alerts.',
            'module' => null, // Core
            'default_name' => 'Salama',
            'default_avatar' => 'dripicons-briefcase',
            'permissions' => ['module.aiassistant.access', 'ai-assistant-index'],
            'permission_policy' => 'any',
            'sort_order' => 1,
        ],
        'sales' => [
            'key' => 'sales',
            'department' => 'Sales & Customers',
            'description' => 'Sales performance, quotations, customers, returns, exchanges, and revenue metrics.',
            'module' => null, // Core
            'default_name' => 'Jason',
            'default_avatar' => 'dripicons-cart',
            'permissions' => ['sales-index', 'quotes-index', 'customer-index'],
            'permission_policy' => 'any',
            'sort_order' => 2,
        ],
        'supply' => [
            'key' => 'supply',
            'department' => 'Supply & Inventory',
            'description' => 'Inventory tracking, stockout risk, purchase orders, suppliers, and landed cost batches.',
            'module' => null, // Core
            'default_name' => 'Abdul',
            'default_avatar' => 'dripicons-box',
            'permissions' => ['products-index', 'purchases-index', 'suppliers-index'],
            'permission_policy' => 'any',
            'sort_order' => 3,
        ],
        'finance' => [
            'key' => 'finance',
            'department' => 'Finance & Accounting',
            'description' => 'Cash & bank accounts, receivables, payables, expenses, and financial health.',
            'module' => null, // Core
            'default_name' => 'Nora',
            'default_avatar' => 'dripicons-wallet',
            'permissions' => ['account-index', 'money-transfer', 'balance-sheet', 'expenses-index'],
            'permission_policy' => 'any',
            'sort_order' => 4,
        ],
        'people' => [
            'key' => 'people',
            'department' => 'HR & Staff',
            'description' => 'Workforce presence and basic staff visibility.',
            'module' => null, // Core feature
            'default_name' => 'Maya',
            'default_avatar' => 'dripicons-user-group',
            'permissions' => ['employees-index', 'attendance', 'payroll'],
            'permission_policy' => 'any',
            'sort_order' => 5,
        ],
        'restaurant' => [
            'key' => 'restaurant',
            'department' => 'Restaurant & Operations',
            'description' => 'Restaurant floor status and table availability when the Restaurant module is active.',
            'module' => 'restaurant', // Optional Nwidart module
            'default_name' => 'Rami',
            'default_avatar' => 'dripicons-store',
            'permissions' => ['module.restaurant.access', 'restaurant-table', 'restaurant-pos'],
            'permission_policy' => 'any',
            'sort_order' => 6,
        ],
    ];

    /**
     * Authoritative map of executable skills owned by each capability.
     * Derived strictly from actual registered skills in SkillRegistry.
     */
    public const CAPABILITY_SKILLS = [
        'business' => [
            'daily_snapshot',
            'business_attention_summary',
        ],
        'sales' => [
            'sales_summary',
            'top_products',
            'sales_comparison',
            'inactive_customers',
            'customer_due',
        ],
        'supply' => [
            'purchase_summary',
            'low_stock',
            'slow_moving_products',
            'stockout_risk',
            'dead_stock',
            'batch_expiry_alerts',
            'supplier_due',
        ],
        'finance' => [
            'customer_due',
            'supplier_due',
            'cash_bank_summary',
            'expense_summary',
            'financial_pnl',
            'receivable_concentration',
            'expense_comparison',
        ],
        'people' => [
            // Core HR
        ],
        'restaurant' => [
            // Optional Restaurant
        ],
    ];

    /**
     * Cross-module summary skills that Business Manager (Salama)
     * is explicitly permitted to route to, provided the user has permissions.
     */
    public const BUSINESS_CROSS_SUMMARY_SKILLS = [
        'sales_summary',
        'purchase_summary',
        'expense_summary',
        'cash_bank_summary',
        'financial_pnl',
        'low_stock',
        'customer_due',
        'supplier_due',
    ];

    public static function skillsForCapability(string $capabilityKey): array
    {
        return self::CAPABILITY_SKILLS[$capabilityKey] ?? [];
    }

    public static function getOwningCapability(string $skillKey): ?string
    {
        foreach (self::CAPABILITY_SKILLS as $capKey => $skills) {
            if (in_array($skillKey, $skills, true)) {
                return $capKey;
            }
        }
        return null;
    }

    /**
     * Get all registered capability profiles.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return self::CAPABILITIES;
    }

    /**
     * Alias for all()
     */
    public static function definitions(): array
    {
        return self::all();
    }

    /**
     * Get a specific capability profile by key.
     *
     * @param string $key
     * @return array<string, mixed>|null
     */
    public static function get(string $key): ?array
    {
        return self::CAPABILITIES[$key] ?? null;
    }

    /**
     * Check whether a capability is installed and active for the business.
     * Strictly verifies core vs optional modules and respects general_settings.disabled_modules.
     *
     * @param string $key
     * @return bool
     */
    public static function isAvailableForBusiness(string $key): bool
    {
        $capability = self::get($key);
        if (!$capability) {
            return false;
        }

        $module = $capability['module'];
        if ($module === null) {
            return true; // Core capability
        }

        $dummyContext = new AssistantAccessContext(
            user: null,
            tenantId: null,
            warehouseClassification: 'global_all',
            isGlobalWarehouseAccess: true,
            isRestrictedWarehouseAccess: false,
            allowedWarehouseIds: []
        );

        return $dummyContext->isModuleAvailable($module);
    }

    /**
     * Check whether a capability is accessible to a specific user context.
     * Requires both business availability AND user authorization.
     *
     * @param string $key
     * @param AssistantAccessContext $context
     * @return bool
     */
    public static function isAccessibleForUser(string $key, AssistantAccessContext $context): bool
    {
        if (!self::isAvailableForBusiness($key)) {
            return false;
        }

        $capability = self::get($key);
        if (!$capability) {
            return false;
        }

        // Superadmin and Owner have access to all business-available capabilities
        if ($context->isSuperAdminOrOwner()) {
            return true;
        }

        // Check required permissions
        $permissions = $capability['permissions'] ?? [];
        if (empty($permissions)) {
            return true;
        }

        $policy = $capability['permission_policy'] ?? 'any';
        return $policy === 'all'
            ? $context->hasAllPermissions($permissions)
            : $context->hasAnyPermission($permissions);
    }

    /**
     * Return all capability profiles that are available for this business.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function availableForBusiness(): array
    {
        return array_filter(self::CAPABILITIES, fn($cap, $key) => self::isAvailableForBusiness($key), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Return all capability profiles that are accessible to the given user context.
     *
     * @param AssistantAccessContext $context
     * @return array<string, array<string, mixed>>
     */
    public static function availableForUser(AssistantAccessContext $context): array
    {
        return array_filter(self::CAPABILITIES, fn($cap, $key) => self::isAccessibleForUser($key, $context), ARRAY_FILTER_USE_BOTH);
    }
}
