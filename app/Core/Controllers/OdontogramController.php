<?php

namespace App\Core\Controllers;

use App\Core\Models\ClinicalPlanItem;
use App\Core\Models\Odontogram;
use App\Core\Models\OdontogramEntry;
use App\Core\Models\Patient;
use App\Core\Models\PeriodontalExam;
use App\Core\Models\PeriodontalMeasurement;
use App\Core\Models\Procedure;
use App\Core\Models\Professional;
use App\Core\Models\QuoteItem;
use App\Core\Services\OdontogramService;
use App\Core\Support\ClinicLogo;
use App\Http\Controllers\Controller;
use App\Platform\Security\AuditLogger;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class OdontogramController extends Controller
{
    public function __construct(
        protected OdontogramService $odontogramService,
        protected AuditLogger $auditLogger
    ) {}

    /**
     * Display the odontogram for a patient.
     */
    public function show(string $patientId): Response
    {
        $patient = Patient::with('medicalHistory')->findOrFail($patientId);
        $odontogram = $this->odontogramService->getOrCreateForPatient($patientId);
        $matrix = $this->odontogramService->getToothMatrix($odontogram);

        $entries = OdontogramEntry::with(['recordedBy', 'encounter'])
            ->where('odontogram_id', $odontogram->id)
            ->orderBy('recorded_at', 'desc')
            ->get();

        $periodontalExam = PeriodontalExam::with('measurements')
            ->where('odontogram_id', $odontogram->id)
            ->latest('recorded_at')
            ->first();

        $dentalFiles = $patient->files()
            ->whereIn('category', ['radiography', 'photo'])
            ->latest()
            ->get();

        $canIndicateTreatment = Auth::guard('web')->user()?->can('clinical.write') ?? false;

        return Inertia::render('Clinic/Odontogram/Show', [
            'patient' => $patient,
            'odontogram' => $odontogram,
            'matrix' => $matrix,
            'entries' => $entries,
            'periodontalExam' => $periodontalExam,
            'dentalFiles' => $dentalFiles,
            'plannedTreatments' => $this->toothTreatments($patient),
            'indicationOptions' => $canIndicateTreatment ? [
                'encounters' => $patient->clinicalEncounters()
                    ->with('professional:id,first_name,last_name')
                    ->latest('encounter_date')
                    ->get(['id', 'encounter_date', 'professional_id']),
                'procedures' => Procedure::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
                'professionals' => Professional::where('is_active', true)->orderBy('first_name')->orderBy('last_name')
                    ->get(['id', 'first_name', 'last_name']),
                'preferred_professional_id' => Professional::where('is_active', true)->where('user_id', Auth::guard('web')->id())->value('id'),
            ] : null,
        ]);
    }

    public function report(Request $request, string $patientId, TenantContext $context, ClinicLogo $clinicLogo): HttpResponse
    {
        $patient = Patient::findOrFail($patientId);
        $odontogram = Odontogram::where('patient_id', $patient->id)->first();
        $encounter = $patient->clinicalEncounters()->with('professional:id,first_name,last_name')->latest('encounter_date')->first();
        $user = Auth::guard('web')->user();
        $issuer = $user ? Professional::where('user_id', $user->id)->first() : null;
        $clinic = $context->requireCurrent();

        $this->auditLogger->logTenant('odontogram.report_viewed', 'Patient', $patient->id);

        $response = Inertia::render('Clinic/Odontogram/Report', [
            'patient' => ['id' => $patient->id, 'name' => $patient->full_name, 'record_number' => $patient->record_number],
            'clinicName' => $clinic->name,
            'clinicAddress' => $clinic->settings['address'] ?? null,
            'clinicPhone' => $clinic->settings['phone'] ?? null,
            'clinicLogoUrl' => $clinicLogo->dataUrl(),
            'professionalName' => $encounter?->professional?->full_name,
            'issuedBy' => $issuer?->full_name ?? $user?->name,
            'generatedAt' => now()->toIso8601String(),
            'dentitionType' => $odontogram?->type ?? 'adult',
            'matrix' => $odontogram ? $this->odontogramService->getToothMatrix($odontogram) : [],
            'treatments' => $this->toothTreatments($patient)->map(fn (array $item): array => [
                'id' => $item['id'],
                'tooth_number' => $item['tooth_number'],
                'surface' => $item['surface'],
                'name' => $item['procedure']->name,
                'lifecycle_state' => $item['lifecycle_state'],
                'date' => $item['date'],
            ]),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /** @return Collection<int, array<string, mixed>> */
    private function toothTreatments(Patient $patient): Collection
    {
        $plannedTreatments = QuoteItem::with(['procedure:id,name,code', 'quote:id,quote_number,status', 'treatmentPlanItem:id,quote_item_id,treatment_plan_id,status,completed_at'])
            ->whereNotNull('tooth_number')
            ->whereHas('quote', fn ($query) => $query
                ->where('patient_id', $patient->id)
                ->whereNotIn('status', ['rejected', 'expired']))
            ->latest()
            ->get()
            ->map(fn (QuoteItem $item) => [
                'id' => $item->id,
                'clinical_plan_item_id' => $item->clinical_plan_item_id,
                'tooth_number' => $item->tooth_number,
                'surface' => $item->surface,
                'procedure' => $item->procedure,
                'quote' => $item->quote,
                'treatment_plan_id' => $item->treatmentPlanItem?->treatment_plan_id,
                'treatment_status' => $item->treatmentPlanItem?->status,
                'date' => ($item->treatmentPlanItem?->completed_at ?? $item->created_at)?->toIso8601String(),
                'lifecycle_state' => $item->treatmentPlanItem?->status === 'completed'
                    ? 'completed'
                    : ($item->is_approved && in_array($item->quote->status, ['approved', 'partially_approved', 'converted'], true) ? 'approved' : 'planned'),
            ]);

        $clinicalIndications = ClinicalPlanItem::with('procedure:id,name,code')
            ->whereNotNull('tooth_number')
            ->whereHas('clinicalPlan', fn ($query) => $query->where('patient_id', $patient->id))
            ->whereNotIn('id', $plannedTreatments->pluck('clinical_plan_item_id')->filter()->values())
            ->latest()
            ->get()
            ->map(fn (ClinicalPlanItem $item) => [
                'id' => $item->id,
                'tooth_number' => $item->tooth_number,
                'surface' => $item->surface,
                'procedure' => $item->procedure,
                'clinical_plan_id' => $item->clinical_plan_id,
                'date' => $item->created_at?->toIso8601String(),
                'lifecycle_state' => 'planned',
            ]);

        return $plannedTreatments->concat($clinicalIndications)->values();
    }

    /**
     * Store a new tooth condition in the odontogram.
     */
    public function storeEntry(Request $request, string $patientId): RedirectResponse
    {
        $patient = Patient::findOrFail($patientId);
        $odontogram = $this->odontogramService->getOrCreateForPatient($patientId);

        $validated = $request->validate([
            'tooth_number' => ['nullable', 'required_without_all:tooth_numbers,tooth_selections', 'integer', Rule::in($this->validFdiToothNumbers())],
            'tooth_numbers' => ['nullable', 'required_without_all:tooth_number,tooth_selections', 'array', 'min:1', 'max:32'],
            'tooth_numbers.*' => ['required', 'integer', 'distinct', Rule::in($this->validFdiToothNumbers())],
            'tooth_selections' => ['nullable', 'array', 'min:1', 'max:32'],
            'tooth_selections.*.tooth_number' => ['required', 'integer', 'distinct', Rule::in($this->validFdiToothNumbers())],
            'tooth_selections.*.surfaces' => ['bail', 'required', 'array', 'min:1', 'max:5', function (string $attribute, array $value, \Closure $fail): void {
                $codes = array_filter($value, 'is_string');
                if (count(array_unique($codes)) !== count($codes)) {
                    $fail('Una superficie no se puede repetir dentro de la misma pieza.');
                }
            }],
            'tooth_selections.*.surfaces.*' => ['required', 'string', 'in:all,vestibular,lingual_palatal,mesial,distal,occlusal_incisal'],
            'surface' => ['nullable', 'string', 'required_without_all:surfaces,tooth_selections', 'in:all,vestibular,lingual_palatal,mesial,distal,occlusal_incisal'],
            'surfaces' => ['nullable', 'array', 'required_without_all:surface,tooth_selections', 'min:1'],
            'surfaces.*' => ['string', 'distinct', 'in:all,vestibular,lingual_palatal,mesial,distal,occlusal_incisal'],
            'condition' => ['required', 'string', 'in:caries,restored_composite,restored_amalgam,crown,endodontic,missing,implant,prosthesis,sealant,fracture,healthy'],
            'entry_type' => ['nullable', 'string', 'in:finding,diagnosis,procedure,device,anatomical_state'],
            'code_system' => ['nullable', 'string', 'max:80'],
            'clinical_code' => ['nullable', 'string', 'max:80'],
            'clinical_display' => ['nullable', 'string', 'max:255'],
            'clinical_status' => ['nullable', 'string', 'in:active,inactive,resolved,recurrence'],
            'verification_status' => ['nullable', 'string', 'in:provisional,differential,confirmed,refuted,entered_in_error'],
            'lifecycle_state' => ['required', 'string', 'in:initial_diagnosis,planned,approved,completed'],
            'notes' => ['nullable', 'string', 'max:500'],
            'encounter_id' => ['nullable', 'uuid', 'exists:tenant.clinical_encounters,id'],
            'procedure_id' => ['nullable', 'uuid', 'exists:tenant.procedures,id'],
            'supersedes_entry_id' => ['nullable', 'uuid', 'exists:tenant.odontogram_entries,id'],
            'amendment_reason' => ['nullable', 'required_with:supersedes_entry_id', 'string', 'min:5', 'max:500'],
        ]);

        $toothSelections = $validated['tooth_selections'] ?? array_map(
            fn (int $toothNumber): array => [
                'tooth_number' => $toothNumber,
                'surfaces' => $validated['surfaces'] ?? [$validated['surface']],
            ],
            $validated['tooth_numbers'] ?? [$validated['tooth_number']]
        );
        $toothNumbers = array_column($toothSelections, 'tooth_number');

        if (count($toothNumbers) > 1 && ! empty($validated['supersedes_entry_id'])) {
            return back()->withErrors(['supersedes_entry_id' => 'Las correcciones solo pueden aplicarse a una pieza a la vez.']);
        }

        if (! empty($validated['supersedes_entry_id'])) {
            $superseded = OdontogramEntry::where('odontogram_id', $odontogram->id)
                ->where('tooth_number', $toothNumbers[0])
                ->findOrFail($validated['supersedes_entry_id']);

            if ($superseded->corrections()->exists()) {
                return back()->withErrors(['supersedes_entry_id' => 'Este registro ya tiene una corrección posterior.']);
            }
        }

        $userId = Auth::guard('web')->id();

        DB::connection('tenant')->transaction(function () use ($odontogram, $validated, $toothSelections, $userId, $patient): void {
            foreach ($toothSelections as $selection) {
                $toothNumber = $selection['tooth_number'];
                $entry = $this->odontogramService->recordClinicalEntry(
                    $odontogram,
                    [...$validated, 'tooth_number' => $toothNumber, 'surfaces' => $selection['surfaces']],
                    $userId ? (string) $userId : null
                );

                $this->auditLogger->logTenant('odontogram.entry_created', 'OdontogramEntry', $entry->id, [
                    'patient_id' => $patient->id,
                    'tooth_number' => $entry->tooth_number,
                    'condition' => $entry->condition,
                    'surface' => $entry->surface,
                    'surfaces' => $entry->surfaces,
                    'entry_type' => $entry->entry_type,
                    'lifecycle_state' => $entry->lifecycle_state,
                ]);
            }
        });

        $message = count($toothNumbers) === 1
            ? "Pieza {$toothNumbers[0]} actualizada ({$validated['condition']})."
            : count($toothNumbers)." piezas actualizadas ({$validated['condition']}).";

        return redirect()->back()->with('success', $message);
    }

    public function storePeriodontalMeasurements(Request $request, string $patientId): RedirectResponse
    {
        Patient::findOrFail($patientId);
        $odontogram = $this->odontogramService->getOrCreateForPatient($patientId);
        $validated = $request->validate([
            'tooth_number' => ['required', 'integer', Rule::in($this->validFdiToothNumbers())],
            'measurements' => ['required', 'array', 'min:1', 'max:6'],
            'measurements.*.site' => ['required', 'distinct', 'in:mb,b,db,ml,l,dl'],
            'measurements.*.probing_depth' => ['nullable', 'integer', 'between:0,15'],
            'measurements.*.recession' => ['nullable', 'integer', 'between:-10,15'],
            'measurements.*.bleeding' => ['boolean'],
            'measurements.*.plaque' => ['boolean'],
            'measurements.*.suppuration' => ['boolean'],
            'measurements.*.mobility' => ['nullable', 'integer', 'between:0,3'],
            'measurements.*.furcation' => ['nullable', 'integer', 'between:0,3'],
            'measurements.*.is_implant' => ['boolean'],
        ]);

        $userId = Auth::guard('web')->id();
        $exam = PeriodontalExam::firstOrCreate(
            ['odontogram_id' => $odontogram->id, 'status' => 'draft'],
            ['recorded_by_user_id' => $userId, 'recorded_at' => now()]
        );

        foreach ($validated['measurements'] as $measurement) {
            PeriodontalMeasurement::updateOrCreate(
                ['periodontal_exam_id' => $exam->id, 'tooth_number' => $validated['tooth_number'], 'site' => $measurement['site']],
                $measurement
            );
        }

        $exam->update(['recorded_by_user_id' => $userId, 'recorded_at' => now()]);
        $this->auditLogger->logTenant('odontogram.periodontal_measurements_saved', 'PeriodontalExam', $exam->id, [
            'patient_id' => $patientId,
            'tooth_number' => $validated['tooth_number'],
        ]);

        return back()->with('success', "Sondaje periodontal de la pieza {$validated['tooth_number']} guardado.");
    }

    public function storeCariesRisk(Request $request, string $patientId): RedirectResponse
    {
        Patient::findOrFail($patientId);
        $odontogram = $this->odontogramService->getOrCreateForPatient($patientId);
        $validated = $request->validate([
            'caries_risk_level' => ['required', 'in:low,moderate,high,extreme'],
            'caries_risk_factors' => ['nullable', 'array', 'max:20'],
            'caries_risk_factors.*' => ['string', 'max:100'],
        ]);

        $odontogram->update($validated + ['caries_risk_assessed_at' => now()]);
        $this->auditLogger->logTenant('odontogram.caries_risk_updated', 'Odontogram', $odontogram->id, [
            'patient_id' => $patientId,
            'risk_level' => $validated['caries_risk_level'],
        ]);

        return back()->with('success', 'Riesgo de caries actualizado.');
    }

    /**
     * Valid permanent and primary tooth numbers in FDI notation.
     *
     * @return list<int>
     */
    private function validFdiToothNumbers(): array
    {
        $teeth = [];

        foreach ([1, 2, 3, 4] as $quadrant) {
            foreach (range(1, 8) as $position) {
                $teeth[] = ($quadrant * 10) + $position;
            }
        }

        foreach ([5, 6, 7, 8] as $quadrant) {
            foreach (range(1, 5) as $position) {
                $teeth[] = ($quadrant * 10) + $position;
            }
        }

        return $teeth;
    }
}
