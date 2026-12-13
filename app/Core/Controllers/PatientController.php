<?php

namespace App\Core\Controllers;

use App\Core\Models\Appointment;
use App\Core\Models\Branch;
use App\Core\Models\ClinicalEncounter;
use App\Core\Models\CreditAdjustment;
use App\Core\Models\FollowUpTask;
use App\Core\Models\LabOrder;
use App\Core\Models\Odontogram;
use App\Core\Models\OdontogramEntry;
use App\Core\Models\Patient;
use App\Core\Models\PatientCharge;
use App\Core\Models\PatientConsent;
use App\Core\Models\PatientFile;
use App\Core\Models\PatientMedicalHistory;
use App\Core\Models\Payment;
use App\Core\Models\Quote;
use App\Core\Models\Refund;
use App\Core\Models\TreatmentPlan;
use App\Core\Services\PatientDuplicateDetector;
use App\Core\Services\PatientRecordNumberGenerator;
use App\Http\Controllers\Controller;
use App\Platform\Security\AuditLogger;
use App\Platform\Security\Uploads\SecureUploadService;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientController extends Controller
{
    public function __construct(
        protected PatientRecordNumberGenerator $recordNumberGenerator,
        protected PatientDuplicateDetector $duplicateDetector,
        protected SecureUploadService $uploadService,
        protected AuditLogger $auditLogger,
        protected TenantContext $tenantContext,
    ) {}

    /**
     * Display a listing of patients with server-side search.
     */
    public function index(Request $request): Response
    {
        $search = $request->input('search');
        $status = $request->input('status');
        $branchId = $request->input('branch_id');
        $tag = $request->input('tag');
        $lastVisit = $request->input('last_visit');

        $query = Patient::with(['medicalHistory'])
            ->withMax([
                'appointments as last_visit_at' => fn ($q) => $q->where('status', 'completed'),
            ], 'start_time')
            ->withMin([
                'appointments as next_appointment_at' => fn ($q) => $q
                    ->whereIn('status', ['scheduled', 'confirmed', 'checked_in', 'waiting'])
                    ->where('start_time', '>=', now()),
            ], 'start_time')
            ->withSum('charges as balance_due', 'balance_due')
            ->orderBy('last_name')
            ->orderBy('first_name');

        if (! empty($search)) {
            $term = trim((string) $search);
            $query->where(function ($q) use ($term) {
                $q->where('first_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%")
                    ->orWhere('record_number', 'like', "%{$term}%")
                    ->orWhere('identification_number', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%");
            });
        }

        if (! empty($status)) {
            $query->where('status', $status);
        }

        if (! empty($branchId)) {
            $query->whereHas('appointments', fn ($q) => $q->where('branch_id', $branchId));
        }

        if (! empty($tag)) {
            $query->whereJsonContains('tags', $tag);
        }

        if (in_array($lastVisit, ['30', '90', '365'], true)) {
            $query->whereHas('appointments', fn ($q) => $q
                ->where('status', 'completed')
                ->where('start_time', '>=', now()->subDays((int) $lastVisit)));
        }

        $patients = $query->paginate(20)->withQueryString();

        return Inertia::render('Clinic/Patients/Index', [
            'patients' => $patients,
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'branch_id' => $branchId,
                'tag' => $tag,
                'last_visit' => $lastVisit,
            ],
        ]);
    }

    /**
     * Show the form for creating a new patient.
     */
    public function create(): Response
    {
        return Inertia::render('Clinic/Patients/Create', [
            'suggestedRecordNumber' => $this->recordNumberGenerator->generate(),
        ]);
    }

    /**
     * Search for duplicate candidates.
     */
    public function checkDuplicates(Request $request): JsonResponse
    {
        $candidates = $this->duplicateDetector->findCandidates(
            $request->input('identification_number'),
            $request->input('phone'),
            $request->input('first_name'),
            $request->input('last_name'),
            $request->input('ignore_id')
        );

        return response()->json([
            'candidates' => $candidates->map(fn (Patient $p) => [
                'id' => $p->id,
                'record_number' => $p->record_number,
                'full_name' => $p->full_name,
                'identification_number' => $p->identification_number,
                'phone' => $p->phone,
            ]),
        ]);
    }

    /**
     * Store a newly created patient.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'identification_type' => ['nullable', 'string', 'max:50'],
            'identification_number' => ['nullable', 'string', 'max:50'],
            'birth_date' => ['nullable', 'date'],
            'birth_place' => ['nullable', 'string', 'max:150'],
            'gender' => ['nullable', 'string', 'in:male,female,other'],
            'marital_status' => ['nullable', 'string', 'max:50'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'patient_type' => ['nullable', 'string', 'in:new,returning,vip'],
            'phone' => ['nullable', 'string', 'max:50'],
            'secondary_phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'neighborhood' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:150'],
            'ethnicity' => ['nullable', 'string', 'max:100'],
            'education_level' => ['nullable', 'string', 'max:100'],
            'blood_type' => ['nullable', 'string', 'max:10'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:50'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:50'],
            'is_minor' => ['boolean'],
            'guardian_name' => ['nullable', 'required_if:is_minor,true', 'string', 'max:255'],
            'guardian_identification' => ['nullable', 'string', 'max:50'],
            'guardian_phone' => ['nullable', 'required_if:is_minor,true', 'string', 'max:50'],
            'insurance_company' => ['nullable', 'string', 'max:255'],
            'insurance_policy_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'chief_complaint' => ['nullable', 'string', 'max:1000'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            // Medical history
            'allergies' => ['nullable', 'array'],
            'allergies.*' => ['string', 'max:100'],
            'systemic_conditions' => ['nullable', 'array'],
            'systemic_conditions.*' => ['string', 'max:100'],
            'current_medications' => ['nullable', 'array'],
            'current_medications.*' => ['string', 'max:150'],
            'is_pregnant' => ['boolean'],
            'pregnancy_weeks' => ['nullable', 'required_if:is_pregnant,true', 'integer', 'min:1', 'max:42'],
            'bleeding_disorders' => ['boolean'],
            'has_pacemaker' => ['boolean'],
            'medical_notes' => ['nullable', 'string'],
        ]);

        /** @var Patient $patient */
        $patient = DB::connection('tenant')->transaction(function () use ($validated) {
            $recordNumber = $this->recordNumberGenerator->generate();

            $patient = Patient::create([
                'record_number' => $recordNumber,
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'identification_type' => $validated['identification_type'] ?? null,
                'identification_number' => $validated['identification_number'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
                'birth_place' => $validated['birth_place'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'marital_status' => $validated['marital_status'] ?? null,
                'nationality' => $validated['nationality'] ?? null,
                'patient_type' => $validated['patient_type'] ?? 'new',
                'phone' => $validated['phone'] ?? null,
                'secondary_phone' => $validated['secondary_phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'neighborhood' => $validated['neighborhood'] ?? null,
                'city' => $validated['city'] ?? null,
                'occupation' => $validated['occupation'] ?? null,
                'ethnicity' => $validated['ethnicity'] ?? null,
                'education_level' => $validated['education_level'] ?? null,
                'blood_type' => $validated['blood_type'] ?? null,
                'emergency_contact_name' => $validated['emergency_contact_name'] ?? null,
                'emergency_contact_phone' => $validated['emergency_contact_phone'] ?? null,
                'emergency_contact_relationship' => $validated['emergency_contact_relationship'] ?? null,
                'is_minor' => $validated['is_minor'] ?? false,
                'guardian_name' => $validated['guardian_name'] ?? null,
                'guardian_identification' => $validated['guardian_identification'] ?? null,
                'guardian_phone' => $validated['guardian_phone'] ?? null,
                'insurance_company' => $validated['insurance_company'] ?? null,
                'insurance_policy_number' => $validated['insurance_policy_number'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'chief_complaint' => $validated['chief_complaint'] ?? null,
                'tags' => $validated['tags'] ?? [],
                'status' => 'active',
            ]);

            PatientMedicalHistory::create([
                'patient_id' => $patient->id,
                'allergies' => $validated['allergies'] ?? [],
                'systemic_conditions' => $validated['systemic_conditions'] ?? [],
                'current_medications' => $validated['current_medications'] ?? [],
                'is_pregnant' => $validated['is_pregnant'] ?? false,
                'pregnancy_weeks' => $validated['pregnancy_weeks'] ?? null,
                'bleeding_disorders' => $validated['bleeding_disorders'] ?? false,
                'has_pacemaker' => $validated['has_pacemaker'] ?? false,
                'medical_notes' => $validated['medical_notes'] ?? null,
            ]);

            return $patient;
        });

        $this->auditLogger->logTenant('patient.created', 'Patient', $patient->id, [
            'record_number' => $patient->record_number,
            'name' => $patient->full_name,
        ]);

        return redirect()->route('clinic.patients.show', $patient->id)
            ->with('success', 'Paciente registrado exitosamente.');
    }

    /**
     * Display the 360 patient profile.
     */
    public function show(string $id): Response
    {
        $patient = Patient::with([
            'medicalHistory',
            'profilePhoto',
            'files.uploader',
            'appointments' => fn ($q) => $q->with(['professional', 'appointmentType', 'room'])->latest('start_time'),
            'clinicalEncounters' => fn ($q) => $q
                ->with(['professional', 'evolution', 'diagnoses', 'amendments'])
                ->latest('encounter_date'),
            'odontograms' => fn ($q) => $q->with('entries')->latest(),
            'treatmentPlans' => fn ($q) => $q->with(['items.procedure', 'quote'])->latest(),
            'quotes' => fn ($q) => $q->with(['items.procedure', 'professional'])->latest(),
            'charges' => fn ($q) => $q->latest(),
            'payments' => fn ($q) => $q->with('splits')->latest('paid_at'),
            'consents' => fn ($q) => $q->with('template')->latest('signed_at'),
        ])->findOrFail($id);

        return Inertia::render('Clinic/Patients/Show', [
            'patient' => $patient,
            'summary' => [
                'balance_due' => round((float) $patient->charges->sum('balance_due'), 2),
                'next_appointment' => $patient->appointments
                    ->first(fn ($appointment) => $appointment->start_time->isFuture()
                        && in_array($appointment->status, ['scheduled', 'confirmed', 'checked_in', 'waiting'], true)),
                'active_treatment_plan' => $patient->treatmentPlans
                    ->first(fn ($plan) => in_array($plan->status, ['active', 'in_progress'], true)),
                'latest_encounter' => $patient->clinicalEncounters->first(),
            ],
        ]);
    }

    /**
     * Show the form for editing a patient and their medical history.
     */
    public function edit(string $id): Response
    {
        $patient = Patient::with('medicalHistory')->findOrFail($id);

        return Inertia::render('Clinic/Patients/Create', [
            'suggestedRecordNumber' => $patient->record_number,
            'patient' => $patient,
        ]);
    }

    /**
     * Update the patient data.
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $patient = Patient::findOrFail($id);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'identification_type' => ['nullable', 'string', 'max:50'],
            'identification_number' => ['nullable', 'string', 'max:50'],
            'birth_date' => ['nullable', 'date'],
            'birth_place' => ['nullable', 'string', 'max:150'],
            'gender' => ['nullable', 'string', 'in:male,female,other'],
            'marital_status' => ['nullable', 'string', 'max:50'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'patient_type' => ['nullable', 'string', 'in:new,returning,vip'],
            'phone' => ['nullable', 'string', 'max:50'],
            'secondary_phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'neighborhood' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:150'],
            'ethnicity' => ['nullable', 'string', 'max:100'],
            'education_level' => ['nullable', 'string', 'max:100'],
            'blood_type' => ['nullable', 'string', 'max:10'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:50'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:50'],
            'is_minor' => ['boolean'],
            'guardian_name' => ['nullable', 'required_if:is_minor,true', 'string', 'max:255'],
            'guardian_identification' => ['nullable', 'string', 'max:50'],
            'guardian_phone' => ['nullable', 'required_if:is_minor,true', 'string', 'max:50'],
            'insurance_company' => ['nullable', 'string', 'max:255'],
            'insurance_policy_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'chief_complaint' => ['nullable', 'string', 'max:1000'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            // Medical history
            'allergies' => ['nullable', 'array'],
            'allergies.*' => ['string', 'max:100'],
            'systemic_conditions' => ['nullable', 'array'],
            'systemic_conditions.*' => ['string', 'max:100'],
            'current_medications' => ['nullable', 'array'],
            'current_medications.*' => ['string', 'max:150'],
            'is_pregnant' => ['boolean'],
            'pregnancy_weeks' => ['nullable', 'required_if:is_pregnant,true', 'integer', 'min:1', 'max:42'],
            'bleeding_disorders' => ['boolean'],
            'has_pacemaker' => ['boolean'],
            'medical_notes' => ['nullable', 'string'],
        ]);

        DB::connection('tenant')->transaction(function () use ($patient, $validated) {
            $patient->update([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'identification_type' => $validated['identification_type'] ?? null,
                'identification_number' => $validated['identification_number'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
                'birth_place' => $validated['birth_place'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'marital_status' => $validated['marital_status'] ?? null,
                'nationality' => $validated['nationality'] ?? null,
                'patient_type' => $validated['patient_type'] ?? $patient->patient_type,
                'phone' => $validated['phone'] ?? null,
                'secondary_phone' => $validated['secondary_phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'neighborhood' => $validated['neighborhood'] ?? null,
                'city' => $validated['city'] ?? null,
                'occupation' => $validated['occupation'] ?? null,
                'ethnicity' => $validated['ethnicity'] ?? null,
                'education_level' => $validated['education_level'] ?? null,
                'blood_type' => $validated['blood_type'] ?? null,
                'emergency_contact_name' => $validated['emergency_contact_name'] ?? null,
                'emergency_contact_phone' => $validated['emergency_contact_phone'] ?? null,
                'emergency_contact_relationship' => $validated['emergency_contact_relationship'] ?? null,
                'is_minor' => $validated['is_minor'] ?? false,
                'guardian_name' => $validated['guardian_name'] ?? null,
                'guardian_identification' => $validated['guardian_identification'] ?? null,
                'guardian_phone' => $validated['guardian_phone'] ?? null,
                'insurance_company' => $validated['insurance_company'] ?? null,
                'insurance_policy_number' => $validated['insurance_policy_number'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'chief_complaint' => $validated['chief_complaint'] ?? null,
                'tags' => $validated['tags'] ?? [],
            ]);

            $patient->medicalHistory()->updateOrCreate(
                ['patient_id' => $patient->id],
                [
                    'allergies' => $validated['allergies'] ?? [],
                    'systemic_conditions' => $validated['systemic_conditions'] ?? [],
                    'current_medications' => $validated['current_medications'] ?? [],
                    'is_pregnant' => $validated['is_pregnant'] ?? false,
                    'pregnancy_weeks' => $validated['pregnancy_weeks'] ?? null,
                    'bleeding_disorders' => $validated['bleeding_disorders'] ?? false,
                    'has_pacemaker' => $validated['has_pacemaker'] ?? false,
                    'medical_notes' => $validated['medical_notes'] ?? null,
                ]
            );
        });

        $this->auditLogger->logTenant('patient.updated', 'Patient', $patient->id, [
            'name' => $patient->full_name,
        ]);

        return redirect()->route('clinic.patients.show', $patient->id)
            ->with('success', 'Ficha clínica del paciente actualizada.');
    }

    /**
     * Upload and attach one or multiple clinical files/photos to a patient.
     */
    public function uploadFile(Request $request, string $id): RedirectResponse
    {
        $patient = Patient::findOrFail($id);
        $isProfilePhoto = $request->input('category') === 'profile_photo';

        $validated = $request->validate([
            'file' => $isProfilePhoto
                ? ['nullable', 'required_without:files', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']
                : ['nullable', 'required_without:files', 'file', 'max:20480'],
            'files' => ['nullable', 'required_without:file', 'array', 'min:1', 'max:20'],
            'files.*' => $isProfilePhoto
                ? ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']
                : ['required', 'file', 'max:20480'],
            'category' => ['required', 'string', 'in:radiography,lab_result,document,consent,photo,profile_photo'],
            'notes' => ['nullable', 'string', 'max:500'],
            'tooth_number' => ['nullable', 'integer', Rule::in($this->validFdiToothNumbers())],
            'odontogram_entry_id' => ['nullable', 'uuid', 'exists:tenant.odontogram_entries,id'],
            'encounter_id' => ['nullable', 'uuid', 'exists:tenant.clinical_encounters,id'],
            'taken_at' => ['nullable', 'date'],
        ]);

        if (! empty($validated['odontogram_entry_id'])) {
            OdontogramEntry::whereHas('odontogram', fn ($query) => $query->where('patient_id', $patient->id))
                ->findOrFail($validated['odontogram_entry_id']);
        }

        $uploadedFiles = [];
        if ($request->hasFile('files')) {
            $uploadedFiles = array_values(array_filter((array) $request->file('files')));
        } elseif ($request->hasFile('file')) {
            $uploadedFiles = [$request->file('file')];
        }

        if (empty($uploadedFiles)) {
            return redirect()->back()->withErrors(['file' => 'Archivo no proporcionado']);
        }

        $count = 0;
        foreach ($uploadedFiles as $file) {
            $stored = $this->uploadService->store(
                $file,
                $request->input('category', 'documents'),
                $isProfilePhoto ? 5 * 1024 * 1024 : null,
            );

            $patient->files()->create([
                'category' => $request->input('category'),
                'filename' => $stored['filename'],
                'original_name' => $stored['original_name'],
                'mime_type' => $stored['mime_type'],
                'size_bytes' => $stored['size_bytes'],
                'stored_path' => $stored['stored_path'],
                'notes' => $request->input('notes'),
                'tooth_number' => $validated['tooth_number'] ?? null,
                'odontogram_entry_id' => $validated['odontogram_entry_id'] ?? null,
                'encounter_id' => $validated['encounter_id'] ?? null,
                'taken_at' => $validated['taken_at'] ?? null,
                'metadata' => $stored['metadata'] ?? null,
                'uploaded_by_user_id' => Auth::guard('web')->id(),
            ]);

            $this->auditLogger->logTenant('patient.file_uploaded', 'PatientFile', $patient->id, [
                'original_name' => $stored['original_name'],
                'category' => $request->input('category'),
                'size_bytes' => $stored['size_bytes'],
                'optimized' => $stored['metadata']['optimized'] ?? false,
            ]);
            $count++;
        }

        $message = $isProfilePhoto
            ? 'Foto de perfil actualizada.'
            : ($count > 1 ? "{$count} archivos clínicos optimizados y adjuntados con éxito." : 'Archivo clínico subido y adjuntado con éxito.');

        return redirect()->back()->with('success', $message);
    }

    /** Display a private clinical file inline when the browser supports its MIME type. */
    public function viewFile(string $id): StreamedResponse
    {
        return $this->serveFile($id, 'inline', false);
    }

    /** Display a lightweight thumbnail for an image clinical file (falls back to full file). */
    public function thumbnailFile(string $id): StreamedResponse
    {
        return $this->serveFile($id, 'inline', true);
    }

    /** Download a private clinical file through the authenticated tenant context. */
    public function downloadFile(string $id): StreamedResponse
    {
        return $this->serveFile($id, 'attachment', false);
    }

    /** Update clinical file metadata and/or replace the underlying file. */
    public function updateFile(Request $request, string $id): RedirectResponse
    {
        $patientFile = PatientFile::findOrFail($id);
        $isProfilePhoto = $request->input('category', $patientFile->category) === 'profile_photo';

        $validated = $request->validate([
            'file' => $isProfilePhoto
                ? ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']
                : ['nullable', 'file', 'max:20480'],
            'category' => ['required', 'string', 'in:radiography,lab_result,document,consent,photo,profile_photo'],
            'notes' => ['nullable', 'string', 'max:500'],
            'tooth_number' => ['nullable', 'integer', Rule::in($this->validFdiToothNumbers())],
        ]);

        $updates = [
            'category' => $validated['category'],
            'notes' => $validated['notes'] ?? null,
            'tooth_number' => $validated['tooth_number'] ?? null,
        ];

        if ($request->hasFile('file')) {
            $replacement = $request->file('file');
            $stored = $this->uploadService->store(
                $replacement,
                $validated['category'],
                $isProfilePhoto ? 5 * 1024 * 1024 : null,
            );

            $tenant = $this->tenantContext->requireCurrent();
            $expectedPrefix = "tenants/{$tenant->id}/uploads/";
            $disk = $this->patientDisk($patientFile);
            $oldPath = $patientFile->stored_path;
            $oldThumb = is_array($patientFile->metadata) ? ($patientFile->metadata['thumbnail_path'] ?? null) : null;

            $updates = array_merge($updates, [
                'filename' => $stored['filename'],
                'original_name' => $stored['original_name'],
                'mime_type' => $stored['mime_type'],
                'size_bytes' => $stored['size_bytes'],
                'stored_path' => $stored['stored_path'],
                'metadata' => $stored['metadata'] ?? null,
            ]);
        }

        if ($patientFile->update($updates) && isset($oldPath)) {
            foreach ([$oldPath, $oldThumb] as $path) {
                if (is_string($path) && str_starts_with($path, $expectedPrefix) && $disk->exists($path)) {
                    $disk->delete($path);
                }
            }
        }

        $this->auditLogger->logTenant('patient.file_updated', 'PatientFile', $patientFile->id, [
            'patient_id' => $patientFile->patient_id,
            'category' => $patientFile->category,
            'replaced_file' => $request->hasFile('file'),
        ]);

        return redirect()->back()->with('success', $request->hasFile('file')
            ? 'Foto/archivo reemplazado y actualizado con éxito.'
            : 'Datos del archivo actualizados.');
    }

    /** Delete a clinical file from patient record and tenant storage. */
    public function destroyFile(string $id): RedirectResponse
    {
        $file = PatientFile::findOrFail($id);
        $tenant = $this->tenantContext->requireCurrent();
        $expectedPrefix = "tenants/{$tenant->id}/uploads/";

        $disk = $this->patientDisk($file);
        if (str_starts_with($file->stored_path, $expectedPrefix) && $disk->exists($file->stored_path)) {
            $disk->delete($file->stored_path);
        }

        $thumbPath = is_array($file->metadata) ? ($file->metadata['thumbnail_path'] ?? null) : null;
        if (is_string($thumbPath) && str_starts_with($thumbPath, $expectedPrefix) && $disk->exists($thumbPath)) {
            $disk->delete($thumbPath);
        }

        $file->delete();

        $this->auditLogger->logTenant('patient.file_deleted', 'PatientFile', $file->id, [
            'patient_id' => $file->patient_id,
            'original_name' => $file->original_name,
        ]);

        return redirect()->back()->with('success', 'Archivo eliminado de la ficha.');
    }

    private function patientDisk(PatientFile $file): FilesystemAdapter
    {
        // Switch unmarked uploads independently after verifying their migration.
        $name = $file->metadata['disk'] ?? config('filesystems.legacy_patient_files');
        abort_unless(in_array($name, ['local', 'r2'], true), 404);

        return Storage::disk($name);
    }

    private function serveFile(string $id, string $disposition, bool $preferThumbnail): StreamedResponse
    {
        $file = PatientFile::findOrFail($id);
        $tenant = $this->tenantContext->requireCurrent();
        $expectedPrefix = "tenants/{$tenant->id}/uploads/";

        $disk = $this->patientDisk($file);
        $targetPath = $file->stored_path;

        if ($preferThumbnail && is_array($file->metadata) && is_string($file->metadata['thumbnail_path'] ?? null)) {
            $thumbPath = $file->metadata['thumbnail_path'];
            if (str_starts_with($thumbPath, $expectedPrefix) && $disk->exists($thumbPath)) {
                $targetPath = $thumbPath;
            }
        }

        if (! str_starts_with($targetPath, $expectedPrefix)) {
            abort(404);
        }

        if (! $disk->exists($targetPath)) {
            abort(404);
        }

        if (! $preferThumbnail) {
            $this->auditLogger->logTenant(
                $disposition === 'attachment' ? 'patient.file_downloaded' : 'patient.file_viewed',
                'PatientFile',
                $file->id,
                ['patient_id' => $file->patient_id, 'mime_type' => $file->mime_type]
            );
        }

        $headers = [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($disposition === 'inline') {
            $headers['Cache-Control'] = 'private, max-age=86400';
            $headers['ETag'] = '"'.sha1($targetPath.'|'.($file->updated_at?->timestamp ?? 0)).'"';
        }

        return $disk->response(
            $targetPath,
            $file->original_name,
            $headers,
            $disposition
        );
    }

    /**
     * Remove the specified patient (soft delete).
     */
    public function destroy(string $id): RedirectResponse
    {
        $patient = Patient::findOrFail($id);
        $patient->delete();

        $this->auditLogger->logTenant('patient.deleted', 'Patient', $patient->id, [
            'record_number' => $patient->record_number,
            'name' => $patient->full_name,
        ]);

        return redirect()->route('clinic.patients.index')
            ->with('success', 'Paciente archivado exitosamente.');
    }

    /**
     * Merge duplicate patient into master patient record (CLN-01).
     */
    public function merge(Request $request, string $masterId): RedirectResponse
    {
        $master = Patient::findOrFail($masterId);

        $validated = $request->validate([
            'duplicate_patient_id' => ['required', 'uuid', 'exists:tenant.patients,id', "different:{$masterId}"],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $duplicate = Patient::findOrFail($validated['duplicate_patient_id']);

        DB::connection('tenant')->transaction(function () use ($master, $duplicate, $validated) {
            $dupId = $duplicate->id;
            $masterId = $master->id;

            // Transfer all clinical & operational records
            Appointment::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            Quote::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            TreatmentPlan::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            ClinicalEncounter::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            Odontogram::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            PatientConsent::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            PatientCharge::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            Payment::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            Refund::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            CreditAdjustment::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            LabOrder::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            FollowUpTask::where('patient_id', $dupId)->update(['patient_id' => $masterId]);
            PatientFile::where('patient_id', $dupId)->update(['patient_id' => $masterId]);

            // Merge tags
            $masterTags = $master->tags ?? [];
            $dupTags = $duplicate->tags ?? [];
            $mergedTags = array_values(array_unique(array_merge($masterTags, $dupTags)));

            $master->update([
                'tags' => $mergedTags,
                'notes' => ($master->notes ? $master->notes."\n" : '')."[Fusión de {$duplicate->record_number} ({$duplicate->full_name})]: {$validated['reason']}",
            ]);

            $duplicate->update([
                'status' => 'inactive',
                'notes' => ($duplicate->notes ? $duplicate->notes."\n" : '')."[FUSIONADO EN {$master->record_number}]: {$validated['reason']}",
            ]);
            $duplicate->delete(); // Soft delete

            $this->auditLogger->logTenant('patient.merged', 'Patient', $master->id, [
                'master_id' => $master->id,
                'master_record' => $master->record_number,
                'duplicate_id' => $duplicate->id,
                'duplicate_record' => $duplicate->record_number,
                'reason' => $validated['reason'],
            ]);
        });

        return redirect()->route('clinic.patients.show', $master->id)
            ->with('success', "Paciente {$duplicate->full_name} ({$duplicate->record_number}) fusionado exitosamente con {$master->full_name} ({$master->record_number}).");
    }

    /** @return list<int> */
    private function validFdiToothNumbers(): array
    {
        return array_merge(
            ...array_map(fn (int $quadrant) => array_map(fn (int $position) => ($quadrant * 10) + $position, range(1, $quadrant <= 4 ? 8 : 5)), range(1, 8))
        );
    }
}
