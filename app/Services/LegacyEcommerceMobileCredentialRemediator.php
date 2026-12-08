<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class LegacyEcommerceMobileCredentialRemediator
{
    public function inspect(bool $lockForUpdate = false): Collection
    {
        $users = DB::table('users')
            ->where('role_id', 5)
            ->where('email', 'demo')
            ->orderBy('id');

        if ($lockForUpdate) {
            $users->lockForUpdate();
        }

        return $users->get()
            ->filter(fn ($user) => $this->hasLegacyPassword($user))
            ->map(fn ($user) => $this->classify($user, $lockForUpdate))
            ->values();
    }

    public function remediate(?callable $beforeRotation = null): array
    {
        return DB::transaction(function () use ($beforeRotation) {
            $inspection = $this->inspect(true);
            $blocked = $inspection->whereIn('classification', ['blocked_active', 'blocked_ambiguous']);

            if ($blocked->isNotEmpty()) {
                throw new RuntimeException(
                    'Legacy ecommerce mobile credential remediation stopped before making changes: '
                    .$blocked->count().' active or ambiguous account(s) require review. '
                    .'Run "php artisan ecommerce:audit-legacy-mobile-credentials" for the affected IDs.'
                );
            }

            $eligibleIds = $inspection
                ->whereIn('classification', ['eligible_inactive', 'eligible_deleted'])
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $count = 0;

            foreach ($eligibleIds as $userId) {
                $user = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
                if (!$user || !$this->hasLegacyPassword($user)) {
                    continue;
                }

                $classification = $this->classify($user, true);
                if (!in_array($classification['classification'], ['eligible_inactive', 'eligible_deleted'], true)) {
                    throw new RuntimeException('Legacy ecommerce mobile account changed during remediation; no credentials were rotated.');
                }

                if ($beforeRotation) {
                    $beforeRotation($classification, $count);
                }

                DB::table('users')->where('id', $userId)->update([
                    'password' => Hash::make(Str::random(64)),
                    'updated_at' => now(),
                ]);
                $count++;
            }

            return [
                'rotated' => $count,
                'ignored_deleted_ambiguous' => $inspection->where('classification', 'ignored_deleted_ambiguous')->count(),
            ];
        });
    }

    private function classify(object $user, bool $lockCustomer = false): array
    {
        $customers = DB::table('customers')->where('user_id', $user->id);
        if ($lockCustomer) {
            $customers->lockForUpdate();
        }
        $customers = $customers->get();
        $customer = $customers->count() === 1 ? $customers->first() : null;
        $mismatches = $customer ? $this->legacyShapeMismatches($user, $customer) : ['linked_customer_count'];
        $evidence = $customer && $mismatches === [];
        $deleted = (bool) $user->is_deleted;

        if ($evidence && $deleted) {
            $classification = 'eligible_deleted';
        } elseif (!$evidence && $deleted) {
            $classification = 'ignored_deleted_ambiguous';
        } elseif (!$evidence) {
            $classification = 'blocked_ambiguous';
        } elseif ((bool) $user->is_active || (bool) $customer->is_active) {
            $classification = 'blocked_active';
        } else {
            $classification = 'eligible_inactive';
        }

        return [
            'user_id' => (int) $user->id,
            'customer_id' => $customer ? (int) $customer->id : null,
            'linked_customers' => $customers->count(),
            'user_active' => (bool) $user->is_active,
            'customer_active' => $customer ? (bool) $customer->is_active : null,
            'user_deleted' => $deleted,
            'phone' => (string) $user->phone,
            'classification' => $classification,
            'legacy_shape' => $evidence,
            'evidence_mismatches' => $mismatches,
        ];
    }

    private function legacyShapeMismatches(object $user, object $customer): array
    {
        $checks = [
            'customer_email' => strtolower(trim((string) $customer->email)) === 'demo',
            'matching_name' => (string) $customer->name === (string) $user->name,
            'matching_nonempty_phone' => trim((string) $user->phone) !== ''
                && (string) $customer->phone_number === (string) $user->phone,
            'customer_group' => (int) $customer->customer_group_id === 1,
            'blank_address' => trim((string) $customer->address) === '',
            'blank_city' => trim((string) $customer->city) === '',
            'blank_company' => $user->company_name === null && $customer->company_name === null,
            'no_operational_assignment' => $user->account_id === null
                && $user->biller_id === null
                && $user->warehouse_id === null
                && (int) $user->service_staff === 0,
            'contemporaneous_creation' => $this->timestampsAreContemporaneous($user->created_at, $customer->created_at),
        ];

        return array_keys(array_filter($checks, fn ($matches) => !$matches));
    }

    private function timestampsAreContemporaneous(mixed $userCreatedAt, mixed $customerCreatedAt): bool
    {
        if (!$userCreatedAt || !$customerCreatedAt) {
            return false;
        }

        try {
            return abs(Carbon::parse($userCreatedAt)->diffInSeconds(Carbon::parse($customerCreatedAt), false)) <= 300;
        } catch (\Throwable) {
            return false;
        }
    }

    private function hasLegacyPassword(object $user): bool
    {
        try {
            return Hash::check('demo', (string) $user->password);
        } catch (\Throwable) {
            return false;
        }
    }
}
