<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FormSubmission;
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
        $template = $formType->pdfTemplate ?: PdfTemplate::create([
            'form_type_id' => $formType->id,
            'paper_size' => 'A4',
            'orientation' => 'portrait',
            'margin_top' => 12,
            'margin_bottom' => 12,
            'margin_left' => 15,
            'margin_right' => 15,
            'show_company_header' => true,
            'show_approval_signatures' => true,
            'footer_text' => "PT Sarana Logistik Indonesia - Dokumen Resmi {$formType->name}",
        ]);

        $placeholders = [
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
            '{{fields_table}}' => 'Tabel seluruh isian formulir secara otomatis',
            '{{approvals_table}}' => 'Tabel rekapitulasi jejak persetujuan seluruh verifier',
            '{{approval_signatures}}' => 'Kolom tanda tangan digital / verifikasi elektronik',
            '{{footer_text}}' => 'Teks footer perusahaan',
        ];

        // Add dynamic fields placeholders
        foreach ($formType->fields as $f) {
            $placeholders["{{field.{$f->name}}}"] = "Isian khusus field '{$f->label}'";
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
        // Find existing approved submission or any submission for preview
        $submission = FormSubmission::where('form_type_id', $formType->id)->latest()->first();

        if (!$submission) {
            // Build dummy submission in memory for preview
            $submission = new FormSubmission([
                'form_type_id' => $formType->id,
                'document_number' => $formType->document_number_prefix . '/' . date('Ym') . '/0001',
                'title' => 'Contoh Pengajuan Preview',
                'status' => 'approved',
                'submitter_name' => 'Budi Setiawan',
                'submitter_employee_id' => 'SLI-EMP-101',
                'submitter_division_name' => 'Divisi Logistik & Operasional Armada',
                'submitter_department_name' => 'Departemen Pergudangan',
                'submitter_position_name' => 'Staff Logistik',
                'submitter_email' => 'budi.setiawan@sli.co.id',
                'submitted_at' => now()->subDays(2),
                'completed_at' => now(),
            ]);
        }

        return $this->pdfService->streamPdf($submission);
    }
}
