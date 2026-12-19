<?php

namespace App\Http\Controllers\modules;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\GeneralMaster;
use App\Models\modules\Employee;
use App\Models\modules\EmployeeEvaluation;
use App\Models\modules\Fptk;
use App\Services\modules\DakarAviService;
use App\Services\modules\FlkFormSchema;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class FptkController extends Controller
{
    public function __construct(
        protected DakarAviService $dakarService
    ) {}

    /**
     * Display a listing of FPTKs + Replacement Queue from Evaluation.
     */
    public function index(Request $request): Response
    {
        // 1. Sinkronisasi evaluasi yang berkeputusan 'Kontrak Berakhir' langsung ke dalam list FPTK
        $this->syncNonRenewedEvaluations();

        $search = trim((string) $request->input('search', ''));
        $statusFilter = $request->input('status', 'all_except_approved');
        $perPage = max(5, min(100, (int) $request->input('per_page', 10)));

        $query = Fptk::with(['department', 'requester', 'replacedEmployee', 'evaluation'])
            ->latest('id');

        // Search filter
        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('requisition_number', 'like', "%{$search}%")
                    ->orWhere('requester_name', 'like', "%{$search}%")
                    ->orWhere('position', 'like', "%{$search}%")
                    ->orWhere('department_name', 'like', "%{$search}%")
                    ->orWhere('replaced_employee_name', 'like', "%{$search}%");
            });
        }

        // Status filter
        if ($statusFilter === 'all_except_approved') {
            $query->where('status', '!=', 'approved');
        } elseif ($statusFilter === 'from_evaluation') {
            $query->where(function ($q) {
                $q->whereNotNull('evaluation_id')
                    ->orWhere('replacement_reason', 'like', '%Evaluasi%')
                    ->orWhere('replacement_reason', 'End Of Contract');
            });
        } elseif ($statusFilter === 'unprocessed' || $statusFilter === 'belum_diproses') {
            $query->where('status', 'Belum Diproses');
        } elseif ($statusFilter === 'waiting_dept_head') {
            $query->where(function ($q) {
                $q->where('status', 'like', '%dept_head%')
                    ->orWhere('status', 'like', '%manager%')
                    ->orWhere('status', 'waiting_approval_dept_head');
            });
        } elseif ($statusFilter === 'waiting_spv') {
            $query->where(function ($q) {
                $q->where('status', 'like', '%spv%')
                    ->orWhere('status', 'like', '%section%')
                    ->orWhere('status', 'waiting_approval_spv');
            });
        } elseif ($statusFilter === 'waiting_hrd') {
            $query->where(function ($q) {
                $q->where('status', 'like', '%hrd%')
                    ->orWhere('status', 'like', '%director%')
                    ->orWhere('status', 'waiting_approval_hrd');
            });
        } elseif ($statusFilter === 'draft') {
            $query->where('status', 'draft');
        } elseif ($statusFilter === 'approved') {
            $query->where('status', 'approved');
        } elseif ($statusFilter === 'rejected') {
            $query->where('status', 'rejected');
        }

        $items = $query->paginate($perPage)->withQueryString();

        // Hitung total status untuk counter / filter
        $statusCounts = [
            'all' => Fptk::count(),
            'all_except_approved' => Fptk::where('status', '!=', 'approved')->count(),
            'from_evaluation' => Fptk::whereNotNull('evaluation_id')->count(),
            'unprocessed' => Fptk::where('status', 'Belum Diproses')->count(),
            'waiting_dept_head' => Fptk::where('status', 'like', '%dept_head%')->count(),
            'waiting_spv' => Fptk::where('status', 'like', '%spv%')->count(),
            'waiting_hrd' => Fptk::where('status', 'like', '%hrd%')->count(),
            'approved' => Fptk::where('status', 'approved')->count(),
            'rejected' => Fptk::where('status', 'rejected')->count(),
            'draft' => Fptk::where('status', 'draft')->count(),
        ];

        return Inertia::render('modules/Admin/Fptks/Index', [
            'items' => $items,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'per_page' => $perPage,
            ],
            'statusCounts' => $statusCounts,
            'formFields' => class_exists(FlkFormSchema::class) ? FlkFormSchema::tabs() : [],
        ]);
    }

    /**
     * Show the form for creating a new FPTK.
     */
    public function create(Request $request): Response
    {
        $user = Auth::user();
        $userEmployee = $user?->employee;

        // Data requester awal dari user yang login
        $requesterData = [
            'requester_id' => $user?->id,
            'requester_name' => $user?->name ?? 'Administrator',
            'requester_npk' => $user?->nip ?? ($user?->username ?? ($userEmployee?->nip ?? '-')),
            'request_date' => Carbon::now()->format('Y-m-d'),
            'request_date_display' => Carbon::now()->format('m/d/Y'),
            'department_id' => $userEmployee?->m_department_id ?? $user?->department_id,
            'department_name' => $userEmployee?->department ?? ($user?->department?->name ?? '-'),
            'section_name' => $userEmployee?->section ?? '-',
        ];

        // Cek jika diarahkan dari antrean evaluasi (Replacement)
        $prefill = [
            'requisition_objectives' => 'Replacement',
            'replacement_reason' => 'End Of Contract',
            'apprenticeship_period' => false,
            'number_of_employee' => 1,
            'status' => 'draft',
            'manpower_plan' => 'Planned',
            'fulfillment_type' => 'Eksternal',
            'employment_status' => 'PKWT (Kontrak)',
            'job_level' => 'Staff',
            'duration' => '1 Tahun',
            'min_education' => 'D4 / S1',
            'min_experience' => '1 - 2 Tahun',
            'technical_skills' => [],
            'soft_skills' => [],
        ];

        $targetEvalId = $request->query('evaluation_id');
        $targetEmpId = $request->query('employee_id');

        if ($targetEvalId || $targetEmpId) {
            $eval = null;
            if ($targetEvalId) {
                $eval = EmployeeEvaluation::with(['employee', 'department'])->find($targetEvalId);
            } elseif ($targetEmpId) {
                $eval = EmployeeEvaluation::with(['employee', 'department'])
                    ->where('employee_id', $targetEmpId)
                    ->latest('id')
                    ->first();
            }

            $emp = $eval?->employee ?? ($targetEmpId ? Employee::find($targetEmpId) : null);

            if ($emp) {
                $prefill['requisition_objectives'] = 'Replacement';
                $prefill['replacement_reason'] = 'End Of Contract';
                $prefill['replaced_employee_id'] = $emp->id;
                $prefill['replaced_employee_name'] = $emp->name;
                $prefill['replaced_employee_npk'] = $emp->nip ?? $emp->nik ?? '-';
                $prefill['evaluation_id'] = $eval?->id;
                $prefill['position'] = $eval?->position ?: ($emp->position ?: '');
                if ($eval?->department_id || $emp->m_department_id) {
                    $requesterData['department_id'] = $eval?->department_id ?: $emp->m_department_id;
                    $requesterData['department_name'] = $eval?->department?->name ?: ($emp->department ?: $requesterData['department_name']);
                }
            }
        }

        // Ambil workflow hirarki approver dari Dakar API / fallback
        $deptId = $requesterData['department_id'] ?? null;
        $deptName = $requesterData['department_name'] ?? null;
        $empNpk = $prefill['replaced_employee_npk'] ?? null;

        $workflowResult = $this->dakarService->getWorkflowApprovers(
            workflow: 'fptk',
            npk: $empNpk && $empNpk !== '-' ? $empNpk : null,
            departmentId: null,
            departmentName: $deptName !== '-' ? $deptName : null
        );

        $workflowApprovers = $workflowResult['approvers'] ?? [];
        $acknowledgedBy = ! empty($workflowApprovers) ? ($workflowApprovers[1]['name'] ?? ($workflowApprovers[0]['name'] ?? 'Manager')) : 'Manager';

        $options = $this->getMasterOptions();

        return Inertia::render('modules/Admin/Fptks/Form', [
            'item' => null,
            'requesterData' => $requesterData,
            'prefill' => $prefill,
            'workflowApprovers' => $workflowApprovers,
            'acknowledgedBy' => $acknowledgedBy,
            'options' => $options,
        ]);
    }

    /**
     * Store a newly created FPTK in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'requisition_objectives' => 'required|string',
            'cost_center' => 'nullable|string',
            'replacement_reason' => 'nullable|string',
            'replaced_employee_id' => 'nullable|exists:employees,id',
            'evaluation_id' => 'nullable|exists:employee_evaluations,id',
            'apprenticeship_period' => 'boolean',
            'manpower_plan' => 'nullable|string',

            'position' => 'required|string|max:150',
            'fulfillment_type' => 'nullable|string',
            'employment_status' => 'nullable|string',
            'job_level' => 'nullable|string',
            'duration' => 'nullable|string',
            'number_of_employee' => 'required|integer|min:1',
            'fulfillment_date' => 'nullable|date',

            'min_education' => 'nullable|string',
            'min_experience' => 'nullable|string',
            'technical_skills' => 'nullable|array',
            'soft_skills' => 'nullable|array',
            'job_description' => 'nullable|string',

            'department_id' => 'nullable|exists:departments,id',
            'department_name' => 'nullable|string',
            'section_name' => 'nullable|string',
            'acknowledged_by' => 'nullable|string',
            'approval_workflow' => 'nullable|array',
            'action' => 'required|string|in:draft,submit',
        ]);

        $user = Auth::user();
        $userEmployee = $user?->employee;

        $fptk = new Fptk;
        $fptk->fill($validated);

        // Requester metadata
        $fptk->requester_id = $user?->id;
        $fptk->requester_name = $user?->name ?? 'Administrator';
        $fptk->requester_npk = $user?->nip ?? ($user?->username ?? ($userEmployee?->nip ?? '-'));
        $fptk->request_date = Carbon::now();

        // Department fallback
        if (empty($fptk->department_id)) {
            $fptk->department_id = $userEmployee?->m_department_id ?? $user?->department_id;
        }
        if (empty($fptk->department_name) && $fptk->department_id) {
            $fptk->department_name = Department::find($fptk->department_id)?->name;
        }

        // Replaced employee metadata
        if (! empty($validated['replaced_employee_id'])) {
            $replacedEmp = Employee::find($validated['replaced_employee_id']);
            if ($replacedEmp) {
                $fptk->replaced_employee_name = $replacedEmp->name;
                $fptk->replaced_employee_npk = $replacedEmp->nip ?? $replacedEmp->nik;
            }
        }

        // Approvers hierarchy
        $workflowApprovers = $validated['approval_workflow'] ?? [];
        if (empty($workflowApprovers)) {
            $wfResult = $this->dakarService->getWorkflowApprovers(
                workflow: 'fptk',
                npk: $fptk->requester_npk,
                departmentId: $fptk->department_id,
                departmentName: $fptk->department_name
            );
            $workflowApprovers = $wfResult['approvers'] ?? [];
        }

        $fptk->approval_workflow = $workflowApprovers;
        $fptk->total_steps = count($workflowApprovers) > 0 ? count($workflowApprovers) : 3;

        // Action: Draft or Submit
        if ($validated['action'] === 'draft') {
            $fptk->status = 'draft';
            $fptk->current_step = 1;
        } else {
            // First step in workflow
            $firstStepName = strtolower($workflowApprovers[0]['role'] ?? ($workflowApprovers[0]['label'] ?? 'spv'));
            if (str_contains($firstStepName, 'manager') || str_contains($firstStepName, 'dept')) {
                $fptk->status = 'Waiting for Dept Head Approval';
            } else {
                $fptk->status = 'Waiting for SPV Approval';
            }
            $fptk->current_step = 1;
        }

        $fptk->save();

        // Sync requisition_number
        if (empty($fptk->requisition_number)) {
            $fptk->requisition_number = $fptk->code;
            $fptk->save();
        }

        // Initiate approval pipeline if submitted
        if ($validated['action'] === 'submit') {
            try {
                $fptk->initiateApprovalPipeline($user?->id);
            } catch (\Throwable $e) {
                // Ignore pipeline error if MApproval table is not configured yet
            }
        }

        return redirect()->route('admin.fptks.index')
            ->with('success', "Permintaan Tenaga Kerja ({$fptk->code}) berhasil disimpan.");
    }

    /**
     * Show detail of an FPTK.
     */
    public function show(Fptk $fptk): Response
    {
        $fptk->load(['department', 'requester', 'replacedEmployee', 'evaluation', 'items']);

        return Inertia::render('modules/Admin/Fptks/Form', [
            'item' => $fptk,
            'isReadOnly' => true,
            'requesterData' => [
                'requester_id' => $fptk->requester_id,
                'requester_name' => $fptk->requester_name,
                'requester_npk' => $fptk->requester_npk,
                'request_date' => $fptk->request_date?->format('Y-m-d'),
                'request_date_display' => $fptk->request_date?->format('m/d/Y'),
                'department_id' => $fptk->department_id,
                'department_name' => $fptk->department_name,
                'section_name' => $fptk->section_name,
            ],
            'workflowApprovers' => $fptk->approval_workflow ?? [],
            'acknowledgedBy' => $fptk->acknowledged_by,
            'options' => $this->getMasterOptions(),
        ]);
    }

    /**
     * Show the form for editing an FPTK.
     */
    public function edit(Fptk $fptk): Response
    {
        $fptk->load(['department', 'requester', 'replacedEmployee', 'evaluation', 'items']);

        $workflowApprovers = $fptk->approval_workflow ?? [];

        // Jika status masih Belum Diproses atau draft, sinkronkan alur persetujuan terbaru dari Awork
        if ($fptk->status === 'Belum Diproses' || $fptk->status === 'draft') {
            $deptName = $fptk->department_name ?: ($fptk->department?->name);
            $empNpk = $fptk->replaced_employee_npk;

            $wfResult = $this->dakarService->getWorkflowApprovers(
                workflow: 'fptk',
                npk: $empNpk && $empNpk !== '-' ? $empNpk : null,
                departmentId: null,
                departmentName: $deptName && $deptName !== '-' ? $deptName : null
            );

            if (! empty($wfResult['approvers'])) {
                $workflowApprovers = $wfResult['approvers'];
                $fptk->approval_workflow = $workflowApprovers;
                $fptk->total_steps = count($workflowApprovers);
                $fptk->save();
            }
        }

        return Inertia::render('modules/Admin/Fptks/Form', [
            'item' => $fptk,
            'isReadOnly' => false,
            'requesterData' => [
                'requester_id' => $fptk->requester_id,
                'requester_name' => $fptk->requester_name,
                'requester_npk' => $fptk->requester_npk,
                'request_date' => $fptk->request_date?->format('Y-m-d'),
                'request_date_display' => $fptk->request_date?->format('m/d/Y'),
                'department_id' => $fptk->department_id,
                'department_name' => $fptk->department_name,
                'section_name' => $fptk->section_name,
            ],
            'workflowApprovers' => $workflowApprovers,
            'acknowledgedBy' => $fptk->acknowledged_by,
            'options' => $this->getMasterOptions(),
        ]);
    }

    /**
     * Update an FPTK in storage.
     */
    public function update(Request $request, Fptk $fptk): RedirectResponse
    {
        $validated = $request->validate([
            'requisition_objectives' => 'required|string',
            'cost_center' => 'nullable|string',
            'replacement_reason' => 'nullable|string',
            'replaced_employee_id' => 'nullable|exists:employees,id',
            'evaluation_id' => 'nullable|exists:employee_evaluations,id',
            'apprenticeship_period' => 'boolean',
            'manpower_plan' => 'nullable|string',

            'position' => 'required|string|max:150',
            'fulfillment_type' => 'nullable|string',
            'employment_status' => 'nullable|string',
            'job_level' => 'nullable|string',
            'duration' => 'nullable|string',
            'number_of_employee' => 'required|integer|min:1',
            'fulfillment_date' => 'nullable|date',

            'min_education' => 'nullable|string',
            'min_experience' => 'nullable|string',
            'technical_skills' => 'nullable|array',
            'soft_skills' => 'nullable|array',
            'job_description' => 'nullable|string',

            'acknowledged_by' => 'nullable|string',
            'approval_workflow' => 'nullable|array',
            'action' => 'required|string|in:draft,submit',
        ]);

        $fptk->fill($validated);

        if (! empty($validated['replaced_employee_id'])) {
            $replacedEmp = Employee::find($validated['replaced_employee_id']);
            if ($replacedEmp) {
                $fptk->replaced_employee_name = $replacedEmp->name;
                $fptk->replaced_employee_npk = $replacedEmp->nip ?? $replacedEmp->nik;
            }
        }

        if ($validated['action'] === 'submit' && ($fptk->status === 'draft' || $fptk->status === 'Belum Diproses')) {
            $workflow = $fptk->approval_workflow ?? [];
            $firstStepName = strtolower($workflow[0]['role'] ?? ($workflow[0]['label'] ?? 'spv'));
            if (str_contains($firstStepName, 'manager') || str_contains($firstStepName, 'dept')) {
                $fptk->status = 'Waiting for Dept Head Approval';
            } else {
                $fptk->status = 'Waiting for SPV Approval';
            }
            $fptk->current_step = 1;

            try {
                $fptk->initiateApprovalPipeline(Auth::id());
            } catch (\Throwable $e) {
                // Ignore pipeline error
            }
        }

        $fptk->save();

        return redirect()->route('admin.fptks.index')
            ->with('success', "Permintaan Tenaga Kerja ({$fptk->code}) berhasil diperbarui.");
    }

    /**
     * Remove the specified FPTK from storage.
     */
    public function destroy(Fptk $fptk): RedirectResponse
    {
        $code = $fptk->code;
        $fptk->delete();

        return redirect()->route('admin.fptks.index')
            ->with('success', "Permintaan Tenaga Kerja ({$code}) berhasil dihapus.");
    }

    /**
     * Process approval of an FPTK by current step approver.
     */
    public function approve(Request $request, Fptk $fptk): RedirectResponse
    {
        $notes = $request->input('notes', '');
        $currentStep = (int) ($fptk->current_step ?: 1);
        $totalSteps = (int) ($fptk->total_steps ?: 3);
        $workflow = $fptk->approval_workflow ?? [];

        // Mark current step as approved in workflow array
        if (isset($workflow[$currentStep - 1])) {
            $workflow[$currentStep - 1]['status'] = 'approved';
            $workflow[$currentStep - 1]['approved_at'] = now()->toDateTimeString();
            $workflow[$currentStep - 1]['notes'] = $notes;
            $workflow[$currentStep - 1]['actor_name'] = Auth::user()?->name;
        }

        $fptk->approval_workflow = $workflow;

        // Update timestamp for step
        if ($currentStep === 1) {
            $fptk->approved_spv_at = now();
        } elseif ($currentStep === 2) {
            $fptk->approved_dept_head_at = now();
            if (Auth::check() && ! empty(Auth::user()->name)) {
                $fptk->acknowledged_by = Auth::user()->name;
            }
        } elseif ($currentStep === 3) {
            $fptk->approved_hrd_at = now();
        }

        if ($currentStep >= $totalSteps) {
            $fptk->status = 'approved';
        } else {
            $nextStep = $currentStep + 1;
            $fptk->current_step = $nextStep;
            $nextApprover = $workflow[$nextStep - 1] ?? null;
            $nextRole = strtolower($nextApprover['role'] ?? ($nextApprover['label'] ?? ''));

            if (str_contains($nextRole, 'dept') || str_contains($nextRole, 'manager')) {
                $fptk->status = 'Waiting for Dept Head Approval';
            } elseif (str_contains($nextRole, 'hrd') || str_contains($nextRole, 'director')) {
                $fptk->status = 'Waiting for HRD Approval';
            } else {
                $fptk->status = "Waiting for Step {$nextStep} Approval";
            }
        }

        $fptk->save();

        try {
            $fptk->advanceApprovalPipeline(Auth::user(), $notes);
        } catch (\Throwable $e) {
            // Ignore
        }

        return back()->with('success', "Approval FPTK ({$fptk->code}) berhasil diproses.");
    }

    /**
     * Process rejection of an FPTK.
     */
    public function reject(Request $request, Fptk $fptk): RedirectResponse
    {
        $reason = $request->validate([
            'reason' => 'required|string|max:500',
        ])['reason'];

        $currentStep = (int) ($fptk->current_step ?: 1);
        $workflow = $fptk->approval_workflow ?? [];

        if (isset($workflow[$currentStep - 1])) {
            $workflow[$currentStep - 1]['status'] = 'rejected';
            $workflow[$currentStep - 1]['rejected_at'] = now()->toDateTimeString();
            $workflow[$currentStep - 1]['notes'] = $reason;
            $workflow[$currentStep - 1]['actor_name'] = Auth::user()?->name;
        }

        $fptk->approval_workflow = $workflow;
        $fptk->status = 'rejected';
        $fptk->reject_reason = $reason;
        $fptk->save();

        try {
            $fptk->rejectApprovalPipeline(Auth::user(), $reason);
        } catch (\Throwable $e) {
            // Ignore
        }

        return back()->with('success', "FPTK ({$fptk->code}) telah ditolak.");
    }

    /**
     * AJAX endpoint to fetch workflow approvers dynamically from Dakar-AVI / Awork API.
     */
    public function getWorkflowApproversApi(Request $request): JsonResponse
    {
        $npk = $request->query('npk');
        $departmentId = $request->query('department_id');
        $departmentName = $request->query('department_name');

        if ($npk && (strtolower($npk) === 'admin' || str_contains(strtolower($npk), 'admin') || $npk === '-')) {
            $npk = null;
        }

        if (empty($departmentName) && ! empty($departmentId)) {
            $dept = Department::find($departmentId);
            $departmentName = $dept?->name;
        }

        $result = $this->dakarService->getWorkflowApprovers(
            workflow: 'fptk',
            npk: $npk,
            departmentId: null,
            departmentName: $departmentName && $departmentName !== '-' ? $departmentName : null
        );

        return response()->json($result);
    }

    /**
     * AJAX endpoint to fetch detailed employee information + evaluation link.
     */
    public function getEmployeeInfo($id): JsonResponse
    {
        $employee = Employee::with(['departmentRelation'])->find($id);

        if (! $employee) {
            return response()->json(['message' => 'Employee not found'], 404);
        }

        // Cek apakah karyawan memiliki evaluasi dengan status Kontrak Berakhir
        $evaluation = EmployeeEvaluation::where('employee_id', $employee->id)
            ->where(function ($q) {
                $q->whereRaw('LOWER(recommendation) LIKE ?', ['%kontrak berakhir%'])
                    ->orWhereRaw('LOWER(recommendation) LIKE ?', ['%tidak diperpanjang%'])
                    ->orWhereRaw('LOWER(recommendation) LIKE ?', ['%berakhir%']);
            })
            ->latest('id')
            ->first();

        return response()->json([
            'id' => $employee->id,
            'name' => $employee->name,
            'nip' => $employee->nip ?? $employee->nik ?? '-',
            'position' => $employee->position ?? ($evaluation?->position ?? '-'),
            'department_id' => $employee->m_department_id ?? $evaluation?->department_id,
            'department_name' => $employee->departmentRelation?->name ?? ($employee->department ?? ($evaluation?->department?->name ?? '-')),
            'section_name' => $employee->section ?? '-',
            'has_evaluation' => (bool) $evaluation,
            'evaluation_id' => $evaluation?->id,
            'recommendation' => $evaluation?->recommendation,
            'end_date' => $evaluation?->end_date ? Carbon::parse($evaluation->end_date)->format('Y-m-d') : ($employee->resign_date ? Carbon::parse($employee->resign_date)->format('Y-m-d') : null),
        ]);
    }

    /**
     * Return structured approval logs for ApprovalLogsModal.vue.
     */
    public function getApprovalLogs(Fptk $fptk): JsonResponse
    {
        $workflow = $fptk->approval_workflow ?? [];
        $logs = [];

        // Level 0: Inisiasi
        $logs[] = [
            'id' => 0,
            'level' => 0,
            'label' => 'Tahap 0: Inisiasi',
            'action' => 'Pembuatan & Pengajuan Dokumen',
            'status' => 'SUBMITTED',
            'from_status' => 'draft',
            'to_status' => $fptk->status,
            'actor_name' => $fptk->requester_name ?? 'Requester',
            'actor_role' => 'Pemohon (Requester)',
            'counseling' => null,
            'notes' => 'Dokumen FPTK diajukan ke sistem.',
            'created_at' => $fptk->created_at ? $fptk->created_at->format('d/m/Y H:i') : '-',
        ];

        // Logs per workflow step
        foreach ($workflow as $idx => $step) {
            $stepNum = $idx + 1;
            $stepStatus = strtoupper($step['status'] ?? 'PENDING');
            $actorName = $step['actor_name'] ?? ($step['name'] ?? "Approver {$stepNum}");
            $actorRole = $step['label'] ?? ($step['role'] ?? "Approver {$stepNum}");
            $actionDate = ! empty($step['approved_at']) ? Carbon::parse($step['approved_at'])->format('d/m/Y H:i') : (! empty($step['rejected_at']) ? Carbon::parse($step['rejected_at'])->format('d/m/Y H:i') : null);

            $logs[] = [
                'id' => $stepNum,
                'level' => $stepNum,
                'label' => "Approver {$stepNum}",
                'action' => $stepStatus === 'APPROVED' ? 'Persetujuan Disetujui' : ($stepStatus === 'REJECTED' ? 'Persetujuan Ditolak' : 'Menunggu Persetujuan'),
                'status' => $stepStatus,
                'from_status' => $stepNum === 1 ? 'draft' : "step_{$idx}",
                'to_status' => "step_{$stepNum}",
                'actor_name' => $actorName,
                'actor_role' => $actorRole,
                'counseling' => null,
                'notes' => $step['notes'] ?? null,
                'created_at' => $actionDate,
            ];
        }

        return response()->json([
            'success' => true,
            'transaction' => [
                'id' => $fptk->id,
                'trx_table' => 'fptks',
                'doc_number' => $fptk->code,
                'code' => $fptk->code,
                'status' => $fptk->status,
                'type' => 'Permintaan Tenaga Kerja (FPTK)',
                'department_name' => $fptk->department_name ?? '-',
                'creator_name' => $fptk->requester_name,
                'creator_role' => 'Requester',
                'employee_name' => $fptk->replaced_employee_name ?: $fptk->position,
                'employee_nip' => $fptk->replaced_employee_npk ?: '-',
                'created_at' => $fptk->created_at ? $fptk->created_at->format('d/m/Y H:i') : '-',
                'current_level' => $fptk->current_step ?: 1,
                'max_level' => $fptk->total_steps ?: (count($workflow) ?: 3),
            ],
            'pipeline' => [
                'code' => $fptk->code,
                'status' => $fptk->status,
                'current_level' => $fptk->current_step ?: 1,
                'max_level' => $fptk->total_steps ?: (count($workflow) ?: 3),
            ],
            'logs' => $logs,
        ]);
    }

    /**
     * Print layout for FPTK.
     */
    public function print(Fptk $fptk): Response
    {
        $fptk->load(['department', 'requester', 'replacedEmployee', 'evaluation']);

        return Inertia::render('modules/Admin/Fptks/Print', [
            'item' => $fptk,
        ]);
    }

    /**
     * Master options for form dropdowns.
     */
    protected function getMasterOptions(): array
    {
        $departments = Department::where('is_active', true)->select('id', 'name', 'code')->get();

        // Ambil list karyawan yang memiliki evaluasi 'Kontrak Berakhir'
        $nonRenewedEmpIds = EmployeeEvaluation::where(function ($q) {
            $q->whereRaw('LOWER(recommendation) LIKE ?', ['%kontrak berakhir%'])
                ->orWhereRaw('LOWER(recommendation) LIKE ?', ['%tidak diperpanjang%'])
                ->orWhereRaw('LOWER(recommendation) LIKE ?', ['%berakhir%']);
        })->pluck('employee_id')->filter()->toArray();

        $employees = Employee::where('is_active', true)
            ->orWhereIn('id', $nonRenewedEmpIds)
            ->select('id', 'name', 'nip', 'nik', 'position', 'department', 'm_department_id')
            ->orderBy('name')
            ->get()
            ->map(function ($emp) use ($nonRenewedEmpIds) {
                $isNonRenewed = in_array($emp->id, $nonRenewedEmpIds);
                $npk = $emp->nip ?? $emp->nik ?? '-';
                $label = "{$emp->name} ({$npk}) - {$emp->position}";
                if ($isNonRenewed) {
                    $label = "[KONTRAK BERAKHIR] {$emp->name} ({$npk}) - {$emp->position}";
                }

                return [
                    'id' => $emp->id,
                    'name' => $emp->name,
                    'nip' => $npk,
                    'position' => $emp->position,
                    'department' => $emp->department,
                    'department_id' => $emp->m_department_id,
                    'is_non_renewed' => $isNonRenewed,
                    'label' => $label,
                ];
            });

        return [
            'departments' => $departments->map(fn ($d) => ['id' => $d->id, 'name' => $d->name]),
            'employees' => $employees,
            'costCenters' => $this->getGeneralMasterOptions('fptk_cost_center', [
                ['value' => 'CC-101 Production', 'label' => 'CC-101 Production'],
                ['value' => 'CC-102 Quality Control & Assurance', 'label' => 'CC-102 Quality Control & Assurance'],
                ['value' => 'CC-103 Engineering & Maintenance', 'label' => 'CC-103 Engineering & Maintenance'],
                ['value' => 'CC-104 Supply Chain & Warehouse', 'label' => 'CC-104 Supply Chain & Warehouse'],
                ['value' => 'CC-105 HRGA & EHS', 'label' => 'CC-105 HRGA & EHS'],
                ['value' => 'CC-106 Finance & Accounting', 'label' => 'CC-106 Finance & Accounting'],
                ['value' => 'CC-107 Sales & Marketing', 'label' => 'CC-107 Sales & Marketing'],
                ['value' => 'CC-108 Information Technology', 'label' => 'CC-108 Information Technology'],
            ]),
            'requisitionObjectives' => $this->getGeneralMasterOptions('fptk_requisition_objective', [
                ['value' => 'Replacement', 'label' => 'Replacement'],
                ['value' => 'New Position', 'label' => 'New Position'],
                ['value' => 'Additional Manpower', 'label' => 'Additional Manpower'],
                ['value' => 'Other', 'label' => 'Other'],
            ]),
            'replacementReasons' => $this->getGeneralMasterOptions('fptk_replacement_reason', [
                ['value' => 'End Of Contract', 'label' => 'End Of Contract'],
                ['value' => 'Resign', 'label' => 'Resign'],
                ['value' => 'Not Pass Probation', 'label' => 'Not Pass Probation'],
                ['value' => 'Transferred', 'label' => 'Transferred'],
            ]),
            'manpowerPlans' => $this->getGeneralMasterOptions('fptk_manpower_plan', [
                ['value' => 'Planned', 'label' => 'Planned'],
                ['value' => 'Unplanned', 'label' => 'Unplanned'],
            ]),
            'fulfillmentTypes' => $this->getGeneralMasterOptions('fptk_fulfillment_type', [
                ['value' => 'Eksternal', 'label' => 'Eksternal'],
                ['value' => 'Internal', 'label' => 'Internal'],
            ]),
            'employmentStatuses' => $this->getGeneralMasterOptions('fptk_employment_status', [
                ['value' => 'PKWT (Kontrak)', 'label' => 'PKWT (Kontrak)'],
                ['value' => 'Permanen (Tetap)', 'label' => 'Permanen (Tetap)'],
                ['value' => 'Magang', 'label' => 'Magang'],
                ['value' => 'Harian Lepas', 'label' => 'Harian Lepas'],
            ]),
            'jobLevels' => $this->getGeneralMasterOptions('fptk_job_level', [
                ['value' => 'Operator', 'label' => 'Operator'],
                ['value' => 'Staff', 'label' => 'Staff'],
                ['value' => 'Officer', 'label' => 'Officer'],
                ['value' => 'Foreman / Leader', 'label' => 'Foreman / Leader'],
                ['value' => 'Supervisor', 'label' => 'Supervisor'],
                ['value' => 'Section Head', 'label' => 'Section Head'],
                ['value' => 'Dept Head', 'label' => 'Dept Head'],
                ['value' => 'Manager', 'label' => 'Manager'],
            ]),
            'educationLevels' => $this->getGeneralMasterOptions('fptk_education_level', [
                ['value' => 'SMA / SMK', 'label' => 'SMA / SMK'],
                ['value' => 'D3', 'label' => 'D3'],
                ['value' => 'D4 / S1', 'label' => 'D4 / S1'],
                ['value' => 'S2', 'label' => 'S2'],
            ]),
            'experienceLevels' => $this->getGeneralMasterOptions('fptk_experience_level', [
                ['value' => 'Fresh Graduate', 'label' => 'Fresh Graduate'],
                ['value' => '1 - 2 Tahun', 'label' => '1 - 2 Tahun'],
                ['value' => '3 - 5 Tahun', 'label' => '3 - 5 Tahun'],
                ['value' => '> 5 Tahun', 'label' => '> 5 Tahun'],
            ]),
        ];
    }

    /**
     * Helper to retrieve options from GeneralMaster, auto-seeding defaults if not yet present.
     */
    protected function getGeneralMasterOptions(string $category, array $defaults): array
    {
        try {
            $items = GeneralMaster::where('category', $category)
                ->where('is_active', true)
                ->orderBy('id')
                ->get(['value_1', 'value_2']);

            if ($items->isEmpty() && ! empty($defaults)) {
                foreach ($defaults as $d) {
                    GeneralMaster::firstOrCreate(
                        [
                            'category' => $category,
                            'value_1' => $d['value'],
                        ],
                        [
                            'value_2' => $d['label'] ?? $d['value'],
                            'is_active' => true,
                        ]
                    );
                }

                return $defaults;
            }

            return $items->map(fn ($item) => [
                'value' => $item->value_1,
                'label' => $item->value_2 ?: $item->value_1,
            ])->all();
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    /**
     * Sinkronisasi otomatis dari hasil evaluasi karyawan (Kontrak Berakhir / Tidak Diperpanjang)
     * ke dalam antrean daftar FPTK dengan status 'Belum Diproses'.
     */
    protected function syncNonRenewedEvaluations(): void
    {
        // Migrasi data lama dari 'Kontrak Berakhir (Evaluasi)' ke 'End Of Contract' jika ada
        try {
            Fptk::where('replacement_reason', 'Kontrak Berakhir (Evaluasi)')->update(['replacement_reason' => 'End Of Contract']);
        } catch (\Throwable $e) {
            // Ignore
        }

        $nonRenewedEvaluations = EmployeeEvaluation::with(['employee', 'department'])
            ->where(function ($q) {
                $q->whereRaw('LOWER(recommendation) LIKE ?', ['%kontrak berakhir%'])
                    ->orWhereRaw('LOWER(recommendation) LIKE ?', ['%tidak diperpanjang%'])
                    ->orWhereRaw('LOWER(recommendation) LIKE ?', ['%berakhir%']);
            })
            ->whereNotIn('status', ['rejected'])
            ->get();

        $user = Auth::user();

        foreach ($nonRenewedEvaluations as $eval) {
            $exists = Fptk::where('evaluation_id', $eval->id)->exists();
            if ($exists) {
                continue;
            }

            $emp = $eval->employee;
            $deptId = $eval->department_id ?? $emp?->m_department_id;
            $deptName = $eval->department?->name ?? ($emp?->department ?? 'General');

            // Resolusi Employee Cost Center yang sesuai dengan departemen
            $costCenter = 'CC-101 Production';
            $lowerDept = strtolower($deptName);
            if (str_contains($lowerDept, 'finance') || str_contains($lowerDept, 'accounting')) {
                $costCenter = 'CC-106 Finance & Accounting';
            } elseif (str_contains($lowerDept, 'hr') || str_contains($lowerDept, 'ga')) {
                $costCenter = 'CC-105 HRGA & EHS';
            } elseif (str_contains($lowerDept, 'quality') || str_contains($lowerDept, 'qc') || str_contains($lowerDept, 'qa')) {
                $costCenter = 'CC-102 Quality Control & Assurance';
            } elseif (str_contains($lowerDept, 'engineering') || str_contains($lowerDept, 'maintenance')) {
                $costCenter = 'CC-103 Engineering & Maintenance';
            } elseif (str_contains($lowerDept, 'supply') || str_contains($lowerDept, 'warehouse') || str_contains($lowerDept, 'logistik')) {
                $costCenter = 'CC-104 Supply Chain & Warehouse';
            } elseif (str_contains($lowerDept, 'sales') || str_contains($lowerDept, 'marketing')) {
                $costCenter = 'CC-107 Sales & Marketing';
            } elseif (str_contains($lowerDept, 'it') || str_contains($lowerDept, 'tech')) {
                $costCenter = 'CC-108 Information Technology';
            }

            // Ambil alur approver dari Dakar API / fallback
            $wfResult = $this->dakarService->getWorkflowApprovers(
                workflow: 'fptk',
                npk: $emp?->nip,
                departmentId: null,
                departmentName: $deptName !== '-' ? $deptName : null
            );
            $workflowApprovers = $wfResult['approvers'] ?? [];
            $ackBy = ! empty($workflowApprovers) ? ($workflowApprovers[1]['name'] ?? ($workflowApprovers[0]['name'] ?? 'Manager')) : 'Manager';

            Fptk::create([
                'code' => Fptk::getNextAutoCode(),
                'requisition_number' => null,
                'request_date' => $eval->evaluation_date ?? Carbon::now(),
                'status' => 'Belum Diproses',
                'requester_id' => $user?->id,
                'requester_name' => $user?->name ?? 'Administrator',
                'requester_npk' => $user?->nip ?? ($user?->username ?? '-'),
                'department_id' => $deptId,
                'department_name' => $deptName,
                'section_name' => $emp?->section ?? '-',
                'cost_center' => $costCenter,
                'requisition_objectives' => 'Replacement',
                'replacement_reason' => 'End Of Contract',
                'replaced_employee_id' => $eval->employee_id,
                'replaced_employee_name' => $emp?->name,
                'replaced_employee_npk' => $emp?->nip ?? $emp?->nik ?? '-',
                'evaluation_id' => $eval->id,
                'apprenticeship_period' => false,
                'manpower_plan' => 'Planned',
                'position' => $eval->position ?? ($emp?->position ?? 'Staff'),
                'fulfillment_type' => 'Eksternal',
                'employment_status' => 'PKWT (Kontrak)',
                'job_level' => 'Staff',
                'duration' => '1 Tahun',
                'number_of_employee' => 1,
                'fulfillment_date' => $eval->end_date ? Carbon::parse($eval->end_date) : Carbon::now()->addMonth(),
                'min_education' => 'D4 / S1',
                'min_experience' => '1 - 2 Tahun',
                'technical_skills' => [],
                'soft_skills' => [],
                'job_description' => "Penggantian tenaga kerja untuk posisi {$eval->position} sehubungan karyawan {$emp?->name} ({$emp?->nip}) tidak diperpanjang kontrak.",
                'acknowledged_by' => $ackBy,
                'approval_workflow' => $workflowApprovers,
                'current_step' => 1,
                'total_steps' => count($workflowApprovers) > 0 ? count($workflowApprovers) : 3,
            ]);
        }
    }
}
