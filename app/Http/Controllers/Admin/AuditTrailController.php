<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\FormSubmission;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditTrailController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $action = $request->query('action');
        $rawDateFrom = $request->query('date_from');
        $rawDateTo = $request->query('date_to');
        $dateFromIso = FormSubmission::normalizeDateIso(is_string($rawDateFrom) ? $rawDateFrom : null);
        $dateToIso = FormSubmission::normalizeDateIso(is_string($rawDateTo) ? $rawDateTo : null);
        $dateFrom = $dateFromIso ? FormSubmission::formatDateDisplay($dateFromIso, '') : $rawDateFrom;
        $dateTo = $dateToIso ? FormSubmission::formatDateDisplay($dateToIso, '') : $rawDateTo;

        $query = AuditLog::with('user');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('user_name', 'like', "%{$search}%")
                    ->orWhere('user_nip', 'like', "%{$search}%")
                    ->orWhere('document_number', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%");
            });
        }

        if ($action) {
            $query->where('action', $action);
        }

        if ($dateFromIso) {
            $query->whereDate('created_at', '>=', $dateFromIso);
        }

        if ($dateToIso) {
            $query->whereDate('created_at', '<=', $dateToIso);
        }

        $auditLogs = $query->latest()->paginate(20)->withQueryString();

        $actionTypes = AuditLog::select('action')->distinct()->pluck('action');

        return view('admin.audit.index', compact('auditLogs', 'actionTypes', 'search', 'action', 'dateFrom', 'dateTo', 'dateFromIso', 'dateToIso'));
    }
}
