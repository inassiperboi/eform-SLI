<?php

use App\Services\PdfService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $fsppdId = DB::table('form_types')->where('code', 'FSPPD')->value('id');
        if (!$fsppdId) {
            return;
        }

        $pdfService = app(PdfService::class);
        DB::table('pdf_templates')
            ->where('form_type_id', $fsppdId)
            ->update([
                'custom_html' => $pdfService->getDefaultCustomHtmlForFsppd(),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Non-destructive label update
    }
};
