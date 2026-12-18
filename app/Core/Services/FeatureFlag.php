<?php

namespace App\Core\Services;

use App\Models\PlanFeature;
use App\Models\Tenant;
use App\Models\TenantUsage;

/**
 * Feature flags and quota accounting.
 *
 * A central single-tenant installation has no commercial tenant context and
 * keeps its platform features available. Once a tenant context exists, plan
 * entitlements are explicit and fail closed: a missing plan or feature row is
 * not permission to use a paid feature.
 */
class FeatureFlag
{
    public static function enabled(string $key, $tenant = null): bool
    {
        $tenant = $tenant ?: tenant();

        // Platform/core operation outside a tenant context.
        if (! $tenant instanceof Tenant) {
            return true;
        }

        // A tenant without an assigned plan has no paid feature grants.
        if (! $tenant->plan_id) {
            return false;
        }

        try {
            $feature = PlanFeature::where('key', $key)
                ->where('plan_id', $tenant->plan_id)
                ->first();

            return $feature ? (bool) $feature->is_enabled : false;
        } catch (\Throwable $e) {
            // Missing/unavailable entitlement storage must never grant access.
            report($e);

            return false;
        }
    }

    public static function limit(string $key, $tenant = null): ?int
    {
        $tenant = $tenant ?: tenant();

        try {
            if (! $tenant instanceof Tenant || ! $tenant->plan_id) {
                return null;
            }

            $limits = PlanFeature::where('key', $key)
                ->where('plan_id', $tenant->plan_id)
                ->value('limits');

            if (! is_array($limits)) {
                return null;
            }

            $value = $limits['limit'] ?? $limits['max'] ?? null;

            return $value === null ? null : (int) $value;
        } catch (\Throwable $e) {
            report($e);

            // Do not silently interpret an unavailable entitlement store as
            // an unlimited quota for a tenant. The caller must fail the action.
            if ($tenant instanceof Tenant) {
                throw new \\RuntimeException('Unable to verify tenant quota.', 0, $e);
            }

            return null;
        }
    }

    public static function track(string $metric, int $delta = 1, $tenant = null): void
    {
        $tenant = $tenant ?: tenant();

        try {
            TenantUsage::record(
                $tenant instanceof Tenant ? $tenant->id : 'default',
                $metric,
                $delta,
                self::limit($metric, $tenant)
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function used(string $metric, $tenant = null): int
    {
        $tenant = $tenant ?: tenant();

        try {
            return (int) TenantUsage::where('tenant_id', $tenant instanceof Tenant ? $tenant->id : 'default')
                ->where('metric', $metric)
                ->where('period', now()->format('Y-m'))
                ->value('used');
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    public static function exhausted(string $metric, $tenant = null): bool
    {
        $limit = self::limit($metric, $tenant);

        return $limit !== null && self::used($metric, $tenant) >= $limit;
    }
}
