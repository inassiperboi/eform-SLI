<?php

namespace Tests\Feature;

use App\Models\ApprovalHistory;
use App\Models\ApprovalWorkflow;
use App\Models\ApprovalWorkflowStep;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Division;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\Position;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\PdfService;
use App\Services\SubmissionService;
use App\Services\WorkflowResolutionService;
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

    public function test_user_can_login_with_username_or_email(): void
    {
        // Login with username
        $response = $this->post('/login', [
            'login' => 'budi',
            'password' => 'password',
        ]);
        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $this->post('/logout');
        $this->assertGuest();

        // Login with email
        $response = $this->post('/login', [
            'login' => 'ratna.dewi@sli.co.id',
            'password' => 'password',
        ]);
        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }

    public function test_employee_can_save_draft_and_edit_it(): void
    {
        $budi = User::where('username', 'budi')->first();
        $formFpb = FormType::where('code', 'FPB')->first();

        $this->actingAs($budi);

        // 1. Save draft
        $response = $this->post(route('forms.submit', $formFpb->id), [
            'action' => 'draft',
            'submission_title' => 'Draft Pengajuan ATK Budi',
            'keperluan' => 'Permintaan kebutuhan alat tulis kantor gudang',
            'tanggal_dibutuhkan' => '2026-11-20',
            'prioritas' => 'sedang',
            'lokasi_penyerahan' => 'wh_priok',
        ]);

        $this->assertDatabaseHas('form_submissions', [
            'user_id' => $budi->id,
            'title' => 'Draft Pengajuan ATK Budi',
            'status' => FormSubmission::STATUS_DRAFT,
            'submitter_name' => $budi->name,
            'approved_steps_count' => 0,
        ]);

        $submission = FormSubmission::where('user_id', $budi->id)->first();
        $this->assertTrue($submission->canBeEditedBy($budi));
        $this->assertTrue($submission->canBeDeletedBy($budi));
    }

    public function test_submission_automatically_resolves_gm_and_mandatory_hcm_final_approval(): void
    {
        $budi = User::where('username', 'budi')->first(); // Warehouse Staff (Logistics Division)
        $gmLogistics = User::where('username', 'gm.logistics')->first();
        $hcm = User::where('username', 'hcm')->first();
        $formFpb = FormType::where('code', 'FPB')->first();

        $this->actingAs($budi);

        // Submit form for approval
        $response = $this->post(route('forms.submit', $formFpb->id), [
            'action' => 'submit',
            'submission_title' => 'Permintaan Suku Cadang Forklift Gudang',
            'keperluan' => 'Pergantian roda dan aki forklift',
            'tanggal_dibutuhkan' => '2026-11-15',
            'prioritas' => 'urgent',
            'lokasi_penyerahan' => 'wh_priok',
        ]);

        $submission = FormSubmission::where('user_id', $budi->id)->latest()->first();
        $this->assertNotNull($submission);
        $this->assertEquals(FormSubmission::STATUS_WAITING_APPROVAL, $submission->status);
        $this->assertStringStartsWith('SLI/FPB/', $submission->document_number);
        $this->assertFalse($submission->canBeEditedBy($budi)); // Locked from editing once submitted!

        // Check approvals generated
        $approvals = $submission->approvals()->orderBy('step_order')->get();
        $this->assertGreaterThanOrEqual(2, $approvals->count());

        // Verify GM Logistics was automatically assigned (based on submitter's division!)
        $hasGm = false;
        foreach ($approvals as $appr) {
            if ($appr->user_id === $gmLogistics->id) {
                $hasGm = true;
            }
        }
        $this->assertTrue($hasGm, "GM Logistics harus otomatis menjadi verifier berdasarkan divisi pengaju!");

        // Verify HCM (Ratna Dewi) was automatically assigned as Final Approval
        $lastApproval = $approvals->last();
        $this->assertEquals($hcm->id, $lastApproval->user_id);
        $this->assertStringContainsString('Human Capital Manager', $lastApproval->verifier_position);
    }

    public function test_sequential_approval_execution_and_document_locking(): void
    {
        $budi = User::where('username', 'budi')->first();
        $formFpd = FormType::where('code', 'FPD')->first(); // GM Logistics -> HCM

        $this->actingAs($budi);

        // 1. Submit FPD
        $this->post(route('forms.submit', $formFpd->id), [
            'action' => 'submit',
            'submission_title' => 'Dinas ke Depo Surabaya',
            'kota_tujuan' => 'Surabaya',
            'tanggal_berangkat' => '2026-11-18',
            'tanggal_kembali' => '2026-11-20',
            'moda_transportasi' => 'kereta',
            'estimasi_biaya' => '2500000',
            'maksud_tujuan' => 'Audit stok fisik depo',
        ]);

        $submission = FormSubmission::where('user_id', $budi->id)->latest()->first();
        $approvals = $submission->approvals()->orderBy('step_order')->get();
        $step1 = $approvals[0]; // GM Logistics
        $step2 = $approvals[1]; // HCM

        // Step 1: Before any approval, approved_steps_count == 0 -> Submitter can delete
        $this->assertEquals(0, $submission->approved_steps_count);
        $this->assertTrue($submission->canBeDeletedBy($budi));
        $this->assertFalse($submission->canDownloadPdf()); // Cannot download PDF while in progress

        // Non-assigned verifier or Step 2 verifier cannot approve Step 1!
        $hcm = User::where('username', 'hcm')->first();
        $this->actingAs($hcm);
        $approvalService = app(ApprovalService::class);

        $cannotApprovePrematurely = false;
        try {
            $approvalService->approve($submission, $hcm, 'HCM trying to approve Step 1 early');
        } catch (\Exception $e) {
            $cannotApprovePrematurely = true;
        }
        $this->assertTrue($cannotApprovePrematurely, "Verifier tahap 2 tidak boleh melakukan approval sebelum tahap 1 disetujui!");

        // Step 1 verifier (GM Logistics) approves
        $gmLog = User::where('username', 'gm.logistics')->first();
        $this->actingAs($gmLog);
        $approvalService->approve($submission, $gmLog, 'Disetujui untuk penugasan dinas');

        $submission->refresh();
        $this->assertEquals(1, $submission->approved_steps_count);
        $this->assertEquals(2, $submission->current_step_order);
        $this->assertEquals(FormSubmission::STATUS_IN_REVIEW, $submission->status);

        // CRITICAL DELETION RULE TEST:
        // Now approved_steps_count == 1 -> STRICTLY LOCKED FROM DELETION!
        $this->assertFalse($submission->canBeDeletedBy($budi), "Dokumen yang telah mendapatkan minimal 1 persetujuan TIDAK BOLEH dihapus!");
        $this->assertFalse($submission->canDownloadPdf()); // Still not fully approved (waiting step 2)

        // Step 2 verifier (HCM) approves (Final Step)
        $this->actingAs($hcm);
        $approvalService->approve($submission, $hcm, 'Disetujui sepenuhnya oleh HCM');

        $submission->refresh();
        $this->assertEquals(2, $submission->approved_steps_count);
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);
        $this->assertNotNull($submission->completed_at);

        // NOW PDF CAN BE DOWNLOADED!
        $this->assertTrue($submission->canDownloadPdf(), "PDF resmi harus dapat diunduh setelah seluruh approval selesai!");

        // Test PDF rendering
        $pdfService = app(PdfService::class);
        $html = $pdfService->renderHtml($submission);
        $this->assertStringContainsString($submission->document_number, $html);
        $this->assertStringContainsString($budi->name, $html);
        $this->assertStringContainsString($hcm->name, $html);
    }

    public function test_rejection_halts_workflow_and_requires_mandatory_reason(): void
    {
        $budi = User::where('username', 'budi')->first();
        $formFpd = FormType::where('code', 'FPD')->first();

        $this->actingAs($budi);
        $this->post(route('forms.submit', $formFpd->id), [
            'action' => 'submit',
            'submission_title' => 'Dinas Training Semarang',
            'kota_tujuan' => 'Semarang',
            'tanggal_berangkat' => '2026-11-25',
            'tanggal_kembali' => '2026-11-26',
            'moda_transportasi' => 'kereta',
            'estimasi_biaya' => '1500000',
            'maksud_tujuan' => 'Workshop logistik',
        ]);

        $submission = FormSubmission::where('user_id', $budi->id)->latest()->first();

        // GM Logistics rejects with mandatory reason
        $gmLog = User::where('username', 'gm.logistics')->first();
        $this->actingAs($gmLog);

        $approvalService = app(ApprovalService::class);

        // Empty reason must fail
        $failedEmpty = false;
        try {
            $approvalService->reject($submission, $gmLog, '');
        } catch (\Exception $e) {
            $failedEmpty = true;
        }
        $this->assertTrue($failedEmpty, "Alasan penolakan wajib diisi!");

        // Reject with valid reason
        $approvalService->reject($submission, $gmLog, 'Anggaran perjalanan dinas bulan ini telah melebihi kuota.');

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
}
