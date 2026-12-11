<?php

use App\Models\FormType;
use App\Services\PdfService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $fpc = FormType::where('code', 'FPC')->first();

        if ($fpc && $fpc->pdfTemplate) {
            $pdfService = app(PdfService::class);
            $fpc->pdfTemplate->update([
                'custom_html' => $pdfService->getDefaultCustomHtmlForFpc(),
                'custom_css' => $pdfService->getUnifiedHcCss(),
            ]);
        }
    }

    public function down(): void
    {
        // No destructive rollback needed
    }
};
