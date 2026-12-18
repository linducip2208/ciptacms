<?php

namespace App\Http\Middleware;

use App\Core\Services\TenantService;
use Closure;
use Illuminate\Http\Request;

class ResolveTenant
{
    public function handle(Request $request, Closure $next)
    {
        // SAAS CORE runs as a single central control plane by default.
        // Product-tenant resolution is enabled only on deployments explicitly
        // configured for multi-tenant CMS hosting.
        if (config('lindu.tenant_mode', 'single') !== 'multi') {
            app()->forgetInstance('tenant');

            return $next($request);
        }

        app(TenantService::class)->resolve($request->getHost());

        return $next($request);
    }
}
