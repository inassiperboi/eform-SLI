<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Division;
use App\Models\LeaveAdjustmentHistory;
use App\Models\User;
use App\Services\AnnualLeaveService;
use App\Services\WorkCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnualLeaveController extends Controller
{
    public function __construct(
        protected AnnualLeaveService $leaveService,
        protected WorkCalendarService $calendarService
    ) {}

    /**
     * Display the main annual leave management dashboard.
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        $this->authorizeAccess();

        $year = (int) $request->input('year', date('Y'));
        $tab = (string) $request->input('tab', 'employees');

        $filters = [
            'search' => $request->input('search'),
            'division_id' => $request->input('division_id'),
            'department_id' => $request->input('department_id'),
            'action_type' => $request->input('action_type'),
            'year' => $year,
        ];

        $stats = $this->leaveService->getQuickStats($year);
        $employees = $this->leaveService->getEmployeeLeaveData($year, $filters, 15);
        $histories = $this->leaveService->getHistories($filters, 15);

        $divisions = Division::orderBy('name')->get();
        $departments = Department::orderBy('name')->get();
        $actionTypes = LeaveAdjustmentHistory::getActionTypes();
        $calendarSummary = $this->calendarService->getYearSummary($year);

        return view('admin.annual-leaves.index', compact(
            'year',
            'tab',
            'filters',
            'stats',
            'employees',
            'histories',
            'divisions',
            'departments',
            'actionTypes',
            'calendarSummary'
        ));
    }

    /**
     * Global adjustment for all active employees.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function adjustGlobal(Request $request): RedirectResponse
    {
        $this->authorizeAccess();

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2099',
            'action_type' => 'required|in:add,deduct,set,reset',
            'days' => 'required|integer|min:0',
            'reason' => 'required|string|max:500',
            'allow_negative' => 'nullable|boolean',
        ], [
            'reason.required' => 'Keterangan atau alasan perubahan wajib diisi.',
            'days.min' => 'Jumlah hari tidak boleh kurang dari 0.',
        ]);

        $allowNegative = $request->boolean('allow_negative');

        $result = $this->leaveService->adjustGlobal(
            $validated['year'],
            $validated['action_type'],
            $validated['days'],
            $validated['reason'],
            $request->user(),
            $allowNegative
        );

        if (!$result['success']) {
            return redirect()
                ->route('admin.annual-leaves.index', ['year' => $validated['year'], 'tab' => 'employees'])
                ->with('error', $result['message']);
        }

        return redirect()
            ->route('admin.annual-leaves.index', ['year' => $validated['year'], 'tab' => 'employees'])
            ->with('status', $result['message']);
    }

    /**
     * Adjustment for selected individual employees.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function adjustSelected(Request $request): RedirectResponse
    {
        $this->authorizeAccess();

        $validated = $request->validate([
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'required|integer|exists:users,id',
            'year' => 'required|integer|min:2020|max:2099',
            'action_type' => 'required|in:add,deduct,set,reset',
            'days' => 'required|integer|min:0',
            'reason' => 'required|string|max:500',
            'allow_negative' => 'nullable|boolean',
        ], [
            'user_ids.required' => 'Pilih minimal satu pegawai untuk dilakukan penyesuaian cuti.',
            'reason.required' => 'Keterangan atau alasan perubahan wajib diisi.',
            'days.min' => 'Jumlah hari tidak boleh kurang dari 0.',
        ]);

        $allowNegative = $request->boolean('allow_negative');

        $result = $this->leaveService->adjustSelected(
            $validated['user_ids'],
            $validated['year'],
            $validated['action_type'],
            $validated['days'],
            $validated['reason'],
            $request->user(),
            $allowNegative
        );

        if (!$result['success']) {
            return redirect()
                ->route('admin.annual-leaves.index', ['year' => $validated['year'], 'tab' => 'employees'])
                ->with('error', $result['message']);
        }

        return redirect()
            ->route('admin.annual-leaves.index', ['year' => $validated['year'], 'tab' => 'employees'])
            ->with('status', $result['message']);
    }

    /**
     * Mass holiday deduction (e.g. Idulfitri / Cuti Bersama Perusahaan).
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function massHoliday(Request $request): RedirectResponse
    {
        $this->authorizeAccess();

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2099',
            'holiday_name' => 'required|string|max:255',
            'days' => 'required|integer|min:1|max:30',
            'target_scope' => 'required|in:all,division,selected',
            'division_id' => 'nullable|required_if:target_scope,division|exists:divisions,id',
            'selected_user_ids' => 'nullable|array',
            'selected_user_ids.*' => 'integer|exists:users,id',
            'deduct_quota' => 'nullable|boolean',
            'allow_negative' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ], [
            'holiday_name.required' => 'Nama libur bersama atau kebijakan perusahaan wajib diisi.',
            'days.min' => 'Jumlah hari libur minimal 1 hari.',
        ]);

        $deductQuota = $request->boolean('deduct_quota', true);
        $allowNegative = $request->boolean('allow_negative', false);

        $result = $this->leaveService->applyMassHoliday(
            $validated['year'],
            $validated['holiday_name'],
            $validated['days'],
            $validated['target_scope'],
            $validated['division_id'] ?? null,
            $validated['selected_user_ids'] ?? [],
            $request->user(),
            $deductQuota,
            $allowNegative,
            $validated['notes'] ?? null
        );

        if (!$result['success']) {
            return redirect()
                ->route('admin.annual-leaves.index', ['year' => $validated['year'], 'tab' => 'mass_holiday'])
                ->with('error', $result['message']);
        }

        return redirect()
            ->route('admin.annual-leaves.index', ['year' => $validated['year'], 'tab' => 'mass_holiday'])
            ->with('status', $result['message']);
    }

    /**
     * Export annual leave report to CSV.
     *
     * @param Request $request
     * @return StreamedResponse
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorizeAccess();

        $year = (int) $request->input('year', date('Y'));
        $users = User::query()
            ->where('is_active', true)
            ->with(['division', 'department', 'position', 'annualLeaves' => fn($q) => $q->where('year', $year)])
            ->orderBy('name')
            ->get();

        $fileName = "Rekapitulasi_Cuti_Tahunan_SLI_{$year}.csv";

        return response()->streamDownload(function () use ($users, $year) {
            $handle = fopen('php://output', 'w');
            // BOM for UTF-8 Excel compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($handle, [
                'NIP',
                'Nama Pegawai',
                'Divisi',
                'Departemen',
                'Jabatan',
                'Tahun',
                'Jatah Kuota (Hari)',
                'Cuti Terpakai (Hari)',
                'Sisa Cuti (Hari)',
                'Keterangan Penyesuaian Terakhir',
            ]);

            foreach ($users as $user) {
                $quota = $user->getAnnualLeaveQuota($year);
                $used = $user->getUsedAnnualLeaveDays($year);
                $remaining = $user->getRemainingAnnualLeaveDays($year);
                $leaveRecord = $user->annualLeaves->first();

                fputcsv($handle, [
                    $user->employee_id ?: '-',
                    $user->name,
                    $user->division?->name ?: '-',
                    $user->department?->name ?: '-',
                    $user->position?->name ?: '-',
                    $year,
                    $quota,
                    $used,
                    $remaining,
                    $leaveRecord?->notes ?: '-',
                ]);
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    /**
     * Ensure only Admin IT, BOD, and HR can access this controller.
     *
     * @return void
     */
    protected function authorizeAccess(): void
    {
        $user = auth()->user();
        if (!$user || !$user->canManageAnnualLeave()) {
            abort(403, 'Akses terbatas untuk Administrator IT, Board of Directors (BOD), dan Human Capital.');
        }
    }
}
