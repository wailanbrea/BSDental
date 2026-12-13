<?php

use App\Core\Auth\Models\User;
use App\Core\Models\Patient;
use App\Core\Models\PatientFile;
use App\Platform\Plans\Models\Plan;
use App\Platform\Provisioning\TenantProvisioningPipeline;
use App\Platform\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('patient intake saves all clinical fields and optimizes multi-photo uploads with thumbnails', function () {
    $plan = Plan::create([
        'name' => 'Plan Enterprise',
        'modules' => ['patients', 'agenda', 'clinical', 'odontogram', 'quotes', 'inventory', 'lab', 'billing', 'cash', 'finance'],
        'is_active' => true,
    ]);

    app(TenantProvisioningPipeline::class)->run([
        'name' => 'Clínica Dental Dra. Lisbeth Almánzar',
        'slug' => 'dralisbeth',
        'domain' => 'bsdental.bsolutions.dev',
        'plan_id' => $plan->id,
        'owner_name' => 'Dra. Lisbeth Almánzar',
        'owner_email' => 'lisbethalmanzar@bsdental.com',
        'owner_password' => '123456',
    ]);

    $tenant = Tenant::where('slug', 'dralisbeth')->firstOrFail();
    $tenant->makeCurrent();

    $user = User::where('email', 'lisbethalmanzar@bsdental.com')->firstOrFail();

    $response = $this->actingAs($user, 'web')
        ->withCookie('bsdental_tenant', $tenant->id)
        ->post('https://bsdental.bsolutions.dev/patients', [
            'first_name' => 'Luis',
            'last_name' => 'Romero',
            'identification_type' => 'CEDULA',
            'identification_number' => '001-1729558-2',
            'birth_date' => '1993-02-28',
            'birth_place' => 'Santo Domingo',
            'gender' => 'male',
            'marital_status' => 'Soltero/a',
            'nationality' => 'Dominicana',
            'occupation' => 'Independiente',
            'education_level' => 'Universitario',
            'ethnicity' => 'Hispano',
            'phone' => '809-409-2166',
            'address' => 'Calle 27 #6',
            'neighborhood' => 'José V. J. de F.',
            'city' => 'Santo Domingo Este',
            'emergency_contact_name' => 'Miguel',
            'emergency_contact_phone' => '829-655-8499',
            'chief_complaint' => 'Limpieza y chequeo general',
        ]);

    $response->assertRedirect();

    $tenant->makeCurrent();
    $patient = Patient::where('identification_number', '001-1729558-2')->firstOrFail();
    expect($patient->birth_place)->toBe('Santo Domingo')
        ->and($patient->marital_status)->toBe('Soltero/a')
        ->and($patient->nationality)->toBe('Dominicana')
        ->and($patient->occupation)->toBe('Independiente')
        ->and($patient->education_level)->toBe('Universitario')
        ->and($patient->ethnicity)->toBe('Hispano')
        ->and($patient->neighborhood)->toBe('José V. J. de F.')
        ->and($patient->chief_complaint)->toBe('Limpieza y chequeo general');

    Storage::fake('r2');
    config(['filesystems.patient_files' => 'r2']);
    $photo1 = UploadedFile::fake()->image('intraoral-1.jpg', 2400, 1800);
    $photo2 = UploadedFile::fake()->image('intraoral-2.png', 1200, 900);

    $uploadResponse = $this->actingAs($user, 'web')
        ->withCookie('bsdental_tenant', $tenant->id)
        ->post("https://bsdental.bsolutions.dev/patients/{$patient->id}/files", [
            'category' => 'photo',
            'notes' => 'Fotos intraorales iniciales',
            'files' => [$photo1, $photo2],
        ]);

    $uploadResponse->assertRedirect();

    $tenant->makeCurrent();
    $files = PatientFile::where('patient_id', $patient->id)->get();
    expect($files)->toHaveCount(2);

    $first = $files->first();
    Storage::disk('r2')->assertExists([$first->stored_path, $first->metadata['thumbnail_path']]);
    Storage::disk('local')->assertMissing($first->stored_path);
    config(['filesystems.patient_files' => 'local']);
    expect($first->mime_type)->toBe('image/webp')
        ->and($first->metadata['optimized'])->toBeTrue()
        ->and($first->metadata['width'])->toBeLessThanOrEqual(1920)
        ->and($first->metadata['thumbnail_path'])->not->toBeEmpty();

    $thumbResp = $this->actingAs($user, 'web')
        ->withCookie('bsdental_tenant', $tenant->id)
        ->get("https://bsdental.bsolutions.dev/patient-files/{$first->id}/thumbnail");
    $thumbResp->assertOk();
    expect($thumbResp->headers->get('Cache-Control'))->toContain('max-age=86400');

    // Edit metadata and replace image file
    $oldStoredPath = $first->stored_path;
    $replacementPhoto = UploadedFile::fake()->image('intraoral-replaced.jpg', 1600, 1200);
    $this->actingAs($user, 'web')
        ->withCookie('bsdental_tenant', $tenant->id)
        ->post("https://bsdental.bsolutions.dev/patient-files/{$first->id}", [
            'category' => 'radiography',
            'tooth_number' => 12,
            'notes' => 'Foto corregida pieza 12',
            'file' => $replacementPhoto,
        ])
        ->assertRedirect();

    $tenant->makeCurrent();
    $first->refresh();
    expect($first->category)->toBe('radiography')
        ->and($first->tooth_number)->toBe(12)
        ->and($first->notes)->toBe('Foto corregida pieza 12')
        ->and($first->stored_path)->not->toBe($oldStoredPath)
        ->and(Storage::disk('r2')->exists($oldStoredPath))->toBeFalse();
    Storage::disk('local')->assertExists($first->stored_path);

    foreach ($files as $f) {
        $tenant->makeCurrent();
        $f->refresh();
        $this->actingAs($user, 'web')
            ->withCookie('bsdental_tenant', $tenant->id)
            ->delete("https://bsdental.bsolutions.dev/patient-files/{$f->id}")
            ->assertRedirect();
        expect(Storage::disk('local')->exists($f->stored_path))->toBeFalse();
        Storage::disk('r2')->assertMissing($f->stored_path);
    }
});
