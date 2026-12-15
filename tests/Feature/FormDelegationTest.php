<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\FormDelegation;
use App\Models\FormMenu;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\HppDocument;
use App\Models\HppProject;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\HppPdfService;
use App\Services\PdfService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FormDelegationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $inas;      // Created By / Delegator (IT / HC)
    protected User $budi;      // Represented Employee 1 (Bisnis)
    protected User $sinta;     // Represented Employee 2
    protected User $ungranted; // Employee not delegated

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');

        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->inas = User::where('username', 'inas.nz')->first()
            ?? User::where('username', 'imelda.i')->firstOrFail();
        $this->budi = User::where('username', 'rina.ds')->firstOrFail();
        $this->sinta = User::where('username', 'rahendra.w')->firstOrFail();
        $this->ungranted = User::where('username', 'nicole.cv')->firstOrFail();
    }

    public function test_admin_can_configure_per_menu_delegations_in_master_user_without_changing_role(): void
    {
        FormMenu::syncFromCatalog();
        $fpcMenu = FormMenu::where('code', 'FPC')->firstOrFail();
        $hppMenu = FormMenu::where('code', FormMenu::CODE_HPP1)->firstOrFail();

        $originalRoles = $this->inas->getRoleNames()->values()->all();

        $this->actingAs($this->admin)
            ->get(route('admin.users.edit', $this->inas->id))
            ->assertOk()
            ->assertSee('Seluruh Form')
            ->assertSee('Tambahkan semua jenis form aktif sekaligus');

        $response = $this->actingAs($this->admin)->put(route('admin.users.update', $this->inas->id), [
            'name' => $this->inas->name,
            'employee_id' => $this->inas->employee_id,
            'username' => $this->inas->username,
            'email' => $this->inas->email,
            'division_id' => $this->inas->division_id,
            'department_id' => $this->inas->department_id,
            'position_id' => $this->inas->position_id,
            'is_active' => '1',
            'delegations_present' => '1',
            'delegations' => [
                [
                    'represented_employee_id' => $this->budi->id,
                    'form_menu_id' => $fpcMenu->id,
                    'is_active' => '1',
                ],
                [
                    'represented_employee_id' => $this->sinta->id,
                    'form_menu_id' => $fpcMenu->id,
                    'is_active' => '1',
                ],
                [
                    'represented_employee_id' => $this->budi->id,
                    'form_menu_id' => $hppMenu->id,
                    'is_active' => '1',
                ],
            ],
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $this->assertEquals($originalRoles, $this->inas->fresh()->getRoleNames()->values()->all());

        $this->assertDatabaseHas('form_delegations', [
            'delegator_user_id' => $this->inas->id,
            'represented_employee_id' => $this->budi->id,
            'form_menu_id' => $fpcMenu->id,
            'is_active' => 1,
            'granted_by' => $this->admin->id,
        ]);

        $this->assertDatabaseHas('form_delegations', [
            'delegator_user_id' => $this->inas->id,
            'represented_employee_id' => $this->budi->id,
            'form_menu_id' => $hppMenu->id,
            'is_active' => 1,
        ]);
    }

    public function test_general_form_delegation_separates_created_by_and_represented_employee_and_hides_created_by_from_pdf(): void
    {
        FormMenu::syncFromCatalog();
        $fpc = FormType::where('code', 'FPC')->firstOrFail();
        $fpd = FormType::where('code', 'FPD')->firstOrFail();
        $fpcMenu = FormMenu::resolveForFormType($fpc);

        $grant = FormDelegation::create([
            'delegator_user_id' => $this->inas->id,
            'represented_employee_id' => $this->budi->id,
            'form_menu_id' => $fpcMenu->id,
            'is_active' => true,
            'granted_by' => $this->admin->id,
        ]);

        // 1. Granted menu displays Atas Nama dropdown without 4-box employee card clutter
        $this->actingAs($this->inas)->get(route('forms.apply', ['formType' => $fpc->id, 'represented_employee_id' => $this->budi->id]))
            ->assertOk()
            ->assertSee('Atas Nama')
            ->assertSee($this->budi->name)
            ->assertDontSee('NIP / ID Karyawan')
            ->assertDontSee('Jabatan Pengaju')
            ->assertDontSee('Akun Saya')
            ->assertDontSee($this->ungranted->name);

        // 2. Non-granted menu (FPD) does NOT display Atas Nama dropdown, hides logged-in identity box, and rejects forged represented_employee_id
        $this->actingAs($this->inas)->get(route('forms.apply', $fpd->id))
            ->assertOk()
            ->assertDontSee('name="represented_employee_id"')
            ->assertDontSee('NIP / ID Karyawan')
            ->assertDontSee('Otomatis dari Akun Login');

        $this->actingAs($this->inas)->post(route('forms.submit', $fpd->id), [
            'action' => 'submit',
            'submission_title' => 'Forged Delegation Attempt',
            'represented_employee_id' => $this->budi->id,
            'kota_tujuan' => 'Jakarta',
            'moda_transportasi' => 'pesawat',
            'tanggal_berangkat' => '20/12/2026',
            'tanggal_kembali' => '21/12/2026',
            'estimasi_biaya' => '1000000',
            'maksud_tujuan' => 'Uji Keamanan',
        ])->assertSessionHasErrors('represented_employee_id');

        $this->assertDatabaseMissing('form_submissions', [
            'title' => 'Forged Delegation Attempt',
        ]);

        // 3. Submit FPC on behalf of Budi
        $submitRes = $this->actingAs($this->inas)->post(route('forms.submit', $fpc->id), [
            'action' => 'submit',
            'submission_title' => 'Cuti Tahunan Budi via Delegasi',
            'represented_employee_id' => $this->budi->id,
            'jenis_cuti' => 'Cuti Tahunan',
            'tanggal_mulai' => '21/12/2026',
            'tanggal_selesai' => '22/12/2026',
            'no_telepon' => '081234567890',
            'alasan_cuti' => 'Urusan keluarga penting',
            'pegawai_pengganti' => $this->sinta->id,
        ]);
        $submitRes->assertRedirect();

        $submission = FormSubmission::where('title', 'Cuti Tahunan Budi via Delegasi')->firstOrFail();

        $this->assertEquals($this->inas->id, $submission->created_by_user_id);
        $this->assertEquals($this->budi->id, $submission->represented_employee_id);
        $this->assertEquals($this->budi->id, $submission->user_id);
        $this->assertEquals($grant->id, $submission->delegation_id);
        $this->assertEquals($this->budi->name, $submission->submitter_name);
        $this->assertEquals($this->budi->position?->name, $submission->submitter_position_name);

        // Complete approvals so PDF becomes downloadable
        $approvalService = app(ApprovalService::class);
        foreach ($submission->approvals()->orderBy('step_order')->get() as $step) {
            $approvalService->approve($submission->fresh(), User::findOrFail($step->user_id), 'Disetujui.');
        }

        // PDF renders Budi's identity and NEVER exposes Created By (Inas)
        $pdfHtml = app(PdfService::class)->renderHtml($submission->fresh());
        $this->assertStringContainsString($this->budi->name, $pdfHtml);
        $this->assertStringNotContainsString($this->inas->name, $pdfHtml);

        // Non-audit user (Budi) sees document details WITHOUT Created By / Internal Audit panel
        $this->actingAs($this->budi)->get(route('submissions.show', $submission->id))
            ->assertOk()
            ->assertSee($this->budi->name)
            ->assertDontSee('Detail Audit Dokumen')
            ->assertDontSee($this->inas->name);

        // Inline dark audit panel is no longer displayed on submission detail; Admin/Auditor inspects via Audit Trail / /audit-dokumen
        $this->actingAs($this->admin)->get(route('submissions.show', $submission->id))
            ->assertOk()
            ->assertDontSee('Detail Audit Dokumen');

        $this->actingAs($this->admin)->get(route('admin.audit.index'))
            ->assertOk()
            ->assertSee($this->inas->name)
            ->assertSee($this->budi->name)
            ->assertSee($submission->document_number);

        // Also check dedicated permission-gated audit route (/audit-dokumen) works for Admin & Auditor role
        $this->actingAs($this->admin)->get(route('audit.documents'))
            ->assertOk()
            ->assertSee($submission->document_number);
        $this->actingAs($this->budi)->get(route('audit.documents'))
            ->assertStatus(403);
    }

    public function test_hpp1_delegation_and_revocation_preserve_existing_documents_and_block_new_ones(): void
    {
        FormMenu::syncFromCatalog();
        $hppMenu = FormMenu::resolveForHpp1();
        $project = HppProject::create([
            'code' => 'DLG',
            'name' => 'Proyek Delegasi HPP',
            'next_sequence' => 1,
            'is_active' => true,
        ]);

        // Without delegation, non-Bisnis staff (ungranted) cannot create HPP 1
        $this->actingAs($this->ungranted)->get(route('hpp.create'))
            ->assertStatus(403);

        $grant = FormDelegation::create([
            'delegator_user_id' => $this->ungranted->id,
            'represented_employee_id' => $this->budi->id,
            'form_menu_id' => $hppMenu->id,
            'is_active' => true,
            'granted_by' => $this->admin->id,
        ]);

        $this->actingAs($this->ungranted)->get(route('hpp.create'))
            ->assertOk()
            ->assertDontSee('Atas Nama');

        $payload = [
            'represented_employee_id' => $this->budi->id,
            'hpp_project_id' => $project->id,
            'document_date' => '2026-12-15',
            'customer_name' => 'PT Customer Delegasi',
            'project_name' => 'Proyek Delegasi HPP',
            'item_name' => 'Semen Curah',
            'quantity' => 50,
            'unit' => 'sak',
            'logistics_items' => [
                [
                    'item_name' => 'Angkutan Truk',
                    'supplier_name' => 'Vendor Angkut',
                    'price' => 100000,
                    'qty_factor' => 1,
                ],
            ],
            'material_items' => [
                [
                    'option_number' => 1,
                    'item_name' => 'Semen Curah',
                    'supplier_name' => 'Pabrik Semen',
                    'price' => 50000,
                    'unit' => 'sak',
                ],
            ],
            'shipping_conditions' => [
                [
                    'code_key' => 'cond_1',
                    'name' => 'FOT Gudang SLI',
                    'selected_logistics_options' => [1],
                    'extra_fee' => 0,
                    'unit_divisor' => 1,
                    'unit_label' => 'sak',
                ],
            ],
            'alternatives' => [
                [
                    'material_option_number' => 1,
                    'condition_code_key' => 'cond_1',
                    'additional_cost_percent' => 1,
                    'is_selected_for_final' => true,
                ],
            ],
            'signers' => [
                [
                    'signer_group' => 'membuat',
                    'order_index' => 1,
                    'user_id' => $this->sinta->id,
                    'name' => $this->sinta->name,
                    'position' => 'SPV Darat',
                    'email' => $this->sinta->email,
                ],
            ],
        ];

        $this->actingAs($this->ungranted)->post(route('hpp.store'), [
            'payload_json' => json_encode($payload),
            'after_save' => 'draft',
        ])->assertRedirect();

        $hppDoc = HppDocument::where('base_document_number', 'like', '%/SLI/DLG/%')->firstOrFail();
        $this->assertEquals($this->ungranted->id, $hppDoc->created_by_user_id);
        $this->assertEquals($this->budi->id, $hppDoc->represented_employee_id);
        $this->assertEquals($grant->id, $hppDoc->delegation_id);

        // Business view & HPP PDF must show Atas Nama (Budi), and NEVER Created By (ungranted)
        $this->actingAs($this->budi)->get(route('hpp.show', $hppDoc->id))
            ->assertOk()
            ->assertSee($this->budi->name)
            ->assertDontSee($this->ungranted->name)
            ->assertDontSee('Detail Audit Dokumen FORM HPP 1');

        $hppPdfHtml = view('hpp.pdf', [
            'revision' => $hppDoc->currentRevision()->with([
                'logisticsItems',
                'materialItems',
                'shippingConditions',
                'shippingAlternatives',
                'documentNotes',
                'signers',
            ])->firstOrFail(),
            'document' => $hppDoc,
            'logoBase64' => null,
            'signersByGroup' => [
                'membuat' => $hppDoc->currentRevision->signers->where('signer_group', 'membuat')->values(),
                'mengetahui' => collect(),
                'menyetujui' => collect(),
            ],
            'isDraftOrPreview' => true,
            'selectedAlternatives' => $hppDoc->currentRevision->shippingAlternatives,
            'logisticsTotal' => 100000,
        ])->render();
        $this->assertStringNotContainsString($this->ungranted->name, $hppPdfHtml);
        $this->assertStringContainsString($this->sinta->name, $hppPdfHtml);

        // Inline dark audit panel is also omitted on HPP detail page; Admin/Auditor checks via /audit-dokumen
        $this->actingAs($this->admin)->get(route('hpp.show', $hppDoc->id))
            ->assertOk()
            ->assertDontSee('Detail Audit Dokumen FORM HPP 1');

        $this->actingAs($this->admin)->get(route('audit.documents'))
            ->assertOk()
            ->assertSee($hppDoc->base_document_number)
            ->assertSee($this->ungranted->name)
            ->assertSee($this->budi->name);

        // Revoke delegation
        $grant->update(['is_active' => false]);

        // Existing HPP document remains intact with original Atas Nama and Created By
        $hppDoc->refresh();
        $this->assertEquals($this->budi->id, $hppDoc->represented_employee_id);
        $this->assertEquals($this->ungranted->id, $hppDoc->created_by_user_id);

        // Creating a NEW HPP document after revocation is blocked (403)
        $this->actingAs($this->ungranted)->post(route('hpp.store'), [
            'payload_json' => json_encode($payload),
            'after_save' => 'draft',
        ])->assertStatus(403);
    }

    public function test_bulk_seluruh_form_excludes_hpp1_for_non_bisnis_users_and_cleanup_migration_removes_inadvertent_hpp1_grants(): void
    {
        FormMenu::syncFromCatalog();
        $hppMenu = FormMenu::resolveForHpp1();
        $fpcMenu = FormMenu::where('code', 'FPC')->firstOrFail();

        $marketingStaff = User::where('username', 'ahmadyafis')->firstOrFail();

        // Admin edit view for Marketing staff must disallow HPP1 in "Seluruh Form"
        $this->actingAs($this->admin)
            ->get(route('admin.users.edit', $marketingStaff->id))
            ->assertOk()
            ->assertSee('allowHppInAll: false', false)
            ->assertSee("kecuali HPP 1", false);

        // Admin edit view for Administrator allows HPP1 in "Seluruh Form"
        $this->actingAs($this->admin)
            ->get(route('admin.users.edit', $this->inas->id))
            ->assertOk()
            ->assertSee('allowHppInAll: true', false);

        // Simulate legacy inadvertent HPP1 + FPC delegation on Marketing staff from old "Seluruh Form"
        FormDelegation::create([
            'delegator_user_id' => $marketingStaff->id,
            'represented_employee_id' => $this->budi->id,
            'form_menu_id' => $hppMenu->id,
            'is_active' => true,
            'granted_by' => $this->admin->id,
        ]);
        FormDelegation::create([
            'delegator_user_id' => $marketingStaff->id,
            'represented_employee_id' => $this->budi->id,
            'form_menu_id' => $fpcMenu->id,
            'is_active' => true,
            'granted_by' => $this->admin->id,
        ]);

        // Before cleanup migration, inadvertent HPP1 delegation made the HPP menu appear
        $this->actingAs($marketingStaff->fresh())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Divisi Bisnis & HPP 1', false);

        // Run cleanup migration
        $migration = require database_path('migrations/2026_12_15_200000_revoke_non_eligible_hpp1_delegations.php');
        $migration->up();

        // Marketing staff retains FPC delegation, loses inadvertent HPP1 delegation, and HPP menu disappears
        $this->assertDatabaseMissing('form_delegations', [
            'delegator_user_id' => $marketingStaff->id,
            'form_menu_id' => $hppMenu->id,
        ]);
        $this->assertDatabaseHas('form_delegations', [
            'delegator_user_id' => $marketingStaff->id,
            'form_menu_id' => $fpcMenu->id,
            'is_active' => 1,
        ]);

        $this->actingAs($marketingStaff->fresh())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Divisi Bisnis & HPP 1', false);
        $this->actingAs($marketingStaff->fresh())->get(route('hpp.index'))->assertForbidden();
        $this->actingAs($marketingStaff->fresh())->get(route('hpp.create'))->assertForbidden();
    }
}
