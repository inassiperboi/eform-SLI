<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\HppDocument;
use App\Models\HppDocumentNote;
use App\Models\HppItem;
use App\Models\HppProject;
use App\Models\HppUnit;
use App\Models\Position;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\HppCalculationService;
use App\Services\HppPdfService;
use App\Services\SubmissionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HppRevisionAndDeletePermissionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $membuatUser;
    private User $mengetahuiUser;
    private User $menyetujuiUser;
    private HppProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');

        $this->admin = User::where('username', 'admin')->firstOrFail();

        $bisnisDiv = Division::where('code', 'DIV-BUS')->firstOrFail();
        $staffPos = Position::orderBy('level')->firstOrFail();

        $this->membuatUser = User::create([
            'employee_id' => 'DEL001',
            'name' => 'Pembuat HPP Uji',
            'username' => 'del.membuat',
            'email' => 'del.membuat@sli.test',
            'password' => 'password123',
            'division_id' => $bisnisDiv->id,
            'position_id' => $staffPos->id,
            'is_active' => true,
            'has_document_delete_access' => false,
        ]);
        $this->membuatUser->assignRole('Employee');

        $this->mengetahuiUser = User::create([
            'employee_id' => 'DEL002',
            'name' => 'Mengetahui HPP Uji',
            'username' => 'del.mengetahui',
            'email' => 'del.mengetahui@sli.test',
            'password' => 'password123',
            'division_id' => $bisnisDiv->id,
            'position_id' => $staffPos->id,
            'is_active' => true,
            'has_document_delete_access' => false,
        ]);
        $this->mengetahuiUser->assignRole('Employee');

        $this->menyetujuiUser = User::create([
            'employee_id' => 'DEL003',
            'name' => 'Menyetujui HPP Uji',
            'username' => 'del.menyetujui',
            'email' => 'del.menyetujui@sli.test',
            'password' => 'password123',
            'division_id' => $bisnisDiv->id,
            'position_id' => $staffPos->id,
            'is_active' => true,
            'has_document_delete_access' => false,
        ]);
        $this->menyetujuiUser->assignRole('Employee');

        $this->project = HppProject::create([
            'code' => 'REV2',
            'name' => 'Proyek Uji Revisi HPP',
            'next_sequence' => 1,
            'is_active' => true,
        ]);
    }

    public function test_master_user_delete_access_checkbox_and_hpp_3_stage_deletion_rule(): void
    {
        $payload = [
            'hpp_project_id' => $this->project->id,
            'document_date' => '2026-12-16',
            'customer_name' => 'PT Uji Hapus Bertingkat',
            'project_name' => 'Proyek Hapus Bertingkat',
            'item_name' => 'Semen Tonasa',
            'unit' => 'TON',
            'signers' => [
                ['signer_group' => 'membuat', 'order_index' => 1, 'user_id' => $this->membuatUser->id, 'name' => $this->membuatUser->name, 'position' => 'Staff', 'email' => $this->membuatUser->email],
                ['signer_group' => 'mengetahui', 'order_index' => 1, 'user_id' => $this->mengetahuiUser->id, 'name' => $this->mengetahuiUser->name, 'position' => 'Manager', 'email' => $this->mengetahuiUser->email],
                ['signer_group' => 'menyetujui', 'order_index' => 1, 'user_id' => $this->menyetujuiUser->id, 'name' => $this->menyetujuiUser->name, 'position' => 'GM', 'email' => $this->menyetujuiUser->email],
            ],
        ];

        $this->actingAs($this->membuatUser)->post(route('hpp.store'), [
            'after_save' => 'submit',
            'payload_json' => json_encode($payload),
        ])->assertRedirect();

        $doc = HppDocument::firstOrFail();

        // Without checkbox has_document_delete_access, even Membuat cannot delete
        $this->assertFalse($doc->canBeDeletedBy($this->membuatUser));
        $this->actingAs($this->membuatUser)->delete(route('hpp.destroy', $doc->id))->assertForbidden();

        // Grant has_document_delete_access via Master Pegawai update to Membuat, Mengetahui, and Menyetujui
        foreach ([$this->membuatUser, $this->mengetahuiUser, $this->menyetujuiUser] as $u) {
            $this->actingAs($this->admin)->put(route('admin.users.update', $u->id), [
                'name' => $u->name,
                'employee_id' => $u->employee_id,
                'username' => $u->username,
                'email' => $u->email,
                'division_id' => $u->division_id,
                'position_id' => $u->position_id,
                'is_active' => 1,
                'has_document_delete_access' => 1,
            ])->assertRedirect(route('admin.users.index'));
        }

        $this->membuatUser->refresh();
        $this->mengetahuiUser->refresh();
        $this->menyetujuiUser->refresh();

        // Stage 0 (no approvals yet): Membuat CAN delete; Mengetahui & Menyetujui CANNOT
        $this->assertTrue($doc->fresh()->canBeDeletedBy($this->membuatUser));
        $this->assertFalse($doc->fresh()->canBeDeletedBy($this->mengetahuiUser));
        $this->assertFalse($doc->fresh()->canBeDeletedBy($this->menyetujuiUser));

        $dummySig = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        // Membuat approves -> Stage 1 (Mengetahui active): Membuat CANNOT delete; Mengetahui CAN delete; Menyetujui CANNOT
        $this->actingAs($this->membuatUser)->post(route('hpp.approval.decide', $doc->id), [
            'decision' => 'approved',
            'signature_data' => $dummySig,
        ])->assertRedirect();

        $this->assertFalse($doc->fresh()->canBeDeletedBy($this->membuatUser));
        $this->assertTrue($doc->fresh()->canBeDeletedBy($this->mengetahuiUser));
        $this->assertFalse($doc->fresh()->canBeDeletedBy($this->menyetujuiUser));

        // Mengetahui approves -> Stage 2 (Menyetujui active): Membuat & Mengetahui CANNOT; Menyetujui CAN delete
        $this->actingAs($this->mengetahuiUser)->post(route('hpp.approval.decide', $doc->id), [
            'decision' => 'approved',
            'signature_data' => $dummySig,
        ])->assertRedirect();

        $this->assertFalse($doc->fresh()->canBeDeletedBy($this->membuatUser));
        $this->assertFalse($doc->fresh()->canBeDeletedBy($this->mengetahuiUser));
        $this->assertTrue($doc->fresh()->canBeDeletedBy($this->menyetujuiUser));

        // Menyetujui actually executes delete at Stage 2 -> succeeds
        $this->actingAs($this->menyetujuiUser)
            ->delete(route('hpp.destroy', $doc->id))
            ->assertRedirect(route('hpp.index'));

        $this->assertDatabaseMissing('hpp_documents', ['id' => $doc->id]);
    }

    public function test_ba_fbap_3_stage_deletion_rule_with_delete_permission(): void
    {
        $staff = User::where('username', 'nuraini')->firstOrFail();       // Business staff
        $manager = User::where('username', 'yanuarprasetyo')->firstOrFail(); // Logistik Manager
        $gm = User::where('username', 'odysseus')->firstOrFail();         // GM Bisnis (Mengetahui)
        $bod = User::where('username', 'lieyin')->firstOrFail();          // BOD (Menyetujui)

        $fbap = FormType::where('code', 'FBAP')->firstOrFail();
        $submission = app(SubmissionService::class)->submit($staff, $fbap, [
            'penyimpangan_berupa' => 'Pengiriman mendadak di luar jadwal normal.',
            'alasan_penyimpangan' => 'Permintaan proyek mendesak.',
        ], null, 'BA Uji Hapus Bertingkat');

        // Without delete access checkbox, even creator cannot delete FBAP
        $this->assertFalse($submission->canBeDeletedBy($staff));

        // Grant delete access to staff, gm, and bod
        $staff->forceFill(['has_document_delete_access' => true])->save();
        $gm->forceFill(['has_document_delete_access' => true])->save();
        $bod->forceFill(['has_document_delete_access' => true])->save();

        // Stage 0 (0 approvals): Pembuat CAN delete; GM & BOD CANNOT
        $this->assertTrue($submission->fresh()->canBeDeletedBy($staff));
        $this->assertFalse($submission->fresh()->canBeDeletedBy($gm));
        $this->assertFalse($submission->fresh()->canBeDeletedBy($bod));

        // First step (Manager) approves -> Stage 1 (awaiting Mengetahui Atasan = GM): Pembuat CANNOT, GM CAN, BOD CANNOT
        $firstStep = $submission->approvals()->orderBy('step_order')->firstOrFail();
        $firstApprover = User::findOrFail($firstStep->user_id);
        app(ApprovalService::class)->approve($submission->fresh(), $firstApprover, 'Manager OK');

        $submission->refresh();
        $this->assertFalse($submission->canBeDeletedBy($staff));
        $this->assertTrue($submission->canBeDeletedBy($gm));
        $this->assertFalse($submission->canBeDeletedBy($bod));

        // GM (Mengetahui) approves -> Stage 2 (Menyetujui BOD): Pembuat & GM CANNOT, BOD CAN
        app(ApprovalService::class)->approve($submission->fresh(), $gm, 'GM Mengetahui OK');

        $submission->refresh();
        $this->assertFalse($submission->canBeDeletedBy($staff));
        $this->assertFalse($submission->canBeDeletedBy($gm));
        $this->assertTrue($submission->canBeDeletedBy($bod));

        // BOD deletes at Menyetujui stage
        $this->actingAs($bod)
            ->delete(route('submissions.destroy', $submission->id))
            ->assertRedirect(route('submissions.index'));

        $this->assertDatabaseMissing('form_submissions', ['id' => $submission->id]);
    }

    public function test_master_item_supports_multiple_units_and_logistics_uses_non_ctn_default(): void
    {
        $unitTon = HppUnit::firstOrCreate(['code' => 'TON'], ['name' => 'Ton', 'is_active' => true]);
        $unitSak = HppUnit::firstOrCreate(['code' => 'SAK'], ['name' => 'Sak', 'is_active' => true]);
        $unitKg = HppUnit::firstOrCreate(['code' => 'KG'], ['name' => 'Kilogram', 'is_active' => true]);

        $res = $this->actingAs($this->membuatUser)->postJson(route('hpp.master.items.store'), [
            'code' => 'MULTI-01',
            'name' => 'Semen Multi Satuan',
            'category' => 'Material',
            'default_unit_id' => $unitTon->id,
            'standard_unit' => 'TON',
            'unit_ids' => [$unitTon->id, $unitSak->id, $unitKg->id],
        ]);
        $res->assertCreated();

        $item = HppItem::where('code', 'MULTI-01')->firstOrFail();
        $this->assertEqualsCanonicalizing(['TON', 'SAK', 'KG'], $item->availableUnitCodes());

        // Logistics row without explicit price_unit falls back to form unit ('TON'), NOT 'CTN'
        $calc = app(HppCalculationService::class)->calculateFromPayload([
            'unit' => 'TON',
            'logistics_items' => [
                ['item_name' => 'BURUH (TON)', 'price' => 30000, 'qty_factor' => 1, 'conversion_quantity' => 20],
            ],
        ]);
        $this->assertSame('TON', $calc['logistics_items'][0]['price_unit']);
        $this->assertEquals(1500.0, (float) $calc['logistics_items'][0]['hpp1_amount']);
    }

    public function test_roundup_digits_unified_cost_manual_alternative_single_total_and_rich_notes(): void
    {
        $payload = [
            'hpp_project_id' => $this->project->id,
            'document_date' => '2026-12-16',
            'customer_name' => 'PT Semen Campuran',
            'project_name' => 'Proyek Komposisi',
            'item_name' => 'Semen PCC',
            'unit' => 'SAK',
            'additional_cost_percent' => 1.25,
            'additional_cost_label' => 'Toleransi Susut',
            'tax_note' => 'EXCLUDE PPN 11%',
            'roundup_digits' => -2, // Ratusan ke atas (100)
            'logistics_items' => [
                ['item_name' => 'Angkutan', 'price' => 50000, 'price_unit' => 'SAK', 'qty_factor' => 1, 'conversion_quantity' => 1, 'hpp1_unit' => 'SAK'],
            ],
            'material_items' => [
                ['option_number' => 1, 'item_name' => 'Semen Regular', 'price' => 40000, 'unit' => 'SAK', 'hpp1_unit' => 'SAK', 'so_destination' => 'PROJECT MERAUKE'],
            ],
            'shipping_conditions' => [
                ['code_key' => 'cond_gudang', 'name' => 'Franco Gudang Kota', 'selected_logistics_options' => [1], 'extra_fee' => 0, 'unit_divisor' => 1, 'unit_label' => 'SAK'],
            ],
            'alternatives' => [
                [
                    'material_option_number' => null,
                    'condition_code_key' => null,
                    'material_name' => 'Campuran Regular + Project',
                    'shipping_condition_name' => 'Franco Gudang Kota',
                    'so_destination' => 'PROJECT MERAUKE',
                    'material_unit_price' => 40428,
                    'logistics_unit_price' => 50220,
                    'is_selected_for_final' => true,
                    'is_manual_composition' => true,
                ],
            ],
            'document_notes' => [
                '<b>Catatan Penting</b> dengan <mark style="background-color: #fef08a;">stabilo kuning</mark><script>alert(1)</script>',
            ],
        ];

        $calculated = app(HppCalculationService::class)->calculateFromPayload($payload);
        $alt = $calculated['alternatives'][0];
        // Per-component round up (-2 ratusan): ROUNDUP(40428*1.0125)=41000 + ROUNDUP(50220*1.0125)=50900 => 91900
        $this->assertEquals(90648.0, (float) $alt['subtotal_hpp1']);
        $this->assertEquals(1133.1, (float) $alt['additional_cost_amount']);
        $this->assertEquals(91900, (int) $alt['total_hpp1']);

        // Store draft and render PDF HTML
        $this->actingAs($this->membuatUser)->post(route('hpp.store'), [
            'after_save' => 'draft',
            'payload_json' => json_encode($payload),
        ])->assertRedirect();

        $doc = HppDocument::where('hpp_project_id', $this->project->id)->latest('id')->firstOrFail();
        $rev = $doc->currentRevision;

        $this->assertEquals(-2, (int) $rev->roundup_digits);
        $html = app(HppPdfService::class)->renderHtml($rev, true);

        // PDF matches single Blue HPP 1 card layout (no Yellow block, no old "Alternatif Kondisi Pengiriman" / "Marketing dapat menggunakan")
        $this->assertStringNotContainsString('TOTAL HPP1 (Round Up)', $html);
        $this->assertStringNotContainsString('HPP 1 FINAL (Round Up)', $html);
        $this->assertStringNotContainsString('Alternatif Kondisi Pengiriman &amp; Perhitungan HPP 1', $html);
        $this->assertStringNotContainsString('Marketing dapat menggunakan HPP 1 Berikut', $html);
        $this->assertStringNotContainsString('alt-body-yellow', $html);
        $this->assertStringContainsString('Rincian Perhitungan HPP 1', $html);
        $this->assertStringContainsString('Manual/Campuran', $html);
        $this->assertStringNotContainsString('Rekomendasi Biru', $html);
        $this->assertStringContainsString('Rp 91.900 /SAK', $html);
        $this->assertStringContainsString('<b>Catatan Penting</b>', $html);
        $this->assertStringContainsString('background-color: #fef08a', $html);
        $this->assertStringNotContainsString('<script>', $html);

        // Draft PDF download works
        $pdfRes = $this->actingAs($this->membuatUser)->get(route('hpp.pdf.download', $doc->id));
        $pdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());

        // Editor view reflects single unified Biaya Tambahan (%), Round Up selector, single Biru card layout, and rich text toolbar
        $editRes = $this->actingAs($this->membuatUser)->get(route('hpp.edit', $doc->id))->assertOk();
        $editRes->assertSee('Round Up:')
            ->assertSee('No Stabilo')
            ->assertSee('addManualAlternative()')
            ->assertSee('Download PDF (Draft)')
            ->assertDontSee('Rekomendasi Biru')
            ->assertDontSee('Alternatif Kondisi Pengiriman &amp; Perhitungan HPP 1', false)
            ->assertDontSee('TOTAL HPP1 (Round Up)');

        // Validate exact Semen Tonasa + Franco Gudang Kota numbers (45.721 + 53.470 = 99.191; +1.25% = 100.431)
        $exactCalc = app(HppCalculationService::class)->calculateFromPayload([
            'hpp_project_id' => $this->project->id,
            'document_date' => '2026-12-17',
            'customer_name' => 'PT Validasi Merauke',
            'item_name' => 'SEMEN TONASA PCC @50KG',
            'unit' => 'sak',
            'additional_cost_percent' => 1.25,
            'additional_cost_label' => 'Toleransi Susut',
            'roundup_digits' => 0,
            'logistics_items' => [
                ['option_number' => 1, 'item_name' => 'Logistik Paket Merauke', 'price' => 53470, 'price_unit' => 'sak', 'qty_factor' => 1, 'conversion_quantity' => 1, 'hpp1_unit' => 'sak'],
            ],
            'material_items' => [
                ['option_number' => 1, 'item_name' => 'SEMEN TONASA PCC @50KG', 'price' => 45721, 'unit' => 'sak', 'hpp1_unit' => 'sak', 'so_destination' => 'REGULER MERAUKE'],
            ],
            'shipping_conditions' => [
                ['code_key' => 'franco_kota', 'name' => 'Franco Gudang Kota (dari gudang SLI Merauke)', 'selected_logistics_options' => [1], 'extra_fee' => 0, 'unit_divisor' => 1, 'unit_label' => 'sak'],
            ],
            'alternatives' => [
                ['material_option_number' => 1, 'condition_code_key' => 'franco_kota', 'so_destination' => 'REGULER MERAUKE', 'is_selected_for_final' => true],
            ],
        ]);
        $row = $exactCalc['alternatives'][0];
        $this->assertEquals(45721.0, (float) $row['material_unit_price']);
        $this->assertEquals(53470.0, (float) $row['logistics_unit_price']);
        $this->assertEquals(99191.0, (float) $row['subtotal_hpp1']);
        $this->assertEquals(1239.8875, (float) $row['additional_cost_amount']);
        // Per-component round up: ROUNDUP(45721 + 571.5125) = 46293, ROUNDUP(53470 + 668.375) = 54139 => 46293 + 54139 = 100432
        $this->assertEquals(100432, (int) $row['total_hpp1']);
    }

    public function test_edit_page_loads_cleanly_for_minimal_legacy_draft_with_contributors_and_admin(): void
    {
        $minimalPayload = [
            'hpp_project_id' => $this->project->id,
            'document_date' => '2026-12-12',
            'customer_name' => 'PT Legacy Minimal',
            'item_name' => 'Semen Legacy',
        ];

        $this->actingAs($this->membuatUser)->post(route('hpp.store'), [
            'after_save' => 'draft',
            'payload_json' => json_encode($minimalPayload),
        ])->assertRedirect();

        $doc = HppDocument::where('hpp_project_id', $this->project->id)->latest('id')->firstOrFail();

        // Add contributor and update to generate version history
        $doc->contributors()->create([
            'user_id' => $this->mengetahuiUser->id,
            'role' => \App\Models\HppDocumentContributor::ROLE_EDITOR,
            'added_by' => $this->membuatUser->id,
        ]);

        // Release initial lock if any and open /hpp/{id}/edit as Super Admin
        $doc->activeLock()?->delete();
        $doc->update(['editing_by_user_id' => null, 'editing_heartbeat_at' => null]);

        $this->actingAs($this->admin)
            ->get(route('hpp.edit', $doc->id))
            ->assertOk()
            ->assertSee('PT Legacy Minimal')
            ->assertSee('Kolaborasi &amp; Kontributor Dokumen', false);
    }
}
