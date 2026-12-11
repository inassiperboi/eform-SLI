<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FormType;
use App\Models\PdfTemplate;
use App\Services\PdfService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class PdfTemplateController extends Controller
{
    public function __construct(
        protected PdfService $pdfService
    ) {}

    public function index(): View
    {
        $formTypes = FormType::with('pdfTemplate')->orderBy('name')->get();
        return view('admin.pdf-templates.index', compact('formTypes'));
    }

    public function edit(FormType $formType): View
    {
        $defaultCustomHtml = $this->pdfService->getCustomHtmlForFormCode($formType->code);

        $template = $formType->pdfTemplate ?: PdfTemplate::create([
            'form_type_id' => $formType->id,
            'paper_size' => 'A4',
            'orientation' => 'portrait',
            'margin_top' => 10,
            'margin_bottom' => 10,
            'margin_left' => 12,
            'margin_right' => 12,
            'show_company_header' => $defaultCustomHtml === null,
            'show_approval_signatures' => $defaultCustomHtml === null,
            'footer_text' => "PT Sarana Logistik Indonesia - Dokumen Resmi {$formType->name}",
            'custom_html' => $defaultCustomHtml,
            'custom_css' => $defaultCustomHtml !== null ? $this->pdfService->getUnifiedHcCss() : null,
        ]);

        if ($defaultCustomHtml !== null && empty($template->custom_html)) {
            $template->custom_html = $defaultCustomHtml;
            $template->custom_css = $this->pdfService->getUnifiedHcCss();
            $template->save();
        }

        $placeholders = [
            '{{company_logo}}' => 'Logo resmi PT Sarana Logistik Indonesia',
            '{{form_id}}' => 'ID Formulir Resmi (contoh: FORM-CUTI-HC-001)',
            '{{document_number}}' => 'Nomor resmi dokumen (contoh: SLI/FPB/202611/0001)',
            '{{form_name}}' => 'Nama formulir (contoh: Form Permintaan Barang)',
            '{{category}}' => 'Kategori formulir',
            '{{submitter_name}}' => 'Nama lengkap pegawai pengaju',
            '{{submitter_nip}}' => 'ID Karyawan / NIP pengaju',
            '{{submitter_division}}' => 'Divisi pegawai pengaju',
            '{{submitter_department}}' => 'Departemen pegawai pengaju',
            '{{submitter_position}}' => 'Jabatan pegawai pengaju',
            '{{submitter_email}}' => 'Email dinas pengaju',
            '{{submission_date}}' => 'Tanggal & jam dokumen disubmit (WIB)',
            '{{completion_date}}' => 'Tanggal & jam persetujuan selesai (WIB)',
            '{{timestamp_generated}}' => 'Waktu cetak dokumen PDF (WIB)',
            '{{tanggal_mulai}}' => 'Tanggal awal mulai cuti (format: dd/mm/yyyy)',
            '{{tanggal_selesai}}' => 'Tanggal akhir selesai cuti (format: dd/mm/yyyy)',
            '{{jumlah_hari}}' => 'Total hari kerja cuti yang diambil',
            '{{sisa_cuti}}' => 'Sisa kuota cuti tahun berjalan (otomatis dihitung dari jatah kuota tahunan pegawai)',
            '{{no_telepon}}' => 'Nomor telepon/WhatsApp aktif pemohon selama cuti',
            '{{alasan_cuti}}' => 'Keterangan/alasan pengajuan cuti',
            '{{pegawai_pengganti_name}}' => 'Nama lengkap pegawai pengganti sementara',
            '{{pegawai_pengganti_signature}}' => 'Stempel verifikasi digital pegawai pengganti',
            '{{tanggal_surat}}' => 'Tanggal dokumen dalam format dd/mm/yyyy (contoh: 10/11/2026)',
            '{{pemohon_signature}}' => 'Tanda tangan digital / signed elektronik pemohon',
            '{{atasan_name}}' => 'Nama verifier atasan langsung / General Manager (otomatis disembunyikan bila tahap 2 dilewati)',
            '{{atasan_position}}' => 'Jabatan verifier atasan langsung / General Manager (otomatis disembunyikan bila tahap 2 dilewati)',
            '{{atasan_signature}}' => 'Stempel verifikasi valid atasan langsung / GM (kolom otomatis disembunyikan bila tahap 2 dilewati)',
            '{{hcm_name}}' => 'Nama Human Capital Manager / Approval Level 3 (otomatis disembunyikan bila tahap 3 dilewati)',
            '{{hcm_position}}' => 'Jabatan Human Capital Manager / Approval Level 3 (otomatis disembunyikan bila tahap 3 dilewati)',
            '{{hcm_signature}}' => 'Stempel verifikasi final Human Capital Manager (kolom otomatis disembunyikan bila tahap 3 dilewati)',
            '{{approval_notes}}' => 'Catatan keputusan dari para pejabat verifier',
            '{{fields_table}}' => 'Tabel seluruh isian formulir secara otomatis',
            '{{approvals_table}}' => 'Tabel rekapitulasi jejak persetujuan seluruh verifier',
            '{{approval_signatures}}' => 'Kolom tanda tangan digital / verifikasi elektronik',
            '{{footer_text}}' => 'Teks footer perusahaan',
            '{{field.biaya_lain_lain_subtotal}}' => 'Subtotal nominal seluruh baris Biaya Tiket / Hotel / Lain-lain (format Rp X.XXX.XXX,00)',
            '{{terbilang.total_biaya_dinas}}' => 'Teks Terbilang otomatis untuk Total Pengajuan Biaya Dinas',
            '{{terbilang.total_biaya}}' => 'Teks Terbilang otomatis untuk Total Biaya Pelatihan',
        ];

        // Add dynamic fields placeholders
        foreach ($formType->fields as $f) {
            $placeholders["{{field.{$f->name}}}"] = "Isian khusus field '{$f->label}'";
            if ($f->type === 'currency' || $f->type === 'table_repeater') {
                $placeholders["{{terbilang.{$f->name}}}"] = "Teks Terbilang Rupiah untuk '{$f->label}'";
            }
        }

        return view('admin.pdf-templates.edit', compact('formType', 'template', 'placeholders'));
    }

    public function update(Request $request, FormType $formType): RedirectResponse
    {
        $template = $formType->pdfTemplate ?: new PdfTemplate(['form_type_id' => $formType->id]);

        $validated = $request->validate([
            'paper_size' => ['required', 'string'],
            'orientation' => ['required', 'in:portrait,landscape'],
            'margin_top' => ['required', 'integer', 'min:0', 'max:50'],
            'margin_bottom' => ['required', 'integer', 'min:0', 'max:50'],
            'margin_left' => ['required', 'integer', 'min:0', 'max:50'],
            'margin_right' => ['required', 'integer', 'min:0', 'max:50'],
            'footer_text' => ['nullable', 'string', 'max:255'],
            'show_company_header' => ['nullable', 'boolean'],
            'show_approval_signatures' => ['nullable', 'boolean'],
            'custom_html' => ['nullable', 'string'],
            'custom_css' => ['nullable', 'string'],
            'header_image' => ['nullable', 'image', 'max:2048'],
            'logo_image' => ['nullable', 'image', 'max:2048'],
        ]);

        if ($request->hasFile('header_image')) {
            $headerPath = $request->file('header_image')->store('pdf-assets', 'public');
            $template->header_image_path = $headerPath;
        }

        if ($request->hasFile('logo_image')) {
            $logoPath = $request->file('logo_image')->store('pdf-assets', 'public');
            $template->logo_image_path = $logoPath;
        }

        $template->form_type_id = $formType->id;
        $template->paper_size = $validated['paper_size'];
        $template->orientation = $validated['orientation'];
        $template->margin_top = $validated['margin_top'];
        $template->margin_bottom = $validated['margin_bottom'];
        $template->margin_left = $validated['margin_left'];
        $template->margin_right = $validated['margin_right'];
        $template->footer_text = $validated['footer_text'];
        $template->show_company_header = $request->boolean('show_company_header', true);
        $template->show_approval_signatures = $request->boolean('show_approval_signatures', true);
        $template->custom_html = $validated['custom_html'] ?: null;
        $template->custom_css = $validated['custom_css'] ?: null;
        $template->save();

        AuditLog::log(
            action: 'UPDATE_PDF_TEMPLATE',
            notes: "Memperbarui konfigurasi template PDF untuk formulir {$formType->name}.",
            auditable: $formType
        );

        return back()->with('success', 'Konfigurasi template PDF berhasil disimpan.');
    }

    public function preview(FormType $formType)
    {
        return $this->pdfService->streamBlankPdf($formType);
    }
}
