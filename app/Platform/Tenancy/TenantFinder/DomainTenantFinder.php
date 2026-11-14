<?php

namespace App\Platform\Tenancy\TenantFinder;

use App\Platform\Tenancy\Models\Tenant;
use App\Platform\Tenancy\Models\TenantDomain;
use Illuminate\Http\Request;
use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\TenantFinder\TenantFinder;

class DomainTenantFinder extends TenantFinder
{
    /**
     * Find tenant model for the given request by normalized domain host.
     */
    public function findTenant(Request $request): ?Tenant
    {
        // 1. Check for explicit bsdental_tenant cookie
        $cookieSlug = $request->cookies->get('bsdental_tenant');
        if (! empty($cookieSlug)) {
            $cookieTenant = Tenant::query()->where('slug', $cookieSlug)->first();
            if ($cookieTenant instanceof Tenant && $cookieTenant->isActive()) {
                return $cookieTenant;
            }
        }

        // 2. If session has an explicitly selected active tenant, use it
        if ($request->hasSession() && $tenantId = $request->session()->get('active_tenant_id')) {
            $sessionTenant = Tenant::query()->find($tenantId);
            if ($sessionTenant instanceof Tenant && $sessionTenant->isActive()) {
                return $sessionTenant;
            }
        }

        $host = strtolower(trim($request->getHost()));

        // 2. Direct domain match
        /** @var TenantDomain|null $domain */
        $domain = TenantDomain::query()
            ->where('domain', $host)
            ->where('is_verified', true)
            ->with('tenant')
            ->first();

        if ($domain?->tenant instanceof Tenant) {
            return $domain->tenant;
        }

        // 3. Localhost fallback
        if (in_array($host, ['localhost', '127.0.0.1'], true)) {
            return Tenant::query()
                ->where('slug', config('multitenancy.local_tenant_slug'))
                ->first();
        }

        // 4. Default portal domain fallback (e.g. bsdental.bsolutions.dev)
        if ($host === 'bsdental.bsolutions.dev') {
            return Tenant::query()->where('slug', 'demo')->first();
        }

        return null;
    }

    /**
     * Find tenant for the given request by normalized domain host (Spatie contract).
     */
    public function findForRequest(Request $request): ?IsTenant
    {
        return $this->findTenant($request);
    }
}
