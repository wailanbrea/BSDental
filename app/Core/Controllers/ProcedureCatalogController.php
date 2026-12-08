<?php

namespace App\Core\Controllers;

use App\Core\Models\InsuranceProcedureCoverage;
use App\Core\Models\Procedure;
use App\Core\Models\ProcedureCategory;
use App\Http\Controllers\Controller;
use App\Platform\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProcedureCatalogController extends Controller
{
    public function __construct(
        protected AuditLogger $auditLogger
    ) {}

    /**
     * Display procedure catalog.
     */
    public function index(): Response
    {
        $categories = ProcedureCategory::with('procedures')->get();

        return Inertia::render('Clinic/Procedures/Index', [
            'categories' => $categories,
        ]);
    }

    /**
     * Store a new procedure in the catalog.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->rules());

        $procedure = DB::connection('tenant')->transaction(function () use ($validated): Procedure {
            $procedure = Procedure::create($this->procedureData($validated) + ['is_active' => true]);
            $this->syncCoverages($procedure, $validated['coverages'] ?? []);

            return $procedure;
        });

        $this->auditLogger->logTenant('procedure.created', 'Procedure', $procedure->id, ['name' => $procedure->name, 'price' => $procedure->price]);

        return back()->with('success', 'Procedimiento y coberturas registrados.');
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $procedure = Procedure::findOrFail($id);
        $validated = $request->validate($this->rules());
        DB::connection('tenant')->transaction(function () use ($procedure, $validated): void {
            $procedure->update($this->procedureData($validated));
            $this->syncCoverages($procedure, $validated['coverages'] ?? []);
        });
        $this->auditLogger->logTenant('procedure.updated', 'Procedure', $procedure->id, ['name' => $procedure->name, 'price' => $procedure->price]);

        return back()->with('success', 'Procedimiento actualizado.');
    }

    public function destroy(string $id): RedirectResponse
    {
        $procedure = Procedure::findOrFail($id);
        $procedure->delete();
        $this->auditLogger->logTenant('procedure.deleted', 'Procedure', $procedure->id, ['name' => $procedure->name]);

        return back()->with('success', 'Procedimiento eliminado del catálogo.');
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'category_id' => ['required', 'uuid', 'exists:tenant.procedure_categories,id'],
            'code' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'estimated_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'requires_lab' => ['boolean'],
            'coverages' => ['nullable', 'array'],
            'coverages.*.insurance_provider_id' => ['required', 'uuid', 'exists:tenant.insurance_providers,id'],
            'coverages.*.coverage_percentage' => ['required', 'numeric', 'between:0,100'],
            'coverages.*.coverage_limit' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /** @param array<string, mixed> $validated */
    private function procedureData(array $validated): array
    {
        return [
            'category_id' => $validated['category_id'],
            'code' => $validated['code'] ?? null,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'price' => $validated['price'],
            'estimated_minutes' => $validated['estimated_minutes'],
            'tax_rate' => $validated['tax_rate'] ?? 0.00,
            'requires_lab' => $validated['requires_lab'] ?? false,
        ];
    }

    /** @param list<array<string, mixed>> $coverages */
    private function syncCoverages(Procedure $procedure, array $coverages): void
    {
        $procedure->coverages()->delete();
        foreach ($coverages as $coverage) {
            if ((float) $coverage['coverage_percentage'] <= 0) {
                continue;
            }
            InsuranceProcedureCoverage::create($coverage + ['procedure_id' => $procedure->id]);
        }
    }
}
