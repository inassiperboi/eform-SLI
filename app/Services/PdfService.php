<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FormApproval;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\PdfTemplate;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use DOMDocument;
use DOMElement;
use Exception;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

class PdfService
{
    /**
     * Render HTML content for the PDF template with dynamic placeholders replaced.
     */
    public function renderHtml(FormSubmission $submission, ?PdfTemplate $template = null, bool $isBlankTemplate = false): string
    {
        if ($isBlankTemplate && $submission->formType) {
            $submission->formType->loadMissing([
                'fields' => function ($query): void {
                    $query->orderBy('order_index');
                },
                'workflow.steps',
                'pdfTemplate',
            ]);
        } elseif (!$isBlankTemplate && $submission->exists) {
            $submission->loadMissing([
                'approvals.user.position',
                'user.position',
                'values',
                'attachments.uploader',
                'formType.pdfTemplate',
            ]);

            if ($submission->formType) {
                $submission->formType->loadMissing([
                    'fields' => function ($query): void {
                        $query->orderBy('order_index');
                    },
                    'pdfTemplate',
                ]);
            }
        }

        $template = $template ?: ($submission->formType?->pdfTemplate ?: $this->getDefaultTemplate($submission));
        $formCode = $submission->formType?->code ?? '';

        $defaultCustomHtml = $this->getCustomHtmlForFormCode($formCode);
        $isCustomHcForm = $defaultCustomHtml !== null;

        $templateHtml = (string) ($template->custom_html ?? '');
        if ($formCode === 'FPRD' && $defaultCustomHtml !== null && (str_contains($templateHtml, '{{fprd_bottom_signatures}}') || !str_contains($templateHtml, '{{fprd_realisasi_signatures_box}}'))) {
            $templateHtml = $defaultCustomHtml;
        }
        if ($formCode === 'FBAP' && $defaultCustomHtml !== null && (!str_contains($templateHtml, '{{fbap_atasan_signatures}}') || !str_contains($templateHtml, '{{fbap_hr_signature}}') || str_contains($templateHtml, 'colspan="4"') || !str_contains($templateHtml, 'fbap-hr-separate-box'))) {
            $templateHtml = $defaultCustomHtml;
        }
        if ($formCode === 'FSPPD' && (str_contains($templateHtml, 'Penerima Tugas / Pemohon') || str_contains($templateHtml, 'Pemohon / Pemberi Tugas'))) {
            $templateHtml = str_replace(
                ['Penerima Tugas / Pemohon', 'Pemohon / Pemberi Tugas'],
                'Pemberi Tugas / Pemohon',
                $templateHtml
            );
        }

        $html = $templateHtml !== '' ? $templateHtml : ($defaultCustomHtml ?: $this->getDefaultHtmlTemplate());
        $css = $template->custom_css ?: ($isCustomHcForm ? $this->getUnifiedHcCss() : $this->getDefaultCss());
        $stageContext = $this->resolveApprovalStages($submission, $isBlankTemplate);

        if ($isBlankTemplate) {
            // Normalize combined submitter cells so blank preview does not show stray "/" or "()"
            $html = preg_replace(
                '/\{\{submitter_name\}\}\s*\(\s*\{\{(?:submitter_nip|submitter_employee_id)\}\}\s*\)/',
                '&nbsp;',
                $html
            ) ?? $html;
            $html = preg_replace(
                '/\{\{(?:submitter_division|submitter_department|submitter_position)\}\}\s*\/\s*\{\{(?:submitter_division|submitter_department|submitter_position)\}\}/',
                '&nbsp;',
                $html
            ) ?? $html;

            // Format signature name and position lines cleanly for blank write-in printing
            $html = preg_replace(
                '/\(\s*\{\{(?:submitter_name|atasan_name|hcm_name)\}\}\s*\)/',
                '( .............................. )',
                $html
            ) ?? $html;
            $html = preg_replace(
                '/<div\b([^>]*class=["\'][^"\']*\bsig-position\b[^"\']*["\'][^>]*)>\s*\{\{(?:submitter_position|atasan_position|hcm_position)\}\}\s*<\/div>/is',
                '<div$1>Jabatan: ....................</div>',
                $html
            ) ?? $html;
        } elseif (!$stageContext['has_atasan_stage'] || !$stageContext['has_hcm_stage']) {
            $html = $this->pruneOptionalSignatureColumns(
                $html,
                $stageContext['has_atasan_stage'],
                $stageContext['has_hcm_stage']
            );
        }

        $replacements = $this->buildReplacements($submission, $template, $isBlankTemplate, $stageContext);

        foreach ($replacements as $placeholder => $value) {
            $html = str_replace($placeholder, (string)$value, $html);
        }

        // Fallback injection for custom templates that do not have col-header-stamp
        $hcWatermarkHtml = $replacements['{{hc_verification_watermark}}'] ?? '';
        if ($hcWatermarkHtml && $hcWatermarkHtml !== '&nbsp;' && !str_contains($html, 'col-header-stamp')) {
            if (str_contains($html, 'class="col-title"')) {
                $html = preg_replace(
                    '/(<td\b[^>]*class=["\'][^"\']*\bcol-title\b[^"\']*["\'][^>]*>.*?<\/td>)/is',
                    '$1<td class="col-header-stamp" style="width: 22%; text-align: right; vertical-align: middle;">' . $hcWatermarkHtml . '</td>',
                    $html
                ) ?? $html;
            } elseif (str_contains($html, 'class="form-wrapper"')) {
                $html = preg_replace(
                    '/(<div\b[^>]*class=["\'][^"\']*\bform-wrapper\b[^"\']*["\'][^>]*>)/is',
                    '$1<div style="position: absolute; top: 8px; right: 10px; z-index: 9999;">' . $hcWatermarkHtml . '</div>',
                    $html
                ) ?? $html;
            }
        }

        if ($isBlankTemplate) {
            $html = preg_replace('/\{\{chk\.[a-zA-Z0-9_]+\.[a-zA-Z0-9_]+\}\}/', '<span class="chk-box">&nbsp;</span>', $html) ?? $html;
            $html = preg_replace('/\{\{terbilang\.[a-zA-Z0-9_]+\}\}/', '.................... Rupiah', $html) ?? $html;
            $html = preg_replace('/\{\{field\.[a-zA-Z0-9_]+\}\}/', '&nbsp;', $html) ?? $html;
        }

        $docTitle = $isBlankTemplate
            ? htmlspecialchars('Template Kosong - ' . ($submission->formType?->name ?? 'Formulir'))
            : htmlspecialchars((string)($submission->document_number ?: 'Dokumen'));

        $draftWatermarkOverlay = (!$isBlankTemplate && $formCode === 'FBAP' && !$submission->isFullyApproved())
            ? '<div class="fbap-draft-watermark" style="position: fixed; top: 40%; left: 24%; transform: rotate(-28deg); font-size: 76px; font-weight: bold; color: rgba(185, 28, 28, 0.16); letter-spacing: 12px; z-index: 9999; pointer-events: none; text-transform: uppercase;">DRAFT</div>'
            : '';

        return "<!DOCTYPE html>
<html>
<head>
    <meta charset=\"utf-8\">
    <title>{$docTitle}</title>
    <style>
        {$css}
    </style>
</head>
<body>
    {$draftWatermarkOverlay}
    {$html}
</body>
</html>";
    }

    /**
     * Render HTML for a blank printable form template containing all attributes without submission data.
     */
    public function renderBlankHtml(FormType $formType): string
    {
        $blankSubmission = $this->buildBlankSubmission($formType);
        $template = $formType->pdfTemplate ?: $this->getDefaultTemplate($blankSubmission);

        return $this->renderHtml($blankSubmission, $template, true);
    }

    /**
     * Stream a blank printable PDF template for admin layout verification.
     */
    public function streamBlankPdf(FormType $formType): Response
    {
        $blankSubmission = $this->buildBlankSubmission($formType);
        $template = $formType->pdfTemplate ?: $this->getDefaultTemplate($blankSubmission);
        $html = $this->renderHtml($blankSubmission, $template, true);

        $paperSize = $template->paper_size ?: 'A4';
        $orientation = $template->orientation ?: 'portrait';

        $pdf = Pdf::loadHTML($html)
            ->setPaper($paperSize, $orientation)
            ->setOption(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true]);

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '-', (string)($formType->form_identifier ?: $formType->code));
        return $pdf->stream("TEMPLATE-{$safeCode}.pdf");
    }

    /**
     * Construct an empty in-memory FormSubmission representing a blank form template.
     */
    protected function buildBlankSubmission(FormType $formType): FormSubmission
    {
        if ($formType->exists) {
            $formType->load([
                'fields' => function ($query): void {
                    $query->orderBy('order_index');
                },
                'workflow.steps',
                'pdfTemplate',
            ]);
        }

        $blankSubmission = new FormSubmission([
            'form_type_id' => $formType->id,
            'document_number' => $this->resolveBlankDocumentNumber($formType),
            'title' => $formType->name,
            'status' => FormSubmission::STATUS_DRAFT,
        ]);

        $blankSubmission->setRelation('formType', $formType);
        $blankSubmission->setRelation('values', collect());
        $blankSubmission->setRelation('attachments', collect());
        $blankSubmission->setRelation('approvals', collect());

        return $blankSubmission;
    }

    /**
     * Resolve automatically generated sequential document number for blank form templates.
     */
    protected function resolveBlankDocumentNumber(?FormType $formType): string
    {
        if ($formType) {
            return app(SubmissionService::class)->generateDocumentNumber($formType);
        }

        return 'SLI/DOC/' . now()->timezone('Asia/Jakarta')->format('Ym') . '/0001';
    }

    /**
     * Generate and download PDF instance
     */
    public function downloadPdf(FormSubmission $submission, ?User $actor = null)
    {
        $resolvedActor = $actor ?? auth()->user();
        if (!$submission->canDownloadPdf($resolvedActor instanceof User ? $resolvedActor : null)) {
            throw new Exception("PDF hanya dapat diunduh jika dokumen telah disetujui sepenuhnya oleh seluruh pejabat berwenang.");
        }

        $template = $submission->formType->pdfTemplate ?: $this->getDefaultTemplate($submission);
        $html = $this->renderHtml($submission, $template);

        $paperSize = $template->paper_size ?: 'A4';
        $orientation = $template->orientation ?: 'portrait';

        $pdf = Pdf::loadHTML($html)
            ->setPaper($paperSize, $orientation)
            ->setOption(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true]);

        $docLabel = $submission->document_number ?: ('DRAFT-' . $submission->id);
        $watermarkNote = ($submission->isFullyApproved() ? '' : ' (Watermark DRAFT)');

        AuditLog::log(
            action: 'DOWNLOAD_PDF',
            notes: "Unduh dokumen PDF #{$docLabel} ({$submission->formType->name}){$watermarkNote}.",
            auditable: $submission
        );

        $safeName = str_replace(['/', '\\'], '-', $docLabel) . '.pdf';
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

    /**
     * Build template placeholder replacement pairs for either blank or submitted forms.
     *
     * @param array<string, mixed>|null $stageContext
     * @return array<string, string>
     */
    protected function buildReplacements(
        FormSubmission $submission,
        PdfTemplate $template,
        bool $isBlankTemplate = false,
        ?array $stageContext = null
    ): array {
        if ($submission->formType) {
            $submission->formType->loadMissing([
                'fields' => function ($query): void {
                    $query->orderBy('order_index');
                },
            ]);
        }

        $fieldsTableHtml = $this->buildFieldsTableHtml($submission, $isBlankTemplate);
        $approvalsTableHtml = $this->buildApprovalsTableHtml($submission, $isBlankTemplate);
        $signaturesHtml = $this->buildSignaturesHtml($submission, $isBlankTemplate);

        $logoPath = public_path('images/logo-sli.png');
        $logoHtml = file_exists($logoPath)
            ? '<img src="data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) . '" style="height: 36px; width: auto;" alt="Logo SLI">'
            : '<div style="font-size: 18px; font-weight: bold; color: #007c36; letter-spacing: 0.5px;">PT SARANA LOGISTIK INDONESIA</div>';

        $formIdValue = htmlspecialchars((string)($submission->formType?->form_identifier ?: $submission->formType?->code ?: 'SLI-DMS-FORM'));

        if ($isBlankTemplate) {
            $autoDocNum = $submission->document_number ?: $this->resolveBlankDocumentNumber($submission->formType);

            $fsppdRecipientUser = null;
        $rawPenerimaTugas = $submission->getValue('penerima_tugas_nama');
        if ($rawPenerimaTugas !== null && is_numeric($rawPenerimaTugas)) {
            $fsppdRecipientUser = User::with(['position', 'department', 'division'])->find((int) $rawPenerimaTugas);
        }
        $fsppdPenerimaJabatan = trim((string) ($submission->getValue('penerima_tugas_jabatan') ?? ''));
        if ($fsppdPenerimaJabatan === '') {
            $fsppdPenerimaJabatan = $fsppdRecipientUser?->position?->name ?? $submitterPosition;
        }
        $fsppdPenerimaNip = trim((string) ($submission->getValue('penerima_tugas_nip') ?? ''));
        if ($fsppdPenerimaNip === '') {
            $fsppdPenerimaNip = $fsppdRecipientUser?->employee_id ?? (string) $submission->submitter_employee_id;
        }
        $fsppdPenerimaDeptDiv = $fsppdRecipientUser
            ? (($fsppdRecipientUser->department?->name ?? '-') . ' / ' . ($fsppdRecipientUser->division?->name ?? '-'))
            : (($submission->submitter_department_name ?? '-') . ' / ' . ($submission->submitter_division_name ?? '-'));

        $replacements = [
                '{{company_logo}}' => $logoHtml,
                '{{form_id}}' => $formIdValue,
                '{{document_number}}' => htmlspecialchars((string)$autoDocNum),
                '{{form_name}}' => htmlspecialchars((string)($submission->formType?->name ?? 'Dokumen Internal')),
                '{{category}}' => htmlspecialchars((string)($submission->formType?->category ?? 'Umum')),
                '{{submitter_name}}' => '&nbsp;',
                '{{submitter_nip}}' => '&nbsp;',
                '{{submitter_employee_id}}' => '&nbsp;',
                '{{submitter_division}}' => '&nbsp;',
                '{{submitter_department}}' => '&nbsp;',
                '{{submitter_position}}' => '&nbsp;',
                '{{submitter_email}}' => '&nbsp;',
                '{{submission_date}}' => '..../..../........',
                '{{completion_date}}' => '..../..../........',
                '{{timestamp_generated}}' => 'Template Formulir Kosong Resmi',
                '{{tanggal_mulai}}' => '..../..../........',
                '{{tanggal_selesai}}' => '..../..../........',
                '{{jumlah_hari}}' => '......',
                '{{sisa_cuti}}' => '......',
                '{{no_telepon}}' => '&nbsp;',
                '{{alasan_cuti}}' => '&nbsp;',
                '{{pegawai_pengganti_name}}' => '&nbsp;',
                '{{pegawai_pengganti_signature}}' => '&nbsp;',
                '{{tanggal_surat}}' => '..../..../........',
                '{{pemohon_signature}}' => '&nbsp;',
                '{{atasan_name}}' => '..............................',
                '{{atasan_position}}' => 'Jabatan: ....................',
                '{{atasan_signature}}' => '&nbsp;',
                '{{hcm_name}}' => '..............................',
                '{{hcm_position}}' => 'Jabatan: ....................',
                '{{hcm_signature}}' => '&nbsp;',
                '{{approval_notes}}' => '&nbsp;',
                '{{document_status_label}}' => 'FORMULIR KOSONG (TEMPLATE)',
                '{{header_badge_label}}' => 'TEMPLATE FORM KOSONG',
                '{{fields_table}}' => $fieldsTableHtml,
                '{{attachments_table}}' => '',
                '{{approvals_table}}' => $approvalsTableHtml,
                '{{approval_signatures}}' => $signaturesHtml,
                '{{footer_text}}' => htmlspecialchars((string)($template->footer_text ?: 'Dibuat oleh IT Support PT. Sarana Logistik Indonesia 2026')),
                '{{field.biaya_lain_lain_subtotal}}' => 'Rp ....................',
                '{{hc_verification_watermark}}' => '&nbsp;',
                '{{bap_hari}}' => '..........',
                '{{bap_tanggal_num}}' => '....',
                '{{bap_bulan}}' => '..........',
                '{{bap_tahun}}' => '....',
                '{{fbap_atasan_signatures}}' => '<div style="height:38px; padding-top:4px;">&nbsp;</div><div style="font-weight:bold; margin-top:4px;">( Atasan / General Manager )</div>',
                '{{fbap_bod_signatures}}' => $this->buildFbapBodSignaturesHtml(null),
                '{{fbap_hr_signature}}' => '<div style="height:38px; padding-top:4px;">&nbsp;</div><div style="font-weight:bold; margin-top:4px;">( HR Manager )</div>',
                '{{fprd_project_manager_sig}}' => '&nbsp;',
                '{{fprd_project_gm_sig}}' => '&nbsp;',
                '{{fprd_nonproject_gm_sig}}' => '&nbsp;',
                '{{fprd_nonproject_bod_sig}}' => '&nbsp;',
                '{{fprd_pengajuan_hc_sig}}' => '&nbsp;',
                '{{fprd_pengajuan_fin_sig}}' => '&nbsp;',
                '{{fprd_realisasi_hc_sig}}' => '&nbsp;',
                '{{fprd_realisasi_fin_sig}}' => '&nbsp;',
                '{{fprd_realisasi_signatures_box}}' => '<table style="width: 100%; border-collapse: collapse; font-size: 9px;"><tr><td style="width: 50%; border-right: 1px solid #000; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">&nbsp;</td><td style="width: 50%; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">&nbsp;</td></tr><tr><td style="width: 50%; border-top: 1px solid #000; border-right: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">HC Manager</td><td style="width: 50%; border-top: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">Finance Manager</td></tr></table>',
                '{{fprd_bottom_signatures}}' => $this->buildFprdBottomSignaturesHtml(null, true),
                '{{fbpd_bottom_signatures}}' => $this->buildFbpdBottomSignaturesHtml(null, true),
                '{{field.transportasi_lainnya_inline}}' => '(....................)',
                '{{field.penginapan_lainnya_inline}}' => '(....................)',
                '{{fsppd_penerima_jabatan}}' => '&nbsp;',
                '{{fsppd_penerima_nip}}' => '&nbsp;',
                '{{fsppd_penerima_dept_div}}' => '&nbsp;',
            ];

            if ($submission->formType) {
                foreach ($submission->formType->fields as $f) {
                    $replacements["{{field.{$f->name}}}"] = $this->formatBlankFieldPlaceholder($f);
                    $replacements["{{field.{$f->name}_raw}}"] = '';
                    $replacements["{{terbilang.{$f->name}}}"] = '.................... Rupiah';
                    if (is_array($f->options)) {
                        foreach ($f->options as $opt) {
                            $optVal = $opt['value'] ?? $opt['label'] ?? '';
                            $replacements["{{chk.{$f->name}.{$optVal}}}"] = '<span class="chk-box">&nbsp;</span>';
                        }
                    }
                }
            }

            return $replacements;
        }

        // Specific placeholders for Form Cuti (FPC) and custom templates
        $rawTglMulaiVal = $submission->getValue('tanggal_mulai');
        $rawTglSelesaiVal = $submission->getValue('tanggal_selesai');
        $rawTglMulai = is_scalar($rawTglMulaiVal) ? (string) $rawTglMulaiVal : null;
        $rawTglSelesai = is_scalar($rawTglSelesaiVal) ? (string) $rawTglSelesaiVal : null;
        $isoTglMulai = FormSubmission::normalizeDateIso($rawTglMulai);
        $formattedTglMulai = FormSubmission::formatDateDisplay($rawTglMulai);
        $formattedTglSelesai = FormSubmission::formatDateDisplay($rawTglSelesai);
        $jumlahHari = (string)($submission->getValue('jumlah_hari') ?? '0');

        $stageContext = $stageContext ?? $this->resolveApprovalStages($submission, false);
        $user = $stageContext['user'];
        $leaveYear = $isoTglMulai ? (int) substr($isoTglMulai, 0, 4) : (int) date('Y');

        $sisaCuti = $submission->getValue('sisa_cuti');
        if ($sisaCuti === null && $user) {
            $usedBefore = $user->getUsedAnnualLeaveDays($leaveYear, $submission->id);
            $quota = $user->getAnnualLeaveQuota($leaveYear);
            $sisaCuti = (string)($quota - $usedBefore - (int)$jumlahHari);
        }

        $noTelepon = $submission->getValue('no_telepon') ?: ($user?->phone ?? '-');
        $alasanCuti = nl2br(htmlspecialchars($submission->getValue('alasan_cuti') ?? '-'));
        $alasanIzin = nl2br(htmlspecialchars($submission->getValue('alasan_izin') ?? '-'));

        $penggantiId = $submission->getValue('pegawai_pengganti');
        $penggantiUser = is_numeric($penggantiId) ? User::find($penggantiId) : null;
        $penggantiName = $penggantiUser ? $penggantiUser->name : ($penggantiId ?: '-');

        /** @var Collection<int, FormApproval> $approvals */
        $approvals = $stageContext['approvals'];
        /** @var ?FormApproval $stepPengganti */
        $stepPengganti = $stageContext['step_pengganti'];
        /** @var ?FormApproval $stepAtasan */
        $stepAtasan = $stageContext['step_atasan'];
        /** @var ?FormApproval $stepHcm */
        $stepHcm = $stageContext['step_hcm'];
        $hasAtasanStage = $stageContext['has_atasan_stage'];
        $hasHcmStage = $stageContext['has_hcm_stage'];

        if ($stepPengganti && $stepPengganti->status === 'approved') {
            $penggantiSig = '<div style="color: #166534; font-weight: bold; font-family: \'Courier New\', monospace; font-size: 10px;">[VERIFIKASI DIGITAL VALID]<br><span style="color:#64748b; font-size:8px; font-family: Arial;">' . ($stepPengganti->decided_at ? $stepPengganti->decided_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : '') . '</span></div>';
        } else {
            $penggantiSig = '<div style="color: #94a3b8; font-style: italic; font-size: 10px;">[Belum Ditandatangani]</div>';
        }

        // Submitter Signature & Position
        $pemohonSig = '<div style="color: #0284c7; font-weight: bold; font-family: \'Courier New\', monospace; font-size: 10px;">[SIGNED ELEKTRONIK]<br><span style="color:#64748b; font-size:8px; font-family: Arial;">' . ($submission->submitted_at ? $submission->submitted_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : '') . '</span></div>';
        $submitterPosition = $submission->submitter_position_name ?: ($user?->position?->name ?? '-');

        if ($stepAtasan) {
            $atasanName = $stepAtasan->verifier_name;
            $atasanPosition = ($stepAtasan->verifier_position)
                ? $stepAtasan->verifier_position
                : ($stepAtasan->user?->position?->name ?? 'Atasan / General Manager');
            if ($stepAtasan->status === 'approved') {
                $atasanSig = '<div style="color: #166534; font-weight: bold; font-family: \'Courier New\', monospace; font-size: 10px;">[VERIFIKASI VALID]<br><span style="color:#64748b; font-size:8px; font-family: Arial;">' . ($stepAtasan->decided_at ? $stepAtasan->decided_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : '') . '</span></div>';
            } else {
                $atasanSig = '<div style="color: #94a3b8; font-style: italic; font-size: 10px;">[Menunggu Verifikasi Atasan]</div>';
            }
        } elseif (!$hasAtasanStage) {
            $atasanName = '';
            $atasanPosition = '';
            $atasanSig = '';
        } else {
            $atasanName = 'General Manager';
            $atasanPosition = 'General Manager Divisi';
            $atasanSig = '<div style="color: #94a3b8; font-style: italic; font-size: 10px;">[Menunggu Verifikasi Atasan]</div>';
        }

        if ($stepHcm) {
            $hcmName = $stepHcm->verifier_name;
            $hcmPosition = ($stepHcm->verifier_position)
                ? $stepHcm->verifier_position
                : ($stepHcm->user?->position?->name ?? 'HR MANAGER - SLI');
            if ($stepHcm->status === 'approved') {
                $hcmSig = '<div style="color: #166534; font-weight: bold; font-family: \'Courier New\', monospace; font-size: 10px;">[VERIFIKASI VALID]<br><span style="color:#64748b; font-size:8px; font-family: Arial;">' . ($stepHcm->decided_at ? $stepHcm->decided_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : '') . '</span></div>';
            } else {
                $hcmSig = '<div style="color: #94a3b8; font-style: italic; font-size: 10px;">[Menunggu Final Approval HCM]</div>';
            }
        } elseif (!$hasHcmStage) {
            $hcmName = '';
            $hcmPosition = '';
            $hcmSig = '';
        } else {
            $hcmName = 'IMELDA INGKIRIWANG';
            $hcmPosition = 'HR MANAGER - SLI';
            $hcmSig = '<div style="color: #94a3b8; font-style: italic; font-size: 10px;">[Menunggu Final Approval HCM]</div>';
        }

        // Submission date for signature block in dd/mm/yyyy (Asia/Jakarta WIB)
        $subDate = ($submission->submitted_at ?: now())->copy()->timezone('Asia/Jakarta');
        $tanggalSurat = $subDate->format('d/m/Y');

        // Approval notes (verifier notes + HR fallback + Admin approval reassignment notes)
        $notes = [];
        foreach ($approvals as $appr) {
            if ($appr->notes) {
                $notes[] = "<b>{$appr->step_name} ({$appr->verifier_name}):</b> " . htmlspecialchars($appr->notes);
            }
        }
        $catatanHrFallback = trim((string) ($submission->getValue('catatan_hr') ?? ''));
        if ($catatanHrFallback !== '') {
            $notes[] = '<b>Catatan HR:</b> ' . htmlspecialchars($catatanHrFallback);
        }
        $reassignHistories = $submission->relationLoaded('histories')
            ? $submission->histories->where('action', 'REASSIGN')
            : $submission->histories()->where('action', 'REASSIGN')->orderBy('id')->get();
        foreach ($reassignHistories as $rh) {
            $meta = is_array($rh->metadata) ? $rh->metadata : [];
            $docNote = (string) ($meta['document_note'] ?? '');
            if ($docNote === '' && !empty($meta['old_name']) && !empty($meta['new_name'])) {
                $docNote = "Approval diganti dari {$meta['old_name']} (" . ($meta['old_position'] ?? '-') . ") menjadi {$meta['new_name']} (" . ($meta['new_position'] ?? '-') . ") dengan persetujuan atasan.\n\nAlasan Pengalihan: " . ($meta['reason'] ?? '-');
            }
            if ($docNote !== '') {
                $notes[] = nl2br(htmlspecialchars($docNote));
            }
        }
        $approvalNotes = !empty($notes) ? implode('<br><br>', $notes) : '<span style="color:#94a3b8; font-style:italic;">Tidak ada catatan khusus dari verifier.</span>';

        // Watermark verifikasi resmi oleh Human Capital (jika sudah diverifikasi oleh HC)
        $hcWatermarkHtml = '&nbsp;';
        if (!$isBlankTemplate && $submission->exists) {
            $hcConf = $submission->relationLoaded('hcConfirmation')
                ? $submission->hcConfirmation
                : $submission->hcConfirmation()->first();

            if ($hcConf && $hcConf->isVerified()) {
                $verifierName = $hcConf->checkedBy?->name ?? ($hcConf->recipient?->name ?? 'Human Capital');
                $verifierNameEsc = htmlspecialchars(strtoupper((string)$verifierName));
                $checkedDate = $hcConf->checked_at
                    ? $hcConf->checked_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                    : now()->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB';

                $hcWatermarkHtml = '
<div style="border: 1.5px solid #007c36; background-color: #f0fdf4; padding: 4px 6px; border-radius: 4px; text-align: center; display: inline-block; line-height: 1.25; min-width: 120px; font-family: Arial, Helvetica, sans-serif;">
    <div style="font-size: 7.5px; font-weight: 800; color: #007c36; text-transform: uppercase; letter-spacing: 0.4px;">
        <span style="font-family: \'DejaVu Sans\', Arial, sans-serif; font-size: 8.5px; font-weight: bold; color: #007c36; margin-right: 1px;">&#10004;</span> SUDAH DIVERIFIKASI
    </div>
    <div style="font-size: 7.5px; font-weight: bold; color: #0f172a; margin-top: 1px;">
        OLEH: ' . $verifierNameEsc . '
    </div>
    <div style="font-size: 6.5px; color: #007c36; font-weight: 600; text-transform: uppercase; letter-spacing: 0.2px;">
        HUMAN CAPITAL
    </div>
    <div style="font-size: 6px; color: #64748b; margin-top: 0.5px;">
        ' . $checkedDate . '
    </div>
</div>';
            }
        }

        $bapParts = $this->resolveBapDateParts($submission);
        $stepBod = $stageContext['step_bod'] ?? null;
        $bodSteps = $stageContext['bod_steps'] ?? ($stepBod ? collect([$stepBod]) : collect());
        $stepFinance = $stageContext['step_finance'] ?? null;
        $fprdSigs = $this->buildFprdSignaturePlaceholders($submission, $stepAtasan, $stepHcm, $stepFinance, $stepBod, $bodSteps);

        $transLainRaw = trim((string) ($submission->getValue('transportasi_lainnya') ?? ''));
        $transLainInline = $transLainRaw !== ''
            ? '<strong>(' . htmlspecialchars($transLainRaw) . ')</strong>'
            : '';

        $penginapanLainRaw = trim((string) ($submission->getValue('penginapan_lainnya') ?? ''));
        $penginapanLainInline = $penginapanLainRaw !== ''
            ? '<strong>(' . htmlspecialchars($penginapanLainRaw) . ')</strong>'
            : '';

        $fsppdRecipientUser = null;
        $rawPenerimaTugas = $submission->getValue('penerima_tugas_nama');
        if ($rawPenerimaTugas !== null && is_numeric($rawPenerimaTugas)) {
            $fsppdRecipientUser = User::with(['position', 'department', 'division'])->find((int) $rawPenerimaTugas);
        }
        $fsppdPenerimaJabatan = trim((string) ($submission->getValue('penerima_tugas_jabatan') ?? ''));
        if ($fsppdPenerimaJabatan === '') {
            $fsppdPenerimaJabatan = $fsppdRecipientUser?->position?->name ?? $submitterPosition;
        }
        $fsppdPenerimaNip = trim((string) ($submission->getValue('penerima_tugas_nip') ?? ''));
        if ($fsppdPenerimaNip === '') {
            $fsppdPenerimaNip = $fsppdRecipientUser?->employee_id ?? (string) $submission->submitter_employee_id;
        }
        $fsppdPenerimaDeptDiv = $fsppdRecipientUser
            ? (($fsppdRecipientUser->department?->name ?? '-') . ' / ' . ($fsppdRecipientUser->division?->name ?? '-'))
            : (($submission->submitter_department_name ?? '-') . ' / ' . ($submission->submitter_division_name ?? '-'));

        $replacements = [
            '{{company_logo}}' => $logoHtml,
            '{{form_id}}' => $formIdValue,
            '{{document_number}}' => $submission->document_number ?? 'DRAFT/UNNUMBERED',
            '{{form_name}}' => $submission->formType?->name ?? 'Dokumen Internal',
            '{{category}}' => $submission->formType?->category ?? 'Umum',
            '{{submitter_name}}' => htmlspecialchars((string)$submission->submitter_name),
            '{{submitter_nip}}' => htmlspecialchars((string)$submission->submitter_employee_id),
            '{{submitter_employee_id}}' => htmlspecialchars((string)$submission->submitter_employee_id),
            '{{submitter_division}}' => htmlspecialchars((string)($submission->submitter_division_name ?? '-')),
            '{{submitter_department}}' => htmlspecialchars((string)($submission->submitter_department_name ?? '-')),
            '{{submitter_position}}' => htmlspecialchars((string)$submitterPosition),
            '{{submitter_email}}' => htmlspecialchars((string)($submission->submitter_email ?? '-')),
            '{{submission_date}}' => $submission->submitted_at ? $submission->submitted_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB' : now()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB',
            '{{completion_date}}' => $submission->completed_at ? $submission->completed_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB' : '-',
            '{{timestamp_generated}}' => now()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB',
            '{{tanggal_mulai}}' => $formattedTglMulai,
            '{{tanggal_selesai}}' => $formattedTglSelesai,
            '{{jumlah_hari}}' => (string)$jumlahHari,
            '{{sisa_cuti}}' => (string)$sisaCuti,
            '{{no_telepon}}' => htmlspecialchars((string)$noTelepon),
            '{{alasan_cuti}}' => $alasanCuti,
            '{{alasan_izin}}' => $alasanIzin,
            '{{pegawai_pengganti_name}}' => htmlspecialchars((string)$penggantiName),
            '{{pegawai_pengganti_signature}}' => $penggantiSig,
            '{{tanggal_surat}}' => $tanggalSurat,
            '{{pemohon_signature}}' => $pemohonSig,
            '{{atasan_name}}' => htmlspecialchars((string)$atasanName),
            '{{atasan_position}}' => htmlspecialchars((string)$atasanPosition),
            '{{atasan_signature}}' => $atasanSig,
            '{{hcm_name}}' => htmlspecialchars((string)$hcmName),
            '{{hcm_position}}' => htmlspecialchars((string)$hcmPosition),
            '{{hcm_signature}}' => $hcmSig,
            '{{approval_notes}}' => $approvalNotes,
            '{{document_status_label}}' => 'APPROVED & COMPLETED',
            '{{header_badge_label}}' => 'RESMI / TERVALIDASI',
            '{{fields_table}}' => $fieldsTableHtml,
            '{{attachments_table}}' => $this->buildAttachmentsTableHtml($submission),
            '{{approvals_table}}' => $approvalsTableHtml,
            '{{approval_signatures}}' => $signaturesHtml,
            '{{footer_text}}' => $template->footer_text ?: 'Dibuat oleh IT Support PT. Sarana Logistik Indonesia 2026',
            '{{field.biaya_lain_lain_subtotal}}' => FormSubmission::formatCurrencyDisplay(0),
            '{{hc_verification_watermark}}' => $hcWatermarkHtml,
            '{{bap_hari}}' => $bapParts['hari'],
            '{{bap_tanggal_num}}' => $bapParts['tanggal'],
            '{{bap_bulan}}' => $bapParts['bulan'],
            '{{bap_tahun}}' => $bapParts['tahun'],
            '{{fbap_atasan_signatures}}' => $this->buildFbapAtasanSignaturesHtml($submission),
            '{{fbap_bod_signatures}}' => $this->buildFbapBodSignaturesHtml($bodSteps->isNotEmpty() ? $bodSteps : ($this->isBodApproval($stepAtasan) ? collect([$stepAtasan]) : collect())),
            '{{fbap_hr_signature}}' => $this->buildFbapHrSignatureHtml($submission, $stepHcm),
            '{{fprd_project_manager_sig}}' => $fprdSigs['project_manager'],
            '{{fprd_project_gm_sig}}' => $fprdSigs['project_gm'],
            '{{fprd_nonproject_gm_sig}}' => $fprdSigs['nonproject_gm'],
            '{{fprd_nonproject_bod_sig}}' => $fprdSigs['nonproject_bod'],
            '{{fprd_pengajuan_hc_sig}}' => $fprdSigs['pengajuan_hc'],
            '{{fprd_pengajuan_fin_sig}}' => $fprdSigs['pengajuan_fin'],
            '{{fprd_realisasi_hc_sig}}' => $fprdSigs['realisasi_hc'],
            '{{fprd_realisasi_fin_sig}}' => $fprdSigs['realisasi_fin'],
            '{{fprd_realisasi_signatures_box}}' => $fprdSigs['realisasi_signatures_box'],
            '{{fprd_bottom_signatures}}' => $this->buildFprdBottomSignaturesHtml($submission, false),
            '{{fbpd_bottom_signatures}}' => $this->buildFbpdBottomSignaturesHtml($submission, false),
            '{{field.transportasi_lainnya_inline}}' => $transLainInline,
            '{{field.penginapan_lainnya_inline}}' => $penginapanLainInline,
            '{{fsppd_penerima_jabatan}}' => htmlspecialchars((string) $fsppdPenerimaJabatan),
            '{{fsppd_penerima_nip}}' => htmlspecialchars((string) $fsppdPenerimaNip),
            '{{fsppd_penerima_dept_div}}' => htmlspecialchars((string) $fsppdPenerimaDeptDiv),
        ];

        // Index form fields by name and pre-initialize placeholders to avoid raw {{field.x}}
        $fieldsByName = [];
        $isFprdForm = strtoupper((string) ($submission->formType?->code ?? '')) === 'FPRD';
        if ($submission->formType) {
            foreach ($submission->formType->fields as $f) {
                $fieldsByName[$f->name] = $f;
                $replacements["{{field.{$f->name}}}"] = $isFprdForm ? '&nbsp;' : '-';
                $replacements["{{field.{$f->name}_raw}}"] = '';
                $replacements["{{terbilang.{$f->name}}}"] = 'Nol Rupiah';
                if (is_array($f->options)) {
                    foreach ($f->options as $opt) {
                        $optVal = $opt['value'] ?? $opt['label'] ?? '';
                        $replacements["{{chk.{$f->name}.{$optVal}}}"] = '<span class="chk-box">&nbsp;</span>';
                    }
                }
            }
        }

        // Populate dynamic field placeholders cleanly
        foreach ($submission->values as $val) {
            $fieldDef = $fieldsByName[$val->field_name] ?? null;
            $parsed = json_decode($val->value, true);
            $isJsonArray = json_last_error() === JSON_ERROR_NONE && is_array($parsed);
            $replacements["{{field.{$val->field_name}_raw}}"] = htmlspecialchars((string)$val->value);

            if ($isJsonArray) {
                // Repeater table
                if (!empty($parsed) && isset($parsed[0]) && is_array($parsed[0])) {
                    $headers = array_keys($parsed[0]);
                    $repColTypes = [];
                    if ($fieldDef && is_array($fieldDef->repeater_columns)) {
                        foreach ($fieldDef->repeater_columns as $rc) {
                            if (!empty($rc['name'])) {
                                $repColTypes[(string) $rc['name']] = (string) ($rc['type'] ?? 'text');
                            }
                        }
                    }

                    $currencyCols = [];
                    foreach ($headers as $h) {
                        if (in_array($h, ['nominal', 'biaya', 'subtotal'], true) || ($repColTypes[$h] ?? '') === 'currency') {
                            $currencyCols[] = $h;
                        }
                    }
                    $primaryCurrencyCol = $currencyCols[0] ?? null;
                    $hasNominal = $primaryCurrencyCol !== null;
                    $sumNominal = 0.0;

                    $tableHtml = '<table class="table-inner" style="width:100%; border-collapse:collapse;">';
                    $tableHtml .= '<thead><tr style="background:#f1f5f9;">';
                    $tableHtml .= '<th style="border:1px solid #000; padding:4px 6px; font-size:10px; width:28px; text-align:center;">No</th>';
                    foreach ($headers as $h) {
                        $isCurrencyCol = in_array($h, $currencyCols, true);
                        $align = $isCurrencyCol ? 'text-align:right;' : 'text-align:left;';
                        $tableHtml .= "<th style=\"border:1px solid #000; padding:4px 6px; font-size:10px; text-transform:capitalize; {$align}\">" . str_replace('_', ' ', (string) $h) . "</th>";
                    }
                    $tableHtml .= '</tr></thead><tbody>';

                    foreach ($parsed as $idx => $row) {
                        $tableHtml .= '<tr>';
                        $tableHtml .= '<td style="border:1px solid #000; padding:4px 6px; font-size:10px; text-align:center;">' . ($idx + 1) . '</td>';
                        foreach ($headers as $h) {
                            $cellVal = $row[$h] ?? '';
                            $isCurrencyCol = in_array($h, $currencyCols, true);
                            $isDateCol = (($repColTypes[$h] ?? '') === 'date' || FormSubmission::isDateFieldOrName(null, (string) $h));
                            $isTimeCol = (($repColTypes[$h] ?? '') === 'time' || FormSubmission::isTimeFieldOrName(null, (string) $h));

                            if ($isCurrencyCol) {
                                $isEmptyOptionalCurrency = ($h === 'estimasi_harga' && ($cellVal === '' || $cellVal === null));
                                if ($isEmptyOptionalCurrency) {
                                    $tableHtml .= '<td style="border:1px solid #000; padding:4px 6px; font-size:10px; text-align:right; color:#64748b;">-</td>';
                                } else {
                                    $numVal = FormSubmission::parseNumericValue($cellVal);
                                    if ($h === $primaryCurrencyCol) {
                                        $sumNominal += $numVal;
                                    }
                                    $formattedCell = FormSubmission::formatCurrencyDisplay($numVal);
                                    $tableHtml .= "<td style=\"border:1px solid #000; padding:4px 6px; font-size:10px; text-align:right; font-weight:bold; white-space:nowrap;\">{$formattedCell}</td>";
                                }
                            } elseif ($isDateCol && !empty($cellVal) && is_scalar($cellVal)) {
                                $tableHtml .= "<td style=\"border:1px solid #000; padding:4px 6px; font-size:10px;\">" . htmlspecialchars(FormSubmission::formatDateDisplay((string) $cellVal, '-')) . "</td>";
                            } elseif ($isTimeCol && !empty($cellVal) && is_scalar($cellVal)) {
                                $tableHtml .= "<td style=\"border:1px solid #000; padding:4px 6px; font-size:10px;\">" . htmlspecialchars(FormSubmission::normalizeTime24h((string) $cellVal) ?? (string) $cellVal) . "</td>";
                            } else {
                                $tableHtml .= "<td style=\"border:1px solid #000; padding:4px 6px; font-size:10px;\">" . htmlspecialchars((string)$cellVal) . "</td>";
                            }
                        }
                        $tableHtml .= '</tr>';
                    }

                    $showSummaryFooter = $hasNominal && ($primaryCurrencyCol !== 'estimasi_harga' || $sumNominal > 0);
                    if ($showSummaryFooter) {
                        $totalLabel = match ($val->field_name) {
                            'rincian_biaya' => 'TOTAL BIAYA PELATIHAN',
                            'daftar_barang' => 'TOTAL ESTIMASI HARGA',
                            default => 'TOTAL RINCIAN BIAYA',
                        };
                        $formattedSum = FormSubmission::formatCurrencyDisplay($sumNominal);
                        $terbilangStr = FormSubmission::terbilang($sumNominal);

                        $tableHtml .= '<tr style="background:#f8fafc;">';
                        $tableHtml .= '<td colspan="' . count($headers) . '" style="border:1px solid #000; padding:5px 6px; font-size:10.5px; text-align:right; font-weight:bold;">' . $totalLabel . '</td>';
                        $tableHtml .= '<td style="border:1px solid #000; padding:5px 6px; font-size:10.5px; text-align:right; font-weight:bold; white-space:nowrap;">' . $formattedSum . '</td>';
                        $tableHtml .= '</tr>';
                        $tableHtml .= '<tr style="background:#fbf9f5;">';
                        $tableHtml .= '<td colspan="' . (count($headers) + 1) . '" style="border:1px solid #000; padding:4px 6px; font-size:9.5px; text-align:right; font-style:italic;"><strong>Terbilang:</strong> ' . htmlspecialchars($terbilangStr) . '</td>';
                        $tableHtml .= '</tr>';

                        $replacements["{{terbilang.{$val->field_name}}}"] = htmlspecialchars($terbilangStr);
                        if ($val->field_name === 'biaya_lain_lain') {
                            $replacements['{{field.biaya_lain_lain_subtotal}}'] = $formattedSum;
                        }
                    }

                    $tableHtml .= '</tbody></table>';
                    $replacements["{{field.{$val->field_name}}}"] = $tableHtml;
                } elseif (empty($parsed) && $fieldDef && $fieldDef->type === 'table_repeater') {
                    $replacements["{{field.{$val->field_name}}}"] = '<span style="color:#64748b; font-style:italic;">- (Tidak ada rincian tambahan)</span>';
                    $replacements["{{terbilang.{$val->field_name}}}"] = 'Nol Rupiah';
                    if ($val->field_name === 'biaya_lain_lain') {
                        $replacements['{{field.biaya_lain_lain_subtotal}}'] = FormSubmission::formatCurrencyDisplay(0);
                    }
                } elseif (($fieldDef && $fieldDef->type === 'date_range') || (array_key_exists('start', $parsed) && array_key_exists('end', $parsed))) {
                    $replacements["{{field.{$val->field_name}}}"] = htmlspecialchars(FormSubmission::formatDateRangeDisplay($parsed));
                } else {
                    // Array (e.g., multiple_checkbox)
                    $labels = [];
                    foreach ($parsed as $item) {
                        $replacements["{{chk.{$val->field_name}.{$item}}}"] = '<span class="chk-box chk-on">V</span>';
                        $lbl = $item;
                        if ($fieldDef && is_array($fieldDef->options)) {
                            foreach ($fieldDef->options as $opt) {
                                if (($opt['value'] ?? '') == $item) {
                                    $lbl = $opt['label'] ?? $item;
                                    break;
                                }
                            }
                        }
                        $labels[] = htmlspecialchars((string)$lbl);
                    }
                    $replacements["{{field.{$val->field_name}}}"] = !empty($labels) ? implode(', ', $labels) : '-';
                }
            } else {
                $rawStr = (string)$val->value;
                if ($rawStr !== '') {
                    $replacements["{{chk.{$val->field_name}.{$rawStr}}}"] = '<span class="chk-box chk-on">V</span>';
                }

                if ($rawStr === '') {
                    $formatted = $isFprdForm ? '&nbsp;' : '-';
                } elseif ($fieldDef && in_array($fieldDef->type, ['radio', 'select']) && is_array($fieldDef->options)) {
                    $mapped = $rawStr;
                    foreach ($fieldDef->options as $opt) {
                        if (($opt['value'] ?? '') == $rawStr) {
                            $mapped = $opt['label'] ?? $rawStr;
                            break;
                        }
                    }
                    $formatted = htmlspecialchars((string)$mapped);
                } elseif (
                    ($fieldDef && $fieldDef->type === 'date')
                    || preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawStr) === 1
                    || FormSubmission::isDateFieldOrName($fieldDef, (string) $val->field_name)
                ) {
                    $formatted = htmlspecialchars(FormSubmission::formatDateDisplay($rawStr));
                } elseif (FormSubmission::isTimeFieldOrName($fieldDef, (string) $val->field_name)) {
                    $formatted = htmlspecialchars(FormSubmission::normalizeTime24h($rawStr) ?? $rawStr);
                } elseif (
                    ($fieldDef && $fieldDef->type === 'currency')
                    || ($val->field_name === 'biaya_lain_lain' && is_numeric($rawStr))
                ) {
                    $numVal = FormSubmission::parseNumericValue($rawStr);
                    $formatted = FormSubmission::formatCurrencyDisplay($numVal);
                    $terbilangStr = FormSubmission::terbilang($numVal);
                    $replacements["{{terbilang.{$val->field_name}}}"] = htmlspecialchars($terbilangStr);
                    if ($val->field_name === 'biaya_lain_lain') {
                        $replacements['{{field.biaya_lain_lain_subtotal}}'] = $formatted;
                    }
                } elseif ($fieldDef && $fieldDef->type === 'employee_selector' && is_numeric($rawStr)) {
                    $empUser = User::find((int) $rawStr);
                    $formatted = htmlspecialchars($empUser ? $empUser->name : $rawStr);
                } elseif ($fieldDef && $fieldDef->type === 'textarea') {
                    $formatted = nl2br(htmlspecialchars($rawStr));
                } else {
                    $formatted = htmlspecialchars($rawStr);
                }

                $replacements["{{field.{$val->field_name}}}"] = $formatted;
            }
        }

        return $replacements;
    }

    /**
     * Format an empty field attribute placeholder for blank form PDF printing.
     */
    protected function formatBlankFieldPlaceholder(FormField $field): string
    {
        if ($field->type === 'table_repeater') {
            return $this->buildBlankRepeaterTableHtml($field);
        }

        if (in_array($field->type, ['radio', 'select', 'multiple_checkbox'], true) && is_array($field->options) && !empty($field->options)) {
            $parts = [];
            $maxLen = 0;
            foreach ($field->options as $opt) {
                $optLabel = (string)($opt['label'] ?? $opt['value'] ?? '');
                $maxLen = max($maxLen, mb_strlen($optLabel));
                $parts[] = '<span class="chk-box">&nbsp;</span>&#160;' . htmlspecialchars($optLabel);
            }
            $separator = (count($parts) >= 3 && $maxLen > 24) ? '<br>' : ' &nbsp;&nbsp; ';
            return '<span style="line-height: 1.55;">' . implode($separator, $parts) . '</span>';
        }

        return match ($field->type) {
            'date' => '..../..../........',
            'date_range' => '..../..../........ s/d ..../..../........',
            'time' => '.... : ....',
            'currency' => 'Rp ....................',
            'number' => '......',
            default => '&nbsp;',
        };
    }

    /**
     * Build a structured empty grid table for table_repeater fields when printing blank forms.
     */
    protected function buildBlankRepeaterTableHtml(FormField $field): string
    {
        $columns = is_array($field->repeater_columns) && !empty($field->repeater_columns)
            ? $field->repeater_columns
            : [['name' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text']];

        $currencyColIndex = null;
        foreach ($columns as $idx => $col) {
            $cName = (string)($col['name'] ?? '');
            $cType = (string)($col['type'] ?? 'text');
            if ($cName === 'nominal' || $cType === 'currency') {
                $currencyColIndex = $idx;
                break;
            }
        }

        $html = '<table class="table-inner" style="width:100%; border-collapse:collapse;">';
        $html .= '<thead><tr style="background:#f1f5f9;">';
        $html .= '<th style="border:1px solid #000; padding:4px 6px; font-size:10px; width:28px; text-align:center;">No</th>';

        foreach ($columns as $col) {
            $cName = (string)($col['name'] ?? 'kolom');
            $cLabel = htmlspecialchars((string)($col['label'] ?? ucfirst(str_replace('_', ' ', $cName))));
            $cType = (string)($col['type'] ?? 'text');
            $align = ($cName === 'nominal' || $cType === 'currency' || $cType === 'number') ? 'text-align:right;' : 'text-align:left;';
            $html .= "<th style=\"border:1px solid #000; padding:4px 6px; font-size:10px; {$align}\">{$cLabel}</th>";
        }

        $html .= '</tr></thead><tbody>';

        for ($rowIdx = 0; $rowIdx < 5; $rowIdx++) {
            $html .= '<tr>';
            $html .= '<td style="border:1px solid #000; padding:6px; font-size:10px; text-align:center; height:18px;">&nbsp;</td>';
            foreach ($columns as $col) {
                $html .= '<td style="border:1px solid #000; padding:6px; font-size:10px; height:18px;">&nbsp;</td>';
            }
            $html .= '</tr>';
        }

        if ($currencyColIndex !== null) {
            $totalLabel = $field->name === 'rincian_biaya'
                ? 'TOTAL BIAYA PELATIHAN'
                : 'TOTAL';
            $html .= '<tr style="background:#f8fafc;">';
            if ($currencyColIndex === count($columns) - 1) {
                $html .= '<td colspan="' . count($columns) . '" style="border:1px solid #000; padding:5px 6px; font-size:10.5px; text-align:right; font-weight:bold;">' . $totalLabel . '</td>';
                $html .= '<td style="border:1px solid #000; padding:5px 6px; font-size:10.5px; text-align:right; font-weight:bold;">Rp ....................</td>';
            } else {
                $html .= '<td style="border:1px solid #000; padding:5px 6px; font-size:10px; font-weight:bold;">' . $totalLabel . '</td>';
                foreach ($columns as $idx => $col) {
                    $cellContent = ($idx === $currencyColIndex) ? 'Rp ....................' : '&nbsp;';
                    $html .= '<td style="border:1px solid #000; padding:5px 6px; font-size:10.5px; text-align:right; font-weight:bold;">' . $cellContent . '</td>';
                }
            }
            $html .= '</tr>';
        }

        $html .= '</tbody></table>';
        return $html;
    }

    protected function buildFieldsTableHtml(FormSubmission $submission, bool $isBlankTemplate = false): string
    {
        $html = '<table class="table-data" style="width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 11px;">';
        $html .= '<tbody>';

        if ($isBlankTemplate && $submission->formType) {
            $fields = $submission->formType->fields()->orderBy('order_index')->get();
            $currentSection = null;

            foreach ($fields as $field) {
                if (!$field->is_visible) {
                    continue;
                }

                if ($field->section_name && $field->section_name !== $currentSection) {
                    $currentSection = $field->section_name;
                    $html .= "<tr style=\"background-color: #e2e8f0;\">
                        <td colspan=\"2\" style=\"font-weight: bold; padding: 6px 8px; border: 1px solid #94a3b8; color: #0f172a; font-size: 10.5px; text-transform: uppercase;\">" . htmlspecialchars($currentSection) . "</td>
                    </tr>";
                }

                $blankVal = $this->formatBlankFieldPlaceholder($field);
                if ($field->type === 'textarea') {
                    $blankVal = '<div style="min-height: 44px;">&nbsp;</div>';
                }

                $reqMark = $field->is_required ? ' <span style="color:#dc2626;">*</span>' : '';
                $html .= "<tr>
                    <td style=\"width: 32%; font-weight: bold; padding: 6px 8px; border: 1px solid #94a3b8; background-color: #f8fafc; vertical-align: top;\">" . htmlspecialchars($field->label) . $reqMark . "</td>
                    <td style=\"padding: 6px 8px; border: 1px solid #94a3b8; vertical-align: top;\">{$blankVal}</td>
                </tr>";
            }

            if ($fields->isEmpty()) {
                $html .= "<tr><td colspan=\"2\" style=\"padding: 10px; border: 1px solid #94a3b8; text-align: center; color: #64748b; font-style: italic;\">Belum ada field atribut yang ditambahkan pada formulir ini.</td></tr>";
            }

            $html .= '</tbody></table>';
            return $html;
        }

        $fieldsByName = collect();
        if ($submission->formType) {
            $submission->formType->loadMissing([
                'fields' => function ($query): void {
                    $query->orderBy('order_index');
                },
            ]);
            $fieldsByName = $submission->formType->fields->keyBy('name');
        }

        foreach ($submission->values as $val) {
            $fieldDef = $val->field ?? $fieldsByName->get($val->field_name);
            $decoded = json_decode($val->value, true);
            $displayVal = '';

            if (is_array($decoded)) {
                if (!empty($decoded) && isset($decoded[0]) && is_array($decoded[0])) {
                    // Repeater table
                    $repColTypes = [];
                    if ($fieldDef && is_array($fieldDef->repeater_columns)) {
                        foreach ($fieldDef->repeater_columns as $rc) {
                            if (!empty($rc['name'])) {
                                $repColTypes[(string) $rc['name']] = (string) ($rc['type'] ?? 'text');
                            }
                        }
                    }

                    $keys = array_keys($decoded[0]);
                    $currencyCols = [];
                    foreach ($keys as $k) {
                        if (in_array($k, ['nominal', 'biaya', 'subtotal'], true) || ($repColTypes[$k] ?? '') === 'currency') {
                            $currencyCols[] = $k;
                        }
                    }
                    $primaryCurrencyCol = $currencyCols[0] ?? null;
                    $hasNominal = $primaryCurrencyCol !== null;
                    $sumNominal = 0.0;

                    $displayVal = '<table style="width:100%; border-collapse:collapse; margin-top:4px;"><thead><tr style="background:#e2e8f0;">';
                    foreach ($keys as $k) {
                        $isCurrencyCol = in_array($k, $currencyCols, true);
                        $align = $isCurrencyCol ? 'text-align:right;' : '';
                        $displayVal .= "<th style=\"border:1px solid #cbd5e1; padding:4px 6px; font-size:10px; {$align}\">" . ucfirst(str_replace('_', ' ', (string) $k)) . "</th>";
                    }
                    $displayVal .= '</tr></thead><tbody>';
                    foreach ($decoded as $r) {
                        $displayVal .= '<tr>';
                        foreach ($keys as $k) {
                            $cellVal = $r[$k] ?? '';
                            $isCurrencyCol = in_array($k, $currencyCols, true);
                            $isDateCol = (($repColTypes[$k] ?? '') === 'date' || FormSubmission::isDateFieldOrName(null, (string) $k));
                            $isTimeCol = (($repColTypes[$k] ?? '') === 'time' || FormSubmission::isTimeFieldOrName(null, (string) $k));

                            if ($isCurrencyCol) {
                                $isEmptyOptionalCurrency = ($k === 'estimasi_harga' && ($cellVal === '' || $cellVal === null));
                                if ($isEmptyOptionalCurrency) {
                                    $displayVal .= '<td style="border:1px solid #cbd5e1; padding:4px 6px; font-size:10px; text-align:right; color:#64748b;">-</td>';
                                } else {
                                    $numVal = FormSubmission::parseNumericValue($cellVal);
                                    if ($k === $primaryCurrencyCol) {
                                        $sumNominal += $numVal;
                                    }
                                    $displayVal .= "<td style=\"border:1px solid #cbd5e1; padding:4px 6px; font-size:10px; text-align:right; font-weight:bold; white-space:nowrap;\">" . FormSubmission::formatCurrencyDisplay($numVal) . "</td>";
                                }
                            } elseif ($isDateCol && !empty($cellVal) && is_scalar($cellVal)) {
                                $displayVal .= "<td style=\"border:1px solid #cbd5e1; padding:4px 6px; font-size:10px;\">" . htmlspecialchars(FormSubmission::formatDateDisplay((string) $cellVal, '-')) . "</td>";
                            } elseif ($isTimeCol && !empty($cellVal) && is_scalar($cellVal)) {
                                $displayVal .= "<td style=\"border:1px solid #cbd5e1; padding:4px 6px; font-size:10px;\">" . htmlspecialchars(FormSubmission::normalizeTime24h((string) $cellVal) ?? (string) $cellVal) . "</td>";
                            } else {
                                $displayVal .= "<td style=\"border:1px solid #cbd5e1; padding:4px 6px; font-size:10px;\">" . htmlspecialchars((string) $cellVal) . "</td>";
                            }
                        }
                        $displayVal .= '</tr>';
                    }
                    if ($hasNominal && ($primaryCurrencyCol !== 'estimasi_harga' || $sumNominal > 0)) {
                        $summaryTitle = $val->field_name === 'daftar_barang' ? 'TOTAL ESTIMASI HARGA' : 'TOTAL BIAYA';
                        $displayVal .= '<tr style="background:#f8fafc;">';
                        $displayVal .= '<td colspan="' . max(1, count($keys) - 1) . '" style="border:1px solid #cbd5e1; padding:4px 6px; font-size:10px; text-align:right; font-weight:bold;">' . $summaryTitle . '</td>';
                        $displayVal .= '<td style="border:1px solid #cbd5e1; padding:4px 6px; font-size:10px; text-align:right; font-weight:bold; white-space:nowrap;">' . FormSubmission::formatCurrencyDisplay($sumNominal) . '</td>';
                        $displayVal .= '</tr>';
                        $displayVal .= '<tr style="background:#fbf9f5;">';
                        $displayVal .= '<td colspan="' . count($keys) . '" style="border:1px solid #cbd5e1; padding:4px 6px; font-size:9.5px; text-align:right; font-style:italic;"><strong>Terbilang:</strong> ' . htmlspecialchars(FormSubmission::terbilang($sumNominal)) . '</td>';
                        $displayVal .= '</tr>';
                    }
                    $displayVal .= '</tbody></table>';
                } elseif (empty($decoded) && $fieldDef && $fieldDef->type === 'table_repeater') {
                    $displayVal = '<span style="color:#64748b; font-style:italic;">- (Tidak ada rincian tambahan)</span>';
                } elseif (($fieldDef && $fieldDef->type === 'date_range') || (array_key_exists('start', $decoded) && array_key_exists('end', $decoded))) {
                    $displayVal = htmlspecialchars(FormSubmission::formatDateRangeDisplay($decoded));
                } else {
                    $labels = [];
                    foreach ($decoded as $item) {
                        $lbl = $item;
                        if ($fieldDef && is_array($fieldDef->options)) {
                            foreach ($fieldDef->options as $opt) {
                                if (($opt['value'] ?? '') == $item) {
                                    $lbl = $opt['label'] ?? $item;
                                    break;
                                }
                            }
                        }
                        $labels[] = htmlspecialchars((string) $lbl);
                    }
                    $displayVal = !empty($labels) ? implode(', ', $labels) : '-';
                }
            } else {
                $rawStr = (string) $val->value;
                if (in_array($val->field_name, ['moda_transportasi_lainnya', 'transportasi_lainnya', 'penginapan_lainnya'], true) && trim($rawStr) === '') {
                    continue;
                }
                if ((in_array($val->field_name, ['pegawai_pengganti', 'rekan_koordinasi'], true) || ($fieldDef && $fieldDef->type === 'employee_selector')) && is_numeric($rawStr)) {
                    $empUser = User::find($rawStr);
                    if ($empUser) {
                        $displayVal = htmlspecialchars($empUser->name . ' (' . $empUser->employee_id . ' - ' . ($empUser->position?->name ?? 'Staff') . ')');
                    } else {
                        $displayVal = nl2br(htmlspecialchars($rawStr));
                    }
                } elseif ($rawStr === '') {
                    $displayVal = '-';
                } elseif ($fieldDef && in_array($fieldDef->type, ['radio', 'select']) && is_array($fieldDef->options)) {
                    $mapped = $rawStr;
                    foreach ($fieldDef->options as $opt) {
                        if (($opt['value'] ?? '') == $rawStr) {
                            $mapped = $opt['label'] ?? $rawStr;
                            break;
                        }
                    }
                    $displayVal = htmlspecialchars((string) $mapped);
                } elseif (
                    ($fieldDef && $fieldDef->type === 'date')
                    || preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawStr) === 1
                    || FormSubmission::isDateFieldOrName($fieldDef, (string) $val->field_name)
                ) {
                    $displayVal = htmlspecialchars(FormSubmission::formatDateDisplay($rawStr));
                } elseif (FormSubmission::isTimeFieldOrName($fieldDef, (string) $val->field_name)) {
                    $displayVal = htmlspecialchars(FormSubmission::normalizeTime24h($rawStr) ?? $rawStr);
                } elseif ($fieldDef && $fieldDef->type === 'currency' && $rawStr !== '') {
                    $numVal = FormSubmission::parseNumericValue($rawStr);
                    $displayVal = FormSubmission::formatCurrencyDisplay($numVal);
                    if (in_array($val->field_name, ['total_biaya_dinas', 'total_biaya'], true)) {
                        $displayVal .= '<div style="font-size:9px; color:#475569; font-style:italic; margin-top:2px;"><strong>Terbilang:</strong> ' . htmlspecialchars(FormSubmission::terbilang($numVal)) . '</div>';
                    }
                } else {
                    $displayVal = nl2br(htmlspecialchars($rawStr));
                }
            }

            $html .= "<tr>
                <td style=\"width: 30%; font-weight: bold; padding: 6px 8px; border: 1px solid #cbd5e1; background-color: #f8fafc;\">{$val->field_label}</td>
                <td style=\"padding: 6px 8px; border: 1px solid #cbd5e1;\">{$displayVal}</td>
            </tr>";
        }

        if ($submission->attachments->isNotEmpty()) {
            $attList = '<ul style="margin: 0; padding-left: 15px;">';
            foreach ($submission->attachments as $att) {
                $sizeKb = round($att->file_size / 1024, 1);
                $attList .= "<li><strong>" . htmlspecialchars($att->file_name) . "</strong> (" . $sizeKb . " KB)</li>";
            }
            $attList .= '</ul>';

            $html .= "<tr>
                <td style=\"width: 30%; font-weight: bold; padding: 6px 8px; border: 1px solid #cbd5e1; background-color: #f8fafc;\">Berkas Lampiran Pendukung</td>
                <td style=\"padding: 6px 8px; border: 1px solid #cbd5e1;\">{$attList}</td>
            </tr>";
        }

        $html .= '</tbody></table>';
        return $html;
    }

    protected function buildAttachmentsTableHtml(FormSubmission $submission): string
    {
        if ($submission->attachments->isEmpty()) {
            return '<div style="font-size: 10px; color: #64748b; font-style: italic; margin-top: 5px;">Tidak ada berkas lampiran pendukung.</div>';
        }

        $html = '<table style="width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 10px;">
            <thead>
                <tr style="background-color: #f1f5f9; text-align: left;">
                    <th style="padding: 5px 8px; border: 1px solid #cbd5e1; width: 6%; text-align: center;">No</th>
                    <th style="padding: 5px 8px; border: 1px solid #cbd5e1;">Nama Berkas</th>
                    <th style="padding: 5px 8px; border: 1px solid #cbd5e1; width: 20%;">Ukuran</th>
                    <th style="padding: 5px 8px; border: 1px solid #cbd5e1; width: 25%;">Diupload Oleh</th>
                </tr>
            </thead>
            <tbody>';

        foreach ($submission->attachments as $idx => $att) {
            $sizeKb = round($att->file_size / 1024, 1) . ' KB';
            $uploaderName = $att->uploader?->name ?? $submission->submitter_name;
            $html .= "<tr>
                <td style=\"padding: 5px 8px; border: 1px solid #cbd5e1; text-align: center;\">" . ($idx + 1) . "</td>
                <td style=\"padding: 5px 8px; border: 1px solid #cbd5e1; font-weight: bold;\">" . htmlspecialchars($att->file_name) . "</td>
                <td style=\"padding: 5px 8px; border: 1px solid #cbd5e1;\">{$sizeKb}</td>
                <td style=\"padding: 5px 8px; border: 1px solid #cbd5e1;\">" . htmlspecialchars($uploaderName) . "</td>
            </tr>";
        }

        $html .= '</tbody></table>';
        return $html;
    }

    protected function buildApprovalsTableHtml(FormSubmission $submission, bool $isBlankTemplate = false): string
    {
        $html = '<table style="width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 10px;">
            <thead>
                <tr style="background-color: #007c36; color: white;">
                    <th style="padding: 6px; border: 1px solid #007c36;">Tahapan</th>
                    <th style="padding: 6px; border: 1px solid #007c36;">Nama Verifier</th>
                    <th style="padding: 6px; border: 1px solid #007c36;">Jabatan / Divisi</th>
                    <th style="padding: 6px; border: 1px solid #007c36;">Keputusan</th>
                    <th style="padding: 6px; border: 1px solid #007c36;">Waktu Verifikasi</th>
                    <th style="padding: 6px; border: 1px solid #007c36;">Catatan</th>
                </tr>
            </thead>
            <tbody>';

        if ($isBlankTemplate) {
            $steps = $submission->formType?->workflow?->steps()->orderBy('step_order')->get() ?? collect();

            if ($steps->isNotEmpty()) {
                foreach ($steps as $step) {
                    $stepTitle = htmlspecialchars("Tahap {$step->step_order}: {$step->step_name}");
                    $html .= "<tr>
                        <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1;\">{$stepTitle}</td>
                        <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1;\">&nbsp;</td>
                        <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1;\">&nbsp;</td>
                        <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1; text-align: center;\"><span class=\"chk-box\">&nbsp;</span> Setuju &nbsp; <span class=\"chk-box\">&nbsp;</span> Tolak</td>
                        <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1; text-align: center;\">..../..../........</td>
                        <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1;\">&nbsp;</td>
                    </tr>";
                }
            } else {
                $html .= "<tr>
                    <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1;\">Persetujuan Atasan & HRD</td>
                    <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1;\">&nbsp;</td>
                    <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1;\">&nbsp;</td>
                    <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1; text-align: center;\"><span class=\"chk-box\">&nbsp;</span> Setuju &nbsp; <span class=\"chk-box\">&nbsp;</span> Tolak</td>
                    <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1; text-align: center;\">..../..../........</td>
                    <td style=\"padding: 8px 6px; border: 1px solid #cbd5e1;\">&nbsp;</td>
                </tr>";
            }

            $html .= '</tbody></table>';
            return $html;
        }

        if ($submission->approvals->isEmpty()) {
            $html .= '<tr>
                <td colspan="6" style="padding: 8px 6px; border: 1px solid #cbd5e1; text-align: center; color: #64748b; font-style: italic;">Tidak ada tahapan persetujuan tambahan untuk dokumen ini.</td>
            </tr>';
        } else {
            foreach ($submission->approvals as $appr) {
                $statusLabel = strtoupper($appr->status);
                $statusBg = match ($appr->status) {
                    'approved' => '#dcfce7; color: #166534;',
                    'rejected' => '#fee2e2; color: #991b1b;',
                    'pending', 'in_review' => '#fef9c3; color: #854d0e;',
                    default => '#f1f5f9; color: #475569;'
                };

                $decidedTime = $appr->decided_at ? $appr->decided_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB' : '-';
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
        }

        $html .= '</tbody></table>';
        return $html;
    }

    protected function buildSignaturesHtml(FormSubmission $submission, bool $isBlankTemplate = false): string
    {
        if ($isBlankTemplate) {
            $steps = $submission->formType?->workflow?->steps()->orderBy('step_order')->get() ?? collect();
            if ($steps->isEmpty()) {
                $steps = collect([
                    (object)['step_name' => 'Persetujuan Atasan'],
                    (object)['step_name' => 'HR & Regulatory'],
                ]);
            }

            $count = $steps->count() + 1;
            $colWidth = $this->calculateColumnWidthPercentage($count);

            $html = '<div style="font-size: 10.5px; margin-top: 22px; margin-bottom: 6px; color: #000;">Surabaya, ..../..../........</div>';
            $html .= '<table style="width: 100%; margin-top: 6px; text-align: center; font-size: 11px;"><tr>';
            $html .= "<td style=\"width: {$colWidth}; vertical-align: top; padding: 10px;\">
                <div style=\"font-weight: bold; color: #475569;\">Diajukan Oleh:</div>
                <div style=\"height: 55px;\">&nbsp;</div>
                <div style=\"font-weight: bold;\">( .............................. )</div>
                <div style=\"font-size: 9px; color: #475569; margin-top: 2px;\">Jabatan: ....................</div>
                <div style=\"font-size: 9px; color: #64748b; margin-top: 2px;\">Tanggal: ..../..../........</div>
            </td>";

            foreach ($steps as $step) {
                $stepLabel = htmlspecialchars((string)$step->step_name);
                $html .= "<td style=\"width: {$colWidth}; vertical-align: top; padding: 10px;\">
                    <div style=\"font-weight: bold; color: #475569;\">{$stepLabel}:</div>
                    <div style=\"height: 55px;\">&nbsp;</div>
                    <div style=\"font-weight: bold;\">( .............................. )</div>
                    <div style=\"font-size: 9px; color: #475569; margin-top: 2px;\">Jabatan: ....................</div>
                    <div style=\"font-size: 9px; color: #64748b; margin-top: 2px;\">Tanggal: ..../..../........</div>
                </td>";
            }

            $html .= '</tr></table>';
            return $html;
        }

        $subDate = ($submission->submitted_at ?: now())->copy()->timezone('Asia/Jakarta');
        $tanggalSurat = $subDate->format('d/m/Y');

        $approvals = $submission->approvals;
        $count = $approvals->count() + 1; // Submitter + Verifiers
        $colWidth = $this->calculateColumnWidthPercentage($count);

        $html = '<div style="font-size: 10.5px; margin-top: 22px; margin-bottom: 6px; color: #000;">Surabaya, ' . $tanggalSurat . '</div>';
        $html .= '<table style="width: 100%; margin-top: 6px; text-align: center; font-size: 11px;"><tr>';

        $submitterNameEsc = htmlspecialchars((string)$submission->submitter_name);
        $submitterPositionEsc = htmlspecialchars((string)($submission->submitter_position_name ?: ($submission->user?->position?->name ?? '-')));

        // Submitter column
        $html .= "<td style=\"width: {$colWidth}; vertical-align: top; padding: 10px;\">
            <div style=\"font-weight: bold; color: #475569;\">Diajukan Oleh:</div>
            <div style=\"height: 55px; line-height: 55px; color: #0284c7; font-weight: bold; font-family: 'Courier New', monospace;\">[SIGNED ELEKTRONIK]</div>
            <div style=\"font-weight: bold;\">( {$submitterNameEsc} )</div>
            <div style=\"font-size: 9.5px; color: #334155; margin-top: 2px;\">{$submitterPositionEsc}</div>
            <div style=\"font-size: 9px; color: #94a3b8; margin-top: 2px;\">" . ($submission->submitted_at ? $submission->submitted_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : '-') . "</div>
        </td>";

        // Verifier columns
        foreach ($approvals as $appr) {
            $decisionText = $appr->status === 'approved' ? '[VERIFIKASI VALID]' : '[' . strtoupper($appr->status) . ']';
            $decisionColor = $appr->status === 'approved' ? '#16a34a' : '#dc2626';
            $stepNameEsc = htmlspecialchars((string)$appr->step_name);
            $verifierNameEsc = htmlspecialchars((string)$appr->verifier_name);
            $verifierPositionEsc = htmlspecialchars((string)($appr->verifier_position ?: ($appr->user?->position?->name ?? '-')));

            $html .= "<td style=\"width: {$colWidth}; vertical-align: top; padding: 10px;\">
                <div style=\"font-weight: bold; color: #475569;\">{$stepNameEsc}:</div>
                <div style=\"height: 55px; line-height: 55px; color: {$decisionColor}; font-weight: bold; font-family: 'Courier New', monospace;\">{$decisionText}</div>
                <div style=\"font-weight: bold;\">( {$verifierNameEsc} )</div>
                <div style=\"font-size: 9.5px; color: #334155; margin-top: 2px;\">{$verifierPositionEsc}</div>
                <div style=\"font-size: 9px; color: #94a3b8; margin-top: 2px;\">" . ($appr->decided_at ? $appr->decided_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : 'Menunggu') . "</div>
            </td>";
        }

        $html .= '</tr></table>';
        return $html;
    }

    /**
     * Resolve active approval stages and omit flags for a submission or blank template.
     *
     * @return array{
     *     user: ?User,
     *     approvals: Collection<int, FormApproval>,
     *     step_pengganti: ?FormApproval,
     *     step_atasan: ?FormApproval,
     *     step_hcm: ?FormApproval,
     *     step_finance: ?FormApproval,
     *     step_bod: ?FormApproval,
     *     has_atasan_stage: bool,
     *     has_hcm_stage: bool
     * }
     */
    protected function resolveApprovalStages(FormSubmission $submission, bool $isBlankTemplate = false): array
    {
        if ($isBlankTemplate) {
            return [
                'user' => null,
                'approvals' => collect(),
                'step_pengganti' => null,
                'step_atasan' => null,
                'step_hcm' => null,
                'step_finance' => null,
                'step_bod' => null,
                'bod_steps' => collect(),
                'has_atasan_stage' => true,
                'has_hcm_stage' => true,
            ];
        }

        $user = $submission->user ?: User::with('position')->find($submission->user_id);
        $approvals = $submission->approvals->sortBy('step_order')->values();

        $isSameApproval = static function (?FormApproval $first, ?FormApproval $second): bool {
            if ($first === null || $second === null) {
                return false;
            }

            if ($first->id !== null && $second->id !== null) {
                return $first->id === $second->id;
            }

            return $first->step_order === $second->step_order;
        };

        $stepPengganti = $approvals->first(static function (FormApproval $appr): bool {
            $name = strtolower((string) ($appr->step_name ?? ''));

            return str_contains($name, 'pengganti')
                || str_contains($name, 'serah terima')
                || str_contains($name, 'handover');
        });

        $stepFinance = $approvals->first(static function (FormApproval $appr) use ($stepPengganti, $isSameApproval): bool {
            if ($isSameApproval($appr, $stepPengganti)) {
                return false;
            }

            $name = strtolower((string) ($appr->step_name ?? ''));
            $pos = strtolower((string) ($appr->verifier_position ?? ''));

            return str_contains($name, 'finance')
                || str_contains($name, 'fat manager')
                || str_contains($pos, 'fat manager')
                || str_contains($pos, 'finance manager');
        });

        $isExplicitBodFinal = static function (FormApproval $appr): bool {
            $name = strtolower((string) ($appr->step_name ?? ''));
            if (str_contains($name, 'atasan level 2')) {
                return false;
            }

            return str_contains($name, 'bod')
                || str_contains($name, 'menyetujui bod')
                || str_contains($name, 'persetujuan bod');
        };

        $stepAtasan = $approvals->first(static function (FormApproval $appr) use ($stepPengganti, $stepFinance, $isSameApproval, $isExplicitBodFinal): bool {
            if ($isSameApproval($appr, $stepPengganti) || $isSameApproval($appr, $stepFinance) || $isExplicitBodFinal($appr)) {
                return false;
            }

            $name = strtolower((string) ($appr->step_name ?? ''));
            if (str_contains($name, 'final approval') || str_contains($name, 'level 3')) {
                return false;
            }

            return str_contains($name, 'general manager')
                || str_contains($name, 'atasan')
                || str_contains($name, 'manager divisi')
                || str_contains($name, 'level 2');
        });

        if ($stepAtasan === null) {
            $stepAtasan = $approvals->first(static function (FormApproval $appr) use ($stepPengganti, $stepFinance, $isSameApproval, $isExplicitBodFinal): bool {
                if ($isSameApproval($appr, $stepPengganti) || $isSameApproval($appr, $stepFinance) || $isExplicitBodFinal($appr)) {
                    return false;
                }

                $name = strtolower((string) ($appr->step_name ?? ''));

                return !str_contains($name, 'human capital')
                    && !str_contains($name, 'hcm')
                    && !str_contains($name, 'final approval')
                    && !str_contains($name, 'level 3');
            });
        }

        $bodSteps = $approvals->filter(function (FormApproval $appr) use ($stepPengganti, $stepFinance, $stepAtasan, $isSameApproval, $isExplicitBodFinal): bool {
            if ($isSameApproval($appr, $stepPengganti) || $isSameApproval($appr, $stepFinance) || $isSameApproval($appr, $stepAtasan)) {
                return false;
            }

            return $isExplicitBodFinal($appr) || $this->isBodApproval($appr);
        })->values();

        $stepBod = $bodSteps->first();

        $isBodStep = static function (FormApproval $appr) use ($bodSteps, $isSameApproval): bool {
            return $bodSteps->contains(static fn (FormApproval $bodStep): bool => $isSameApproval($appr, $bodStep));
        };

        $stepHcm = $approvals->first(static function (FormApproval $appr) use ($stepPengganti, $stepFinance, $stepAtasan, $isSameApproval, $isBodStep): bool {
            if (
                $isSameApproval($appr, $stepPengganti)
                || $isSameApproval($appr, $stepFinance)
                || $isSameApproval($appr, $stepAtasan)
                || $isBodStep($appr)
            ) {
                return false;
            }

            $name = strtolower((string) ($appr->step_name ?? ''));
            if (str_contains($name, 'bod')) {
                return false;
            }

            return str_contains($name, 'human capital')
                || str_contains($name, 'hcm')
                || str_contains($name, 'final approval')
                || str_contains($name, 'level 3');
        });

        if ($stepHcm === null && !($user?->skip_level3_approval)) {
            $candidateLast = $approvals->last();
            if (
                $candidateLast instanceof FormApproval
                && !$isSameApproval($candidateLast, $stepPengganti)
                && !$isSameApproval($candidateLast, $stepFinance)
                && !$isSameApproval($candidateLast, $stepAtasan)
                && !$isBodStep($candidateLast)
            ) {
                $stepHcm = $candidateLast;
            }
        }

        $isUnresolvedDraft = ($submission->status === FormSubmission::STATUS_DRAFT) && $approvals->isEmpty();

        $hasAtasanStage = $isUnresolvedDraft
            ? !((bool) ($user?->skip_level2_approval ?? false))
            : ($stepAtasan !== null);

        $hasHcmStage = $isUnresolvedDraft
            ? !((bool) ($user?->skip_level3_approval ?? false))
            : ($stepHcm !== null);

        return [
            'user' => $user,
            'approvals' => $approvals,
            'step_pengganti' => $stepPengganti,
            'step_atasan' => $stepAtasan,
            'step_hcm' => $stepHcm,
            'step_finance' => $stepFinance,
            'step_bod' => $stepBod,
            'bod_steps' => $bodSteps,
            'has_atasan_stage' => $hasAtasanStage,
            'has_hcm_stage' => $hasHcmStage,
        ];
    }

    /**
     * Remove signature columns for omitted optional approval stages before placeholder replacement.
     */
    protected function pruneOptionalSignatureColumns(string $html, bool $hasAtasanStage, bool $hasHcmStage): string
    {
        if ($hasAtasanStage && $hasHcmStage) {
            return $html;
        }

        if (!str_contains($html, '{{atasan_') && !str_contains($html, '{{hcm_')) {
            return $html;
        }

        $result = preg_replace_callback(
            '/<table\b[^>]*>(?:(?!<table\b).)*?<\/table>/is',
            function (array $matches) use ($hasAtasanStage, $hasHcmStage): string {
                $tableHtml = $matches[0];
                $hasAtasanPlaceholder = str_contains($tableHtml, '{{atasan_signature}}')
                    || str_contains($tableHtml, '{{atasan_name}}')
                    || str_contains($tableHtml, '{{atasan_position}}');
                $hasHcmPlaceholder = str_contains($tableHtml, '{{hcm_signature}}')
                    || str_contains($tableHtml, '{{hcm_name}}')
                    || str_contains($tableHtml, '{{hcm_position}}');

                if (!$hasAtasanPlaceholder && !$hasHcmPlaceholder) {
                    return $tableHtml;
                }

                return $this->pruneSignatureTableHtml($tableHtml, $hasAtasanStage, $hasHcmStage);
            },
            $html
        );

        return $result ?? $html;
    }

    /**
     * Strip omitted Atasan/HCM columns from an innermost signature HTML table and redistribute widths.
     */
    protected function pruneSignatureTableHtml(string $tableHtml, bool $hasAtasanStage, bool $hasHcmStage): string
    {
        $previousUseErrors = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'
            . $tableHtml
            . '</body></html>';
        $loaded = $dom->loadHTML($wrapped);
        libxml_clear_errors();
        libxml_use_internal_errors($previousUseErrors);

        if (!$loaded) {
            return $tableHtml;
        }

        $tableNode = $dom->getElementsByTagName('table')->item(0);
        if (!$tableNode instanceof DOMElement) {
            return $tableHtml;
        }

        $rows = $this->extractTableRows($tableNode);
        if (empty($rows)) {
            return $tableHtml;
        }

        /** @var array<int, array{pemohon: bool, atasan: bool, hcm: bool}> $columnFlags */
        $columnFlags = [];
        $maxColumns = 0;

        foreach ($rows as $row) {
            $colCursor = 0;

            foreach ($this->extractRowCells($row) as $cell) {
                $colSpan = max(1, (int) $cell->getAttribute('colspan'));

                if ($colSpan === 1) {
                    $cellHtml = $dom->saveHTML($cell) ?: '';
                    $hasPemohon = str_contains($cellHtml, '{{pemohon_')
                        || str_contains($cellHtml, '{{submitter_')
                        || str_contains($cellHtml, '{{pegawai_pengganti_');
                    $hasAtasan = str_contains($cellHtml, '{{atasan_signature}}')
                        || str_contains($cellHtml, '{{atasan_name}}')
                        || str_contains($cellHtml, '{{atasan_position}}');
                    $hasHcm = str_contains($cellHtml, '{{hcm_signature}}')
                        || str_contains($cellHtml, '{{hcm_name}}')
                        || str_contains($cellHtml, '{{hcm_position}}');

                    if (!isset($columnFlags[$colCursor])) {
                        $columnFlags[$colCursor] = [
                            'pemohon' => false,
                            'atasan' => false,
                            'hcm' => false,
                        ];
                    }

                    if ($hasPemohon) {
                        $columnFlags[$colCursor]['pemohon'] = true;
                    }
                    if ($hasAtasan) {
                        $columnFlags[$colCursor]['atasan'] = true;
                    }
                    if ($hasHcm) {
                        $columnFlags[$colCursor]['hcm'] = true;
                    }
                }

                $colCursor += $colSpan;
            }

            if ($colCursor > $maxColumns) {
                $maxColumns = $colCursor;
            }
        }

        $columnsToRemove = [];
        foreach ($columnFlags as $colIdx => $flags) {
            if ($flags['pemohon']) {
                continue;
            }

            if (!$hasAtasanStage && $flags['atasan'] && !$flags['hcm']) {
                $columnsToRemove[$colIdx] = true;
            } elseif (!$hasHcmStage && $flags['hcm'] && !$flags['atasan']) {
                $columnsToRemove[$colIdx] = true;
            } elseif (!$hasAtasanStage && !$hasHcmStage && ($flags['atasan'] || $flags['hcm'])) {
                $columnsToRemove[$colIdx] = true;
            }
        }

        if (empty($columnsToRemove)) {
            return $tableHtml;
        }

        $remainingColumns = $maxColumns - count($columnsToRemove);
        if ($remainingColumns <= 0) {
            return '';
        }

        $newWidth = $this->calculateColumnWidthPercentage($remainingColumns);

        foreach ($rows as $rowIndex => $row) {
            $colCursor = 0;

            foreach ($this->extractRowCells($row) as $cell) {
                $colSpan = max(1, (int) $cell->getAttribute('colspan'));
                $removedInSpan = 0;

                for ($offset = 0; $offset < $colSpan; $offset++) {
                    if (isset($columnsToRemove[$colCursor + $offset])) {
                        $removedInSpan++;
                    }
                }

                if ($removedInSpan >= $colSpan) {
                    $row->removeChild($cell);
                } else {
                    $newSpan = $colSpan - $removedInSpan;
                    if ($colSpan > 1) {
                        if ($newSpan > 1) {
                            $cell->setAttribute('colspan', (string) $newSpan);
                        } else {
                            $cell->removeAttribute('colspan');
                        }
                    }

                    if ($newSpan === 1) {
                        if ($cell->hasAttribute('width')) {
                            $cell->setAttribute('width', $newWidth);
                        }

                        $styleAttr = $cell->getAttribute('style');
                        if ($styleAttr !== '' && preg_match('/(?:^|;)\s*width\s*:/i', $styleAttr) === 1) {
                            $updatedStyle = preg_replace(
                                '/(^|;)\s*width\s*:\s*[^;]+/i',
                                '$1 width: ' . $newWidth,
                                $styleAttr
                            ) ?? $styleAttr;
                            $cell->setAttribute('style', ltrim($updatedStyle));
                        } elseif ($rowIndex === 0) {
                            $trimmedStyle = rtrim(trim($styleAttr), ';');
                            $combinedStyle = $trimmedStyle !== ''
                                ? "{$trimmedStyle}; width: {$newWidth};"
                                : "width: {$newWidth};";
                            $cell->setAttribute('style', $combinedStyle);
                        }
                    }
                }

                $colCursor += $colSpan;
            }

            if (empty($this->extractRowCells($row)) && $row->parentNode) {
                $row->parentNode->removeChild($row);
            }
        }

        $serialized = $dom->saveHTML($tableNode);
        if ($serialized === false || trim($serialized) === '') {
            return '';
        }

        $serialized = str_replace("\xc2\xa0", '&nbsp;', $serialized);

        return preg_replace('/&amp;(?=\s|$)/', '&', $serialized) ?? $serialized;
    }

    /**
     * Extract row elements belonging to a table in DOM order.
     *
     * @return list<DOMElement>
     */
    protected function extractTableRows(DOMElement $tableNode): array
    {
        $rows = [];

        foreach ($tableNode->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }

            $tagName = strtolower($child->tagName);
            if ($tagName === 'tr') {
                $rows[] = $child;
            } elseif (in_array($tagName, ['thead', 'tbody', 'tfoot'], true)) {
                foreach ($child->childNodes as $sectionChild) {
                    if ($sectionChild instanceof DOMElement && strtolower($sectionChild->tagName) === 'tr') {
                        $rows[] = $sectionChild;
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * Extract direct cell elements from a table row element.
     *
     * @return list<DOMElement>
     */
    protected function extractRowCells(DOMElement $rowNode): array
    {
        $cells = [];

        foreach ($rowNode->childNodes as $child) {
            if ($child instanceof DOMElement && in_array(strtolower($child->tagName), ['td', 'th'], true)) {
                $cells[] = $child;
            }
        }

        return $cells;
    }

    /**
     * Calculate balanced CSS percentage width for signature columns.
     */
    protected function calculateColumnWidthPercentage(int $columnCount): string
    {
        return match (max(1, $columnCount)) {
            1 => '100%',
            2 => '50%',
            3 => '33.3%',
            4 => '25%',
            default => round(100 / max(1, $columnCount), 1) . '%',
        };
    }

    public function getDefaultTemplate(FormSubmission $submission): PdfTemplate
    {
        $template = new PdfTemplate();
        $template->paper_size = 'A4';
        $template->orientation = 'portrait';
        $template->margin_top = 10;
        $template->margin_bottom = 10;
        $template->margin_left = 12;
        $template->margin_right = 12;

        $formCode = $submission->formType?->code ?? '';
        $customHtml = $this->getCustomHtmlForFormCode($formCode);

        if ($customHtml !== null) {
            $template->custom_html = $customHtml;
            $template->custom_css = $this->getUnifiedHcCss();
            $template->footer_text = 'PT Sarana Logistik Indonesia - ' . ($submission->formType?->name ?? 'Formulir Resmi');
        } else {
            $template->custom_html = $this->getDefaultHtmlTemplate();
            $template->custom_css = $this->getDefaultCss();
            $template->footer_text = 'Dibuat oleh IT Support PT. Sarana Logistik Indonesia 2026';
        }

        return $template;
    }

    public function getCustomHtmlForFormCode(string $code): ?string
    {
        return match (strtoupper($code)) {
            'FPB' => $this->getDefaultCustomHtmlForFpb(),
            'FPD' => $this->getDefaultCustomHtmlForFpd(),
            'FPC' => $this->getDefaultCustomHtmlForFpc(),
            'FPI' => $this->getDefaultCustomHtmlForFpi(),
            'FIMP' => $this->getDefaultCustomHtmlForFimp(),
            'FLH' => $this->getDefaultCustomHtmlForFlh(),
            'FPTK' => $this->getDefaultCustomHtmlForFptk(),
            'FBPD' => $this->getDefaultCustomHtmlForFbpd(),
            'FSPPD' => $this->getDefaultCustomHtmlForFsppd(),
            'FPP' => $this->getDefaultCustomHtmlForFpp(),
            'FPRD' => $this->getDefaultCustomHtmlForFprd(),
            'FBAP' => $this->getDefaultCustomHtmlForFbap(),
            'FPR' => $this->getDefaultCustomHtmlForFpr(),
            default => null,
        };
    }

    protected function isBodApproval(?FormApproval $approval): bool
    {
        if (!$approval) {
            return false;
        }

        $pos = strtolower((string) ($approval->verifier_position ?? ''));
        $div = strtolower((string) ($approval->verifier_division ?? ''));
        $name = strtolower((string) ($approval->step_name ?? ''));

        return str_contains($pos, 'direktur')
            || str_contains($pos, 'komisaris')
            || str_contains($div, 'direksi')
            || str_contains($name, 'bod');
    }

    /**
     * Format compact digital approval stamp for dense multi-box layouts (FPRD & FBAP).
     */
    protected function formatCompactApprovalStamp(?FormApproval $approval, bool $includeName = true): string
    {
        if (!$approval) {
            return '&nbsp;';
        }

        $nameHtml = '';
        if ($includeName) {
            $nameLine = htmlspecialchars((string) $approval->verifier_name);
            $posText = trim((string) ($approval->verifier_position ?? ''));
            $posLine = $posText !== ''
                ? '<div style="font-size:7px; color:#475569; margin-top:1px; line-height:1.15;">' . htmlspecialchars($posText) . '</div>'
                : '';
            $nameHtml = '<div style="font-size:8px; font-weight:bold; color:#0f172a; margin-top:2px; line-height:1.15;">' . $nameLine . '</div>' . $posLine;
        }

        if ($approval->status === 'approved') {
            $timeStr = $approval->decided_at
                ? $approval->decided_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                : '';

            return '<div style="color:#166534; font-weight:bold; font-family:\'Courier New\', monospace; font-size:8.5px; line-height:1.2;">[VERIFIKASI VALID]<br><span style="color:#64748b; font-size:7.5px; font-family:Arial;">' . $timeStr . '</span></div>' . $nameHtml;
        }

        if ($approval->status === 'rejected') {
            return '<div style="color:#b91c1c; font-weight:bold; font-size:8.5px;">[DITOLAK]</div>' . $nameHtml;
        }

        if ($approval->status === 'skipped') {
            return '<div style="color:#b45309; font-weight:bold; font-size:8px;">[BYPASS GM]</div>' . $nameHtml;
        }

        return '<div style="color:#94a3b8; font-style:italic; font-size:8.5px;">[Menunggu]</div>' . $nameHtml;
    }

    /**
     * Resolve Indonesian weekday, numeric date, month name, and year for Berita Acara Penyimpangan.
     *
     * @return array{hari: string, tanggal: string, bulan: string, tahun: string}
     */
    protected function resolveBapDateParts(FormSubmission $submission): array
    {
        $rawVal = $submission->getValue('tanggal_berita_acara');
        $iso = is_scalar($rawVal) ? FormSubmission::normalizeDateIso((string) $rawVal) : null;

        try {
            $dt = $iso
                ? \Carbon\Carbon::parse($iso)->timezone('Asia/Jakarta')
                : ($submission->submitted_at ? $submission->submitted_at->copy()->timezone('Asia/Jakarta') : now()->timezone('Asia/Jakarta'));
        } catch (\Throwable $e) {
            $dt = now()->timezone('Asia/Jakarta');
        }

        $dayMap = [
            0 => 'Minggu',
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
        ];

        $monthMap = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return [
            'hari' => $dayMap[$dt->dayOfWeek] ?? 'Senin',
            'tanggal' => $dt->format('d'),
            'bulan' => $monthMap[$dt->month] ?? $dt->format('F'),
            'tahun' => $dt->format('Y'),
        ];
    }

    /**
     * Render the 3-slot BOD signature section for Berita Acara Penyimpangan (Antoni David, Wiwien Indarto, Endang Hartanti).
     *
     * @param Collection<int, FormApproval>|FormApproval|null $bodInput
     */
    protected function buildFbapBodSignaturesHtml(Collection|FormApproval|null $bodInput): string
    {
        $bodSlots = [
            ['label' => 'Antoni David', 'match' => 'antoni'],
            ['label' => 'Wiwien Indarto', 'match' => 'wiwien'],
            ['label' => 'Endang Hartanti', 'match' => 'endang'],
        ];

        $bodApprovals = $bodInput instanceof FormApproval
            ? collect([$bodInput])
            : ($bodInput ?? collect());

        $hasAnyDecided = $bodApprovals->contains(
            fn (FormApproval $appr): bool => in_array($appr->status, [FormApproval::STATUS_APPROVED, FormApproval::STATUS_REJECTED], true)
        );

        $html = '<table style="width:100%; border-collapse:collapse; border:none;"><tr>';
        foreach ($bodSlots as $idx => $slot) {
            $matchedApproval = $bodApprovals->first(function (FormApproval $appr) use ($slot, $idx): bool {
                $verifierLower = strtolower((string) ($appr->verifier_name ?? ''));
                if ($verifierLower !== '' && str_contains($verifierLower, $slot['match'])) {
                    return true;
                }

                // Fallback unmatched custom BOD to third slot if not matching first two
                return $idx === 2
                    && !str_contains($verifierLower, 'antoni')
                    && !str_contains($verifierLower, 'wiwien');
            });

            $stamp = '&nbsp;';
            if ($matchedApproval) {
                if ($matchedApproval->status === FormApproval::STATUS_SKIPPED) {
                    $stamp = '&nbsp;';
                } else {
                    $stamp = $this->formatCompactApprovalStamp($matchedApproval, false);
                }
            } elseif ($bodApprovals->isNotEmpty() && !$hasAnyDecided) {
                // Keep all 3 BOD boxes showing [Menunggu] consistently while waiting for any 1 BOD decision
                $stamp = '<div style="color:#94a3b8; font-style:italic; font-size:8.5px;">[Menunggu]</div>';
            }

            $html .= '<td style="width:33.3%; border:none; text-align:center; vertical-align:bottom; padding:2px 3px;">';
            $html .= '<div style="height:38px; vertical-align:middle; padding-top:4px;">' . $stamp . '</div>';
            $html .= '<div style="font-weight:bold; font-size:9.5px; color:#000;">( ' . htmlspecialchars($slot['label']) . ' )</div>';
            $html .= '</td>';
        }
        $html .= '</tr></table>';

        return $html;
    }

    /**
     * Render the Atasan (Manager & General Manager) signature cell for Berita Acara Penyimpangan (FBAP).
     */
    protected function buildFbapAtasanSignaturesHtml(FormSubmission $submission): string
    {
        $atasanApprovals = $submission->approvals
            ->sortBy('step_order')
            ->filter(function (FormApproval $appr): bool {
                if ($this->isBodApproval($appr)) {
                    return false;
                }

                $combined = strtolower((string) ($appr->step_name . ' ' . $appr->verifier_position));

                return !str_contains($combined, 'human capital')
                    && !str_contains($combined, 'hr manager')
                    && !str_contains($combined, 'hcm');
            })
            ->values();

        if ($atasanApprovals->isEmpty()) {
            return '<div style="height:38px; padding-top:4px; color:#94a3b8; font-style:italic; font-size:9px;">[Menunggu Verifikasi]</div>'
                . '<div style="font-weight:bold; margin-top:4px;">( Atasan )</div>';
        }

        if ($atasanApprovals->count() === 1) {
            $single = $atasanApprovals->first();

            return '<div style="padding:2px 4px;">' . $this->formatCompactApprovalStamp($single, true) . '</div>';
        }

        $html = '<table style="width:100%; border-collapse:collapse; border:none;"><tr>';
        $colWidth = number_format(100 / $atasanApprovals->count(), 2, '.', '') . '%';
        foreach ($atasanApprovals as $idx => $appr) {
            $borderLeft = $idx > 0 ? 'border-left:1px solid #cbd5e1;' : '';
            $html .= '<td style="width:' . $colWidth . '; border:none; ' . $borderLeft . ' text-align:center; vertical-align:top; padding:2px 3px;">'
                . $this->formatCompactApprovalStamp($appr, true)
                . '</td>';
        }
        $html .= '</tr></table>';

        return $html;
    }

    /**
     * Render the final HR signature cell at the bottom right of Berita Acara Penyimpangan (FBAP).
     */
    protected function buildFbapHrSignatureHtml(FormSubmission $submission, ?FormApproval $stepHcm): string
    {
        $hrApproval = $stepHcm ?? $submission->approvals
            ->sortBy('step_order')
            ->first(function (FormApproval $appr): bool {
                $combined = strtolower((string) ($appr->step_name . ' ' . $appr->verifier_position));

                return str_contains($combined, 'human capital')
                    || str_contains($combined, 'hr manager')
                    || str_contains($combined, 'hcm');
            });

        if (!$hrApproval) {
            return '<div style="height:38px; padding-top:4px; color:#94a3b8; font-style:italic; font-size:9px;">[Menunggu]</div>'
                . '<div style="font-weight:bold; margin-top:4px;">( HR Manager )</div>';
        }

        return '<div style="padding:2px 4px;">' . $this->formatCompactApprovalStamp($hrApproval, true) . '</div>';
    }

    /**
     * Resolve signature stamps inside Form Pengajuan dan Realisasi Dana (FPRD) boxes.
     *
     * @return array{
     *     project_manager: string,
     *     project_gm: string,
     *     nonproject_gm: string,
     *     nonproject_bod: string,
     *     pengajuan_hc: string,
     *     pengajuan_fin: string,
     *     realisasi_hc: string,
     *     realisasi_fin: string,
     *     realisasi_signatures_box: string
     * }
     */
    protected function buildFprdSignaturePlaceholders(
        FormSubmission $submission,
        ?FormApproval $stepAtasan,
        ?FormApproval $stepHcm,
        ?FormApproval $stepFinance,
        ?FormApproval $stepBod,
        ?Collection $bodSteps = null
    ): array {
        $approvals = $submission->approvals->sortBy('step_order')->values();
        $resolvedBodSteps = ($bodSteps !== null ? $bodSteps : ($stepBod ? collect([$stepBod]) : collect()))
            ->filter(fn ($step): bool => $step instanceof FormApproval && !str_contains(strtolower((string) $step->step_name), 'realisasi'))
            ->values();

        $realisasiBodSteps = $approvals->filter(function (FormApproval $appr): bool {
            $name = strtolower((string) ($appr->step_name ?? ''));

            return str_contains($name, 'realisasi')
                && !$this->isHrRealisasiName($name)
                && !str_contains($name, 'finance')
                && ($this->isBodApproval($appr) || str_contains($name, 'bod'));
        })->values();

        $kategori = strtoupper(trim((string) ($submission->getValue('kategori_biaya') ?? '')));
        $tahapRaw = $submission->getValue('tahap_dana');
        $tahapList = [];
        if (is_string($tahapRaw) && $tahapRaw !== '') {
            $decoded = json_decode($tahapRaw, true);
            $tahapList = is_array($decoded)
                ? array_map(static fn ($v): string => strtoupper(trim((string) $v)), $decoded)
                : [strtoupper(trim($tahapRaw))];
        } elseif (is_array($tahapRaw)) {
            $tahapList = array_map(static fn ($v): string => strtoupper(trim((string) $v)), $tahapRaw);
        }

        $hasPengajuan = in_array('PENGAJUAN', $tahapList, true)
            || (!empty($submission->getValue('pengajuan_nominal')) || !empty($submission->getValue('pengajuan_tanggal')));
        $hasRealisasi = in_array('REALISASI', $tahapList, true)
            || (!empty($submission->getValue('realisasi_nominal')) || !empty($submission->getValue('realisasi_tanggal')));

        if (!$hasPengajuan && !$hasRealisasi) {
            $hasPengajuan = true;
        }

        // Resolve phase-specific HR, Manager, GM, and Finance approvals
        $pengajuanHcmStep = $approvals->first(function (FormApproval $appr): bool {
            $name = strtolower((string) ($appr->step_name ?? ''));
            $pos = strtolower((string) ($appr->verifier_position ?? ''));

            return !str_contains($name, 'realisasi')
                && (str_contains($name, 'human capital') || str_contains($name, 'hcm') || str_contains($pos, 'human capital') || str_contains($pos, 'hr manager'));
        }) ?? $stepHcm;

        $realisasiHcmStep = $approvals->first(function (FormApproval $appr): bool {
            $name = strtolower((string) ($appr->step_name ?? ''));

            return str_contains($name, 'pengisian realisasi')
                || (str_contains($name, 'realisasi') && (str_contains($name, 'hr') || str_contains($name, 'human capital')));
        });

        $pengajuanFinStep = $approvals->first(function (FormApproval $appr): bool {
            $name = strtolower((string) ($appr->step_name ?? ''));
            $pos = strtolower((string) ($appr->verifier_position ?? ''));

            return !str_contains($name, 'realisasi')
                && (str_contains($name, 'finance') || str_contains($name, 'fat manager') || str_contains($pos, 'fat manager') || str_contains($pos, 'finance manager'));
        }) ?? $stepFinance;

        $realisasiFinStep = $approvals->first(function (FormApproval $appr): bool {
            $name = strtolower((string) ($appr->step_name ?? ''));

            return str_contains($name, 'realisasi') && (str_contains($name, 'finance') || str_contains($name, 'fat'));
        });

        $managerStep = $approvals->first(function (FormApproval $appr): bool {
            $name = strtolower((string) ($appr->step_name ?? ''));
            $pos = strtolower((string) ($appr->verifier_position ?? ''));

            if (str_contains($name, 'general manager') || str_contains($pos, 'general manager')) {
                return false;
            }
            if (str_contains($name, 'human capital') || str_contains($pos, 'human capital') || str_contains($pos, 'hr manager')) {
                return false;
            }
            if (str_contains($name, 'finance') || str_contains($pos, 'fat manager') || str_contains($pos, 'finance manager')) {
                return false;
            }
            if ($this->isBodApproval($appr)) {
                return false;
            }

            return str_contains($name, 'persetujuan manager') || str_contains($pos, 'manager');
        });

        $gmStep = $approvals->first(function (FormApproval $appr): bool {
            $name = strtolower((string) ($appr->step_name ?? ''));
            $pos = strtolower((string) ($appr->verifier_position ?? ''));

            return !$this->isBodApproval($appr)
                && (str_contains($name, 'general manager') || str_contains($pos, 'general manager'));
        });

        // Submitter self-stamp when submitter IS Manager or General Manager
        $submitterUser = $submission->user;
        $submitterPosLower = strtolower((string) ($submission->submitter_position_name ?: ($submitterUser?->position?->name ?? '')));
        $submitterIsGm = ($submitterUser?->isGeneralManager() ?? false) || str_contains($submitterPosLower, 'general manager');
        $submitterIsManager = !$submitterIsGm
            && !($submitterUser?->isBod() ?? false)
            && str_contains($submitterPosLower, 'manager');

        $submittedTime = $submission->submitted_at
            ? $submission->submitted_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
            : '';
        $submitterPosDisplay = trim((string) ($submission->submitter_position_name ?: ($submitterUser?->position?->name ?? '')));
        $submitterPosHtml = $submitterPosDisplay !== ''
            ? '<div style="font-size:7px; color:#475569; margin-top:1px; line-height:1.15;">' . htmlspecialchars($submitterPosDisplay) . '</div>'
            : '';
        $submitterSelfStamp = '<div style="color:#166534; font-weight:bold; font-family:\'Courier New\', monospace; font-size:8.5px; line-height:1.2;">[DIAJUKAN DIGITAL]<br><span style="color:#64748b; font-size:7.5px; font-family:Arial;">'
            . $submittedTime . '</span></div><div style="font-size:8px; font-weight:bold; color:#0f172a; margin-top:2px; line-height:1.15;">'
            . htmlspecialchars((string) ($submission->submitter_name ?: ($submitterUser?->name ?? '-'))) . '</div>' . $submitterPosHtml;

        $projectManager = '&nbsp;';
        $projectGm = '&nbsp;';
        $nonProjectGm = '&nbsp;';
        $nonProjectBod = '&nbsp;';

        if ($kategori === 'PROJECT' || $kategori === '') {
            if ($managerStep) {
                $projectManager = $this->formatCompactApprovalStamp($managerStep);
            } elseif ($submitterIsManager) {
                $projectManager = $submitterSelfStamp;
            }

            if ($gmStep) {
                $projectGm = $this->formatCompactApprovalStamp($gmStep);
            } elseif ($submitterIsGm) {
                $projectGm = $submitterSelfStamp;
            } elseif ($stepAtasan && !$this->isBodApproval($stepAtasan) && !$managerStep) {
                $projectGm = $this->formatCompactApprovalStamp($stepAtasan);
            }
        } elseif ($kategori === 'NON_PROJECT') {
            if ($gmStep) {
                $nonProjectGm = $this->formatCompactApprovalStamp($gmStep);
            } elseif ($submitterIsGm) {
                $nonProjectGm = $submitterSelfStamp;
            } elseif ($stepAtasan && !$this->isBodApproval($stepAtasan) && !$managerStep) {
                $nonProjectGm = $this->formatCompactApprovalStamp($stepAtasan);
            }
        }

        if ($resolvedBodSteps->isNotEmpty()) {
            $nonProjectBod = $this->formatFprdBodSignaturesHtml($resolvedBodSteps);
        }

        $isTwoPhasePengajuan = ($pengajuanFinStep !== null && str_contains(strtolower((string) $pengajuanFinStep->step_name), 'persetujuan pengajuan'))
            || $realisasiHcmStep !== null
            || $realisasiFinStep !== null;

        $realisasiHcStamp = '&nbsp;';
        if ($realisasiHcmStep) {
            $realisasiHcStamp = $this->formatCompactApprovalStamp($realisasiHcmStep);
        } elseif ($hasRealisasi && $pengajuanHcmStep && !$isTwoPhasePengajuan) {
            $realisasiHcStamp = $this->formatCompactApprovalStamp($pengajuanHcmStep);
        }

        $realisasiFinStamp = '&nbsp;';
        if ($realisasiFinStep) {
            $realisasiFinStamp = $this->formatCompactApprovalStamp($realisasiFinStep);
        } elseif ($hasRealisasi && $pengajuanFinStep && !$isTwoPhasePengajuan) {
            $realisasiFinStamp = $this->formatCompactApprovalStamp($pengajuanFinStep);
        }

        if ($realisasiBodSteps->isNotEmpty()) {
            $realisasiBodStamp = $this->formatFprdBodSignaturesHtml($realisasiBodSteps);
            $realisasiSignaturesBox = '<table style="width: 100%; border-collapse: collapse; font-size: 9px;">'
                . '<tr>'
                . '<td style="width: 33%; border-right: 1px solid #000; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">' . $realisasiHcStamp . '</td>'
                . '<td style="width: 34%; border-right: 1px solid #000; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">' . $realisasiBodStamp . '</td>'
                . '<td style="width: 33%; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">' . $realisasiFinStamp . '</td>'
                . '</tr>'
                . '<tr>'
                . '<td style="width: 33%; border-top: 1px solid #000; border-right: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">HC Manager</td>'
                . '<td style="width: 34%; border-top: 1px solid #000; border-right: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">BOD (Direksi)</td>'
                . '<td style="width: 33%; border-top: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">Finance Manager</td>'
                . '</tr>'
                . '</table>';
        } else {
            $realisasiSignaturesBox = '<table style="width: 100%; border-collapse: collapse; font-size: 9px;">'
                . '<tr>'
                . '<td style="width: 50%; border-right: 1px solid #000; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">' . $realisasiHcStamp . '</td>'
                . '<td style="width: 50%; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">' . $realisasiFinStamp . '</td>'
                . '</tr>'
                . '<tr>'
                . '<td style="width: 50%; border-top: 1px solid #000; border-right: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">HC Manager</td>'
                . '<td style="width: 50%; border-top: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">Finance Manager</td>'
                . '</tr>'
                . '</table>';
        }

        return [
            'project_manager' => $projectManager,
            'project_gm' => $projectGm,
            'nonproject_gm' => $nonProjectGm,
            'nonproject_bod' => $nonProjectBod,
            'pengajuan_hc' => $hasPengajuan && $pengajuanHcmStep ? $this->formatCompactApprovalStamp($pengajuanHcmStep) : '&nbsp;',
            'pengajuan_fin' => $hasPengajuan && $pengajuanFinStep ? $this->formatCompactApprovalStamp($pengajuanFinStep) : '&nbsp;',
            'realisasi_hc' => $realisasiHcStamp,
            'realisasi_fin' => $realisasiFinStamp,
            'realisasi_signatures_box' => $realisasiSignaturesBox,
        ];
    }

    protected function isHrRealisasiName(string $stepNameLower): bool
    {
        return str_contains($stepNameLower, 'pengisian realisasi')
            || str_contains($stepNameLower, 'human capital')
            || str_contains($stepNameLower, 'hcm')
            || str_contains($stepNameLower, 'hr');
    }

    /**
     * Render one or multiple BOD approval stamps inside the FPRD BOD signature box.
     */
    protected function formatFprdBodSignaturesHtml(Collection $bodSteps): string
    {
        if ($bodSteps->isEmpty()) {
            return '&nbsp;';
        }

        if ($bodSteps->count() === 1) {
            return $this->formatCompactApprovalStamp($bodSteps->first());
        }

        $chunks = $bodSteps->values()->chunk(2);
        $html = '<table style="width:100%; border-collapse:collapse; border:none;">';
        foreach ($chunks as $pair) {
            $html .= '<tr>';
            $colWidth = $pair->count() === 1 ? '100%' : '50%';
            foreach ($pair as $bodStep) {
                $html .= '<td style="width:' . $colWidth . '; border:none; text-align:center; vertical-align:top; padding:1px 2px;">'
                    . $this->formatCompactApprovalStamp($bodStep)
                    . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</table>';

        return $html;
    }

    /**
     * Build a single unified sequential bottom signature table for FPRD:
     * Pemohon (User) -> sequential approvers (HR -> GM / BOD -> Finance Manager).
     */
    protected function buildFprdBottomSignaturesHtml(?FormSubmission $submission, bool $isBlankTemplate = false): string
    {
        $columns = [];

        if ($isBlankTemplate || !$submission) {
            $columns = [
                [
                    'title' => 'Pemohon',
                    'stamp' => '&nbsp;',
                    'name' => '( ........................ )',
                    'position' => 'Pemohon',
                ],
                [
                    'title' => 'HC Manager (HR)',
                    'stamp' => '&nbsp;',
                    'name' => '( ........................ )',
                    'position' => 'HR Manager - SLI',
                ],
                [
                    'title' => 'Atasan (GM / BOD)',
                    'stamp' => '&nbsp;',
                    'name' => '( ........................ )',
                    'position' => 'GM / Direksi',
                ],
                [
                    'title' => 'Finance Manager',
                    'stamp' => '&nbsp;',
                    'name' => '( ........................ )',
                    'position' => 'FAT Manager - SLI',
                ],
            ];
        } else {
            $submittedStamp = $submission->submitted_at
                ? '<div style="color:#166534; font-weight:bold; font-family:\'Courier New\', monospace; font-size:8.5px; line-height:1.2;">[DIAJUKAN DIGITAL]<br><span style="color:#64748b; font-size:7.5px; font-family:Arial;">'
                    . $submission->submitted_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB</span></div>'
                : '<div style="color:#94a3b8; font-style:italic; font-size:8.5px;">[Draft]</div>';

            $columns[] = [
                'title' => 'Pemohon',
                'stamp' => $submittedStamp,
                'name' => $submission->submitter_name ?: '-',
                'position' => $submission->submitter_position_name ?: 'Pemohon',
            ];

            $orderedApprovals = $submission->approvals
                ->sortBy('step_order')
                ->values();

            foreach ($orderedApprovals as $approval) {
                $stepLower = strtolower((string) $approval->step_name);
                $posLower = strtolower((string) $approval->verifier_position);

                if (str_contains($stepLower, 'human capital') || str_contains($posLower, 'human capital') || str_contains($posLower, 'hr manager')) {
                    $title = 'HC Manager (HR)';
                } elseif (str_contains($stepLower, 'finance') || str_contains($posLower, 'finance') || str_contains($posLower, 'fat manager')) {
                    $title = 'Finance Manager';
                } elseif ($this->isBodApproval($approval)) {
                    $title = 'BOD (Direksi)';
                } elseif (str_contains($stepLower, 'general manager') || str_contains($posLower, 'general manager')) {
                    $title = 'General Manager';
                } else {
                    $title = (string) ($approval->step_name ?: 'Verifier');
                }

                $columns[] = [
                    'title' => $title,
                    'stamp' => $this->formatCompactApprovalStamp($approval, false),
                    'name' => $approval->verifier_name ?: '-',
                    'position' => $approval->verifier_position ?: '-',
                ];
            }
        }

        $colWidth = number_format(100 / max(1, count($columns)), 2, '.', '');

        $headerCells = '';
        $stampCells = '';
        $footerCells = '';

        foreach ($columns as $col) {
            $headerCells .= '<td style="width:' . $colWidth . '%; border:1px solid #000; background-color:#f8fafc; font-weight:bold; padding:4px 3px; text-align:center;">'
                . htmlspecialchars((string) $col['title'])
                . '</td>';

            $stampCells .= '<td style="width:' . $colWidth . '%; border:1px solid #000; height:52px; vertical-align:middle; padding:4px 3px; text-align:center;">'
                . $col['stamp']
                . '</td>';

            $footerCells .= '<td style="width:' . $colWidth . '%; border:1px solid #000; padding:3px; text-align:center; vertical-align:top;">'
                . '<div style="font-weight:bold; font-size:8.5px; color:#0f172a;">' . htmlspecialchars((string) $col['name']) . '</div>'
                . '<div style="font-size:7.5px; color:#475569; margin-top:1px;">' . htmlspecialchars((string) $col['position']) . '</div>'
                . '</td>';
        }

        return '<table style="width:100%; border-collapse:collapse; border:1.5px solid #000; font-size:9px; margin-top:8px; page-break-inside:avoid;">'
            . '<tr>' . $headerCells . '</tr>'
            . '<tr>' . $stampCells . '</tr>'
            . '<tr>' . $footerCells . '</tr>'
            . '</table>';
    }

    protected function buildFbpdBottomSignaturesHtml(?FormSubmission $submission, bool $isBlankTemplate = false): string
    {
        $columns = [];

        if ($isBlankTemplate || !$submission) {
            $columns = [
                [
                    'title' => 'Karyawan',
                    'stamp' => '&nbsp;',
                    'name' => '( ........................ )',
                    'position' => 'Pemohon',
                ],
                [
                    'title' => 'Manager / Division Head',
                    'stamp' => '&nbsp;',
                    'name' => '( ........................ )',
                    'position' => 'Manager / Atasan',
                ],
                [
                    'title' => 'BoD',
                    'stamp' => '&nbsp;',
                    'name' => '( ........................ )',
                    'position' => 'Direksi',
                ],
                [
                    'title' => 'Human Capital Manager',
                    'stamp' => '&nbsp;',
                    'name' => '( ........................ )',
                    'position' => 'HR Manager - SLI',
                ],
            ];
        } else {
            $submittedStamp = $submission->submitted_at
                ? '<div style="color:#166534; font-weight:bold; font-family:\'Courier New\', monospace; font-size:8.5px; line-height:1.2;">[DIAJUKAN DIGITAL]<br><span style="color:#64748b; font-size:7.5px; font-family:Arial;">'
                    . $submission->submitted_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB</span></div>'
                : '<div style="color:#94a3b8; font-style:italic; font-size:8.5px;">[Draft]</div>';

            $columns[] = [
                'title' => 'Karyawan',
                'stamp' => $submittedStamp,
                'name' => $submission->submitter_name ?: '-',
                'position' => $submission->submitter_position_name ?: 'Pemohon',
            ];

            $orderedApprovals = $submission->approvals
                ->sortBy('step_order')
                ->values();

            foreach ($orderedApprovals as $approval) {
                $stepLower = strtolower((string) $approval->step_name);
                $posLower = strtolower((string) $approval->verifier_position);

                if (str_contains($stepLower, 'human capital') || str_contains($posLower, 'human capital') || str_contains($posLower, 'hr manager') || str_contains($stepLower, 'hr')) {
                    $title = 'Human Capital Manager';
                } elseif ($this->isBodApproval($approval)) {
                    $title = 'BoD';
                } elseif (str_contains($stepLower, 'general manager') || str_contains($posLower, 'general manager')) {
                    $title = 'General Manager';
                } elseif (str_contains($stepLower, 'manager') || str_contains($posLower, 'manager') || str_contains($stepLower, 'division')) {
                    $title = 'Manager';
                } else {
                    $title = (string) ($approval->step_name ?: 'Verifier');
                }

                $columns[] = [
                    'title' => $title,
                    'stamp' => $this->formatCompactApprovalStamp($approval, false),
                    'name' => $approval->verifier_name ?: '-',
                    'position' => $approval->verifier_position ?: '-',
                ];
            }
        }

        $colWidth = number_format(100 / max(1, count($columns)), 2, '.', '');
        $headerCells = '';
        $stampCells = '';
        $footerCells = '';

        foreach ($columns as $col) {
            $headerCells .= '<td style="width:' . $colWidth . '%; border:1px solid #000; background-color:#f8fafc; font-weight:bold; padding:4px 3px; text-align:center;">'
                . htmlspecialchars((string) $col['title'])
                . '</td>';

            $stampCells .= '<td style="width:' . $colWidth . '%; border:1px solid #000; height:52px; vertical-align:middle; padding:4px 3px; text-align:center;">'
                . $col['stamp']
                . '</td>';

            $footerCells .= '<td style="width:' . $colWidth . '%; border:1px solid #000; padding:3px; text-align:center; vertical-align:top;">'
                . '<div style="font-weight:bold; font-size:8.5px; color:#0f172a;">' . htmlspecialchars((string) $col['name']) . '</div>'
                . '<div style="font-size:7.5px; color:#475569; margin-top:1px;">' . htmlspecialchars((string) $col['position']) . '</div>'
                . '</td>';
        }

        return '<table style="width:100%; border-collapse:collapse; border:1.5px solid #000; font-size:9px; margin-top:4px; page-break-inside:avoid;">'
            . '<tr>' . $headerCells . '</tr>'
            . '<tr>' . $stampCells . '</tr>'
            . '<tr>' . $footerCells . '</tr>'
            . '</table>';
    }

    public function getDefaultCustomHtmlForFpb(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORMULIR PERMINTAAN BARANG (FPB)</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <div style="padding: 8px 10px;">
        {{fields_table}}
        {{approval_signatures}}
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFpd(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORMULIR PERJALANAN DINAS</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <div style="padding: 8px 10px;">
        {{fields_table}}
        {{approval_signatures}}
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFpc(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified HC Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORMULIR PERMOHONAN CUTI KARYAWAN</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <!-- DATA KARYAWAN -->
    <div class="section-heading">DATA KARYAWAN</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 40%;">Nama Lengkap</td>
            <td class="col-value" style="width: 60%; font-weight: bold;">{{submitter_name}}</td>
        </tr>
        <tr>
            <td class="col-label">Divisi / Jabatan</td>
            <td class="col-value">{{submitter_division}} / {{submitter_position}}</td>
        </tr>
    </table>

    <!-- KETERANGAN CUTI -->
    <div class="section-heading">KETERANGAN CUTI</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 40%;">Jenis Cuti</td>
            <td colspan="2" class="col-value">
                {{chk.jenis_cuti.tahunan}} Cuti Tahunan &nbsp;&nbsp;
                {{chk.jenis_cuti.sakit}} Cuti Sakit &nbsp;&nbsp;
                {{chk.jenis_cuti.khusus}} Cuti Khusus &nbsp;&nbsp;
                {{chk.jenis_cuti.melahirkan}} Cuti Melahirkan
            </td>
        </tr>
        <tr>
            <td class="col-label" style="width: 40%;">Lama cuti mulai tanggal s/d tanggal</td>
            <td style="width: 45%; text-align: center; font-size: 10.5px;">
                {{tanggal_mulai}} &nbsp;&nbsp; s/d &nbsp;&nbsp; {{tanggal_selesai}}
            </td>
            <td style="width: 15%; text-align: center; font-weight: bold; font-size: 10.5px;">
                {{jumlah_hari}} Hari
            </td>
        </tr>
        <tr>
            <td class="col-label">Sisa cuti pada tahun berjalan</td>
            <td colspan="2" class="col-value" style="font-weight: bold;">
                {{sisa_cuti}} Hari
            </td>
        </tr>
        <tr>
            <td class="col-label">No telepon yang bisa dihubungi selama cuti</td>
            <td colspan="2" class="col-value">
                {{no_telepon}}
            </td>
        </tr>
        <tr>
            <td colspan="3" class="col-alasan">
                <div class="label-alasan">Keterangan /Alasan :</div>
                <div class="text-alasan">{{alasan_cuti}}</div>
            </td>
        </tr>
    </table>

    <!-- SELAMA CUTI TUGAS DIGANTIKAN OLEH -->
    <div class="section-heading">SELAMA CUTI TUGAS DIGANTIKAN OLEH</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 40%;">Nama Lengkap</td>
            <td class="col-value" style="width: 60%; font-weight: bold;">{{pegawai_pengganti_name}}</td>
        </tr>
        <tr>
            <td class="col-label">Tanda tangan</td>
            <td class="col-value" style="height: 38px; vertical-align: middle;">
                {{pegawai_pengganti_signature}}
            </td>
        </tr>
    </table>

    <!-- Tanda Tangan 3 Kolom -->
    <div class="sig-container">
        <div class="sig-date">Surabaya, {{tanggal_surat}}</div>
        <table class="sig-table">
            <tr>
                <td style="width: 33.3%;">Pemohon Cuti,</td>
                <td style="width: 33.3%;">Persetujuan Atasan,</td>
                <td style="width: 33.3%;">HR & Regulatory</td>
            </tr>
            <tr class="sig-area">
                <td>{{pemohon_signature}}</td>
                <td>{{atasan_signature}}</td>
                <td>{{hcm_signature}}</td>
            </tr>
            <tr class="sig-names">
                <td>
                    <div class="sig-person">( {{submitter_name}} )</div>
                    <div class="sig-position">{{submitter_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{atasan_name}} )</div>
                    <div class="sig-position">{{atasan_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{hcm_name}} )</div>
                    <div class="sig-position">{{hcm_position}}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Catatan -->
    <div class="catatan-section">
        <div class="catatan-label">Catatan</div>
        <div class="catatan-content">{{approval_notes}}</div>
    </div>

    <!-- Perhatikan : -->
    <div class="perhatikan-section">
        <div class="perhatikan-title">Perhatikan :</div>
        <ol class="perhatikan-items">
            <li>Surat permohonan cuti ini harus diajukan minimal 1 minggu sebelum cuti dijalankan.</li>
            <li>Sebelum ada persetujuan dari atasan, tidak diperkenankan untuk meninggalkan/mendahului cuti, kecuali sakit dengan surat keterangan dokter atau keperluan yang mendadak.</li>
        </ol>
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFpi(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified HC Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORMULIR PERMOHONAN IZIN KARYAWAN (POTONG GAJI)</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <!-- DATA KARYAWAN -->
    <div class="section-heading">DATA KARYAWAN</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 40%;">Nama Lengkap</td>
            <td class="col-value" style="width: 60%; font-weight: bold;">{{submitter_name}}</td>
        </tr>
        <tr>
            <td class="col-label">Divisi / Jabatan</td>
            <td class="col-value">{{submitter_division}} / {{submitter_position}}</td>
        </tr>
    </table>

    <!-- KETERANGAN IZIN -->
    <div class="section-heading">KETERANGAN IZIN (TIDAK MEMOTONG SALDO CUTI)</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 40%;">Dasar Pengajuan Izin</td>
            <td colspan="2" class="col-value">
                {{chk.jenis_izin.belum_punya_jatah}} Belum Memiliki Jatah Cuti &nbsp;&nbsp;
                {{chk.jenis_izin.jatah_cuti_habis}} Jatah Cuti Habis<br>
                {{chk.jenis_izin.keperluan_pribadi}} Keperluan Pribadi / Keluarga &nbsp;&nbsp;
                {{chk.jenis_izin.lainnya}} Izin Lainnya
            </td>
        </tr>
        <tr>
            <td class="col-label" style="width: 40%;">Lama izin mulai tanggal s/d tanggal</td>
            <td style="width: 45%; text-align: center; font-size: 10.5px;">
                {{tanggal_mulai}} &nbsp;&nbsp; s/d &nbsp;&nbsp; {{tanggal_selesai}}
            </td>
            <td style="width: 15%; text-align: center; font-weight: bold; font-size: 10.5px;">
                {{jumlah_hari}} Hari
            </td>
        </tr>
        <tr>
            <td class="col-label">Status Pemotongan Gaji &amp; Cuti</td>
            <td colspan="2" class="col-value" style="font-weight: bold; color: #b91c1c;">
                Terhitung Potong Gaji (Unpaid Leave) &mdash; Tidak Mengurangi Saldo Cuti Tahunan
            </td>
        </tr>
        <tr>
            <td class="col-label">No telepon yang bisa dihubungi selama izin</td>
            <td colspan="2" class="col-value">
                {{no_telepon}}
            </td>
        </tr>
        <tr>
            <td colspan="3" class="col-alasan">
                <div class="label-alasan">Keterangan / Alasan :</div>
                <div class="text-alasan">{{alasan_izin}}</div>
            </td>
        </tr>
    </table>

    <!-- SELAMA IZIN TUGAS DIGANTIKAN OLEH -->
    <div class="section-heading">SELAMA IZIN TUGAS DIGANTIKAN OLEH</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 40%;">Nama Lengkap</td>
            <td class="col-value" style="width: 60%; font-weight: bold;">{{pegawai_pengganti_name}}</td>
        </tr>
        <tr>
            <td class="col-label">Tanda tangan</td>
            <td class="col-value" style="height: 38px; vertical-align: middle;">
                {{pegawai_pengganti_signature}}
            </td>
        </tr>
    </table>

    <!-- Tanda Tangan 3 Kolom -->
    <div class="sig-container">
        <div class="sig-date">Surabaya, {{tanggal_surat}}</div>
        <table class="sig-table">
            <tr>
                <td style="width: 33.3%;">Pemohon Izin,</td>
                <td style="width: 33.3%;">Persetujuan Atasan,</td>
                <td style="width: 33.3%;">HR & Regulatory</td>
            </tr>
            <tr class="sig-area">
                <td>{{pemohon_signature}}</td>
                <td>{{atasan_signature}}</td>
                <td>{{hcm_signature}}</td>
            </tr>
            <tr class="sig-names">
                <td>
                    <div class="sig-person">( {{submitter_name}} )</div>
                    <div class="sig-position">{{submitter_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{atasan_name}} )</div>
                    <div class="sig-position">{{atasan_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{hcm_name}} )</div>
                    <div class="sig-position">{{hcm_position}}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Catatan -->
    <div class="catatan-section">
        <div class="catatan-label">Catatan</div>
        <div class="catatan-content">{{approval_notes}}</div>
    </div>

    <!-- Perhatikan : -->
    <div class="perhatikan-section">
        <div class="perhatikan-title">Perhatikan :</div>
        <ol class="perhatikan-items">
            <li>Formulir ini khusus bagi karyawan yang belum memiliki jatah cuti atau jatah cuti tahunannya telah habis, dan hari kerja izin yang diajukan diperhitungkan sebagai potong gaji (unpaid leave).</li>
            <li>Pengajuan izin tidak memotong saldo cuti tahunan dan tetap memerlukan persetujuan Atasan serta Human Capital Manager sebelum izin dijalankan (kecuali keadaan mendadak).</li>
        </ol>
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFimp(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified HC Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORMULIR IZIN MENINGGALKAN PEKERJAAN</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <div class="intro-banner">
        Bersama ini, saya mohon untuk diberikan izin meninggalkan pekerjaan / terlambat sesuai keterangan di bawah ini:
    </div>

    <!-- DATA KARYAWAN -->
    <div class="section-heading">DATA KARYAWAN</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 28%;">Nama Lengkap</td>
            <td class="col-value" style="width: 38%; font-weight: bold;">{{submitter_name}}</td>
            <td class="col-label" style="width: 14%;">NIK / ID</td>
            <td class="col-value" style="width: 20%; font-weight: bold;">{{submitter_nip}}</td>
        </tr>
        <tr>
            <td class="col-label">Divisi / Departemen</td>
            <td class="col-value">{{submitter_division}} / {{submitter_department}}</td>
            <td class="col-label">Jabatan</td>
            <td class="col-value">{{submitter_position}}</td>
        </tr>
    </table>

    <!-- KETERANGAN IZIN -->
    <div class="section-heading">KETERANGAN MENINGGALKAN PEKERJAAN / TERLAMBAT</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 35%;">Jenis Izin</td>
            <td colspan="3" class="col-value" style="font-weight: bold;">{{field.jenis_izin}}</td>
        </tr>
        <tr>
            <td class="col-label">Hari / Tanggal</td>
            <td class="col-value" style="width: 25%;">{{field.tanggal_izin}}</td>
            <td class="col-label" style="width: 15%;">Waktu / Jam</td>
            <td class="col-value" style="width: 25%; font-weight: bold;">{{field.jam_mulai}} &nbsp; s/d &nbsp; {{field.jam_selesai}} WIB</td>
        </tr>
        <tr>
            <td colspan="4" class="col-alasan">
                <div class="label-alasan">Keterangan / Alasan Meninggalkan Pekerjaan :</div>
                <div class="text-alasan" style="min-height: 55px;">{{field.alasan_izin}}</div>
            </td>
        </tr>
    </table>

    <!-- Tanda Tangan 3 Kolom -->
    <div class="sig-container">
        <div class="sig-date">Surabaya, {{tanggal_surat}}</div>
        <table class="sig-table">
            <tr>
                <td style="width: 33.3%;">Pemohon,</td>
                <td style="width: 33.3%;">Persetujuan Atasan,</td>
                <td style="width: 33.3%;">HR & Regulatory</td>
            </tr>
            <tr class="sig-area">
                <td>{{pemohon_signature}}</td>
                <td>{{atasan_signature}}</td>
                <td>{{hcm_signature}}</td>
            </tr>
            <tr class="sig-names">
                <td>
                    <div class="sig-person">( {{submitter_name}} )</div>
                    <div class="sig-position">{{submitter_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{atasan_name}} )</div>
                    <div class="sig-position">{{atasan_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{hcm_name}} )</div>
                    <div class="sig-position">{{hcm_position}}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Catatan -->
    <div class="catatan-section">
        <div class="catatan-label">Catatan</div>
        <div class="catatan-content">{{approval_notes}}</div>
    </div>

    <!-- Perhatikan -->
    <div class="perhatikan-section">
        <div class="perhatikan-title">Perhatikan :</div>
        <ol class="perhatikan-items">
            <li>Formulir izin wajib mendapatkan persetujuan Atasan Langsung dan HR sebelum meninggalkan area pekerjaan (kecuali kondisi darurat).</li>
            <li>Karyawan wajib kembali bertugas tepat waktu apabila izin bersifat sementara di tengah jam kerja.</li>
        </ol>
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFlh(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified HC Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORMULIR LEMBUR HARIAN</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <!-- DIAJUKAN OLEH -->
    <div class="section-heading">DIAJUKAN OLEH (DATA KARYAWAN)</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 30%;">Nama Lengkap</td>
            <td class="col-value" style="width: 70%; font-weight: bold;">{{submitter_name}}</td>
        </tr>
        <tr>
            <td class="col-label">No. Induk Pegawai (NIK)</td>
            <td class="col-value" style="font-weight: bold;">{{submitter_nip}}</td>
        </tr>
        <tr>
            <td class="col-label">Jabatan</td>
            <td class="col-value">{{submitter_position}}</td>
        </tr>
        <tr>
            <td class="col-label">Divisi / Departemen</td>
            <td class="col-value">{{submitter_division}} / {{submitter_department}}</td>
        </tr>
    </table>

    <!-- TUGAS YANG DIKERJAKAN & WAKTU LEMBUR -->
    <div class="section-heading">TUGAS YANG DIKERJAKAN</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 30%;">Tanggal Lembur</td>
            <td class="col-value" style="width: 30%; font-weight: bold;">{{field.tanggal_lembur}}</td>
            <td class="col-label" style="width: 15%;">Kategori Hari</td>
            <td class="col-value" style="width: 25%;">{{field.jenis_hari}}</td>
        </tr>
        <tr>
            <td class="col-label">Jam Lembur</td>
            <td class="col-value" style="font-weight: bold;">{{field.jam_mulai}} &nbsp; s/d &nbsp; {{field.jam_selesai}} WIB</td>
            <td class="col-label">Total Durasi</td>
            <td class="col-value" style="font-weight: bold;">{{field.total_jam_lembur}}</td>
        </tr>
        <tr>
            <td colspan="4" class="col-alasan">
                <div class="label-alasan">Uraian Tugas / Pekerjaan yang Dikerjakan :</div>
                <div class="text-alasan" style="min-height: 55px;">{{field.tugas_dikerjakan}}</div>
            </td>
        </tr>
    </table>

    <!-- DUKUNGAN YANG DIBUTUHKAN -->
    <div class="section-heading">DUKUNGAN YANG DIBUTUHKAN</div>
    <table class="table-bordered">
        <tr>
            <td class="col-alasan" style="min-height: 36px;">
                <div class="text-alasan" style="min-height: 32px;">{{field.dukungan_dibutuhkan}}</div>
            </td>
        </tr>
    </table>

    <!-- CATATAN LAINNYA -->
    <div class="section-heading">CATATAN LAINNYA</div>
    <table class="table-bordered">
        <tr>
            <td class="col-alasan">
                <div class="text-alasan" style="min-height: 28px;">{{field.catatan_lembur}}</div>
            </td>
        </tr>
    </table>

    <!-- Tanda Tangan 3 Kolom -->
    <div class="sig-container">
        <div class="sig-date">Surabaya, {{tanggal_surat}}</div>
        <table class="sig-table">
            <tr>
                <td style="width: 33.3%;">Diajukan Oleh,</td>
                <td style="width: 33.3%;">Persetujuan Atasan,</td>
                <td style="width: 33.3%;">HR & Regulatory</td>
            </tr>
            <tr class="sig-area">
                <td>{{pemohon_signature}}</td>
                <td>{{atasan_signature}}</td>
                <td>{{hcm_signature}}</td>
            </tr>
            <tr class="sig-names">
                <td>
                    <div class="sig-person">( {{submitter_name}} )</div>
                    <div class="sig-position">{{submitter_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{atasan_name}} )</div>
                    <div class="sig-position">{{atasan_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{hcm_name}} )</div>
                    <div class="sig-position">{{hcm_position}}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Catatan Verifier -->
    <div class="catatan-section">
        <div class="catatan-label">Catatan Persetujuan</div>
        <div class="catatan-content">{{approval_notes}}</div>
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFptk(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified HC Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORMULIR PERMINTAAN KEBUTUHAN TENAGA KERJA</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <!-- INFORMASI KEBUTUHAN -->
    <div class="section-heading">INFORMASI KEBUTUHAN TENAGA KERJA</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 28%;">Departemen / Bagian</td>
            <td class="col-value" style="width: 34%; font-weight: bold;">{{field.departemen_bagian}}</td>
            <td class="col-label" style="width: 18%;">Divisi Pengaju</td>
            <td class="col-value" style="width: 20%;">{{submitter_division}}</td>
        </tr>
        <tr>
            <td class="col-label">Jabatan Dibutuhkan</td>
            <td class="col-value" style="font-weight: bold;">{{field.jabatan_dibutuhkan}}</td>
            <td class="col-label">Jumlah Kebutuhan</td>
            <td class="col-value" style="font-weight: bold;">{{field.jumlah_kebutuhan}} Orang</td>
        </tr>
        <tr>
            <td class="col-label">Status Karyawan</td>
            <td class="col-value">
                {{chk.status_karyawan.pkwtt}} Tetap (PKWTT) &nbsp;
                {{chk.status_karyawan.kontrak}} Kontrak &nbsp;
                {{chk.status_karyawan.magang}} Magang &nbsp;
                {{chk.status_karyawan.harian}} Harian
            </td>
            <td class="col-label">Tgl Dibutuhkan</td>
            <td class="col-value" style="font-weight: bold;">{{field.tanggal_dibutuhkan}}</td>
        </tr>
        <tr>
            <td class="col-label">Alasan Permintaan</td>
            <td colspan="3" class="col-value">
                {{chk.alasan_permintaan.penambahan}} Penambahan Tenaga Kerja &nbsp;&nbsp;&nbsp;
                {{chk.alasan_permintaan.menggantikan}} Menggantikan Karyawan
            </td>
        </tr>
    </table>

    <!-- URAIAN TUGAS -->
    <div class="section-heading">URAIAN TUGAS DAN TANGGUNG JAWAB</div>
    <table class="table-bordered">
        <tr>
            <td class="col-alasan">
                <div class="text-alasan" style="min-height: 48px;">{{field.uraian_tugas}}</div>
            </td>
        </tr>
    </table>

    <!-- KUALIFIKASI -->
    <div class="section-heading">KUALIFIKASI YANG DIBUTUHKAN</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 28%;">1. Jenis Kelamin</td>
            <td class="col-value" style="width: 34%;">
                {{chk.jenis_kelamin.laki_laki}} Laki-laki &nbsp;&nbsp;
                {{chk.jenis_kelamin.perempuan}} Perempuan &nbsp;&nbsp;
                {{chk.jenis_kelamin.bebas}} Keduanya
            </td>
            <td class="col-label" style="width: 14%;">2. Usia</td>
            <td class="col-value" style="width: 24%;">{{field.batas_umur}}</td>
        </tr>
        <tr>
            <td class="col-label">3. Pendidikan</td>
            <td colspan="3" class="col-value">
                {{chk.pendidikan_terakhir.sma}} SMA/D1 &nbsp;&nbsp;
                {{chk.pendidikan_terakhir.diploma}} D2/D3/D4 &nbsp;&nbsp;
                {{chk.pendidikan_terakhir.s1}} S1 &nbsp;&nbsp;
                {{chk.pendidikan_terakhir.s2}} S2 &nbsp;&nbsp;
                {{chk.pendidikan_terakhir.lainnya}} Lain-lain
            </td>
        </tr>
        <tr>
            <td class="col-label">4. Keterampilan</td>
            <td colspan="3" class="col-value">{{field.keterampilan}}</td>
        </tr>
        <tr>
            <td class="col-label">5. Pengalaman Kerja</td>
            <td colspan="3" class="col-value">{{field.pengalaman_kerja}}</td>
        </tr>
        <tr>
            <td class="col-label">6. Kemampuan Bahasa</td>
            <td colspan="3" class="col-value">{{field.kemampuan_bahasa}}</td>
        </tr>
        <tr>
            <td class="col-label">7. Kepribadian</td>
            <td colspan="3" class="col-value">{{field.kepribadian}}</td>
        </tr>
        <tr>
            <td class="col-label">8. Lain-lain</td>
            <td colspan="3" class="col-value">{{field.kualifikasi_lain}}</td>
        </tr>
    </table>

    <!-- Tanda Tangan 3 Kolom -->
    <div class="sig-container">
        <div class="sig-date">Surabaya, {{tanggal_surat}}</div>
        <table class="sig-table">
            <tr>
                <td style="width: 33.3%;">Diminta Oleh (Pemohon),</td>
                <td style="width: 33.3%;">Persetujuan Atasan,</td>
                <td style="width: 33.3%;">HR & Regulatory</td>
            </tr>
            <tr class="sig-area">
                <td>{{pemohon_signature}}</td>
                <td>{{atasan_signature}}</td>
                <td>{{hcm_signature}}</td>
            </tr>
            <tr class="sig-names">
                <td>
                    <div class="sig-person">( {{submitter_name}} )</div>
                    <div class="sig-position">{{submitter_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{atasan_name}} )</div>
                    <div class="sig-position">{{atasan_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{hcm_name}} )</div>
                    <div class="sig-position">{{hcm_position}}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Catatan -->
    <div class="catatan-section">
        <div class="catatan-label">Catatan</div>
        <div class="catatan-content">{{approval_notes}}</div>
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFbpd(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified HC Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORMULIR BIAYA PERJALANAN DINAS</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <!-- Kategori Perjalanan -->
    <table class="table-bordered">
        <tr>
            <td style="width: 50%; text-align: center; font-weight: bold;">
                {{chk.wilayah_dinas.dalam_negeri}} Dalam Negeri
            </td>
            <td style="width: 50%; text-align: center; font-weight: bold;">
                {{chk.wilayah_dinas.luar_negeri}} Luar Negeri
            </td>
        </tr>
    </table>

    <!-- DATA KARYAWAN & TUJUAN -->
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 24%;">Nama</td>
            <td colspan="3" class="col-value" style="font-weight: bold;">{{submitter_name}} ({{submitter_nip}})</td>
        </tr>
        <tr>
            <td class="col-label">Jabatan</td>
            <td class="col-value" style="width: 30%;">{{submitter_position}}</td>
            <td class="col-label" style="width: 16%;">Departemen</td>
            <td class="col-value" style="width: 30%;">{{submitter_department}}</td>
        </tr>
        <tr>
            <td class="col-label">Tempat Tujuan</td>
            <td colspan="3" class="col-value" style="font-weight: bold;">{{field.tempat_tujuan}}</td>
        </tr>
        <tr>
            <td class="col-label" style="vertical-align: top;">Uraian Tugas</td>
            <td colspan="3" class="col-value" style="min-height: 45px; vertical-align: top;">{{field.uraian_tugas}}</td>
        </tr>
        <tr>
            <td class="col-label">Berangkat</td>
            <td class="col-value">Tanggal: <strong>{{field.tanggal_berangkat}}</strong></td>
            <td class="col-label">Jam</td>
            <td class="col-value">{{field.jam_berangkat}} WIB</td>
        </tr>
        <tr>
            <td class="col-label">Kembali</td>
            <td class="col-value">Tanggal: <strong>{{field.tanggal_kembali}}</strong></td>
            <td class="col-label">Jam</td>
            <td class="col-value">{{field.jam_kembali}} WIB</td>
        </tr>
        <tr>
            <td class="col-label" style="vertical-align: top;">Transportasi</td>
            <td colspan="3" class="col-value" style="line-height: 1.6;">
                {{chk.transportasi.pesawat}} Pesawat Terbang &nbsp;&nbsp;&nbsp;
                {{chk.transportasi.kereta}} Kereta Api &nbsp;&nbsp;&nbsp;
                {{chk.transportasi.bus_travel}} Bus / Travel<br>
                {{chk.transportasi.kendaraan_perusahaan}} Kendaraan Perusahaan &nbsp;&nbsp;&nbsp;
                {{chk.transportasi.kendaraan_pribadi}} Kendaraan Pribadi &nbsp;&nbsp;&nbsp;
                {{chk.transportasi.lainnya}} Lain-lain {{field.transportasi_lainnya_inline}}
            </td>
        </tr>
        <tr>
            <td class="col-label" style="vertical-align: top;">Penginapan</td>
            <td colspan="3" class="col-value" style="line-height: 1.6;">
                {{chk.penginapan.hotel}} Hotel &nbsp;&nbsp;&nbsp;
                {{chk.penginapan.mes}} Mes / Asrama Perusahaan &nbsp;&nbsp;&nbsp;
                {{chk.penginapan.rumah_saudara}} Rumah Saudara / Kenalan &nbsp;&nbsp;&nbsp;
                {{chk.penginapan.lainnya}} Lain-lain {{field.penginapan_lainnya_inline}}
            </td>
        </tr>
        <tr>
            <td class="col-label" style="vertical-align: top;">Passport</td>
            <td colspan="3" class="col-value">
                {{chk.passport.tidak_perlu}} Dalam Negeri &nbsp;&nbsp;
                {{chk.passport.ada}} Ada &nbsp;&nbsp;
                {{chk.passport.belum_ada}} Belum Ada &nbsp;&nbsp;
                {{chk.passport.perpanjang}} Perlu Diperpanjang
            </td>
        </tr>
        <tr>
            <td class="col-label" style="vertical-align: top;">A. Pembayaran Dimuka</td>
            <td colspan="3" class="col-value" style="padding: 6px 8px;">
                <table style="width:100%; border-collapse: collapse; font-size: 10px;">
                    <tr>
                        <td style="border:none; padding: 2px 0; width: 32%;">Uang Makan</td>
                        <td style="border:none; padding: 2px 0;">: {{field.hari_uang_makan}} Hari x {{field.tarif_uang_makan}}</td>
                        <td style="border:none; padding: 2px 0; text-align:right; font-weight:bold; white-space:nowrap;">= {{field.total_uang_makan}}</td>
                    </tr>
                    <tr>
                        <td style="border:none; padding: 2px 0;">Uang Transport</td>
                        <td style="border:none; padding: 2px 0;">: {{field.hari_uang_transport}} Hari x {{field.tarif_uang_transport}}</td>
                        <td style="border:none; padding: 2px 0; text-align:right; font-weight:bold; white-space:nowrap;">= {{field.total_uang_transport}}</td>
                    </tr>
                    <tr>
                        <td style="border:none; padding: 2px 0;">Pembayaran Dimuka Lainnya</td>
                        <td style="border:none; padding: 2px 0;">: {{field.keterangan_pembayaran_dimuka}}</td>
                        <td style="border:none; padding: 2px 0; text-align:right; font-weight:bold; white-space:nowrap;">= {{field.nominal_pembayaran_dimuka}}</td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="col-label" style="vertical-align: top;">B. Rincian Biaya Tiket / Hotel / Lain-lain</td>
            <td colspan="3" class="col-value" style="padding: 6px 8px;">{{field.biaya_lain_lain}}</td>
        </tr>
        <tr>
            <td class="col-label" style="vertical-align: top;">C. Lain-lain / Reimbursement</td>
            <td colspan="3" class="col-value" style="padding: 6px 8px;">
                <table style="width:100%; border-collapse: collapse; font-size: 10px;">
                    <tr>
                        <td style="border:none; padding: 2px 0; width: 70%;">{{field.keterangan_reimbursement}}</td>
                        <td style="border:none; padding: 2px 0; text-align:right; font-weight:bold; white-space:nowrap;">{{field.nominal_reimbursement}}</td>
                    </tr>
                    <tr>
                        <td style="border:none; border-top: 1px solid #000; padding: 5px 0 2px 0; font-weight:bold;">TOTAL PENGAJUAN BIAYA PERJALANAN DINAS</td>
                        <td style="border:none; border-top: 1px solid #000; padding: 5px 0 2px 0; text-align:right; font-weight:bold; font-size: 11px; white-space:nowrap;">{{field.total_biaya_dinas}}</td>
                    </tr>
                    <tr>
                        <td colspan="2" style="border:none; padding: 2px 0 0 0; text-align:right; font-size: 9.5px; font-style:italic;">
                            <strong>Terbilang:</strong> {{terbilang.total_biaya_dinas}}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Ketentuan & Kewajiban Karyawan -->
    <div style="border: 1px solid #000; padding: 6px 8px; margin-top: 8px; font-size: 9px; line-height: 1.45;">
        <div style="background-color: #fef08a; font-weight: bold; padding: 2px 5px; margin-bottom: 4px; text-transform: uppercase;">
            KETENTUAN &amp; KEWAJIBAN KARYAWAN
        </div>
        <ol style="margin: 0; padding-left: 16px;">
            <li><strong>WAJIB melampirkan ITINERARY PERDIN</strong> (format dari HRD) yang telah di-approve oleh atasan.</li>
            <li>Totalan perdin <strong>WAJIB dilampiri LAPORAN PERJALANAN DINAS</strong> yang ditandatangani oleh atasan, paling lambat 3 hari kerja dari tanggal kembali.</li>
            <li>Tetap melakukan absensi sesuai ketentuan perusahaan. Apabila melakukan tugas di luar kantor, karyawan wajib melapor dan mengikuti prosedur absensi yang berlaku.</li>
        </ol>
    </div>

    <!-- Catatan (Tepat di atas Tanda Tangan) -->
    <div class="catatan-section" style="margin-top: 8px;">
        <div class="catatan-label">Catatan</div>
        <div class="catatan-content">{{approval_notes}}</div>
    </div>

    <!-- Tanda Tangan Dinamis Sesuai Urutan Approval -->
    <div class="sig-container" style="margin-top: 8px;">
        <div class="sig-date">Surabaya, {{tanggal_surat}}</div>
        {{fbpd_bottom_signatures}}
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFsppd(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified HC Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>SURAT PERINTAH PERJALANAN DINAS (SPPD)</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <div class="intro-banner">
        Demi kepentingan operasional PT Sarana Logistik Indonesia, dengan ini menugaskan kepada karyawan berikut:
    </div>

    <!-- IDENTITAS PENUGASAN -->
    <div class="section-heading">DATA PENERIMA TUGAS & RINCIAN PENUGASAN</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 20%;">Nama</td>
            <td class="col-value" style="width: 32%; font-weight: bold;">{{field.penerima_tugas_nama}}</td>
            <td class="col-label" style="width: 18%;">Jabatan</td>
            <td class="col-value" style="width: 30%;">{{fsppd_penerima_jabatan}}</td>
        </tr>
        <tr>
            <td class="col-label">NIK / ID</td>
            <td class="col-value" style="font-weight: bold;">{{fsppd_penerima_nip}}</td>
            <td class="col-label">Dept / Divisi</td>
            <td class="col-value">{{fsppd_penerima_dept_div}}</td>
        </tr>
        <tr>
            <td class="col-label">Tujuan Kota</td>
            <td class="col-value" style="font-weight: bold;">{{field.tujuan_kota}}</td>
            <td class="col-label">Alasan Perjalanan</td>
            <td class="col-value" style="font-weight: bold;">{{field.alasan_perjalanan}}</td>
        </tr>
        <tr>
            <td class="col-label">Pengikut / Tim</td>
            <td class="col-value">{{field.pengikut}}</td>
            <td class="col-label">Tgl Berangkat / Kembali</td>
            <td class="col-value"><strong>{{field.tanggal_berangkat}}</strong> s/d <strong>{{field.tanggal_kembali}}</strong></td>
        </tr>
        <tr>
            <td class="col-label">Nama Agenda / Training</td>
            <td class="col-value">{{field.nama_agenda_training}}</td>
            <td class="col-label">Tema Agenda</td>
            <td class="col-value">{{field.tema_agenda}}</td>
        </tr>
    </table>

    <!-- RINCIAN RUNDOWN -->
    <div class="section-heading">RINCIAN TUGAS DALAM PERJALANAN DINAS (RUNDOWN)</div>
    <div style="padding: 6px 8px;">
        {{field.rundown_perjalanan}}
    </div>

    <!-- Tanda Tangan 3 Kolom -->
    <div class="sig-container">
        <div class="sig-date">Surabaya, {{tanggal_surat}}</div>
        <table class="sig-table">
            <tr>
                <td style="width: 33.3%;">Pemberi Tugas / Pemohon,</td>
                <td style="width: 33.3%;">Persetujuan Atasan,</td>
                <td style="width: 33.3%;">HR & Regulatory</td>
            </tr>
            <tr class="sig-area">
                <td>{{pemohon_signature}}</td>
                <td>{{atasan_signature}}</td>
                <td>{{hcm_signature}}</td>
            </tr>
            <tr class="sig-names">
                <td>
                    <div class="sig-person">( {{submitter_name}} )</div>
                    <div class="sig-position">{{submitter_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{atasan_name}} )</div>
                    <div class="sig-position">{{atasan_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{hcm_name}} )</div>
                    <div class="sig-position">{{hcm_position}}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Catatan -->
    <div class="catatan-section">
        <div class="catatan-label">Catatan</div>
        <div class="catatan-content">{{approval_notes}}</div>
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFpp(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified HC Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORMULIR PERMOHONAN PELATIHAN</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <!-- DATA KARYAWAN -->
    <div class="section-heading">DATA KARYAWAN PENGAJU</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 28%;">Nama Karyawan</td>
            <td class="col-value" style="width: 38%; font-weight: bold;">{{submitter_name}}</td>
            <td class="col-label" style="width: 14%;">NIK / ID</td>
            <td class="col-value" style="width: 20%; font-weight: bold;">{{submitter_nip}}</td>
        </tr>
        <tr>
            <td class="col-label">Jabatan</td>
            <td class="col-value">{{submitter_position}}</td>
            <td class="col-label">Departemen / Divisi</td>
            <td class="col-value">{{submitter_department}} / {{submitter_division}}</td>
        </tr>
    </table>

    <!-- SUB PROGRAM PELATIHAN -->
    <div class="section-heading">PROGRAM PELATIHAN</div>
    <table class="table-bordered">
        <tr>
            <td class="col-label" style="width: 32%;">Nama Program Pelatihan</td>
            <td colspan="3" class="col-value" style="font-weight: bold;">{{field.nama_program}}</td>
        </tr>
        <tr>
            <td class="col-label">Penyelenggara</td>
            <td class="col-value" style="width: 28%;">{{field.penyelenggara}}</td>
            <td class="col-label" style="width: 14%;">Tempat</td>
            <td class="col-value" style="width: 26%;">{{field.tempat_pelatihan}}</td>
        </tr>
        <tr>
            <td class="col-label">Tanggal Pelaksanaan</td>
            <td colspan="3" class="col-value" style="font-weight: bold;">
                {{field.tanggal_mulai}} &nbsp;&nbsp; s/d &nbsp;&nbsp; {{field.tanggal_selesai}}
            </td>
        </tr>
    </table>

    <!-- SUB RINCIAN BIAYA -->
    <div class="section-heading">RINCIAN BIAYA PELATIHAN</div>
    <div style="padding: 6px 8px;">
        {{field.rincian_biaya}}
    </div>

    <!-- SUB SASARAN PROGRAM PELATIHAN -->
    <div class="section-heading">SASARAN PROGRAM PELATIHAN</div>
    <table class="table-bordered">
        <tr>
            <td class="col-alasan">
                <div class="text-alasan" style="min-height: 55px;">{{field.sasaran_pelatihan}}</div>
            </td>
        </tr>
    </table>

    <!-- Tanda Tangan 3 Kolom -->
    <div class="sig-container">
        <div class="sig-date">Surabaya, {{tanggal_surat}}</div>
        <table class="sig-table">
            <tr>
                <td style="width: 33.3%;">Pemohon,</td>
                <td style="width: 33.3%;">Persetujuan Atasan,</td>
                <td style="width: 33.3%;">HR & Regulatory</td>
            </tr>
            <tr class="sig-area">
                <td>{{pemohon_signature}}</td>
                <td>{{atasan_signature}}</td>
                <td>{{hcm_signature}}</td>
            </tr>
            <tr class="sig-names">
                <td>
                    <div class="sig-person">( {{submitter_name}} )</div>
                    <div class="sig-position">{{submitter_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{atasan_name}} )</div>
                    <div class="sig-position">{{atasan_position}}</div>
                </td>
                <td>
                    <div class="sig-person">( {{hcm_name}} )</div>
                    <div class="sig-position">{{hcm_position}}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Catatan -->
    <div class="catatan-section">
        <div class="catatan-label">Catatan</div>
        <div class="catatan-content">{{approval_notes}}</div>
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFprd(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORM PENGAJUAN DAN REALISASI DANA</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <!-- Informasi Nomor, Departement & Jenis Pengeluaran -->
    <div style="padding: 8px 10px;">
        <table style="width: 100%; border-collapse: collapse; font-size: 10px; margin-bottom: 6px;">
            <tr>
                <td style="width: 19%; font-weight: bold; padding: 3px 2px;">NOMOR</td>
                <td style="width: 2%; padding: 3px 2px;">:</td>
                <td style="padding: 3px 2px; font-weight: bold;">{{document_number}}</td>
            </tr>
            <tr>
                <td style="font-weight: bold; padding: 3px 2px;">DEPARTEMENT</td>
                <td style="padding: 3px 2px;">:</td>
                <td style="padding: 3px 2px; font-weight: bold;">
                    MKT &nbsp; {{chk.departemen.MKT}} &nbsp;&nbsp;&nbsp;&nbsp;
                    BIS &nbsp; {{chk.departemen.BIS}} &nbsp;&nbsp;&nbsp;&nbsp;
                    FAT &nbsp; {{chk.departemen.FAT}} &nbsp;&nbsp;&nbsp;&nbsp;
                    HRD &nbsp; {{chk.departemen.HRD}}
                </td>
            </tr>
            <tr>
                <td style="font-weight: bold; padding: 3px 2px;">JENIS PENGELUARAN</td>
                <td style="padding: 3px 2px;">:</td>
                <td style="padding: 3px 2px; font-weight: bold;">
                    ENTERTAIN &nbsp; {{chk.jenis_pengeluaran.ENTERTAIN}} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
                    LAIN-LAIN &nbsp; {{chk.jenis_pengeluaran.LAIN_LAIN}}
                </td>
            </tr>
        </table>

        <!-- KATEGORI BIAYA: PROJECT vs NON PROJECT (OVERHEAD) -->
        <table style="width: 100%; border-collapse: collapse; border: 1.5px solid #000; font-size: 9.5px;">
            <tr>
                <td colspan="2" style="border: 1px solid #000; text-align: center; font-weight: bold; padding: 4px; background-color: #f8fafc; letter-spacing: 0.4px;">
                    KATEGORI BIAYA
                </td>
            </tr>
            <tr>
                <td style="width: 50%; border: 1px solid #000; text-align: center; font-weight: bold; padding: 3px;">
                    {{chk.kategori_biaya.PROJECT}} &nbsp; PROJECT
                </td>
                <td style="width: 50%; border: 1px solid #000; text-align: center; font-weight: bold; padding: 3px;">
                    {{chk.kategori_biaya.NON_PROJECT}} &nbsp; NON PROJECT (OVERHEAD)
                </td>
            </tr>
            <tr>
                <!-- Kolom Kiri: PROJECT -->
                <td style="width: 50%; border: 1px solid #000; vertical-align: top; padding: 0;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 9.5px;">
                        <tr><td style="width: 38%; padding: 2px 6px;">Nomor SO</td><td style="width: 4%; padding: 2px 0;">:</td><td style="padding: 2px 6px 2px 2px; font-weight: bold;">{{field.project_nomor_so}}</td></tr>
                        <tr><td style="padding: 2px 6px;">Nama Project</td><td style="padding: 2px 0;">:</td><td style="padding: 2px 6px 2px 2px;">{{field.project_nama}}</td></tr>
                        <tr><td style="padding: 2px 6px 6px 6px;">Nilai Project</td><td style="padding: 2px 0 6px 0;">:</td><td style="padding: 2px 6px 6px 2px;">{{field.project_nilai}}</td></tr>
                        <tr><td style="padding: 2px 6px;">Nama Perusahaan</td><td style="padding: 2px 0;">:</td><td style="padding: 2px 6px 2px 2px;">{{field.project_nama_perusahaan}}</td></tr>
                        <tr><td style="padding: 2px 6px;">Jabatan</td><td style="padding: 2px 0;">:</td><td style="padding: 2px 6px 2px 2px;">{{field.project_jabatan}}</td></tr>
                        <tr><td style="padding: 2px 6px; vertical-align: top;">Keperluan</td><td style="padding: 2px 0; vertical-align: top;">:</td><td style="padding: 2px 6px 2px 2px;">{{field.project_keperluan}}</td></tr>
                        <tr><td style="padding: 2px 6px;">Lokasi</td><td style="padding: 2px 0;">:</td><td style="padding: 2px 6px 2px 2px;">{{field.project_lokasi}}</td></tr>
                        <tr><td style="padding: 2px 6px 6px 6px;">Nominal</td><td style="padding: 2px 0 6px 0;">:</td><td style="padding: 2px 6px 6px 2px; font-weight: bold;">{{field.project_nominal}}</td></tr>
                    </table>
                </td>

                <!-- Kolom Kanan: NON PROJECT (OVERHEAD) -->
                <td style="width: 50%; border: 1px solid #000; vertical-align: top; padding: 0;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 9.5px;">
                        <tr><td colspan="3" style="padding: 2px 6px;">&nbsp;</td></tr>
                        <tr><td colspan="3" style="padding: 2px 6px;">&nbsp;</td></tr>
                        <tr><td colspan="3" style="padding: 2px 6px 6px 6px;">&nbsp;</td></tr>
                        <tr><td style="width: 38%; padding: 2px 6px;">Nama Perusahaan</td><td style="width: 4%; padding: 2px 0;">:</td><td style="padding: 2px 6px 2px 2px;">{{field.non_project_nama_perusahaan}}</td></tr>
                        <tr><td style="padding: 2px 6px;">Jabatan</td><td style="padding: 2px 0;">:</td><td style="padding: 2px 6px 2px 2px;">{{field.non_project_jabatan}}</td></tr>
                        <tr><td style="padding: 2px 6px; vertical-align: top;">Keperluan</td><td style="padding: 2px 0; vertical-align: top;">:</td><td style="padding: 2px 6px 2px 2px;">{{field.non_project_keperluan}}</td></tr>
                        <tr><td style="padding: 2px 6px;">Lokasi</td><td style="padding: 2px 0;">:</td><td style="padding: 2px 6px 2px 2px;">{{field.non_project_lokasi}}</td></tr>
                        <tr><td style="padding: 2px 6px 6px 6px;">Nominal</td><td style="padding: 2px 0 6px 0;">:</td><td style="padding: 2px 6px 6px 2px; font-weight: bold;">{{field.non_project_nominal}}</td></tr>
                    </table>
                </td>
            </tr>
            <!-- Baris Tanda Tangan Kategori Biaya: PROJECT (Manager | General Manager) & NON PROJECT (General Manager | BOD) -->
            <tr>
                <td style="width: 50%; border: 1px solid #000; padding: 0;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
                        <tr>
                            <td style="width: 50%; border-right: 1px solid #000; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">{{fprd_project_manager_sig}}</td>
                            <td style="width: 50%; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">{{fprd_project_gm_sig}}</td>
                        </tr>
                        <tr>
                            <td style="width: 50%; border-top: 1px solid #000; border-right: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">Manager</td>
                            <td style="width: 50%; border-top: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">General Manager</td>
                        </tr>
                    </table>
                </td>
                <td style="width: 50%; border: 1px solid #000; padding: 0;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
                        <tr>
                            <td style="width: 50%; border-right: 1px solid #000; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">{{fprd_nonproject_gm_sig}}</td>
                            <td style="width: 50%; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">{{fprd_nonproject_bod_sig}}</td>
                        </tr>
                        <tr>
                            <td style="width: 50%; border-top: 1px solid #000; border-right: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">General Manager</td>
                            <td style="width: 50%; border-top: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">BOD</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- PENGAJUAN & REALISASI -->
        <table style="width: 100%; border-collapse: collapse; border: 1.5px solid #000; font-size: 9.5px; margin-top: 8px;">
            <tr>
                <td style="width: 50%; border: 1px solid #000; text-align: center; font-weight: bold; padding: 4px; background-color: #f8fafc;">
                    PENGAJUAN &nbsp; {{chk.tahap_dana.PENGAJUAN}}
                </td>
                <td style="width: 50%; border: 1px solid #000; text-align: center; font-weight: bold; padding: 4px; background-color: #f8fafc;">
                    REALISASI &nbsp; {{chk.tahap_dana.REALISASI}}
                </td>
            </tr>
            <tr>
                <!-- Kolom PENGAJUAN -->
                <td style="width: 50%; border: 1px solid #000; vertical-align: top; padding: 0;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 9.5px;">
                        <tr><td style="width: 24%; padding: 3px 6px;">Tanggal</td><td style="width: 4%; padding: 3px 0;">:</td><td style="padding: 3px 6px 3px 2px;">{{field.pengajuan_tanggal}}</td></tr>
                        <tr><td style="padding: 3px 6px;">Nominal</td><td style="padding: 3px 0;">:</td><td style="padding: 3px 6px 3px 2px; font-weight: bold;">{{field.pengajuan_nominal}}</td></tr>
                        <tr><td style="padding: 3px 6px 6px 6px; vertical-align: top;">Rincian</td><td style="padding: 3px 0 6px 0; vertical-align: top;">:</td><td style="padding: 3px 6px 6px 2px; min-height: 28px;">{{field.pengajuan_rincian}}</td></tr>
                    </table>
                </td>

                <!-- Kolom REALISASI -->
                <td style="width: 50%; border: 1px solid #000; vertical-align: top; padding: 0;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 9.5px;">
                        <tr><td style="width: 24%; padding: 3px 6px;">Tanggal</td><td style="width: 4%; padding: 3px 0;">:</td><td style="padding: 3px 6px 3px 2px;">{{field.realisasi_tanggal}}</td></tr>
                        <tr><td style="padding: 3px 6px;">Nominal</td><td style="padding: 3px 0;">:</td><td style="padding: 3px 6px 3px 2px; font-weight: bold;">{{field.realisasi_nominal}}</td></tr>
                        <tr><td style="padding: 3px 6px 6px 6px; vertical-align: top;">Rincian</td><td style="padding: 3px 0 6px 0; vertical-align: top;">:</td><td style="padding: 3px 6px 6px 2px; min-height: 28px;">{{field.realisasi_rincian}}</td></tr>
                    </table>
                </td>
            </tr>
            <!-- Baris Tanda Tangan PENGAJUAN & REALISASI: masing-masing HC Manager | Finance Manager -->
            <tr>
                <td style="width: 50%; border: 1px solid #000; padding: 0;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
                        <tr>
                            <td style="width: 50%; border-right: 1px solid #000; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">{{fprd_pengajuan_hc_sig}}</td>
                            <td style="width: 50%; height: 42px; text-align: center; vertical-align: middle; padding: 3px;">{{fprd_pengajuan_fin_sig}}</td>
                        </tr>
                        <tr>
                            <td style="width: 50%; border-top: 1px solid #000; border-right: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">HC Manager</td>
                            <td style="width: 50%; border-top: 1px solid #000; text-align: center; font-weight: bold; padding: 2px 4px;">Finance Manager</td>
                        </tr>
                    </table>
                </td>
                <td style="width: 50%; border: 1px solid #000; padding: 0;">
                    {{fprd_realisasi_signatures_box}}
                </td>
            </tr>
        </table>

        <!-- REKENING TUJUAN TRANSFER -->
        <table style="width: 100%; border-collapse: collapse; border: 1.5px solid #000; font-size: 9.5px; margin-top: 8px;">
            <tr>
                <td style="padding: 6px 8px;">
                    <div style="text-align: center; font-weight: bold; margin-bottom: 4px; letter-spacing: 0.4px;">REKENING TUJUAN TRANSFER</div>
                    <table style="width: 100%; border-collapse: collapse; font-size: 9.5px;">
                        <tr><td style="width: 24%; padding: 2px 0;">Dibayarkan Kepada</td><td style="width: 2%; padding: 2px 0;">:</td><td style="padding: 2px 0; font-weight: bold;">{{field.dibayarkan_kepada}}</td></tr>
                        <tr><td style="padding: 2px 0;">Bank</td><td style="padding: 2px 0;">:</td><td style="padding: 2px 0; font-weight: bold;">{{field.transfer_bank}}</td></tr>
                        <tr><td style="padding: 2px 0;">Atas Nama</td><td style="padding: 2px 0;">:</td><td style="padding: 2px 0; font-weight: bold;">{{field.transfer_atas_nama}}</td></tr>
                        <tr><td style="padding: 2px 0;">No. Rekening</td><td style="padding: 2px 0;">:</td><td style="padding: 2px 0; font-weight: bold;">{{field.transfer_no_rekening}}</td></tr>
                    </table>
                    <div style="margin-top: 6px; font-size: 8.5px; font-style: italic; font-weight: bold; line-height: 1.4;">
                        Note : Pencairan dana akan diproses 2 hari kerja setelah approval terakhir<br>
                        <span style="margin-left: 34px;">Apabila realisasi lebih besar dari pengajuan, maka harus mendapatkan persetujuan BOD</span>
                    </div>
                </td>
            </tr>
        </table>

        <div style="text-align: right; font-size: 9px; font-weight: bold; margin-top: 4px; color: #334155;">
            {{form_id}}
        </div>

        <div class="catatan-section" style="margin-top: 6px;">
            <div class="catatan-label">Catatan Persetujuan / Pemohon ({{submitter_name}})</div>
            <div class="catatan-content">{{approval_notes}}</div>
        </div>
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFbap(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORM BERITA ACARA PENYIMPANGAN</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <div style="padding: 12px 16px;">
        <div style="text-align: center; margin-bottom: 12px;">
            <div style="font-size: 13px; font-weight: bold; text-decoration: underline; letter-spacing: 0.5px;">BERITA ACARA PENYIMPANGAN</div>
            <div style="font-size: 10.5px; font-weight: bold; margin-top: 3px;">No : {{document_number}}</div>
        </div>

        <p style="margin: 0 0 10px 0; font-size: 10.5px; line-height: 1.5;">
            Pada hari ini <strong>{{bap_hari}}</strong> tanggal <strong>{{bap_tanggal_num}}</strong> bulan <strong>{{bap_bulan}}</strong> tahun <strong>{{bap_tahun}}</strong> . Saya yang bertanda tangan dibawah ini :
        </p>

        <table style="width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 12px;">
            <tr>
                <td style="width: 24%; padding: 3px 0;">Nama</td>
                <td style="width: 3%; padding: 3px 0;">:</td>
                <td style="padding: 3px 0; font-weight: bold;">{{submitter_name}}</td>
            </tr>
            <tr>
                <td style="padding: 3px 0;">Jabatan</td>
                <td style="padding: 3px 0;">:</td>
                <td style="padding: 3px 0; font-weight: bold;">{{submitter_position}}</td>
            </tr>
            <tr>
                <td style="padding: 3px 0;">Departemen</td>
                <td style="padding: 3px 0;">:</td>
                <td style="padding: 3px 0; font-weight: bold;">{{submitter_department}}</td>
            </tr>
        </table>

        <div style="font-weight: bold; font-size: 10.5px; margin-bottom: 6px;">Menerangkan bahwa :</div>

        <table style="width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 14px;">
            <tr>
                <td style="width: 30%; padding: 6px 4px 6px 0; vertical-align: top; font-weight: bold;">Akan melakukan penyimpangan berupa</td>
                <td style="width: 3%; padding: 6px 0; vertical-align: top;">:</td>
                <td style="padding: 6px 4px; border-bottom: 1px dotted #475569; vertical-align: top; line-height: 1.45;">{{field.penyimpangan_berupa}}</td>
            </tr>
            <tr>
                <td style="padding: 8px 4px 6px 0; vertical-align: top; font-weight: bold;">Karena</td>
                <td style="padding: 8px 0 6px 0; vertical-align: top;">:</td>
                <td style="padding: 8px 4px 6px 4px; border-bottom: 1px dotted #475569; vertical-align: top; line-height: 1.45;">{{field.penyimpangan_karena}}</td>
            </tr>
            <tr>
                <td style="padding: 8px 4px 6px 0; vertical-align: top; font-weight: bold;">Seharusnya sesuai SOP</td>
                <td style="padding: 8px 0 6px 0; vertical-align: top;">:</td>
                <td style="padding: 8px 4px 6px 4px; border-bottom: 1px dotted #475569; vertical-align: top; line-height: 1.45;">{{field.seharusnya_sop}}</td>
            </tr>
            <tr>
                <td style="padding: 8px 4px 6px 0; vertical-align: top; font-weight: bold;">Solusinya</td>
                <td style="padding: 8px 0 6px 0; vertical-align: top;">:</td>
                <td style="padding: 8px 4px 6px 4px; border-bottom: 1px dotted #475569; vertical-align: top; line-height: 1.45;">{{field.solusi}}</td>
            </tr>
        </table>

        <div style="text-align: right; font-size: 10.5px; margin: 10px 0 8px 0;">
            Surabaya, <strong>{{tanggal_surat}}</strong>
        </div>

        <table style="width: 100%; border-collapse: collapse; font-size: 10px; margin-bottom: 12px;">
            <tr>
                <td colspan="3" style="font-weight: bold; padding: 2px 0;">Cc :</td>
            </tr>
            <tr>
                <td style="width: 18%; padding: 2px 0;">Departemen</td>
                <td style="width: 2%; padding: 2px 0;">:</td>
                <td style="padding: 2px 0;">{{field.cc_departemen}}</td>
            </tr>
            <tr>
                <td style="padding: 2px 0;">PIC</td>
                <td style="padding: 2px 0;">:</td>
                <td style="padding: 2px 0;">{{field.cc_pic}}</td>
            </tr>
        </table>

        <!-- Signature Box sesuai FORM-HC-026-REV02 (Tabel Utama + Kotak Kecil Terpisah HR di bawah) -->
        <table style="width: 100%; border-collapse: collapse; border: 1.5px solid #000; font-size: 9.5px; text-align: center;">
            <tr style="background-color: #84cc16;">
                <td colspan="3" style="border-bottom: 1.5px solid #000; height: 8px; padding: 0;">&nbsp;</td>
            </tr>
            <tr>
                <td style="width: 22%; border-right: 1px solid #000; padding: 6px 4px; vertical-align: top;">
                    <div style="font-weight: bold; margin-bottom: 4px;">Yang membuat,<br>Karyawan</div>
                    <div style="height: 36px; vertical-align: middle; padding-top: 4px;">{{pemohon_signature}}</div>
                    <div style="font-weight: bold; margin-top: 4px;">( {{submitter_name}} )</div>
                </td>
                <td style="width: 32%; border-right: 1px solid #000; padding: 6px 4px; vertical-align: top;">
                    <div style="font-weight: bold; margin-bottom: 4px;">Mengetahui,<br>Atasan (Manager / GM)</div>
                    {{fbap_atasan_signatures}}
                </td>
                <td style="width: 46%; padding: 6px 4px; vertical-align: top;">
                    <div style="font-weight: bold; margin-bottom: 4px;">Menyetujui,<br>BOD</div>
                    {{fbap_bod_signatures}}
                </td>
            </tr>
        </table>

        <table class="fbap-hr-separate-box" style="width: 22%; border-collapse: collapse; border: 1.5px solid #000; font-size: 9.5px; text-align: center; margin-top: 8px;">
            <tr style="background-color: #84cc16;">
                <td style="border-bottom: 1.5px solid #000; height: 8px; padding: 0;">&nbsp;</td>
            </tr>
            <tr>
                <td style="padding: 6px 4px; vertical-align: top;">
                    <div style="font-weight: bold; margin-bottom: 4px;">Mengetahui,<br>HR</div>
                    {{fbap_hr_signature}}
                </td>
            </tr>
        </table>

        <div class="catatan-section" style="margin-top: 10px;">
            <div class="catatan-label">Catatan</div>
            <div class="catatan-content">{{approval_notes}}</div>
        </div>
    </div>
</div>
        ';
    }

    public function getDefaultCustomHtmlForFpr(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified HC Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>FORMULIR PENGUNDURAN DIRI KARYAWAN</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <div style="padding: 12px 16px;">
        <div style="font-size: 10.5px; margin-bottom: 10px;">
            Surabaya, <strong>{{tanggal_surat}}</strong>
        </div>

        <div style="font-size: 10.5px; line-height: 1.5; margin-bottom: 12px;">
            Kepada Yth.<br>
            <strong>Pimpinan Divisi &amp; Human Capital Department</strong><br>
            PT. Sarana Logistik Indonesia<br>
            Di Tempat
        </div>

        <p style="font-size: 10.5px; margin: 0 0 8px 0;">Dengan hormat,</p>
        <p style="font-size: 10.5px; margin: 0 0 8px 0;">Saya yang bertanda tangan di bawah ini:</p>

        <table class="table-bordered" style="margin-bottom: 12px;">
            <tr>
                <td class="col-label" style="width: 28%;">Nama Karyawan</td>
                <td class="col-value" style="font-weight: bold;">{{submitter_name}}</td>
            </tr>
            <tr>
                <td class="col-label">NIK / ID Karyawan</td>
                <td class="col-value" style="font-weight: bold;">{{submitter_nip}}</td>
            </tr>
            <tr>
                <td class="col-label">Jabatan</td>
                <td class="col-value">{{submitter_position}}</td>
            </tr>
            <tr>
                <td class="col-label">Departemen / Divisi</td>
                <td class="col-value">{{submitter_department}} / {{submitter_division}}</td>
            </tr>
            <tr>
                <td class="col-label">Masa Kerja</td>
                <td class="col-value">{{field.masa_kerja}}</td>
            </tr>
        </table>

        <p style="font-size: 10.5px; line-height: 1.6; text-align: justify; margin: 0 0 10px 0;">
            Melalui surat ini, saya bermaksud mengajukan permohonan pengunduran diri dari jabatan <strong>{{submitter_position}}</strong> di PT. Sarana Logistik Indonesia, terhitung efektif pada tanggal <strong>{{field.tanggal_efektif_resign}}</strong>.
        </p>

        <table class="table-bordered" style="margin-bottom: 12px;">
            <tr>
                <td class="col-label" style="width: 28%; vertical-align: top;">Alasan Pengunduran Diri</td>
                <td class="col-value" style="vertical-align: top; min-height: 45px;">{{field.alasan_pengunduran_diri}}</td>
            </tr>
            <tr>
                <td class="col-label" style="vertical-align: top;">Rencana Serah Terima Tugas &amp; Aset</td>
                <td class="col-value" style="vertical-align: top; min-height: 40px;">{{field.catatan_serah_terima}}</td>
            </tr>
        </table>

        <p style="font-size: 10.5px; line-height: 1.6; text-align: justify; margin: 0 0 14px 0;">
            Selama masa tenggang menuju tanggal efektif pengunduran diri, saya berkomitmen untuk menyelesaikan seluruh tanggung jawab pekerjaan serta melakukan serah terima tugas dan aset perusahaan dengan sebaik-baiknya. Atas kesempatan, bimbingan, dan kerja sama yang telah diberikan selama saya bekerja di perusahaan ini, saya mengucapkan terima kasih.
        </p>

        <!-- Tanda Tangan: Hormat saya -> Atasan -> HR -->
        <div class="sig-container">
            <table class="sig-table">
                <tr>
                    <td style="width: 33.3%;">Hormat saya,</td>
                    <td style="width: 33.3%;">Mengetahui, Atasan</td>
                    <td style="width: 33.3%;">Menyetujui, HR &amp; Regulatory</td>
                </tr>
                <tr class="sig-area">
                    <td>{{pemohon_signature}}</td>
                    <td>{{atasan_signature}}</td>
                    <td>{{hcm_signature}}</td>
                </tr>
                <tr class="sig-names">
                    <td>
                        <div class="sig-person">( {{submitter_name}} )</div>
                        <div class="sig-position">{{submitter_position}}</div>
                    </td>
                    <td>
                        <div class="sig-person">( {{atasan_name}} )</div>
                        <div class="sig-position">{{atasan_position}}</div>
                    </td>
                    <td>
                        <div class="sig-person">( {{hcm_name}} )</div>
                        <div class="sig-position">{{hcm_position}}</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="catatan-section">
            <div class="catatan-label">Catatan</div>
            <div class="catatan-content">{{approval_notes}}</div>
        </div>
    </div>
</div>
        ';
    }

    public function getDefaultCustomCssForFpc(): string
    {
        return $this->getUnifiedHcCss();
    }

    public function getUnifiedHcCss(): string
    {
        return '
body {
    font-family: Arial, Helvetica, sans-serif;
    color: #000;
    font-size: 11px;
    line-height: 1.35;
    margin: 0;
    padding: 0;
}
.form-wrapper {
    position: relative;
    border: 2px solid #000;
    margin: 0 auto;
    width: 100%;
    box-sizing: border-box;
}
.table-header {
    width: 100%;
    border-collapse: collapse;
    border-bottom: 2px solid #000;
}
.table-header td {
    padding: 6px 10px;
    vertical-align: middle;
}
.col-logo {
    width: 22%;
    text-align: left;
}
.col-title {
    width: 56%;
    text-align: center;
}
.col-title h2 {
    margin: 0;
    font-size: 13px;
    font-weight: bold;
    letter-spacing: 0.4px;
    color: #000;
}
.doc-meta-line {
    font-size: 9px;
    color: #334155;
    margin-top: 3px;
}
.col-header-stamp {
    width: 22%;
    text-align: right;
    vertical-align: middle;
}
.intro-banner {
    padding: 6px 8px;
    font-size: 10.5px;
    border-bottom: 1.5px solid #000;
    color: #000;
}
.section-heading {
    font-size: 10.5px;
    font-weight: bold;
    padding: 4px 8px;
    border-top: 1.5px solid #000;
    border-bottom: 1.5px solid #000;
    background-color: #f8fafc;
    color: #000;
}
.form-wrapper .section-heading:first-of-type {
    border-top: none;
}
.table-bordered {
    width: 100%;
    border-collapse: collapse;
}
.table-bordered td {
    border: 1.5px solid #000;
    padding: 5px 8px;
    font-size: 10px;
    vertical-align: middle;
}
.col-label {
    font-weight: normal;
    color: #000;
}
.col-value {
    color: #000;
}
.col-alasan {
    padding: 6px 8px;
    vertical-align: top;
}
.label-alasan {
    font-weight: bold;
    font-size: 10px;
    margin-bottom: 3px;
    color: #000;
}
.text-alasan {
    min-height: 36px;
    color: #1e293b;
    line-height: 1.4;
}
.chk-box {
    display: inline-block;
    width: 11px;
    height: 11px;
    border: 1.2px solid #000;
    text-align: center;
    line-height: 10px;
    font-size: 9px;
    font-weight: bold;
    vertical-align: middle;
    margin-right: 2px;
    background: #fff;
}
.chk-on {
    background-color: #000;
    color: #fff;
}
.sig-container {
    border-top: 2px solid #000;
    padding: 8px 10px;
}
.sig-date {
    font-size: 10.5px;
    margin-bottom: 6px;
    color: #000;
}
.sig-table {
    width: 100%;
    border-collapse: collapse;
    text-align: center;
}
.sig-table td {
    font-size: 10px;
    padding: 1px;
}
.sig-area td {
    height: 48px;
    vertical-align: middle;
}
.sig-names td {
    font-weight: normal;
    vertical-align: top;
    padding-top: 2px;
}
.sig-person {
    font-weight: bold;
    color: #000;
}
.sig-position {
    font-size: 8.5px;
    color: #334155;
    margin-top: 2px;
    line-height: 1.25;
}
.catatan-section {
    border-top: 2px solid #000;
    padding: 5px 8px;
    min-height: 34px;
}
.catatan-label {
    font-weight: bold;
    font-size: 10px;
    margin-bottom: 2px;
}
.catatan-content {
    font-size: 9.5px;
    color: #334155;
    min-height: 18px;
}
.perhatikan-section {
    border-top: 1.5px solid #000;
    padding: 6px 8px;
    font-size: 9px;
    line-height: 1.35;
    color: #000;
}
.perhatikan-title {
    font-weight: bold;
    margin-bottom: 3px;
}
.perhatikan-items {
    margin: 0;
    padding-left: 18px;
}
.perhatikan-items li {
    margin-bottom: 2px;
}
        ';
    }

    protected function getDefaultHtmlTemplate(): string
    {
        return '
<div class="form-wrapper">
    <!-- Header Logo & Title (Unified Header) -->
    <table class="table-header">
        <tr>
            <td class="col-logo">
                {{company_logo}}
            </td>
            <td class="col-title">
                <h2>{{form_name}}</h2>
                <div class="doc-meta-line">
                    No. Formulir: <strong>{{form_id}}</strong> &nbsp;|&nbsp; No. Dokumen: <strong>{{document_number}}</strong>
                </div>
            </td>
            <td class="col-header-stamp">
                {{hc_verification_watermark}}
            </td>
        </tr>
    </table>

    <div style="padding: 8px 10px;">
        <table style="width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 10px; background-color: #f8fafc; border: 1px solid #cbd5e1;">
            <tr>
                <td style="padding: 5px 8px; width: 18%; font-weight: bold; color: #475569; border: 1px solid #cbd5e1;">Nama Pengaju</td>
                <td style="padding: 5px 8px; width: 32%; border: 1px solid #cbd5e1;">: {{submitter_name}} ({{submitter_nip}})</td>
                <td style="padding: 5px 8px; width: 18%; font-weight: bold; color: #475569; border: 1px solid #cbd5e1;">Tanggal Pengajuan</td>
                <td style="padding: 5px 8px; width: 32%; border: 1px solid #cbd5e1;">: {{submission_date}}</td>
            </tr>
            <tr>
                <td style="padding: 5px 8px; font-weight: bold; color: #475569; border: 1px solid #cbd5e1;">Divisi / Dept</td>
                <td style="padding: 5px 8px; border: 1px solid #cbd5e1;">: {{submitter_division}} / {{submitter_department}}</td>
                <td style="padding: 5px 8px; font-weight: bold; color: #475569; border: 1px solid #cbd5e1;">Tanggal Selesai</td>
                <td style="padding: 5px 8px; border: 1px solid #cbd5e1;">: {{completion_date}}</td>
            </tr>
            <tr>
                <td style="padding: 5px 8px; font-weight: bold; color: #475569; border: 1px solid #cbd5e1;">Jabatan Pengaju</td>
                <td style="padding: 5px 8px; border: 1px solid #cbd5e1;">: {{submitter_position}}</td>
                <td style="padding: 5px 8px; font-weight: bold; color: #475569; border: 1px solid #cbd5e1;">Status Dokumen</td>
                <td style="padding: 5px 8px; color: #166534; font-weight: bold; border: 1px solid #cbd5e1;">: {{document_status_label}}</td>
            </tr>
        </table>

        <div style="font-size: 11px; font-weight: bold; color: #000; margin-top: 12px; border-bottom: 1.5px solid #000; padding-bottom: 3px;">
            I. RINCIAN PENGISIAN FORMULIR
        </div>
        {{fields_table}}

        <div style="font-size: 11px; font-weight: bold; color: #000; margin-top: 16px; border-bottom: 1.5px solid #000; padding-bottom: 3px;">
            II. RIWAYAT & JEJAK PERSETUJUAN (APPROVAL AUDIT TRAIL)
        </div>
        {{approvals_table}}

        <div style="margin-top: 12px;">
            {{approval_signatures}}
        </div>

        <div class="company-footer" style="margin-top: 24px; border-top: 1px solid #cbd5e1; padding-top: 6px; font-size: 9px; color: #64748b; text-align: center;">
            {{footer_text}} &bull; Dicetak otomatis pada: {{timestamp_generated}}
        </div>
    </div>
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
        .form-wrapper {
            position: relative;
            border: 2px solid #000;
            margin: 0 auto;
            width: 100%;
            box-sizing: border-box;
        }
        .table-header {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #000;
        }
        .table-header td {
            padding: 6px 10px;
            vertical-align: middle;
        }
        .col-logo {
            width: 22%;
            text-align: left;
        }
        .col-title {
            width: 56%;
            text-align: center;
        }
        .col-title h2 {
            margin: 0;
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #000;
            text-transform: uppercase;
        }
        .doc-meta-line {
            font-size: 9px;
            color: #334155;
            margin-top: 3px;
        }
        .col-header-stamp {
            width: 22%;
            text-align: right;
            vertical-align: middle;
        }
        .chk-box {
            display: inline-block;
            width: 10px;
            height: 10px;
            border: 1.2px solid #000;
            text-align: center;
            line-height: 9px;
            font-size: 8px;
            font-weight: bold;
            vertical-align: middle;
            margin-right: 2px;
            background: #fff;
        }
        .chk-on {
            background-color: #000;
            color: #fff;
        }
        .table-inner {
            width: 100%;
            border-collapse: collapse;
        }
        .page-break {
            page-break-after: always;
        }
        ';
    }
}
