<?php

use App\Models\FormType;
use App\Services\PdfService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $pdfService = app(PdfService::class);

        $defaults = [
            'FPB' => 'FORM-BARANG-OPS-001',
            'FPD' => 'FORM-DINAS-OPS-002',
        ];

        foreach ($defaults as $code => $identifier) {
            $formType = FormType::where('code', $code)->first();
            if (!$formType) {
                continue;
            }

            if (empty($formType->form_identifier)) {
                $formType->update(['form_identifier' => $identifier]);
            }

            $customHtml = $pdfService->getCustomHtmlForFormCode($code);
            if ($formType->pdfTemplate && $customHtml !== null) {
                $formType->pdfTemplate->update([
                    'margin_top' => 10,
                    'margin_bottom' => 10,
                    'margin_left' => 12,
                    'margin_right' => 12,
                    'show_company_header' => false,
                    'show_approval_signatures' => false,
                    'custom_html' => $customHtml,
                    'custom_css' => $pdfService->getUnifiedHcCss(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Non-destructive sync
    }
};
