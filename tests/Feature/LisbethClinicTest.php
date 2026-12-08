<?php

use App\Core\Auth\Models\User;
use App\Platform\Plans\Models\Plan;
use App\Platform\Provisioning\TenantProvisioningPipeline;
use App\Platform\Tenancy\Models\Tenant;
use App\Platform\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $plan = Plan::create([
        'name' => 'Plan Enterprise',
        'modules' => ['patients', 'agenda', 'clinical', 'odontogram', 'quotes', 'inventory', 'lab', 'billing', 'cash', 'finance'],
        'is_active' => true,
    ]);

    $pipeline = app(TenantProvisioningPipeline::class);

    // 1. Demo tenant
    $pipeline->run([
        'name' => 'BSolutions Dental Demo',
        'slug' => 'demo',
        'domain' => 'bsdental.bsolutions.dev',
        'plan_id' => $plan->id,
        'owner_name' => 'Dra. Patricia Benítez',
        'owner_email' => 'owner@bsdental.com',
        'owner_password' => 'Password123!',
    ]);

    // 2. Lisbeth tenant
    $pipeline->run([
        'name' => 'Clínica Dental Dra. Lisbeth Almánzar',
        'slug' => 'dralisbeth',
        'domain' => 'dralisbeth.bsdental.bsolutions.dev',
        'plan_id' => $plan->id,
        'owner_name' => 'Dra. Lisbeth Almánzar',
        'owner_email' => 'lisbethalmanzar@bsdental.com',
        'owner_password' => '123456',
    ]);
});

it('logs in to Lisbeth clinic and switches tenant with 0 patients', function () {
    $tenant = Tenant::where('slug', 'dralisbeth')->firstOrFail();

    $response = $this->post('https://bsdental.bsolutions.dev/login', [
        'email' => 'lisbethalmanzar@bsdental.com',
        'password' => '123456',
    ]);

    $response->assertRedirect();
    $this->assertAuthenticated('web');

    // Check that active_tenant_id in session is dralisbeth
    expect(session('active_tenant_id'))->toBe($tenant->id);

    // Now visit /patients as Lisbeth with cookie
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $context = app(TenantContext::class);
    $context->makeCurrent($tenant);
    $user = $context->execute($tenant, fn () => User::where('email', 'lisbethalmanzar@bsdental.com')->firstOrFail());
    $this->actingAs($user, 'web');

    $patientsResponse = $this->get('https://dralisbeth.bsdental.bsolutions.dev/patients');
    if ($patientsResponse->status() !== 200) {
        dump($patientsResponse->content());
    }
    $patientsResponse->assertOk();
    $patientsResponse->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Clinic/Patients/Index')
        ->has('patients.data', 0)
    );
});
