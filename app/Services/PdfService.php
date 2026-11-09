<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FormSubmission;
use App\Models\PdfTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Exception;
use Illuminate\Http\Response;

class PdfService
{
    /**
     * Render HTML content for the PDF template with dynamic placeholders replaced.
     */
    public function renderHtml(FormSubmission $submission, ?PdfTemplate $template = null): string
    {
        $template = $template ?: ($submission->formType->pdfTemplate ?: $this->getDefaultTemplate($submission));

        $html = $template->custom_html ?: $this->getDefaultHtmlTemplate();
        $css = $template->custom_css ?: $this->getDefaultCss();

        $replacements = $this->buildReplacements($submission, $template);

        foreach ($replacements as $placeholder => $value) {
            $html = str_replace($placeholder, (string)$value, $html);
        }

        return "<!DOCTYPE html>
<html>
<head>
    <meta charset=\"utf-8\">
    <title>{$submission->document_number}</title>
    <style>
        {$css}
    </style>
</head>
<body>
    {$html}
</body>
</html>";
    }

    /**
     * Generate and download PDF instance
     */
    public function downloadPdf(FormSubmission $submission)
    {
        if (!$submission->canDownloadPdf()) {
            throw new Exception("PDF hanya dapat diunduh jika dokumen telah disetujui sepenuhnya oleh seluruh pejabat berwenang.");
        }

        $template = $submission->formType->pdfTemplate ?: $this->getDefaultTemplate($submission);
        $html = $this->renderHtml($submission, $template);

        $paperSize = $template->paper_size ?: 'A4';
        $orientation = $template->orientation ?: 'portrait';

        $pdf = Pdf::loadHTML($html)
            ->setPaper($paperSize, $orientation)
            ->setOption(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true]);

        AuditLog::log(
            action: 'DOWNLOAD_PDF',
            notes: "Unduh dokumen PDF resmi #{$submission->document_number} ({$submission->formType->name}).",
            auditable: $submission
        );

        $safeName = str_replace(['/', '\\'], '-', $submission->document_number) . '.pdf';
        return $pdf->download($safeName);
    }

    /**
     * Stream PDF for preview (Admin preview or viewing)
     */
    public function streamPdf(FormSubmission $submission)
    {
        $template = $submission->formType->pdfTemplate ?: $this->getDefaultTemplate($submission);
        $html = $this->renderHtml($submission, $template);

        $paperSize = $template->paper_size ?: 'A4';
        $orientation = $template->orientation ?: 'portrait';

        $pdf = Pdf::loadHTML($html)
            ->setPaper($paperSize, $orientation)
            ->setOption(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true]);

        $safeName = str_replace(['/', '\\'], '-', $submission->document_number ?: 'PREVIEW') . '.pdf';
        return $pdf->stream($safeName);
    }

    protected function buildReplacements(FormSubmission $submission, PdfTemplate $template): array
    {
        $fieldsTableHtml = $this->buildFieldsTableHtml($submission);
        $approvalsTableHtml = $this->buildApprovalsTableHtml($submission);
        $signaturesHtml = $this->buildSignaturesHtml($submission);

        $replacements = [
            '{{document_number}}' => $submission->document_number ?? 'DRAFT/UNNUMBERED',
            '{{form_name}}' => $submission->formType?->name ?? 'Dokumen Internal',
            '{{category}}' => $submission->formType?->category ?? 'Umum',
            '{{submitter_name}}' => $submission->submitter_name,
            '{{submitter_nip}}' => $submission->submitter_employee_id,
            '{{submitter_employee_id}}' => $submission->submitter_employee_id,
            '{{submitter_division}}' => $submission->submitter_division_name ?? '-',
            '{{submitter_department}}' => $submission->submitter_department_name ?? '-',
            '{{submitter_position}}' => $submission->submitter_position_name ?? '-',
            '{{submitter_email}}' => $submission->submitter_email ?? '-',
            '{{submission_date}}' => $submission->submitted_at ? $submission->submitted_at->format('d/m/Y H:i:s') . ' WIB' : date('d/m/Y H:i:s') . ' WIB',
            '{{completion_date}}' => $submission->completed_at ? $submission->completed_at->format('d/m/Y H:i:s') . ' WIB' : '-',
            '{{timestamp_generated}}' => date('d/m/Y H:i:s') . ' WIB',
            '{{fields_table}}' => $fieldsTableHtml,
            '{{approvals_table}}' => $approvalsTableHtml,
            '{{approval_signatures}}' => $signaturesHtml,
            '{{footer_text}}' => $template->footer_text ?: 'PT Sarana Logistik Indonesia - Dokumen Resmi Terverifikasi Sistem Elektronik',
        ];

        // Add each dynamic field placeholder: {{field.item_name}}, {{field.amount}}, etc.
        foreach ($submission->values as $val) {
            $parsed = json_decode($val->value, true);
            if (is_array($parsed)) {
                // Check if it is a repeater table
                if (!empty($parsed) && isset($parsed[0]) && is_array($parsed[0])) {
                    $tableHtml = '<table class="table-data" style="width:100%; border-collapse:collapse; margin-top:8px;">';
                    $headers = array_keys($parsed[0]);
                    $tableHtml .= '<thead><tr style="background:#f1f5f9;">';
                    foreach ($headers as $h) {
                        $tableHtml .= "<th style=\"border:1px solid #cbd5e1; padding:6px 8px; font-size:11px; text-transform:capitalize;\">" . str_replace('_', ' ', $h) . "</th>";
                    }
                    $tableHtml .= '</tr></thead><tbody>';
                    foreach ($parsed as $row) {
                        $tableHtml .= '<tr>';
                        foreach ($headers as $h) {
                            $cellVal = $row[$h] ?? '';
                            $tableHtml .= "<td style=\"border:1px solid #cbd5e1; padding:6px 8px; font-size:11px;\">{$cellVal}</td>";
                        }
                        $tableHtml .= '</tr>';
                    }
                    $tableHtml .= '</tbody></table>';
                    $replacements["{{field.{$val->field_name}}}"] = $tableHtml;
                } else {
                    $replacements["{{field.{$val->field_name}}}"] = implode(', ', $parsed);
                }
            } else {
                $replacements["{{field.{$val->field_name}}}"] = htmlspecialchars((string)$val->value);
            }
        }

        return $replacements;
    }

    protected function buildFieldsTableHtml(FormSubmission $submission): string
    {
        $html = '<table class="table-data" style="width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 11px;">';
        $html .= '<tbody>';

        foreach ($submission->values as $val) {
            $decoded = json_decode($val->value, true);
            $displayVal = '';

            if (is_array($decoded)) {
                if (!empty($decoded) && isset($decoded[0]) && is_array($decoded[0])) {
                    // Repeater table
                    $displayVal = '<table style="width:100%; border-collapse:collapse; margin-top:4px;"><thead><tr style="background:#e2e8f0;">';
                    $keys = array_keys($decoded[0]);
                    foreach ($keys as $k) {
                        $displayVal .= "<th style=\"border:1px solid #cbd5e1; padding:4px 6px; font-size:10px;\">" . ucfirst(str_replace('_', ' ', $k)) . "</th>";
                    }
                    $displayVal .= '</tr></thead><tbody>';
                    foreach ($decoded as $r) {
                        $displayVal .= '<tr>';
                        foreach ($keys as $k) {
                            $displayVal .= "<td style=\"border:1px solid #cbd5e1; padding:4px 6px; font-size:10px;\">" . ($r[$k] ?? '') . "</td>";
                        }
                        $displayVal .= '</tr>';
                    }
                    $displayVal .= '</tbody></table>';
                } else {
                    $displayVal = implode(', ', $decoded);
                }
            } else {
                if (in_array($val->field_name, ['pegawai_pengganti', 'rekan_koordinasi']) && is_numeric($val->value)) {
                    $empUser = User::find($val->value);
                    if ($empUser) {
                        $displayVal = htmlspecialchars($empUser->name . ' (' . $empUser->employee_id . ' - ' . ($empUser->position?->name ?? 'Staff') . ')');
                    } else {
                        $displayVal = nl2br(htmlspecialchars((string)$val->value));
                    }
                } else {
                    $displayVal = nl2br(htmlspecialchars((string)$val->value));
                }
            }

            $html .= "<tr>
                <td style=\"width: 30%; font-weight: bold; padding: 6px 8px; border: 1px solid #cbd5e1; background-color: #f8fafc;\">{$val->field_label}</td>
                <td style=\"padding: 6px 8px; border: 1px solid #cbd5e1;\">{$displayVal}</td>
            </tr>";
        }

        $html .= '</tbody></table>';
        return $html;
    }

    protected function buildApprovalsTableHtml(FormSubmission $submission): string
    {
        $html = '<table style="width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 10px;">
            <thead>
                <tr style="background-color: #0f2b48; color: white;">
                    <th style="padding: 6px; border: 1px solid #0f2b48;">Tahapan</th>
                    <th style="padding: 6px; border: 1px solid #0f2b48;">Nama Verifier</th>
                    <th style="padding: 6px; border: 1px solid #0f2b48;">Jabatan / Divisi</th>
                    <th style="padding: 6px; border: 1px solid #0f2b48;">Keputusan</th>
                    <th style="padding: 6px; border: 1px solid #0f2b48;">Waktu Verifikasi</th>
                    <th style="padding: 6px; border: 1px solid #0f2b48;">Catatan</th>
                </tr>
            </thead>
            <tbody>';

        foreach ($submission->approvals as $appr) {
            $statusLabel = strtoupper($appr->status);
            $statusBg = match ($appr->status) {
                'approved' => '#dcfce7; color: #166534;',
                'rejected' => '#fee2e2; color: #991b1b;',
                'pending', 'in_review' => '#fef9c3; color: #854d0e;',
                default => '#f1f5f9; color: #475569;'
            };

            $decidedTime = $appr->decided_at ? $appr->decided_at->format('d/m/Y H:i:s') . ' WIB' : '-';
            $note = $appr->notes ?: ($appr->rejection_reason ? "Alasan: " . $appr->rejection_reason : '-');

            $html .= "<tr>
                <td style=\"padding: 6px; border: 1px solid #cbd5e1;\">{$appr->step_name}</td>
                <td style=\"padding: 6px; border: 1px solid #cbd5e1; font-weight: bold;\">{$appr->verifier_name} <br><span style=\"color:#64748b; font-size:9px;\">NIP: {$appr->verifier_employee_id}</span></td>
                <td style=\"padding: 6px; border: 1px solid #cbd5e1;\">{$appr->verifier_position} <br><span style=\"color:#64748b; font-size:9px;\">{$appr->verifier_division}</span></td>
                <td style=\"padding: 6px; border: 1px solid #cbd5e1; text-align: center; background-color: {$statusBg}; font-weight: bold;\">{$statusLabel}</td>
                <td style=\"padding: 6px; border: 1px solid #cbd5e1;\">{$decidedTime}</td>
                <td style=\"padding: 6px; border: 1px solid #cbd5e1;\">{$note}</td>
            </tr>";
        }

        $html .= '</tbody></table>';
        return $html;
    }

    protected function buildSignaturesHtml(FormSubmission $submission): string
    {
        $approvals = $submission->approvals;
        $count = $approvals->count() + 1; // Submitter + Verifiers
        $colWidth = floor(100 / max(1, min(4, $count)));

        $html = '<table style="width: 100%; margin-top: 30px; text-align: center; font-size: 11px;"><tr>';

        // Submitter column
        $html .= "<td style=\"width: {$colWidth}%; vertical-align: top; padding: 10px;\">
            <div style=\"font-weight: bold; color: #475569;\">Diajukan Oleh:</div>
            <div style=\"height: 55px; line-height: 55px; color: #0284c7; font-weight: bold; font-family: 'Courier New', monospace;\">[SIGNED ELEKTRONIK]</div>
            <div style=\"font-weight: bold; text-decoration: underline;\">{$submission->submitter_name}</div>
            <div style=\"font-size: 10px; color: #64748b;\">{$submission->submitter_position_name}</div>
            <div style=\"font-size: 9px; color: #94a3b8;\">" . ($submission->submitted_at ? $submission->submitted_at->format('d/m/Y H:i') . ' WIB' : '-') . "</div>
        </td>";

        // Verifier columns
        foreach ($approvals as $appr) {
            $decisionText = $appr->status === 'approved' ? '[VERIFIKASI VALID]' : '[' . strtoupper($appr->status) . ']';
            $decisionColor = $appr->status === 'approved' ? '#16a34a' : '#dc2626';

            $html .= "<td style=\"width: {$colWidth}%; vertical-align: top; padding: 10px;\">
                <div style=\"font-weight: bold; color: #475569;\">{$appr->step_name}:</div>
                <div style=\"height: 55px; line-height: 55px; color: {$decisionColor}; font-weight: bold; font-family: 'Courier New', monospace;\">{$decisionText}</div>
                <div style=\"font-weight: bold; text-decoration: underline;\">{$appr->verifier_name}</div>
                <div style=\"font-size: 10px; color: #64748b;\">{$appr->verifier_position}</div>
                <div style=\"font-size: 9px; color: #94a3b8;\">" . ($appr->decided_at ? $appr->decided_at->format('d/m/Y H:i') . ' WIB' : 'Menunggu') . "</div>
            </td>";
        }

        $html .= '</tr></table>';
        return $html;
    }

    protected function getDefaultTemplate(FormSubmission $submission): PdfTemplate
    {
        $template = new PdfTemplate();
        $template->paper_size = 'A4';
        $template->orientation = 'portrait';
        $template->margin_top = 15;
        $template->margin_bottom = 15;
        $template->margin_left = 15;
        $template->margin_right = 15;
        $template->custom_html = $this->getDefaultHtmlTemplate();
        $template->custom_css = $this->getDefaultCss();
        $template->footer_text = 'PT Sarana Logistik Indonesia - Dokumen Resmi DMS SLI';
        return $template;
    }

    protected function getDefaultHtmlTemplate(): string
    {
        return '
        <div class="company-header">
            <table style="width: 100%; border-bottom: 2px solid #0f2b48; padding-bottom: 8px;">
                <tr>
                    <td style="width: 70%; vertical-align: middle;">
                        <div style="font-size: 18px; font-weight: bold; color: #0f2b48; letter-spacing: 0.5px;">PT SARANA LOGISTIK INDONESIA</div>
                        <div style="font-size: 10px; color: #475569; margin-top: 2px;">Integrated Supply Chain & Logistics Services</div>
                        <div style="font-size: 9px; color: #64748b;">Gedung Logistik Center Lt. 4, Kawasan Industri Maritim, Jakarta Indonesia</div>
                    </td>
                    <td style="width: 30%; text-align: right; vertical-align: middle;">
                        <div style="font-size: 11px; font-weight: bold; color: #0f2b48;">SLI-DMS-FORM</div>
                        <div style="font-size: 9px; color: #64748b;">Doc No: {{document_number}}</div>
                        <div style="font-size: 9px; color: #16a34a; font-weight: bold; margin-top: 2px;">RESMI / TERVALIDASI</div>
                    </td>
                </tr>
            </table>
        </div>

        <div style="text-align: center; margin-top: 15px; margin-bottom: 15px;">
            <div style="font-size: 14px; font-weight: bold; color: #0f2b48; text-transform: uppercase; text-decoration: underline;">
                {{form_name}}
            </div>
            <div style="font-size: 10px; color: #64748b; margin-top: 3px;">
                Nomor: {{document_number}}
            </div>
        </div>

        <table style="width: 100%; border-collapse: collapse; font-size: 11px; margin-bottom: 12px; background-color: #f8fafc; border: 1px solid #e2e8f0;">
            <tr>
                <td style="padding: 5px 8px; width: 18%; font-weight: bold; color: #475569;">Nama Pengaju</td>
                <td style="padding: 5px 8px; width: 32%;">: {{submitter_name}} ({{submitter_nip}})</td>
                <td style="padding: 5px 8px; width: 18%; font-weight: bold; color: #475569;">Tanggal Pengajuan</td>
                <td style="padding: 5px 8px; width: 32%;">: {{submission_date}}</td>
            </tr>
            <tr>
                <td style="padding: 5px 8px; font-weight: bold; color: #475569;">Divisi / Dept</td>
                <td style="padding: 5px 8px;">: {{submitter_division}} / {{submitter_department}}</td>
                <td style="padding: 5px 8px; font-weight: bold; color: #475569;">Tanggal Selesai</td>
                <td style="padding: 5px 8px;">: {{completion_date}}</td>
            </tr>
            <tr>
                <td style="padding: 5px 8px; font-weight: bold; color: #475569;">Jabatan Pengaju</td>
                <td style="padding: 5px 8px;">: {{submitter_position}}</td>
                <td style="padding: 5px 8px; font-weight: bold; color: #475569;">Status Dokumen</td>
                <td style="padding: 5px 8px; color: #166534; font-weight: bold;">: APPROVED & COMPLETED</td>
            </tr>
        </table>

        <div style="font-size: 12px; font-weight: bold; color: #0f2b48; margin-top: 15px; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px;">
            I. RINCIAN PENGISIAN FORMULIR
        </div>
        {{fields_table}}

        <div style="font-size: 12px; font-weight: bold; color: #0f2b48; margin-top: 20px; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px;">
            II. RIWAYAT & JEJAK PERSETUJUAN (APPROVAL AUDIT TRAIL)
        </div>
        {{approvals_table}}

        <div style="margin-top: 15px;">
            {{approval_signatures}}
        </div>

        <div class="company-footer" style="margin-top: 30px; border-top: 1px solid #cbd5e1; padding-top: 6px; font-size: 9px; color: #64748b; text-align: center;">
            {{footer_text}} &bull; Dicetak otomatis pada: {{timestamp_generated}}
        </div>
        ';
    }

    protected function getDefaultCss(): string
    {
        return '
        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #1e293b;
            font-size: 11px;
            line-height: 1.4;
            margin: 0;
            padding: 0;
        }
        table {
            border-collapse: collapse;
        }
        .page-break {
            page-break-after: always;
        }
        ';
    }
}
