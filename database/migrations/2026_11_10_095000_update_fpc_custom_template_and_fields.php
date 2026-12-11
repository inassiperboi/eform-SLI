<?php

use App\Models\FormField;
use App\Models\FormType;
use App\Models\PdfTemplate;
use App\Services\PdfService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $fpc = FormType::where('code', 'FPC')->first();
        if (!$fpc) {
            return;
        }

        // 1. Ensure 'sisa_cuti' field exists
        $sisaCutiField = FormField::where('form_type_id', $fpc->id)->where('name', 'sisa_cuti')->first();
        if (!$sisaCutiField) {
            FormField::create([
                'form_type_id' => $fpc->id,
                'label' => 'Sisa Cuti Pada Tahun Berjalan (Terhitung Otomatis)',
                'name' => 'sisa_cuti',
                'type' => 'number',
                'placeholder' => 'Terhitung otomatis dari jatah 14 hari tahun berjalan',
                'is_required' => false,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Cuti',
                'order_index' => 5,
            ]);
        }

        // 2. Ensure 'no_telepon' field exists
        $phoneField = FormField::where('form_type_id', $fpc->id)->where('name', 'no_telepon')->first();
        if (!$phoneField) {
            FormField::create([
                'form_type_id' => $fpc->id,
                'label' => 'No. Telepon / WhatsApp yang Bisa Dihubungi Selama Cuti',
                'name' => 'no_telepon',
                'type' => 'text',
                'placeholder' => 'Contoh: 08123456789 (Nomor aktif)',
                'is_required' => true,
                'column_width' => 'col-span-6',
                'section_name' => 'Informasi Cuti',
                'order_index' => 6,
            ]);
        }

        // Adjust other field indices
        $penggantiField = FormField::where('form_type_id', $fpc->id)->where('name', 'pegawai_pengganti')->first();
        if ($penggantiField) {
            $penggantiField->update(['order_index' => 7]);
        }
        $alasanField = FormField::where('form_type_id', $fpc->id)->where('name', 'alasan_cuti')->first();
        if ($alasanField) {
            $alasanField->update(['order_index' => 8]);
        }

        // 3. Update PdfTemplate for FPC to use custom boxed layout matching the official template image
        $pdfService = app(PdfService::class);
        $template = PdfTemplate::where('form_type_id', $fpc->id)->first();
        if (!$template) {
            PdfTemplate::create([
                'form_type_id' => $fpc->id,
                'paper_size' => 'A4',
                'orientation' => 'portrait',
                'margin_top' => 10,
                'margin_bottom' => 10,
                'margin_left' => 12,
                'margin_right' => 12,
                'footer_text' => 'PT Sarana Logistik Indonesia - Formulir Permohonan Cuti Karyawan',
                'show_company_header' => false,
                'show_approval_signatures' => false,
                'show_qr_code' => false,
                'custom_html' => $pdfService->getDefaultCustomHtmlForFpc(),
                'custom_css' => $pdfService->getDefaultCustomCssForFpc(),
                'is_active' => true,
            ]);
        } else {
            $template->update([
                'custom_html' => $pdfService->getDefaultCustomHtmlForFpc(),
                'custom_css' => $pdfService->getDefaultCustomCssForFpc(),
                'show_company_header' => false,
                'show_approval_signatures' => false,
                'footer_text' => 'PT Sarana Logistik Indonesia - Formulir Permohonan Cuti Karyawan',
                'margin_top' => 10,
                'margin_bottom' => 10,
                'margin_left' => 12,
                'margin_right' => 12,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No destructive reverse needed
    }
};
