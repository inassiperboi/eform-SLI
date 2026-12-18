<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Division;
use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\Position;
use App\Models\User;
use App\Services\EmployeeMonitoringCalendarService;
use App\Services\SubmissionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeMonitoringCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $employee;
    protected User $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['Administrator', 'Super Administrator']))->firstOrFail();
        $this->employee = User::whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Administrator', 'Super Administrator']))
            ->where('is_active', true)
            ->firstOrFail();
        $this->otherEmployee = User::whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Administrator', 'Super Administrator']))
            ->where('id', '!=', $this->employee->id)
            ->where('is_active', true)
            ->firstOrFail();
    }

    public function test_only_admin_can_access_monitoring_calendar_and_sidebar_menu(): void
    {
        $this->actingAs($this->employee)
            ->get(route('admin.monitoring.calendar'))
            ->assertForbidden();

        $this->actingAs($this->employee)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertDontSee('Kalender Monitoring Pegawai');

        $this->actingAs($this->admin)
            ->get(route('admin.monitoring.calendar'))
            ->assertOk()
            ->assertSee('Kalender Monitoring Pegawai')
            ->assertSee('Bulan Sebelumnya')
            ->assertSee('Bulan Berikutnya')
            ->assertSee('Hari Ini');
    }

    public function test_calendar_uses_execution_dates_not_submission_date_and_supports_filters_and_overflow(): void
    {
        $submissionService = app(SubmissionService::class);
        $calendarService = app(EmployeeMonitoringCalendarService::class);

        $fpc = FormType::where('code', 'FPC')->firstOrFail();
        $fbpd = FormType::where('code', 'FBPD')->firstOrFail();
        $fimp = FormType::where('code', 'FIMP')->firstOrFail();

        $sameDivPeer = User::where('division_id', $this->employee->division_id)
            ->where('id', '!=', $this->employee->id)
            ->where('is_active', true)
            ->first() ?? $this->otherEmployee;

        // 1. Cuti submitted on 2026-12-18, execution 22-24 Dec 2026
        $cutiSub = $submissionService->submit($this->employee, $fpc, [
            'tanggal_mulai' => '22/12/2026',
            'tanggal_selesai' => '24/12/2026',
            'alasan_cuti' => 'Cuti keluarga akhir tahun',
            'pegawai_pengganti' => $sameDivPeer->id,
        ], null, 'Cuti Desember');
        $cutiSub->forceFill(['submitted_at' => '2026-12-18 09:00:00', 'created_at' => '2026-12-18 09:00:00'])->save();

        // 2. Perdin execution 28-29 Dec 2026
        $perdinSub = $submissionService->submit($this->otherEmployee, $fbpd, [
            'wilayah_dinas' => 'dalam_negeri',
            'tempat_tujuan' => 'Makassar',
            'uraian_tugas' => 'Kunjungan Proyek Makassar',
            'tanggal_berangkat' => '28/12/2026',
            'tanggal_kembali' => '29/12/2026',
            'transportasi' => ['pesawat'],
            'penginapan' => ['hotel'],
            'persetujuan_ketentuan_fbpd' => ['setuju'],
            'persetujuan_ketentuan_fbpd_required' => '1',
        ], null, 'Perdin Makassar');

        // 3. Izin FIMP on 2026-12-15 (marked rejected to test inactive history distinction)
        $izinSub = $submissionService->submit($this->employee, $fimp, [
            'tanggal_izin' => '15/12/2026',
            'jam_mulai' => '09:00',
            'jam_selesai' => '12:00',
            'keperluan' => 'Urusan keluarga mendadak',
        ], null, 'Izin 15 Des');
        $izinSub->update(['status' => FormSubmission::STATUS_REJECTED]);

        // Verify execution dates ONLY (never 2026-12-18 for cutiSub)
        $data = $calendarService->getMonthlyCalendarData(2026, 12);
        $eventsByDate = $data['events_by_date'];

        $this->assertArrayNotHasKey('2026-12-18', $eventsByDate);
        foreach (['2026-12-22', '2026-12-23', '2026-12-24'] as $d) {
            $this->assertArrayHasKey($d, $eventsByDate);
            $this->assertCount(1, $eventsByDate[$d]); // No duplication even with multiple approvals
            $this->assertEquals('cuti', $eventsByDate[$d][0]['category_key']);
            $this->assertEquals($this->employee->name, $eventsByDate[$d][0]['employee_name']);
        }

        foreach (['2026-12-28', '2026-12-29'] as $d) {
            $this->assertArrayHasKey($d, $eventsByDate);
            $this->assertEquals('perdin', $eventsByDate[$d][0]['category_key']);
            $this->assertEquals('Makassar', $eventsByDate[$d][0]['extra_info'][0]['value']);
        }

        $this->assertArrayHasKey('2026-12-15', $eventsByDate);
        $this->assertTrue($eventsByDate['2026-12-15'][0]['is_inactive_history']);
        $this->assertEquals('Ditolak', $eventsByDate['2026-12-15'][0]['status_label']);

        // Combined filters: search + category
        $filtered = $calendarService->getMonthlyCalendarData(2026, 12, [
            'search' => $this->otherEmployee->name,
            'category' => 'perdin',
        ]);
        $this->assertEquals(1, $filtered['summary']['total_submissions']);
        $this->assertEquals(1, $filtered['summary']['perdin']);
        $this->assertEquals(0, $filtered['summary']['cuti']);

        // Overflow "+N lainnya" when > 3 events on the same day (2026-12-22)
        for ($i = 1; $i <= 3; $i++) {
            $submissionService->submit($this->otherEmployee, $fimp, [
                'tanggal_izin' => '22/12/2026',
                'jam_mulai' => '10:00',
                'jam_selesai' => '11:00',
                'keperluan' => "Izin tambahan {$i}",
            ], null, "Izin Tambahan {$i}");
        }

        $this->actingAs($this->admin)
            ->get(route('admin.monitoring.calendar', ['year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('+1 lainnya')
            ->assertSee($this->employee->name)
            ->assertSee($this->otherEmployee->name);
    }
}
