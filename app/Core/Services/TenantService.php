<?php

namespace App\Core\Services;

use App\Models\Tenant;

class TenantService
{
    public function resolve(?string $host = null): ?Tenant
    {
        // A long-lived worker must never reuse the previous request's tenant.
        app()->forgetInstance('tenant');

        $host = strtolower(rtrim($host ?: request()->getHost(), '.'));

        try {
            $tenant = $this->queryForHost($host)->first();
        } catch (\Throwable $e) {
            // The tenants table may not exist yet during install.
            return null;
        }

        if ($tenant) {
            app()->instance('tenant', $tenant);
        }

        return $tenant;
    }

    /**
     * Resolve only an exact custom domain or a subdomain of the configured
     * platform base domain. The active-state predicate applies to both paths.
     */
    protected function queryForHost(string $host)
    {
        $exact = Tenant::where('domain', $host);
        $base = trim((string) config('tenancy.base_domain'), '.');

        if ($base === '') {
            return $exact->where('status', 'active');
        }

        $base = strtolower($base);
        $suffix = '.'.$base;

        if (! str_ends_with($host, $suffix)) {
            return $exact->where('status', 'active');
        }

        $label = substr($host, 0, -strlen($suffix));

        // Do not accept nested or empty subdomain labels.
        if ($label === '' || str_contains($label, '.')) {
            return $exact->where('status', 'active');
        }

        return Tenant::where(function ($q) use ($host, $label) {
            $q->where('domain', $host)->orWhere('subdomain', $label);
        })->where('status', 'active');
    }

    public function checkQuota(Tenant $t, string $key, int $increment = 0): bool
    {
        $quotas = $t->quotas ?? [];
        $limit = $quotas[$key.'_limit'] ?? PHP_INT_MAX;
        $used = $quotas[$key.'_used'] ?? 0;

        return ($used + $increment) <= $limit;
    }
}
