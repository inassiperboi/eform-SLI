<?php

use App\Services\PdfService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Update FPRD PDF template HTML in database to match the official paper form layout (FORM-FAT-001/REV1)
     * with inline signature boxes under PROJECT/NON PROJECT and PENGAJUAN/REALISASI.
     */
    public function up(): void
    {
        $fprdId = DB::table('form_types')->where('code', 'FPRD')->value('id');
        if (!$fprdId) {
            return;
        }

        $pdfService = app(PdfService::class);
        DB::table('pdf_templates')
            ->where('form_type_id', $fprdId)
            ->update([
                'custom_html' => $pdfService->getDefaultCustomHtmlForFprd(),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Template layout change is backward-safe
    }
};
