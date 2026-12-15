<?php

namespace Tests\Feature;

use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\PdfService;
use App\Services\SubmissionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewFormsFprdFbapFprTest extends TestCase
{
    use RefreshDatabase;

    protected User $employee;
    protected User $rahendra;
    protected User $gmBisnis;
    protected User $financeManager;
    protected User $hcm;
    protected User $bodEndang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->employee = User::where('username', 'rina.ds')->firstOrFail();
        $this->rahendra = User::where('username', 'rahendra.w')->firstOrFail();
        $this->gmBisnis = User::where('username', 'odysseus')->firstOrFail();
        $this->financeManager = User::where('username', 'nicole.cv')->firstOrFail();
        $this->hcm = User::where('username', 'imelda.i')->firstOrFail();
        $this->bodEndang = User::where('username', 'lieyin')->firstOrFail();
    }

    public function test_three_new_forms_are_seeded_with_templates_and_workflows(): void
    {
        $fprd = FormType::where('code', 'FPRD')->first();
        $fbap = FormType::where('code', 'FBAP')->first();
        $fpr = FormType::where('code', 'FPR')->first();

        $this->assertNotNull($fprd);
        $this->assertEquals('FORM-FAT-001/REV1', $fprd->form_identifier);
        $this->assertTrue($fprd->fields()->count() >= 15);
        $this->assertNotNull($fprd->workflow);
        $this->assertNotNull($fprd->pdfTemplate);

        $this->assertNotNull($fbap);
        $this->assertEquals('FORM-HC-026-REV02', $fbap->form_identifier);
        $this->assertTrue($fbap->fields()->count() >= 6);
        $this->assertNotNull($fbap->workflow);
        $this->assertNotNull($fbap->pdfTemplate);

        $this->assertNotNull($fpr);
        $this->assertEquals('FORM-RESIGN-HC-001', $fpr->form_identifier);
        $this->assertTrue($fpr->fields()->count() >= 4);
        $this->assertNotNull($fpr->workflow);
        $this->assertNotNull($fpr->pdfTemplate);
    }

    public function test_fprd_project_without_excess_skips_bod_and_renders_pdf(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();

        $this->actingAs($this->employee)->get(route('forms.apply', $fprd->id))
            ->assertOk()
            ->assertSee('FORM-FAT-001/REV1')
            ->assertSee('Form Pengajuan dan Realisasi Dana');

        $submissionService = app(SubmissionService::class);
        $submission = $submissionService->submit($this->employee, $fprd, [
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-2026-0984',
            'project_nama' => 'Proyek Wika Serpan',
            'project_nilai' => '150000000',
            'project_nama_perusahaan' => 'PT Wika',
            'project_jabatan' => 'Site Manager',
            'project_keperluan' => 'Koordinasi lapangan',
            'project_lokasi' => 'Surabaya',
            'project_nominal' => '1000000',
            'pengajuan_tanggal' => '06/12/2026',
            'pengajuan_nominal' => '1000000',
            'pengajuan_rincian' => 'Jamuan makan proyek',
            'dibayarkan_kepada' => 'Rina Dewi',
            'transfer_bank' => 'BCA',
            'transfer_atas_nama' => 'Rina Dewi Setyowati',
            'transfer_no_rekening' => '1234567890',
        ], null, 'Pengajuan Dana Proyek Wika');

        $approverIds = $submission->approvals()->orderBy('step_order')->pluck('user_id')->all();
        $this->assertEquals([
            $this->hcm->id,
            $this->gmBisnis->id,
            $this->financeManager->id,
        ], $approverIds);

        $approvalService = app(ApprovalService::class);
        foreach ($submission->approvals()->orderBy('step_order')->get() as $step) {
            $approver = User::findOrFail($step->user_id);
            $approvalService->approve($submission->fresh(), $approver, 'Disetujui.');
        }

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);

        $html = app(PdfService::class)->renderHtml($submission);
        $this->assertStringContainsString('FORM PENGAJUAN DAN REALISASI DANA', $html);
        $this->assertStringContainsString('SO-2026-0984', $html);
        $this->assertStringContainsString('Rp 1.000.000,00', $html);
        $this->assertStringContainsString('FORM-FAT-001/REV1', $html);

        $pdfBytes = Pdf::loadHTML($html)->output();
        $this->assertNotEmpty($pdfBytes);
    }

    public function test_fprd_non_gm_never_routes_to_bod_even_on_non_project_or_excess_realisasi(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();
        $submissionService = app(SubmissionService::class);

        // Pengaju bukan GM (staf biasa) meski Non-Project & realisasi > pengajuan tanpa memilih 'ya' -> HR -> GM -> FAT (tanpa BOD)
        $submission = $submissionService->submit($this->employee, $fprd, [
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'NON_PROJECT',
            'tahap_dana' => ['PENGAJUAN', 'REALISASI'],
            'non_project_nama_perusahaan' => 'Bapak Yudi Harsono',
            'non_project_jabatan' => 'KAM AP 5 PT SIG',
            'non_project_keperluan' => 'Bingkisan untuk tim SIG Makassar',
            'non_project_lokasi' => 'Sidoarjo',
            'non_project_nominal' => '901600',
            'pengajuan_tanggal' => '06/12/2026',
            'pengajuan_nominal' => '901600',
            'pengajuan_rincian' => 'Bingkisan untuk tim SIG Makassar',
            'realisasi_tanggal' => '06/12/2026',
            'realisasi_nominal' => '901600',
            'realisasi_rincian' => 'Bingkisan untuk tim SIG Makassar',
            'dibayarkan_kepada' => 'Yudi Harsono',
            'transfer_bank' => 'BCA',
            'transfer_atas_nama' => 'Yudi Harsono',
            'transfer_no_rekening' => '1500631267',
        ], null, 'Bingkisan Tim SIG Makassar');

        $approverIds = $submission->approvals()->orderBy('step_order')->pluck('user_id')->all();
        $this->assertEquals([
            $this->hcm->id,
            $this->gmBisnis->id,
            $this->financeManager->id,
        ], $approverIds);

        // Also verify PROJECT with realisasi > pengajuan for non-GM does NOT route to BOD
        $excessProj = $submissionService->submit($this->employee, $fprd, [
            'departemen' => 'MKT',
            'jenis_pengeluaran' => 'LAIN_LAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN', 'REALISASI'],
            'project_nomor_so' => 'SO-2026-100',
            'pengajuan_nominal' => '500000',
            'realisasi_nominal' => '750000',
            'dibayarkan_kepada' => 'Vendor A',
            'transfer_bank' => 'Mandiri',
            'transfer_atas_nama' => 'Vendor A',
            'transfer_no_rekening' => '99887766',
        ], null, 'Realisasi Melebihi Pengajuan');

        $excessIds = $excessProj->approvals()->orderBy('step_order')->pluck('user_id')->all();
        $this->assertEquals([
            $this->hcm->id,
            $this->gmBisnis->id,
            $this->financeManager->id,
        ], $excessIds);
    }

    public function test_fbap_routes_atasan_then_bod_and_renders_indonesian_narrative_and_bod_slots(): void
    {
        $fbap = FormType::where('code', 'FBAP')->firstOrFail();

        $this->actingAs($this->rahendra)->get(route('forms.apply', $fbap->id))
            ->assertOk()
            ->assertSee('Form Berita Acara Penyimpangan');

        $submissionService = app(SubmissionService::class);
        $submission = $submissionService->submit($this->rahendra, $fbap, [
            'tanggal_berita_acara' => '07/12/2026',
            'penyimpangan_berupa' => 'Membuat surat jalan pengganti (SJ) untuk mendukung dokumen tagihan proyek Wika Serpan',
            'penyimpangan_karena' => 'SO: 0984 Qty 1.200 ton est pengiriman habis dalam 1 bulan',
            'seharusnya_sop' => 'SO yang sudah terbit dikirim sesuai planning dan DN diinput sesuai SJ real kiriman',
            'solusi' => 'DN diinput sesuai dengan SJ real kiriman; SJ pengganti dibuat untuk administrasi (SJ)',
            'cc_departemen' => 'FAT / Marketing',
            'cc_pic' => 'P. Yosi, P. Firman, B. Nicole, B. Sherly, B. Hetty',
        ], null, 'Berita Acara Penyimpangan Wika Serpan');

        // Must route ONLY Mengetahui Atasan (GM Bisnis) -> Menyetujui BOD (Endang), WITHOUT adding HCM
        $approvals = $submission->approvals()->orderBy('step_order')->get();
        $this->assertCount(2, $approvals);
        $this->assertEquals($this->gmBisnis->id, $approvals[0]->user_id);
        $this->assertEquals($this->bodEndang->id, $approvals[1]->user_id);

        $approvalService = app(ApprovalService::class);
        $approvalService->approve($submission->fresh(), $this->gmBisnis, 'Mengetahui.');
        $approvalService->approve($submission->fresh(), $this->bodEndang, 'Disetujui BOD.');

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);

        $html = app(PdfService::class)->renderHtml($submission);
        $this->assertStringContainsString('BERITA ACARA PENYIMPANGAN', $html);
        $this->assertStringContainsString('FORM-HC-026-REV02', $html);
        $this->assertStringContainsString('Senin', $html);
        $this->assertStringContainsString('Desember', $html);
        $this->assertStringContainsString('Antoni David', $html);
        $this->assertStringContainsString('Wiwien Indarto', $html);
        $this->assertStringContainsString('Endang Hartanti', $html);
        $this->assertStringContainsString('[VERIFIKASI VALID]', $html);

        $pdfBytes = Pdf::loadHTML($html)->output();
        $this->assertNotEmpty($pdfBytes);
    }

    public function test_fpr_resignation_uses_hormat_saya_atasan_then_hr_and_honors_optional_level2(): void
    {
        $fpr = FormType::where('code', 'FPR')->firstOrFail();

        $this->actingAs($this->employee)->get(route('forms.apply', $fpr->id))
            ->assertOk()
            ->assertSee('Form Pengunduran Diri');

        $submissionService = app(SubmissionService::class);
        $submission = $submissionService->submit($this->employee, $fpr, [
            'tanggal_efektif_resign' => '31/12/2026',
            'masa_kerja' => '2 Tahun 6 Bulan',
            'alasan_pengunduran_diri' => 'Melanjutkan pendidikan dan keperluan keluarga.',
            'catatan_serah_terima' => 'Serah terima tugas dan aset kepada rekan divisi.',
        ], null, 'Pengunduran Diri Rina');

        $approverIds = $submission->approvals()->orderBy('step_order')->pluck('user_id')->all();
        $this->assertEquals([
            $this->gmBisnis->id,
            $this->hcm->id,
        ], $approverIds);

        $approvalService = app(ApprovalService::class);
        $approvalService->approve($submission->fresh(), $this->gmBisnis, 'Mengetahui atasan.');
        $approvalService->approve($submission->fresh(), $this->hcm, 'Disetujui HR.');

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);

        $html = app(PdfService::class)->renderHtml($submission);
        $this->assertStringContainsString('FORMULIR PENGUNDURAN DIRI KARYAWAN', $html);
        $this->assertStringContainsString('Hormat saya,', $html);
        $this->assertStringContainsString('RINA DEWI SETYOWATI', $html);
        $this->assertStringContainsString('Mengetahui, Atasan', $html);
        $this->assertStringContainsString('HR &amp; Regulatory', $html);
        $this->assertStringContainsString('31/12/2026', $html);

        $pdfBytes = Pdf::loadHTML($html)->output();
        $this->assertNotEmpty($pdfBytes);

        // Verify optional Level 2 skip on FPR omits Atasan column cleanly
        $this->employee->forceFill(['skip_level2_approval' => true])->save();
        $skipSub = $submissionService->submit($this->employee->fresh(), $fpr, [
            'tanggal_efektif_resign' => '15/01/2027',
            'alasan_pengunduran_diri' => 'Keperluan pribadi.',
        ], null, 'Pengunduran Diri Tanpa Level 2');

        $this->assertEquals([$this->hcm->id], $skipSub->approvals()->pluck('user_id')->all());
        $skipHtml = app(PdfService::class)->renderHtml($skipSub);
        $this->assertStringContainsString('Hormat saya,', $skipHtml);
        $this->assertStringNotContainsString('Mengetahui, Atasan', $skipHtml);
    }

    public function test_perjalanan_dinas_supports_other_transport_option_with_textbox(): void
    {
        $fpd = FormType::where('code', 'FPD')->firstOrFail();
        $fbpd = FormType::where('code', 'FBPD')->firstOrFail();

        $this->actingAs($this->employee)->get(route('forms.apply', $fpd->id))
            ->assertOk()
            ->assertSee('Lain-lain (Sebutkan)')
            ->assertSee('moda_transportasi_lainnya');

        $this->actingAs($this->employee)->get(route('forms.apply', $fbpd->id))
            ->assertOk()
            ->assertSee('transportasi_lainnya');

        $submissionService = app(SubmissionService::class);

        // Missing text when "lainnya" is selected on FPD should throw friendly exception
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Harap sebutkan keterangan moda transportasi lainnya.');
        $submissionService->submit($this->employee, $fpd, [
            'kota_tujuan' => 'Malang',
            'moda_transportasi' => 'lainnya',
            'moda_transportasi_lainnya' => '',
            'tanggal_berangkat' => '15/12/2026',
            'tanggal_kembali' => '16/12/2026',
            'estimasi_biaya' => '750000',
            'maksud_tujuan' => 'Kunjungan pelanggan.',
        ], null, 'Dinas Malang Tanpa Keterangan');
    }

    public function test_perjalanan_dinas_saves_and_renders_other_transport_text_in_pdf(): void
    {
        $fpd = FormType::where('code', 'FPD')->firstOrFail();
        $fbpd = FormType::where('code', 'FBPD')->firstOrFail();
        $submissionService = app(SubmissionService::class);

        $fpdSub = $submissionService->submit($this->employee, $fpd, [
            'kota_tujuan' => 'Malang',
            'moda_transportasi' => 'lainnya',
            'moda_transportasi_lainnya' => 'Travel Surabaya - Malang',
            'tanggal_berangkat' => '15/12/2026',
            'tanggal_kembali' => '16/12/2026',
            'estimasi_biaya' => '750000',
            'maksud_tujuan' => 'Kunjungan pelanggan.',
        ], null, 'Dinas Malang Travel');

        $fpdHtml = app(PdfService::class)->renderHtml($fpdSub);
        $this->assertStringContainsString('Lain-lain (Sebutkan)', $fpdHtml);
        $this->assertStringContainsString('Travel Surabaya - Malang', $fpdHtml);

        $fbpdSub = $submissionService->submit($this->employee, $fbpd, [
            'tempat_tujuan' => 'Lampung',
            'uraian_tugas' => 'Koordinasi depo.',
            'tanggal_berangkat' => '15/12/2026',
            'jam_berangkat' => '08:00',
            'tanggal_kembali' => '17/12/2026',
            'jam_kembali' => '18:00',
            'transportasi' => ['lainnya'],
            'transportasi_lainnya' => 'Kapal Ferry Merak - Bakauheni',
            'penginapan' => ['hotel'],
            'passport' => 'tidak_perlu',
        ], null, 'Biaya Dinas Lampung');

        $fbpdHtml = app(PdfService::class)->renderHtml($fbpdSub);
        $this->assertStringContainsString('Kapal Ferry Merak - Bakauheni', $fbpdHtml);
    }

    public function test_fprd_supports_explicit_no_bod_or_multiple_selected_bods(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();
        $bodAntoni = User::where('username', 'antonidavid')->firstOrFail();
        $bodWiwien = User::where('username', 'wiwienindarto')->firstOrFail();
        $sekretarisDirektur = User::where('username', 'charina.ga')->firstOrFail();

        // 1. UI shows BOD option with updated "HR, GM & FAT" wording and Direksi choices (excluding Sekretaris Direktur)
        $this->actingAs($this->employee)->get(route('forms.apply', $fprd->id))
            ->assertOk()
            ->assertSee('Pengaturan Persetujuan BOD (Direksi)')
            ->assertSee('Persetujuan cukup diproses oleh HR, GM &amp; FAT.', false)
            ->assertSee($bodAntoni->name)
            ->assertSee($this->bodEndang->name)
            ->assertSee($bodWiwien->name)
            ->assertDontSee($sekretarisDirektur->name);

        $this->assertFalse($sekretarisDirektur->isBod());

        // 2. HTTP validation requires at least 1 BOD when 'ya' is selected on submit
        $this->actingAs($this->gmBisnis)->post(route('forms.submit', $fprd->id), [
            'action' => 'submit',
            'submission_title' => 'FPRD Butuh BOD Tanpa Pilihan',
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'fprd_use_bod' => 'ya',
            'fprd_bod_user_ids' => [],
        ])->assertSessionHasErrors('fprd_bod_user_ids');

        // 3. Explicit 'tidak' by GM skips BOD -> goes HR -> Finance
        $noBodRes = $this->actingAs($this->gmBisnis)->post(route('forms.submit', $fprd->id), [
            'action' => 'submit',
            'submission_title' => 'FPRD Tanpa BOD',
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'NON_PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'non_project_nama_perusahaan' => 'PT Klien Uji',
            'non_project_jabatan' => 'Manager',
            'non_project_keperluan' => 'Koordinasi',
            'non_project_lokasi' => 'Surabaya',
            'non_project_nominal' => '500000',
            'pengajuan_tanggal' => '14/12/2026',
            'pengajuan_nominal' => '500000',
            'pengajuan_rincian' => 'Jamuan operasional',
            'dibayarkan_kepada' => 'Rina Dewi',
            'transfer_bank' => 'BCA',
            'transfer_atas_nama' => 'Rina Dewi Setyowati',
            'transfer_no_rekening' => '1234567890',
            'fprd_use_bod' => 'tidak',
        ]);
        $noBodRes->assertRedirect();

        $noBodSubmission = FormSubmission::where('title', 'FPRD Tanpa BOD')->firstOrFail();
        $this->assertEquals([
            $this->hcm->id,
            $this->financeManager->id,
        ], $noBodSubmission->approvals()->orderBy('step_order')->pluck('user_id')->all());

        // 4. GM selecting 'ya' with 2 Direksi routes HR -> BOD(s) -> Finance Manager
        $multiBodRes = $this->actingAs($this->gmBisnis)->post(route('forms.submit', $fprd->id), [
            'action' => 'submit',
            'submission_title' => 'FPRD Multi BOD Direksi',
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN', 'REALISASI'],
            'project_nomor_so' => 'SO-2026-MULTI',
            'project_nama' => 'Proyek Multi Direksi',
            'project_nilai' => '250000000',
            'project_nama_perusahaan' => 'PT Pelanggan Utama',
            'project_jabatan' => 'Project Manager',
            'project_keperluan' => 'Persetujuan Direksi Ganda',
            'project_lokasi' => 'Jakarta',
            'project_nominal' => '2500000',
            'pengajuan_tanggal' => '14/12/2026',
            'pengajuan_nominal' => '2500000',
            'pengajuan_rincian' => 'Dana operasional proyek',
            'realisasi_tanggal' => '14/12/2026',
            'realisasi_nominal' => '2500000',
            'realisasi_rincian' => 'Realisasi sesuai anggaran',
            'dibayarkan_kepada' => 'Rina Dewi',
            'transfer_bank' => 'BCA',
            'transfer_atas_nama' => 'Rina Dewi Setyowati',
            'transfer_no_rekening' => '1234567890',
            'fprd_use_bod' => 'ya',
            'fprd_bod_user_ids' => [$bodAntoni->id, $this->bodEndang->id],
        ]);
        $multiBodRes->assertRedirect();

        $multiBodSubmission = FormSubmission::where('title', 'FPRD Multi BOD Direksi')->firstOrFail();
        $this->assertEquals([
            $this->hcm->id,
            $bodAntoni->id,
            $this->bodEndang->id,
            $this->financeManager->id,
        ], $multiBodSubmission->approvals()->orderBy('step_order')->pluck('user_id')->all());

        $approvalService = app(ApprovalService::class);
        foreach ($multiBodSubmission->approvals()->orderBy('step_order')->get() as $step) {
            $approvalService->approve($multiBodSubmission->fresh(), User::findOrFail($step->user_id), 'OK');
        }

        $multiBodSubmission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $multiBodSubmission->status);

        $html = app(PdfService::class)->renderHtml($multiBodSubmission);
        $this->assertStringContainsString('Pemohon', $html);
        $this->assertStringContainsString($this->gmBisnis->name, $html);
        $this->assertStringContainsString($this->hcm->name, $html);
        $this->assertStringContainsString($bodAntoni->name, $html);
        $this->assertStringContainsString($this->bodEndang->name, $html);
        $this->assertStringContainsString($this->financeManager->name, $html);
        $this->assertTrue(strpos($html, $this->hcm->name) < strpos($html, $bodAntoni->name));
        $this->assertTrue(strpos($html, $this->bodEndang->name) < strpos($html, $this->financeManager->name));
        $this->assertNotEmpty(Pdf::loadHTML($html)->output());
    }

    public function test_fprd_can_be_saved_as_draft_and_submitted_with_empty_bank_transfer_fields(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();
        $bankFieldNames = [
            'dibayarkan_kepada',
            'transfer_bank',
            'transfer_atas_nama',
            'transfer_no_rekening',
        ];

        $bankFields = $fprd->fields()->whereIn('name', $bankFieldNames)->get();
        $this->assertCount(4, $bankFields);
        foreach ($bankFields as $bf) {
            $this->assertFalse((bool) $bf->is_required, "Field {$bf->name} harus tidak mandatory.");
        }

        // Field mandatory lain di FPRD tetap wajib diisi (tidak ikut berubah)
        $deptField = $fprd->fields()->where('name', 'departemen')->firstOrFail();
        $this->assertTrue((bool) $deptField->is_required);

        // Pastikan HTML form tetap menampilkan keempat field namun TANPA atribut required dan TANPA tanda *
        $response = $this->actingAs($this->employee)->get(route('forms.apply', $fprd->id));
        $response->assertOk()
            ->assertSee('Rekening Tujuan Transfer')
            ->assertSee('Dibayarkan Kepada')
            ->assertSee('Bank')
            ->assertSee('Atas Nama')
            ->assertSee('No. Rekening');

        $pageHtml = $response->getContent();
        foreach ($bankFieldNames as $fname) {
            $this->assertSame(
                1,
                preg_match('/data-field-name="' . preg_quote($fname, '/') . '".*?<\/div>/s', $pageHtml, $match),
                "Wrapper untuk {$fname} harus ditemukan pada form."
            );
            $block = $match[0];
            $this->assertStringNotContainsString('text-rose-500 font-bold">*</span>', $block, "Label {$fname} tidak boleh memiliki tanda *.");
            $this->assertDoesNotMatchRegularExpression('/\srequired(?:\s|>)/', $block, "Input {$fname} tidak boleh memiliki atribut required.");
        }

        // 1. Simpan Draft dengan seluruh informasi rekening dikosongkan
        $draftPayload = [
            'action' => 'draft',
            'submission_title' => 'FPRD Tanpa Rekening - Draft',
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'OPERASIONAL',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'pengajuan_tanggal' => '15/12/2026',
            'pengajuan_nominal' => '500000',
            'pengajuan_rincian' => 'Pembelian operasional lapangan',
            'dibayarkan_kepada' => '',
            'transfer_bank' => '',
            'transfer_atas_nama' => '',
            'transfer_no_rekening' => '',
            'fprd_use_bod' => 'tidak',
        ];

        $draftRes = $this->actingAs($this->employee)->post(route('forms.submit', $fprd->id), $draftPayload);
        $draftRes->assertSessionHasNoErrors();

        $draftSubmission = FormSubmission::where('title', 'FPRD Tanpa Rekening - Draft')->firstOrFail();
        $this->assertEquals(FormSubmission::STATUS_DRAFT, $draftSubmission->status);
        $draftRes->assertRedirect(route('submissions.show', $draftSubmission->id));

        // 2. Submit pengajuan resmi dari form dengan seluruh informasi rekening tetap dikosongkan
        $submitPayload = array_merge($draftPayload, [
            'action' => 'submit',
            'submission_id' => $draftSubmission->id,
            'submission_title' => 'FPRD Tanpa Rekening - Submit Resmi',
        ]);

        $submitRes = $this->actingAs($this->employee)->post(route('forms.submit', $fprd->id), $submitPayload);
        $submitRes->assertSessionHasNoErrors();
        $submitRes->assertRedirect(route('submissions.show', $draftSubmission->id));

        $draftSubmission->refresh();
        $this->assertEquals(FormSubmission::STATUS_WAITING_APPROVAL, $draftSubmission->status);
        $this->assertNotEmpty($draftSubmission->document_number);

        foreach ($bankFieldNames as $fname) {
            $valRow = $draftSubmission->values()->where('field_name', $fname)->first();
            $this->assertNotNull($valRow);
            $this->assertSame('', (string) ($valRow->value ?? ''));
        }

        $pdfHtml = app(PdfService::class)->renderHtml($draftSubmission);
        $this->assertStringContainsString('REKENING TUJUAN TRANSFER', $pdfHtml);
        $this->assertNotEmpty(Pdf::loadHTML($pdfHtml)->output());
    }

    public function test_fprd_submitted_by_general_manager_skips_superior_bod_stage(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();

        // Pastikan GM (Odysseus) tetap punya atasan BOD secara struktur organisasi
        $this->assertTrue($this->gmBisnis->isGeneralManager());

        // Ketika GM mengajukan FPRD tanpa memilih BOD, alur tidak naik ke BOD lagi -> langsung HC Manager (HR) -> Finance Manager
        $res = $this->actingAs($this->gmBisnis)->post(route('forms.submit', $fprd->id), [
            'action' => 'submit',
            'submission_title' => 'FPRD Langsung Oleh GM',
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-2026-GM-01',
            'pengajuan_tanggal' => '15/12/2026',
            'pengajuan_nominal' => '1200000',
            'pengajuan_rincian' => 'Dana operasional proyek GM',
            'fprd_use_bod' => 'tidak',
        ]);
        $res->assertSessionHasNoErrors()->assertRedirect();

        $submission = FormSubmission::where('title', 'FPRD Langsung Oleh GM')->firstOrFail();
        $approverIds = $submission->approvals()->orderBy('step_order')->pluck('user_id')->all();

        $this->assertEquals([
            $this->hcm->id,
            $this->financeManager->id,
        ], $approverIds);

        $approvalService = app(ApprovalService::class);
        foreach ($submission->approvals()->orderBy('step_order')->get() as $step) {
            $approvalService->approve($submission->fresh(), User::findOrFail($step->user_id), 'Disetujui.');
        }

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);
    }

    public function test_verifier_review_page_displays_pdf_document_layout_by_default_for_any_form(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();
        $fpr = FormType::where('code', 'FPR')->firstOrFail();
        $submissionService = app(SubmissionService::class);

        $fprdSub = $submissionService->submit($this->gmBisnis, $fprd, [
            'departemen' => 'MKT',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-REVIEW-01',
            'pengajuan_tanggal' => '15/12/2026',
            'pengajuan_nominal' => '500000',
            'pengajuan_rincian' => 'Jamuan klien proyek',
            'fprd_use_bod' => 'tidak',
        ], null, 'FPRD Review Layout PDF');

        $this->actingAs($this->hcm)
            ->get(route('verifier.review', $fprdSub->id))
            ->assertOk()
            ->assertSee('Layout Dokumen (PDF)')
            ->assertSee('Rincian Data Isian')
            ->assertSee('srcdoc=', false)
            ->assertSee('FORM PENGAJUAN DAN REALISASI DANA')
            ->assertSee('SO-REVIEW-01');

        $fprSub = $submissionService->submit($this->employee, $fpr, [
            'tanggal_efektif_resign' => '31/12/2026',
            'alasan_pengunduran_diri' => 'Keperluan keluarga.',
        ], null, 'FPR Review Layout PDF');

        $this->actingAs($this->gmBisnis)
            ->get(route('verifier.review', $fprSub->id))
            ->assertOk()
            ->assertSee('Layout Dokumen (PDF)')
            ->assertSee('srcdoc=', false)
            ->assertSee('FORMULIR PENGUNDURAN DIRI KARYAWAN');

        $this->actingAs($this->employee)
            ->get(route('submissions.show', $fprSub->id))
            ->assertOk()
            ->assertSee('Layout Dokumen (PDF)')
            ->assertSee('srcdoc=', false)
            ->assertSee('FORMULIR PENGUNDURAN DIRI KARYAWAN');
    }

    public function test_hr_can_fill_and_edit_fprd_bank_transfer_details_during_review(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();
        $submissionService = app(SubmissionService::class);

        $submission = $submissionService->submit($this->employee, $fprd, [
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-BANK-HR-01',
            'pengajuan_tanggal' => '15/12/2026',
            'pengajuan_nominal' => '750000',
            'pengajuan_rincian' => 'Keperluan operasional proyek',
            'dibayarkan_kepada' => '',
            'transfer_bank' => '',
            'transfer_atas_nama' => '',
            'transfer_no_rekening' => '',
        ], null, 'FPRD Rekening Diisi HR');

        // HR melihat form edit Rekening Tujuan Transfer pada review
        $this->actingAs($this->hcm)
            ->get(route('verifier.review', $submission->id))
            ->assertOk()
            ->assertSee('Lengkapi / Edit Rekening Tujuan Transfer (Khusus HR)')
            ->assertSee('Simpan Informasi Rekening');

        // User non-HR / bukan Admin ditolak (403) saat mencoba mengedit rekening FPRD
        $this->actingAs($this->employee)
            ->post(route('verifier.fprd-bank.update', $submission->id), [
                'dibayarkan_kepada' => 'Pihak Ilegal',
            ])
            ->assertForbidden();

        // HR mengisi dan menyimpan rekening tujuan transfer
        $this->actingAs($this->hcm)
            ->post(route('verifier.fprd-bank.update', $submission->id), [
                'dibayarkan_kepada' => 'PT Vendor Logistik',
                'transfer_bank' => 'Mandiri',
                'transfer_atas_nama' => 'PT Vendor Logistik Nusantara',
                'transfer_no_rekening' => '1400099887766',
            ])
            ->assertRedirect();

        $submission->refresh();
        $this->assertSame('PT Vendor Logistik', $submission->getValue('dibayarkan_kepada'));
        $this->assertSame('Mandiri', $submission->getValue('transfer_bank'));
        $this->assertSame('PT Vendor Logistik Nusantara', $submission->getValue('transfer_atas_nama'));
        $this->assertSame('1400099887766', (string) $submission->getValue('transfer_no_rekening'));

        // Layout PDF ikut ter-update otomatis dengan data rekening yang diisi HR
        $pdfHtml = app(PdfService::class)->renderHtml($submission);
        $this->assertStringContainsString('PT Vendor Logistik', $pdfHtml);
        $this->assertStringContainsString('1400099887766', $pdfHtml);
    }

    public function test_fprd_legacy_custom_html_template_automatically_upgrades_to_bottom_signatures(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();

        \App\Models\PdfTemplate::updateOrCreate(
            ['form_type_id' => $fprd->id],
            [
                'name' => 'Legacy FPRD Template',
                'custom_html' => '<div>Legacy FPRD {{fprd_project_manager_sig}} {{fprd_hc_manager_sig}}</div>',
            ]
        );

        $submission = app(SubmissionService::class)->submit($this->employee, $fprd, [
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-LEGACY-UPGRADE-01',
            'pengajuan_tanggal' => '15/12/2026',
            'pengajuan_nominal' => '500000',
            'pengajuan_rincian' => 'Uji upgrade template legacy',
        ], null, 'FPRD Legacy Template Upgrade');

        $pdfHtml = app(PdfService::class)->renderHtml($submission);

        $this->assertStringNotContainsString('Legacy FPRD', $pdfHtml);
        $this->assertStringContainsString('Pemohon', $pdfHtml);
        $this->assertStringContainsString('HC Manager (HR)', $pdfHtml);
        $this->assertStringContainsString('Finance Manager', $pdfHtml);
    }
}
