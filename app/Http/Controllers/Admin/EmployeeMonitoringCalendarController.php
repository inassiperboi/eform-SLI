<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Division;
use App\Services\EmployeeMonitoringCalendarService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeMonitoringCalendarController extends Controller
{
    public function __construct(
        protected EmployeeMonitoringCalendarService $calendarService
    ) {}

    public function index(Request $request): View
    {
        if (!auth()->user()?->isAdmin()) {
            abort(403, 'Hanya Administrator yang memiliki akses ke Kalender Monitoring Pegawai.');
        }

        $now = now('Asia/Jakarta');
        $year = (int) $request->query('year', (int) $now->format('Y'));
        $month = (int) $request->query('month', (int) $now->format('n'));

        if ($year < 2020 || $year > 2100) {
            $year = (int) $now->format('Y');
        }
        if ($month < 1 || $month > 12) {
            $month = (int) $now->format('n');
        }

        $filters = [
            'search' => $request->query('search', ''),
            'division_id' => $request->query('division_id', ''),
            'department_id' => $request->query('department_id', ''),
            'category' => $request->query('category', ''),
            'status' => $request->query('status', ''),
        ];

        $calendarData = $this->calendarService->getMonthlyCalendarData($year, $month, $filters);

        $currentDate = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta');
        $prevDate = $currentDate->copy()->subMonth();
        $nextDate = $currentDate->copy()->addMonth();

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $monthLabel = ($monthNames[$month] ?? '') . ' ' . $year;

        $divisions = Division::orderBy('name')->get(['id', 'name']);
        $departments = Department::orderBy('name')->get(['id', 'name', 'division_id']);

        return view('admin.monitoring-calendar.index', [
            'year' => $year,
            'month' => $month,
            'monthLabel' => $monthLabel,
            'prevMonth' => ['year' => (int) $prevDate->format('Y'), 'month' => (int) $prevDate->format('n')],
            'nextMonth' => ['year' => (int) $nextDate->format('Y'), 'month' => (int) $nextDate->format('n')],
            'todayYear' => (int) $now->format('Y'),
            'todayMonth' => (int) $now->format('n'),
            'weeks' => $calendarData['weeks'],
            'summary' => $calendarData['summary'],
            'filters' => $filters,
            'divisions' => $divisions,
            'departments' => $departments,
        ]);
    }
}
