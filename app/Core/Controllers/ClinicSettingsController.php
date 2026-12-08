<?php

namespace App\Core\Controllers;

use App\Core\Support\ClinicLogo;
use App\Core\Support\ClinicTheme;
use App\Http\Controllers\Controller;
use App\Platform\Security\AuditLogger;
use App\Platform\Tenancy\Models\ClinicProfile;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClinicSettingsController extends Controller
{
    public function __construct(
        protected TenantContext $tenantContext,
        protected AuditLogger $auditLogger
    ) {}

    /**
     * Show clinic settings form.
     */
    public function edit(ClinicLogo $clinicLogo): Response
    {
        $tenant = $this->tenantContext->requireCurrent();

        return Inertia::render('Clinic/Settings/Edit', [
            'logoUrl' => $clinicLogo->dataUrl(),
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
                'settings' => $tenant->settings ?? [
                    'currency' => 'USD',
                    'timezone' => 'America/Caracas',
                    'phone' => '',
                    'address' => '',
                ],
            ],
        ]);
    }

    public function updateLogo(Request $request, ClinicLogo $clinicLogo): RedirectResponse
    {
        $validated = $request->validate([
            'logo' => ['required', 'file', 'image', 'mimetypes:image/png,image/jpeg,image/webp', 'max:512', 'dimensions:max_width=1600,max_height=1600'],
        ], [
            'logo.max' => 'El logo debe pesar como máximo 512 KB.',
            'logo.dimensions' => 'El logo debe medir como máximo 1600 × 1600 píxeles.',
            'logo.image' => 'Selecciona una imagen PNG, JPG o WebP.',
            'logo.mimetypes' => 'Selecciona una imagen PNG, JPG o WebP.',
        ]);

        if (! $clinicLogo->save($validated['logo']->getContent())) {
            throw ValidationException::withMessages(['logo' => 'No se pudo guardar el logo de la clínica.']);
        }

        $this->auditLogger->logTenant('clinic_settings.logo_updated', 'Tenant', $this->tenantContext->requireCurrent()->id);

        return back()->with('success', 'Logo de la clínica guardado.');
    }

    /**
     * Update clinic settings.
     */
    public function update(Request $request): RedirectResponse
    {
        $tenant = $this->tenantContext->requireCurrent();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'string', 'max:10'],
            'timezone' => ['required', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'theme' => ['sometimes', 'required', Rule::in(ClinicTheme::OPTIONS)],
        ]);

        $settings = array_merge($tenant->settings ?? [], [
            'currency' => $validated['currency'],
            'timezone' => $validated['timezone'],
            'phone' => $validated['phone'] ?? '',
            'address' => $validated['address'] ?? '',
            'theme' => $validated['theme'] ?? ClinicTheme::normalize($tenant->settings['theme'] ?? null),
        ]);

        $tenant->name = $validated['name'];
        $tenant->settings = $settings;
        $tenant->save();

        ClinicProfile::query()->update([
            'currency' => $validated['currency'],
            'timezone' => $validated['timezone'],
        ]);

        Cache::forget("inertia:clinic:{$tenant->id}");

        $this->auditLogger->logTenant('clinic_settings.updated', 'Tenant', $tenant->id, [
            'theme' => $settings['theme'],
            'name' => $tenant->name,
            'currency' => $validated['currency'],
            'timezone' => $validated['timezone'],
        ]);

        return redirect()->back()->with('success', 'Configuración de la clínica actualizada exitosamente.');
    }
}
