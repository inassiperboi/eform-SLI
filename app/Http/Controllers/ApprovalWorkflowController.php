<?php

namespace App\Http\Controllers;

use App\Models\ApprovalWorkflow;
use App\Models\ApprovalWorkflowStep;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\FormApproval;
use App\Models\FormType;
use App\Models\Position;
use App\Models\User;
use App\Services\ApprovalService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ApprovalWorkflowController extends Controller
{
    public function __construct(
        protected ApprovalService $approvalService
    ) {}

    public function index(): View
    {
        $workflows = ApprovalWorkflow::with(['formType', 'steps.position', 'steps.division', 'steps.user'])
            ->get();

        $formTypesWithoutWorkflow = FormType::whereDoesntHave('workflow')
            ->where('is_active', true)
            ->get();

        return view('admin.workflows.index', compact('workflows', 'formTypesWithoutWorkflow'));
    }

    public function create(Request $request): RedirectResponse
    {
        $formTypeId = $request->input('form_type_id');
        $formType = FormType::findOrFail($formTypeId);

        $workflow = ApprovalWorkflow::firstOrCreate(
            ['form_type_id' => $formType->id],
            [
                'name' => "Workflow Persetujuan {$formType->name}",
                'description' => "Alur persetujuan bertingkat untuk dokumen {$formType->name}",
                'is_active' => true,
            ]
        );

        // Add default GM and HCM steps if empty
        if ($workflow->steps()->count() === 0) {
            ApprovalWorkflowStep::create([
                'approval_workflow_id' => $workflow->id,
                'step_order' => 1,
                'step_name' => 'Persetujuan General Manager Divisi',
                'approver_type' => 'gm_division',
                'is_mandatory' => true,
            ]);

            ApprovalWorkflowStep::create([
                'approval_workflow_id' => $workflow->id,
                'step_order' => 2,
                'step_name' => 'Final Approval Human Capital Manager',
                'approver_type' => 'hcm_final',
                'is_mandatory' => true,
            ]);
        }

        return redirect()->route('admin.workflows.edit', $workflow->id)
            ->with('success', "Workflow untuk {$formType->name} berhasil diinisialisasi.");
    }

    public function edit(ApprovalWorkflow $workflow): View
    {
        $workflow->load(['formType', 'steps.position', 'steps.division', 'steps.user']);
        $positions = Position::where('is_active', true)->orderBy('level', 'desc')->get();
        $divisions = Division::where('is_active', true)->orderBy('name')->get();
        $users = User::where('is_active', true)->orderBy('name')->get();

        return view('admin.workflows.edit', compact('workflow', 'positions', 'divisions', 'users'));
    }

    public function update(Request $request, ApprovalWorkflow $workflow): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        $workflow->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLog::log(
            action: 'UPDATE_WORKFLOW',
            notes: "Memperbarui metadata workflow persetujuan {$workflow->name}.",
            auditable: $workflow
        );

        return back()->with('success', 'Informasi workflow berhasil diperbarui.');
    }

    public function addStep(Request $request, ApprovalWorkflow $workflow): RedirectResponse
    {
        $validated = $request->validate([
            'step_name' => ['required', 'string', 'max:100'],
            'approver_type' => ['required', 'string'],
            'position_id' => ['nullable', 'exists:positions,id'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'user_id' => ['nullable', 'exists:users,id'],
            'is_mandatory' => ['nullable', 'boolean'],
        ]);

        $maxOrder = $workflow->steps()->max('step_order') ?? 0;

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflow->id,
            'step_order' => $maxOrder + 1,
            'step_name' => $validated['step_name'],
            'approver_type' => $validated['approver_type'],
            'position_id' => $validated['position_id'] ?: null,
            'division_id' => $validated['division_id'] ?: null,
            'user_id' => $validated['user_id'] ?: null,
            'is_mandatory' => $request->boolean('is_mandatory', true),
        ]);

        AuditLog::log(
            action: 'ADD_WORKFLOW_STEP',
            notes: "Menambahkan tahapan '{$validated['step_name']}' pada workflow {$workflow->name}.",
            auditable: $workflow
        );

        return back()->with('success', "Tahapan '{$validated['step_name']}' berhasil ditambahkan ke alur persetujuan.");
    }

    public function deleteStep(ApprovalWorkflowStep $step): RedirectResponse
    {
        $workflow = $step->workflow;
        $stepName = $step->step_name;
        $step->delete();

        // Re-number remaining steps sequentially
        $remainingSteps = $workflow->steps()->orderBy('step_order')->get();
        foreach ($remainingSteps as $index => $s) {
            $s->update(['step_order' => $index + 1]);
        }

        AuditLog::log(
            action: 'DELETE_WORKFLOW_STEP',
            notes: "Menghapus tahapan '{$stepName}' dari workflow {$workflow->name}.",
            auditable: $workflow
        );

        return back()->with('success', "Tahapan '{$stepName}' berhasil dihapus.");
    }

    public function reassign(Request $request): RedirectResponse
    {
        $request->validate([
            'form_approval_id' => ['required', 'exists:form_approvals,id'],
            'new_verifier_id' => ['required', 'exists:users,id'],
            'reason' => ['required', 'string', 'min:5'],
        ]);

        $approval = FormApproval::findOrFail($request->input('form_approval_id'));
        $newVerifier = User::findOrFail($request->input('new_verifier_id'));

        try {
            $this->approvalService->reassignVerifier(
                $approval,
                $newVerifier,
                Auth::user(),
                $request->input('reason')
            );

            return back()->with('success', "Pejabat verifier berhasil dialihkan kepada {$newVerifier->name}.");
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
