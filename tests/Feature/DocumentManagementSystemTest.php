<?php

namespace Tests\Feature;

use App\Models\ApprovalWorkflow;
use App\Models\AuditLog;
use App\Models\FormApproval;
use App\Models\FormAttachment;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\HcDocumentConfirmation;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\SubmissionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
            'lokasi_penyerahan' => 'Gudang Maritim Tj. Priok Surabaya',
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
        $hcUser = User::where('username', 'imelda.i')->first(); // HR Manager (Imelda Ingkiriwang)
        $formFpb = FormType::where('code', 'FPB')->first();

        $this->actingAs($employee);

        // Submit form for approval
        $response = $this->post(route('forms.submit', $formFpb->id), [
            'action' => 'submit',
            'submission_title' => 'Permintaan Suku Cadang Truk Logistik',
            'keperluan' => 'Pergantian oli dan kampas rem armada darat',
            'tanggal_dibutuhkan' => '2026-11-15',
            'prioritas' => 'urgent',
            'lokasi_penyerahan' => 'Gudang Maritim Tj. Priok Surabaya',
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

    public function test_strictly_sequential_approval_gating_and_queue_isolation(): void
    {
        $employee = User::where('username', 'nuraini')->first(); // Submitter (Divisi Bisnis & Operasi)
        $pengganti = User::where('username', 'agustina')->first(); // Step 1: Pegawai Pengganti
        $gmBisnis = User::where('username', 'odysseus')->first(); // Step 2: GM Bisnis
        $hcm = User::where('username', 'imelda.i')->first(); // Step 3: Human Capital Manager
        $formFpc = FormType::where('code', 'FPC')->first();

        // 1. Employee submits leave request (FPC)
        $this->actingAs($employee);
        $this->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Pengajuan Cuti Tahunan Akhir Tahun',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-05',
            'jumlah_hari' => '5',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Libur tahun baru dan keperluan keluarga. Kontak darurat: 08123456789',
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $this->assertNotNull($submission);
        $this->assertEquals(1, $submission->current_step_order);
        $this->assertEquals(FormSubmission::STATUS_WAITING_APPROVAL, $submission->status);

        // 2. CHECK QUEUES BEFORE STEP 1 APPROVAL:
        // Step 1 (Pegawai Pengganti) MUST see 1 pending approval inside its form folder
        $this->actingAs($pengganti);
        $respPengganti = $this->get(route('verifier.index', ['form_type_id' => $submission->form_type_id]));
        $respPengganti->assertStatus(200);
        $respPengganti->assertSee($submission->document_number);

        // Step 2 (GM Bisnis) MUST NOT see this document in pending queue (it is NOT their turn!)
        $this->actingAs($gmBisnis);
        $respGm = $this->get(route('verifier.index', ['form_type_id' => $submission->form_type_id]));
        $respGm->assertStatus(200);
        $respGm->assertDontSee($submission->document_number);

        // Step 2 (GM Bisnis) cannot approve Step 2 because Step 1 has not approved
        $respGmApprove = $this->post(route('verifier.approve', $submission->id), ['notes' => 'Mencoba acc duluan']);
        $respGmApprove->assertSessionHas('error');
        $this->assertEquals(1, $submission->fresh()->current_step_order);
        $this->flushSession();

        // Step 3 (HCM) MUST NOT see this document in pending queue
        $this->actingAs($hcm);
        $respHcm = $this->get(route('verifier.index', ['form_type_id' => $submission->form_type_id]));
        $respHcm->assertStatus(200);
        $respHcm->assertDontSee($submission->document_number);

        // 3. STEP 1 (Pegawai Pengganti) APPROVES:
        $this->actingAs($pengganti);
        $respPenggantiApprove = $this->post(route('verifier.approve', $submission->id), ['notes' => 'Pekerjaan saya tangani selama cuti.']);
        $respPenggantiApprove->assertSessionHas('success');
        $this->flushSession();

        $submission->refresh();
        $this->assertEquals(2, $submission->current_step_order);
        $this->assertEquals(FormSubmission::STATUS_IN_REVIEW, $submission->status);

        // Step 1 (Pegawai Pengganti) now has 0 in pending queue
        $this->actingAs($pengganti);
        $respPenggantiEmpty = $this->get(route('verifier.index'));
        $respPenggantiEmpty->assertSee('Tidak ada antrean pending');
        $respPenggantiEmpty->assertDontSee($submission->document_number);

        // Step 2 (GM Bisnis) NOW sees the document in pending queue inside its folder!
        $this->actingAs($gmBisnis);
        $respGmPending = $this->get(route('verifier.index', ['form_type_id' => $submission->form_type_id]));
        $respGmPending->assertStatus(200);
        $respGmPending->assertSee($submission->document_number);

        // Step 3 (HCM) STILL MUST NOT see this document in pending queue (waiting for GM Step 2)
        $this->actingAs($hcm);
        $respHcmStillWait = $this->get(route('verifier.index', ['form_type_id' => $submission->form_type_id]));
        $respHcmStillWait->assertStatus(200);
        $respHcmStillWait->assertDontSee($submission->document_number);

        // Step 3 (HCM) cannot approve before Step 2
        $respHcmApprove = $this->post(route('verifier.approve', $submission->id), ['notes' => 'HCM coba bypass']);
        $respHcmApprove->assertSessionHas('error');
        $this->assertEquals(2, $submission->fresh()->current_step_order);
        $this->flushSession();

        // 4. STEP 2 (GM Bisnis) APPROVES:
        $this->actingAs($gmBisnis);
        $respGmApproveValid = $this->post(route('verifier.approve', $submission->id), ['notes' => 'Disetujui oleh GM Divisi.']);
        $respGmApproveValid->assertSessionHas('success');
        $this->flushSession();

        $submission->refresh();
        $this->assertEquals(3, $submission->current_step_order);

        // Step 2 (GM) now has 0 in pending queue
        $this->actingAs($gmBisnis);
        $respGmEmpty = $this->get(route('verifier.index'));
        $respGmEmpty->assertSee('Tidak ada antrean pending');
        $respGmEmpty->assertDontSee($submission->document_number);

        // Step 3 (HCM) NOW sees the document in pending queue inside its form folder!
        $this->actingAs($hcm);
        $respHcmNowActive = $this->get(route('verifier.index', ['form_type_id' => $submission->form_type_id]));
        $respHcmNowActive->assertStatus(200);
        $respHcmNowActive->assertSee($submission->document_number);

        // 5. STEP 3 (HCM) APPROVES FINAL:
        $respHcmApproveFinal = $this->post(route('verifier.approve', $submission->id), ['notes' => 'Cuti disetujui penuh oleh Human Capital.']);
        $respHcmApproveFinal->assertSessionHas('success');

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);
        $this->assertEquals(3, $submission->approved_steps_count);
        $this->assertTrue($submission->canDownloadPdf());

        // 6. Test PDF stream renders without errors (including resolving replacement employee user)
        $this->actingAs($employee);
        $respPdf = $this->get(route('submissions.pdf-stream', $submission->id));
        $respPdf->assertStatus(200);

        // 7. Test Past Approver view rendering
        $this->actingAs($pengganti);
        $respReviewPast = $this->get(route('verifier.review', ['submission' => $submission->id, 'from' => 'handover']));
        $respReviewPast->assertStatus(200);
        $respReviewPast->assertSee('Persetujuan Anda Telah Dicatat');
        $respReviewPast->assertSee('Seluruh tahapan persetujuan telah lengkap');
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

    public function test_past_approver_can_view_document_that_was_subsequently_rejected(): void
    {
        $employee = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'agustina')->first(); // Step 1
        $gmBisnis = User::where('username', 'odysseus')->first(); // Step 2
        $formFpc = FormType::where('code', 'FPC')->first();

        // Submitter submits FPC
        $this->actingAs($employee);
        $this->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Pengganti Test Rejection',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-12-10',
            'tanggal_selesai' => '2026-12-12',
            'jumlah_hari' => '3',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Cuti keperluan keluarga',
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();

        // Step 1 approves
        $this->actingAs($pengganti);
        $this->post(route('verifier.approve', $submission->id), ['notes' => 'OK handover disetujui.']);

        // Step 2 rejects
        $this->actingAs($gmBisnis);
        $this->post(route('verifier.reject', $submission->id), ['rejection_reason' => 'Operasional sedang padat, cuti ditolak.']);

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_REJECTED, $submission->status);
        $this->assertTrue($submission->isRejected());

        // Step 1 verifier opens review from handover history
        $this->actingAs($pengganti);
        $response = $this->get(route('verifier.review', ['submission' => $submission->id, 'from' => 'handover']));
        $response->assertStatus(200);
        $response->assertSee('Persetujuan Anda Telah Dicatat');
        $response->assertSee('Namun dokumen pengajuan ini telah ditolak');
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
        $hcm = User::where('username', 'imelda.i')->first(); // HR Manager (Imelda Ingkiriwang)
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
        // Step 3: Human Capital / HR Manager (Imelda Ingkiriwang)
        $approvals = $submission->approvals()->orderBy('step_order')->get();
        $this->assertCount(3, $approvals);

        $this->assertEquals($pengganti->id, $approvals[0]->user_id, "Tahap 1 wajib ke Pegawai Pengganti terlebih dahulu!");
        $this->assertStringContainsString('Pengganti', $approvals[0]->step_name);

        $this->assertEquals($gmBisnis->id, $approvals[1]->user_id, "Tahap 2 harus ke GM Divisi!");
        $this->assertEquals($hcm->id, $approvals[2]->user_id, "Tahap 3 harus Final Approval HCM!");
    }

    public function test_submission_with_optional_attachment_under_2mb_is_saved(): void
    {
        Storage::fake('public');

        $employee = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        $this->actingAs($employee);

        $fakeFile = UploadedFile::fake()->create('surat_dokter.pdf', 1500, 'application/pdf'); // 1.5MB <= 2MB

        $response = $this->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Sakit dengan Lampiran Surat Dokter',
            'jenis_cuti' => 'sakit',
            'tanggal_mulai' => '2026-11-15',
            'tanggal_selesai' => '2026-11-16',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Sakit demam',
            'lampiran' => [$fakeFile],
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $this->assertNotNull($submission);

        // Verify attachment saved
        $this->assertCount(1, $submission->attachments);
        $attachment = $submission->attachments->first();
        $this->assertEquals('surat_dokter.pdf', $attachment->file_name);
        $this->assertNotNull($attachment->file_path);
        Storage::disk('public')->assertExists($attachment->file_path);

        // Verify download route works for submitter
        $downloadResponse = $this->get(route('submissions.attachments.download', [$submission->id, $attachment->id]));
        $downloadResponse->assertOk();
    }

    public function test_submission_fails_validation_when_attachment_exceeds_2mb(): void
    {
        Storage::fake('public');

        $employee = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        $this->actingAs($employee);

        // 2500 KB > 2048 KB (2MB)
        $oversizedFile = UploadedFile::fake()->create('file_raksasa.pdf', 2500, 'application/pdf');

        $response = $this->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Pengajuan dengan file terlalu besar',
            'jenis_cuti' => 'sakit',
            'tanggal_mulai' => '2026-11-15',
            'tanggal_selesai' => '2026-11-16',
            'pegawai_pengganti' => $pengganti->id,
            'lampiran' => [$oversizedFile],
        ]);

        $response->assertSessionHasErrors(['lampiran.0']);
    }

    public function test_submission_without_attachment_succeeds_as_attachment_is_optional(): void
    {
        $employee = User::where('username', 'nuraini')->first();
        $formFpb = FormType::where('code', 'FPB')->first();

        $this->actingAs($employee);

        $response = $this->post(route('forms.submit', $formFpb->id), [
            'action' => 'draft',
            'submission_title' => 'Draft Pengajuan Tanpa Lampiran',
            'keperluan' => 'Permintaan kertas HVS',
            'tanggal_dibutuhkan' => '2026-11-20',
            'prioritas' => 'rendah',
            'lokasi_penyerahan' => 'Kantor Pusat Surabaya',
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $this->assertNotNull($submission);
        $this->assertCount(0, $submission->attachments);
    }

    public function test_draft_attachment_can_be_removed(): void
    {
        Storage::fake('public');

        $employee = User::where('username', 'nuraini')->first();
        $formFpb = FormType::where('code', 'FPB')->first();

        $this->actingAs($employee);

        // 1. Create draft with attachment
        $fakeFile = UploadedFile::fake()->create('draft_lampiran.pdf', 500, 'application/pdf');
        $this->post(route('forms.submit', $formFpb->id), [
            'action' => 'draft',
            'submission_title' => 'Draft dengan Lampiran',
            'keperluan' => 'Permintaan barang',
            'tanggal_dibutuhkan' => '2026-11-20',
            'prioritas' => 'rendah',
            'lokasi_penyerahan' => 'Kantor Pusat Surabaya',
            'lampiran' => [$fakeFile],
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $this->assertCount(1, $submission->attachments);
        $attachment = $submission->attachments->first();

        // 2. Update draft and request removal
        $this->post(route('forms.submit', $formFpb->id), [
            'action' => 'draft',
            'submission_id' => $submission->id,
            'submission_title' => 'Draft Diupdate',
            'keperluan' => 'Permintaan barang',
            'tanggal_dibutuhkan' => '2026-11-20',
            'prioritas' => 'rendah',
            'lokasi_penyerahan' => 'Kantor Pusat Surabaya',
            'remove_attachments' => [$attachment->id],
        ]);

        $submission->refresh();
        $this->assertCount(0, $submission->attachments);
        $this->assertDatabaseMissing('form_attachments', ['id' => $attachment->id]);
    }

    public function test_login_page_renders_with_password_toggle_and_without_demo_switcher(): void
    {
        $response = $this->get(route('login'));

        $response->assertStatus(200);
        $response->assertSee('Masuk ke Akun Anda');
        $response->assertSee('togglePassword');
        $response->assertSee('eyeClosedIcon');
        $response->assertDontSee('Akses Cepat Login (Akun Pegawai PT SLI)');
        $response->assertDontSee('1-Klik Langsung Masuk');
        $response->assertDontSee('Pola: namadepan + id');
        $response->assertDontSee('adminADM001');
    }

    public function test_login_with_unregistered_email_shows_error_notification(): void
    {
        $response = $this->post(route('login'), [
            'login' => 'unknown.user@saranalogistikindonesia.com',
            'password' => 'anypassword',
        ]);

        $response->assertSessionHas('error');
        $response->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_login_with_invalid_or_mismatched_password_returns_validation_error_without_crash(): void
    {
        $response = $this->post(route('login'), [
            'login' => 'sitirohani@saranalogistikindonesia.com',
            'password' => 'wrong_password_123',
        ]);

        $response->assertSessionHas('error');
        $response->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_login_with_valid_credentials_succeeds(): void
    {
        $response = $this->post(route('login'), [
            'login' => 'sitirohani@saranalogistikindonesia.com',
            'password' => 'siti601003',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_attachment_can_be_previewed_inline_by_authorized_user(): void
    {
        Storage::fake('public');

        $employee = User::where('username', 'nuraini')->first();
        $formFpb = FormType::where('code', 'FPB')->first();

        $this->actingAs($employee);

        $fakeFile = UploadedFile::fake()->create('nota_dinas.pdf', 300, 'application/pdf');
        $this->post(route('forms.submit', $formFpb->id), [
            'action' => 'draft',
            'submission_title' => 'Pengajuan dengan Berkas',
            'keperluan' => 'Peralatan kantor',
            'tanggal_dibutuhkan' => '2026-11-20',
            'prioritas' => 'sedang',
            'lokasi_penyerahan' => 'Kantor Pusat Surabaya',
            'lampiran' => [$fakeFile],
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $attachment = $submission->attachments->first();
        $this->assertNotNull($attachment);

        // Preview route test
        $response = $this->get(route('submissions.attachments.preview', [$submission->id, $attachment->id]));
        $response->assertStatus(200);
        $this->assertStringContainsString('inline', $response->headers->get('content-disposition'));

        // Unauthorized user cannot preview
        $otherUser = User::where('username', 'diah.ks')->first();
        $this->actingAs($otherUser);
        $unauthorizedResponse = $this->get(route('submissions.attachments.preview', [$submission->id, $attachment->id]));
        $unauthorizedResponse->assertStatus(403);
    }

    public function test_replacement_employee_handover_menu_and_approval_flow(): void
    {
        $submitter = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        $this->actingAs($submitter);

        // Submit Cuti with ayunur as replacement
        $response = $this->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Permohonan Cuti Tahunan',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-03',
            'jumlah_hari' => '3',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Acara keluarga di luar kota',
        ]);

        $submission = FormSubmission::where('user_id', $submitter->id)->latest()->first();
        $this->assertEquals(FormSubmission::STATUS_WAITING_APPROVAL, $submission->status);

        // Switch login to replacement employee (ayunur)
        $this->actingAs($pengganti);

        // Test handover page access
        $handoverResponse = $this->get(route('verifier.handover'));
        $handoverResponse->assertStatus(200);
        $handoverResponse->assertSee($submission->document_number);
        $handoverResponse->assertSee('Persetujuan Pegawai Pengganti');

        // Approve handover
        $approveResponse = $this->post(route('verifier.approve', $submission->id), [
            'notes' => 'Siap memback-up tugas operasional rekan.',
            'from_source' => 'handover',
        ]);

        $approveResponse->assertRedirect(route('verifier.handover'));

        $submission->refresh();
        $this->assertEquals(1, $submission->approved_steps_count);
        $this->assertEquals(2, $submission->current_step_order); // Moved to GM step
    }

    public function test_verifier_index_dashboard_and_history_render_without_url_generation_exceptions(): void
    {
        $submitter = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        $this->actingAs($submitter);

        // Submit form so an approval exists
        $this->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Permohonan Cuti Verifier Test',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-12-10',
            'tanggal_selesai' => '2026-12-11',
            'jumlah_hari' => '2',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Keperluan keluarga',
        ]);

        $submission = FormSubmission::where('user_id', $submitter->id)->latest()->first();

        // Acting as verifier (ayunur)
        $this->actingAs($pengganti);

        // 1. Verifier Pending Index (inside form folder)
        $verifierResponse = $this->get(route('verifier.index', ['form_type_id' => $submission->form_type_id]));
        $verifierResponse->assertStatus(200);
        $verifierResponse->assertSee($submission->document_number);
        $verifierResponse->assertSee(route('verifier.review', $submission->id));

        // 2. Dashboard
        $dashboardResponse = $this->get(route('dashboard'));
        $dashboardResponse->assertStatus(200);
        $dashboardResponse->assertSee($submission->document_number);
        $dashboardResponse->assertSee(route('verifier.review', $submission->id));

        // Approve it so it moves to history
        $this->post(route('verifier.approve', $submission->id), [
            'notes' => 'Disetujui',
        ]);

        // 3. Verifier History (inside form folder)
        $historyResponse = $this->get(route('verifier.history', ['form_type_id' => $submission->form_type_id]));
        $historyResponse->assertStatus(200);
        $historyResponse->assertSee($submission->document_number);
        $historyResponse->assertSee(route('submissions.show', $submission->id));
    }

    public function test_leave_quota_calculation_and_yearly_reset(): void
    {
        $employee = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        // Initial state for 2026
        $this->assertEquals(12, $employee->getAnnualLeaveQuota(2026));
        $this->assertEquals(0, $employee->getUsedAnnualLeaveDays(2026));
        $this->assertEquals(12, $employee->getRemainingAnnualLeaveDays(2026));

        // Initial state for 2027 (reset fresh)
        $this->assertEquals(12, $employee->getAnnualLeaveQuota(2027));
        $this->assertEquals(0, $employee->getUsedAnnualLeaveDays(2027));
        $this->assertEquals(12, $employee->getRemainingAnnualLeaveDays(2027));

        $this->actingAs($employee);

        // 1. Submit leave in 2026 for 4 days
        $this->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Tahunan Periode 1 2026',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-05-10',
            'tanggal_selesai' => '2026-05-13',
            'jumlah_hari' => '4',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Liburan keluarga',
            'no_telepon' => '081299998888',
        ]);

        $employee->refresh();
        $this->assertEquals(4, $employee->getUsedAnnualLeaveDays(2026));
        $this->assertEquals(8, $employee->getRemainingAnnualLeaveDays(2026));

        // 2027 remains untouched (reset to 0 used / 12 remaining)
        $this->assertEquals(0, $employee->getUsedAnnualLeaveDays(2027));
        $this->assertEquals(12, $employee->getRemainingAnnualLeaveDays(2027));

        // 2. Submit another leave in 2026 for 3 days
        $this->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Tahunan Periode 2 2026',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-08-01',
            'tanggal_selesai' => '2026-08-03',
            'jumlah_hari' => '3',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Keperluan keluarga',
            'no_telepon' => '081299998888',
        ]);

        $employee->refresh();
        $this->assertEquals(7, $employee->getUsedAnnualLeaveDays(2026));
        $this->assertEquals(5, $employee->getRemainingAnnualLeaveDays(2026));

        // In 2027, usage is still 0 and remaining is still 12
        $this->assertEquals(0, $employee->getUsedAnnualLeaveDays(2027));
        $this->assertEquals(12, $employee->getRemainingAnnualLeaveDays(2027));

        // 3. Check leave stats card on form page (shows only Jatah Cuti Tersedia)
        $formPageResponse = $this->get(route('forms.apply', $formFpc->id));
        $formPageResponse->assertStatus(200);
        $formPageResponse->assertSee('Jatah Cuti Tersedia');
        $formPageResponse->assertSee('12');
        $formPageResponse->assertDontSee('Informasi Hak & Kuota Cuti Karyawan', false);
        $formPageResponse->assertDontSee('Sisa Cuti Baru');
    }

    public function test_form_cuti_custom_boxed_template_pdf_rendering(): void
    {
        $employee = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        $this->actingAs($employee);

        // Submit Form Cuti
        $this->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Permohonan Cuti PDF Test',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-11-16',
            'tanggal_selesai' => '2026-11-18',
            'jumlah_hari' => '3',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Keperluan keluarga di luar kota',
            'no_telepon' => '081234567890',
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();

        // 1. Verify custom boxed HTML template contains all sections and placeholders
        $pdfService = app(\App\Services\PdfService::class);
        $template = $submission->formType->pdfTemplate ?: $pdfService->getDefaultTemplate($submission);
        $renderedHtml = $pdfService->renderHtml($submission, $template);

        $this->assertStringContainsString('FORMULIR PERMOHONAN CUTI KARYAWAN', $renderedHtml);
        $this->assertStringContainsString('DATA KARYAWAN', $renderedHtml);
        $this->assertStringContainsString('KETERANGAN CUTI', $renderedHtml);
        $this->assertStringContainsString('Lama cuti mulai tanggal s/d tanggal', $renderedHtml);
        $this->assertStringContainsString('Sisa cuti pada tahun berjalan', $renderedHtml);
        $this->assertStringContainsString('No telepon yang bisa dihubungi selama cuti', $renderedHtml);
        $this->assertStringContainsString('SELAMA CUTI TUGAS DIGANTIKAN OLEH', $renderedHtml);
        $this->assertStringContainsString('Surabaya,', $renderedHtml);
        $this->assertStringNotContainsString('Tangerang', $renderedHtml);
        $this->assertStringContainsString('Pemohon Cuti,', $renderedHtml);
        $this->assertStringContainsString('Persetujuan Atasan,', $renderedHtml);
        $this->assertStringContainsString('HR & Regulatory', $renderedHtml);
        $this->assertStringContainsString('LOGISTIK DARAT STAFF - SLI', $renderedHtml);
        $this->assertStringContainsString('GENERAL MANAGER BISNIS - SLI', $renderedHtml);
        $this->assertStringContainsString('HR MANAGER - SLI', $renderedHtml);
        $this->assertStringContainsString('Catatan', $renderedHtml);
        $this->assertStringContainsString('Perhatikan :', $renderedHtml);
        $this->assertStringContainsString('Surat permohonan cuti ini harus diajukan minimal 1 minggu sebelum cuti dijalankan.', $renderedHtml);
        $this->assertStringContainsString('Sebelum ada persetujuan dari atasan, tidak diperkenankan untuk meninggalkan/mendahului cuti', $renderedHtml);

        // Submitter name & Replacement employee name
        $this->assertStringContainsString(htmlspecialchars($employee->name), $renderedHtml);
        $this->assertStringContainsString(htmlspecialchars($pengganti->name), $renderedHtml);
        $this->assertStringContainsString('081234567890', $renderedHtml);

        // 2. Test Stream PDF download via route
        $pdfStreamResponse = $this->get(route('submissions.pdf-stream', $submission->id));
        $pdfStreamResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pdfStreamResponse->headers->get('Content-Type'));
    }

    public function test_new_hc_forms_catalog_auto_calculations_and_unified_pdf_templates(): void
    {
        $employee = User::where('username', 'nuraini')->first();
        $pdfService = app(\App\Services\PdfService::class);

        $expectedForms = [
            'FIMP' => 'FORM-IZIN-HC-002',
            'FLH' => 'FORM-LEMBUR-HC-003',
            'FPTK' => 'FORM-PTK-HC-004',
            'FBPD' => 'FORM-BPD-HC-005',
            'FSPPD' => 'FORM-SPPD-HC-006',
            'FPP' => 'FORM-PELATIHAN-HC-007',
        ];

        foreach ($expectedForms as $code => $identifier) {
            $ft = FormType::where('code', $code)->first();
            $this->assertNotNull($ft, "FormType {$code} should exist");
            $this->assertEquals($identifier, $ft->form_identifier);
            $this->assertTrue($ft->is_active);
            $this->assertEquals(2, $ft->workflow->steps->count(), "FormType {$code} should have 2-step GM->HCM workflow");
        }

        $this->actingAs($employee);

        // 1. Test FLH (Lembur) auto-calculation & PDF
        $formFlh = FormType::where('code', 'FLH')->first();
        $this->post(route('forms.submit', $formFlh->id), [
            'action' => 'submit',
            'submission_title' => 'Lembur Stock Opname',
            'tanggal_lembur' => '2026-11-12',
            'jenis_hari' => 'hari_kerja',
            'jam_mulai' => '17:30',
            'jam_selesai' => '20:00',
            'tugas_dikerjakan' => 'Rekonsiliasi surat jalan pengiriman wilayah Jawa',
            'dukungan_dibutuhkan' => 'Akses ruang arsip',
        ]);
        $flhSub = FormSubmission::where('form_type_id', $formFlh->id)->latest()->first();
        $this->assertEquals('2 Jam 30 Menit', $flhSub->getValue('total_jam_lembur'));
        $flhHtml = $pdfService->renderHtml($flhSub, $formFlh->pdfTemplate);
        $this->assertStringContainsString('FORM-LEMBUR-HC-003', $flhHtml);
        $this->assertStringContainsString('2 Jam 30 Menit', $flhHtml);
        $this->assertStringContainsString('ODYSSEUS SANTOSO', $flhHtml);
        $this->assertStringContainsString('IMELDA INGKIRIWANG', $flhHtml);

        // 2. Test FPP (Permohonan Pelatihan) auto-sum rincian biaya & PDF
        $formFpp = FormType::where('code', 'FPP')->first();
        $this->post(route('forms.submit', $formFpp->id), [
            'action' => 'submit',
            'submission_title' => 'Pengajuan Pelatihan Supply Chain',
            'nama_program' => 'Certified Supply Chain Specialist',
            'penyelenggara' => 'Institut Logistik Indonesia',
            'tempat_pelatihan' => 'Hotel Mercure Jakarta',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-03',
            'rincian_biaya' => [
                ['keterangan' => 'Biaya Pendaftaran & Modul', 'nominal' => '1250000'],
                ['keterangan' => 'Biaya Sertifikasi & Ujian', 'nominal' => '500000'],
            ],
            'sasaran_pelatihan' => 'Meningkatkan efisiensi routing armada perusahaan.',
        ]);
        $fppSub = FormSubmission::where('form_type_id', $formFpp->id)->latest()->first();
        $this->assertEquals('1750000', $fppSub->getValue('total_biaya'));
        $fppHtml = $pdfService->renderHtml($fppSub, $formFpp->pdfTemplate);
        $this->assertStringContainsString('FORM-PELATIHAN-HC-007', $fppHtml);
        $this->assertStringContainsString('FORMULIR PERMOHONAN PELATIHAN', $fppHtml);
        $this->assertStringContainsString('Rp 1.750.000,00', $fppHtml);
        $this->assertStringContainsString('Satu Juta Tujuh Ratus Lima Puluh Ribu Rupiah', $fppHtml);
        $this->assertStringContainsString('TOTAL BIAYA PELATIHAN', $fppHtml);
        $this->assertStringContainsString('HR & Regulatory', $fppHtml);

        // Stream FPP PDF works without DOMPDF errors
        $fppPdf = $this->get(route('submissions.pdf-stream', $fppSub->id));
        $fppPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $fppPdf->headers->get('Content-Type'));

        // 3. Test FBPD (Biaya Perjalanan Dinas) auto calculation with repeatable Biaya Lain-lain
        $formFbpd = FormType::where('code', 'FBPD')->first();
        $this->post(route('forms.submit', $formFbpd->id), [
            'action' => 'submit',
            'submission_title' => 'Biaya Perjalanan Dinas Merauke',
            'wilayah_dinas' => 'dalam_negeri',
            'tempat_tujuan' => 'Merauke, Papua Selatan',
            'uraian_tugas' => 'Audit gudang logistik area Merauke',
            'tanggal_berangkat' => '2026-11-20',
            'jam_berangkat' => '06:00',
            'tanggal_kembali' => '2026-11-22',
            'jam_kembali' => '18:00',
            'transportasi' => ['pesawat', 'kendaraan_perusahaan'],
            'penginapan' => ['hotel'],
            'passport' => 'tidak_perlu',
            'hari_uang_makan' => '3',
            'tarif_uang_makan' => '150000',
            'hari_uang_transport' => '3',
            'tarif_uang_transport' => '100000',
            'biaya_lain_lain' => [
                ['nama_biaya' => 'Tiket Pesawat PP', 'nominal' => '1500000'],
                ['nama_biaya' => 'Hotel 2 Malam', 'nominal' => '1000000'],
            ],
        ]);
        $fbpdSub = FormSubmission::where('form_type_id', $formFbpd->id)->latest()->first();
        $this->assertEquals('450000', $fbpdSub->getValue('total_uang_makan'));
        $this->assertEquals('300000', $fbpdSub->getValue('total_uang_transport'));
        $this->assertEquals('3250000', $fbpdSub->getValue('total_biaya_dinas'));
        $fbpdHtml = $pdfService->renderHtml($fbpdSub, $formFbpd->pdfTemplate);
        $this->assertStringContainsString('FORM-BPD-HC-005', $fbpdHtml);
        $this->assertStringContainsString('Tiket Pesawat PP', $fbpdHtml);
        $this->assertStringContainsString('Hotel 2 Malam', $fbpdHtml);
        $this->assertStringContainsString('Rp 2.500.000,00', $fbpdHtml);
        $this->assertStringContainsString('Rp 3.250.000,00', $fbpdHtml);
        $this->assertStringContainsString('Tiga Juta Dua Ratus Lima Puluh Ribu Rupiah', $fbpdHtml);

        // 4. Verify remaining 3 HC forms (FIMP, FPTK, FSPPD) stream cleanly to PDF
        foreach (['FIMP', 'FPTK', 'FSPPD'] as $c) {
            $ft = FormType::where('code', $c)->first();
            $res = $this->actingAs(User::where('username', 'admin')->first())
                ->get(route('admin.pdf-templates.preview', $ft->id));
            $res->assertStatus(200);
            $this->assertStringContainsString('application/pdf', $res->headers->get('Content-Type'));
        }
    }

    public function test_admin_can_toggle_and_delete_forms_in_master_builder(): void
    {
        $admin = User::where('username', 'admin')->first();
        $employee = User::where('username', 'nuraini')->first();
        $formFpb = FormType::where('code', 'FPB')->first();

        // 1. Admin deactivates FPB
        $this->actingAs($admin)
            ->post(route('admin.forms.toggle', $formFpb->id))
            ->assertRedirect();

        $formFpb->refresh();
        $this->assertFalse($formFpb->is_active);

        // 2. Employee cannot apply deactivated form
        $this->actingAs($employee)
            ->get(route('forms.apply', $formFpb->id))
            ->assertRedirect(route('submissions.create'));

        // 3. Admin reactivates FPB
        $this->actingAs($admin)
            ->post(route('admin.forms.toggle', $formFpb->id))
            ->assertRedirect();
        $formFpb->refresh();
        $this->assertTrue($formFpb->is_active);

        // 4. Admin creates a dummy unused form and deletes it
        $this->actingAs($admin)
            ->post(route('admin.forms.store'), [
                'code' => 'FDUMMY',
                'form_identifier' => 'FORM-DUMMY-HC-099',
                'name' => 'Formulir Percobaan Dihapus',
                'category' => 'Umum',
                'document_number_prefix' => 'SLI/DUMMY',
            ]);

        $dummy = FormType::where('code', 'FDUMMY')->first();
        $this->assertNotNull($dummy);

        $this->actingAs($admin)
            ->delete(route('admin.forms.destroy', $dummy->id))
            ->assertRedirect(route('admin.forms.index'));

        $this->assertDatabaseMissing('form_types', ['code' => 'FDUMMY']);
    }

    public function test_pdf_template_preview_renders_blank_form_with_all_attributes_and_no_submission_data(): void
    {
        $admin = User::where('username', 'admin')->first();
        $employee = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $pdfService = app(\App\Services\PdfService::class);

        // Even when an actual filled submission exists for FPC, preview MUST render a blank template
        $formFpc = FormType::where('code', 'FPC')->first();
        $this->actingAs($employee)->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Data Nyata Tidak Boleh Muncul Di Preview',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-03',
            'jumlah_hari' => '3',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Alasan Rahasia Karyawan 999',
            'no_telepon' => '08999998888',
        ]);

        $period = now()->timezone('Asia/Jakarta')->format('Ym');

        // Assert all 8 core forms + FPB/FPD stream PDF cleanly & have unified heading + auto doc number
        $allCodes = ['FPC', 'FIMP', 'FLH', 'FPTK', 'FBPD', 'FSPPD', 'FPP', 'FPB', 'FPD'];
        foreach ($allCodes as $code) {
            $ft = FormType::where('code', $code)->first();
            $this->assertNotNull($ft);

            $blankHtml = $pdfService->renderBlankHtml($ft);

            // Must NOT contain fake dummy employee or existing submission data
            $this->assertStringNotContainsString('Budi Setiawan', $blankHtml, "{$code} blank preview must not contain dummy Budi Setiawan");
            $this->assertStringNotContainsString('SLI-EMP-101', $blankHtml, "{$code} blank preview must not contain dummy NIP");
            $this->assertStringNotContainsString('[SIGNED ELEKTRONIK]', $blankHtml, "{$code} blank preview must not show signed stamp");
            $this->assertStringNotContainsString('[Menunggu Verifikasi Atasan]', $blankHtml, "{$code} blank preview must not show pending verifier status");
            $this->assertStringNotContainsString('Tidak ada catatan khusus dari verifier.', $blankHtml, "{$code} blank preview must leave notes box empty");
            $this->assertStringNotContainsString('Alasan Rahasia Karyawan 999', $blankHtml, "{$code} blank preview must not expose existing submission values");
            $this->assertStringContainsString('<table class="table-header">', $blankHtml, "{$code} blank preview must use unified header layout");
            $this->assertStringContainsString("No. Formulir: <strong>{$ft->form_identifier}</strong>", $blankHtml, "{$code} blank preview must show official form ID");
            $this->assertStringContainsString("No. Dokumen: <strong>{$ft->document_number_prefix}/{$period}/", $blankHtml, "{$code} blank preview must auto-populate document number");
            $this->assertStringNotContainsString('....... / ......', $blankHtml, "{$code} blank preview must not leave dotted document number");
            $this->assertStringContainsString('Surabaya,', $blankHtml, "{$code} blank preview must show Surabaya city");
            $this->assertStringNotContainsString('Tangerang', $blankHtml, "{$code} blank preview must not contain Tangerang");
            $this->assertStringContainsString('Jabatan: ....................', $blankHtml, "{$code} blank preview must include position placeholder under signature");
            $this->assertDoesNotMatchRegularExpression('/\{\{[a-zA-Z0-9_.]+\}\}/', $blankHtml, "{$code} blank preview must not leave unresolved placeholders");

            // Preview PDF route responds 200 application/pdf
            $res = $this->actingAs($admin)->get(route('admin.pdf-templates.preview', $ft->id));
            $res->assertStatus(200);
            $this->assertStringContainsString('application/pdf', $res->headers->get('Content-Type'));
        }

        // Verify specific attributes & auto next sequence number for FPC
        $fpcHtml = $pdfService->renderBlankHtml(FormType::where('code', 'FPC')->first());
        $this->assertStringContainsString('FORM-CUTI-HC-001', $fpcHtml);
        $this->assertStringContainsString("SLI/FPC/{$period}/0002", $fpcHtml);
        $this->assertStringContainsString('Cuti Tahunan', $fpcHtml);
        $this->assertStringContainsString('Cuti Sakit', $fpcHtml);
        $this->assertStringContainsString('..../..../........', $fpcHtml);
        $this->assertStringNotContainsString('.... / .... / 20....', $fpcHtml);
        $this->assertStringNotContainsString('20....', $fpcHtml);
        $this->assertStringContainsString('( .............................. )', $fpcHtml);
        $this->assertStringNotContainsString('IMELDA INGKIRIWANG', $fpcHtml);

        $fimpHtml = $pdfService->renderBlankHtml(FormType::where('code', 'FIMP')->first());
        $this->assertStringContainsString('Meninggalkan Pekerjaan Lebih Awal', $fimpHtml);
        $this->assertStringContainsString('Izin Datang Terlambat', $fimpHtml);

        $fbpdHtml = $pdfService->renderBlankHtml(FormType::where('code', 'FBPD')->first());
        $this->assertStringContainsString('Dalam Negeri', $fbpdHtml);
        $this->assertStringContainsString('Nama Biaya (Tiket / Hotel / Lain-lain)', $fbpdHtml);
        $this->assertStringContainsString('Rp ....................', $fbpdHtml);
        $this->assertStringNotContainsString('&nbsp; (&nbsp;)', $fbpdHtml);

        $fsppdHtml = $pdfService->renderBlankHtml(FormType::where('code', 'FSPPD')->first());
        $this->assertStringContainsString('Penugasan Operasional / Inspeksi Lapangan', $fsppdHtml);
        $this->assertStringContainsString('Rundown Perjalanan / Kegiatan', $fsppdHtml);
        $this->assertStringContainsString('Penjelasan / Target Tujuan', $fsppdHtml);

        $fppHtml = $pdfService->renderBlankHtml(FormType::where('code', 'FPP')->first());
        $this->assertStringContainsString('Keterangan Biaya (Pendaftaran / Modul / Akomodasi / Sertifikat)', $fppHtml);
        $this->assertStringContainsString('TOTAL BIAYA PELATIHAN', $fppHtml);

        $fpbHtml = $pdfService->renderBlankHtml(FormType::where('code', 'FPB')->first());
        $this->assertStringContainsString('FORMULIR PERMINTAAN BARANG (FPB)', $fpbHtml);
        $this->assertStringContainsString('FORM-BARANG-OPS-001', $fpbHtml);
        $this->assertStringContainsString("SLI/FPB/{$period}/0001", $fpbHtml);
        $this->assertStringContainsString('Keperluan &amp; Justifikasi Permintaan', $fpbHtml);
        $this->assertStringContainsString('Lokasi Penyerahan / Drop Point', $fpbHtml);
        $this->assertStringContainsString('Daftar Rincian Barang yang Diminta', $fpbHtml);
        $this->assertStringContainsString('Spesifikasi / Merk', $fpbHtml);

        $fpdHtml = $pdfService->renderBlankHtml(FormType::where('code', 'FPD')->first());
        $this->assertStringContainsString('FORMULIR PERJALANAN DINAS', $fpdHtml);
        $this->assertStringContainsString('FORM-DINAS-OPS-002', $fpdHtml);
        $this->assertStringContainsString("SLI/FPD/{$period}/0001", $fpdHtml);

        // Verify newly created custom Form Builder form renders complete blank default template with unified header
        $this->actingAs($admin)->post(route('admin.forms.store'), [
            'code' => 'FKOSONG',
            'form_identifier' => 'FORM-KOSONG-HC-098',
            'name' => 'Formulir Custom Builder Kosong',
            'category' => 'Operasional',
            'document_number_prefix' => 'SLI/FKS',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $customFt = FormType::where('code', 'FKOSONG')->first();
        $this->actingAs($admin)->post(route('admin.forms.fields.store', $customFt->id), [
            'label' => 'Kategori Permohonan',
            'type' => 'radio',
            'raw_options' => "Reguler\nPrioritas",
            'column_width' => 'col-span-6',
            'is_required' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($admin)->post(route('admin.forms.fields.store', $customFt->id), [
            'label' => 'Rincian Anggaran',
            'type' => 'table_repeater',
            'repeater_columns_raw' => "item|Nama Item|text\nnominal|Biaya (Rp)|currency",
            'column_width' => 'col-span-12',
            'is_required' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $customBlankHtml = $pdfService->renderBlankHtml($customFt->fresh());
        $this->assertStringContainsString('<table class="table-header">', $customBlankHtml);
        $this->assertStringContainsString('FORM-KOSONG-HC-098', $customBlankHtml);
        $this->assertStringContainsString("SLI/FKS/{$period}/0001", $customBlankHtml);
        $this->assertStringContainsString('FORMULIR KOSONG (TEMPLATE)', $customBlankHtml);
        $this->assertStringContainsString('Kategori Permohonan', $customBlankHtml);
        $this->assertStringContainsString('Reguler', $customBlankHtml);
        $this->assertStringContainsString('Prioritas', $customBlankHtml);
        $this->assertStringContainsString('Rincian Anggaran', $customBlankHtml);
        $this->assertStringContainsString('Biaya (Rp)', $customBlankHtml);
        $this->assertStringContainsString('Surabaya,', $customBlankHtml);
        $this->assertStringContainsString('( .............................. )', $customBlankHtml);
        $this->assertStringContainsString('Jabatan: ....................', $customBlankHtml);

        // Verify SubmissionService::generateDocumentNumber skips highest sequence cleanly even after deletions
        $fpcFt = FormType::where('code', 'FPC')->first();
        $firstFpc = FormSubmission::where('form_type_id', $fpcFt->id)->first();
        FormSubmission::create([
            'form_type_id' => $fpcFt->id,
            'form_version' => 1,
            'document_number' => "SLI/FPC/{$period}/0002",
            'title' => 'Dummy Second FPC',
            'status' => FormSubmission::STATUS_WAITING_APPROVAL,
            'user_id' => $employee->id,
            'submitted_by' => $employee->id,
            'submitted_at' => now(),
            'submitter_name' => $employee->name,
            'submitter_employee_id' => $employee->employee_id ?? 'SLI-EMP-' . $employee->id,
        ]);
        $firstFpc->delete();
        $this->assertEquals("SLI/FPC/{$period}/0003", app(SubmissionService::class)->generateDocumentNumber($fpcFt));
    }

    public function test_signature_city_surabaya_positions_and_wib_timezone_accuracy(): void
    {
        $this->assertEquals('Asia/Jakarta', config('app.timezone'));

        $employee = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $gmBisnis = User::where('username', 'odysseus')->first();
        $hcManager = User::where('username', 'imelda.i')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        $this->travelTo(\Carbon\Carbon::create(2026, 11, 10, 9, 17, 35, 'Asia/Jakarta'));

        $this->actingAs($employee)->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Test Timezone WIB',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '2026-11-16',
            'tanggal_selesai' => '2026-11-17',
            'jumlah_hari' => '2',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Urusan keluarga Surabaya',
            'no_telepon' => '081234567890',
        ]);

        $submission = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $this->assertEquals('2026-11-10 09:17:35', $submission->submitted_at->format('Y-m-d H:i:s'));

        $approvalService = app(ApprovalService::class);

        $this->travelTo(\Carbon\Carbon::create(2026, 11, 10, 9, 25, 10, 'Asia/Jakarta'));
        $approvalService->approve($submission->fresh(), $pengganti, 'OK handover');

        $this->travelTo(\Carbon\Carbon::create(2026, 11, 10, 9, 30, 8, 'Asia/Jakarta'));
        $approvalService->approve($submission->fresh(), $gmBisnis, 'Setuju');

        $this->travelTo(\Carbon\Carbon::create(2026, 11, 10, 9, 30, 39, 'Asia/Jakarta'));
        $approvalService->approve($submission->fresh(), $hcManager, 'Approved HCM');

        $submission->refresh()->load(['approvals.user.position', 'formType.pdfTemplate']);
        $pdfService = app(\App\Services\PdfService::class);
        $fpcHtml = $pdfService->renderHtml($submission, $submission->formType->pdfTemplate);

        // City must be Surabaya with dd/mm/yyyy WIB submission date
        $this->assertStringContainsString('Surabaya, 10/11/2026', $fpcHtml);
        $this->assertStringContainsString('16/11/2026', $fpcHtml);
        $this->assertStringContainsString('17/11/2026', $fpcHtml);
        $this->assertStringNotContainsString('Surabaya, 10 November 2026', $fpcHtml);
        $this->assertStringNotContainsString('Tangerang', $fpcHtml);

        // Names & positions underneath every signer
        $this->assertStringContainsString('( ' . htmlspecialchars($employee->name) . ' )', $fpcHtml);
        $this->assertStringContainsString('LOGISTIK DARAT STAFF - SLI', $fpcHtml);
        $this->assertStringContainsString('( ' . htmlspecialchars($gmBisnis->name) . ' )', $fpcHtml);
        $this->assertStringContainsString('GENERAL MANAGER BISNIS - SLI', $fpcHtml);
        $this->assertStringContainsString('( ' . htmlspecialchars($hcManager->name) . ' )', $fpcHtml);
        $this->assertStringContainsString('HR MANAGER - SLI', $fpcHtml);

        // Exact WIB timestamps (09:17 / 09:30 WIB, NOT UTC 02:17 / 02:30)
        $this->assertStringContainsString('10/11/2026 09:17 WIB', $fpcHtml);
        $this->assertStringContainsString('10/11/2026 09:30 WIB', $fpcHtml);
        $this->assertStringNotContainsString('02:17 WIB', $fpcHtml);
        $this->assertStringNotContainsString('02:30 WIB', $fpcHtml);

        // Also verify default signature builder (FPB) renders Surabaya + positions + accurate WIB
        $formFpb = FormType::where('code', 'FPB')->first();
        $this->actingAs($employee)->post(route('forms.submit', $formFpb->id), [
            'action' => 'submit',
            'submission_title' => 'FPB Signature Verification',
            'keperluan' => 'Operasional Depo Surabaya',
            'tanggal_dibutuhkan' => '2026-11-20',
            'lokasi_penyerahan' => 'Depo Operasional Surabaya Barat',
            'items' => [
                ['nama_barang' => 'Tali Strap', 'qty' => '5', 'satuan' => 'Roll', 'spesifikasi' => '5 Ton'],
            ],
        ]);
        $fpbSub = FormSubmission::where('form_type_id', $formFpb->id)->latest()->first();

        $this->travelTo(\Carbon\Carbon::create(2026, 11, 10, 9, 40, 12, 'Asia/Jakarta'));
        $approvalService->approve($fpbSub->fresh(), $gmBisnis, 'OK FPB');

        $this->travelTo(\Carbon\Carbon::create(2026, 11, 10, 9, 45, 22, 'Asia/Jakarta'));
        $approvalService->approve($fpbSub->fresh(), $hcManager, 'Approved FPB');

        $fpbHtml = $pdfService->renderHtml($fpbSub->fresh(['approvals', 'formType.pdfTemplate']), $formFpb->pdfTemplate);
        $this->assertStringContainsString('Surabaya, 10/11/2026', $fpbHtml);
        $this->assertStringContainsString('20/11/2026', $fpbHtml);
        $this->assertStringNotContainsString('2026-11-20', $fpbHtml);
        $this->assertStringContainsString('( ' . htmlspecialchars($employee->name) . ' )', $fpbHtml);
        $this->assertStringContainsString('LOGISTIK DARAT STAFF - SLI', $fpbHtml);
        $this->assertStringContainsString('GENERAL MANAGER BISNIS - SLI', $fpbHtml);
        $this->assertStringContainsString('HR MANAGER - SLI', $fpbHtml);
        $this->assertStringContainsString('10/11/2026 09:30 WIB', $fpbHtml);
        $this->assertStringContainsString('10/11/2026 09:40 WIB', $fpbHtml);
        $this->assertStringContainsString('10/11/2026 09:45 WIB', $fpbHtml);

        $this->travelBack();
    }

    public function test_all_dates_use_dd_mm_yyyy_format_across_inputs_views_filters_and_pdfs(): void
    {
        // 1. Model helpers avoid slash-date confusion and format reliably
        $this->assertEquals('2026-11-16', FormSubmission::normalizeDateIso('16/11/2026'));
        $this->assertEquals('2026-01-06', FormSubmission::normalizeDateIso('6 / 1 / 2026'));
        $this->assertEquals('2026-11-10', FormSubmission::normalizeDateIso('2026-11-10'));
        $this->assertNull(FormSubmission::normalizeDateIso('31/02/2026'));
        $this->assertEquals('16/11/2026', FormSubmission::formatDateDisplay('2026-11-16'));
        $this->assertEquals('10/11/2026 s/d 12/11/2026', FormSubmission::formatDateRangeDisplay([
            'start' => '2026-11-10',
            'end' => '12/11/2026',
        ]));

        $employee = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $admin = User::where('username', 'admin')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        $this->travelTo(\Carbon\Carbon::create(2026, 11, 10, 10, 15, 0, 'Asia/Jakarta'));

        // 2. Save Draft FPC using dd/mm/yyyy input strings & verify calculation + edit view
        $this->actingAs($employee)->post(route('forms.submit', $formFpc->id), [
            'action' => 'draft',
            'submission_title' => 'Draft Cuti DDMMYYYY',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '16/11/2026',
            'tanggal_selesai' => '18/11/2026',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Keperluan keluarga',
            'no_telepon' => '081234567890',
        ])->assertRedirect();

        $draftFpc = FormSubmission::where('user_id', $employee->id)->latest()->first();
        $this->assertEquals('2026-11-16', $draftFpc->getValue('tanggal_mulai'));
        $this->assertEquals('2026-11-18', $draftFpc->getValue('tanggal_selesai'));
        $this->assertEquals('3', $draftFpc->getValue('jumlah_hari'));
        $this->assertEquals('9', $draftFpc->getValue('sisa_cuti'));

        $editRes = $this->actingAs($employee)->get(route('submissions.edit', $draftFpc->id));
        $editRes->assertOk();
        $editRes->assertSee('value="16/11/2026"', false);
        $editRes->assertSee('value="18/11/2026"', false);
        $editRes->assertSee('placeholder="dd/mm/yyyy"', false);

        // Submit the draft and inspect UI pages across roles
        $this->actingAs($employee)->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_id' => $draftFpc->id,
            'submission_title' => 'Submit Cuti DDMMYYYY',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '16/11/2026',
            'tanggal_selesai' => '18/11/2026',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Keperluan keluarga',
            'no_telepon' => '081234567890',
        ])->assertRedirect();

        $showRes = $this->actingAs($employee)->get(route('submissions.show', $draftFpc->id));
        $showRes->assertOk();
        $showRes->assertSee('10/11/2026 10:15:00 WIB');
        $showRes->assertSee('16/11/2026');
        $showRes->assertSee('18/11/2026');
        $showRes->assertDontSee('10 Nov 2026');
        $showRes->assertDontSee('2026-11-16');
        $showRes->assertDontSee('2026-11-18');

        $indexRes = $this->actingAs($employee)->get(route('submissions.index'));
        $indexRes->assertOk();
        $indexRes->assertSee('10/11/2026 10:15 WIB');
        $indexRes->assertDontSee('10 Nov 2026');

        // Verifier views (inbox, handover, review, dashboard)
        $dashRes = $this->actingAs($pengganti)->get(route('dashboard'));
        $dashRes->assertOk();
        $dashRes->assertSee('10/11/2026 10:15 WIB');
        $dashRes->assertDontSee('10 Nov 2026');

        $verIndexRes = $this->actingAs($pengganti)->get(route('verifier.index', ['form_type_id' => $draftFpc->form_type_id]));
        $verIndexRes->assertOk();
        $verIndexRes->assertSee('10/11/2026 10:15 WIB');
        $verIndexRes->assertDontSee('10 Nov 2026');

        $handoverRes = $this->actingAs($pengganti)->get(route('verifier.handover'));
        $handoverRes->assertOk();
        $handoverRes->assertSee('16/11/2026 s/d 18/11/2026');

        $reviewRes = $this->actingAs($pengganti)->get(route('verifier.review', $draftFpc->id));
        $reviewRes->assertOk();
        $reviewRes->assertSee('16/11/2026');
        $reviewRes->assertSee('18/11/2026');
        $reviewRes->assertDontSee('2026-11-16');

        $this->travelTo(\Carbon\Carbon::create(2026, 11, 10, 10, 20, 30, 'Asia/Jakarta'));
        $this->actingAs($pengganti)->post(route('verifier.approve', $draftFpc->id), [
            'notes' => 'Handover ok',
        ])->assertRedirect();

        $historyRes = $this->actingAs($pengganti)->get(route('verifier.history', ['form_type_id' => $draftFpc->form_type_id]));
        $historyRes->assertOk();
        $historyRes->assertSee('10/11/2026 10:20:30 WIB');
        $historyRes->assertDontSee('10 Nov 2026');

        // 3. Submit FSPPD with dd/mm/yyyy in both scalar date & table_repeater date column
        $formFsppd = FormType::where('code', 'FSPPD')->first();
        $this->actingAs($employee)->post(route('forms.submit', $formFsppd->id), [
            'action' => 'submit',
            'submission_title' => 'SPPD Test DDMMYYYY',
            'penerima_tugas_nama' => $employee->name,
            'tujuan_kota' => 'Surabaya - Makassar',
            'alasan_perjalanan' => 'tugas_lembaga',
            'tanggal_berangkat' => '21/11/2026',
            'tanggal_kembali' => '23/11/2026',
            'rundown_perjalanan' => [
                ['tanggal' => '22/11/2026', 'jam' => '09:00', 'rundown' => 'Inspeksi Depo', 'lokasi' => 'Makassar', 'penjelasan' => 'Audit stok'],
            ],
        ])->assertRedirect();

        $sppdSub = FormSubmission::where('form_type_id', $formFsppd->id)->latest()->first();
        $sppdShow = $this->actingAs($employee)->get(route('submissions.show', $sppdSub->id));
        $sppdShow->assertOk();
        $sppdShow->assertSee('21/11/2026');
        $sppdShow->assertSee('22/11/2026');
        $sppdShow->assertSee('23/11/2026');
        $sppdShow->assertDontSee('2026-11-22');

        $pdfService = app(\App\Services\PdfService::class);
        $sppdHtml = $pdfService->renderHtml($sppdSub->fresh(['approvals', 'values', 'formType.fields', 'formType.pdfTemplate']));
        $this->assertStringContainsString('Surabaya, 10/11/2026', $sppdHtml);
        $this->assertStringContainsString('21/11/2026', $sppdHtml);
        $this->assertStringContainsString('22/11/2026', $sppdHtml);
        $this->assertStringContainsString('23/11/2026', $sppdHtml);
        $this->assertStringNotContainsString('2026-11-22', $sppdHtml);

        // 4. Custom Form Builder form with date_range & date
        $this->actingAs($admin)->post(route('admin.forms.store'), [
            'code' => 'FDATERANGE',
            'form_identifier' => 'FORM-RANGE-HC-099',
            'name' => 'Formulir Jadwal Kegiatan',
            'category' => 'Operasional',
            'document_number_prefix' => 'SLI/FDR',
        ])->assertRedirect();
        $rangeFt = FormType::where('code', 'FDATERANGE')->first();
        $this->actingAs($admin)->post(route('admin.forms.fields.store', $rangeFt->id), [
            'label' => 'Periode Kegiatan',
            'type' => 'date_range',
            'column_width' => 'col-span-6',
            'is_required' => true,
        ])->assertRedirect();

        $this->actingAs($employee)->post(route('forms.submit', $rangeFt->id), [
            'action' => 'submit',
            'submission_title' => 'Jadwal Operasi',
            'periode_kegiatan' => [
                'start' => '24/11/2026',
                'end' => '26/11/2026',
            ],
        ])->assertRedirect();

        $rangeSub = FormSubmission::where('form_type_id', $rangeFt->id)->latest()->first();
        $rangeShow = $this->actingAs($employee)->get(route('submissions.show', $rangeSub->id));
        $rangeShow->assertOk();
        $rangeShow->assertSee('24/11/2026 s/d 26/11/2026');
        $rangeShow->assertDontSee('2026-11-24');

        $rangePdfHtml = $pdfService->renderHtml($rangeSub->fresh(['approvals', 'values', 'formType.fields', 'formType.pdfTemplate']));
        $this->assertStringContainsString('24/11/2026 s/d 26/11/2026', $rangePdfHtml);
        $this->assertStringNotContainsString('2026-11-24', $rangePdfHtml);

        // 5. Audit trail accepts dd/mm/yyyy filter params and preserves dd/mm/yyyy display
        $auditRes = $this->actingAs($admin)->get(route('admin.audit.index', [
            'date_from' => '10/11/2026',
            'date_to' => '12/11/2026',
        ]));
        $auditRes->assertOk();
        $auditRes->assertSee('value="10/11/2026"', false);
        $auditRes->assertSee('value="12/11/2026"', false);
        $auditRes->assertSee('SUBMIT_DOCUMENT');

        $this->travelBack();
    }

    public function test_bod_routing_for_gms_nuron_charina_and_imelda(): void
    {
        $bodEndang = User::where('username', 'lieyin')->first();
        $imelda = User::where('username', 'imelda.i')->first();
        $odysseus = User::where('username', 'odysseus')->first();
        $sianLie = User::where('username', 'sianlie')->first();
        $wahyuGm = User::where('username', 'wahyufirmansyah')->first();
        $nuron = User::where('username', 'nuronkarimatun')->first();
        $charina = User::where('username', 'charina.ga')->first();
        $hcColleague = User::where('username', 'rani.ap')->first();

        $this->assertNotNull($bodEndang);
        $this->assertNotNull($imelda);

        // Verify seeded Level 2 & Level 3 configuration for BOD-routed users
        foreach ([$odysseus, $sianLie, $wahyuGm, $nuron, $charina] as $u) {
            $this->assertEquals($bodEndang->id, $u->approver_level2_id, "{$u->username} must default Level 2 approver to BOD ENDANG HARTANTI");
            $this->assertFalse($u->skip_level2_approval);
            $this->assertEquals($imelda->id, $u->approver_level3_id);
            $this->assertFalse($u->skip_level3_approval);
        }

        $this->assertEquals($bodEndang->id, $imelda->approver_level2_id);
        $this->assertFalse($imelda->skip_level2_approval);
        $this->assertNull($imelda->approver_level3_id);
        $this->assertTrue($imelda->skip_level3_approval);

        $formFpb = FormType::where('code', 'FPB')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        // GMs, Nuron, and Charina submit FPB -> Stage 1 is BOD Endang, Stage 2 is HCM Imelda
        foreach ([$odysseus, $sianLie, $wahyuGm, $nuron, $charina] as $applicant) {
            $this->actingAs($applicant)->post(route('forms.submit', $formFpb->id), [
                'action' => 'submit',
                'submission_title' => "FPB BOD Test {$applicant->username}",
                'keperluan' => 'Kebutuhan operasional eksekutif',
                'tanggal_dibutuhkan' => '25/11/2026',
                'prioritas' => 'sedang',
                'lokasi_penyerahan' => 'Kantor Pusat Surabaya',
            ])->assertRedirect();

            $sub = FormSubmission::where('user_id', $applicant->id)->latest('id')->first();
            $approvals = $sub->approvals()->orderBy('step_order')->get();

            $this->assertCount(2, $approvals, "{$applicant->username} FPB should have BOD + HCM steps");
            $this->assertEquals($bodEndang->id, $approvals[0]->user_id);
            $this->assertStringContainsString('BOD', $approvals[0]->step_name);
            $this->assertEquals($imelda->id, $approvals[1]->user_id);
        }

        // Imelda submits FPC with handover colleague Rani -> Pengganti (1) -> BOD Endang (2), Level 3 skipped!
        $this->actingAs($imelda)->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti HR Manager ke BOD',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '24/11/2026',
            'tanggal_selesai' => '25/11/2026',
            'pegawai_pengganti' => $hcColleague->id,
            'alasan_cuti' => 'Keperluan keluarga',
            'no_telepon' => '081299988877',
        ])->assertRedirect();

        $imeldaFpc = FormSubmission::where('user_id', $imelda->id)->latest('id')->first();
        $imeldaSteps = $imeldaFpc->approvals()->orderBy('step_order')->get();

        $this->assertCount(2, $imeldaSteps);
        $this->assertEquals(2, $imeldaFpc->total_steps);
        $this->assertEquals($hcColleague->id, $imeldaSteps[0]->user_id);
        $this->assertEquals($bodEndang->id, $imeldaSteps[1]->user_id);

        $approvalService = app(ApprovalService::class);
        $approvalService->approve($imeldaFpc->fresh(), $hcColleague, 'Siap backup');
        $approvalService->approve($imeldaFpc->fresh(), $bodEndang, 'Disetujui Direksi');

        $imeldaFpc->refresh()->load(['approvals.user.position', 'formType.pdfTemplate', 'user']);
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $imeldaFpc->status);

        $fpcHtml = app(\App\Services\PdfService::class)->renderHtml($imeldaFpc, $formFpc->pdfTemplate);
        $this->assertStringContainsString('ENDANG HARTANTI', $fpcHtml);
        $this->assertStringContainsString('Pemohon Cuti,', $fpcHtml);
        $this->assertStringContainsString('Persetujuan Atasan,', $fpcHtml);
        $this->assertStringContainsString('width: 50%', $fpcHtml);
        $this->assertStringNotContainsString('HR &amp; Regulatory', $fpcHtml);
        $this->assertStringNotContainsString('HR & Regulatory', $fpcHtml);
        $this->assertStringNotContainsString('[Tidak Diperlukan]', $fpcHtml);
        $this->assertStringNotContainsString('( - )', $fpcHtml);
    }

    public function test_master_user_configurable_and_optional_level2_and_level3_approvers(): void
    {
        $admin = User::where('username', 'admin')->first();
        $employee = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $customSpv = User::where('username', 'ahmadkhusaeri')->first();
        $imelda = User::where('username', 'imelda.i')->first();
        $formFpb = FormType::where('code', 'FPB')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        // Admin index/edit/create views expose configurable approval dropdowns & "(Opsional)"
        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Alur Approval (Lvl 2 &amp; Lvl 3)', false);
        $this->actingAs($admin)->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('Opsional / Tidak Ada');
        $editRes = $this->actingAs($admin)->get(route('admin.users.edit', $employee->id));
        $editRes->assertOk()->assertSee('Pengaturan Tingkatan Approval (Opsional)');

        // Validation blocks self-approval
        $this->actingAs($admin)->put(route('admin.users.update', $employee->id), [
            'name' => $employee->name,
            'employee_id' => $employee->employee_id,
            'username' => $employee->username,
            'email' => $employee->email,
            'division_id' => $employee->division_id,
            'department_id' => $employee->department_id,
            'position_id' => $employee->position_id,
            'approver_level2_id' => $employee->id,
            'approver_level3_id' => $imelda->id,
        ])->assertSessionHasErrors('approver_level2_id');

        // 1. Admin leaves Level 2 empty (optional skip), assigns Level 3 = Imelda
        $this->actingAs($admin)->put(route('admin.users.update', $employee->id), [
            'name' => $employee->name,
            'employee_id' => $employee->employee_id,
            'username' => $employee->username,
            'email' => $employee->email,
            'division_id' => $employee->division_id,
            'department_id' => $employee->department_id,
            'position_id' => $employee->position_id,
            'approver_level2_id' => '',
            'approver_level3_id' => $imelda->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'));

        $employee->refresh();
        $this->assertNull($employee->approver_level2_id);
        $this->assertTrue($employee->skip_level2_approval);
        $this->assertEquals($imelda->id, $employee->approver_level3_id);
        $this->assertFalse($employee->skip_level3_approval);

        // FPC skips Stage 2 -> Pegawai Pengganti (1) -> HR Manager (2)
        $this->actingAs($employee)->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Skip Level 2',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '26/11/2026',
            'tanggal_selesai' => '27/11/2026',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Urusan pribadi',
            'no_telepon' => '0812345678',
        ])->assertRedirect();

        $fpcSub = FormSubmission::where('user_id', $employee->id)->latest('id')->first();
        $fpcSteps = $fpcSub->approvals()->orderBy('step_order')->get();
        $this->assertCount(2, $fpcSteps);
        $this->assertEquals($pengganti->id, $fpcSteps[0]->user_id);
        $this->assertEquals($imelda->id, $fpcSteps[1]->user_id);

        // FPB skips Stage 2 -> directly to HR Manager (1 step)
        $this->actingAs($employee)->post(route('forms.submit', $formFpb->id), [
            'action' => 'submit',
            'submission_title' => 'FPB Skip Level 2',
            'keperluan' => 'ATK Surabaya',
            'tanggal_dibutuhkan' => '28/11/2026',
            'prioritas' => 'sedang',
            'lokasi_penyerahan' => 'Meja Admin Lantai 2',
        ])->assertRedirect();

        $fpbSkipL2 = FormSubmission::where('user_id', $employee->id)->latest('id')->first();
        $this->assertEquals(1, $fpbSkipL2->total_steps);
        $this->assertEquals($imelda->id, $fpbSkipL2->approvals()->first()->user_id);

        // 2. Admin assigns custom Level 2 ($customSpv) & skips Level 3 ('')
        $this->actingAs($admin)->put(route('admin.users.update', $employee->id), [
            'name' => $employee->name,
            'employee_id' => $employee->employee_id,
            'username' => $employee->username,
            'email' => $employee->email,
            'division_id' => $employee->division_id,
            'department_id' => $employee->department_id,
            'position_id' => $employee->position_id,
            'approver_level2_id' => $customSpv->id,
            'approver_level3_id' => '',
        ])->assertSessionHasNoErrors();

        $employee->refresh();
        $this->actingAs($employee)->post(route('forms.submit', $formFpb->id), [
            'action' => 'submit',
            'submission_title' => 'FPB Custom L2 Skip L3',
            'keperluan' => 'Perbaikan alat gudang',
            'tanggal_dibutuhkan' => '29/11/2026',
            'prioritas' => 'tinggi',
            'lokasi_penyerahan' => 'Gudang Surabaya',
        ])->assertRedirect();

        $fpbCustomL2 = FormSubmission::where('user_id', $employee->id)->latest('id')->first();
        $this->assertEquals(1, $fpbCustomL2->total_steps);
        $this->assertEquals($customSpv->id, $fpbCustomL2->approvals()->first()->user_id);

        // 3. Admin skips both Level 2 & Level 3 -> auto-completed 0-step submission
        $this->actingAs($admin)->put(route('admin.users.update', $employee->id), [
            'name' => $employee->name,
            'employee_id' => $employee->employee_id,
            'username' => $employee->username,
            'email' => $employee->email,
            'division_id' => $employee->division_id,
            'department_id' => $employee->department_id,
            'position_id' => $employee->position_id,
            'approver_level2_id' => '',
            'approver_level3_id' => '',
        ])->assertSessionHasNoErrors();

        $this->actingAs($employee->fresh())->post(route('forms.submit', $formFpb->id), [
            'action' => 'submit',
            'submission_title' => 'FPB Auto Completed Tanpa Approval',
            'keperluan' => 'Keperluan mendesak langsung selesai',
            'tanggal_dibutuhkan' => '30/11/2026',
            'prioritas' => 'urgent',
            'lokasi_penyerahan' => 'Kantor Surabaya',
        ])->assertRedirect();

        $autoDoneFpb = FormSubmission::where('user_id', $employee->id)->latest('id')->first();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $autoDoneFpb->status);
        $this->assertEquals(0, $autoDoneFpb->total_steps);

        // 4. Creating new user via admin.users.store saves configurable approvers cleanly
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Pegawai Baru Test Approval',
            'username' => 'pegawaibaru.test',
            'employee_id' => '999001',
            'email' => 'pegawaibaru.test@saranalogistikindonesia.com',
            'password' => 'rahasia123',
            'division_id' => $employee->division_id,
            'department_id' => $employee->department_id,
            'position_id' => $employee->position_id,
            'roles' => [$employee->roles->first()->name],
            'approver_level2_id' => $customSpv->id,
            'approver_level3_id' => '',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'));

        $newUser = User::where('username', 'pegawaibaru.test')->first();
        $this->assertNotNull($newUser);
        $this->assertEquals($customSpv->id, $newUser->approver_level2_id);
        $this->assertFalse($newUser->skip_level2_approval);
        $this->assertNull($newUser->approver_level3_id);
        $this->assertTrue($newUser->skip_level3_approval);
    }

    public function test_fpb_drop_point_text_and_24_hour_time_pickers_without_am_pm(): void
    {
        $admin = User::where('username', 'admin')->first();
        $employee = User::where('username', 'nuraini')->first();
        $formFpb = FormType::where('code', 'FPB')->first();
        $formFlh = FormType::where('code', 'FLH')->first();
        $formFimp = FormType::where('code', 'FIMP')->first();
        $formFbpd = FormType::where('code', 'FBPD')->first();

        // 1. Model 24h time normalizer unit checks
        $this->assertEquals('14:30', FormSubmission::normalizeTime24h('2:30 PM'));
        $this->assertEquals('00:00', FormSubmission::normalizeTime24h('12:00 AM'));
        $this->assertEquals('18:45', FormSubmission::normalizeTime24h('18:45'));
        $this->assertNull(FormSubmission::normalizeTime24h('25:99'));

        // 2. FPB drop point is plain text input, not <select> with wh_priok
        $fpbFormRes = $this->actingAs($employee)->get(route('forms.apply', $formFpb->id));
        $fpbFormRes->assertOk();
        $fpbFormRes->assertSee('name="lokasi_penyerahan"', false);
        $fpbFormRes->assertDontSee('value="wh_priok"', false);

        $customDropPoint = 'Jl. Rungkut Industri Raya No. 12, Surabaya';
        $this->actingAs($employee)->post(route('forms.submit', $formFpb->id), [
            'action' => 'submit',
            'submission_title' => 'FPB Drop Point Teks',
            'keperluan' => 'Pengadaan kardus packing',
            'tanggal_dibutuhkan' => '25/11/2026',
            'prioritas' => 'sedang',
            'lokasi_penyerahan' => $customDropPoint,
        ])->assertRedirect();

        $fpbSub = FormSubmission::where('user_id', $employee->id)->latest('id')->first();
        $this->assertEquals($customDropPoint, $fpbSub->getValue('lokasi_penyerahan'));
        $this->actingAs($employee)->get(route('submissions.show', $fpbSub->id))
            ->assertOk()
            ->assertSee($customDropPoint);

        // 3. Time fields never render <input type="time"> and always render 24-hour picker
        foreach ([$formFlh, $formFimp, $formFbpd] as $timeForm) {
            $res = $this->actingAs($employee)->get(route('forms.apply', $timeForm->id));
            $res->assertOk();
            $res->assertDontSee('type="time"', false);
            $res->assertSee('data-time24-picker', false);
            $res->assertSee('Format 24 jam');

            $previewRes = $this->actingAs($admin)->get(route('admin.forms.preview', $timeForm->id));
            $previewRes->assertOk();
            $previewRes->assertDontSee('type="time"', false);
            $previewRes->assertSee('data-time24-picker', false);
        }

        // Submit FLH using 24-hour time values (even if legacy AM/PM format submitted, normalizes cleanly)
        $this->actingAs($employee)->post(route('forms.submit', $formFlh->id), [
            'action' => 'submit',
            'submission_title' => 'Lembur Format 24 Jam',
            'tanggal_lembur' => '18/11/2026',
            'jenis_hari' => 'hari_kerja',
            'jam_mulai' => '07:30 PM',
            'jam_selesai' => '22:15',
            'tugas_dikerjakan' => 'Pemuatan kontainer malam',
        ])->assertRedirect();

        $flhSub = FormSubmission::where('form_type_id', $formFlh->id)->latest('id')->first();
        $this->assertEquals('19:30', $flhSub->getValue('jam_mulai'));
        $this->assertEquals('22:15', $flhSub->getValue('jam_selesai'));
        $this->assertEquals('2 Jam 45 Menit', $flhSub->getValue('total_jam_lembur'));

        $flhShow = $this->actingAs($employee)->get(route('submissions.show', $flhSub->id));
        $flhShow->assertOk();
        $flhShow->assertSee('19:30');
        $flhShow->assertSee('22:15');
        $flhShow->assertDontSee('07:30 PM');

        $flhHtml = app(\App\Services\PdfService::class)->renderHtml($flhSub->fresh(['approvals', 'values', 'formType.fields', 'formType.pdfTemplate']), $formFlh->pdfTemplate);
        $this->assertStringContainsString('19:30 &nbsp; s/d &nbsp; 22:15 WIB', $flhHtml);
        $plainFlhText = strip_tags((string) preg_replace('/data:image\/[^"\']+/i', '', $flhHtml));
        $this->assertDoesNotMatchRegularExpression('/\b\d{1,2}:\d{2}\s*(AM|PM)\b/i', $plainFlhText);
        $this->assertStringNotContainsString('07:30 PM', $plainFlhText);
    }

    public function test_fbpd_dynamic_biaya_lain_lain_repeater_sum_rupiah_decimal_and_terbilang(): void
    {
        // 1. Model Currency formatting & Terbilang helpers
        $this->assertEquals('Rp 3.250.000,00', FormSubmission::formatCurrencyDisplay(3250000));
        $this->assertEquals('Rp 1.500,50', FormSubmission::formatCurrencyDisplay(1500.5));
        $this->assertEquals('Tiga Juta Dua Ratus Lima Puluh Ribu Rupiah', FormSubmission::terbilang(3250000));
        $this->assertEquals('Nol Rupiah', FormSubmission::terbilang(0));
        $this->assertEquals('Seribu Lima Ratus Koma Lima Nol Rupiah', FormSubmission::terbilang(1500.5));

        $employee = User::where('username', 'nuraini')->first();
        $gm = User::where('username', 'odysseus')->first();
        $formFbpd = FormType::where('code', 'FBPD')->first();

        // 2. Application UI exposes repeatable Biaya Lain-lain + Rp formatting + Terbilang
        $formRes = $this->actingAs($employee)->get(route('forms.apply', $formFbpd->id));
        $formRes->assertOk();
        $formRes->assertSee('data-repeater-field="biaya_lain_lain"', false);
        $formRes->assertSee('Tambah Baris Baru');
        $formRes->assertSee('Terbilang:');
        $formRes->assertSee('Rp 0,00');

        // 3. Submit multiple custom biaya_lain_lain items
        $this->actingAs($employee)->post(route('forms.submit', $formFbpd->id), [
            'action' => 'submit',
            'submission_title' => 'Perjalanan Dinas Surabaya - Balikpapan',
            'wilayah_dinas' => 'dalam_negeri',
            'tempat_tujuan' => 'Balikpapan',
            'uraian_tugas' => 'Koordinasi operasional pelabuhan',
            'tanggal_berangkat' => '20/11/2026',
            'jam_berangkat' => '07:15',
            'tanggal_kembali' => '22/11/2026',
            'jam_kembali' => '21:45',
            'transportasi' => ['pesawat'],
            'penginapan' => ['hotel'],
            'passport' => 'tidak_perlu',
            'hari_uang_makan' => '3',
            'tarif_uang_makan' => '150000',
            'hari_uang_transport' => '3',
            'tarif_uang_transport' => '100000',
            'biaya_lain_lain' => [
                ['nama_biaya' => 'Tiket Pesawat Garuda PP', 'nominal' => '2800000'],
                ['nama_biaya' => 'Hotel Novotel 2 Malam', 'nominal' => '1400000'],
                ['nama_biaya' => 'Airport Tax & Taksi', 'nominal' => '350000'],
            ],
        ])->assertRedirect();

        $fbpdSub = FormSubmission::where('form_type_id', $formFbpd->id)->latest('id')->first();
        $this->assertEquals('450000', $fbpdSub->getValue('total_uang_makan'));
        $this->assertEquals('300000', $fbpdSub->getValue('total_uang_transport'));
        // 450000 + 300000 + (2800000 + 1400000 + 350000 = 4550000) = 5300000
        $this->assertEquals('5300000', $fbpdSub->getValue('total_biaya_dinas'));

        // Detail & Verifier Review views render Rp X.XXX.XXX,00 and Terbilang
        $showRes = $this->actingAs($employee)->get(route('submissions.show', $fbpdSub->id));
        $showRes->assertOk();
        $showRes->assertSee('Tiket Pesawat Garuda PP');
        $showRes->assertSee('Hotel Novotel 2 Malam');
        $showRes->assertSee('Airport Tax &amp; Taksi', false);
        $showRes->assertSee('Rp 4.550.000,00');
        $showRes->assertSee('Empat Juta Lima Ratus Lima Puluh Ribu Rupiah');
        $showRes->assertSee('Rp 5.300.000,00');
        $showRes->assertSee('Lima Juta Tiga Ratus Ribu Rupiah');

        $reviewRes = $this->actingAs($gm)->get(route('verifier.review', $fbpdSub->id));
        $reviewRes->assertOk();
        $reviewRes->assertSee('Rp 4.550.000,00');
        $reviewRes->assertSee('Rp 5.300.000,00');
        $reviewRes->assertSee('Lima Juta Tiga Ratus Ribu Rupiah');

        // Rendered PDF contains itemized rows, subtotal, total, dot/comma format, and Terbilang
        $fbpdHtml = app(\App\Services\PdfService::class)->renderHtml(
            $fbpdSub->fresh(['approvals', 'values', 'formType.fields', 'formType.pdfTemplate']),
            $formFbpd->pdfTemplate
        );
        $this->assertStringContainsString('Tiket Pesawat Garuda PP', $fbpdHtml);
        $this->assertStringContainsString('Hotel Novotel 2 Malam', $fbpdHtml);
        $this->assertStringContainsString('Rp 4.550.000,00', $fbpdHtml);
        $this->assertStringContainsString('Rp 5.300.000,00', $fbpdHtml);
        $this->assertStringContainsString('Lima Juta Tiga Ratus Ribu Rupiah', $fbpdHtml);
        $this->assertStringContainsString('07:15 WIB', $fbpdHtml);
        $this->assertStringContainsString('21:45 WIB', $fbpdHtml);
    }

    public function test_fpc_auto_calculation_and_reversed_date_range_validation(): void
    {
        $employee = User::where('username', 'nuraini')->first();
        $pengganti = User::where('username', 'ayunur')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        $formRes = $this->actingAs($employee)->get(route('forms.apply', $formFpc->id));
        $formRes->assertOk();
        $formRes->assertSee('id="fpcDateRangeWarning"', false);
        $formRes->assertSee('leaveRemainingByYear', false);
        $formRes->assertSee('getPickerIsoValue', false);

        // Reversed range (e.g., 06/12/2026 s/d 08/12/2022) must be rejected on submit with clear message
        $reversedRes = $this->actingAs($employee)->from(route('forms.apply', $formFpc->id))->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Rentang Tanggal Terbalik',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '06/12/2026',
            'tanggal_selesai' => '08/12/2022',
            'jumlah_hari' => '0',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Salah ketik tahun selesai',
            'no_telepon' => '08123456789',
        ]);

        $reversedRes->assertRedirect(route('forms.apply', $formFpc->id));
        $reversedRes->assertSessionHas('error', 'Tanggal Selesai Cuti (08/12/2022) tidak boleh lebih awal dari Tanggal Mulai Cuti (06/12/2026).');

        // Valid range 06/12/2026 (Minggu) s/d 08/12/2026 (Selasa) in active Dec 2026 excludes Sunday -> 2 days & sisa cuti 12 -> 10
        $validRes = $this->actingAs($employee)->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Desember 2026',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '06/12/2026',
            'tanggal_selesai' => '08/12/2026',
            'pegawai_pengganti' => $pengganti->id,
            'alasan_cuti' => 'Acara keluarga',
            'no_telepon' => '08123456789',
        ]);

        $validRes->assertRedirect();
        $sub = FormSubmission::where('user_id', $employee->id)->latest('id')->first();
        $this->assertEquals('2026-12-06', $sub->getValue('tanggal_mulai'));
        $this->assertEquals('2026-12-08', $sub->getValue('tanggal_selesai'));
        $this->assertEquals('2', $sub->getValue('jumlah_hari'));
        $this->assertEquals('10', $sub->getValue('sisa_cuti'));
    }

    public function test_pdf_omits_unassigned_optional_approval_stages_while_keeping_blank_templates(): void
    {
        $admin = User::where('username', 'admin')->first();
        $inas = User::where('username', 'inas.nz')->first();
        $imelda = User::where('username', 'imelda.i')->first();
        $rani = User::where('username', 'rani.ap')->first();
        $formFsppd = FormType::where('code', 'FSPPD')->first();
        $formFpc = FormType::where('code', 'FPC')->first();
        $formFimp = FormType::where('code', 'FIMP')->first();
        $formFpb = FormType::where('code', 'FPB')->first();
        $pdfService = app(\App\Services\PdfService::class);
        $approvalService = app(ApprovalService::class);

        $this->assertNotNull($inas);
        $this->assertNotNull($imelda);
        $this->assertNotNull($rani);

        // 1. Configure Inas with NO Level 2 approver (optional skipped) & Level 3 = Imelda
        $this->actingAs($admin)->put(route('admin.users.update', $inas->id), [
            'name' => $inas->name,
            'employee_id' => $inas->employee_id,
            'username' => $inas->username,
            'email' => $inas->email,
            'division_id' => $inas->division_id,
            'department_id' => $inas->department_id,
            'position_id' => $inas->position_id,
            'approver_level2_id' => '',
            'approver_level3_id' => $imelda->id,
        ])->assertSessionHasNoErrors();

        $inas->refresh();
        $this->assertTrue($inas->skip_level2_approval);
        $this->assertFalse($inas->skip_level3_approval);

        // Ensure DB-persisted custom_html is present (matching existing MySQL deployments)
        $fsppdTemplate = $formFsppd->pdfTemplate;
        $this->assertNotNull($fsppdTemplate);
        $this->assertStringContainsString('{{atasan_signature}}', (string) $fsppdTemplate->custom_html);

        // Inas submits FSPPD -> only 1 step (Imelda), waiting_approval
        $this->actingAs($inas)->post(route('forms.submit', $formFsppd->id), [
            'action' => 'submit',
            'submission_title' => 'SPPD Support Site Surabaya',
            'penerima_tugas_nama' => $inas->name,
            'tujuan_kota' => 'Surabaya',
            'alasan_perjalanan' => 'tugas_lembaga',
            'tanggal_berangkat' => '12/11/2026',
            'tanggal_kembali' => '12/11/2026',
            'rundown_perjalanan' => [
                [
                    'tanggal' => '12/11/2026',
                    'jam' => '09:00',
                    'rundown' => 'Setup server & jaringan',
                    'lokasi' => 'SLI Surabaya',
                    'penjelasan_tujuan' => 'Pemeliharaan berkala',
                ],
            ],
        ])->assertRedirect();

        $fsppdSub = FormSubmission::where('user_id', $inas->id)
            ->where('form_type_id', $formFsppd->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($fsppdSub);
        $this->assertEquals(1, $fsppdSub->total_steps);

        // Preview HTML BEFORE Imelda approves: Level 2 column is already omitted cleanly
        $pendingHtml = $pdfService->renderHtml($fsppdSub->fresh());
        $this->assertStringContainsString('Penerima Tugas / Pemohon,', $pendingHtml);
        $this->assertStringContainsString('HR & Regulatory', $pendingHtml);
        $this->assertStringContainsString('IMELDA INGKIRIWANG', $pendingHtml);
        $this->assertStringContainsString('width: 50%', $pendingHtml);
        $this->assertStringNotContainsString('Persetujuan Atasan', $pendingHtml);
        $this->assertStringNotContainsString('[Tidak Diperlukan]', $pendingHtml);
        $this->assertStringNotContainsString('( - )', $pendingHtml);

        // Preview PDF stream works while waiting approval
        $previewPdfRes = $this->actingAs($inas)->get(route('submissions.pdf-stream', $fsppdSub->id));
        $previewPdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $previewPdfRes->headers->get('Content-Type'));

        // Imelda approves -> official Download PDF & Preview HTML still omit Level 2 completely
        $approvalService->approve($fsppdSub->fresh(), $imelda, 'Disetujui HCM');
        $completedHtml = $pdfService->renderHtml($fsppdSub->fresh());
        $this->assertStringContainsString('Penerima Tugas / Pemohon,', $completedHtml);
        $this->assertStringContainsString('HR & Regulatory', $completedHtml);
        $this->assertStringContainsString('[VERIFIKASI VALID]', $completedHtml);
        $this->assertStringContainsString('IMELDA INGKIRIWANG', $completedHtml);
        $this->assertStringContainsString('width: 50%', $completedHtml);
        $this->assertStringNotContainsString('Persetujuan Atasan', $completedHtml);
        $this->assertStringNotContainsString('[Tidak Diperlukan]', $completedHtml);
        $this->assertStringNotContainsString('( - )', $completedHtml);

        $downloadPdfRes = $this->actingAs($inas)->get(route('submissions.pdf', $fsppdSub->id));
        $downloadPdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $downloadPdfRes->headers->get('Content-Type'));

        // 2. FPC with skipped Level 2 keeps handover section + hides Persetujuan Atasan in signature table
        $this->actingAs($inas)->post(route('forms.submit', $formFpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Tanpa Level 2',
            'jenis_cuti' => 'tahunan',
            'tanggal_mulai' => '20/11/2026',
            'tanggal_selesai' => '20/11/2026',
            'pegawai_pengganti' => $rani->id,
            'alasan_cuti' => 'Urusan keluarga',
            'no_telepon' => '081234567890',
        ])->assertRedirect();

        $fpcSkipL2 = FormSubmission::where('user_id', $inas->id)
            ->where('form_type_id', $formFpc->id)
            ->latest('id')
            ->first();
        $approvalService->approve($fpcSkipL2->fresh(), $rani, 'Backup siap');
        $approvalService->approve($fpcSkipL2->fresh(), $imelda, 'ACC cuti');

        $fpcSkipL2Html = $pdfService->renderHtml($fpcSkipL2->fresh());
        $this->assertStringContainsString(htmlspecialchars($rani->name), $fpcSkipL2Html);
        $this->assertStringContainsString('Pemohon Cuti,', $fpcSkipL2Html);
        $this->assertStringContainsString('HR & Regulatory', $fpcSkipL2Html);
        $this->assertStringContainsString('width: 50%', $fpcSkipL2Html);
        $this->assertStringNotContainsString('Persetujuan Atasan', $fpcSkipL2Html);
        $this->assertStringNotContainsString('[Tidak Diperlukan]', $fpcSkipL2Html);
        $this->assertStringNotContainsString('( - )', $fpcSkipL2Html);

        // 3. Configure Inas with BOTH Level 2 and Level 3 skipped -> auto-completed 0-step submission
        $this->actingAs($admin)->put(route('admin.users.update', $inas->id), [
            'name' => $inas->name,
            'employee_id' => $inas->employee_id,
            'username' => $inas->username,
            'email' => $inas->email,
            'division_id' => $inas->division_id,
            'department_id' => $inas->department_id,
            'position_id' => $inas->position_id,
            'approver_level2_id' => '',
            'approver_level3_id' => '',
        ])->assertSessionHasNoErrors();

        $this->actingAs($inas->fresh())->post(route('forms.submit', $formFimp->id), [
            'action' => 'submit',
            'submission_title' => 'Izin Tanpa Approval',
            'jenis_izin' => 'keluar_sementara',
            'tanggal_izin' => '21/11/2026',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:30',
            'alasan_izin' => 'Urusan bank',
        ])->assertRedirect();

        $zeroStepFimp = FormSubmission::where('user_id', $inas->id)
            ->where('form_type_id', $formFimp->id)
            ->latest('id')
            ->first();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $zeroStepFimp->status);
        $this->assertEquals(0, $zeroStepFimp->total_steps);

        $zeroStepHtml = $pdfService->renderHtml($zeroStepFimp->fresh());
        $this->assertStringContainsString('Pemohon,', $zeroStepHtml);
        $this->assertStringContainsString(htmlspecialchars($inas->name), $zeroStepHtml);
        $this->assertStringContainsString('width: 100%', $zeroStepHtml);
        $this->assertStringNotContainsString('Persetujuan Atasan', $zeroStepHtml);
        $this->assertStringNotContainsString('HR & Regulatory', $zeroStepHtml);
        $this->assertStringNotContainsString('[Tidak Diperlukan]', $zeroStepHtml);
        $this->assertStringNotContainsString('( - )', $zeroStepHtml);

        $this->actingAs($inas)->get(route('submissions.pdf', $zeroStepFimp->id))->assertOk();

        // Customized DB pdf_templates.custom_html continues to prune omitted columns cleanly
        $fsppdTemplate->custom_html = str_replace(
            'Persetujuan Atasan,',
            'Persetujuan Atasan Langsung Custom,',
            (string) $fsppdTemplate->custom_html
        );
        $fsppdTemplate->save();
        $customDbHtml = $pdfService->renderHtml($fsppdSub->fresh(), $fsppdTemplate->fresh());
        $this->assertStringContainsString('HR & Regulatory', $customDbHtml);
        $this->assertStringContainsString('width: 50%', $customDbHtml);
        $this->assertStringNotContainsString('Persetujuan Atasan Langsung Custom', $customDbHtml);
        $this->assertStringNotContainsString('[Tidak Diperlukan]', $customDbHtml);

        // Generic FPB 0-step submission omits extra verifier columns cleanly
        $this->actingAs($inas->fresh())->post(route('forms.submit', $formFpb->id), [
            'action' => 'submit',
            'submission_title' => 'FPB Tanpa Approval Lanjutan',
            'keperluan' => 'Kabel LAN Cadangan',
            'tanggal_dibutuhkan' => '25/11/2026',
            'prioritas' => 'rendah',
            'lokasi_penyerahan' => 'Ruang IT Surabaya',
        ])->assertRedirect();

        $zeroStepFpb = FormSubmission::where('user_id', $inas->id)
            ->where('form_type_id', $formFpb->id)
            ->latest('id')
            ->first();
        $this->assertEquals(0, $zeroStepFpb->total_steps);
        $zeroFpbHtml = $pdfService->renderHtml($zeroStepFpb->fresh());
        $this->assertStringContainsString('Diajukan Oleh:', $zeroFpbHtml);
        $this->assertStringContainsString('width: 100%', $zeroFpbHtml);
        $this->assertStringNotContainsString('Persetujuan Atasan', $zeroFpbHtml);
        $this->assertStringNotContainsString('HR & Regulatory', $zeroFpbHtml);
        $this->assertStringNotContainsString('[Tidak Diperlukan]', $zeroFpbHtml);

        // Generic Form Builder form with 0-step completion avoids empty approvals tbody
        $customForm = FormType::create([
            'name' => 'Form Custom Tanpa Approval',
            'code' => 'FCUSTOM0',
            'form_identifier' => 'FORM-CUSTOM-000',
            'category' => 'Operasional',
            'description' => 'Form uji custom tanpa tahapan lanjutan',
            'document_number_prefix' => 'SLI/CST',
            'is_active' => true,
        ]);
        $customForm->fields()->create([
            'label' => 'Keterangan Uji',
            'name' => 'keterangan_uji',
            'type' => 'text',
            'is_required' => true,
            'is_visible' => true,
            'order_index' => 1,
        ]);

        $this->actingAs($inas->fresh())->post(route('forms.submit', $customForm->id), [
            'action' => 'submit',
            'submission_title' => 'Custom 0 Step',
            'keterangan_uji' => 'Uji tanpa approval',
        ])->assertRedirect();

        $customSub = FormSubmission::where('form_type_id', $customForm->id)->latest('id')->first();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $customSub->status);
        $customHtml = $pdfService->renderHtml($customSub->fresh());
        $this->assertStringContainsString('width: 100%', $customHtml);
        $this->assertStringContainsString('Tidak ada tahapan persetujuan tambahan untuk dokumen ini.', $customHtml);
        $this->assertStringNotContainsString('[Tidak Diperlukan]', $customHtml);

        // 4. Test Cetak (Blank template) MUST retain all 3 signature columns for manual write-in
        foreach ([$formFsppd, $formFpc, $formFimp] as $hcForm) {
            $blankHtml = $pdfService->renderBlankHtml($hcForm);
            $this->assertStringContainsString('Persetujuan Atasan', $blankHtml);
            $this->assertStringContainsString('HR & Regulatory', $blankHtml);
            $this->assertStringContainsString('( .............................. )', $blankHtml);
        }

        $blankPreviewRes = $this->actingAs($admin)->get(route('admin.pdf-templates.preview', $formFsppd->id));
        $blankPreviewRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $blankPreviewRes->headers->get('Content-Type'));
    }

    public function test_annual_leave_management_global_individual_mass_holiday_and_access_control(): void
    {
        $admin = User::where('username', 'admin')->first();
        $bod = User::where('username', 'lieyin')->first(); // BOD Director
        $hr = User::where('username', 'imelda.i')->first(); // HR Manager
        $regularUser = User::where('username', 'suriyanto')->first(); // Regular employee
        $targetUser = User::where('username', 'nuraini')->first();

        // 1. Access Control: Regular user forbidden (403), Admin/BOD/HR allowed (200)
        $this->actingAs($regularUser)->get(route('admin.annual-leaves.index'))->assertStatus(403);
        $this->actingAs($admin)->get(route('admin.annual-leaves.index'))->assertStatus(200);
        $this->actingAs($bod)->get(route('admin.annual-leaves.index'))->assertStatus(200);
        $this->actingAs($hr)->get(route('admin.annual-leaves.index'))->assertStatus(200);

        // 2. Default Base Quota is 12
        $this->assertEquals(12, $targetUser->getAnnualLeaveQuota(2028));
        $this->assertEquals(12, $targetUser->getRemainingAnnualLeaveDays(2028));

        // 3. Global Adjustment: Admin adds 3 days for year 2028 to all active employees
        $this->actingAs($admin)->post(route('admin.annual-leaves.adjust-global'), [
            'year' => 2028,
            'action_type' => 'add',
            'days' => 3,
            'reason' => 'Bonus Kuota Tahunan Perusahaan 2028',
        ])->assertRedirect(route('admin.annual-leaves.index', ['year' => 2028, 'tab' => 'employees']));

        $this->assertEquals(15, $targetUser->fresh()->getAnnualLeaveQuota(2028));
        $this->assertEquals(15, $targetUser->fresh()->getRemainingAnnualLeaveDays(2028));

        // Verify history logged for global adjustment
        $this->assertDatabaseHas('leave_adjustment_histories', [
            'user_id' => $targetUser->id,
            'adjusted_by' => $admin->id,
            'year' => 2028,
            'action_type' => 'add',
            'scope' => 'global',
            'days' => 3,
            'quota_before' => 12,
            'quota_after' => 15,
        ]);

        // 4. Individual / Selected Adjustment: HR modifies specific user (targetUser) by deducting 2 days
        $this->actingAs($hr)->post(route('admin.annual-leaves.adjust-selected'), [
            'user_ids' => [$targetUser->id],
            'year' => 2028,
            'action_type' => 'deduct',
            'days' => 2,
            'reason' => 'Penyesuaian indisipliner',
        ])->assertRedirect(route('admin.annual-leaves.index', ['year' => 2028, 'tab' => 'employees']));

        $this->assertEquals(13, $targetUser->fresh()->getAnnualLeaveQuota(2028));
        $this->assertEquals(13, $targetUser->fresh()->getRemainingAnnualLeaveDays(2028));

        // 5. Mass Holiday Deduction (Cuti Bersama Idulfitri 5 hari)
        $this->actingAs($bod)->post(route('admin.annual-leaves.mass-holiday'), [
            'year' => 2028,
            'holiday_name' => 'Cuti Bersama Idulfitri 1449 H',
            'days' => 5,
            'target_scope' => 'all',
            'deduct_quota' => 1,
            'notes' => 'Kebijakan Libur Idulfitri Nasional',
        ])->assertRedirect(route('admin.annual-leaves.index', ['year' => 2028, 'tab' => 'mass_holiday']));

        // Quota reduced by 5 days: 13 - 5 = 8
        $this->assertEquals(8, $targetUser->fresh()->getAnnualLeaveQuota(2028));
        $this->assertEquals(8, $targetUser->fresh()->getRemainingAnnualLeaveDays(2028));

        $this->assertDatabaseHas('leave_adjustment_histories', [
            'user_id' => $targetUser->id,
            'adjusted_by' => $bod->id,
            'year' => 2028,
            'action_type' => 'mass_holiday',
            'days' => 5,
            'quota_before' => 13,
            'quota_after' => 8,
        ]);

        // 6. Mass Holiday WITHOUT quota deduction (Informational holiday policy)
        $this->actingAs($hr)->post(route('admin.annual-leaves.mass-holiday'), [
            'year' => 2028,
            'holiday_name' => 'Hari Libur Nasional Tambahan',
            'days' => 2,
            'target_scope' => 'all',
            'deduct_quota' => 0,
            'notes' => 'Tidak mengurangi cuti tahunan',
        ])->assertRedirect(route('admin.annual-leaves.index', ['year' => 2028, 'tab' => 'mass_holiday']));

        // Quota remains 8
        $this->assertEquals(8, $targetUser->fresh()->getAnnualLeaveQuota(2028));

        // 7. Negative balance protection:
        // Trying to deduct 10 days when remaining is 8 without allow_negative must fail
        $negRes = $this->actingAs($admin)->post(route('admin.annual-leaves.adjust-selected'), [
            'user_ids' => [$targetUser->id],
            'year' => 2028,
            'action_type' => 'deduct',
            'days' => 10,
            'reason' => 'Pengurangan melebihi sisa',
            'allow_negative' => 0,
        ]);
        $negRes->assertSessionHas('error');
        // Quota still remains 8
        $this->assertEquals(8, $targetUser->fresh()->getAnnualLeaveQuota(2028));

        // Passing allow_negative = 1 succeeds and records negative remaining
        $allowNegRes = $this->actingAs($admin)->post(route('admin.annual-leaves.adjust-selected'), [
            'user_ids' => [$targetUser->id],
            'year' => 2028,
            'action_type' => 'deduct',
            'days' => 10,
            'reason' => 'Pengurangan dengan izin kebijakan khusus saldo minus',
            'allow_negative' => 1,
        ]);
        $allowNegRes->assertSessionHas('status');
        $this->assertEquals(-2, $targetUser->fresh()->getRemainingAnnualLeaveDays(2028));

        // 8. CSV Export Test
        $exportRes = $this->actingAs($admin)->get(route('admin.annual-leaves.export', ['year' => 2028]));
        $exportRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $exportRes->headers->get('Content-Type'));
    }

    public function test_hc_document_confirmation_flow_and_filtering_for_rani(): void
    {
        $employee = User::where('username', 'nuraini')->first();
        $rani = User::where('username', 'rani.ap')->first();
        $regularUser = User::where('username', 'suriyanto')->first();
        $formFpc = FormType::where('code', 'FPC')->first();

        // 1. Create a fully approved submission for employee
        $submission = FormSubmission::create([
            'form_type_id' => $formFpc->id,
            'form_version' => 1,
            'document_number' => 'SLI/FPC/TEST-HC/2026',
            'title' => 'Cuti Tahunan Uji HC Rani',
            'status' => FormSubmission::STATUS_COMPLETED,
            'user_id' => $employee->id,
            'submitted_by' => $employee->id,
            'submitted_at' => now(),
            'completed_at' => now(),
            'current_step_order' => 3,
            'total_steps' => 3,
            'approved_steps_count' => 3,
            'submitter_name' => $employee->name,
            'submitter_employee_id' => $employee->nip ?? $employee->employee_id,
        ]);

        // Attach 2 files
        FormAttachment::create([
            'form_submission_id' => $submission->id,
            'file_path' => 'attachments/test1.pdf',
            'file_name' => 'surat_keterangan.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 102400,
            'uploaded_by' => $employee->id,
        ]);
        FormAttachment::create([
            'form_submission_id' => $submission->id,
            'file_path' => 'attachments/test2.png',
            'file_name' => 'tiket_kereta.png',
            'file_type' => 'image/png',
            'file_size' => 204800,
            'uploaded_by' => $employee->id,
        ]);

        // 2. Access control for HC Menu:
        // Regular user without HC staff gets 403
        $this->actingAs($regularUser)->get(route('hc.confirmations.index'))->assertStatus(403);
        // Rani gets 200
        $this->actingAs($rani)->get(route('hc.confirmations.index'))->assertOk();

        // 3. Employee sends confirmation to HC (Rani)
        $sendRes = $this->actingAs($employee)->post(route('submissions.send-to-hc', $submission->id), [
            'sender_notes' => 'Mohon dicek ya Mba Rani berkas lampiran cuti saya.',
        ]);
        $sendRes->assertRedirect(route('submissions.show', $submission->id));
        $sendRes->assertSessionHas('status');

        // Check confirmation record created in database with 2 attachments
        $this->assertDatabaseHas('hc_document_confirmations', [
            'form_submission_id' => $submission->id,
            'user_id' => $employee->id,
            'recipient_id' => $rani->id,
            'status' => 'pending',
            'attachments_count' => 2,
            'sender_notes' => 'Mohon dicek ya Mba Rani berkas lampiran cuti saya.',
        ]);

        // Check notification sent to Rani
        $this->assertDatabaseHas('sli_notifications', [
            'user_id' => $rani->id,
            'form_submission_id' => $submission->id,
            'type' => 'HC_CONFIRMATION_RECEIVED',
        ]);

        // 4. Rani views incoming confirmations list with filters
        // View page includes the document, submitter, and attachments
        $listRes = $this->actingAs($rani)->get(route('hc.confirmations.index', [
            'search' => 'SLI/FPC/TEST-HC',
            'status' => 'pending',
            'start_date' => now()->format('d/m/Y'),
            'end_date' => now()->format('d/m/Y'),
        ]));
        $listRes->assertOk();
        $listRes->assertSee('SLI/FPC/TEST-HC/2026');
        $listRes->assertSee('surat_keterangan.pdf');
        $listRes->assertSee('tiket_kereta.png');
        $listRes->assertSee('2 Berkas');

        // 5. Rani reviews the document and approves / verifies it
        $confirmation = HcDocumentConfirmation::where('form_submission_id', $submission->id)->first();
        $reviewRes = $this->actingAs($rani)->post(route('hc.confirmations.review', $confirmation->id), [
            'status' => 'verified',
            'hc_notes' => 'Berkas cuti lengkap dan lampiran valid. Sudah diarsipkan HC.',
        ]);
        $reviewRes->assertRedirect(route('hc.confirmations.index'));
        $reviewRes->assertSessionHas('status');

        $confirmation->refresh();
        $this->assertEquals('verified', $confirmation->status);
        $this->assertEquals($rani->id, $confirmation->checked_by);
        $this->assertNotNull($confirmation->checked_at);
        $this->assertEquals('Berkas cuti lengkap dan lampiran valid. Sudah diarsipkan HC.', $confirmation->hc_notes);

        // Submitter receives notification that Rani reviewed it
        $this->assertDatabaseHas('sli_notifications', [
            'user_id' => $employee->id,
            'form_submission_id' => $submission->id,
            'type' => 'HC_CONFIRMATION_REVIEWED',
        ]);

        // 6. Submitter visits show page and sees verified status & Rani's notes
        $showRes = $this->actingAs($employee)->get(route('submissions.show', $submission->id));
        $showRes->assertOk();
        $showRes->assertSee('Diterima & Selesai Diperiksa');
        $showRes->assertSee('Berkas cuti lengkap dan lampiran valid. Sudah diarsipkan HC.');
    }

    public function test_fpb_has_optional_estimasi_harga_column_on_form_show_and_pdf(): void
    {
        $employee = User::where('username', 'inas.nz')->firstOrFail();
        $fpb = FormType::where('code', 'FPB')->firstOrFail();

        $this->actingAs($employee)->get(route('forms.apply', $fpb->id))
            ->assertOk()
            ->assertSee('Estimasi Harga (Opsional)')
            ->assertDontSee('name="daftar_barang[\' + rIndex + \'][estimasi_harga]" required');

        // 1. Submit FPB dengan kolom estimasi_harga dikosongkan
        $this->actingAs($employee)->post(route('forms.submit', $fpb->id), [
            'action' => 'submit',
            'submission_title' => 'FPB Tanpa Estimasi Harga',
            'keperluan' => 'Pengadaan perlengkapan gudang',
            'tanggal_dibutuhkan' => '25/12/2026',
            'prioritas' => 'sedang',
            'lokasi_penyerahan' => 'Gudang Surabaya',
            'daftar_barang' => [
                [
                    'nama_barang' => 'Lakban Bening',
                    'jumlah' => 20,
                    'satuan' => 'Roll',
                    'spesifikasi' => '48mm',
                    'estimasi_harga' => '',
                ],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $subBlank = FormSubmission::where('title', 'FPB Tanpa Estimasi Harga')->firstOrFail();
        $pdfService = app(\App\Services\PdfService::class);
        $htmlBlank = $pdfService->renderHtml($subBlank);
        $this->assertStringNotContainsString('TOTAL ESTIMASI HARGA', $htmlBlank);
        $this->assertNotEmpty(\Barryvdh\DomPDF\Facade\Pdf::loadHTML($htmlBlank)->output());

        // 2. Submit FPB dengan kolom estimasi_harga diisi
        $this->actingAs($employee)->post(route('forms.submit', $fpb->id), [
            'action' => 'submit',
            'submission_title' => 'FPB Dengan Estimasi Harga',
            'keperluan' => 'Pengadaan rak & scanner',
            'tanggal_dibutuhkan' => '26/12/2026',
            'prioritas' => 'urgent',
            'lokasi_penyerahan' => 'Gudang Maritim',
            'daftar_barang' => [
                [
                    'nama_barang' => 'Barcode Scanner',
                    'jumlah' => 2,
                    'satuan' => 'Unit',
                    'spesifikasi' => 'Honeywell 2D',
                    'estimasi_harga' => '1500000',
                ],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $subFilled = FormSubmission::where('title', 'FPB Dengan Estimasi Harga')->firstOrFail();
        $this->actingAs($employee)->get(route('submissions.show', $subFilled->id))
            ->assertOk()
            ->assertSee('TOTAL ESTIMASI HARGA')
            ->assertSee('1.500.000');

        $htmlFilled = $pdfService->renderHtml($subFilled);
        $this->assertStringContainsString('TOTAL ESTIMASI HARGA', $htmlFilled);
        $this->assertStringContainsString('Rp 1.500.000,00', $htmlFilled);
        $this->assertNotEmpty(\Barryvdh\DomPDF\Facade\Pdf::loadHTML($htmlFilled)->output());
    }

    public function test_fsppd_uses_same_division_employee_dropdown_with_recipient_nip_and_position_in_pdf(): void
    {
        $fsppd = FormType::where('code', 'FSPPD')->firstOrFail();
        $pemohon = User::where('username', 'inas.nz')->firstOrFail();
        $sameDivRecipient = User::where('division_id', $pemohon->division_id)
            ->where('id', '!=', $pemohon->id)
            ->where('is_active', true)
            ->firstOrFail();
        $otherDivUser = User::where('division_id', '!=', $pemohon->division_id)
            ->where('is_active', true)
            ->firstOrFail();

        $createRes = $this->actingAs($pemohon)->get(route('forms.apply', $fsppd->id))->assertOk();
        $createRes->assertSee('id="field_penerima_tugas_nama"', false)
            ->assertSee('name="penerima_tugas_nip"', false)
            ->assertSee('name="penerima_tugas_jabatan"', false)
            ->assertSee($sameDivRecipient->name)
            ->assertDontSee($otherDivUser->name);

        $this->actingAs($pemohon)->post(route('forms.submit', $fsppd->id), [
            'action' => 'submit',
            'submission_title' => 'SPPD Penugasan Sedivisi',
            'penerima_tugas_nama' => (string) $sameDivRecipient->id,
            'penerima_tugas_nip' => $sameDivRecipient->employee_id,
            'penerima_tugas_jabatan' => 'MARKETING RETAIL STAFF - CUSTOM',
            'tujuan_kota' => 'Merauke',
            'alasan_perjalanan' => 'tugas_lembaga',
            'tanggal_berangkat' => '20/12/2026',
            'tanggal_kembali' => '22/12/2026',
            'rundown_perjalanan' => [
                [
                    'tanggal' => '20/12/2026',
                    'jam' => '08:00',
                    'kegiatan' => 'Kunjungan Klien',
                    'lokasi' => 'Merauke',
                    'penjelasan_tujuan' => 'Peningkatan penjualan',
                ],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $sppdSub = FormSubmission::where('title', 'SPPD Penugasan Sedivisi')->firstOrFail();
        $html = app(\App\Services\PdfService::class)->renderHtml($sppdSub);

        $this->assertStringContainsString($sameDivRecipient->name, $html);
        $this->assertStringContainsString('MARKETING RETAIL STAFF - CUSTOM', $html);
        $this->assertStringContainsString((string) $sameDivRecipient->employee_id, $html);
        $this->assertStringContainsString('Pemohon / Pemberi Tugas,', $html);
        $this->assertStringContainsString($pemohon->name, $html);
        $this->assertNotEmpty(\Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->output());
    }
}
