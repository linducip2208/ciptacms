<?php

namespace Tests\Feature;

use App\Core\Services\FeatureFlag;
use App\Core\Services\TenantService;
use App\Http\Middleware\ResolveTenant;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Tests\TestCase;

class SaasCoreFoundationHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_mode_does_not_resolve_product_tenants_on_core_host(): void
    {
        $tenant = $this->tenant('core-customer', 'core.example.test', 'active');
        app()->instance('tenant', $tenant);
        config(['lindu.tenant_mode' => 'single']);

        $request = Request::create('https://core.example.test/health');

        $response = app(ResolveTenant::class)->handle(
            $request,
            fn () => new Response('ok')
        );

        $this->assertSame('ok', $response->getContent());
        $this->assertFalse(app()->bound('tenant'));
    }

    public function test_multi_mode_resolves_an_active_tenant(): void
    {
        $this->tenant('multi-customer', 'multi.example.test', 'active');
        config(['lindu.tenant_mode' => 'multi']);

        $request = Request::create('https://multi.example.test/health');

        app(ResolveTenant::class)->handle(
            $request,
            fn () => new Response('ok')
        );

        $this->assertTrue(app()->bound('tenant'));
        $this->assertSame('multi-customer', app('tenant')->name);
    }

    public function test_unmatched_host_clears_previous_request_tenant_context(): void
    {
        $tenant = $this->tenant('previous-customer', 'previous.example.test', 'active');
        app()->instance('tenant', $tenant);

        $resolved = app(TenantService::class)->resolve('unmatched.example.test');

        $this->assertNull($resolved);
        $this->assertFalse(app()->bound('tenant'));
    }

    public function test_tenant_plan_missing_feature_is_denied_even_if_another_plan_has_it(): void
    {
        $otherPlan = Plan::create([
            'name' => 'Other plan', 'slug' => 'other-'.Str::lower(Str::random(8)),
            'price' => 1000, 'billing_period' => 'monthly', 'is_active' => true,
        ]);
        PlanFeature::create([
            'plan_id' => $otherPlan->id,
            'key' => 'advanced_reports',
            'is_enabled' => true,
        ]);

        $plan = Plan::create([
            'name' => 'Restricted plan', 'slug' => 'restricted-'.Str::lower(Str::random(8)),
            'price' => 0, 'billing_period' => 'monthly', 'is_active' => true,
        ]);
        $tenant = $this->tenant('restricted-customer', null, 'active', $plan->id);

        $this->assertFalse(FeatureFlag::enabled('advanced_reports', $tenant));
    }

    public function test_tenant_without_plan_has_no_paid_feature_entitlement(): void
    {
        $tenant = $this->tenant('unassigned-customer', null, 'active');

        $this->assertFalse(FeatureFlag::enabled('advanced_reports', $tenant));
    }

    private function tenant(string $name, ?string $domain, string $status, ?int $planId = null): Tenant
    {
        $id = (string) Str::uuid();

        return Tenant::create([
            'id' => $id,
            'uuid' => $id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'domain' => $domain,
            'status' => $status,
            'plan_id' => $planId,
        ]);
    }
}
