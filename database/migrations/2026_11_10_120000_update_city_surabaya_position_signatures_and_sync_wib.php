<?php

use App\Models\FormType;
use App\Models\PdfTemplate;
use App\Services\PdfService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $pdfService = app(PdfService::class);
        $hcCodes = ['FPC', 'FIMP', 'FLH', 'FPTK', 'FBPD', 'FSPPD', 'FPP'];

        foreach ($hcCodes as $code) {
            $formType = FormType::where('code', $code)->first();
            $customHtml = $pdfService->getCustomHtmlForFormCode($code);

            if ($formType && $formType->pdfTemplate && $customHtml !== null) {
                $formType->pdfTemplate->update([
                    'custom_html' => $customHtml,
                    'custom_css' => $pdfService->getUnifiedHcCss(),
                ]);
            }
        }

        // Ensure FPB, FPD, and any custom templates use Surabaya city and signature block
        $otherTemplates = PdfTemplate::with('formType')->get();
        foreach ($otherTemplates as $tpl) {
            $code = strtoupper((string)($tpl->formType?->code ?? ''));
            if (in_array($code, $hcCodes, true)) {
                continue;
            }

            $html = $tpl->custom_html;
            $changed = false;

            if (is_string($html) && $html !== '') {
                if (str_contains($html, 'Tangerang,')) {
                    $html = str_replace('Tangerang,', 'Surabaya,', $html);
                    $changed = true;
                }

                if (in_array($code, ['FPB', 'FPD'], true) && !str_contains($html, '{{approval_signatures}}')) {
                    $html .= '{{approval_signatures}}';
                    $changed = true;
                }
            }

            if ($changed) {
                $tpl->update(['custom_html' => $html]);
            }
        }

        // Shift pre-fix UTC operational timestamps in live MySQL to Asia/Jakarta (WIB, UTC+7)
        if (DB::getDriverName() === 'mysql') {
            $cutoff = '2026-11-10 04:00:00';
            $tables = [
                'form_submissions' => ['submitted_at', 'completed_at', 'voided_at', 'created_at', 'updated_at'],
                'form_submission_values' => ['created_at', 'updated_at'],
                'form_attachments' => ['created_at', 'updated_at'],
                'form_approvals' => ['received_at', 'decided_at', 'created_at', 'updated_at'],
                'approval_histories' => ['action_at', 'created_at', 'updated_at'],
                'sli_notifications' => ['read_at', 'created_at', 'updated_at'],
                'audit_logs' => ['created_at', 'updated_at'],
            ];

            foreach ($tables as $table => $columns) {
                if (!Schema::hasTable($table)) {
                    continue;
                }

                foreach ($columns as $column) {
                    if (!Schema::hasColumn($table, $column)) {
                        continue;
                    }

                    DB::statement(
                        "UPDATE `{$table}` SET `{$column}` = DATE_ADD(`{$column}`, INTERVAL 7 HOUR) WHERE `{$column}` IS NOT NULL AND `{$column}` < ?",
                        [$cutoff]
                    );
                }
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
