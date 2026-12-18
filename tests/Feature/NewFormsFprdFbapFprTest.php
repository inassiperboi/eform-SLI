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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
            ->assertSee('Form Pengajuan dan Realisasi Dana')
            ->assertDontSee('persetujuan atas diselesaikan terlebih dahulu');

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
            $this->rahendra->id,
            $this->gmBisnis->id,
            $this->hcm->id,
            $this->financeManager->id,
        ], $approverIds);

        $approvalService = app(ApprovalService::class);
        foreach ($submission->approvals()->orderBy('step_order')->get() as $step) {
            $approver = User::findOrFail($step->user_id);
            $approvalService->approve($submission->fresh(), $approver, 'Disetujui.');
        }

        // Pengajuan selesai di-ACC Finance -> otomatis kembali ke HR untuk mengisi Realisasi
        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_IN_REVIEW, $submission->status);
        $this->assertTrue($submission->isFprdAwaitingHrRealisasi());

        // HR mengisi Realisasi dan mengirim ke Finance -> Finance ACC Realisasi -> Selesai
        $this->actingAs($this->hcm)->post(route('verifier.fprd-realisasi.update', $submission->id), [
            'action_mode' => 'send_to_finance',
            'realisasi_tanggal' => '2026-12-07',
            'realisasi_nominal' => '1000000',
            'realisasi_rincian' => 'Realisasi jamuan makan proyek',
        ])->assertRedirect(route('verifier.index'));

        $approvalService->approve($submission->fresh(), $this->financeManager, 'Realisasi disetujui.');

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

        // Non-Project tanpa pilih eksplisit 'tidak' -> GM -> BOD -> HR -> FAT (tidak lewat Manager)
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
            $this->gmBisnis->id,
            $this->bodEndang->id,
            $this->hcm->id,
            $this->financeManager->id,
        ], $approverIds);

        // PROJECT untuk non-GM tetap Manager -> GM -> HR -> FAT (tanpa BOD bila tidak pilih 'ya')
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
            $this->rahendra->id,
            $this->gmBisnis->id,
            $this->hcm->id,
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

        $bodAntoni = User::where('username', 'antonidavid')->firstOrFail();
        $bodWiwien = User::where('username', 'wiwienindarto')->firstOrFail();

        // Must route Mengetahui Atasan (GM Bisnis) -> ALL active BODs (Antoni David, Wiwien Indarto, Endang Hartanti) -> HR Manager (Imelda)
        $approvals = $submission->approvals()->orderBy('step_order')->get();
        $this->assertCount(5, $approvals);
        $this->assertEquals($this->gmBisnis->id, $approvals[0]->user_id);
        $this->assertEquals([
            $bodAntoni->id,
            $bodWiwien->id,
            $this->bodEndang->id,
            $this->hcm->id,
        ], $approvals->slice(1)->pluck('user_id')->values()->all());

        $approvalService = app(ApprovalService::class);
        $approvalService->approve($submission->fresh(), $this->gmBisnis, 'Mengetahui.');
        $approvalService->approve($submission->fresh(), $this->bodEndang, 'Disetujui BOD.');

        // After BOD approves, waits for HR final approval
        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_IN_REVIEW, $submission->status);
        $approvalService->approve($submission->fresh(), $this->hcm, 'Mengetahui HR.');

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
        $this->assertStringContainsString($this->hcm->name, $html);
        $this->assertStringContainsString('[VERIFIKASI VALID]', $html);

        $pdfBytes = Pdf::loadHTML($html)->output();
        $this->assertNotEmpty($pdfBytes);

        // Staff (non-Manager, non-GM) submits FBAP -> Manager -> GM -> All 3 BODs -> HR Manager
        $staffFbap = $submissionService->submit($this->employee, $fbap, [
            'tanggal_berita_acara' => '16/12/2026',
            'penyimpangan_berupa' => 'Pengajuan deviasi pengiriman oleh staf',
            'penyimpangan_karena' => 'Kendala jadwal kapal',
            'seharusnya_sop' => 'Sesuai jadwal reguler',
            'solusi' => 'Koordinasi ulang dengan depo',
        ], null, 'FBAP Staf Lewat Manager Dulu');

        $this->assertEquals([
            $this->rahendra->id,
            $this->gmBisnis->id,
            $bodAntoni->id,
            $bodWiwien->id,
            $this->bodEndang->id,
            $this->hcm->id,
        ], $staffFbap->approvals()->orderBy('step_order')->pluck('user_id')->all());

        $staffFbapHtml = app(PdfService::class)->renderHtml($staffFbap);
        $this->assertStringContainsString($this->rahendra->name, $staffFbapHtml);
        $this->assertStringContainsString($this->gmBisnis->name, $staffFbapHtml);

        // Logistik SPV (ahmadkhusaeri) routes to Logistik Manager (yanuarprasetyo), NOT Procurement Manager
        $logistikSpv = User::where('username', 'ahmadkhusaeri')->firstOrFail();
        $logistikMgr = User::where('username', 'yanuarprasetyo')->firstOrFail();
        $logistikFbap = $submissionService->submit($logistikSpv, $fbap, [
            'tanggal_berita_acara' => '16/12/2026',
            'penyimpangan_berupa' => 'Deviasi pengapalan logistik laut',
            'penyimpangan_karena' => 'Cuaca buruk di pelabuhan',
            'seharusnya_sop' => 'Sesuai jadwal pelayaran',
            'solusi' => 'Reschedule kapal berikutnya',
        ], null, 'FBAP Logistik Lewat Logistik Manager');

        $this->assertEquals([
            $logistikMgr->id,
            $this->gmBisnis->id,
            $bodAntoni->id,
            $bodWiwien->id,
            $this->bodEndang->id,
            $this->hcm->id,
        ], $logistikFbap->approvals()->orderBy('step_order')->pluck('user_id')->all());

        $logistikFbapHtml = app(PdfService::class)->renderHtml($logistikFbap);
        $this->assertStringContainsString($logistikMgr->name, $logistikFbapHtml);
        $this->assertStringContainsString('LOGISTIK MANAGER', $logistikFbapHtml);
        $this->assertStringNotContainsString($this->rahendra->name, $logistikFbapHtml);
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

        // 1. UI shows BOD option without extra "Persetujuan cukup diproses oleh..." subtitle
        $this->actingAs($this->employee)->get(route('forms.apply', $fprd->id))
            ->assertOk()
            ->assertSee('Pengaturan Persetujuan BOD (Direksi)')
            ->assertSee('Tidak Menggunakan Persetujuan BOD')
            ->assertDontSee('Persetujuan cukup diproses oleh')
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

        // 4. GM selecting 'ya' with 2 Direksi routes BOD(s) -> HR -> Finance Manager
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
            $bodAntoni->id,
            $this->bodEndang->id,
            $this->hcm->id,
            $this->financeManager->id,
        ], $multiBodSubmission->approvals()->orderBy('step_order')->pluck('user_id')->all());

        $approvalService = app(ApprovalService::class);
        foreach ($multiBodSubmission->approvals()->orderBy('step_order')->get() as $step) {
            $approvalService->approve($multiBodSubmission->fresh(), User::findOrFail($step->user_id), 'OK');
        }

        $multiBodSubmission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $multiBodSubmission->status);

        $html = app(PdfService::class)->renderHtml($multiBodSubmission);
        $this->assertStringContainsString('General Manager', $html);
        $this->assertStringContainsString('HC Manager', $html);
        $this->assertStringContainsString('Finance Manager', $html);
        $this->assertStringContainsString($this->gmBisnis->name, $html);
        $this->assertStringContainsString($this->hcm->name, $html);
        $this->assertStringContainsString($bodAntoni->name, $html);
        $this->assertStringContainsString($this->bodEndang->name, $html);
        $this->assertStringContainsString($this->financeManager->name, $html);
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

        // Ketika GM mengajukan FPRD Realisasi langsung tanpa memilih BOD, alur 1 kali -> langsung HC Manager (HR) -> Finance Manager
        $res = $this->actingAs($this->gmBisnis)->post(route('forms.submit', $fprd->id), [
            'action' => 'submit',
            'submission_title' => 'FPRD Langsung Oleh GM',
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN', 'REALISASI'],
            'project_nomor_so' => 'SO-2026-GM-01',
            'pengajuan_tanggal' => '15/12/2026',
            'pengajuan_nominal' => '1200000',
            'pengajuan_rincian' => 'Dana operasional proyek GM',
            'realisasi_tanggal' => '15/12/2026',
            'realisasi_nominal' => '1200000',
            'realisasi_rincian' => 'Realisasi operasional proyek GM',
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
                'name' => 'Legacy Bottom-Signature FPRD Template',
                'custom_html' => '<div>Legacy FPRD {{fprd_bottom_signatures}}</div>',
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
        $this->assertStringContainsString('HC Manager', $pdfHtml);
        $this->assertStringContainsString('Finance Manager', $pdfHtml);
        $this->assertStringContainsString('General Manager', $pdfHtml);
        $this->assertStringContainsString('BOD', $pdfHtml);
    }

    public function test_fprd_two_phase_pengajuan_returns_to_hr_for_realisasi_then_sends_to_finance_and_restricts_realisasi_editing_to_hr(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();
        $submission = app(SubmissionService::class)->submit($this->employee, $fprd, [
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-2PHASE-01',
            'project_nama' => 'Proyek Dua Tahap',
            'project_nominal' => '1000000',
            'pengajuan_tanggal' => '16/12/2026',
            'pengajuan_nominal' => '1000000',
            'pengajuan_rincian' => 'Dana operasional tahap awal',
        ], null, 'FPRD Dua Tahap Pengajuan ke Realisasi');

        // Tahap Pengajuan: TTD atas dulu (Manager -> GM), baru turun ke HR -> Finance Pengajuan
        $this->assertEquals([
            $this->rahendra->id,
            $this->gmBisnis->id,
            $this->hcm->id,
            $this->financeManager->id,
        ], $submission->approvals()->orderBy('step_order')->pluck('user_id')->all());

        // HR tidak bisa approve sebelum TTD bagian atas (Manager & GM) terkumpul
        $this->actingAs($this->hcm)
            ->post(route('verifier.approve', $submission->id), ['notes' => 'Coba lompat'])
            ->assertSessionHas('error');

        // Non-HR tidak boleh mengedit Realisasi (403)
        foreach ([$this->employee, $this->rahendra, $this->gmBisnis, $this->financeManager] as $nonHrUser) {
            $this->actingAs($nonHrUser)
                ->post(route('verifier.fprd-realisasi.update', $submission->id), [
                    'action_mode' => 'save',
                    'realisasi_nominal' => '999999',
                ])
                ->assertForbidden();
        }

        // Proses persetujuan Pengajuan sampai Finance ACC
        $approvalService = app(ApprovalService::class);
        foreach ($submission->approvals()->orderBy('step_order')->get() as $step) {
            $approvalService->approve($submission->fresh(), User::findOrFail($step->user_id), 'OK Pengajuan');
        }

        // Setelah Finance ACC Pengajuan, dokumen kembali ke HR untuk mengisi Realisasi
        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_IN_REVIEW, $submission->status);
        $this->assertEquals(5, $submission->current_step_order);
        $this->assertTrue($submission->isFprdAwaitingHrRealisasi());

        $this->actingAs($this->hcm)
            ->get(route('verifier.index', ['form_type_id' => $fprd->id]))
            ->assertOk()
            ->assertSee($submission->document_number);

        $this->actingAs($this->hcm)
            ->get(route('verifier.review', $submission->id))
            ->assertOk()
            ->assertSee('Pengisian &amp; Edit Realisasi Dana (Khusus HR)', false)
            ->assertSee('Kirim ke Finance')
            ->assertSee('preview_currency_realisasi_nominal')
            ->assertSee('SLIFormatRupiah')
            ->assertDontSee('Setujui Dokumen');

        // HR simpan draft Realisasi dulu, lalu kirim ke Finance
        $this->actingAs($this->hcm)->post(route('verifier.fprd-realisasi.update', $submission->id), [
            'action_mode' => 'save',
            'realisasi_tanggal' => '2026-12-17',
            'realisasi_nominal' => '875000',
            'realisasi_rincian' => 'Realisasi sesuai nota terlampir',
        ])->assertRedirect();

        Storage::fake('public');
        $notaFile = UploadedFile::fake()->create('nota_realisasi_hr.pdf', 120, 'application/pdf');

        $this->actingAs($this->hcm)->post(route('verifier.fprd-realisasi.update', $submission->id), [
            'action_mode' => 'send_to_finance',
            'realisasi_tanggal' => '2026-12-17',
            'realisasi_nominal' => '875000',
            'realisasi_rincian' => 'Realisasi sesuai nota terlampir',
            'hr_realisasi_notes' => 'Realisasi sudah diverifikasi HR',
            'lampiran' => [$notaFile],
        ])->assertRedirect(route('verifier.index'));

        $submission->refresh();
        $this->assertEquals(6, $submission->current_step_order);
        $this->assertEquals(FormSubmission::STATUS_IN_REVIEW, $submission->status);
        $this->assertTrue($submission->attachments()->where('file_name', 'nota_realisasi_hr.pdf')->exists());

        // Riwayat keputusan HR harus menampilkan folder FPRD (tanpa tabel langsung sebelum folder diklik)
        $hrHistoryRoot = $this->actingAs($this->hcm)->get(route('verifier.history'));
        $hrHistoryRoot->assertOk()
            ->assertSee('Folder Riwayat Verifikasi')
            ->assertSee($fprd->name)
            ->assertDontSee('Isi Folder Riwayat:')
            ->assertDontSee('Waktu Keputusan (WIB)');

        $hrHistoryOpened = $this->actingAs($this->hcm)->get(route('verifier.history', ['form_type_id' => $fprd->id]));
        $hrHistoryOpened->assertOk()
            ->assertSee('Isi Folder Riwayat:')
            ->assertSee('Waktu Keputusan (WIB)')
            ->assertSee('Pengaju (NIP / Divisi)')
            ->assertSee('Download PDF')
            ->assertSee(route('submissions.pdf', $submission->id))
            ->assertDontSee('Tahapan Approval')
            ->assertSee($submission->submitter_name)
            ->assertSee($submission->document_number);

        // Dokumen masih STATUS_IN_REVIEW (menunggu Finance), namun HR yang sudah approve tetap bisa mengunduh PDF
        $hrPdfRes = $this->actingAs($this->hcm)->get(route('submissions.pdf', $submission->id));
        $hrPdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $hrPdfRes->headers->get('Content-Type'));

        // Pegawai biasa tidak bisa mengunduh sebelum seluruh approval selesai
        $this->assertFalse($submission->fresh()->canDownloadPdf($this->employee));

        // Setelah berkas tersimpan, membuka halaman review kembali harus me-render link preview tanpa route error
        $this->actingAs($this->hcm)
            ->get(route('verifier.review', $submission->id))
            ->assertOk()
            ->assertSee('nota_realisasi_hr.pdf');

        $this->actingAs($this->financeManager)
            ->get(route('verifier.index', ['form_type_id' => $fprd->id]))
            ->assertOk()
            ->assertSee($submission->document_number);

        // Finance ACC Realisasi -> Selesai
        $this->actingAs($this->financeManager)
            ->post(route('verifier.approve', $submission->id), ['notes' => 'Realisasi disetujui Finance'])
            ->assertRedirect(route('verifier.index'));

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);

        $pdfHtml = app(PdfService::class)->renderHtml($submission);
        $this->assertStringContainsString('Rp 875.000,00', $pdfHtml);
        $this->assertStringContainsString('Realisasi sesuai nota terlampir', $pdfHtml);
        $this->assertStringContainsString($this->hcm->name, $pdfHtml);
        $this->assertStringContainsString($this->financeManager->name, $pdfHtml);
    }

    public function test_fprd_manager_submitting_fills_manager_signature_box_automatically_without_extra_manager_step(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();
        $submission = app(SubmissionService::class)->submit($this->rahendra, $fprd, [
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN', 'REALISASI'],
            'project_nomor_so' => 'SO-MGR-SELF-01',
            'project_nominal' => '650000',
            'pengajuan_tanggal' => '16/12/2026',
            'pengajuan_nominal' => '650000',
            'pengajuan_rincian' => 'Pengajuan langsung Manager',
            'realisasi_tanggal' => '16/12/2026',
            'realisasi_nominal' => '650000',
            'realisasi_rincian' => 'Realisasi langsung Manager',
            'fprd_use_bod' => 'tidak',
        ], null, 'FPRD Oleh Manager Langsung');

        // Karena pengaju sudah Manager, tahap Manager dilewati dan otomatis diisi pengaju sendiri -> GM -> HR -> Finance
        $this->assertEquals([
            $this->gmBisnis->id,
            $this->hcm->id,
            $this->financeManager->id,
        ], $submission->approvals()->orderBy('step_order')->pluck('user_id')->all());

        $pdfHtml = app(PdfService::class)->renderHtml($submission);
        $this->assertStringContainsString($this->rahendra->name, $pdfHtml);
        $this->assertStringContainsString((string) $this->rahendra->position?->name, $pdfHtml);
        $this->assertStringContainsString('[DIAJUKAN DIGITAL]', $pdfHtml);
        $this->assertStringContainsString('[Menunggu]', $pdfHtml);
        $this->assertStringContainsString($this->gmBisnis->name, $pdfHtml);
        $this->assertStringContainsString((string) $this->gmBisnis->position?->name, $pdfHtml);
        $this->assertStringContainsString($this->hcm->name, $pdfHtml);
        $this->assertStringContainsString((string) $this->hcm->position?->name, $pdfHtml);
        $this->assertStringContainsString($this->financeManager->name, $pdfHtml);
        $this->assertStringContainsString((string) $this->financeManager->position?->name, $pdfHtml);
    }

    public function test_master_user_manager_id_acts_as_standby_only_for_forms_requiring_manager(): void
    {
        $admin = User::role('Super Administrator')->firstOrFail();
        $yanuar = User::where('username', 'yanuarprasetyo')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.users.edit', $this->employee->id))
            ->assertOk()
            ->assertSee('Manager (Opsional / Standby)');

        $this->actingAs($admin)
            ->put(route('admin.users.update', $this->employee->id), [
                'name' => $this->employee->name,
                'employee_id' => $this->employee->employee_id,
                'username' => $this->employee->username,
                'email' => $this->employee->email,
                'division_id' => $this->employee->division_id,
                'department_id' => $this->employee->department_id,
                'position_id' => $this->employee->position_id,
                'manager_id' => $yanuar->id,
                'approver_level2_id' => $this->employee->approver_level2_id,
                'approver_level3_id' => $this->employee->approver_level3_id,
                'is_active' => 1,
                'roles' => $this->employee->roles->pluck('name')->all(),
            ])
            ->assertRedirect(route('admin.users.index'));

        $employeeFresh = $this->employee->fresh();
        $this->assertEquals($yanuar->id, $employeeFresh->manager_id);

        $submissionService = app(SubmissionService::class);

        // Formulir yang tidak membutuhkan Manager (FPR) tetap langsung GM -> HR (tidak memanggil manager_id)
        $fpr = FormType::where('code', 'FPR')->firstOrFail();
        $fprSub = $submissionService->submit($employeeFresh, $fpr, [
            'tanggal_efektif_resign' => '31/12/2026',
            'masa_kerja' => '2 Tahun',
            'alasan_pengunduran_diri' => 'Uji manager standby tidak mengganggu form standar.',
        ], null, 'FPR Tanpa Manager');

        $this->assertEquals([
            $this->gmBisnis->id,
            $this->hcm->id,
        ], $fprSub->approvals()->orderBy('step_order')->pluck('user_id')->all());

        // Formulir yang membutuhkan Manager (FBAP) otomatis memanggil manager_id standby
        $fbap = FormType::where('code', 'FBAP')->firstOrFail();
        $fbapSub = $submissionService->submit($employeeFresh, $fbap, [
            'tanggal_berita_acara' => '16/12/2026',
            'penyimpangan_berupa' => 'Deviasi test manager standby',
            'penyimpangan_karena' => 'Testing',
            'seharusnya_sop' => 'SOP Normal',
            'solusi' => 'Koordinasi Manager',
        ], null, 'FBAP Pakai Manager Standby');

        $bodAntoni = User::where('username', 'antonidavid')->firstOrFail();
        $bodWiwien = User::where('username', 'wiwienindarto')->firstOrFail();

        $this->assertEquals([
            $yanuar->id,
            $this->gmBisnis->id,
            $bodAntoni->id,
            $bodWiwien->id,
            $this->bodEndang->id,
            $this->hcm->id,
        ], $fbapSub->approvals()->orderBy('step_order')->pluck('user_id')->all());
    }

    public function test_verifier_index_groups_pending_documents_into_folders_with_counts_and_hides_empty_folders(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();
        $fbap = FormType::where('code', 'FBAP')->firstOrFail();
        $submissionService = app(SubmissionService::class);

        $fprdSub1 = $submissionService->submit($this->employee, $fprd, [
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-FOLDER-01',
            'project_nominal' => '500000',
            'pengajuan_tanggal' => '16/12/2026',
            'pengajuan_nominal' => '500000',
            'pengajuan_rincian' => 'Item folder 1',
            'fprd_use_bod' => 'tidak',
        ], null, 'FPRD Folder 1');

        $fprdSub2 = $submissionService->submit($this->employee, $fprd, [
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'LAIN-LAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-FOLDER-02',
            'project_nominal' => '600000',
            'pengajuan_tanggal' => '16/12/2026',
            'pengajuan_nominal' => '600000',
            'pengajuan_rincian' => 'Item folder 2',
            'fprd_use_bod' => 'tidak',
        ], null, 'FPRD Folder 2');

        $fbapSub = $submissionService->submit($this->employee, $fbap, [
            'tanggal_berita_acara' => '16/12/2026',
            'penyimpangan_berupa' => 'Deviasi Folder Test',
            'penyimpangan_karena' => 'Testing',
            'seharusnya_sop' => 'SOP Normal',
            'solusi' => 'Solusi Folder',
        ], null, 'FBAP Folder 1');

        // Rahendra (Procurement Manager) mendapat 2 FPRD dan 1 FBAP aktif (total 3, 2 jenis folder; tidak ada FPC/FPR)
        // Di tampilan awal hanya muncul folder tanpa daftar file di bawahnya
        $resAll = $this->actingAs($this->rahendra)->get(route('verifier.index'));
        $resAll->assertOk()
            ->assertSee('Folder Dokumen Menunggu Verifikasi (2 Jenis)')
            ->assertSee('3 Menunggu')
            ->assertSee('2 dokumen menunggu ACC')
            ->assertSee('1 dokumen menunggu ACC')
            ->assertDontSee($fprdSub1->document_number)
            ->assertDontSee($fprdSub2->document_number)
            ->assertDontSee($fbapSub->document_number)
            ->assertDontSee('Form Pengajuan Cuti')
            ->assertDontSee('Form Pengunduran Diri');

        // Klik folder FBAP -> hanya tampilkan dokumen FBAP
        $resFbapFolder = $this->actingAs($this->rahendra)->get(route('verifier.index', ['form_type_id' => $fbap->id]));
        $resFbapFolder->assertOk()
            ->assertSee($fbapSub->document_number)
            ->assertDontSee($fprdSub1->document_number)
            ->assertDontSee($fprdSub2->document_number);

        // Klik folder FPRD -> tampilkan kedua dokumen FPRD
        $resFprdFolder = $this->actingAs($this->rahendra)->get(route('verifier.index', ['form_type_id' => $fprd->id]));
        $resFprdFolder->assertOk()
            ->assertSee($fprdSub1->document_number)
            ->assertSee($fprdSub2->document_number)
            ->assertDontSee($fbapSub->document_number);
    }

    public function test_fprd_http_submit_shows_document_number_reminder_popup(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();

        $response = $this->actingAs($this->employee)->post(route('forms.submit', $fprd->id), [
            'action' => 'submit',
            'submission_title' => 'Pengajuan FPRD Uji Popup Nomor',
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-POPUP-01',
            'project_nominal' => '500000',
            'pengajuan_tanggal' => '16/12/2026',
            'pengajuan_nominal' => '500000',
            'pengajuan_rincian' => 'Jamuan klien',
            'fprd_use_bod' => 'tidak',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('fprd_submitted_notice', true);

        $created = FormSubmission::where('title', 'Pengajuan FPRD Uji Popup Nomor')->latest('id')->firstOrFail();
        $this->actingAs($this->employee)
            ->withSession(['fprd_submitted_notice' => true])
            ->get(route('submissions.show', $created->id))
            ->assertOk()
            ->assertSee('Catat Nomor Dokumen Anda')
            ->assertSee($created->document_number)
            ->assertSee('nota atau bukti pendukung realisasi');
    }

    public function test_fprd_is_strictly_sequential_manager_then_gm_before_hr_even_if_skip_level2_set(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();
        $this->rahendra->forceFill(['skip_level2_approval' => true])->save();

        // Manager Marketing / Bisnis mengajukan FPRD -> tetap wajib GM divisi dulu, BUKAN langsung HR
        $yosia = User::where('username', 'yosia.d')->first() ?? User::where('employee_id', '501018')->first();
        if ($yosia) {
            $yosia->forceFill(['skip_level2_approval' => true])->save();
            $yosiaSub = app(SubmissionService::class)->submit($yosia->fresh(), $fprd, [
                'departemen' => 'MKT',
                'jenis_pengeluaran' => 'ENTERTAIN',
                'kategori_biaya' => 'PROJECT',
                'tahap_dana' => ['PENGAJUAN'],
                'project_nomor_so' => 'SO-MKT-SEQ-01',
                'project_nominal' => '300000',
                'pengajuan_tanggal' => '16/12/2026',
                'pengajuan_nominal' => '300000',
                'pengajuan_rincian' => 'Uji berjenjang Yosia',
                'fprd_use_bod' => 'tidak',
            ], null, 'FPRD Yosia Berjenjang');

            $wahyuGm = User::where('username', 'wahyufirmansyah')->first()
                ?? User::where('division_id', $yosia->division_id)->whereHas('position', fn ($q) => $q->where('name', 'like', '%General Manager%'))->first();
            $this->assertNotNull($wahyuGm);

            $this->assertEquals([
                $wahyuGm->id,
                $this->hcm->id,
                $this->financeManager->id,
            ], $yosiaSub->approvals()->orderBy('step_order')->pluck('user_id')->all());

            // Sebelum GM menyetujui, HR TIDAK boleh melihat antrean dokumen ini
            $this->actingAs($this->hcm)
                ->get(route('verifier.index'))
                ->assertOk()
                ->assertSee('Tidak ada antrean pending');

            // GM melihat dokumen di foldernya
            $this->actingAs($wahyuGm)
                ->get(route('verifier.index', ['form_type_id' => $fprd->id]))
                ->assertOk()
                ->assertSee($yosiaSub->document_number);
        }

        // Staff mengajukan FPRD -> Manager (1) -> GM (2) -> HR (3) -> Finance (4)
        $staffSub = app(SubmissionService::class)->submit($this->employee, $fprd, [
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'ENTERTAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-STF-SEQ-01',
            'project_nominal' => '450000',
            'pengajuan_tanggal' => '16/12/2026',
            'pengajuan_nominal' => '450000',
            'pengajuan_rincian' => 'Uji berjenjang staff',
            'fprd_use_bod' => 'tidak',
        ], null, 'FPRD Staff Berjenjang');

        $this->assertEquals([
            $this->rahendra->id,
            $this->gmBisnis->id,
            $this->hcm->id,
            $this->financeManager->id,
        ], $staffSub->approvals()->orderBy('step_order')->pluck('user_id')->all());

        // Saat masih di Manager, GM maupun HR TIDAK melihat di antrean
        $this->actingAs($this->gmBisnis)->get(route('verifier.index'))->assertOk()->assertSee('Tidak ada antrean pending');
        $this->actingAs($this->hcm)->get(route('verifier.index'))->assertOk()->assertSee('Tidak ada antrean pending');

        // Setelah Manager ACC -> baru pindah ke GM, HR tetap kosong
        app(ApprovalService::class)->approve($staffSub->fresh(), $this->rahendra, 'OK Manager');
        $this->actingAs($this->gmBisnis)->get(route('verifier.index', ['form_type_id' => $fprd->id]))->assertOk()->assertSee($staffSub->document_number);
        $this->actingAs($this->hcm)->get(route('verifier.index'))->assertOk()->assertSee('Tidak ada antrean pending');

        // Verifier non-HR (Rahendra) pada riwayatnya TIDAK menampilkan kolom Download PDF khusus HR
        $this->actingAs($this->rahendra)
            ->get(route('verifier.history', ['form_type_id' => $fprd->id]))
            ->assertOk()
            ->assertDontSee('Download PDF');
    }

    public function test_fbap_dual_visibility_and_gm_bypass_workflow(): void
    {
        $fbap = FormType::where('code', 'FBAP')->firstOrFail();
        $submissionService = app(SubmissionService::class);

        $payload = [
            'tanggal_berita_acara' => '16/12/2026',
            'penyimpangan_berupa' => 'Deviasi pengiriman barang semen',
            'penyimpangan_karena' => 'Kapal sandar tertunda dan manajer sedang tugas luar',
            'seharusnya_sop' => 'Pengiriman mengikuti jadwal awal',
            'solusi' => 'Menggunakan armada cadangan',
        ];

        // Case 1: Staff submits FBAP -> appears in BOTH Manager and GM queues; Manager approving still waits for GM (cannot jump to BOD)
        $fbap1 = $submissionService->submit($this->employee, $fbap, $payload, null, 'FBAP Uji Dual & Manager First');

        $this->actingAs($this->rahendra)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertSee($fbap1->document_number);

        $this->actingAs($this->gmBisnis)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertSee($fbap1->document_number);

        $this->actingAs($this->bodEndang)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertDontSee($fbap1->document_number);

        $this->actingAs($this->rahendra)
            ->post(route('verifier.approve', $fbap1->id), ['notes' => 'Disetujui Manager'])
            ->assertRedirect();

        // Consume flash session before switching actor in the same test
        $this->actingAs($this->rahendra)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertSee('Persetujuan untuk dokumen #' . $fbap1->document_number);

        $this->actingAs($this->rahendra)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertDontSee($fbap1->document_number);

        $steps1 = $fbap1->approvals()->orderBy('step_order')->get();
        $this->assertEquals(FormApproval::STATUS_APPROVED, $steps1[0]->status);
        $this->assertEquals(FormApproval::STATUS_IN_REVIEW, $steps1[1]->status);
        $this->assertEquals(FormApproval::STATUS_PENDING, $steps1[2]->status);

        $this->actingAs($this->bodEndang)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertSee('Tidak ada antrean pending')
            ->assertDontSee($fbap1->document_number);

        // Case 2: Manager unavailable -> GM can bypass directly, marking Manager skipped and advancing to BOD
        $fbap2 = $submissionService->submit($this->employee, $fbap, $payload, null, 'FBAP Uji GM Bypass');

        $this->actingAs($this->gmBisnis)
            ->get(route('verifier.review', $fbap2->id))
            ->assertOk()
            ->assertSee('Wewenang Bypass General Manager');

        $this->actingAs($this->gmBisnis)
            ->post(route('verifier.approve', $fbap2->id), ['notes' => 'Bypass oleh GM karena Manager berhalangan'])
            ->assertRedirect();

        // Consume flash session before checking Manager & BOD queues
        $this->actingAs($this->gmBisnis)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertSee('Persetujuan untuk dokumen #' . $fbap2->document_number);

        $this->actingAs($this->gmBisnis)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertDontSee($fbap2->document_number);

        $steps2 = $fbap2->approvals()->orderBy('step_order')->get();
        $this->assertEquals(FormApproval::STATUS_SKIPPED, $steps2[0]->status);
        $this->assertEquals(FormApproval::STATUS_APPROVED, $steps2[1]->status);
        $this->assertEquals(FormApproval::STATUS_IN_REVIEW, $steps2[2]->status);

        $this->actingAs($this->rahendra)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertDontSee($fbap2->document_number);

        $this->actingAs($this->bodEndang)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertSee($fbap2->document_number);

        $pdfHtml = app(PdfService::class)->renderHtml($fbap2->fresh());
        $this->assertStringContainsString('[BYPASS GM]', $pdfHtml);
    }

    public function test_fbap_same_division_visibility_and_berita_penyimpangan_menu_for_all_employees(): void
    {
        $fbap = FormType::where('code', 'FBAP')->firstOrFail();
        $submissionService = app(SubmissionService::class);
        $bisnisPeer = User::where('username', 'diah.ks')->firstOrFail();

        $fatDiv = \App\Models\Division::where('code', 'DIV-FAT')->firstOrFail();
        $fatStaff1 = User::create([
            'employee_id' => 'FAT-PEER-01',
            'name' => 'Staf FAT Satu Uji',
            'username' => 'staf.fat1.uji',
            'email' => 'fat1.uji@sli.test',
            'password' => 'password123',
            'division_id' => $fatDiv->id,
            'position_id' => $this->employee->position_id,
            'is_active' => true,
        ]);
        $fatStaff1->assignRole('Employee');

        $fatStaff2 = User::create([
            'employee_id' => 'FAT-PEER-02',
            'name' => 'Staf FAT Dua Uji',
            'username' => 'staf.fat2.uji',
            'email' => 'fat2.uji@sli.test',
            'password' => 'password123',
            'division_id' => $fatDiv->id,
            'position_id' => $this->employee->position_id,
            'is_active' => true,
        ]);
        $fatStaff2->assignRole('Employee');

        $busSubmitted = $submissionService->submit($this->employee, $fbap, [
            'tanggal_berita_acara' => '16/12/2026',
            'penyimpangan_berupa' => 'Deviasi operasional bisnis',
            'penyimpangan_karena' => 'Kendala bongkar muat',
            'seharusnya_sop' => 'Bongkar muat sesuai target',
            'solusi' => 'Tambah shift gudang',
        ], null, 'FBAP Lintas Tim Bisnis');

        $busDraft = $submissionService->saveDraft($this->employee, $fbap, [
            'tanggal_berita_acara' => '16/12/2026',
            'penyimpangan_berupa' => 'Draft pribadi',
        ], null, 'Draft FBAP Pribadi');

        $fatSubmitted = $submissionService->submit($fatStaff1, $fbap, [
            'tanggal_berita_acara' => '16/12/2026',
            'penyimpangan_berupa' => 'Deviasi keterlambatan faktur pajak',
            'penyimpangan_karena' => 'Revisi data pelanggan',
            'seharusnya_sop' => 'Terbit hari yang sama',
            'solusi' => 'Terbit ulang faktur revisi',
        ], null, 'FBAP Divisi FAT');

        // Sidebar Berita Penyimpangan menu appears for all employees (Bisnis and FAT)
        $this->actingAs($bisnisPeer)
            ->get(route('submissions.deviations'))
            ->assertOk()
            ->assertSee('Berita Penyimpangan')
            ->assertSee($busSubmitted->document_number)
            ->assertDontSee($fatSubmitted->document_number);

        $this->actingAs($bisnisPeer)
            ->get(route('submissions.show', $busSubmitted->id))
            ->assertOk()
            ->assertSee($busSubmitted->document_number);

        $this->actingAs($bisnisPeer)
            ->get(route('submissions.show', $busDraft->id))
            ->assertStatus(403);

        $this->actingAs($bisnisPeer)
            ->get(route('submissions.show', $fatSubmitted->id))
            ->assertStatus(403);

        // Same-division FAT colleague sees FAT FBAP on Berita Penyimpangan, but not DIV-BUS FBAP
        $this->actingAs($fatStaff2)
            ->get(route('submissions.deviations'))
            ->assertOk()
            ->assertSee('Berita Penyimpangan')
            ->assertSee($fatSubmitted->document_number)
            ->assertDontSee($busSubmitted->document_number);

        $this->actingAs($fatStaff2)
            ->get(route('submissions.show', $fatSubmitted->id))
            ->assertOk()
            ->assertSee($fatSubmitted->document_number);

        $this->actingAs($fatStaff2)
            ->get(route('submissions.show', $busSubmitted->id))
            ->assertStatus(403);

        $this->actingAs($fatStaff2)
            ->get(route('submissions.pdf-stream', $busSubmitted->id))
            ->assertStatus(403);

        // HR sees ALL FBAP across divisions grouped into Division/Department folders
        $busDiv = \App\Models\Division::where('code', 'DIV-BUS')->firstOrFail();
        $hrDiv = \App\Models\Division::where('code', 'DIV-HC')->firstOrFail();
        $hrStaff = User::create([
            'employee_id' => 'HC-STAFF-01',
            'name' => 'Staf HR Uji',
            'username' => 'staf.hr.uji',
            'email' => 'hrstaff.uji@sli.test',
            'password' => 'password123',
            'division_id' => $hrDiv->id,
            'position_id' => $this->employee->position_id,
            'has_hc_access' => true,
            'is_active' => true,
        ]);
        $hrStaff->assignRole('Employee');

        $this->actingAs($hrStaff)
            ->get(route('submissions.deviations'))
            ->assertOk()
            ->assertSee('Folder Divisi / Departemen BA Penyimpangan (2 Divisi)')
            ->assertSee($busDiv->name)
            ->assertSee($fatDiv->name)
            ->assertDontSee($busSubmitted->document_number)
            ->assertDontSee($fatSubmitted->document_number);

        $this->actingAs($hrStaff)
            ->get(route('submissions.deviations', ['division_id' => $fatDiv->id]))
            ->assertOk()
            ->assertSee('Isi Folder: ' . $fatDiv->name)
            ->assertSee($fatSubmitted->document_number)
            ->assertDontSee($busSubmitted->document_number);

        $this->actingAs($hrStaff)
            ->get(route('submissions.show', $busSubmitted->id))
            ->assertOk()
            ->assertSee($busSubmitted->document_number);

        $this->actingAs($this->hcm)
            ->get(route('submissions.deviations', ['division_id' => $busDiv->id]))
            ->assertOk()
            ->assertSee($busSubmitted->document_number)
            ->assertDontSee($fatSubmitted->document_number);
    }

    public function test_fbap_allows_pdf_download_before_approval_with_draft_watermark_and_routes_to_all_bods(): void
    {
        $fbap = FormType::where('code', 'FBAP')->firstOrFail();
        $submissionService = app(SubmissionService::class);
        $bodAntoni = User::where('username', 'antonidavid')->firstOrFail();
        $bodWiwien = User::where('username', 'wiwienindarto')->firstOrFail();

        $submission = $submissionService->submit($this->employee, $fbap, [
            'tanggal_berita_acara' => '16/12/2026',
            'penyimpangan_berupa' => 'Deviasi uji download PDF draft',
            'penyimpangan_karena' => 'Masih menunggu approval BOD',
            'seharusnya_sop' => 'Menunggu ACC final',
            'solusi' => 'Unduh draft terlebih dahulu dengan watermark DRAFT',
        ], null, 'FBAP Uji PDF Draft & All BOD');

        // 1. Before approval: Download PDF (Draft) available on show & deviations with DRAFT watermark,
        //    but Send-to-HC MUST NOT be available or allowed yet while not completed
        $this->actingAs($this->employee)
            ->get(route('submissions.show', $submission->id))
            ->assertOk()
            ->assertSee('Download PDF (Draft)')
            ->assertDontSee('Kirim Konfirmasi ke HC');

        $this->actingAs($this->employee)
            ->post(route('submissions.send-to-hc', $submission->id), ['sender_notes' => 'Tidak boleh sebelum selesai'])
            ->assertRedirect(route('submissions.show', $submission->id))
            ->assertSessionHas('error');
        $this->assertNull($submission->fresh()->hcConfirmation);

        $this->actingAs($this->employee)
            ->get(route('submissions.deviations'))
            ->assertOk()
            ->assertSee('PDF Draft');

        $draftHtml = app(PdfService::class)->renderHtml($submission->fresh());
        $this->assertStringContainsString('fbap-draft-watermark', $draftHtml);
        $this->assertStringContainsString('>DRAFT</div>', $draftHtml);
        $this->assertEquals(3, $this->countBodMenungguInFbapHtml($draftHtml));

        $draftPdfResp = $this->actingAs($this->employee)
            ->get(route('submissions.pdf', $submission->id))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', $draftPdfResp->getContent());

        // HR can already view FBAP before BOD approves, but MUST NOT get Approve button until BOD approves
        $this->actingAs($this->hcm)
            ->get(route('verifier.review', $submission->id))
            ->assertOk()
            ->assertDontSee('Setujui Dokumen');

        // 2. GM approves (bypassing Manager) -> enters ALL 3 BOD queues simultaneously (still NOT HR's turn to approve)
        app(ApprovalService::class)->approve($submission->fresh(), $this->gmBisnis, 'GM menyetujui');

        $this->actingAs($this->hcm)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertDontSee($submission->document_number);

        foreach ([$bodAntoni, $bodWiwien, $this->bodEndang] as $bod) {
            $this->actingAs($bod)
                ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
                ->assertOk()
                ->assertSee($submission->document_number);
        }

        // 3. Any ONE BOD (Wiwien Indarto, NOT only Endang Hartanti) approves -> moves to HR final approval
        $this->actingAs($bodWiwien)
            ->get(route('verifier.review', $submission->id))
            ->assertOk()
            ->assertSee('Setujui Dokumen');

        $this->actingAs($bodWiwien)
            ->post(route('verifier.approve', $submission->id), ['notes' => 'Disetujui oleh Komisaris (Wiwien)'])
            ->assertRedirect();

        // Consume flash alert on the redirect target before checking other actors' queues
        $this->actingAs($bodWiwien)->get(route('verifier.index'))->assertOk();

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_IN_REVIEW, $submission->status);

        // Other BOD queues no longer show document, and now HR has Approve option
        $this->actingAs($bodAntoni)
            ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
            ->assertOk()
            ->assertDontSee($submission->document_number);

        $this->actingAs($this->hcm)
            ->get(route('verifier.review', $submission->id))
            ->assertOk()
            ->assertSee('Setujui Dokumen');

        $this->actingAs($this->hcm)
            ->post(route('verifier.approve', $submission->id), ['notes' => 'Final HR ACC'])
            ->assertRedirect();

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);

        // 4. After completion: DRAFT watermark disappears, HR & BOD stamps appear, and official PDF appears,
        //    but FBAP NEVER uses Send-to-HC even when completed (nor when void)
        $finalHtml = app(PdfService::class)->renderHtml($submission->fresh());
        $this->assertStringNotContainsString('fbap-draft-watermark', $finalHtml);
        $this->assertStringContainsString('[VERIFIKASI VALID]', $finalHtml);
        $this->assertStringContainsString($this->hcm->name, $finalHtml);
        $this->assertStringContainsString('Mengetahui,<br>HR', $finalHtml);
        $this->assertStringContainsString('fbap-hr-separate-box', $finalHtml);
        $this->assertStringNotContainsString('colspan="4"', $finalHtml);

        $this->actingAs($this->employee)
            ->get(route('submissions.show', $submission->id))
            ->assertOk()
            ->assertSee('Unduh PDF Resmi')
            ->assertDontSee('Kirim Konfirmasi ke HC');

        $this->actingAs($this->employee)
            ->post(route('submissions.send-to-hc', $submission->id), ['sender_notes' => 'BAP tidak ke HC'])
            ->assertRedirect(route('submissions.show', $submission->id))
            ->assertSessionHas('error');
        $this->assertNull($submission->fresh()->hcConfirmation);

        // Admin monitoring never shows "Kirim ke HC" for FBAP or void/in_review submissions
        $admin = User::role('Super Administrator')->firstOrFail();
        $voidFpi = $submissionService->submit($this->employee, FormType::where('code', 'FPI')->firstOrFail(), [
            'jenis_izin' => 'Keperluan Pribadi',
            'tanggal_mulai' => '16/12/2026',
            'tanggal_selesai' => '16/12/2026',
            'jumlah_hari' => '1',
            'pegawai_pengganti' => User::where('username', 'diah.ks')->firstOrFail()->id,
            'alasan_izin' => 'Uji void tidak ke HC',
        ], null, 'FPI Uji Void Tidak Ke HC');
        $voidFpi->update(['status' => FormSubmission::STATUS_VOID]);

        $this->actingAs($admin)
            ->get(route('admin.monitoring.submissions'))
            ->assertOk()
            ->assertSee($submission->document_number)
            ->assertSee($voidFpi->document_number)
            ->assertDontSee('Kirim ke HC');

        $this->actingAs($this->employee)
            ->post(route('submissions.send-to-hc', $voidFpi->id), ['sender_notes' => 'Void tidak boleh ke HC'])
            ->assertRedirect(route('submissions.show', $voidFpi->id))
            ->assertSessionHas('error');
        $this->assertNull($voidFpi->fresh()->hcConfirmation);
    }

    public function test_fprd_hr_realisasi_can_optionally_route_to_chosen_bod_before_finance_when_nominal_exceeds_pengajuan(): void
    {
        $fprd = FormType::where('code', 'FPRD')->firstOrFail();
        $bodAntoni = User::where('username', 'antonidavid')->firstOrFail();

        $submission = app(SubmissionService::class)->submit($this->employee, $fprd, [
            'departemen' => 'BIS',
            'jenis_pengeluaran' => 'LAIN-LAIN',
            'kategori_biaya' => 'PROJECT',
            'tahap_dana' => ['PENGAJUAN'],
            'project_nomor_so' => 'SO-REAL-BOD-01',
            'project_nama' => 'Proyek Uji Realisasi Lebih Besar',
            'project_keperluan' => 'Biaya tak terduga pelabuhan',
            'project_lokasi' => 'Merauke',
            'project_nominal' => '500000',
            'pengajuan_tanggal' => '16/12/2026',
            'pengajuan_nominal' => '500000',
            'pengajuan_rincian' => 'Pengajuan awal 500rb',
            'fprd_use_bod' => 'tidak',
        ], null, 'FPRD Uji Realisasi Optional BOD');

        $approvalService = app(ApprovalService::class);
        $approvalService->approve($submission->fresh(), $this->rahendra, 'Manager ok');
        $approvalService->approve($submission->fresh(), $this->gmBisnis, 'GM ok');
        $approvalService->approve($submission->fresh(), $this->hcm, 'HR Pengajuan ok');
        $approvalService->approve($submission->fresh(), $this->financeManager, 'Finance Pengajuan ok');

        $submission->refresh();
        $this->assertTrue($submission->isFprdAwaitingHrRealisasi());

        // HR opens review & sees comparison Pengajuan vs Realisasi + optional BOD chooser
        $this->actingAs($this->hcm)
            ->get(route('verifier.review', $submission->id))
            ->assertOk()
            ->assertSee('Persetujuan BOD atas Realisasi (Opsional)')
            ->assertSee($bodAntoni->name);

        // Attempting to bypass BOD when Realisasi (900.000) > Pengajuan (500.000) fails cleanly
        $this->actingAs($this->hcm)
            ->from(route('verifier.review', $submission->id))
            ->post(route('verifier.fprd-realisasi.update', $submission->id), [
                'action_mode' => 'send_to_finance',
                'realisasi_tanggal' => '2026-12-16',
                'realisasi_nominal' => '900000',
                'realisasi_rincian' => 'Penambahan biaya sandar kapal menjadi 900rb',
                'realisasi_use_bod' => 'tidak',
            ])
            ->assertSessionHasErrors('realisasi_use_bod');

        // Choosing BOD without filling Alasan Penyerahan ke BOD also fails cleanly
        $this->actingAs($this->hcm)
            ->from(route('verifier.review', $submission->id))
            ->post(route('verifier.fprd-realisasi.update', $submission->id), [
                'action_mode' => 'send_to_finance',
                'realisasi_tanggal' => '2026-12-16',
                'realisasi_nominal' => '900000',
                'realisasi_rincian' => 'Penambahan biaya sandar kapal menjadi 900rb',
                'realisasi_use_bod' => 'ya',
                'realisasi_bod_user_ids' => [$bodAntoni->id],
                'realisasi_bod_reason' => '',
            ])
            ->assertSessionHasErrors('realisasi_bod_reason');

        // HR fills Realisasi (900.000 > Pengajuan 500.000), selects Antoni David & fills Alasan -> submits to BOD
        $this->actingAs($this->hcm)
            ->post(route('verifier.fprd-realisasi.update', $submission->id), [
                'action_mode' => 'send_to_finance',
                'realisasi_tanggal' => '2026-12-16',
                'realisasi_nominal' => '900000',
                'realisasi_rincian' => 'Penambahan biaya sandar kapal menjadi 900rb',
                'realisasi_use_bod' => 'ya',
                'realisasi_bod_user_ids' => [$bodAntoni->id],
                'realisasi_bod_reason' => 'Tambahan biaya demurrage kapal akibat cuaca',
                'hr_realisasi_notes' => 'Mohon ACC BOD dulu',
            ])
            ->assertRedirect(route('verifier.index'));

        // Consume flash alert on the redirect target before checking Finance Manager queue
        $this->actingAs($this->hcm)->get(route('verifier.index'))->assertOk();

        $submission->refresh();
        // Next turn MUST be Antoni David (BOD), NOT Finance Manager yet!
        $current = $submission->currentApproval;
        $this->assertNotNull($current);
        $this->assertEquals($bodAntoni->id, $current->user_id);
        $this->assertStringContainsString('BOD', $current->step_name);

        // Finance Manager does NOT see it in queue yet
        $this->actingAs($this->financeManager)
            ->get(route('verifier.index', ['form_type_id' => $fprd->id]))
            ->assertOk()
            ->assertDontSee($submission->document_number);

        // Antoni David approves -> routes to Finance Manager -> Finance approves -> Completed
        $approvalService->approve($submission->fresh(), $bodAntoni, 'BOD setuju kenaikan realisasi');

        $submission = $submission->fresh();
        $this->assertEquals($this->financeManager->id, $submission->currentApproval?->user_id);

        $approvalService->approve($submission->fresh(), $this->financeManager, 'Finance Realisasi Final OK');
        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);

        // PDF shows 3-column Realisasi signature box: HC Manager | BOD (Direksi) | Finance Manager + reason
        $pdfHtml = app(PdfService::class)->renderHtml($submission);
        $this->assertStringContainsString('BOD (Direksi)', $pdfHtml);
        $this->assertStringContainsString('HC Manager', $pdfHtml);
        $this->assertStringContainsString('Finance Manager', $pdfHtml);
        $this->assertStringContainsString($bodAntoni->name, $pdfHtml);
        $this->assertStringContainsString('Tambahan biaya demurrage kapal akibat cuaca', $pdfHtml);
    }

    public function test_fbap_backfill_migration_expands_legacy_single_bod_and_renders_all_menunggu(): void
    {
        $fbap = FormType::where('code', 'FBAP')->firstOrFail();
        $bodAntoni = User::where('username', 'antonidavid')->firstOrFail();
        $bodWiwien = User::where('username', 'wiwienindarto')->firstOrFail();

        $submission = app(SubmissionService::class)->submit($this->employee, $fbap, [
            'tanggal_berita_acara' => '16/12/2026',
            'penyimpangan_berupa' => 'Legacy single-BOD FBAP',
            'penyimpangan_karena' => 'Dibuat sebelum update all-BOD',
            'seharusnya_sop' => 'Backfill menambahkan Antoni, Wiwien, dan HR',
            'solusi' => 'Semua 3 BOD menunggu dan salah 1 acc lanjut HR',
        ], null, 'FBAP Legacy Backfill');

        // Simulate legacy approval rows: Manager (approved), GM (approved), Endang ONLY (in_review), no Antoni/Wiwien/HR
        $submission->approvals()->delete();
        $submission->approvals()->create([
            'step_order' => 1,
            'step_name' => 'Persetujuan Manager',
            'user_id' => $this->rahendra->id,
            'verifier_name' => $this->rahendra->name,
            'verifier_employee_id' => $this->rahendra->employee_id ?? 'N/A',
            'verifier_position' => $this->rahendra->position?->name ?? 'Manager',
            'verifier_division' => $this->rahendra->division?->name ?? 'Bisnis',
            'status' => 'approved',
            'acted_at' => now()->subHour(),
        ]);
        $submission->approvals()->create([
            'step_order' => 2,
            'step_name' => 'Persetujuan GM',
            'user_id' => $this->gmBisnis->id,
            'verifier_name' => $this->gmBisnis->name,
            'verifier_employee_id' => $this->gmBisnis->employee_id ?? 'N/A',
            'verifier_position' => $this->gmBisnis->position?->name ?? 'General Manager',
            'verifier_division' => $this->gmBisnis->division?->name ?? 'Bisnis',
            'status' => 'approved',
            'acted_at' => now()->subMinutes(30),
        ]);
        $submission->approvals()->create([
            'step_order' => 3,
            'step_name' => 'Menyetujui BOD',
            'user_id' => $this->bodEndang->id,
            'verifier_name' => $this->bodEndang->name,
            'verifier_employee_id' => $this->bodEndang->employee_id ?? 'N/A',
            'verifier_position' => $this->bodEndang->position?->name ?? 'Direktur',
            'verifier_division' => $this->bodEndang->division?->name ?? 'Direksi & Dewan Komisaris',
            'status' => 'in_review',
        ]);
        $submission->update([
            'status' => FormSubmission::STATUS_IN_REVIEW,
            'current_step_order' => 3,
            'total_steps' => 3,
        ]);

        // Even before backfill runs, PDF shows [Menunggu] across all 3 BOD slots (no blank Antoni/Wiwien)
        $legacyHtml = app(PdfService::class)->renderHtml($submission->fresh());
        $this->assertEquals(3, $this->countBodMenungguInFbapHtml($legacyHtml));

        // Run backfill migration
        $migration = require base_path('database/migrations/2026_12_16_160000_backfill_fbap_all_bod_and_hr_steps.php');
        $migration->up();

        $submission->refresh();
        $bodSteps = $submission->approvals()->whereIn('user_id', [$bodAntoni->id, $bodWiwien->id, $this->bodEndang->id])->get();
        $this->assertCount(3, $bodSteps);
        $this->assertTrue($bodSteps->every(fn ($step) => $step->status === 'in_review'));
        $this->assertNotNull($submission->approvals()->where('user_id', $this->hcm->id)->first());

        // Antoni, Wiwien, and Endang all see it in their pending queues
        foreach ([$bodAntoni, $bodWiwien, $this->bodEndang] as $bod) {
            $this->actingAs($bod)
                ->get(route('verifier.index', ['form_type_id' => $fbap->id]))
                ->assertOk()
                ->assertSee($submission->document_number);
        }

        // Antoni approves -> Wiwien & Endang skipped, immediately advances to HR Manager
        app(ApprovalService::class)->approve($submission->fresh(), $bodAntoni, 'ACC Antoni');

        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_IN_REVIEW, $submission->status);
        $this->assertEquals($this->hcm->id, $submission->currentApproval?->user_id);

        app(ApprovalService::class)->approve($submission->fresh(), $this->hcm, 'ACC HR Final');
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->fresh()->status);
    }

    private function countBodMenungguInFbapHtml(string $html): int
    {
        if (preg_match('/\( Antoni David \).*?\( Endang Hartanti \)/s', $html, $matches) !== 1) {
            return 0;
        }

        // Match the enclosing nested BOD table around the three BOD name blocks
        $pos = strpos($html, '( Antoni David )');
        $tableStart = strrpos(substr($html, 0, $pos), '<table');
        $tableEnd = strpos($html, '</table>', $pos);
        $bodTable = substr($html, $tableStart, $tableEnd - $tableStart + 8);

        return substr_count($bodTable, '[Menunggu]');
    }

    public function test_fbpd_comprehensive_revision_rules_dynamic_workflow_and_hr_edit_stage(): void
    {
        $fbpd = FormType::where('code', 'FBPD')->firstOrFail();
        $submissionService = app(SubmissionService::class);
        $approvalService = app(ApprovalService::class);

        // 1. Penginapan "Lainnya" & Ketentuan checkbox wajib diisi saat submit
        try {
            $submissionService->submit($this->employee, $fbpd, [
                'wilayah_dinas' => 'dalam_negeri',
                'tempat_tujuan' => 'Merauke',
                'uraian_tugas' => 'Kunjungan Klien',
                'tanggal_berangkat' => '20/12/2026',
                'tanggal_kembali' => '22/12/2026',
                'transportasi' => ['pesawat'],
                'penginapan' => ['lainnya'],
                'penginapan_lainnya' => '',
                'persetujuan_ketentuan_fbpd_required' => '1',
            ]);
            $this->fail('Seharusnya gagal jika penginapan_lainnya kosong.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('penginapan lain-lain', strtolower($e->getMessage()));
        }

        // 2. Submit lengkap oleh Staff/Employee (memiliki Manager -> GM -> HR)
        $deptManager = User::where('division_id', $this->employee->division_id)
            ->where('id', '!=', $this->employee->id)
            ->where('is_active', true)
            ->whereHas('position', fn ($q) => $q->where('name', 'like', '%Manager%')->where('name', 'not like', '%General Manager%'))
            ->first();
        if ($deptManager) {
            $this->employee->update(['manager_id' => $deptManager->id]);
        }

        $subStaff = $submissionService->submit($this->employee->fresh(), $fbpd, [
            'wilayah_dinas' => 'dalam_negeri',
            'tempat_tujuan' => 'Merauke',
            'uraian_tugas' => 'Inspeksi Gudang',
            'tanggal_berangkat' => '20/12/2026',
            'tanggal_kembali' => '21/12/2026',
            'transportasi' => ['pesawat', 'lainnya'],
            'transportasi_lainnya' => 'Kapal Cepat',
            'penginapan' => ['lainnya'],
            'penginapan_lainnya' => 'Guest House SLI',
            'hari_uang_makan' => '2',
            'tarif_uang_makan' => '100000',
            'hari_uang_transport' => '2',
            'tarif_uang_transport' => '50000',
            'nominal_pembayaran_dimuka' => '500000',
            'keterangan_pembayaran_dimuka' => 'Kas awal perdin',
            'biaya_lain_lain' => [
                ['nama_biaya' => 'Tiket Pesawat', 'nominal' => '2000000', 'keterangan' => 'PP Surabaya-Merauke'],
            ],
            'nominal_reimbursement' => '250000',
            'keterangan_reimbursement' => 'Biaya taksi bandara',
            'persetujuan_ketentuan_fbpd' => ['setuju'],
            'persetujuan_ketentuan_fbpd_required' => '1',
        ], null, 'FBPD Uji Lengkap');

        // Total = (2*100k) + (2*50k) + 500k + 2000k + 250k = 3.050.000
        $this->assertEquals('3050000', $subStaff->getValue('total_biaya_dinas'));

        // Cek urutan approval Staff -> Manager -> GM -> HR (3 steps + Karyawan = 4 kolom TTD PDF)
        $steps = $subStaff->approvals()->orderBy('step_order')->get();
        $this->assertCount(3, $steps);
        $this->assertStringContainsString('Manager', (string) $steps[0]->step_name);
        $this->assertStringContainsString('General Manager', (string) $steps[1]->step_name);
        $this->assertStringContainsString('HR', (string) $steps[2]->step_name);

        $pendingPdfHtml = app(PdfService::class)->renderHtml($subStaff->fresh());
        $this->assertStringContainsString('>Karyawan<', $pendingPdfHtml);
        $this->assertStringContainsString('>Manager<', $pendingPdfHtml);
        $this->assertStringContainsString('>General Manager<', $pendingPdfHtml);
        $this->assertStringContainsString('>Human Capital Manager<', $pendingPdfHtml);
        $this->assertStringContainsString('[Menunggu]', $pendingPdfHtml);

        // HR belum boleh edit sebelum tahap HR
        $this->assertFalse($subStaff->fresh()->canEditFbpdByHr($this->hcm));
        $this->actingAs($this->hcm)
            ->post(route('verifier.fbpd.update', $subStaff->id), [
                'tempat_tujuan' => 'Bypass',
                'uraian_tugas' => 'Bypass',
            ])
            ->assertForbidden();

        // Approve semua tahap sebelum HR
        foreach ($steps->slice(0, -1) as $st) {
            $approver = User::findOrFail($st->user_id);
            $approvalService->approve($subStaff->fresh(), $approver, 'OK ' . $st->step_name);
        }

        // Sekarang berada di tahap HR -> status detail = Menunggu Pemeriksaan HR, dan HR boleh edit
        $subAtHr = $subStaff->fresh();
        $this->assertEquals('Menunggu Pemeriksaan HR', $subAtHr->getDetailedStatusLabel());
        $this->assertTrue($subAtHr->canEditFbpdByHr($this->hcm));

        // HR mengedit nominal & menyelesaikan dokumen
        $this->actingAs($this->hcm)->post(route('verifier.fbpd.update', $subAtHr->id), [
            'tempat_tujuan' => 'Merauke (Koreksi HR)',
            'uraian_tugas' => 'Inspeksi Gudang & Audit',
            'hari_uang_makan' => '2',
            'tarif_uang_makan' => '150000',
            'hari_uang_transport' => '2',
            'tarif_uang_transport' => '50000',
            'nominal_pembayaran_dimuka' => '500000',
            'keterangan_pembayaran_dimuka' => 'Kas awal perdin',
            'biaya_lain_lain' => [
                ['nama_biaya' => 'Tiket Pesawat', 'nominal' => '2200000', 'keterangan' => 'Tiket revisi'],
            ],
            'nominal_reimbursement' => '300000',
            'keterangan_reimbursement' => 'Taksi bandara (disesuaikan HR)',
            'hr_edit_notes' => 'Penyesuaian tarif makan & tiket oleh HR',
            'action_mode' => 'save_and_approve',
        ])->assertRedirect(route('verifier.index'));

        $completedFbpd = $subStaff->fresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $completedFbpd->status);
        // Total baru = 300k + 100k + 500k + 2200k + 300k = 3.400.000
        $this->assertEquals('3400000', $completedFbpd->getValue('total_biaya_dinas'));
        $this->assertDatabaseHas('approval_histories', [
            'form_submission_id' => $completedFbpd->id,
            'action' => 'HR_EDIT_FBPD',
        ]);

        // PDF berisi Ketentuan & Kewajiban Karyawan, penginapan lainnya, Catatan di atas Tanda Tangan
        $pdfHtml = app(PdfService::class)->renderHtml($completedFbpd);
        $this->assertStringContainsString('KETENTUAN &amp; KEWAJIBAN KARYAWAN', $pdfHtml);
        $this->assertStringContainsString('WAJIB melampirkan ITINERARY PERDIN', $pdfHtml);
        $this->assertStringContainsString('Guest House SLI', $pdfHtml);
        $posCatatan = strpos($pdfHtml, 'Catatan');
        $posTtd = strpos($pdfHtml, 'Surabaya,');
        $this->assertNotFalse($posCatatan);
        $this->assertNotFalse($posTtd);
        $this->assertLessThan($posTtd, $posCatatan);

        // 3. Alur dinamis: Manager -> GM -> HR; GM -> BOD -> HR
        if ($deptManager) {
            $subManager = $submissionService->submit($deptManager, $fbpd, [
                'wilayah_dinas' => 'dalam_negeri',
                'tempat_tujuan' => 'Jakarta',
                'uraian_tugas' => 'Meeting Partner',
                'tanggal_berangkat' => '22/12/2026',
                'tanggal_kembali' => '23/12/2026',
                'transportasi' => ['pesawat'],
                'penginapan' => ['hotel'],
                'persetujuan_ketentuan_fbpd' => ['setuju'],
                'persetujuan_ketentuan_fbpd_required' => '1',
            ], null, 'FBPD Manager');
            $mgrSteps = $subManager->approvals()->orderBy('step_order')->pluck('step_name')->all();
            $this->assertCount(2, $mgrSteps);
            $this->assertStringContainsString('General Manager', $mgrSteps[0]);
            $this->assertStringContainsString('HR', $mgrSteps[1]);
        }

        $gmUser = User::whereHas('position', fn ($q) => $q->where('name', 'like', '%General Manager%'))
            ->where('is_active', true)
            ->first();
        if ($gmUser) {
            $subGm = $submissionService->submit($gmUser, $fbpd, [
                'wilayah_dinas' => 'dalam_negeri',
                'tempat_tujuan' => 'Makassar',
                'uraian_tugas' => 'Kunjungan Operasional GM',
                'tanggal_berangkat' => '24/12/2026',
                'tanggal_kembali' => '25/12/2026',
                'transportasi' => ['pesawat'],
                'penginapan' => ['hotel'],
                'persetujuan_ketentuan_fbpd' => ['setuju'],
                'persetujuan_ketentuan_fbpd_required' => '1',
            ], null, 'FBPD GM');
            $gmSteps = $subGm->approvals()->orderBy('step_order')->pluck('step_name')->all();
            $this->assertCount(2, $gmSteps);
            $this->assertStringContainsString('BOD', $gmSteps[0]);
            $this->assertStringContainsString('HR', $gmSteps[1]);
        }
    }

    public function test_hr_can_add_and_update_notes_on_fpi_before_and_after_approval(): void
    {
        $fpi = FormType::where('code', 'FPI')->firstOrFail();
        $pengganti = User::where('division_id', $this->employee->division_id)
            ->where('id', '!=', $this->employee->id)
            ->where('is_active', true)
            ->firstOrFail();

        $submission = app(SubmissionService::class)->submit($this->employee, $fpi, [
            'jenis_izin' => 'keperluan_pribadi',
            'tanggal_mulai' => '21/12/2026',
            'tanggal_selesai' => '21/12/2026',
            'jumlah_hari' => '1',
            'pegawai_pengganti' => (string) $pengganti->id,
            'no_telepon' => '081234567890',
            'alasan_izin' => 'Urusan keluarga',
        ], null, 'FPI Uji Catatan HR');

        // Non-HR employee cannot post HR notes
        $this->actingAs($this->employee)
            ->post(route('verifier.fpi-notes.update', $submission->id), ['hr_notes' => 'Coba bypass'])
            ->assertForbidden();

        // Approve all steps first (simulate HR forgot to add note during approval)
        foreach ($submission->approvals()->orderBy('step_order')->get() as $step) {
            app(ApprovalService::class)->approve($submission->fresh(), User::findOrFail($step->user_id), null);
        }
        $submission->refresh();
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $submission->status);

        // HR sees Catatan HR form on show page and saves note after completion
        $this->actingAs($this->hcm)
            ->get(route('submissions.show', $submission->id))
            ->assertOk()
            ->assertSee('Catatan HR untuk Form Pengajuan Izin');

        $this->actingAs($this->hcm)
            ->post(route('verifier.fpi-notes.update', $submission->id), [
                'hr_notes' => 'Disetujui potong gaji 1 hari kerja sesuai kebijakan HR.',
            ])
            ->assertRedirect();

        $pdfHtml = app(PdfService::class)->renderHtml($submission->fresh());
        $this->assertStringContainsString('Disetujui potong gaji 1 hari kerja sesuai kebijakan HR.', $pdfHtml);
    }

    public function test_hr_can_edit_all_fields_of_forms_at_hr_stage_for_staff_manager_and_bod_without_altering_owner_or_approvals(): void
    {
        $submissionService = app(SubmissionService::class);
        $approvalService = app(ApprovalService::class);
        $fbpd = FormType::where('code', 'FBPD')->firstOrFail();

        // 1. Karyawan/Staff submits FBPD (Manager -> GM -> HR)
        $deptManager = User::where('division_id', $this->employee->division_id)
            ->where('id', '!=', $this->employee->id)
            ->where('is_active', true)
            ->whereHas('position', fn ($q) => $q->where('name', 'like', '%Manager%')->where('name', 'not like', '%General Manager%'))
            ->first();
        if ($deptManager) {
            $this->employee->update(['manager_id' => $deptManager->id]);
        }

        $staffSub = $submissionService->submit($this->employee->fresh(), $fbpd, [
            'wilayah_dinas' => 'dalam_negeri',
            'tempat_tujuan' => 'Surabaya',
            'uraian_tugas' => 'Kunjungan awal',
            'tanggal_berangkat' => '20/12/2026',
            'tanggal_kembali' => '21/12/2026',
            'transportasi' => ['pesawat'],
            'penginapan' => ['hotel'],
            'hari_uang_makan' => '2',
            'tarif_uang_makan' => '100000',
            'persetujuan_ketentuan_fbpd' => ['setuju'],
            'persetujuan_ketentuan_fbpd_required' => '1',
        ], null, 'FBPD Staff HR Edit Test');

        // Before HR stage: HR cannot edit
        $this->assertFalse($staffSub->fresh()->canBeEditedByHrAtHrStage($this->hcm));
        $this->actingAs($this->hcm)
            ->get(route('submissions.show', $staffSub->id))
            ->assertOk()
            ->assertDontSee('Edit Formulir (HR)');
        $this->actingAs($this->hcm)
            ->put(route('submissions.hr-update', $staffSub->id), [
                'submission_title' => 'Bypass',
                'tempat_tujuan' => 'Bypass',
                'uraian_tugas' => 'Bypass',
            ])
            ->assertForbidden();

        // Advance all approvals before HR
        $staffSteps = $staffSub->approvals()->orderBy('step_order')->get();
        foreach ($staffSteps->slice(0, -1) as $st) {
            $approvalService->approve($staffSub->fresh(), User::findOrFail($st->user_id), 'OK ' . $st->step_name);
        }

        // Now at HR stage -> HR sees Edit button in inbox, review, show, and can edit all fields
        $staffAtHr = $staffSub->fresh();
        $this->assertTrue($staffAtHr->canBeEditedByHrAtHrStage($this->hcm));
        $this->actingAs($this->hcm)
            ->get(route('verifier.index', ['form_type_id' => $fbpd->id]))
            ->assertOk()
            ->assertSee($staffAtHr->document_number);
        $this->actingAs($this->hcm)
            ->get(route('verifier.review', $staffAtHr->id))
            ->assertOk()
            ->assertSee('Edit Formulir (HR)');
        $this->actingAs($this->hcm)
            ->get(route('submissions.edit', $staffAtHr->id))
            ->assertOk()
            ->assertSee('Simpan Perubahan (HR)')
            ->assertSee($this->employee->name);

        $this->actingAs($this->hcm)
            ->put(route('submissions.hr-update', $staffAtHr->id), [
                'submission_title' => 'FBPD Staff Diedit HR',
                'wilayah_dinas' => 'luar_negeri',
                'tempat_tujuan' => 'Singapura (Edit HR)',
                'uraian_tugas' => 'Audit Cabang Internasional',
                'tanggal_berangkat' => '22/12/2026',
                'tanggal_kembali' => '24/12/2026',
                'transportasi' => ['pesawat'],
                'penginapan' => ['hotel'],
                'hari_uang_makan' => '3',
                'tarif_uang_makan' => '200000',
                'persetujuan_ketentuan_fbpd' => ['setuju'],
                'return_to' => 'review',
            ])
            ->assertRedirect(route('verifier.review', $staffAtHr->id));

        $updatedStaff = $staffAtHr->fresh();
        $this->assertEquals('FBPD Staff Diedit HR', $updatedStaff->title);
        $this->assertEquals('Singapura (Edit HR)', $updatedStaff->getValue('tempat_tujuan'));
        $this->assertEquals('600000', $updatedStaff->getValue('total_uang_makan'));
        $this->assertEquals($this->employee->id, $updatedStaff->user_id);
        $this->assertEquals($this->employee->name, $updatedStaff->submitter_name);
        $this->assertEquals($staffSteps->count() - 1, $updatedStaff->approved_steps_count);

        // 2. Manager submits FBPD -> advance GM -> HR edits all fields
        if ($deptManager) {
            $mgrSub = $submissionService->submit($deptManager, $fbpd, [
                'wilayah_dinas' => 'dalam_negeri',
                'tempat_tujuan' => 'Bandung',
                'uraian_tugas' => 'Visit vendor',
                'tanggal_berangkat' => '25/12/2026',
                'tanggal_kembali' => '25/12/2026',
                'transportasi' => ['kereta'],
                'penginapan' => ['hotel'],
                'persetujuan_ketentuan_fbpd' => ['setuju'],
                'persetujuan_ketentuan_fbpd_required' => '1',
            ], null, 'FBPD Manager');
            $mgrSteps = $mgrSub->approvals()->orderBy('step_order')->get();
            foreach ($mgrSteps->slice(0, -1) as $st) {
                $approvalService->approve($mgrSub->fresh(), User::findOrFail($st->user_id), 'OK');
            }
            $this->assertTrue($mgrSub->fresh()->canBeEditedByHrAtHrStage($this->hcm));
            $this->actingAs($this->hcm)
                ->put(route('submissions.hr-update', $mgrSub->id), [
                    'submission_title' => 'FBPD Manager Diedit HR',
                    'wilayah_dinas' => 'dalam_negeri',
                    'tempat_tujuan' => 'Jakarta (Edit HR)',
                    'uraian_tugas' => 'Meeting Vendor Utama',
                    'tanggal_berangkat' => '25/12/2026',
                    'tanggal_kembali' => '26/12/2026',
                    'transportasi' => ['kereta'],
                    'penginapan' => ['hotel'],
                    'persetujuan_ketentuan_fbpd' => ['setuju'],
                ])
                ->assertRedirect(route('verifier.review', $mgrSub->id));
            $this->assertEquals('Jakarta (Edit HR)', $mgrSub->fresh()->getValue('tempat_tujuan'));
            $this->assertEquals($deptManager->id, $mgrSub->fresh()->user_id);
        }

        // 3. BOD submits FBPD -> goes directly to HR -> HR immediately has edit access
        $bodSub = $submissionService->submit($this->bodEndang, $fbpd, [
            'wilayah_dinas' => 'dalam_negeri',
            'tempat_tujuan' => 'Bali',
            'uraian_tugas' => 'Rapat Direksi',
            'tanggal_berangkat' => '27/12/2026',
            'tanggal_kembali' => '28/12/2026',
            'transportasi' => ['pesawat'],
            'penginapan' => ['hotel'],
            'persetujuan_ketentuan_fbpd' => ['setuju'],
            'persetujuan_ketentuan_fbpd_required' => '1',
        ], null, 'FBPD BOD');
        $this->assertTrue($bodSub->fresh()->canBeEditedByHrAtHrStage($this->hcm));
        $this->actingAs($this->hcm)
            ->put(route('submissions.hr-update', $bodSub->id), [
                'submission_title' => 'FBPD BOD Diedit HR',
                'wilayah_dinas' => 'dalam_negeri',
                'tempat_tujuan' => 'Bali Nusa Dua (Edit HR)',
                'uraian_tugas' => 'Rapat Direksi & Mitra',
                'tanggal_berangkat' => '27/12/2026',
                'tanggal_kembali' => '29/12/2026',
                'transportasi' => ['pesawat'],
                'penginapan' => ['hotel'],
                'persetujuan_ketentuan_fbpd' => ['setuju'],
            ])
            ->assertRedirect(route('verifier.review', $bodSub->id));
        $this->assertEquals('Bali Nusa Dua (Edit HR)', $bodSub->fresh()->getValue('tempat_tujuan'));
        $this->assertEquals($this->bodEndang->id, $bodSub->fresh()->user_id);
    }

    public function test_hr_edit_ui_uses_blue_theme_red_save_button_confirmation_modal_and_no_separate_hr_notes_section(): void
    {
        $service = app(SubmissionService::class);
        $approvalService = app(ApprovalService::class);
        $fbpdForm = FormType::where('code', 'FBPD')->firstOrFail();

        $deptManager = User::where('division_id', $this->employee->division_id)
            ->where('id', '!=', $this->employee->id)
            ->where('is_active', true)
            ->whereHas('position', fn ($q) => $q->where('name', 'like', '%Manager%')->where('name', 'not like', '%General Manager%'))
            ->first();
        if ($deptManager) {
            $this->employee->update(['manager_id' => $deptManager->id]);
        }

        $staffSub = $service->submit($this->employee->fresh(), $fbpdForm, [
            'wilayah_dinas' => 'dalam_negeri',
            'tempat_tujuan' => 'Semarang',
            'uraian_tugas' => 'Kunjungan Klien',
            'tanggal_berangkat' => '20/12/2026',
            'tanggal_kembali' => '21/12/2026',
            'transportasi' => ['kereta_api'],
            'penginapan' => ['hotel'],
            'persetujuan_ketentuan_fbpd' => ['setuju'],
            'persetujuan_ketentuan_fbpd_required' => '1',
        ], null, 'FBPD Staff HR UI Test');

        // Advance all approvals before HR so submission reaches HR stage
        $staffSteps = $staffSub->approvals()->orderBy('step_order')->get();
        foreach ($staffSteps->slice(0, -1) as $st) {
            $approvalService->approve($staffSub->fresh(), User::findOrFail($st->user_id), 'OK ' . $st->step_name);
        }

        $staffSub->refresh();
        $preStatus = $staffSub->status;
        $preStepOrder = $staffSub->current_step_order;
        $preApprovedCount = $staffSub->approved_steps_count;

        // 1. Separate HR notes section must NOT appear on show or review
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('submissions.hr-notes.store'));
        $this->actingAs($this->hcm)
            ->get(route('submissions.show', $staffSub->id))
            ->assertOk()
            ->assertDontSee('Tambah Catatan HR')
            ->assertDontSee('Catatan &amp; Arahan HR', false);

        // 2. Existing approval notes on "Setujui Dokumen" still appear on review
        $this->actingAs($this->hcm)
            ->get(route('verifier.review', $staffSub->id))
            ->assertOk()
            ->assertDontSee('Tambah Catatan HR')
            ->assertSee('Catatan Persetujuan (Opsional)');

        // 3, 4, 5, 6. HR Edit mode uses blue theme, clear Catatan Edit HR info box, red Simpan Perubahan (HR) button, and confirmation modal
        $this->actingAs($this->hcm)
            ->get(route('submissions.edit', ['submission' => $staffSub->id, 'from' => 'review']))
            ->assertOk()
            ->assertSee('Mode Edit HR')
            ->assertSee('bg-blue-50', false)
            ->assertSee('Catatan Edit HR:')
            ->assertSee('Perubahan akan langsung memperbarui data dokumen di database tanpa mengubah pembuat asli maupun urutan approval yang berjalan.')
            ->assertSee('bg-red-600', false)
            ->assertSee('Simpan Perubahan (HR)')
            ->assertSee('Konfirmasi Simpan Perubahan')
            ->assertSee('Apakah Anda yakin ingin menyimpan perubahan pada form ini? Seluruh perubahan yang dilakukan akan langsung memperbarui data dokumen.')
            ->assertSee('Ya, Simpan Perubahan');

        // 7 & 8. Saving HR edit updates data without altering owner, status, or approval order; approval notes still work
        $this->actingAs($this->hcm)
            ->put(route('submissions.hr-update', $staffSub->id), [
                'return_to' => 'review',
                'submission_title' => 'FBPD Staff HR UI Test (Updated)',
                'wilayah_dinas' => 'dalam_negeri',
                'tempat_tujuan' => 'Yogyakarta',
                'uraian_tugas' => 'Kunjungan Klien Revisi HR',
                'tanggal_berangkat' => '20/12/2026',
                'tanggal_kembali' => '22/12/2026',
                'transportasi' => ['kereta_api'],
                'penginapan' => ['hotel'],
                'persetujuan_ketentuan_fbpd' => ['setuju'],
            ])
            ->assertRedirect(route('verifier.review', $staffSub->id));

        $updated = $staffSub->fresh();
        $this->assertEquals('Yogyakarta', $updated->getValue('tempat_tujuan'));
        $this->assertEquals($this->employee->id, $updated->user_id);
        $this->assertEquals($preStatus, $updated->status);
        $this->assertEquals($preStepOrder, $updated->current_step_order);
        $this->assertEquals($preApprovedCount, $updated->approved_steps_count);

        // Existing approval note on Setujui Dokumen works as before
        $this->actingAs($this->hcm)
            ->post(route('verifier.approve', $updated->id), [
                'notes' => 'Disetujui HR setelah penyesuaian tujuan.',
            ])
            ->assertRedirect();

        $this->assertEquals('Disetujui HR setelah penyesuaian tujuan.', $updated->fresh()->approvals()->where('step_order', $preStepOrder)->value('notes'));
        $this->assertEquals(FormSubmission::STATUS_COMPLETED, $updated->fresh()->status);
    }

    public function test_employee_can_edit_submitted_form_and_attachments_before_any_approval_and_locked_after_first_approval(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $service = app(SubmissionService::class);
        $approvalService = app(ApprovalService::class);
        $fbpdForm = FormType::where('code', 'FBPD')->firstOrFail();

        $deptManager = User::where('division_id', $this->employee->division_id)
            ->where('id', '!=', $this->employee->id)
            ->where('is_active', true)
            ->whereHas('position', fn ($q) => $q->where('name', 'like', '%Manager%')->where('name', 'not like', '%General Manager%'))
            ->firstOrFail();
        $this->employee->update(['manager_id' => $deptManager->id]);

        // 1-2. Staff creates and submits form
        $sub = $service->submit($this->employee->fresh(), $fbpdForm, [
            'wilayah_dinas' => 'dalam_negeri',
            'tempat_tujuan' => 'Surabaya',
            'uraian_tugas' => 'Kunjungan Awal',
            'tanggal_berangkat' => '20/12/2026',
            'tanggal_kembali' => '21/12/2026',
            'transportasi' => ['kereta_api'],
            'penginapan' => ['hotel'],
            'persetujuan_ketentuan_fbpd' => ['setuju'],
            'persetujuan_ketentuan_fbpd_required' => '1',
        ], null, 'FBPD Owner Pre-Approval Edit Test');

        $originalDocNumber = $sub->document_number;

        // 3-4. Edit button available on index and show, edit page opens in owner edit mode
        $this->actingAs($this->employee)
            ->get(route('submissions.index'))
            ->assertOk()
            ->assertSee(route('submissions.edit', $sub->id), false);

        $this->actingAs($this->employee)
            ->get(route('submissions.show', $sub->id))
            ->assertOk()
            ->assertSee('Edit Pengajuan')
            ->assertSee(route('submissions.edit', $sub->id), false);

        $this->actingAs($this->employee)
            ->get(route('submissions.edit', $sub->id))
            ->assertOk()
            ->assertSee('Mode Edit Pengajuan')
            ->assertSee(route('submissions.owner-update', $sub->id), false);

        // 5-6. Update fields and upload forgotten attachment
        $file1 = \Illuminate\Http\UploadedFile::fake()->create('tiket_lupa.pdf', 100, 'application/pdf');
        $this->actingAs($this->employee)
            ->put(route('submissions.owner-update', $sub->id), [
                'submission_title' => 'FBPD Owner Pre-Approval Edit Test (Revisi 1)',
                'wilayah_dinas' => 'dalam_negeri',
                'tempat_tujuan' => 'Malang',
                'uraian_tugas' => 'Kunjungan Revisi 1',
                'tanggal_berangkat' => '21/12/2026',
                'tanggal_kembali' => '22/12/2026',
                'transportasi' => ['kereta_api'],
                'penginapan' => ['hotel'],
                'persetujuan_ketentuan_fbpd' => ['setuju'],
                'lampiran' => [$file1],
            ])
            ->assertRedirect(route('submissions.show', $sub->id))
            ->assertSessionHas('success');

        $sub->refresh();
        $firstAtt = $sub->attachments()->firstOrFail();
        $this->assertEquals('tiket_lupa.pdf', $firstAtt->file_name);

        // 7-8. Replace attachment and verify document number, owner, and status remain unchanged
        $file2 = \Illuminate\Http\UploadedFile::fake()->create('tiket_baru.pdf', 120, 'application/pdf');
        $this->actingAs($this->employee)
            ->put(route('submissions.owner-update', $sub->id), [
                'submission_title' => 'FBPD Owner Pre-Approval Edit Test (Revisi 2)',
                'wilayah_dinas' => 'dalam_negeri',
                'tempat_tujuan' => 'Malang Kota',
                'uraian_tugas' => 'Kunjungan Revisi 2',
                'tanggal_berangkat' => '21/12/2026',
                'tanggal_kembali' => '23/12/2026',
                'transportasi' => ['kereta_api'],
                'penginapan' => ['hotel'],
                'persetujuan_ketentuan_fbpd' => ['setuju'],
                'remove_attachments' => [$firstAtt->id],
                'lampiran' => [$file2],
            ])
            ->assertRedirect(route('submissions.show', $sub->id))
            ->assertSessionHas('success');

        $sub->refresh();
        $this->assertEquals($originalDocNumber, $sub->document_number);
        $this->assertEquals($this->employee->id, $sub->user_id);
        $this->assertEquals(FormSubmission::STATUS_WAITING_APPROVAL, $sub->status);
        $this->assertEquals('Malang Kota', $sub->getValue('tempat_tujuan'));
        $this->assertCount(1, $sub->attachments);
        $this->assertEquals('tiket_baru.pdf', $sub->attachments()->firstOrFail()->file_name);
        $this->assertTrue($sub->histories()->where('action', 'OWNER_EDIT_SUBMISSION')->exists());

        // 14. Another employee cannot edit someone else's submission
        $otherUser = User::where('id', '!=', $this->employee->id)
            ->where('id', '!=', $this->hcm->id)
            ->where('is_active', true)
            ->firstOrFail();
        $this->actingAs($otherUser)
            ->put(route('submissions.owner-update', $sub->id), [
                'submission_title' => 'Unauthorized',
            ])
            ->assertForbidden();

        // 9. Manager sees the updated data
        $this->actingAs($deptManager)
            ->get(route('verifier.review', $sub->id))
            ->assertOk()
            ->assertSee('Malang Kota')
            ->assertSee('tiket_baru.pdf');

        // 10. Manager approves step 1
        $approvalService->approve($sub->fresh(), $deptManager, 'Disetujui Manager');

        // 11-13. Staff is now locked from editing (button hidden, direct edit & PUT rejected)
        $this->assertFalse($sub->fresh()->canBeEditedBy($this->employee));
        $this->actingAs($this->employee)
            ->get(route('submissions.show', $sub->id))
            ->assertOk()
            ->assertDontSee('Edit Pengajuan')
            ->assertDontSee(route('submissions.edit', $sub->id), false);

        $this->actingAs($this->employee)
            ->get(route('submissions.edit', $sub->id))
            ->assertRedirect(route('submissions.show', $sub->id));

        $this->actingAs($this->employee)
            ->put(route('submissions.owner-update', $sub->id), [
                'submission_title' => 'Should Be Locked',
                'tempat_tujuan' => 'Locked',
            ])
            ->assertForbidden();
    }
}
