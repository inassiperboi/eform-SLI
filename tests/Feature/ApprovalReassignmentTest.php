<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\FormApproval;
use App\Models\FormType;
use App\Models\Position;
use App\Models\SliNotification;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\PdfService;
use App\Services\SubmissionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApprovalReassignmentTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $staff;
    protected User $managerSameDiv;
    protected User $gmSameDiv;
    protected User $managerOtherDiv;
    protected User $bodA;
    protected User $bodB;
    protected User $hrUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['Administrator', 'Super Administrator']))->firstOrFail();

        $divBisnis = Division::where('name', 'like', '%Bisnis%')->first() ?? Division::firstOrFail();
        $divOther = Division::where('id', '!=', $divBisnis->id)->first() ?? $divBisnis;

        $posStaff = Position::where('name', 'like', '%Staff%')->first() ?? Position::firstOrFail();
        $posManager = Position::where('name', 'like', '%Manager%')
            ->where('name', 'not like', '%General Manager%')
            ->where('name', 'not like', '%HR%')
            ->where('name', 'not like', '%Human Capital%')
            ->firstOrFail();
        $posGm = Position::where('name', 'like', '%General Manager%')->firstOrFail();
        $posBod = Position::where('name', 'like', '%Direktur%')->firstOrFail();

        $this->managerSameDiv = User::create([
            'name' => 'Manager Bisnis Uji',
            'username' => 'mgr_bisnis_uji',
            'email' => 'mgr_bisnis_uji@sli.test',
            'password' => Hash::make('password'),
            'employee_id' => 'SLI-MGR-01',
            'division_id' => $divBisnis->id,
            'position_id' => $posManager->id,
            'is_active' => true,
        ]);
        $this->managerSameDiv->assignRole('Verifier');

        $this->gmSameDiv = User::create([
            'name' => 'GM Bisnis Uji',
            'username' => 'gm_bisnis_uji',
            'email' => 'gm_bisnis_uji@sli.test',
            'password' => Hash::make('password'),
            'employee_id' => 'SLI-GM-01',
            'division_id' => $divBisnis->id,
            'position_id' => $posGm->id,
            'is_active' => true,
        ]);
        $this->gmSameDiv->assignRole('Verifier');

        $this->managerOtherDiv = User::create([
            'name' => 'Manager Divisi Lain',
            'username' => 'mgr_other_uji',
            'email' => 'mgr_other_uji@sli.test',
            'password' => Hash::make('password'),
            'employee_id' => 'SLI-MGR-02',
            'division_id' => $divOther->id,
            'position_id' => $posManager->id,
            'is_active' => true,
        ]);
        $this->managerOtherDiv->assignRole('Verifier');

        $this->staff = User::create([
            'name' => 'Staff Bisnis Uji',
            'username' => 'staff_bisnis_uji',
            'email' => 'staff_bisnis_uji@sli.test',
            'password' => Hash::make('password'),
            'employee_id' => 'SLI-STF-01',
            'division_id' => $divBisnis->id,
            'position_id' => $posStaff->id,
            'manager_id' => $this->managerSameDiv->id,
            'gm_id' => $this->gmSameDiv->id,
            'is_active' => true,
        ]);
        $this->staff->assignRole('Employee');

        $this->bodA = User::where('is_active', true)->get()->first(fn (User $u) => $u->isBod())
            ?? User::create([
                'name' => 'Direktur A Uji',
                'username' => 'bod_a_uji',
                'email' => 'bod_a_uji@sli.test',
                'password' => Hash::make('password'),
                'employee_id' => 'SLI-BOD-01',
                'position_id' => $posBod->id,
                'is_active' => true,
            ]);

        $this->bodB = User::where('is_active', true)->where('id', '!=', $this->bodA->id)->get()->first(fn (User $u) => $u->isBod())
            ?? User::create([
                'name' => 'Direktur B Uji',
                'username' => 'bod_b_uji',
                'email' => 'bod_b_uji@sli.test',
                'password' => Hash::make('password'),
                'employee_id' => 'SLI-BOD-02',
                'position_id' => $posBod->id,
                'is_active' => true,
            ]);

        $this->hrUser = User::where('is_active', true)->get()->first(fn (User $u) => $u->isHr()) ?? $this->admin;
    }

    public function test_only_admin_can_reassign_approvals_with_strict_role_division_rules_and_pdf_note_sync(): void
    {
        $submissionService = app(SubmissionService::class);
        $approvalService = app(ApprovalService::class);
        $fbpd = FormType::where('code', 'FBPD')->firstOrFail();

        $sub = $submissionService->submit($this->staff, $fbpd, [
            'wilayah_dinas' => 'dalam_negeri',
            'tempat_tujuan' => 'Bandung',
            'uraian_tugas' => 'Audit Cabang',
            'tanggal_berangkat' => '22/12/2026',
            'tanggal_kembali' => '23/12/2026',
            'transportasi' => ['kereta_api'],
            'penginapan' => ['hotel'],
            'persetujuan_ketentuan_fbpd' => ['setuju'],
            'persetujuan_ketentuan_fbpd_required' => '1',
        ], null, 'FBPD Reassignment Test');

        $managerStep = $sub->approvals()->where('step_order', 1)->firstOrFail();
        $gmStep = $sub->approvals()->where('step_order', 2)->firstOrFail();
        $hrStep = $sub->approvals()->where('step_order', 3)->firstOrFail();

        $managerStep->update([
            'user_id' => $this->managerSameDiv->id,
            'verifier_name' => $this->managerSameDiv->name,
            'verifier_position' => $this->managerSameDiv->position->name,
            'verifier_division' => $this->managerSameDiv->division->name,
        ]);
        $gmStep->update([
            'user_id' => $this->gmSameDiv->id,
            'verifier_name' => $this->gmSameDiv->name,
            'verifier_position' => $this->gmSameDiv->position->name,
            'verifier_division' => $this->gmSameDiv->division->name,
        ]);

        // 1. Non-admin roles cannot see Ubah Approver or POST to reassign
        foreach ([$this->staff, $this->managerSameDiv, $this->gmSameDiv] as $nonAdmin) {
            $this->actingAs($nonAdmin)
                ->get(route('submissions.show', $sub->id))
                ->assertOk()
                ->assertDontSee('Ubah Approver');

            $this->actingAs($nonAdmin)
                ->post(route('admin.approvals.reassign', $managerStep->id), [
                    'new_verifier_id' => $this->gmSameDiv->id,
                    'reason' => 'Tidak berwenang',
                ])
                ->assertForbidden();
        }

        // 2. HR step cannot be reassigned even by Admin
        $this->assertFalse($approvalService->getReassignmentContext($hrStep->fresh())['can_reassign']);
        $this->actingAs($this->admin)
            ->post(route('admin.approvals.reassign', $hrStep->id), [
                'new_verifier_id' => $this->gmSameDiv->id,
                'reason' => 'Coba alihkan HR',
            ])
            ->assertSessionHas('error');

        // 3. Manager step CANNOT be replaced by Manager from other div or BOD; MUST be GM from same div
        $this->actingAs($this->admin)
            ->post(route('admin.approvals.reassign', $managerStep->id), [
                'new_verifier_id' => $this->bodA->id,
                'reason' => 'Salah jabatan',
            ])
            ->assertSessionHas('error');

        $this->actingAs($this->admin)
            ->post(route('admin.approvals.reassign', $managerStep->id), [
                'new_verifier_id' => $this->managerOtherDiv->id,
                'reason' => 'Salah divisi',
            ])
            ->assertSessionHas('error');

        // Valid reassignment: Manager Bisnis -> GM Bisnis (same division)
        $this->actingAs($this->admin)
            ->post(route('admin.approvals.reassign', $managerStep->id), [
                'new_verifier_id' => $this->gmSameDiv->id,
                'reason' => 'Approver sedang melakukan perjalanan dinas.',
            ])
            ->assertRedirect(route('submissions.show', $sub->id))
            ->assertSessionHas('success');

        $managerStep->refresh();
        $this->assertEquals($this->gmSameDiv->id, $managerStep->user_id);
        $this->assertEquals($this->gmSameDiv->name, $managerStep->verifier_name);

        // Notification sent to replacement official
        $this->assertTrue(
            SliNotification::where('user_id', $this->gmSameDiv->id)
                ->where('form_submission_id', $sub->id)
                ->exists()
        );

        // Old approver can no longer approve
        $this->actingAs($this->managerSameDiv)
            ->post(route('verifier.approve', $sub->id), ['notes' => 'Coba approve lama'])
            ->assertSessionHas('error');

        // Timeline & Note on show page + PDF contain exact reassignment note
        $expectedNoteHeader = "Approval diganti dari {$this->managerSameDiv->name} ({$this->managerSameDiv->position->name}) menjadi {$this->gmSameDiv->name} ({$this->gmSameDiv->position->name}) dengan persetujuan atasan.";
        $this->actingAs($this->admin)
            ->get(route('submissions.show', $sub->id))
            ->assertOk()
            ->assertSee('Ubah Approver')
            ->assertSee('Riwayat Pengalihan Approval')
            ->assertSee($expectedNoteHeader)
            ->assertSee('Alasan Pengalihan: Approver sedang melakukan perjalanan dinas.');

        // Replacement approves step 1 -> PDF signature shows replacement official, NOT old approver
        $this->actingAs($this->gmSameDiv)
            ->post(route('verifier.approve', $sub->id), ['notes' => 'Disetujui pengganti'])
            ->assertRedirect();

        $pdfHtml = app(PdfService::class)->renderHtml($sub->fresh(['approvals.user.position', 'histories.user', 'values', 'formType']));
        $this->assertStringContainsString($expectedNoteHeader, $pdfHtml);
        $this->assertStringContainsString('Alasan Pengalihan: Approver sedang melakukan perjalanan dinas.', $pdfHtml);
        $this->assertStringContainsString($this->gmSameDiv->name, $pdfHtml);

        // Approved step 1 can no longer be reassigned
        $this->assertFalse($approvalService->getReassignmentContext($managerStep->fresh())['can_reassign']);

        // 4. GM step (step 2) can ONLY be replaced by Manager from same division
        $gmCtx = $approvalService->getReassignmentContext($gmStep->fresh());
        $this->assertTrue($gmCtx['can_reassign']);
        $this->assertTrue($gmCtx['candidates']->contains('id', $this->managerSameDiv->id));
        $this->assertFalse($gmCtx['candidates']->contains('id', $this->managerOtherDiv->id));
        $this->assertFalse($gmCtx['candidates']->contains('id', $this->bodA->id));
    }

    public function test_bod_approval_can_only_be_reassigned_to_another_active_bod(): void
    {
        $approvalService = app(ApprovalService::class);
        $submissionService = app(SubmissionService::class);
        $fbap = FormType::where('code', 'FBAP')->firstOrFail();

        $sub = $submissionService->submit($this->staff, $fbap, [
            'tanggal_berita_acara' => '20/12/2026',
            'kronologi' => 'Uji pengalihan BOD',
            'tindakan_perbaikan' => 'Koordinasi',
            'nominal_dampak' => '0',
        ], null, 'FBAP BOD Reassign Test');

        $bodStep = $sub->approvals()->get()->first(fn (FormApproval $a) => $a->user?->isBod());
        $this->assertNotNull($bodStep);

        $ctx = $approvalService->getReassignmentContext($bodStep);
        $this->assertTrue($ctx['can_reassign']);
        $this->assertFalse($ctx['candidates']->contains('id', $this->managerSameDiv->id));
        $this->assertFalse($ctx['candidates']->contains('id', $this->gmSameDiv->id));

        $otherBod = $ctx['candidates']->first();
        if ($otherBod) {
            $this->actingAs($this->admin)
                ->post(route('admin.approvals.reassign', $bodStep->id), [
                    'new_verifier_id' => $otherBod->id,
                    'reason' => 'Direktur sedang cuti tahunan.',
                ])
                ->assertRedirect(route('submissions.show', $sub->id))
                ->assertSessionHas('success');

            $this->assertEquals($otherBod->id, $bodStep->fresh()->user_id);
        }
    }
}
