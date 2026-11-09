<?php

namespace Tests\Feature;

use App\Models\ApprovalWorkflow;
use App\Models\AuditLog;
use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\SubmissionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentManagementSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_user_can_login_with_username_nip_or_email_using_unhashed_password(): void
    {
        // 1. Login with username and plain-text password
        $response = $this->post('/login', [
            'login' => 'agustina',
            'password' => 'agustina601002',
        ]);
        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $this->post('/logout');
        $this->assertGuest();

        // 2. Login with ID Karyawan (NIP)
        $response = $this->post('/login', [
            'login' => '401002', // Odysseus Santoso
            'password' => 'odysseus401002',
        ]);
        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $this->post('/logout');
        $this->assertGuest();

        // 3. Login with Email
        $response = $this->post('/login', [
            'login' => 'rani.ap@saranalogistikindonesia.com',
            'password' => 'rani201006',
        ]);
        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $this->post('/logout');
        $this->assertGuest();

        // 4. Admin login
        $response = $this->post('/login', [
            'login' => 'admin',
            'password' => 'adminADM-001',
        ]);
        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }

    public function test_employee_can_save_draft_and_edit_it(): void
    {
        $employee = User::where('username', 'nuraini')->first(); // Logistik Darat Staff
        $formFpb = FormType::where('code', 'FPB')->first();

        $this->actingAs($employee);

        // 1. Save draft
        $response = $this->post(route('forms.submit', $formFpb->id), [
            'action' => 'draft',
            'submission_title' => 'Draft Pengajuan Ban Truk',
            'keperluan' => 'Permintaan penggantian ban armada logistik darat',
            'tanggal_dibutuhkan' => '2026-11-20',
            'prioritas' => 'sedang',
            'lokasi_penyerahan' => 'wh_priok',
        ]);

        $this->assertDatabaseHas('form_submissions', [
            'user_id' => $employee->id,
            'title' => 'Draft Pengajuan Ban Truk',
            'status' => FormSubmission::STATUS_DRAFT,
            'submitter_name' => $employee->name,
            'approved_steps_count' => 0,
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->first();
        $this->assertTrue($submission->canBeEditedBy($employee));
        $this->assertTrue($submission->canBeDeletedBy($employee));
    }

    public function test_submission_automatically_resolves_gm_and_mandatory_hcm_final_approval(): void
    {
        $employee = User::where('username', 'nuraini')->first(); // Business/Logistics Department
        $gmBisnis = User::where('username', 'odysseus')->first(); // GM Bisnis
        $hcUser = User::where('username', 'rani.ap')->first(); // Human Capital
        $formFpb = FormType::where('code', 'FPB')->first();

        $this->actingAs($employee);

        // Submit form for approval
        $response = $this->post(route('forms.submit', $formFpb->id), [
            'action' => 'submit',
            'submission_title' => 'Permintaan Suku Cadang Truk Logistik',
            'keperluan' => 'Pergantian oli dan kampas rem armada darat',
            'tanggal_dibutuhkan' => '2026-11-15',
            'prioritas' => 'urgent',
            'lokasi_penyerahan' => 'wh_priok',
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $this->assertNotNull($submission);
        $this->assertEquals(FormSubmission::STATUS_WAITING_APPROVAL, $submission->status);
        $this->assertStringStartsWith('SLI/FPB/', $submission->document_number);
        $this->assertFalse($submission->canBeEditedBy($employee)); // Locked from editing once submitted!

        // Check approvals generated
        $approvals = $submission->approvals()->orderBy('step_order')->get();
        $this->assertGreaterThanOrEqual(2, $approvals->count());

        // Verify GM Bisnis (Odysseus) was automatically assigned based on submitter's division
        $hasGm = false;
        foreach ($approvals as $appr) {
            if ($appr->user_id === $gmBisnis->id) {
                $hasGm = true;
            }
        }
        $this->assertTrue($hasGm, "GM Bisnis harus otomatis menjadi verifier berdasarkan divisi pengaju!");

        // Verify Human Capital was automatically assigned as Final Approval
        $lastApproval = $approvals->last();
        $this->assertEquals($hcUser->id, $lastApproval->user_id);
    }

    public function test_sequential_approval_execution_and_document_locking(): void
    {
        $employee = User::where('username', 'nuraini')->first();
        $formFpd = FormType::where('code', 'FPD')->first();

        $this->actingAs($employee);

        // 1. Submit FPD
        $this->post(route('forms.submit', $formFpd->id), [
            'action' => 'submit',
            'submission_title' => 'Dinas Kunjungan Depo Merauke',
            'kota_tujuan' => 'Merauke',
            'tanggal_berangkat' => '2026-11-18',
            'tanggal_kembali' => '2026-11-22',
            'moda_transportasi' => 'pesawat',
            'estimasi_biaya' => '4500000',
            'maksud_tujuan' => 'Audit logistik lapangan dan inspeksi muatan semen',
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $approvals = $submission->approvals()->orderBy('step_order')->get();
        $step1 = $approvals[0]; // GM
        $step2 = $approvals[1]; // HC

        // Step 1: Before any approval, approved_steps_count == 0 -> Submitter can delete
        $this->assertEquals(0, $submission->approved_steps_count);
        $this->assertTrue($submission->canBeDeletedBy($employee));

        // Approver 1 (GM Bisnis) approves
        $approvalService = app(ApprovalService::class);
        $gmBisnis = User::find($step1->user_id);
        $approvalService->approve($submission, $gmBisnis, 'Disetujui untuk keberangkatan dinas.');

        $submission->refresh();

        // STRICT LOCKING RULE VERIFICATION:
        // approved_steps_count is now 1 >= 1 -> Hard deletion is PERMANENTLY BLOCKED!
        $this->assertEquals(1, $submission->approved_steps_count);
        $this->assertFalse($submission->canBeDeletedBy($employee), "Dokumen tidak boleh dihapus setelah disetujui minimal 1 kali!");

        // PDF is still NOT downloadable because Step 2 is not yet approved
        $this->assertFalse($submission->canDownloadPdf(), "PDF tidak boleh diunduh sebelum seluruh tahapan approval selesai!");

        // Step 2: Human Capital Verifier approves
        $hcUser = User::find($step2->user_id);
        $approvalService->approve($submission, $hcUser, 'Disetujui. Surat tugas diterbitkan.');

        $submission->refresh();

        // Now completely approved!
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);
        $this->assertEquals(2, $submission->approved_steps_count);
        $this->assertTrue($submission->canDownloadPdf(), "PDF sekarang dapat diunduh!");
    }

    public function test_rejection_requires_mandatory_reason_and_stops_workflow(): void
    {
        $employee = User::where('username', 'nuraini')->first();
        $formFpd = FormType::where('code', 'FPD')->first();

        $this->actingAs($employee);

        $this->post(route('forms.submit', $formFpd->id), [
            'action' => 'submit',
            'submission_title' => 'Dinas ke Timika',
            'kota_tujuan' => 'Timika',
            'tanggal_berangkat' => '2026-11-25',
            'tanggal_kembali' => '2026-11-28',
            'moda_transportasi' => 'pesawat',
            'estimasi_biaya' => '8000000',
            'maksud_tujuan' => 'Rapat koordinasi cabang',
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $approvals = $submission->approvals()->orderBy('step_order')->get();
        $gmBisnis = User::find($approvals[0]->user_id);

        $approvalService = app(ApprovalService::class);

        // Attempt rejection without reason -> must throw exception
        $failedEmpty = false;
        try {
            $approvalService->reject($submission, $gmBisnis, '');
        } catch (\Exception $e) {
            $failedEmpty = true;
        }
        $this->assertTrue($failedEmpty, "Alasan penolakan wajib diisi!");

        // Reject with valid reason
        $approvalService->reject($submission, $gmBisnis, 'Anggaran perjalanan dinas bulan ini telah melebihi kuota.');

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_REJECTED, $submission->status);
        $this->assertFalse($submission->canDownloadPdf());

        // Check rejection reason in history & approval record
        $step1 = $submission->approvals()->first();
        $this->assertEquals('rejected', $step1->status);
        $this->assertStringContainsString('melebihi kuota', $step1->rejection_reason);
    }

    public function test_audit_logs_record_important_actions_with_timestamps(): void
    {
        $superadmin = User::where('username', 'superadmin')->first();
        $this->actingAs($superadmin);

        $formType = FormType::first();

        AuditLog::log(
            action: 'CREATE_FORM_TYPE',
            notes: 'Created new dynamic form type for testing',
            auditable: $formType
        );

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'CREATE_FORM_TYPE',
        ]);

        $log = AuditLog::first();
        $this->assertNotNull($log->created_at);
        $this->assertNotNull($log->action);
    }

    public function test_leave_request_auto_calculates_days_and_routes_first_to_replacement_employee(): void
    {
        $employee = User::where('username', 'nuraini')->first(); // Submitter (Logistik Darat)
        $pengganti = User::where('username', 'ayunur')->first(); // Replacement colleague
        $gmBisnis = User::where('username', 'odysseus')->first(); // GM Bisnis
        $hcm = User::where('username', 'rani.ap')->first(); // Human Capital
        $formFpc = FormType::where('code', 'FPC')->first();

        $this->actingAs($employee);

        // Submit FPC: 2026-11-10 to 2026-11-12 (3 days inclusive)
        $response = $this->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Pengajuan Cuti Tahunan Nuraini',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-11-10',
            'tanggal_selesai' => '2026-11-12',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Keperluan keluarga penting',
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $this->assertNotNull($submission);

        // 1. Verify jumlah_hari was automatically calculated: 3 days (10, 11, 12 Nov)
        $valHari = $submission->values()->where('field_name', 'jumlah_hari')->first();
        $this->assertEquals('3', $valHari->value, "Jumlah hari harus otomatis terhitung 3 hari!");

        // 2. Verify workflow has 3 sequential steps:
        // Step 1: Pegawai Pengganti (Ayu Nur Anisa)
        // Step 2: GM Bisnis (Odysseus Santoso)
        // Step 3: Human Capital Manager (Rani Andri Permatasari)
        $approvals = $submission->approvals()->orderBy('step_order')->get();
        $this->assertCount(3, $approvals);

        $this->assertEquals($pengganti->id, $approvals[0]->user_id, "Tahap 1 wajib ke Pegawai Pengganti terlebih dahulu!");
        $this->assertStringContainsString('Pengganti', $approvals[0]->step_name);

        $this->assertEquals($gmBisnis->id, $approvals[1]->user_id, "Tahap 2 harus ke GM Divisi!");
        $this->assertEquals($hcm->id, $approvals[2]->user_id, "Tahap 3 harus Final Approval HCM!");
    }
}
