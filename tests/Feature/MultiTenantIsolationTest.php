<?php

use App\Core\Auth\Models\User;
use App\Core\Models\Patient;
use App\Platform\Plans\Models\Plan;
use App\Platform\Provisioning\TenantProvisioningPipeline;
use App\Platform\Tenancy\Models\Tenant;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $plan = Plan::create([
        'name' => 'Plan Enterprise',
        'modules' => ['patients', 'agenda', 'clinical', 'odontogram', 'quotes', 'inventory', 'lab', 'billing', 'cash', 'finance'],
        'is_active' => true,
    ]);

    $pipeline = app(TenantProvisioningPipeline::class);

    $pipeline->run([
        'name' => 'Clínica A',
        'slug' => 'clinicaa',
        'domain' => 'clinica-a.bsdental.bsolutions.dev',
        'plan_id' => $plan->id,
        'owner_name' => 'Dr. A',
        'owner_email' => 'owner-a@bsdental.com',
        'owner_password' => 'Password123!',
    ]);

    $pipeline->run([
        'name' => 'Clínica B',
        'slug' => 'clinicab',
        'domain' => 'clinica-b.bsdental.bsolutions.dev',
        'plan_id' => $plan->id,
        'owner_name' => 'Dr. B',
        'owner_email' => 'owner-b@bsdental.com',
        'owner_password' => 'Password123!',
    ]);
});

test('isolates permission cache keys per tenant', function () {
    $tenantA = Tenant::where('slug', 'clinicaa')->firstOrFail();
    $tenantB = Tenant::where('slug', 'clinicab')->firstOrFail();

    $tenantA->makeCurrent();
    $keyA = app(PermissionRegistrar::class)->cacheKey;

    $tenantB->makeCurrent();
    $keyB = app(PermissionRegistrar::class)->cacheKey;

    expect($keyA)->toContain($tenantA->id)
        ->and($keyB)->toContain($tenantB->id)
        ->and($keyA)->not->toBe($keyB);
});

test('rejects session bound to Clinic A when accessing Clinic B', function () {
    $tenantA = Tenant::where('slug', 'clinicaa')->firstOrFail();
    $tenantB = Tenant::where('slug', 'clinicab')->firstOrFail();

    $tenantB->makeCurrent();
    $userB = User::where('email', 'owner-b@bsdental.com')->firstOrFail();

    // Simulate a tampered session whose active_tenant_id belongs to Clinic A
    // while hitting Clinic B's dedicated subdomain
    $response = $this->actingAs($userB, 'web')
        ->withSession(['active_tenant_id' => $tenantA->id])
        ->get('https://clinica-b.bsdental.bsolutions.dev/patients');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/login');
});

test('dedicated tenant subdomain ignores stale bsdental_tenant cookie from another clinic', function () {
    $tenantA = Tenant::where('slug', 'clinicaa')->firstOrFail();
    $tenantB = Tenant::where('slug', 'clinicab')->firstOrFail();

    $tenantA->makeCurrent();
    Patient::create([
        'record_number' => 'HC-A001',
        'first_name' => 'Paciente',
        'last_name' => 'SoloClinicaA',
        'status' => 'active',
    ]);

    $tenantB->makeCurrent();
    $userB = User::where('email', 'owner-b@bsdental.com')->firstOrFail();
    Patient::create([
        'record_number' => 'HC-B001',
        'first_name' => 'Paciente',
        'last_name' => 'SoloClinicaB',
        'status' => 'active',
    ]);

    // Hit Clinic B's subdomain while carrying a stale bsdental_tenant cookie pointing to Clinic A
    $response = $this->actingAs($userB, 'web')
        ->withSession(['active_tenant_id' => $tenantB->id])
        ->withCookie('bsdental_tenant', $tenantA->slug)
        ->get('https://clinica-b.bsdental.bsolutions.dev/patients');

    $response->assertOk();
    $response->assertSee('SoloClinicaB');
    $response->assertDontSee('SoloClinicaA');
});
