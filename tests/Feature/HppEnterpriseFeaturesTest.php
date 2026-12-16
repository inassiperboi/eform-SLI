<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Division;
use App\Models\HppDocument;
use App\Models\HppDocumentLock;
use App\Models\HppDocumentVersion;
use App\Models\HppItem;
use App\Models\HppProject;
use App\Models\HppUnit;
use App\Models\Position;
use App\Models\User;
use App\Services\HppPdfService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HppEnterpriseFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $bisnisOwner;
    private User $editorCollab;
    private User $viewerCollab;
    private User $outsiderUser;
    private HppProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');

        $bisnisDiv = Division::where('code', 'DIV-BUS')->firstOrFail();
        $hcDiv = Division::where('code', 'DIV-HC')->firstOrFail();
        $staffPos = Position::orderBy('level')->firstOrFail();

        $this->bisnisOwner = User::create([
            'employee_id' => 'BUS101',
            'name' => 'Inas Bisnis',
            'username' => 'inas.bisnis',
            'email' => 'inas.bisnis@sli.test',
            'password' => 'password123',
            'division_id' => $bisnisDiv->id,
            'position_id' => $staffPos->id,
            'is_active' => true,
        ]);
        $this->bisnisOwner->assignRole('Employee');

        $this->editorCollab = User::create([
            'employee_id' => 'BUS102',
            'name' => 'Budi Kolaborator',
            'username' => 'budi.editor',
            'email' => 'budi.editor@sli.test',
            'password' => 'password123',
            'division_id' => $hcDiv->id,
            'position_id' => $staffPos->id,
            'is_active' => true,
        ]);
        $this->editorCollab->assignRole('Employee');

        $this->viewerCollab = User::create([
            'employee_id' => 'BUS103',
            'name' => 'Sinta Viewer',
            'username' => 'sinta.viewer',
            'email' => 'sinta.viewer@sli.test',
            'password' => 'password123',
            'division_id' => $hcDiv->id,
            'position_id' => $staffPos->id,
            'is_active' => true,
        ]);
        $this->viewerCollab->assignRole('Employee');

        $this->outsiderUser = User::create([
            'employee_id' => 'HC199',
            'name' => 'Outsider Lain',
            'username' => 'outsider.hc',
            'email' => 'outsider@sli.test',
            'password' => 'password123',
            'division_id' => $hcDiv->id,
            'position_id' => $staffPos->id,
            'is_active' => true,
        ]);
        $this->outsiderUser->assignRole('Employee');

        $this->project = HppProject::create([
            'code' => 'ENT',
            'name' => 'Proyek Uji Enterprise',
            'default_location' => 'Merauke',
            'default_loading_origin' => 'Surabaya',
            'next_sequence' => 1,
            'is_active' => true,
        ]);
    }

    public function test_partial_draft_save_succeeds_and_failed_submit_returns_indonesian_errors_preserving_payload(): void
    {
        // Draft kosong sebagian (customer_name dan item_name masih kosong) tetap boleh disimpan
        $draftPayload = [
            'hpp_project_id' => $this->project->id,
            'document_date' => '2026-12-15',
            'customer_name' => '',
            'project_name' => 'Proyek Draft Parsial',
            'item_name' => '',
            'logistics_items' => [
                [
                    'item_name' => 'Freight Kontainer',
                    'supplier_name' => 'SPIL',
                    'offer_month' => 'Desember 2026',
                    'price' => 12000000,
                    'price_unit' => 'CTN',
                    'qty_factor' => 1,
                    'conversion_quantity' => 1,
                    'hpp1_unit' => 'CTN',
                ],
            ],
        ];

        $draftRes = $this->actingAs($this->bisnisOwner)->post(route('hpp.store'), [
            'after_save' => 'draft',
            'payload_json' => json_encode($draftPayload),
        ]);

        $doc = HppDocument::firstOrFail();
        $draftRes->assertRedirect(route('hpp.edit', $doc->id));
        $this->assertEquals('Draft', $doc->status);

        // Submit dengan field wajib kosong harus gagal pakai pesan Bahasa Indonesia & payload lama tidak hilang di session
        $badSubmitPayload = [
            'hpp_project_id' => $this->project->id,
            'document_date' => '',
            'customer_name' => '',
            'project_name' => 'Proyek Tetap Ada',
            'item_name' => '',
            'logistics_items' => [
                ['item_name' => 'Angkutan Darat', 'price' => 500000, 'offer_month' => 'Januari 2027'],
            ],
        ];

        $failRes = $this->actingAs($this->bisnisOwner)
            ->from(route('hpp.create'))
            ->post(route('hpp.store'), [
                'after_save' => 'submit',
                'payload_json' => json_encode($badSubmitPayload),
            ]);

        $failRes->assertRedirect(route('hpp.create'));
        $failRes->assertSessionHasErrors(['document_date', 'customer_name', 'item_name']);
        $errors = session('errors')->all();
        $this->assertStringContainsString('wajib diisi', implode(' ', $errors));
        $this->assertNotEmpty(session()->getOldInput('payload_json'));
        $this->assertStringContainsString('Angkutan Darat', (string) session()->getOldInput('payload_json'));
    }

    public function test_master_item_and_unit_crud_and_snapshot_isolation_when_master_is_updated(): void
    {
        $unitRes = $this->actingAs($this->bisnisOwner)->postJson(route('hpp.master.units.store'), [
            'code' => 'ZAK50',
            'name' => 'Sak Semen 50 Kg',
        ]);
        $unitRes->assertCreated();
        $unitId = $unitRes->json('unit.id');

        $itemRes = $this->actingAs($this->bisnisOwner)->postJson(route('hpp.master.items.store'), [
            'code' => 'SMN-50',
            'name' => 'Semen Gresik OPC 50Kg',
            'category' => 'Material Bangunan',
            'default_unit_id' => $unitId,
            'standard_unit' => 'ZAK50',
        ]);
        $itemRes->assertCreated();
        $itemId = $itemRes->json('item.id');

        // Buat dokumen menggunakan Master Item tersebut
        $this->actingAs($this->bisnisOwner)->post(route('hpp.store'), [
            'after_save' => 'draft',
            'payload_json' => json_encode([
                'hpp_project_id' => $this->project->id,
                'document_date' => '2026-12-15',
                'customer_name' => 'PT Customer Lama',
                'project_name' => 'Proyek Snapshot',
                'hpp_item_id' => $itemId,
                'item_name' => 'Semen Gresik OPC 50Kg',
                'hpp_unit_id' => $unitId,
                'unit' => 'ZAK50',
            ]),
        ])->assertRedirect();

        $doc = HppDocument::with('currentRevision')->firstOrFail();
        $this->assertEquals('Semen Gresik OPC 50Kg', $doc->currentRevision->item_name);

        // Update Master Item & Nonaktifkan
        $this->actingAs($this->bisnisOwner)->put(route('hpp.master.items.update', $itemId), [
            'code' => 'SMN-50',
            'name' => 'Semen Gresik Renamed Baru',
            'category' => 'Material Bangunan',
            'default_unit_id' => $unitId,
        ])->assertRedirect();

        $this->actingAs($this->bisnisOwner)->post(route('hpp.master.items.toggle', $itemId))->assertRedirect();

        $doc->refresh();
        $this->assertEquals('Semen Gresik OPC 50Kg', $doc->currentRevision->item_name);
        $this->assertFalse(HppItem::findOrFail($itemId)->is_active);
        $this->assertTrue(HppUnit::where('code', 'ZAK50')->exists());
    }

    public function test_vendor_vs_hpp1_unit_conversion_offer_month_and_pdf_generation(): void
    {
        $payload = [
            'hpp_project_id' => $this->project->id,
            'document_date' => '2026-12-15',
            'customer_name' => 'PT Konversi Uji',
            'project_name' => 'Proyek Konversi Satuan',
            'item_name' => 'Semen PCC',
            'quantity' => 480,
            'unit' => 'SAK',
            'additional_cost_percent' => 1.5,
            'logistics_items' => [
                [
                    'item_name' => 'Freight Laut',
                    'supplier_name' => 'SPIL',
                    'offer_month' => '', // opsional boleh kosong
                    'price' => 24000000,
                    'price_unit' => 'CTN',
                    'qty_factor' => 1,
                    'conversion_quantity' => 480, // Rp 24.000.000 / 480 sak = Rp 50.000 / SAK
                    'hpp1_unit' => 'SAK',
                ],
                [
                    'item_name' => 'Trucking Gudang',
                    'supplier_name' => 'Lokal',
                    'offer_month' => 'Desember 2026',
                    'price' => 10000,
                    'price_unit' => 'SAK',
                    'qty_factor' => 1,
                    'conversion_quantity' => 1, // Rp 10.000 / SAK
                    'hpp1_unit' => 'SAK',
                ],
            ],
            'material_items' => [
                [
                    'option_number' => 1,
                    'item_name' => 'Semen PCC Curah/Ton',
                    'supplier_name' => 'Pabrik Semen',
                    'price' => 1000000, // Rp 1.000.000 per TON
                    'unit' => 'TON',
                    'hpp1_unit' => 'SAK',
                    'conversion_factor' => 1,
                    'conversion_quantity' => 20, // 1 TON = 20 sak => Rp 50.000 / SAK
                    'price_condition' => 'FOB Pabrik',
                    'so_destination' => 'Merauke',
                ],
            ],
            'shipping_conditions' => [
                [
                    'code_key' => 'cond_franco',
                    'name' => 'Franco Gudang Kota',
                    'selected_logistics_options' => [1, 2],
                    'extra_fee' => 0,
                    'unit_divisor' => 1,
                    'unit_label' => 'SAK',
                ],
            ],
        ];

        $this->actingAs($this->bisnisOwner)->post(route('hpp.store'), [
            'after_save' => 'draft',
            'payload_json' => json_encode($payload),
        ])->assertRedirect();

        $doc = HppDocument::with([
            'currentRevision.logisticsItems',
            'currentRevision.materialItems',
            'currentRevision.shippingAlternatives',
        ])->firstOrFail();

        $rev = $doc->currentRevision;
        $this->assertEquals(50000.0, (float) $rev->logisticsItems[0]->hpp1_amount);
        $this->assertSame('', (string) $rev->logisticsItems[0]->offer_month);
        $this->assertSame('Desember 2026', (string) $rev->logisticsItems[1]->offer_month);
        $this->assertEquals(50000.0, (float) $rev->materialItems[0]->hpp1_price);

        // Material 50.000 + Logistik (50.000 + 10.000) = 110.000; + 1.5% (1.650) = 111.650
        $alt = $rev->shippingAlternatives->firstOrFail();
        $this->assertEquals(110000.0, (float) $alt->subtotal_hpp1);
        $this->assertEquals(111650, (int) $alt->total_hpp1);

        $pdfBytes = app(HppPdfService::class)->renderPdfBytes($rev, false);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
    }

    public function test_db_autosave_deduplicates_and_enforces_optimistic_locking_and_collaboration_permissions(): void
    {
        // Autosave create
        $auto1 = $this->actingAs($this->bisnisOwner)->postJson(route('hpp.autosave'), [
            'document_id' => null,
            'payload_json' => json_encode([
                'hpp_project_id' => $this->project->id,
                'document_date' => '2026-12-15',
                'customer_name' => 'PT Autosave',
                'project_name' => 'Proyek Autosave',
                'item_name' => 'Material Uji',
            ]),
        ]);

        $auto1->assertOk();
        $docId = $auto1->json('document_id');
        $lockV1 = $auto1->json('version_lock');
        $this->assertEquals(1, $auto1->json('current_version_number'));

        // Autosave dengan payload IDENTIK tidak boleh menciptakan V2 palsu
        $autoIdentical = $this->actingAs($this->bisnisOwner)->postJson(route('hpp.autosave'), [
            'document_id' => $docId,
            'payload_json' => json_encode([
                'expected_version_lock' => $lockV1,
                'hpp_project_id' => $this->project->id,
                'document_date' => '2026-12-15',
                'customer_name' => 'PT Autosave',
                'project_name' => 'Proyek Autosave',
                'item_name' => 'Material Uji',
            ]),
        ]);
        $autoIdentical->assertOk();
        $this->assertEquals(1, HppDocumentVersion::where('hpp_document_id', $docId)->count());

        // Tambahkan kolaborator: editorCollab (editor) & viewerCollab (viewer)
        $this->actingAs($this->bisnisOwner)->post(route('hpp.contributors.store', $docId), [
            'user_id' => $this->editorCollab->id,
            'role' => 'editor',
        ])->assertRedirect();

        $this->actingAs($this->bisnisOwner)->post(route('hpp.contributors.store', $docId), [
            'user_id' => $this->viewerCollab->id,
            'role' => 'viewer',
        ])->assertRedirect();

        // Outsider tanpa akses ditolak 403
        $this->actingAs($this->outsiderUser)->get(route('hpp.show', $docId))->assertForbidden();

        // Viewer boleh buka halaman show, tapi ditolak (403) pada edit & update
        $this->actingAs($this->viewerCollab)->get(route('hpp.show', $docId))->assertOk();
        $this->actingAs($this->viewerCollab)->get(route('hpp.edit', $docId))->assertForbidden();
        $this->actingAs($this->viewerCollab)->postJson(route('hpp.autosave'), [
            'document_id' => $docId,
            'payload_json' => json_encode(['project_name' => 'Coba Ubah Viewer']),
        ])->assertForbidden();

        // Saat Inas masih memegang Single Editor Lock, Editor lain harus menunggu (423) dan tidak bisa masuk edit
        $this->actingAs($this->editorCollab)->get(route('hpp.edit', $docId))
            ->assertRedirect(route('hpp.show', $docId))
            ->assertSessionHas('error');
        $this->actingAs($this->editorCollab)->postJson(route('hpp.autosave'), [
            'document_id' => $docId,
            'payload_json' => json_encode(['project_name' => 'Coba Menyelak Lock']),
        ])->assertStatus(423)->assertJson(['locked' => true]);

        // Inas melepaskan kunci edit (Selesai Edit) agar Budi dapat melanjutkan bergantian
        $this->actingAs($this->bisnisOwner)->post(route('hpp.lock.release', $docId))->assertRedirect();

        // Editor mengubah dokumen => menghasilkan V2 dan menaikkan version_lock
        $autoEditor = $this->actingAs($this->editorCollab)->postJson(route('hpp.autosave'), [
            'document_id' => $docId,
            'payload_json' => json_encode([
                'expected_version_lock' => $lockV1,
                'hpp_project_id' => $this->project->id,
                'document_date' => '2026-12-15',
                'customer_name' => 'PT Autosave Updated',
                'project_name' => 'Proyek Autosave',
                'item_name' => 'Material Uji',
            ]),
        ]);
        $autoEditor->assertOk();
        $this->assertEquals(2, $autoEditor->json('current_version_number'));

        // Budi melepaskan kunci, namun Inas mencoba autosave pakai version_lock usang ($lockV1) => 409 Conflict!
        $this->actingAs($this->editorCollab)->post(route('hpp.lock.release', $docId))->assertRedirect();
        $conflictRes = $this->actingAs($this->bisnisOwner)->postJson(route('hpp.autosave'), [
            'document_id' => $docId,
            'payload_json' => json_encode([
                'expected_version_lock' => $lockV1,
                'hpp_project_id' => $this->project->id,
                'document_date' => '2026-12-15',
                'customer_name' => 'Timpa Paksa',
                'project_name' => 'Proyek Autosave',
                'item_name' => 'Material Uji',
            ]),
        ]);
        $conflictRes->assertStatus(409);
        $conflictRes->assertJson(['conflict' => true]);

        // Cek Google Docs Version History, Comparison, Read-Only View, dan Restore Version (V3 tanpa menghapus V2)
        $versions = HppDocumentVersion::where('hpp_document_id', $docId)->orderBy('version_number')->get();
        $this->assertCount(2, $versions);
        $v1 = $versions[0];
        $v2 = $versions[1];

        $this->actingAs($this->bisnisOwner)
            ->get(route('hpp.versions.index', [$docId, 'compare_from' => $v1->id, 'compare_to' => $v2->id]))
            ->assertOk()
            ->assertSee('V1')
            ->assertSee('V2')
            ->assertSee('PT Autosave Updated');

        $this->actingAs($this->bisnisOwner)
            ->get(route('hpp.versions.show', [$docId, $v1->id]))
            ->assertOk()
            ->assertSee('V1 (Read-Only)');

        $this->actingAs($this->bisnisOwner)
            ->post(route('hpp.versions.restore', [$docId, $v1->id]))
            ->assertRedirect();

        $docFresh = HppDocument::with('currentRevision')->findOrFail($docId);
        $this->assertEquals(3, $docFresh->current_version_number);
        $this->assertSame('PT Autosave', $docFresh->currentRevision->customer_name);
        $this->assertCount(3, HppDocumentVersion::where('hpp_document_id', $docId)->get());
    }

    public function test_single_editor_lock_expiry_admin_force_unlock_daftar_actions_and_cancellation(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();

        // Buat dokumen draft & beri akses editor kepada Budi
        $this->actingAs($this->bisnisOwner)->post(route('hpp.store'), [
            'after_save' => 'draft',
            'payload_json' => json_encode([
                'hpp_project_id' => $this->project->id,
                'document_date' => '2026-12-15',
                'customer_name' => 'PT Uji Kunci',
                'project_name' => 'Proyek Kunci',
                'item_name' => 'Semen Retail',
                'material_items' => [
                    ['option_number' => 1, 'item_name' => 'Semen Retail', 'price' => 60000, 'unit' => 'sak', 'note' => 'Catatan material'],
                ],
            ]),
        ])->assertRedirect();

        $doc = HppDocument::firstOrFail();
        $this->actingAs($this->bisnisOwner)->post(route('hpp.contributors.store', $doc->id), [
            'user_id' => $this->editorCollab->id,
            'role' => 'editor',
        ])->assertRedirect();

        // 1. Read-only Buka Dokumen TIDAK mengambil lock & tampilkan Layout Dokumen (PDF) + tombol Download PDF (Draft)
        $this->actingAs($this->editorCollab)->get(route('hpp.show', $doc->id))
            ->assertOk()
            ->assertSee('Riwayat Edit')
            ->assertSee('Layout Dokumen (PDF)')
            ->assertSee('srcdoc=', false)
            ->assertSee('Catatan material')
            ->assertSee('Download PDF (Draft)');
        $this->assertNull($doc->fresh()->getValidActiveLock());

        // 2. Daftar HPP 1 pada Draft mengarahkan Buka Dokumen ke Edit PDF & menyediakan Download PDF (Draft)
        $indexRes = $this->actingAs($this->bisnisOwner)->get(route('hpp.index'))->assertOk();
        $indexRes->assertSee('Buka Dokumen')
            ->assertSee(route('hpp.edit', $doc->id), false)
            ->assertDontSee('>Detail<', false)
            ->assertSee('Download PDF (Draft)')
            ->assertDontSee('>V1<', false);

        // Draft PDF dapat diunduh langsung dengan watermark DRAFT
        $draftPdfRes = $this->actingAs($this->bisnisOwner)->get(route('hpp.pdf.download', $doc->id));
        $draftPdfRes->assertOk();
        $this->assertStringStartsWith('%PDF-', $draftPdfRes->getContent());

        // 3. Inas masuk edit -> Kolaborasi & Kontributor (hanya Bisnis & BOD, + opsi Semua Bisnis & BOD) tampil di Edit Dokumen
        //    Tanpa dropdown Atas Nama dan tanpa tautan Keluar tanpa menyimpan
        $editRes = $this->actingAs($this->bisnisOwner)->get(route('hpp.edit', $doc->id))
            ->assertOk()
            ->assertSee('Kolaborasi &amp; Kontributor Dokumen (Shared Access)', false)
            ->assertSee('all_bisnis_bod', false)
            ->assertDontSee('Atas Nama')
            ->assertDontSee('Keluar tanpa menyimpan');

        preg_match('/<select name="user_id".*?<\/select>/s', $editRes->getContent(), $collabSelectMatches);
        $this->assertNotEmpty($collabSelectMatches[0] ?? '');
        $this->assertStringNotContainsString($this->outsiderUser->name, $collabSelectMatches[0]);

        // Daftar HPP 1 menampilkan status "Sedang Diedit • Inas Bisnis" & Budi (user lain) tidak bisa langsung masuk edit
        $this->actingAs($this->editorCollab)->get(route('hpp.index'))
            ->assertOk()
            ->assertSee('Sedang Diedit')
            ->assertSee($this->bisnisOwner->name)
            ->assertSee(route('hpp.show', $doc->id), false)
            ->assertDontSee(route('hpp.edit', $doc->id), false);

        // Bagikan ke Semua Divisi Bisnis & BOD (hanya menambahkan user Divisi Bisnis & BOD, tidak menambahkan HC)
        $this->actingAs($this->bisnisOwner)->post(route('hpp.contributors.store', $doc->id), [
            'user_id' => 'all_bisnis_bod',
            'role' => 'viewer',
        ])->assertRedirect();

        $this->assertDatabaseMissing('hpp_document_contributors', [
            'hpp_document_id' => $doc->id,
            'user_id' => $this->outsiderUser->id,
        ]);

        $this->actingAs($this->editorCollab)->get(route('hpp.edit', $doc->id))
            ->assertRedirect(route('hpp.show', $doc->id))
            ->assertSessionHas('error');

        // 4. Simulasikan timeout koneksi (expires_at lampau) -> Budi dapat mengambil alih edit!
        HppDocumentLock::where('hpp_document_id', $doc->id)->update(['expires_at' => now()->subMinutes(1)]);
        $this->actingAs($this->editorCollab)->get(route('hpp.edit', $doc->id))->assertOk();
        $this->assertEquals($this->editorCollab->id, $doc->fresh()->getValidActiveLock()->locked_by_user_id);

        // 5. Admin melakukan Emergency Force Unlock -> lock lepas dan tercatat di AuditLog
        $this->actingAs($admin)->post(route('hpp.lock.force-unlock', $doc->id), [
            'reason' => 'Editor darurat offline',
        ])->assertRedirect(route('hpp.show', $doc->id));

        $this->assertNull($doc->fresh()->getValidActiveLock());
        $this->assertTrue(AuditLog::where('action', 'HPP1_FORCE_UNLOCK')->where('auditable_id', $doc->id)->exists());

        // 6. Pembatalan dokumen (Dibatalkan) mengunci edit & melarang Download PDF selamanya
        $this->actingAs($this->bisnisOwner)->post(route('hpp.cancel', $doc->id), [
            'cancel_reason' => 'Proyek ditunda oleh customer.',
        ])->assertRedirect(route('hpp.show', $doc->id));

        $doc->refresh();
        $this->assertEquals(HppDocument::STATUS_CANCELLED, $doc->status);
        $this->assertEquals('Dibatalkan', $doc->displayStatusLabel());
        $this->assertEquals($this->bisnisOwner->id, $doc->cancelled_by_user_id);
        $this->assertSame('Proyek ditunda oleh customer.', $doc->cancel_reason);
        $this->actingAs($this->bisnisOwner)->get(route('hpp.edit', $doc->id))->assertRedirect(route('hpp.show', $doc->id));
        $this->actingAs($this->bisnisOwner)->get(route('hpp.pdf.download', $doc->id))->assertForbidden();

        // 7. Dokumen Dibatalkan mengarahkan Buka Dokumen ke read-only (hpp.show); akses hapus mengikuti izin Master Pegawai
        $this->actingAs($this->bisnisOwner)
            ->get(route('hpp.index'))
            ->assertOk()
            ->assertSee('Dibatalkan')
            ->assertSee(route('hpp.show', $doc->id), false)
            ->assertDontSee(route('hpp.edit', $doc->id), false)
            ->assertDontSee('>Hapus<', false);

        // Tanpa akses hapus dokumen, hapus ditolak 403
        $this->actingAs($this->bisnisOwner)
            ->delete(route('hpp.destroy', $doc->id))
            ->assertForbidden();

        // Beri akses hapus dokumen di Master Pegawai -> pemilik (Membuat) sekarang dapat menghapus
        $this->bisnisOwner->forceFill(['has_document_delete_access' => true])->save();
        $this->actingAs($this->bisnisOwner)
            ->get(route('hpp.index'))
            ->assertOk()
            ->assertSee('Hapus');

        $this->actingAs($this->bisnisOwner)
            ->delete(route('hpp.destroy', $doc->id))
            ->assertRedirect(route('hpp.index'));

        $this->assertDatabaseMissing('hpp_documents', ['id' => $doc->id]);
    }
}
