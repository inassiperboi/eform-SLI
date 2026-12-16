<?php

namespace Tests\Feature;

use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\HcDocumentConfirmation;
use App\Models\User;
use App\Services\PdfService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HcDocumentConfirmationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $employee;
    protected User $hcStaff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('username', 'admin')->first()
            ?? User::factory()->create(['username' => 'admin', 'role' => 'admin']);

        $this->employee = User::where('id', '!=', $this->admin->id)->where('is_active', true)->first();

        $hcDept = \App\Models\Department::firstOrCreate(['name' => 'Human Capital - SLI']);

        $this->hcStaff = User::factory()->create([
            'name' => 'IMELDA INGKIRIWANG',
            'username' => 'imelda.hc',
            'employee_id' => '102030',
            'department_id' => $hcDept->id,
            'has_hc_access' => true,
        ]);
    }

    public function test_ui_shows_konfirmasi_ke_hc_without_parenthesis_rani(): void
    {
        $formType = FormType::where('code', 'FPD')->first();
        $submission = FormSubmission::create([
            'user_id' => $this->employee->id,
            'form_type_id' => $formType->id,
            'form_version' => 1,
            'document_number' => 'SLI/FPD/202611/0002',
            'title' => 'Perjalanan Dinas Test',
            'status' => FormSubmission::STATUS_COMPLETED,
            'submitted_by' => $this->employee->id,
            'submitted_at' => now(),
            'current_step_order' => 99,
            'total_steps' => 2,
            'approved_steps_count' => 2,
            'submitter_name' => $this->employee->name,
            'submitter_employee_id' => $this->employee->employee_id,
        ]);

        $response = $this->actingAs($this->employee)->get(route('submissions.show', $submission->id));

        $response->assertStatus(200);
        $response->assertSee('Konfirmasi Dokumen ke Human Capital (HC)');
        $response->assertSee('Kirim Konfirmasi ke HC');
        $response->assertDontSee('Konfirmasi ke HC (Rani)');
        $response->assertDontSee('Mba Rani');
    }

    public function test_fpc_leave_quota_displays_12_days_not_14_days(): void
    {
        $fpc = FormType::where('code', 'FPC')->first();
        $response = $this->actingAs($this->employee)->get(route('forms.apply', $fpc->id));

        $response->assertStatus(200);
        $response->assertSee('jatah 12 hari tahun berjalan');
        $response->assertDontSee('Sesuai regulasi ketenagakerjaan PT Sarana Logistik Indonesia');
        $response->assertDontSee('jatah 14 hari tahun berjalan');
        $response->assertDontSee('setiap pegawai memiliki jatah cuti 14 hari dalam setahun');
    }

    public function test_hc_can_verify_document_and_watermark_is_rendered_in_header(): void
    {
        $formType = FormType::where('code', 'FPD')->first();
        $submission = FormSubmission::create([
            'user_id' => $this->employee->id,
            'form_type_id' => $formType->id,
            'form_version' => 1,
            'document_number' => 'SLI/FPD/202611/0001',
            'title' => 'Perjalanan Dinas Dinas 1',
            'status' => FormSubmission::STATUS_COMPLETED,
            'submitted_by' => $this->employee->id,
            'submitted_at' => now(),
            'current_step_order' => 99,
            'total_steps' => 2,
            'approved_steps_count' => 2,
            'submitter_name' => $this->employee->name,
            'submitter_employee_id' => $this->employee->employee_id,
        ]);

        // 1. Employee sends to HC
        $sendResponse = $this->actingAs($this->employee)->post(route('submissions.send-to-hc', $submission->id), [
            'sender_notes' => 'Mohon diverifikasi berkas dinas.',
        ]);
        $sendResponse->assertRedirect(route('submissions.show', $submission->id));
        $sendResponse->assertSessionHas('status');

        $confirmation = HcDocumentConfirmation::where('form_submission_id', $submission->id)->first();
        $this->assertNotNull($confirmation);
        $this->assertTrue($confirmation->isPending());

        // 2. HC Staff reviews and verifies
        $reviewResponse = $this->actingAs($this->hcStaff)->post(route('hc.confirmations.review', $confirmation->id), [
            'status' => 'verified',
            'hc_notes' => 'Berkas lengkap dan sesuai SOP.',
        ]);
        $reviewResponse->assertRedirect(route('hc.confirmations.index'));

        $confirmation->refresh();
        $this->assertTrue($confirmation->isVerified());
        $this->assertEquals($this->hcStaff->id, $confirmation->checked_by);
        $this->assertNotNull($confirmation->checked_at);

        // 3. Verify PDF Service generates watermark in header kanan atas
        $pdfService = app(PdfService::class);
        $html = $pdfService->renderHtml($submission);

        $this->assertStringContainsString('SUDAH DIVERIFIKASI', $html);
        $this->assertStringContainsString('OLEH: IMELDA INGKIRIWANG', $html);
        $this->assertStringContainsString('HUMAN CAPITAL', $html);
        $this->assertStringContainsString('col-header-stamp', $html);

        // Verify PDF binary rendering does NOT produce "? SUDAH DIVERIFIKASI"
        $pdfBinary = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->output();
        $this->assertStringNotContainsString('? SUDAH DIVERIFIKASI', $pdfBinary);

        // 4. Submitter ("yg bersangkutan") views their submission page
        $showResponse = $this->actingAs($this->employee)->get(route('submissions.show', $submission->id));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('Dokumen Telah Selesai Diverifikasi oleh Human Capital (IMELDA INGKIRIWANG)');
        $showResponse->assertSee('Watermark verifikasi resmi telah tersemat pada header kanan atas berkas dokumen PDF.');
        $showResponse->assertSee('Preview PDF Terverifikasi');
    }

    public function test_hc_confirmations_index_displays_document_applicant_instead_of_admin_sender(): void
    {
        $formType = FormType::where('code', 'FPC')->first();
        $applicantDivision = $this->employee->division?->name ?? 'Divisi Bisnis & Logistik';

        $submission = FormSubmission::create([
            'user_id' => $this->employee->id,
            'form_type_id' => $formType->id,
            'form_version' => 1,
            'document_number' => 'SLI/FPC/202612/0099',
            'title' => 'Form Pengajuan Cuti - 10/12/2026',
            'status' => FormSubmission::STATUS_COMPLETED,
            'submitted_by' => $this->employee->id,
            'submitted_at' => now(),
            'current_step_order' => 99,
            'total_steps' => 2,
            'approved_steps_count' => 2,
            'submitter_name' => $this->employee->name,
            'submitter_employee_id' => $this->employee->employee_id,
            'submitter_division_name' => $applicantDivision,
        ]);

        // Admin submits confirmation to HC on behalf of the employee
        $sendResponse = $this->actingAs($this->admin)->post(route('submissions.send-to-hc', $submission->id), [
            'sender_notes' => 'Disetorkan oleh admin atas nama pegawai.',
        ]);
        $sendResponse->assertRedirect(route('submissions.show', $submission->id));

        // Landing page shows folder with blinking pending counter without dumping rows beneath
        $folderLanding = $this->actingAs($this->hcStaff)->get(route('hc.confirmations.index'));
        $folderLanding->assertStatus(200)
            ->assertSee('Folder Dokumen Masuk HC')
            ->assertSee('FPC')
            ->assertSee('1 belum diperiksa')
            ->assertSee('animate-pulse')
            ->assertDontSee('SLI/FPC/202612/0099');

        $indexResponse = $this->actingAs($this->hcStaff)->get(route('hc.confirmations.index', [
            'form_type_id' => $formType->id,
        ]));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('SLI/FPC/202612/0099');
        $indexResponse->assertSee($this->employee->name);
        $indexResponse->assertSee('NIP: ' . $this->employee->employee_id);
        $indexResponse->assertSee($applicantDivision);
        $indexResponse->assertDontSee($this->admin->name);
        $indexResponse->assertDontSee('NIP: ' . $this->admin->employee_id);

        // Searching by admin sender name must not match another employee's document
        $searchAdminResponse = $this->actingAs($this->hcStaff)->get(route('hc.confirmations.index', [
            'search' => $this->admin->name,
        ]));
        $searchAdminResponse->assertStatus(200);
        $searchAdminResponse->assertDontSee('SLI/FPC/202612/0099');

        // Searching by the document's applicant name must match
        $searchApplicantResponse = $this->actingAs($this->hcStaff)->get(route('hc.confirmations.index', [
            'search' => $this->employee->name,
        ]));
        $searchApplicantResponse->assertStatus(200);
        $searchApplicantResponse->assertSee('SLI/FPC/202612/0099');
    }

    public function test_hc_confirmations_index_displays_requested_dates_from_form_values(): void
    {
        $fpc = FormType::where('code', 'FPC')->firstOrFail();
        $fpd = FormType::where('code', 'FPD')->firstOrFail();

        $cutiSub = FormSubmission::create([
            'user_id' => $this->employee->id,
            'form_type_id' => $fpc->id,
            'form_version' => 1,
            'document_number' => 'SLI/FPC/202612/0555',
            'title' => 'Cuti Pegawai 3 Hari',
            'status' => FormSubmission::STATUS_COMPLETED,
            'submitted_by' => $this->employee->id,
            'submitted_at' => now(),
            'current_step_order' => 99,
            'total_steps' => 2,
            'approved_steps_count' => 2,
            'submitter_name' => $this->employee->name,
            'submitter_employee_id' => $this->employee->employee_id,
        ]);
        $cutiSub->values()->createMany([
            ['field_name' => 'tanggal_mulai', 'field_label' => 'Tanggal Mulai Cuti', 'value' => '2026-12-14'],
            ['field_name' => 'tanggal_selesai', 'field_label' => 'Tanggal Selesai Cuti', 'value' => '2026-12-16'],
            ['field_name' => 'jumlah_hari', 'field_label' => 'Total Hari Cuti', 'value' => '3'],
        ]);

        $perdinSub = FormSubmission::create([
            'user_id' => $this->employee->id,
            'form_type_id' => $fpd->id,
            'form_version' => 1,
            'document_number' => 'SLI/FPD/202612/0556',
            'title' => 'Dinas Luar Kota',
            'status' => FormSubmission::STATUS_COMPLETED,
            'submitted_by' => $this->employee->id,
            'submitted_at' => now(),
            'current_step_order' => 99,
            'total_steps' => 2,
            'approved_steps_count' => 2,
            'submitter_name' => $this->employee->name,
            'submitter_employee_id' => $this->employee->employee_id,
        ]);
        $perdinSub->values()->createMany([
            ['field_name' => 'tanggal_berangkat', 'field_label' => 'Tanggal Keberangkatan', 'value' => '2026-12-20'],
            ['field_name' => 'tanggal_kembali', 'field_label' => 'Tanggal Kembali', 'value' => '2026-12-22'],
        ]);

        $this->actingAs($this->employee)->post(route('submissions.send-to-hc', $cutiSub->id));
        $this->actingAs($this->employee)->post(route('submissions.send-to-hc', $perdinSub->id));

        $cutiFolderResponse = $this->actingAs($this->hcStaff)->get(route('hc.confirmations.index', ['form_type_id' => $fpc->id]));
        $cutiFolderResponse->assertOk()
            ->assertSee('Tanggal Permintaan')
            ->assertSee('Periode Cuti')
            ->assertSee('14/12/2026 s/d 16/12/2026')
            ->assertSee('3 Hari');

        $perdinFolderResponse = $this->actingAs($this->hcStaff)->get(route('hc.confirmations.index', ['form_type_id' => $fpd->id]));
        $perdinFolderResponse->assertOk()
            ->assertSee('Tanggal Dinas')
            ->assertSee('20/12/2026 s/d 22/12/2026');
    }

    public function test_has_hc_access_checkbox_strictly_controls_hc_checking_menu_and_route_access(): void
    {
        // GA Staff inside Human Capital - SLI division/dept does NOT have HC access by default
        $gaStaff = User::where('username', 'khoirul.a')->firstOrFail();
        $this->assertFalse($gaStaff->has_hc_access);

        $this->actingAs($gaStaff)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Pengecekan Dokumen HC');

        $this->actingAs($gaStaff)->get(route('hc.confirmations.index'))
            ->assertStatus(403);

        // Grant HC access via Master User edit
        $this->actingAs($this->admin)->put(route('admin.users.update', $gaStaff->id), [
            'name' => $gaStaff->name,
            'employee_id' => $gaStaff->employee_id,
            'username' => $gaStaff->username,
            'email' => $gaStaff->email,
            'division_id' => $gaStaff->division_id,
            'department_id' => $gaStaff->department_id,
            'position_id' => $gaStaff->position_id,
            'is_active' => 1,
            'has_hc_access' => 1,
        ])->assertRedirect(route('admin.users.index'));

        $this->assertTrue($gaStaff->fresh()->has_hc_access);

        $this->actingAs($gaStaff->fresh())->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Pengecekan Dokumen HC');

        $this->actingAs($gaStaff->fresh())->get(route('hc.confirmations.index'))
            ->assertOk();

        // Revoke HC access via Master User edit (unchecked)
        $this->actingAs($this->admin)->put(route('admin.users.update', $gaStaff->id), [
            'name' => $gaStaff->name,
            'employee_id' => $gaStaff->employee_id,
            'username' => $gaStaff->username,
            'email' => $gaStaff->email,
            'division_id' => $gaStaff->division_id,
            'department_id' => $gaStaff->department_id,
            'position_id' => $gaStaff->position_id,
            'is_active' => 1,
        ])->assertRedirect(route('admin.users.index'));

        $this->assertFalse($gaStaff->fresh()->has_hc_access);

        $this->actingAs($gaStaff->fresh())->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Pengecekan Dokumen HC');

        $this->actingAs($gaStaff->fresh())->get(route('hc.confirmations.index'))
            ->assertStatus(403);
    }

    public function test_monitoring_submissions_shows_status_aksi_kirim_hc_and_detail_columns(): void
    {
        $formType = FormType::where('code', 'FPD')->firstOrFail();

        $completedUnsent = FormSubmission::create([
            'user_id' => $this->employee->id,
            'form_type_id' => $formType->id,
            'form_version' => 1,
            'document_number' => 'SLI/FPD/202612/8001',
            'title' => 'Completed Belum Kirim HC',
            'status' => FormSubmission::STATUS_COMPLETED,
            'submitted_by' => $this->employee->id,
            'submitted_at' => now(),
            'submitter_name' => $this->employee->name,
            'submitter_employee_id' => $this->employee->employee_id,
        ]);

        $completedSent = FormSubmission::create([
            'user_id' => $this->employee->id,
            'form_type_id' => $formType->id,
            'form_version' => 1,
            'document_number' => 'SLI/FPD/202612/8002',
            'title' => 'Completed Sudah Kirim HC',
            'status' => FormSubmission::STATUS_COMPLETED,
            'submitted_by' => $this->employee->id,
            'submitted_at' => now(),
            'submitter_name' => $this->employee->name,
            'submitter_employee_id' => $this->employee->employee_id,
        ]);

        HcDocumentConfirmation::create([
            'form_submission_id' => $completedSent->id,
            'user_id' => $this->employee->id,
            'recipient_id' => $this->hcStaff->id,
            'status' => HcDocumentConfirmation::STATUS_PENDING,
            'sent_at' => now(),
        ]);

        $html = $this->actingAs($this->admin)
            ->get(route('admin.monitoring.submissions'))
            ->assertOk()
            ->assertDontSee('Posisi Approval')
            ->assertSee('Kirim ke HC')
            ->assertSee('Sudah Dikirim ke HC')
            ->getContent();

        $posStatus = strpos($html, '>Status<');
        $posAksi = strpos($html, '>Aksi<');
        $posDetail = strpos($html, '>Detail<');
        $this->assertNotFalse($posStatus);
        $this->assertNotFalse($posAksi);
        $this->assertNotFalse($posDetail);
        $this->assertTrue($posStatus < $posAksi && $posAksi < $posDetail);

        // Sending via redirect_back returns cleanly to monitoring page
        $this->actingAs($this->admin)
            ->from(route('admin.monitoring.submissions'))
            ->post(route('submissions.send-to-hc', $completedUnsent->id), ['redirect_back' => '1'])
            ->assertRedirect(route('admin.monitoring.submissions'));

        $this->assertDatabaseHas('hc_document_confirmations', [
            'form_submission_id' => $completedUnsent->id,
            'status' => HcDocumentConfirmation::STATUS_PENDING,
        ]);
    }
}
