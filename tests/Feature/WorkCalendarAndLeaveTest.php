<?php

namespace Tests\Feature;

use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\User;
use App\Models\WorkCalendarDate;
use App\Models\WorkCalendarHistory;
use App\Models\WorkCalendarMonth;
use App\Services\WorkCalendarService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkCalendarAndLeaveTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $hr;
    protected User $employee;
    protected User $pengganti;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->hr = User::where('username', 'imelda.i')->firstOrFail();
        $this->employee = User::where('username', 'nuraini')->firstOrFail();
        $this->pengganti = User::where('username', 'ayunur')->firstOrFail();
    }

    public function test_initial_month_activation_only_december_2026_is_active_and_years_are_dynamic(): void
    {
        /** @var WorkCalendarService $service */
        $service = app(WorkCalendarService::class);

        $map2026 = $service->getActiveMonthsMap(2026);
        for ($m = 1; $m <= 11; $m++) {
            $this->assertFalse($map2026[$m], "Bulan {$m}/2026 harus nonaktif di awal");
        }
        $this->assertTrue($map2026[12], 'Desember 2026 harus aktif di awal');

        // Dynamic year 2027 & leap-year 2028
        $overview2027 = $service->getYearOverview(2027);
        $overview2028 = $service->getYearOverview(2028);

        $this->assertCount(12, $overview2027['months']);
        $this->assertEquals(28, $overview2027['months'][1]['days_in_month']); // Feb 2027
        $this->assertEquals(29, $overview2028['months'][1]['days_in_month']); // Feb 2028 leap year

        $map2027 = $service->getActiveMonthsMap(2027);
        foreach (range(1, 12) as $m) {
            $this->assertFalse($map2027[$m], "Bulan {$m}/2027 harus nonaktif sampai diaktifkan Admin");
        }
    }

    public function test_admin_can_toggle_months_update_quota_save_edit_delete_dates_and_log_history(): void
    {
        // Regular employee cannot access admin calendar endpoints
        $this->actingAs($this->employee)
            ->get(route('admin.work-calendar.index'))
            ->assertStatus(403);

        // Admin views 2027 calendar
        $this->actingAs($this->admin)
            ->get(route('admin.work-calendar.index', ['year' => 2027]))
            ->assertOk()
            ->assertSee('Manajemen Kalender Kerja & Pengaturan Cuti Tahun 2027', false);

        // Activate January and February 2027
        $this->actingAs($this->admin)->post(route('admin.work-calendar.months.toggle'), [
            'year' => 2027,
            'month' => 1,
            'is_active' => 1,
        ])->assertRedirect(route('admin.work-calendar.index', ['year' => 2027]));

        $this->actingAs($this->hr)->post(route('admin.work-calendar.months.toggle'), [
            'year' => 2027,
            'month' => 2,
            'is_active' => 1,
        ])->assertRedirect(route('admin.work-calendar.index', ['year' => 2027]));

        $this->assertDatabaseHas('work_calendar_months', [
            'year' => 2027,
            'month' => 1,
            'is_active' => 1,
        ]);

        // Bulk save multiple dates as company holiday
        $this->actingAs($this->admin)->post(route('admin.work-calendar.dates.save'), [
            'year' => 2027,
            'dates' => ['2027-01-01', '2027-01-05'],
            'category' => WorkCalendarDate::CATEGORY_COMPANY_HOLIDAY,
            'title' => 'Libur Awal Tahun & Isra Miraj',
            'notes' => 'SKB Nasional 2027',
        ])->assertRedirect(route('admin.work-calendar.index', ['year' => 2027]));

        $dateJan1 = WorkCalendarDate::whereDate('calendar_date', '2027-01-01')->first();
        $this->assertNotNull($dateJan1);
        $this->assertEquals(WorkCalendarDate::CATEGORY_COMPANY_HOLIDAY, $dateJan1->category);
        $this->assertEquals('Libur Awal Tahun & Isra Miraj', $dateJan1->title);

        // Update single date category & title
        $this->actingAs($this->admin)->post(route('admin.work-calendar.dates.save'), [
            'year' => 2027,
            'dates_csv' => '2027-02-05',
            'category' => WorkCalendarDate::CATEGORY_JOINT_LEAVE_DEDUCT,
            'title' => 'Cuti Imlek 2027',
        ])->assertRedirect(route('admin.work-calendar.index', ['year' => 2027]));

        $dateFeb5 = WorkCalendarDate::whereDate('calendar_date', '2027-02-05')->first();
        $this->assertNotNull($dateFeb5);
        $this->assertEquals(WorkCalendarDate::CATEGORY_JOINT_LEAVE_DEDUCT, $dateFeb5->category);

        // Delete date configuration
        $this->actingAs($this->admin)->post(route('admin.work-calendar.dates.delete'), [
            'year' => 2027,
            'dates_csv' => '2027-01-05',
        ])->assertRedirect(route('admin.work-calendar.index', ['year' => 2027]));

        $this->assertNull(WorkCalendarDate::whereDate('calendar_date', '2027-01-05')->first());

        // Update default quota
        $this->actingAs($this->admin)->post(route('admin.work-calendar.quota'), [
            'year' => 2027,
            'default_quota' => 14,
            'notes' => 'Kebijakan uji coba 14 hari',
        ])->assertRedirect(route('admin.work-calendar.index', ['year' => 2027]));

        $this->assertDatabaseHas('work_calendar_years', [
            'year' => 2027,
            'default_quota' => 14,
        ]);

        // Histories recorded
        $this->assertGreaterThanOrEqual(5, WorkCalendarHistory::where('year', 2027)->count());
    }

    public function test_collective_joint_leave_simulation_12_minus_5_equals_7_applies_to_all_employees(): void
    {
        /** @var WorkCalendarService $service */
        $service = app(WorkCalendarService::class);

        // Activate all months of 2027
        foreach (range(1, 12) as $m) {
            $service->setMonthActive(2027, $m, true, $this->admin);
        }

        // 5 days Cuti Bersama Memotong Cuti (matching PT SLI 2027 calendar)
        $service->saveDateCategories(
            ['2027-02-05', '2027-03-25', '2027-05-18', '2027-05-19', '2027-12-24'],
            WorkCalendarDate::CATEGORY_JOINT_LEAVE_DEDUCT,
            'Cuti Bersama Memotong Cuti',
            null,
            $this->admin
        );

        // 3 days Cuti Bersama Tidak Memotong Cuti
        $service->saveDateCategories(
            ['2027-03-09', '2027-03-12', '2027-03-15'],
            WorkCalendarDate::CATEGORY_JOINT_LEAVE_NO_DEDUCT,
            'Cuti Bersama Tidak Memotong',
            null,
            $this->admin
        );

        // 2 days Hari Libur Perusahaan
        $service->saveDateCategories(
            ['2027-01-01', '2027-08-17'],
            WorkCalendarDate::CATEGORY_COMPANY_HOLIDAY,
            'Hari Libur Perusahaan',
            null,
            $this->admin
        );

        $summary = $service->getYearSummary(2027);
        $this->assertEquals(12, $summary['default_quota']);
        $this->assertEquals(5, $summary['joint_leave_deduct_days']);
        $this->assertEquals(3, $summary['joint_leave_no_deduct_days']);
        $this->assertEquals(2, $summary['company_holiday_days']);
        $this->assertEquals(7, $summary['policy_remaining_quota']);

        // Collective policy applies identically to all employees without per-user manual entry
        $this->assertEquals(7, $this->employee->getAnnualLeaveQuota(2027));
        $this->assertEquals(7, $this->employee->getRemainingAnnualLeaveDays(2027));
        $this->assertEquals(7, $this->pengganti->getAnnualLeaveQuota(2027));
        $this->assertEquals(7, $this->pengganti->getRemainingAnnualLeaveDays(2027));
    }

    public function test_leave_application_excludes_weekends_company_holidays_joint_leave_and_handles_special_workdays(): void
    {
        /** @var WorkCalendarService $service */
        $service = app(WorkCalendarService::class);
        $service->setMonthActive(2027, 4, true, $this->admin);

        // Requirement 7 simulation:
        // April 5 (Mon) .. April 15 (Thu) 2027 = 11 calendar days total:
        // - April 10 (Sat) & April 11 (Sun) = 2 weekend days
        // - Mark April 7 (Wed) & April 8 (Thu) as company holidays = 2 company holiday days
        // - Remaining 7 weekdays = 7 counted leave days!
        $service->saveDateCategories(
            ['2027-04-07', '2027-04-08'],
            WorkCalendarDate::CATEGORY_COMPANY_HOLIDAY,
            'Libur Khusus Perusahaan',
            null,
            $this->admin
        );

        $calc = $service->calculateLeaveDays('2027-04-05', '2027-04-15');
        $this->assertEquals(11, $calc['total_calendar_days']);
        $this->assertEquals(4, $calc['excluded_days']);
        $this->assertEquals(2, $calc['excluded_weekend_days']);
        $this->assertEquals(2, $calc['excluded_company_holiday_days']);
        $this->assertEquals(7, $calc['counted_days']);

        // Boundary check: range ending exactly on a configured company holiday
        $boundaryCalc = $service->calculateLeaveDays('2027-04-08', '2027-04-08');
        $this->assertEquals(0, $boundaryCalc['counted_days']);
        $this->assertEquals(1, $boundaryCalc['excluded_company_holiday_days']);

        // Also test special workday exception on Saturday April 10, 2027
        $service->saveDateCategories(
            ['2027-04-10'],
            WorkCalendarDate::CATEGORY_NORMAL_WORKDAY,
            'Kerja Khusus Pengganti',
            null,
            $this->admin
        );
        $calcWithSpecialWorkday = $service->calculateLeaveDays('2027-04-05', '2027-04-15');
        $this->assertEquals(8, $calcWithSpecialWorkday['counted_days']);

        // Revert Saturday back to default weekend
        $service->deleteDateCategories(['2027-04-10'], $this->admin);

        // Submit FPC via form endpoint and verify server-side calculation & no double deduction with joint_leave_deduct
        $service->setMonthActive(2027, 2, true, $this->admin);
        $service->saveDateCategories(
            ['2027-02-05'],
            WorkCalendarDate::CATEGORY_JOINT_LEAVE_DEDUCT,
            'Cuti Bersama Imlek',
            null,
            $this->admin
        );
        // Employee quota is now 12 - 1 = 11 days.
        // Employee applies personal leave Feb 4 (Thu) .. Feb 7 (Sun):
        // - Feb 4 (Thu): 1 counted day
        // - Feb 5 (Fri): joint_leave_deduct -> excluded (already deducted collectively, no double deduction!)
        // - Feb 6 (Sat) & Feb 7 (Sun): weekend -> excluded
        $formFpc = FormType::where('code', 'FPC')->firstOrFail();

        $this->actingAs($this->employee)->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Februari 2027',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '04/02/2027',
            'tanggal_selesai' => '07/02/2027',
            'pegawai_pengganti' => $this->pengganti->id,
            'alasan_cuti' => 'Keperluan pribadi',
            'no_telepon' => '08123456789',
        ])->assertRedirect();

        $submission = FormSubmission::where('user_id', $this->employee->id)->latest('id')->firstOrFail();
        $this->assertEquals('1', $submission->getValue('jumlah_hari'));
        $this->assertEquals('10', $submission->getValue('sisa_cuti'));
        $this->assertEquals(1, $this->employee->fresh()->getUsedAnnualLeaveDays(2027));
        $this->assertEquals(10, $this->employee->fresh()->getRemainingAnnualLeaveDays(2027));

        // Immutability check (Requirement 11): changing calendar later must NOT mutate existing submission's jumlah_hari
        $service->saveDateCategories(
            ['2027-02-04'],
            WorkCalendarDate::CATEGORY_COMPANY_HOLIDAY,
            'Libur Mendadak Setelah Pengajuan',
            null,
            $this->admin
        );
        $submission->refresh();
        $this->assertEquals('1', $submission->getValue('jumlah_hari'));
    }

    public function test_employee_can_view_work_calendar_and_calculate_leave_api(): void
    {
        /** @var WorkCalendarService $service */
        $service = app(WorkCalendarService::class);
        $service->setMonthActive(2027, 5, true, $this->admin);
        $service->saveDateCategories(
            ['2027-05-18', '2027-05-19'],
            WorkCalendarDate::CATEGORY_JOINT_LEAVE_DEDUCT,
            'Cuti Bersama Mei',
            null,
            $this->admin
        );

        $res = $this->actingAs($this->employee)
            ->get(route('dashboard'));

        $res->assertOk()
            ->assertSee('Jatah Cuti (')
            ->assertSee('Hari Libur yang Memotong Jatah Cuti')
            ->assertSee('Jatah Cuti Tersedia')
            ->assertSee('Cuti Pribadi yang Sudah Terpakai')
            ->assertDontSee('-2 Hari');

        $apiRes = $this->actingAs($this->employee)
            ->getJson(route('work-calendar.calculate-leave', [
                'start_date' => '2027-05-17',
                'end_date' => '2027-05-21',
            ]));

        $apiRes->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('calculation.total_calendar_days', 5)
            ->assertJsonPath('calculation.excluded_joint_leave_deduct_days', 2)
            ->assertJsonPath('calculation.counted_days', 3)
            ->assertJsonPath('leave_breakdown.default_quota', 12)
            ->assertJsonPath('leave_breakdown.joint_leave_deduct', 2)
            ->assertJsonPath('leave_breakdown.policy_quota', 10);
    }

    public function test_form_izin_fpi_calculates_workdays_and_does_not_deduct_annual_leave_balance(): void
    {
        $fpi = \App\Models\FormType::where('code', 'FPI')->firstOrFail();

        /** @var WorkCalendarService $service */
        $service = app(WorkCalendarService::class);
        $service->setMonthActive(2027, 6, true, $this->admin);
        $service->saveDateCategories(
            ['2027-06-08'],
            WorkCalendarDate::CATEGORY_COMPANY_HOLIDAY,
            'Libur Uji Juni',
            null,
            $this->admin
        );

        // Form catalog places FPC, FPI, and FIMP side-by-side in the top row
        $catalogHtml = $this->actingAs($this->employee)
            ->get(route('submissions.create'))
            ->assertOk()
            ->getContent();
        $posFpc = strpos($catalogHtml, 'Form Pengajuan Cuti');
        $posFpi = strpos($catalogHtml, 'Form Pengajuan Izin');
        $posFimp = strpos($catalogHtml, 'Formulir Izin Meninggalkan Pekerjaan');
        $posFlh = strpos($catalogHtml, 'Formulir Lembur Harian');
        $this->assertNotFalse($posFpc);
        $this->assertNotFalse($posFpi);
        $this->assertNotFalse($posFimp);
        $this->assertNotFalse($posFlh);
        $this->assertTrue($posFpc < $posFpi && $posFpi < $posFimp && $posFimp < $posFlh);

        // Form renders FPI Potong Gaji notice without Annual Leave quota card
        $this->actingAs($this->employee)
            ->get(route('forms.apply', $fpi->id))
            ->assertOk()
            ->assertSee('Tidak Mengurangi Saldo Cuti')
            ->assertDontSee('Informasi Hak & Kuota Cuti Karyawan');

        $before = $this->employee->getAnnualLeaveBreakdown(2027);

        // Mon 2027-06-07 .. Fri 2027-06-11 = 5 days, minus 1 company holiday (2027-06-08) = 4 workdays
        $this->actingAs($this->employee)
            ->post(route('forms.submit', $fpi->id), [
                'action' => 'submit',
                'submission_title' => 'Izin Keperluan Keluarga (Jatah Cuti Habis)',
                'jenis_izin' => 'jatah_cuti_habis',
                'tanggal_mulai' => '2027-06-07',
                'tanggal_selesai' => '2027-06-11',
                'jumlah_hari' => 5, // server recalculates to 4 based on WorkCalendar
                'no_telepon' => '081234567890',
                'pegawai_pengganti' => $this->pengganti->id,
                'alasan_izin' => 'Mengurus keperluan keluarga karena jatah cuti tahunan sudah habis.',
            ])
            ->assertRedirect();

        $submission = FormSubmission::where('user_id', $this->employee->id)
            ->where('form_type_id', $fpi->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertEquals('4', $submission->getValue('jumlah_hari'));
        $this->assertNull($submission->getValue('sisa_cuti'));
        $this->assertEquals(3, $submission->approvals()->count());

        // Replacement employee sees FPI handover in inbox
        $this->actingAs($this->pengganti)
            ->get(route('verifier.handover'))
            ->assertOk()
            ->assertSee($submission->document_number);

        // Verify annual leave balance did NOT change at all
        $after = $this->employee->getAnnualLeaveBreakdown(2027);
        $this->assertSame($before['used'], $after['used']);
        $this->assertSame($before['remaining'], $after['remaining']);

        // PDF stream & HTML render FPI official layout cleanly
        $html = app(\App\Services\PdfService::class)->renderHtml($submission);
        $this->assertStringContainsString('FORMULIR PERMOHONAN IZIN KARYAWAN (POTONG GAJI)', $html);
        $this->assertStringContainsString('Terhitung Potong Gaji', $html);

        $pdfRes = $this->actingAs($this->employee)
            ->get(route('submissions.pdf-stream', $submission->id));
        $pdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());
    }

    public function test_leave_balance_is_fully_restored_when_rejected_or_cancelled_before_full_approval(): void
    {
        /** @var WorkCalendarService $service */
        $service = app(WorkCalendarService::class);
        $service->setMonthActive(2027, 7, true, $this->admin);

        $formFpc = FormType::where('code', 'FPC')->firstOrFail();
        $approvalService = app(\App\Services\ApprovalService::class);

        $initialRemaining = $this->employee->getRemainingAnnualLeaveDays(2027);

        // 1. Submit 3-day leave (2027-07-05 .. 2027-07-07)
        $this->actingAs($this->employee)->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Uji Pengembalian Saldo Saat Batal/Ditolak',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2027-07-05',
            'tanggal_selesai' => '2027-07-07',
            'pegawai_pengganti' => $this->pengganti->id,
            'alasan_cuti' => 'Keperluan keluarga',
            'no_telepon' => '081234567890',
        ])->assertRedirect();

        $sub1 = FormSubmission::where('user_id', $this->employee->id)->latest('id')->firstOrFail();
        $this->assertEquals(3, (int) $sub1->getValue('jumlah_hari'));
        $this->assertEquals($initialRemaining - 3, $this->employee->fresh()->getRemainingAnnualLeaveDays(2027));

        // Step 1 (Pengganti) approves -> still in review, NOT yet approved by all
        $approvalService->approve($sub1->fresh(), $this->pengganti, 'Siap backup');
        $sub1->refresh();
        $this->assertEquals(FormSubmission::STATUS_IN_REVIEW, $sub1->status);
        $this->assertEquals($initialRemaining - 3, $this->employee->fresh()->getRemainingAnnualLeaveDays(2027));

        // Submitter cancels (voids) while not yet approved by all -> balance MUST restore by 3
        $this->actingAs($this->employee)->post(route('submissions.void', $sub1->id), [
            'void_reason' => 'Rencana cuti dibatalkan oleh pemohon sebelum seluruh pihak menyetujui.',
        ])->assertRedirect(route('submissions.show', $sub1->id));

        $sub1->refresh();
        $this->assertEquals(FormSubmission::STATUS_VOID, $sub1->status);
        $this->assertEquals($initialRemaining, $this->employee->fresh()->getRemainingAnnualLeaveDays(2027));
        $this->assertEquals(0, $this->employee->fresh()->getUsedAnnualLeaveDays(2027));

        // 2. Submit another 2-day leave (2027-07-12 .. 2027-07-13), approved by Step 1 & Step 2, then REJECTED at Step 3 (HR)
        $this->actingAs($this->employee)->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Uji Pengembalian Saldo Saat Ditolak HR',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2027-07-12',
            'tanggal_selesai' => '2027-07-13',
            'pegawai_pengganti' => $this->pengganti->id,
            'alasan_cuti' => 'Keperluan pribadi',
            'no_telepon' => '081234567890',
        ])->assertRedirect();

        $sub2 = FormSubmission::where('user_id', $this->employee->id)->latest('id')->firstOrFail();
        $this->assertEquals($initialRemaining - 2, $this->employee->fresh()->getRemainingAnnualLeaveDays(2027));

        $approvals2 = $sub2->approvals()->orderBy('step_order')->get();
        $approvalService->approve($sub2->fresh(), User::findOrFail($approvals2[0]->user_id), 'OK');
        $approvalService->approve($sub2->fresh(), User::findOrFail($approvals2[1]->user_id), 'OK');
        $approvalService->reject($sub2->fresh(), User::findOrFail($approvals2[2]->user_id), 'Bentrok jadwal audit.');

        $sub2->refresh();
        $this->assertEquals(FormSubmission::STATUS_REJECTED, $sub2->status);
        $this->assertEquals($initialRemaining, $this->employee->fresh()->getRemainingAnnualLeaveDays(2027));
        $this->assertEquals(0, $this->employee->fresh()->getUsedAnnualLeaveDays(2027));
    }
}
