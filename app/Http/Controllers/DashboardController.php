<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Division;
use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\Position;
use App\Models\SliNotification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();

        // 1. Employee statistics (for logged in user)
        $userSubmissionsQuery = FormSubmission::where('user_id', $user->id);
        $employeeStats = [
            'total_submissions' => (clone $userSubmissionsQuery)->where('status', '!=', FormSubmission::STATUS_DRAFT)->count(),
            'total_drafts' => (clone $userSubmissionsQuery)->where('status', FormSubmission::STATUS_DRAFT)->count(),
            'waiting_approval' => (clone $userSubmissionsQuery)->whereIn('status', [FormSubmission::STATUS_SUBMITTED, FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])->count(),
            'approved' => (clone $userSubmissionsQuery)->whereIn('status', [FormSubmission::STATUS_APPROVED, FormSubmission::STATUS_COMPLETED])->count(),
            'rejected' => (clone $userSubmissionsQuery)->where('status', FormSubmission::STATUS_REJECTED)->count(),
        ];

        $recentSubmissions = FormSubmission::with(['formType', 'currentApproval', 'representedEmployee'])
            ->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhere('created_by_user_id', $user->id);
            })
            ->latest()
            ->take(6)
            ->get();

        $availableForms = FormType::where('is_active', true)
            ->withCount('fields')
            ->orderBy('name')
            ->get();

        $recentNotifications = SliNotification::where('user_id', $user->id)
            ->latest()
            ->take(5)
            ->get();

        $leaveBreakdown = $user->getAnnualLeaveBreakdown((int) date('Y'));

        // 2. Verifier statistics (if user has approval tasks)
        $pendingApprovalsCount = FormApproval::where('user_id', $user->id)
            ->where('status', FormApproval::STATUS_IN_REVIEW)
            ->whereHas('submission', function ($q) {
                $q->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])
                    ->whereColumn('form_submissions.current_step_order', 'form_approvals.step_order');
            })
            ->count();

        $completedApprovalsCount = FormApproval::where('user_id', $user->id)
            ->whereIn('status', [FormApproval::STATUS_APPROVED, FormApproval::STATUS_REJECTED])
            ->count();

        $pendingApprovals = FormApproval::with(['submission.formType', 'submission.user'])
            ->where('user_id', $user->id)
            ->where('status', FormApproval::STATUS_IN_REVIEW)
            ->whereHas('submission', function ($q) {
                $q->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])
                    ->whereColumn('form_submissions.current_step_order', 'form_approvals.step_order');
            })
            ->latest('received_at')
            ->take(5)
            ->get();

        // 3. Administrator statistics (for Admin & Super Admin)
        $adminStats = [];
        $statsByDivision = [];
        $statsByFormType = [];
        $recentAuditLogs = [];

        if ($user->isAdmin()) {
            $adminStats = [
                'total_users' => User::where('is_active', true)->count(),
                'total_divisions' => Division::where('is_active', true)->count(),
                'total_departments' => Department::where('is_active', true)->count(),
                'total_positions' => Position::where('is_active', true)->count(),
                'total_form_types' => FormType::where('is_active', true)->count(),
                'total_all_submissions' => FormSubmission::count(),
                'total_waiting' => FormSubmission::whereIn('status', [FormSubmission::STATUS_SUBMITTED, FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])->count(),
                'total_approved' => FormSubmission::whereIn('status', [FormSubmission::STATUS_APPROVED, FormSubmission::STATUS_COMPLETED])->count(),
                'total_rejected' => FormSubmission::where('status', FormSubmission::STATUS_REJECTED)->count(),
            ];

            $statsByDivision = Division::withCount('users')
                ->withCount(['departments'])
                ->get();

            $statsByFormType = FormType::withCount('submissions')
                ->get();

            $recentAuditLogs = AuditLog::with('user')
                ->latest()
                ->take(8)
                ->get();
        }

        return view('dashboard.index', compact(
            'employeeStats',
            'leaveBreakdown',
            'recentSubmissions',
            'availableForms',
            'recentNotifications',
            'pendingApprovalsCount',
            'completedApprovalsCount',
            'pendingApprovals',
            'adminStats',
            'statsByDivision',
            'statsByFormType',
            'recentAuditLogs'
        ));
    }
}
