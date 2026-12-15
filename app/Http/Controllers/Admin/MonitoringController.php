<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonitoringController extends Controller
{
    public function allSubmissions(Request $request): View
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $divisionId = $request->query('division_id');
        $formTypeId = $request->query('form_type_id');

        $query = FormSubmission::with(['formType', 'user', 'currentApproval', 'hcConfirmation']);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('submitter_name', 'like', "%{$search}%");
            });
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($divisionId) {
            $query->where('submitter_division_id', $divisionId);
        }

        if ($formTypeId) {
            $query->where('form_type_id', $formTypeId);
        }

        $submissions = $query->latest()->paginate(15)->withQueryString();
        $divisions = Division::where('is_active', true)->orderBy('name')->get();
        $formTypes = FormType::where('is_active', true)->orderBy('name')->get();

        return view('admin.monitoring.submissions', compact(
            'submissions',
            'divisions',
            'formTypes',
            'search',
            'status',
            'divisionId',
            'formTypeId'
        ));
    }

    public function approvalMonitoring(Request $request): View
    {
        // Monitor all documents actively in approval queue (waiting_approval or in_review)
        $query = FormSubmission::with(['formType', 'user', 'currentApproval.user', 'approvals'])
            ->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW]);

        $search = $request->query('search');
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('submitter_name', 'like', "%{$search}%");
            });
        }

        $pendingSubmissions = $query->latest('submitted_at')->paginate(15)->withQueryString();

        return view('admin.monitoring.approvals', compact('pendingSubmissions', 'search'));
    }

    public function settings(): View
    {
        $settings = SystemSetting::all();
        return view('admin.settings.index', compact('settings'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->except(['_token']);
        foreach ($data as $key => $val) {
            SystemSetting::set($key, $val);
        }

        return back()->with('success', 'Pengaturan sistem SLI DMS berhasil disimpan.');
    }
}
