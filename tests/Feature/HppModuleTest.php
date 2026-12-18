<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\HppDocument;
use App\Models\HppProject;
use App\Models\HppUnit;
use App\Models\Position;
use App\Models\User;
use App\Services\HppCalculationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HppModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $bisnisUser;
    private User $managerUser;
    private User $gmUser;
    private User $otherStaff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');

        $bisnisDiv = Division::where('code', 'DIV-BUS')->firstOrFail();
        $hcDiv = Division::where('code', 'DIV-HC')->firstOrFail();
        $staffPos = Position::orderBy('level')->firstOrFail();
        $gmPos = Position::where('name', 'like', '%GENERAL MANAGER BISNIS%')->first() ?? $staffPos;

        $this->bisnisUser = User::create([
            'employee_id' => 'BUS001',
            'name' => 'Staf Bisnis Satu',
            'username' => 'staf.bisnis',
            'email' => 'bisnis1@sli.test',
            'password' => 'password123',
            'division_id' => $bisnisDiv->id,
            'position_id' => $gmPos->id,
            'is_active' => true,
        ]);
        $this->bisnisUser->assignRole('Employee');

        $this->managerUser = User::create([
            'employee_id' => 'MGR001',
            'name' => 'Manajer Logistik Uji',
            'username' => 'mgr.logistik',
            'email' => 'mgr@sli.test',
            'password' => 'password123',
            'division_id' => $hcDiv->id,
            'position_id' => $staffPos?->id,
            'is_active' => true,
        ]);
        $this->managerUser->assignRole('Employee');

        $this->gmUser = User::create([
            'employee_id' => 'GM001',
            'name' => 'GM Bisnis Uji',
            'username' => 'gm.bisnis',
            'email' => 'gm@sli.test',
            'password' => 'password123',
            'division_id' => $bisnisDiv->id,
            'position_id' => $gmPos->id,
            'is_active' => true,
        ]);
        $this->gmUser->assignRole('Employee');

        $this->otherStaff = User::create([
            'employee_id' => 'OTH001',
            'name' => 'Karyawan Non Bisnis',
            'username' => 'non.bisnis',
            'email' => 'other@sli.test',
            'password' => 'password123',
            'division_id' => $hcDiv->id,
            'position_id' => $staffPos?->id,
            'is_active' => true,
        ]);
        $this->otherStaff->assignRole('Employee');
    }

    public function test_non_bisnis_staff_without_assignment_cannot_access_confidential_hpp_module(): void
    {
        $this->actingAs($this->otherStaff)
            ->get(route('hpp.index'))
            ->assertStatus(403);

        $this->actingAs($this->otherStaff)
            ->get(route('hpp.create'))
            ->assertStatus(403);

        $this->actingAs($this->bisnisUser)
            ->get(route('hpp.index'))
            ->assertOk();
    }

    public function test_hpp1_menu_visibility_is_restricted_to_bisnis_bod_hr_and_administrator(): void
    {
        $allowedUsernames = [
            'febriantika',    // Divisi Bisnis Staff
            'odysseus',       // GM Bisnis (Divisi Bisnis)
            'antonidavid',    // BOD (Direktur Utama)
            'lieyin',         // BOD (Direktur)
            'imelda.i',       // HR Manager
            'rani.ap',        // HR Staff
            'admin',          // Administrator
            'inas.nz',        // Administrator (IT Support)
        ];

        foreach ($allowedUsernames as $username) {
            $user = User::where('username', $username)->firstOrFail();

            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Divisi Bisnis & HPP 1', false);

            $this->actingAs($user)->get(route('hpp.index'))->assertOk();
            $this->actingAs($user)->get(route('hpp.create'))->assertOk();
            $this->actingAs($user)->get(route('hpp.approvals.inbox'))->assertOk();
        }

        $deniedUsernames = [
            'ahmadyafis',       // Pegawai biasa Marketing
            'dila.fj',          // Pegawai biasa FAT
            'khoirul.a',        // GA Staff (bukan HR)
            'wahyuertanto',     // Office Boy & Kurir (bukan HR)
            'wahyufirmansyah',  // GM Marketing (bukan Divisi Bisnis / BOD / HR / Admin)
            'indra.mh',         // Marketing Retail Manager (bukan Divisi Bisnis / BOD / HR / Admin)
            'yosia.dd',         // Marketing Project Manager (bukan Divisi Bisnis / BOD / HR / Admin)
            'sianlie',          // GM FAT (bukan Divisi Bisnis / BOD / HR / Admin)
        ];

        foreach ($deniedUsernames as $username) {
            $user = User::where('username', $username)->firstOrFail();

            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertDontSee('Divisi Bisnis & HPP 1', false)
                ->assertDontSee('Daftar FORM HPP 1');

            $this->actingAs($user)->get(route('hpp.index'))->assertForbidden();
            $this->actingAs($user)->get(route('hpp.create'))->assertForbidden();
            $this->actingAs($user)->get(route('hpp.approvals.inbox'))->assertForbidden();
            $this->actingAs($user)->get(route('hpp.approvals.history'))->assertForbidden();
            $this->actingAs($user)->get(route('hpp.master.items.index'))->assertForbidden();
        }
    }

    public function test_project_scoped_sli_auto_numbering_and_round_up(): void
    {
        $projectA = HppProject::create([
            'code' => 'PRJA',
            'name' => 'Proyek Alpha',
            'created_by' => $this->bisnisUser->id,
        ]);
        $projectB = HppProject::create([
            'code' => 'PRJB',
            'name' => 'Proyek Beta',
            'created_by' => $this->bisnisUser->id,
        ]);

        $payloadA1 = $this->samplePayload($projectA->id, [
            'document_date' => '2026-06-15',
            'project_name' => 'Proyek Alpha',
            'additional_cost_percent' => 1.25,
            'logistics_items' => [
                ['item_name' => 'Angkutan Awal', 'supplier_name' => 'Vendor A', 'price' => 1000000, 'qty_factor' => 1],
                ['item_name' => 'Bongkar Muat', 'supplier_name' => 'Vendor B', 'price' => 25000, 'qty_factor' => 10],
                ['item_name' => 'Biaya Tambahan Gudang', 'supplier_name' => 'Vendor C', 'price' => 500000, 'qty_factor' => 1],
            ],
            'material_items' => [
                ['option_number' => 1, 'item_name' => 'Material Uji X', 'supplier_name' => 'Pabrik M', 'price' => 40000, 'unit' => 'sak', 'price_condition' => 'FOB Origin', 'so_destination' => 'Tujuan Kota A'],
            ],
            'shipping_conditions' => [
                [
                    'code_key' => 'cond_gudang',
                    'name' => 'Franco Gudang Kota',
                    'selected_logistics_options' => [1, 2, 3],
                    'extra_fee' => 250000,
                    'unit_divisor' => 500,
                    'unit_label' => 'sak',
                ],
                [
                    'code_key' => 'cond_pelabuhan',
                    'name' => 'CY Pelabuhan / FOT Pelabuhan',
                    'selected_logistics_options' => [1, 2],
                    'extra_fee' => 0,
                    'unit_divisor' => 500,
                    'unit_label' => 'sak',
                ],
            ],
        ]);

        $this->actingAs($this->bisnisUser)
            ->post(route('hpp.store'), ['payload_json' => json_encode($payloadA1)])
            ->assertRedirect();

        $doc1 = HppDocument::where('base_document_number', '001/SLI/PRJA/VI/2026')->firstOrFail();
        $rev1 = $doc1->currentRevision;

        // Logistics items: 1,000,000 + (25,000 * 10 = 250,000) + 500,000 = 1,750,000
        $this->assertEquals(1750000.0, (float) $rev1->logisticsItems->sum('hpp1_amount'));

        // cond_gudang: (1,750,000 + 250,000) / 500 = 4,000 per sak
        $altGudang = $rev1->shippingAlternatives->firstWhere('shipping_condition_name', 'Franco Gudang Kota');
        $this->assertNotNull($altGudang);
        $this->assertEquals(4000.0, (float) $altGudang->logistics_unit_price);
        $this->assertEquals(44000.0, (float) $altGudang->subtotal_hpp1);
        $this->assertEquals(550.0, (float) $altGudang->additional_cost_amount);
        $this->assertEquals(44550.0, (float) $altGudang->total_hpp1);

        // cond_pelabuhan: 1,250,000 / 500 = 2,500 per sak; ROUNDUP(40000*1.0125)=40500 + ROUNDUP(2500*1.0125)=2532 => 43032
        $altPelabuhan = $rev1->shippingAlternatives->firstWhere('shipping_condition_name', 'CY Pelabuhan / FOT Pelabuhan');
        $this->assertNotNull($altPelabuhan);
        $this->assertEquals(43032.0, (float) $altPelabuhan->raw_total_hpp1);
        $this->assertEquals(43032.0, (float) $altPelabuhan->total_hpp1);

        // Second doc on Project A -> 002/SLI/PRJA/VI/2026; First doc on Project B -> 001/SLI/PRJB/XII/2026
        $this->actingAs($this->bisnisUser)
            ->post(route('hpp.store'), ['payload_json' => json_encode($this->samplePayload($projectA->id, ['document_date' => '2026-06-15']))])
            ->assertRedirect();
        $this->actingAs($this->bisnisUser)
            ->post(route('hpp.store'), ['payload_json' => json_encode($this->samplePayload($projectB->id, ['document_date' => '2026-12-12']))])
            ->assertRedirect();

        $this->assertDatabaseHas('hpp_documents', ['base_document_number' => '002/SLI/PRJA/VI/2026', 'sequence_number' => 2]);
        $this->assertDatabaseHas('hpp_documents', ['base_document_number' => '001/SLI/PRJB/XII/2026', 'sequence_number' => 1]);
    }

    public function test_live_editor_submit_live_pdf_sequential_signing_and_amendment(): void
    {
        $project = HppProject::create([
            'code' => 'SIGN',
            'name' => 'Proyek Tanda Tangan',
            'created_by' => $this->bisnisUser->id,
        ]);

        $payload = $this->samplePayload($project->id, [
            'approval_mode' => 'sequential',
            'signers' => [
                [
                    'signer_group' => 'membuat',
                    'order_index' => 1,
                    'user_id' => $this->bisnisUser->id,
                    'name' => $this->bisnisUser->name,
                    'position' => 'SPV Darat',
                    'email' => $this->bisnisUser->email,
                ],
                [
                    'signer_group' => 'mengetahui',
                    'order_index' => 1,
                    'user_id' => $this->managerUser->id,
                    'name' => $this->managerUser->name,
                    'position' => 'Manajer Logistik',
                    'email' => $this->managerUser->email,
                ],
                [
                    'signer_group' => 'menyetujui',
                    'order_index' => 1,
                    'user_id' => $this->gmUser->id,
                    'name' => $this->gmUser->name,
                    'position' => 'GM Bisnis',
                    'email' => $this->gmUser->email,
                ],
            ],
        ]);

        // Live PDF Download endpoint produces valid %PDF- directly from Live Editor payload
        $livePdfResponse = $this->actingAs($this->bisnisUser)
            ->post(route('hpp.live-pdf'), [
                'payload_json' => json_encode($payload),
                'preview_document_number' => '001/SLI/SIGN/XII/2026',
            ]);
        $livePdfResponse->assertOk();
        $this->assertStringStartsWith('%PDF-', $livePdfResponse->getContent());

        // Direct submit from Live PDF Editor (after_save = 'submit') without separate Preview step
        $this->actingAs($this->bisnisUser)
            ->post(route('hpp.store'), [
                'payload_json' => json_encode($payload),
                'after_save' => 'submit',
            ])
            ->assertRedirect();

        $document = HppDocument::where('base_document_number', '001/SLI/SIGN/XII/2026')->firstOrFail();
        $this->assertEquals(HppDocument::STATUS_WAITING_SIGNATURE, $document->status);

        // Editing locked document directly must be rejected
        $this->actingAs($this->bisnisUser)
            ->put(route('hpp.update', $document->id), ['payload_json' => json_encode($payload)])
            ->assertRedirect(route('hpp.show', $document->id))
            ->assertSessionHas('error');

        // Sequential enforcement: GM cannot sign before Membuat and Mengetahui
        $dummySignature = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $this->actingAs($this->gmUser)
            ->post(route('hpp.approval.decide', $document->id), [
                'decision' => 'approved',
                'signature_data' => $dummySignature,
            ])
            ->assertSessionHas('error');

        // Step 1: Membuat signs
        $this->actingAs($this->bisnisUser)
            ->post(route('hpp.approval.decide', $document->id), [
                'decision' => 'approved',
                'signature_data' => $dummySignature,
            ])
            ->assertRedirect(route('hpp.approval.show', $document->id));

        $document->refresh();
        $this->assertEquals(HppDocument::STATUS_PARTIALLY_APPROVED, $document->status);

        // Step 2: Mengetahui signs
        $this->actingAs($this->managerUser)
            ->get(route('hpp.approval.show', $document->id))
            ->assertOk();

        $this->actingAs($this->managerUser)
            ->post(route('hpp.approval.decide', $document->id), [
                'decision' => 'approved',
                'signature_data' => $dummySignature,
            ])
            ->assertRedirect(route('hpp.approval.show', $document->id));

        // Step 3: GM Menyetujui signs -> document becomes Approved and immutable PDF archived
        $this->actingAs($this->gmUser)
            ->post(route('hpp.approval.decide', $document->id), [
                'decision' => 'approved',
                'signature_data' => $dummySignature,
            ])
            ->assertRedirect(route('hpp.approval.show', $document->id));

        $document->refresh();
        $rev0 = $document->currentRevision;
        $this->assertEquals(HppDocument::STATUS_APPROVED, $document->status);
        $this->assertNotNull($rev0->archived_pdf_path);
        $this->assertNotNull($rev0->archived_pdf_hash);
        Storage::disk('local')->assertExists($rev0->archived_pdf_path);

        // Create Amendment -> becomes 001/SLI/SIGN/XII/2026-1
        $this->actingAs($this->bisnisUser)
            ->post(route('hpp.amend', $document->id), ['revision_reason' => 'Penyesuaian harga vendor'])
            ->assertRedirect(route('hpp.edit', $document->id));

        $document->refresh();
        $rev0->refresh();
        $rev1 = $document->currentRevision;

        $this->assertEquals(1, $document->current_revision_number);
        $this->assertEquals('001/SLI/SIGN/XII/2026-1', $rev1->document_number);
        $this->assertEquals(HppDocument::STATUS_AMENDED, $rev0->status);
        $this->assertEquals(HppDocument::STATUS_DRAFT, $rev1->status);
        $this->assertTrue($rev1->signers->every(fn ($s): bool => $s->status === 'pending' && $s->signature_data === null));

        // Modify price on Rev 1 and verify Revision Diff reports exact delta
        $updatedPayload = $this->samplePayload($project->id, [
            'additional_cost_percent' => 2.0,
            'signers' => $payload['signers'],
        ]);
        $this->actingAs($this->bisnisUser)
            ->put(route('hpp.update', $document->id), ['payload_json' => json_encode($updatedPayload)])
            ->assertRedirect();

        $diff = app(HppCalculationService::class)->computeRevisionDiff($rev0, $rev1->fresh());
        $this->assertNotEmpty($diff['header_changes']);
        $this->assertNotEmpty($diff['alternative_changes']);
    }

    public function test_rejection_requires_reason_and_updates_status(): void
    {
        $project = HppProject::create([
            'code' => 'REJ',
            'name' => 'Proyek Uji Tolak',
            'created_by' => $this->bisnisUser->id,
        ]);

        $payload = $this->samplePayload($project->id, [
            'approval_mode' => 'parallel',
            'signers' => [
                [
                    'signer_group' => 'menyetujui',
                    'order_index' => 1,
                    'user_id' => $this->gmUser->id,
                    'name' => $this->gmUser->name,
                    'position' => 'GM Bisnis',
                    'email' => $this->gmUser->email,
                ],
            ],
        ]);

        $this->actingAs($this->bisnisUser)->post(route('hpp.store'), [
            'payload_json' => json_encode($payload),
            'after_save' => 'submit',
        ]);
        $doc = HppDocument::where('base_document_number', '001/SLI/REJ/XII/2026')->firstOrFail();

        // Reject without reason fails cleanly
        $this->actingAs($this->gmUser)
            ->post(route('hpp.approval.decide', $doc->id), [
                'decision' => 'rejected',
                'decision_notes' => '',
            ])
            ->assertSessionHas('error');

        // Reject with reason succeeds
        $this->actingAs($this->gmUser)
            ->post(route('hpp.approval.decide', $doc->id), [
                'decision' => 'rejected',
                'decision_notes' => 'Biaya logistik perlu negosiasi ulang.',
            ])
            ->assertRedirect(route('hpp.approval.show', $doc->id));

        $doc->refresh();
        $this->assertEquals(HppDocument::STATUS_REJECTED, $doc->status);
    }

    /**
     * Build a neutral synthetic HPP 1 payload with no confidential pricing data.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function samplePayload(?int $projectId = null, array $overrides = []): array
    {
        return array_merge([
            'hpp_project_id' => $projectId,
            'document_date' => '2026-12-12',
            'customer_name' => 'PT Customer Simulasi',
            'project_name' => 'Proyek Simulasi',
            'project_location' => 'Kota Tujuan',
            'loading_origin' => 'Pelabuhan Asal',
            'item_name' => 'Komoditas Uji',
            'quantity' => 500,
            'unit' => 'sak',
            'header_note' => 'Pengujian sistem',
            'additional_cost_percent' => 1.0,
            'additional_cost_label' => 'Biaya Tambahan',
            'tax_note' => 'EXCLUDE PPN 11%',
            'valid_from' => '2026-12-12',
            'valid_until' => '2026-12-31',
            'approval_mode' => 'sequential',
            'logistics_items' => [
                ['item_name' => 'Item Logistik Uji', 'supplier_name' => 'Vendor X', 'price' => 500000, 'qty_factor' => 1],
            ],
            'material_items' => [
                ['option_number' => 1, 'item_name' => 'Material Uji', 'supplier_name' => 'Pabrik Y', 'price' => 50000, 'unit' => 'sak', 'price_condition' => 'FOB', 'so_destination' => 'Tujuan Utama'],
            ],
            'shipping_conditions' => [
                [
                    'code_key' => 'cond_default',
                    'name' => 'FOT Gudang SLI',
                    'selected_logistics_options' => [1],
                    'extra_fee' => 0,
                    'unit_divisor' => 100,
                    'unit_label' => 'sak',
                ],
            ],
            'document_notes' => ['Catatan uji operasional'],
            'signers' => [
                [
                    'signer_group' => 'membuat',
                    'order_index' => 1,
                    'user_id' => $this->bisnisUser->id,
                    'name' => $this->bisnisUser->name,
                    'position' => 'SPV Bisnis',
                    'email' => $this->bisnisUser->email,
                ],
            ],
        ], $overrides);
    }

    public function test_ctn_unit_is_container_and_split_material_logistics_additional_costs_work(): void
    {
        $ctn = HppUnit::where('code', 'CTN')->firstOrFail();
        $this->assertEquals('Container (CTN)', $ctn->name);

        $calcService = app(HppCalculationService::class);
        $payload = $this->samplePayload(null, [
            'material_additional_cost_percent' => 2.0,
            'logistics_additional_cost_percent' => 1.0,
            'additional_cost_percent' => 0.0,
        ]);

        $calculated = $calcService->calculateFromPayload($payload);
        $alt = $calculated['alternatives'][0];
        $this->assertEquals(50000.0, (float) $alt['material_unit_price']);
        $this->assertEquals(5000.0, (float) $alt['logistics_unit_price']);
        $this->assertEquals(55000.0, (float) $alt['subtotal_hpp1']);
        $this->assertEquals(2.0, (float) $alt['material_additional_cost_percent']);
        $this->assertEquals(1000.0, (float) $alt['material_additional_cost_amount']);
        $this->assertEquals(1.0, (float) $alt['logistics_additional_cost_percent']);
        $this->assertEquals(50.0, (float) $alt['logistics_additional_cost_amount']);
        $this->assertEquals(1050.0, (float) $alt['additional_cost_amount']);
        $this->assertEquals(56050.0, (float) $alt['total_hpp1']);

        $project = HppProject::create([
            'code' => 'SPLT',
            'name' => 'Proyek Split Biaya Tambahan',
            'document_code' => 'RETAIL-SPLIT',
            'is_active' => true,
        ]);

        $this->actingAs($this->bisnisUser)->post(route('hpp.store'), $this->samplePayload($project->id, [
            'material_additional_cost_percent' => 2.0,
            'logistics_additional_cost_percent' => 1.0,
            'after_save' => 'draft',
        ]))->assertRedirect();

        $doc = HppDocument::where('hpp_project_id', $project->id)->firstOrFail();
        $rev = $doc->currentRevision;
        $this->assertNotNull($rev);
        $this->assertEquals(2.0, (float) $rev->material_additional_cost_percent);
        $this->assertEquals(1.0, (float) $rev->logistics_additional_cost_percent);

        $savedAlt = $rev->shippingAlternatives()->firstOrFail();
        $this->assertEquals(1000.0, (float) $savedAlt->material_additional_cost_amount);
        $this->assertEquals(50.0, (float) $savedAlt->logistics_additional_cost_amount);
        $this->assertEquals(56050.0, (float) $savedAlt->total_hpp1);

        // Create/Edit view has auto-thousand/comma formatting, unified additional cost & Round Up selector, and fullscreen/minimize toggle
        $this->actingAs($this->bisnisUser)
            ->get(route('hpp.edit', $doc->id))
            ->assertOk()
            ->assertSee('handleFormattedPriceInput')
            ->assertSee('Biaya Tambahan (%)')
            ->assertSee('Round Up:')
            ->assertSee('toggleFullscreen()')
            ->assertSee('Fullscreen')
            ->assertSee('Minimize');

        // Show view renders larger PDF preview and compact status/history below
        $this->actingAs($this->bisnisUser)
            ->get(route('hpp.show', $doc->id))
            ->assertOk()
            ->assertSee('max-w-[1120px]')
            ->assertSee('min-h-[1120px]')
            ->assertSee('max-h-56');

        // PDF preview endpoint returns binary PDF, and rendered HTML shows separate Semen & Logistik additional costs for legacy split revisions
        $pdfResp = $this->actingAs($this->bisnisUser)
            ->get(route('hpp.pdf.preview', $doc->id))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfResp->getContent());

        $pdfHtml = app(\App\Services\HppPdfService::class)->renderHtml($rev->fresh(), true);
        $this->assertStringContainsString('Biaya Tambahan Semen (2%) &amp; Logistik (1%)', $pdfHtml);
    }

    public function test_hpp1_component_tolerance_auto_so_sync_biaya_logistik_label_and_pdf_consistency(): void
    {
        $calc = app(\App\Services\HppCalculationService::class);
        $workflow = app(\App\Services\HppWorkflowService::class);

        // Test Case 1: Harga barang 50.000, Biaya logistik 20.000, Toleransi 1% -> 50.500 + 20.200 = 70.700
        $payload1 = $this->samplePayload(null, [
            'additional_cost_percent' => 1.0,
            'additional_cost_label' => 'Toleransi Susut',
            'logistics_items' => [
                ['item_name' => 'Angkutan Truk', 'supplier_name' => 'Vendor A', 'price' => 2000000, 'qty_factor' => 1],
                ['item_name' => 'Angkutan Kapal', 'supplier_name' => 'Vendor B', 'price' => 3000000, 'qty_factor' => 1],
            ],
            'material_items' => [
                ['option_number' => 1, 'item_name' => 'SEMEN TONASA PCC @50KG', 'supplier_name' => 'Tonasa', 'price' => 50000, 'unit' => 'sak', 'price_condition' => 'FOB', 'so_destination' => 'PROJECT PAPUA'],
                ['option_number' => 2, 'item_name' => 'SEMEN TONASA PCC @50KG', 'supplier_name' => 'Tonasa', 'price' => 40428, 'unit' => 'sak', 'price_condition' => 'Franco', 'so_destination' => 'REGULER MERAUKE'],
            ],
            'shipping_conditions' => [
                [
                    'code_key' => 'cond_kota',
                    'name' => 'Franco Gudang Kota (dari gudang SLI Merauke)',
                    'selected_logistics_options' => [1],
                    'extra_fee' => 0,
                    'unit_divisor' => 100,
                    'unit_label' => 'sak',
                ],
                [
                    'code_key' => 'cond_pelabuhan',
                    'name' => 'FOT Pelabuhan Merauke',
                    'selected_logistics_options' => [2],
                    'extra_fee' => 0,
                    'unit_divisor' => 100,
                    'unit_label' => 'sak',
                ],
            ],
            'alternatives' => [
                [
                    'material_option_number' => 1,
                    'condition_code_key' => 'cond_kota',
                    'is_selected_for_final' => true,
                    'is_manual_composition' => false,
                ],
                [
                    'material_option_number' => 2,
                    'condition_code_key' => 'cond_pelabuhan',
                    'is_selected_for_final' => true,
                    'is_manual_composition' => false,
                ],
            ],
        ]);

        $res1 = $calc->calculateFromPayload($payload1);
        $alt1 = $res1['alternatives'][0];
        $this->assertEquals(50000.0, (float) $alt1['material_unit_price']);
        $this->assertEquals(20000.0, (float) $alt1['logistics_unit_price']);
        $this->assertEquals(500.0, (float) $alt1['material_additional_cost_amount']);
        $this->assertEquals(200.0, (float) $alt1['logistics_additional_cost_amount']);
        $this->assertEquals(700.0, (float) $alt1['additional_cost_amount']);
        $this->assertEquals(70700, (int) $alt1['total_hpp1']);

        // Test Case 3 & 4: Auto SO destination follows material option, and switching shipping condition updates logistics price
        $this->assertEquals('PROJECT PAPUA', $alt1['so_destination']);
        $alt2 = $res1['alternatives'][1];
        $this->assertEquals('REGULER MERAUKE', $alt2['so_destination']);
        $this->assertEquals(40428.0, (float) $alt2['material_unit_price']);
        $this->assertEquals(30000.0, (float) $alt2['logistics_unit_price']);

        // Test Case 2: Changing tolerance percentage recalculates both components without double calculation
        $payload2 = $payload1;
        $payload2['additional_cost_percent'] = 2.0;
        $res2 = $calc->calculateFromPayload($payload2);
        $alt1Changed = $res2['alternatives'][0];
        $this->assertEquals(1000.0, (float) $alt1Changed['material_additional_cost_amount']);
        $this->assertEquals(400.0, (float) $alt1Changed['logistics_additional_cost_amount']);
        $this->assertEquals(1400.0, (float) $alt1Changed['additional_cost_amount']);
        $this->assertEquals(71400, (int) $alt1Changed['total_hpp1']);

        // Test Case 5: Persist document, open edit/show views, generate PDF, and verify consistent values & "Biaya Logistik" label
        $project = HppProject::create([
            'code' => 'TOL1',
            'name' => 'Proyek Uji Toleransi',
            'document_code' => 'TOL-UJI',
            'is_active' => true,
        ]);
        $storePayload = $payload1;
        $storePayload['hpp_project_id'] = $project->id;
        $storePayload['after_save'] = 'draft';
        $this->actingAs($this->bisnisUser)->post(route('hpp.store'), $storePayload)->assertRedirect();

        $doc = HppDocument::where('hpp_project_id', $project->id)->firstOrFail();
        $rev = $doc->currentRevision;
        $savedAlt = $rev->shippingAlternatives()->orderBy('sort_order')->firstOrFail();
        $this->assertEquals(500.0, (float) $savedAlt->material_additional_cost_amount);
        $this->assertEquals(200.0, (float) $savedAlt->logistics_additional_cost_amount);
        $this->assertEquals(70700, (int) $savedAlt->total_hpp1);

        $this->actingAs($this->bisnisUser)
            ->get(route('hpp.edit', $doc->id))
            ->assertOk()
            ->assertSee('altMaterialFinalPrice')
            ->assertSee('altLogisticsFinalPrice')
            ->assertSee('syncAllAlternativesFromMaterials')
            ->assertSee('Biaya Logistik');

        $this->actingAs($this->bisnisUser)
            ->get(route('hpp.show', $doc->id))
            ->assertOk()
            ->assertSee('Biaya Logistik')
            ->assertSee('70.700');

        $pdfResp = $this->actingAs($this->bisnisUser)
            ->get(route('hpp.pdf.preview', $doc->id))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfResp->getContent());

        $pdfHtml = app(\App\Services\HppPdfService::class)->renderHtml($rev->fresh(), true);
        $this->assertStringContainsString('Biaya Logistik', $pdfHtml);
        $this->assertStringContainsString('50.500', $pdfHtml);
        $this->assertStringContainsString('20.200', $pdfHtml);
        $this->assertStringContainsString('70.700', $pdfHtml);

        // Simulation 45.721 + 53.470 @ 1.25% => ROUNDUP(46292.5125)=46293 + ROUNDUP(54138.375)=54139 => 100.432
        $simPayload = $this->samplePayload(null, [
            'additional_cost_percent' => 1.25,
            'additional_cost_label' => 'Toleransi Susut',
            'roundup_digits' => 0,
            'logistics_items' => [
                ['item_name' => 'Angkutan Merauke', 'supplier_name' => 'Vendor M', 'price' => 53470, 'qty_factor' => 1],
            ],
            'material_items' => [
                ['option_number' => 1, 'item_name' => 'SEMEN TONASA PCC @50KG', 'supplier_name' => 'Tonasa', 'price' => 45721, 'unit' => 'sak', 'price_condition' => 'Franco', 'so_destination' => 'REGULER MERAUKE'],
            ],
            'shipping_conditions' => [
                [
                    'code_key' => 'franco_kota',
                    'name' => 'Franco Gudang Kota (dari gudang SLI Merauke)',
                    'selected_logistics_options' => [1],
                    'extra_fee' => 0,
                    'unit_divisor' => 1,
                    'unit_label' => 'sak',
                ],
            ],
            'alternatives' => [
                ['material_option_number' => 1, 'condition_code_key' => 'franco_kota', 'is_selected_for_final' => true],
            ],
        ]);
        $simRes = $calc->calculateFromPayload($simPayload);
        $this->assertEquals(100432, (int) $simRes['alternatives'][0]['total_hpp1']);
    }
}
