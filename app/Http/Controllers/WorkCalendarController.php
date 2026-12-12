<?php

namespace App\Http\Controllers;

use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\WorkCalendarDate;
use App\Services\WorkCalendarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkCalendarController extends Controller
{
    public function __construct(
        protected WorkCalendarService $calendarService
    ) {}

    /**
     * Admin Work Calendar & Annual Leave Policy Configuration Dashboard.
     */
    public function adminIndex(Request $request): View
    {
        $this->authorizeAdminAccess();

        $year = $this->resolveYear($request->input('year'));
        $overview = $this->calendarService->getYearOverview($year);
        $categories = WorkCalendarDate::getCategories();
        $monthNames = WorkCalendarService::getMonthNames();

        return view('admin.work-calendar.index', compact(
            'year',
            'overview',
            'categories',
            'monthNames'
        ));
    }

    /**
     * Update default annual leave quota for a year.
     */
    public function updateQuota(Request $request): RedirectResponse
    {
        $this->authorizeAdminAccess();

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2099',
            'default_quota' => 'required|integer|min:0|max:60',
            'notes' => 'nullable|string|max:500',
        ], [
            'default_quota.required' => 'Default jatah cuti tahunan wajib diisi.',
            'default_quota.min' => 'Default jatah cuti tidak boleh negatif.',
        ]);

        $year = (int) $validated['year'];
        $quota = (int) $validated['default_quota'];

        $this->calendarService->updateDefaultQuota(
            $year,
            $quota,
            $request->user(),
            $validated['notes'] ?? null
        );

        return redirect()
            ->route('admin.work-calendar.index', ['year' => $year])
            ->with('status', "Default jatah cuti tahunan tahun {$year} berhasil diperbarui menjadi {$quota} hari.");
    }

    /**
     * Activate or deactivate a specific month in the calendar.
     */
    public function toggleMonth(Request $request): RedirectResponse
    {
        $this->authorizeAdminAccess();

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2099',
            'month' => 'required|integer|min:1|max:12',
            'is_active' => 'required|boolean',
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $isActive = $request->boolean('is_active');

        $this->calendarService->setMonthActive($year, $month, $isActive, $request->user());

        $monthName = WorkCalendarService::getMonthNames()[$month] ?? (string) $month;
        $statusWord = $isActive ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.work-calendar.index', ['year' => $year])
            ->with('status', "Bulan {$monthName} {$year} berhasil {$statusWord}.");
    }

    /**
     * Save category & description for one or multiple selected dates.
     */
    public function saveDates(Request $request): RedirectResponse
    {
        $this->authorizeAdminAccess();

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2099',
            'dates' => 'nullable|array',
            'dates.*' => 'string',
            'dates_csv' => 'nullable|string',
            'category' => 'required|in:normal_workday,company_holiday,joint_leave_deduct,joint_leave_no_deduct',
            'title' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ], [
            'category.required' => 'Kategori tanggal wajib dipilih.',
        ]);

        $dates = $this->extractDatesFromRequest($request);
        if (empty($dates)) {
            return redirect()
                ->route('admin.work-calendar.index', ['year' => (int) $validated['year']])
                ->with('error', 'Pilih minimal satu tanggal pada kalender sebelum menyimpan pengaturan.');
        }

        $result = $this->calendarService->saveDateCategories(
            $dates,
            $validated['category'],
            $validated['title'] ?? null,
            $validated['notes'] ?? null,
            $request->user()
        );

        $catLabel = WorkCalendarDate::getCategoryLabelFor($validated['category']);

        return redirect()
            ->route('admin.work-calendar.index', ['year' => (int) $validated['year']])
            ->with('status', "Berhasil menyimpan pengaturan {$result['count']} tanggal sebagai '{$catLabel}'.");
    }

    /**
     * Delete custom date configuration(s) and revert to calendar default.
     */
    public function deleteDates(Request $request): RedirectResponse
    {
        $this->authorizeAdminAccess();

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2099',
            'dates' => 'nullable|array',
            'dates.*' => 'string',
            'dates_csv' => 'nullable|string',
        ]);

        $dates = $this->extractDatesFromRequest($request);
        if (empty($dates)) {
            return redirect()
                ->route('admin.work-calendar.index', ['year' => (int) $validated['year']])
                ->with('error', 'Pilih minimal satu tanggal yang ingin dihapus pengaturannya.');
        }

        $deletedCount = $this->calendarService->deleteDateCategories($dates, $request->user());

        $message = $deletedCount > 0
            ? "Berhasil menghapus pengaturan {$deletedCount} tanggal dan mengembalikannya ke default kalender."
            : 'Tanggal yang dipilih belum memiliki pengaturan khusus untuk dihapus.';

        return redirect()
            ->route('admin.work-calendar.index', ['year' => (int) $validated['year']])
            ->with('status', $message);
    }

    /**
     * API endpoint for live leave-day calculation on the FPC submission form.
     */
    public function calculateLeave(Request $request): JsonResponse
    {
        $startIso = FormSubmission::normalizeDateIso((string) $request->query('start_date', ''));
        $endIso = FormSubmission::normalizeDateIso((string) $request->query('end_date', ''));

        if ($startIso === null || $endIso === null) {
            return response()->json([
                'valid' => false,
                'counted_days' => 0,
                'total_calendar_days' => 0,
                'excluded_days' => 0,
                'excluded_details' => [],
            ]);
        }

        $calculation = $this->calendarService->calculateLeaveDays($startIso, $endIso);
        $leaveYear = (int) substr($startIso, 0, 4);
        $excludeId = $request->filled('exclude_submission_id')
            ? (int) $request->query('exclude_submission_id')
            : null;
        $breakdown = $request->user()->getAnnualLeaveBreakdown($leaveYear, $excludeId);

        return response()->json([
            'valid' => $endIso >= $startIso,
            'start_date' => $startIso,
            'end_date' => $endIso,
            'year' => $leaveYear,
            'calculation' => $calculation,
            'leave_breakdown' => $breakdown,
        ]);
    }

    /**
     * API endpoint returning calendar configuration for a specific year.
     */
    public function yearData(int $year): JsonResponse
    {
        if ($year < 2020 || $year > 2099) {
            abort(404);
        }

        return response()->json($this->calendarService->getClientCalculationPayload($year));
    }

    /**
     * Resolve target year dynamically from request or current year.
     */
    protected function resolveYear(mixed $rawYear): int
    {
        $year = is_numeric($rawYear) ? (int) $rawYear : (int) date('Y');

        if ($year < 2020 || $year > 2099) {
            return (int) date('Y');
        }

        return $year;
    }

    /**
     * Extract date strings from array or CSV form input.
     *
     * @return array<int, string>
     */
    protected function extractDatesFromRequest(Request $request): array
    {
        $dates = $request->input('dates', []);
        if (!is_array($dates)) {
            $dates = [];
        }

        if ($request->filled('dates_csv')) {
            $csvParts = explode(',', (string) $request->input('dates_csv'));
            $dates = array_merge($dates, $csvParts);
        }

        return array_values(array_filter(array_map(
            static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '',
            $dates
        )));
    }

    /**
     * Ensure only Admin IT, BOD, and HR with policy access can modify calendar settings.
     */
    protected function authorizeAdminAccess(): void
    {
        $user = auth()->user();
        if (!$user || !$user->canManageAnnualLeave()) {
            abort(403, 'Akses terbatas untuk Administrator IT, Board of Directors (BOD), dan Human Capital.');
        }
    }
}
