<?php

namespace App\Core\Controllers;

use App\Core\Models\InsuranceProcedureCoverage;
use App\Core\Models\InsuranceProvider;
use App\Core\Models\ProcedureCategory;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InsuranceCoverageController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Clinic/Insurance/Index', [
            'providers' => InsuranceProvider::with('coverages')->orderBy('name')->get(),
            'categories' => ProcedureCategory::with(['procedures' => fn ($query) => $query->where('is_active', true)->with('coverages')->orderBy('name')])->get(),
        ]);
    }

    public function storeProvider(Request $request): RedirectResponse
    {
        InsuranceProvider::create($request->validate(['name' => ['required', 'string', 'max:255', 'unique:tenant.insurance_providers,name'], 'code' => ['nullable', 'string', 'max:50']]) + ['is_active' => true]);

        return back()->with('success', 'ARS contratada registrada.');
    }

    public function storeCoverage(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'insurance_provider_id' => ['required', 'uuid', 'exists:tenant.insurance_providers,id'],
            'procedure_id' => ['required', 'uuid', 'exists:tenant.procedures,id'],
            'coverage_percentage' => ['required', 'numeric', 'between:0,100'],
            'coverage_limit' => ['nullable', 'numeric', 'min:0'],
        ]);
        InsuranceProcedureCoverage::updateOrCreate(['insurance_provider_id' => $data['insurance_provider_id'], 'procedure_id' => $data['procedure_id']], $data);

        return back()->with('success', 'Cobertura actualizada.');
    }
}
