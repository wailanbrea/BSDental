<?php

namespace App\Core\Controllers;

use App\Core\Models\CashSession;
use App\Core\Models\Patient;
use App\Core\Models\PatientCharge;
use App\Core\Models\Payment;
use App\Core\Services\BillingPaymentService;
use App\Http\Controllers\Controller;
use App\Platform\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillingController extends Controller
{
    public function __construct(
        protected BillingPaymentService $billingService,
        protected AuditLogger $auditLogger
    ) {}

    /**
     * Display all patient charges as the clinic invoice register.
     */
    public function invoices(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'insurance' => ['nullable', 'in:with,without'],
            'status' => ['nullable', 'in:pending,partially_paid,paid,cancelled'],
            'claim_status' => ['nullable', 'in:pending,submitted,paid'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));
        $insurance = $filters['insurance'] ?? null;
        $status = $filters['status'] ?? null;
        $claimStatus = $filters['claim_status'] ?? null;
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;

        $query = PatientCharge::query()
            ->with(['patient:id,first_name,last_name,record_number,insurance_company,insurance_policy_number'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('charge_number', 'like', "%{$search}%")
                        ->orWhere('concept', 'like', "%{$search}%")
                        ->orWhereHas('patient', function ($patientQuery) use ($search): void {
                            $patientQuery->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$search}%"])
                                ->orWhere('record_number', 'like', "%{$search}%")
                                ->orWhere('insurance_policy_number', 'like', "%{$search}%");
                        });
                });
            })
            ->when($insurance === 'with', fn ($query) => $query->whereHas('patient', fn ($patientQuery) => $patientQuery
                ->whereNotNull('insurance_company')->where('insurance_company', '!=', '')
                ->orWhere(fn ($nested) => $nested->whereNotNull('insurance_policy_number')->where('insurance_policy_number', '!=', ''))))
            ->when($insurance === 'without', fn ($query) => $query->whereHas('patient', fn ($patientQuery) => $patientQuery
                ->where(fn ($nested) => $nested->whereNull('insurance_company')->orWhere('insurance_company', ''))
                ->where(fn ($nested) => $nested->whereNull('insurance_policy_number')->orWhere('insurance_policy_number', ''))))
            ->when($status, fn ($query) => $query->where('status', $status));

        $query
            ->when($dateFrom, fn ($query) => $query->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($query) => $query->whereDate('created_at', '<=', $dateTo))
            ->when($claimStatus === 'pending', fn ($query) => $query
                ->whereHas('patient', fn ($patientQuery) => $patientQuery->whereNotNull('insurance_company')->where('insurance_company', '!=', ''))
                ->where(fn ($claimQuery) => $claimQuery->whereNull('insurance_claim_status')->orWhere('insurance_claim_status', 'pending')))
            ->when(in_array($claimStatus, ['submitted', 'paid'], true), fn ($query) => $query->where('insurance_claim_status', $claimStatus));

        $totals = (clone $query)->selectRaw("COUNT(*) as invoice_count, COALESCE(SUM(total_amount), 0) as total_amount, COALESCE(SUM(balance_due), 0) as balance_due, SUM(CASE WHEN insurance_claim_status = 'submitted' THEN 1 ELSE 0 END) as submitted_count, SUM(CASE WHEN insurance_claim_status = 'paid' THEN 1 ELSE 0 END) as claim_paid_count")->first();

        return Inertia::render('Clinic/Billing/Invoices', [
            'invoices' => $query->latest()->paginate(50)->withQueryString(),
            'filters' => [
                'search' => $search,
                'insurance' => $insurance,
                'status' => $status,
                'claim_status' => $claimStatus,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
            'summary' => [
                'count' => (int) $totals->invoice_count,
                'total' => (float) $totals->total_amount,
                'pending' => (float) $totals->balance_due,
                'submitted' => (int) $totals->submitted_count,
                'claim_paid' => (int) $totals->claim_paid_count,
            ],
        ]);
    }

    /**
     * Update the ARS claim lifecycle for selected insured invoices.
     */
    public function updateInsuranceClaims(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'invoice_ids' => ['required', 'array', 'min:1', 'max:200'],
            'invoice_ids.*' => ['required', 'uuid', 'distinct', Rule::exists('tenant.patient_charges', 'id')],
            'claim_status' => ['required', 'in:pending,submitted,paid'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        $charges = PatientCharge::with('patient:id,insurance_company,insurance_policy_number')
            ->whereIn('id', $validated['invoice_ids'])
            ->get();

        $uninsured = $charges->first(fn (PatientCharge $charge) => blank($charge->patient->insurance_company) && blank($charge->patient->insurance_policy_number));
        if ($uninsured) {
            throw ValidationException::withMessages([
                'invoice_ids' => "La factura {$uninsured->charge_number} no tiene una ARS o póliza registrada.",
            ]);
        }

        DB::transaction(function () use ($charges, $validated): void {
            foreach ($charges as $charge) {
                $attributes = [
                    'insurance_claim_status' => $validated['claim_status'],
                    'insurance_claim_reference' => $validated['reference'] ?: $charge->insurance_claim_reference,
                ];

                if ($validated['claim_status'] === 'pending') {
                    $attributes += [
                        'insurance_claim_reference' => null,
                        'insurance_submitted_at' => null,
                        'insurance_paid_at' => null,
                    ];
                } elseif ($validated['claim_status'] === 'submitted') {
                    $attributes += [
                        'insurance_submitted_at' => $charge->insurance_submitted_at ?? now(),
                        'insurance_paid_at' => null,
                    ];
                } else {
                    $attributes += [
                        'insurance_submitted_at' => $charge->insurance_submitted_at ?? now(),
                        'insurance_paid_at' => now(),
                    ];
                }

                $charge->update($attributes);
                $this->auditLogger->logTenant('billing.insurance_claim_updated', 'PatientCharge', $charge->id, [
                    'charge_number' => $charge->charge_number,
                    'claim_status' => $validated['claim_status'],
                    'reference' => $attributes['insurance_claim_reference'],
                ]);
            }
        });

        return back()->with('success', $charges->count().' reclamación(es) ARS actualizada(s).');
    }

    /**
     * Export selected insured invoices for submission to an ARS.
     */
    public function exportInsuranceClaims(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'invoice_ids' => ['required', 'string', 'max:8000'],
        ]);
        $ids = array_values(array_filter(array_unique(explode(',', $validated['invoice_ids']))));
        if (count($ids) < 1 || count($ids) > 200) {
            throw ValidationException::withMessages(['invoice_ids' => 'Seleccione entre 1 y 200 facturas.']);
        }

        $charges = PatientCharge::with('patient:id,first_name,last_name,record_number,identification_number,insurance_company,insurance_policy_number')
            ->whereIn('id', $ids)
            ->whereHas('patient', fn ($query) => $query
                ->whereNotNull('insurance_company')->where('insurance_company', '!=', '')
                ->orWhere(fn ($nested) => $nested->whereNotNull('insurance_policy_number')->where('insurance_policy_number', '!=', '')))
            ->orderBy('created_at')
            ->get();

        return response()->streamDownload(function () use ($charges): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Factura', 'Fecha', 'Paciente', 'Identificación', 'Historia', 'ARS', 'Póliza', 'Concepto', 'Total', 'Estado ARS']);
            foreach ($charges as $charge) {
                fputcsv($output, [
                    $charge->charge_number,
                    $charge->created_at?->format('Y-m-d'),
                    $charge->patient->full_name,
                    $charge->patient->identification_number,
                    $charge->patient->record_number,
                    $charge->patient->insurance_company,
                    $charge->patient->insurance_policy_number,
                    $charge->concept,
                    number_format($charge->total_amount, 2, '.', ''),
                    $charge->insurance_claim_status ?? 'pending',
                ]);
            }
            fclose($output);
        }, 'reclamaciones-ars-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Display patient's account statement & billing dashboard.
     */
    public function index(string $patientId): Response
    {
        $patient = Patient::findOrFail($patientId);
        $charges = PatientCharge::with(['professional', 'treatmentPlanItem.procedure', 'allocations.payment'])
            ->where('patient_id', $patientId)
            ->orderBy('created_at', 'desc')
            ->get();

        $payments = Payment::with(['splits', 'allocations.charge', 'refunds'])
            ->where('patient_id', $patientId)
            ->orderBy('paid_at', 'desc')
            ->get();

        $totalCharged = (float) $charges->sum('total_amount');
        $totalPaid = (float) $charges->sum('paid_amount');
        $balanceDue = (float) $charges->sum('balance_due');

        $branchIds = Auth::guard('web')->user()?->branchScopeIds();
        $activeCashSessions = CashSession::with(['cashRegister.branch', 'openedBy'])
            ->where('status', 'open')
            ->when($branchIds !== null, fn ($query) => $query->whereHas('cashRegister', fn ($rq) => $rq->whereIn('branch_id', $branchIds)))
            ->get();
        $activeCashSession = $activeCashSessions->first();

        return Inertia::render('Clinic/Billing/Index', [
            'patient' => $patient,
            'charges' => $charges,
            'payments' => $payments,
            'totalCharged' => $totalCharged,
            'totalPaid' => $totalPaid,
            'balanceDue' => $balanceDue,
            'activeCashSession' => $activeCashSession,
            'activeCashSessions' => $activeCashSessions,
        ]);
    }

    /**
     * Display one charge and the payments allocated to it.
     */
    public function showCharge(string $chargeId): Response
    {
        $charge = PatientCharge::with([
            'patient',
            'professional',
            'treatmentPlanItem.procedure',
            'allocations.payment.splits',
            'allocations.payment.refunds',
            'createdBy',
        ])->findOrFail($chargeId);

        return Inertia::render('Clinic/Billing/Charge', [
            'charge' => [
                'id' => $charge->id,
                'charge_number' => $charge->charge_number,
                'concept' => $charge->concept,
                'amount' => $charge->amount,
                'tax_amount' => $charge->tax_amount,
                'total_amount' => $charge->total_amount,
                'paid_amount' => $charge->paid_amount,
                'balance_due' => $charge->balance_due,
                'status' => $charge->status,
                'due_date' => $charge->due_date,
                'created_at' => $charge->created_at,
                'created_by' => $charge->createdBy?->name,
                'professional' => $charge->professional?->full_name,
                'procedure' => $charge->treatmentPlanItem?->procedure?->name,
                'patient' => [
                    'id' => $charge->patient->id,
                    'record_number' => $charge->patient->record_number,
                    'full_name' => $charge->patient->full_name,
                ],
                'allocations' => $charge->allocations->map(fn ($allocation) => [
                    'id' => $allocation->id,
                    'amount' => $allocation->getOpenAmount(),
                    'allocated_at' => $allocation->allocated_at,
                    'payment' => [
                        'id' => $allocation->payment->id,
                        'payment_number' => $allocation->payment->payment_number,
                        'total_amount' => $allocation->payment->total_amount,
                        'refunded_amount' => $allocation->payment->refunded_amount,
                        'status' => $allocation->payment->status,
                        'paid_at' => $allocation->payment->paid_at,
                        'methods' => $allocation->payment->splits->pluck('method')->values(),
                    ],
                ])->values(),
            ],
        ]);
    }

    /**
     * Store new charge for a patient.
     */
    public function storeCharge(Request $request, string $patientId): RedirectResponse
    {
        $patient = Patient::findOrFail($patientId);

        $validated = $request->validate([
            'concept' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'professional_id' => ['nullable', 'uuid', 'exists:tenant.professionals,id'],
            'treatment_plan_item_id' => ['nullable', 'uuid', 'exists:tenant.treatment_plan_items,id'],
        ]);

        $userId = Auth::guard('web')->id();

        $charge = $this->billingService->createCharge(
            $patient,
            $validated['concept'],
            $validated['amount'],
            $validated['tax_amount'] ?? 0.00,
            $validated['treatment_plan_item_id'] ?? null,
            $validated['professional_id'] ?? null,
            $userId ? (string) $userId : null
        );

        $this->auditLogger->logTenant('billing.charge_created', 'PatientCharge', $charge->id, [
            'patient_id' => $patient->id,
            'charge_number' => $charge->charge_number,
            'total_amount' => $charge->total_amount,
        ]);

        return redirect()->back()->with('success', "Cargo {$charge->charge_number} generado por \${$charge->total_amount}.");
    }

    /**
     * Store payment with multi-splits.
     */
    public function storePayment(Request $request, string $patientId): RedirectResponse
    {
        $patient = Patient::findOrFail($patientId);

        $validated = $request->validate([
            'cash_session_id' => ['nullable', 'uuid', Rule::exists('tenant.cash_sessions', 'id')->where('status', 'open')],
            'splits' => ['required', 'array', 'min:1'],
            'splits.*.method' => ['required', 'string', 'in:cash,credit_card,debit_card,transfer,zelle,insurance'],
            'splits.*.amount' => ['required', 'numeric', 'min:0.01'],
            'splits.*.reference_code' => ['nullable', 'string', 'max:100'],
            'auto_allocate_charge_id' => [
                'nullable',
                'uuid',
                Rule::exists('tenant.patient_charges', 'id')->where('patient_id', $patient->id),
            ],
        ]);

        $hasCashSplit = false;
        foreach ($validated['splits'] as $split) {
            if (is_array($split) && ($split['method'] ?? null) === 'cash') {
                $hasCashSplit = true;
                break;
            }
        }
        if ($hasCashSplit && empty($validated['cash_session_id'])) {
            throw ValidationException::withMessages([
                'cash_session_id' => 'Abra una sesión de caja antes de registrar efectivo.',
            ]);
        }

        $cashSession = ! empty($validated['cash_session_id']) ? CashSession::find($validated['cash_session_id']) : null;
        $userId = Auth::guard('web')->id();

        $payment = $this->billingService->recordPayment(
            $patient,
            $validated['splits'],
            $cashSession,
            $userId ? (string) $userId : null
        );

        // Auto allocate if requested
        if (! empty($validated['auto_allocate_charge_id'])) {
            $charge = PatientCharge::findOrFail($validated['auto_allocate_charge_id']);
            $allocAmount = min($payment->unallocated_amount, $charge->balance_due);
            if ($allocAmount > 0) {
                $this->billingService->allocatePayment($payment, $charge, $allocAmount);
            }
        }

        $this->auditLogger->logTenant('billing.payment_recorded', 'Payment', $payment->id, [
            'patient_id' => $patient->id,
            'payment_number' => $payment->payment_number,
            'total_amount' => $payment->total_amount,
        ]);

        return redirect()->back()->with('success', "Pago {$payment->payment_number} registrado por \${$payment->total_amount}.");
    }

    /**
     * Display a printable, auditable payment receipt.
     */
    public function showPayment(string $paymentId): Response
    {
        $payment = Payment::with([
            'patient',
            'splits',
            'allocations.charge',
            'refunds.createdBy',
            'cashSession.cashRegister',
            'createdBy',
        ])->findOrFail($paymentId);

        return Inertia::render('Clinic/Billing/Receipt', [
            'payment' => [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'total_amount' => $payment->total_amount,
                'allocated_amount' => $payment->allocated_amount,
                'unallocated_amount' => $payment->unallocated_amount,
                'refunded_amount' => $payment->refunded_amount,
                'net_amount' => round($payment->total_amount - $payment->refunded_amount, 2),
                'status' => $payment->status,
                'paid_at' => $payment->paid_at,
                'created_at' => $payment->created_at,
                'created_by' => $payment->createdBy?->name,
                'cash_register' => $payment->cashSession?->cashRegister?->name,
                'patient' => [
                    'id' => $payment->patient->id,
                    'record_number' => $payment->patient->record_number,
                    'full_name' => $payment->patient->full_name,
                    'identification_number' => $payment->patient->identification_number,
                    'phone' => $payment->patient->phone,
                    'email' => $payment->patient->email,
                ],
                'splits' => $payment->splits->map(fn ($split) => [
                    'id' => $split->id,
                    'method' => $split->method,
                    'amount' => $split->amount,
                    'reference_code' => $split->reference_code,
                ])->values(),
                'allocations' => $payment->allocations->map(fn ($allocation) => [
                    'id' => $allocation->id,
                    'amount' => $allocation->getOpenAmount(),
                    'allocated_at' => $allocation->allocated_at,
                    'charge' => [
                        'id' => $allocation->charge->id,
                        'charge_number' => $allocation->charge->charge_number,
                        'concept' => $allocation->charge->concept,
                        'total_amount' => $allocation->charge->total_amount,
                        'status' => $allocation->charge->status,
                    ],
                ])->values(),
                'refunds' => $payment->refunds->map(fn ($refund) => [
                    'id' => $refund->id,
                    'amount' => $refund->amount,
                    'reason' => $refund->reason,
                    'refunded_at' => $refund->refunded_at,
                    'created_by' => $refund->createdBy?->name,
                ])->values(),
            ],
        ]);
    }

    /**
     * Allocate payment.
     */
    public function allocate(Request $request, string $paymentId): RedirectResponse
    {
        $payment = Payment::findOrFail($paymentId);

        $validated = $request->validate([
            'patient_charge_id' => [
                'required',
                'uuid',
                Rule::exists('tenant.patient_charges', 'id')->where('patient_id', $payment->patient_id),
            ],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ]);

        $charge = PatientCharge::findOrFail($validated['patient_charge_id']);

        $allocation = $this->billingService->allocatePayment(
            $payment,
            $charge,
            $validated['amount'],
            Auth::guard('web')->id() ? (string) Auth::guard('web')->id() : null,
            $validated['idempotency_key'],
            $validated['reason']
        );

        if ($allocation->wasRecentlyCreated) {
            $this->auditLogger->logTenant('billing.payment_allocated', 'PaymentAllocation', $allocation->id, [
                'payment_number' => $payment->payment_number,
                'charge_number' => $charge->charge_number,
                'amount' => $allocation->getOpenAmount(),
                'reason' => $allocation->reason,
            ]);
        }

        return redirect()->back()->with('success', "Asignados \${$allocation->amount} al cargo {$charge->charge_number}.");
    }

    /**
     * Refund payment.
     */
    public function refund(Request $request, string $paymentId): RedirectResponse
    {
        $payment = Payment::findOrFail($paymentId);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
            'cash_session_id' => ['nullable', 'uuid', Rule::exists('tenant.cash_sessions', 'id')->where('status', 'open')],
        ]);

        $cashSession = ! empty($validated['cash_session_id']) ? CashSession::find($validated['cash_session_id']) : null;
        $userId = Auth::guard('web')->id();

        $refund = $this->billingService->refundPayment(
            $payment,
            $validated['amount'],
            $validated['reason'],
            $cashSession,
            $userId ? (string) $userId : null
        );

        $this->auditLogger->logTenant('billing.payment_refunded', 'Refund', $refund->id, [
            'payment_number' => $payment->payment_number,
            'amount' => $refund->amount,
            'reason' => $refund->reason,
        ]);

        return redirect()->back()->with('success', "Reembolso procesado por \${$refund->amount}.");
    }

    /**
     * Store credit adjustment / credit note for a patient charge (FIN-05).
     */
    public function storeAdjustment(Request $request, string $chargeId): RedirectResponse
    {
        $charge = PatientCharge::findOrFail($chargeId);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', "max:{$charge->balance_due}"],
            'type' => ['required', 'string', 'in:subsequent_discount,correction,uncollectible,store_credit,reversal'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $userId = Auth::guard('web')->id();

        $adjustment = $this->billingService->createCreditAdjustment(
            $charge,
            (float) $validated['amount'],
            $validated['type'],
            $validated['reason'],
            $userId ? (string) $userId : null
        );

        $this->auditLogger->logTenant('billing.credit_adjustment_created', 'CreditAdjustment', $adjustment->id, [
            'charge_number' => $charge->charge_number,
            'credit_note_number' => $adjustment->credit_note_number,
            'amount' => $adjustment->amount,
            'type' => $adjustment->type,
            'reason' => $adjustment->reason,
        ]);

        return redirect()->back()->with('success', "Nota de crédito {$adjustment->credit_note_number} generada por \${$adjustment->amount}.");
    }

    /**
     * Display printable patient account statement (FIN-06).
     */
    public function showStatement(string $patientId): Response
    {
        $patient = Patient::findOrFail($patientId);
        $statement = $this->billingService->getPatientAccountStatement($patient);

        return Inertia::render('Clinic/Billing/Statement', [
            'statement' => $statement,
        ]);
    }

    /**
     * Display Aging Accounts Receivable (CxC) report (FIN-06).
     */
    public function agingReport(): Response
    {
        $report = $this->billingService->getAgingReceivablesReport();

        return Inertia::render('Clinic/Billing/AgingReceivables', [
            'report' => $report,
        ]);
    }
}
