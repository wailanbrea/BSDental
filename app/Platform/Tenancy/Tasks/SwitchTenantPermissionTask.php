<?php

namespace App\Platform\Tenancy\Tasks;

use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\Tasks\SwitchTenantTask;
use Spatie\Permission\PermissionRegistrar;

class SwitchTenantPermissionTask implements SwitchTenantTask
{
    public function makeCurrent(IsTenant $tenant): void
    {
        $registrar = app(PermissionRegistrar::class);
        $baseKey = (string) config('permission.cache.key', 'spatie.permission.cache');
        $registrar->cacheKey = "{$baseKey}.tenant.{$tenant->getKey()}";
        $registrar->clearPermissionsCollection();
    }

    public function forgetCurrent(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->cacheKey = (string) config('permission.cache.key', 'spatie.permission.cache');
        $registrar->clearPermissionsCollection();
    }
}
