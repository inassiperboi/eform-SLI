<?php

namespace App\Services;

use App\Models\HppDocument;
use App\Models\HppRevision;
use App\Models\HppSigner;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class HppPdfService
{
    /**
     * Render official HPP 1 HTML view (used for both PDF rendering and read-only in-app viewer).
     */
    public function renderHtml(HppRevision $revision, bool $isPreview = false): string
    {
        $revision->loadMissing([
            'document.project',
            'logisticsItems',
            'materialItems',
            'shippingConditions',
            'shippingAlternatives',
            'additionalCosts',
            'calculationDetails',
            'documentNotes',
            'signers.user',
            'creator',
        ]);

        $logoPath = public_path('images/logo-sli.png');
        $logoBase64 = file_exists($logoPath)
            ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
            : null;

        $signersByGroup = [
            HppSigner::GROUP_MEMBUAT => $revision->signers->where('signer_group', HppSigner::GROUP_MEMBUAT)->values(),
            HppSigner::GROUP_MENGETAHUI => $revision->signers->where('signer_group', HppSigner::GROUP_MENGETAHUI)->values(),
            HppSigner::GROUP_MENYETUJUI => $revision->signers->where('signer_group', HppSigner::GROUP_MENYETUJUI)->values(),
        ];

        $isDraftOrPreview = $isPreview || $revision->status !== HppDocument::STATUS_APPROVED;

        return view('hpp.pdf', [
            'revision' => $revision,
            'document' => $revision->document,
            'logoBase64' => $logoBase64,
            'signersByGroup' => $signersByGroup,
            'isDraftOrPreview' => $isDraftOrPreview,
            'selectedAlternatives' => $revision->shippingAlternatives->where('is_selected_for_final', true)->values(),
            'logisticsTotal' => (float) $revision->logisticsItems->sum('hpp1_amount'),
        ])->render();
    }

    /**
     * Generate raw PDF binary bytes for the given HPP revision.
     */
    public function renderPdfBytes(HppRevision $revision, bool $isPreview = false): string
    {
        $revision->loadMissing(['document']);

        // If already approved and archived on disk, return immutable archived PDF bytes unless preview explicitly requested.
        if (
            !$isPreview
            && $revision->status === HppDocument::STATUS_APPROVED
            && $revision->archived_pdf_path
            && Storage::disk('local')->exists($revision->archived_pdf_path)
        ) {
            return (string) Storage::disk('local')->get($revision->archived_pdf_path);
        }

        $html = $this->renderHtml($revision, $isPreview);

        $pdf = Pdf::loadHTML($html)->setPaper('a4', 'landscape');
        $pdf->getDomPDF()->set_option('isRemoteEnabled', false);
        $pdf->getDomPDF()->set_option('isHtml5ParserEnabled', true);

        return $pdf->output();
    }

    /**
     * Render PDF directly from live editor form data before or after saving.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $calculated
     */
    public function renderLivePayloadPdfBytes(array $payload, array $calculated, string $documentNumber = 'DRAFT/SLI', int $revisionNumber = 0): string
    {
        $revision = new HppRevision([
            'revision_number' => $revisionNumber,
            'document_number' => $documentNumber,
            'status' => HppDocument::STATUS_DRAFT,
            'document_date' => !empty($payload['document_date']) ? $payload['document_date'] : now()->toDateString(),
            'customer_name' => (string) ($payload['customer_name'] ?? '-'),
            'project_name' => (string) ($payload['project_name'] ?? '-'),
            'project_location' => (string) ($payload['project_location'] ?? ''),
            'loading_origin' => (string) ($payload['loading_origin'] ?? ''),
            'item_name' => (string) ($payload['item_name'] ?? '-'),
            'quantity' => isset($payload['quantity']) && $payload['quantity'] !== '' ? (float) $payload['quantity'] : null,
            'unit' => (string) ($payload['unit'] ?? 'sak'),
            'header_note' => (string) ($payload['header_note'] ?? ''),
            'logistics_section_label' => (string) ($payload['logistics_section_label'] ?? 'OPSI 1'),
            'material_section_title' => (string) ($payload['material_section_title'] ?? 'B. DATA BARANG / MATERIAL'),
            'additional_cost_percent' => (float) ($calculated['additional_cost_percent'] ?? 0),
            'additional_cost_label' => (string) ($payload['additional_cost_label'] ?? 'Biaya Tambahan'),
            'tax_note' => (string) ($payload['tax_note'] ?? 'EXCLUDE PPN 11%'),
            'roundup_digits' => (int) ($calculated['roundup_digits'] ?? ($payload['roundup_digits'] ?? 0)),
            'valid_from' => !empty($payload['valid_from']) ? $payload['valid_from'] : null,
            'valid_until' => !empty($payload['valid_until']) ? $payload['valid_until'] : null,
            'validity_note' => (string) ($payload['validity_note'] ?? 'Harga dapat berubah sewaktu-waktu'),
            'revision_summary' => (string) ($payload['revision_summary'] ?? 'Dokumen awal'),
        ]);

        $revision->setRelation('logisticsItems', collect($calculated['logistics_items'])->map(fn (array $row): \App\Models\HppLogisticsItem => new \App\Models\HppLogisticsItem($row)));
        $revision->setRelation('materialItems', collect($calculated['material_items'])->map(fn (array $row): \App\Models\HppMaterialItem => new \App\Models\HppMaterialItem($row)));
        $revision->setRelation('shippingConditions', collect($calculated['shipping_conditions'])->map(fn (array $row): \App\Models\HppRevisionShippingCondition => new \App\Models\HppRevisionShippingCondition($row)));
        $revision->setRelation('shippingAlternatives', collect($calculated['alternatives'])->map(fn (array $row): \App\Models\HppShippingAlternative => new \App\Models\HppShippingAlternative($row)));
        $revision->setRelation('documentNotes', collect((array) ($payload['document_notes'] ?? []))
            ->map(fn ($n): string => \App\Models\HppDocumentNote::sanitizeRichHtml((string) $n))
            ->filter(fn (string $n): bool => \App\Models\HppDocumentNote::hasPlainContent($n))
            ->values()
            ->map(fn (string $n): \App\Models\HppDocumentNote => new \App\Models\HppDocumentNote(['content' => $n])));

        $signers = collect((array) ($payload['signers'] ?? []))
            ->filter(fn ($s): bool => trim((string) ($s['name'] ?? '')) !== '')
            ->map(fn ($s): HppSigner => new HppSigner([
                'signer_group' => strtolower((string) ($s['signer_group'] ?? HppSigner::GROUP_MEMBUAT)),
                'order_index' => (int) ($s['order_index'] ?? 1),
                'name' => trim((string) ($s['name'] ?? '')),
                'position' => trim((string) ($s['position'] ?? '-')),
                'status' => HppSigner::STATUS_PENDING,
            ]));

        $revision->setRelation('signers', $signers);

        $logoPath = public_path('images/logo-sli.png');
        $logoBase64 = file_exists($logoPath)
            ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
            : null;

        $html = view('hpp.pdf', [
            'revision' => $revision,
            'document' => null,
            'logoBase64' => $logoBase64,
            'signersByGroup' => [
                HppSigner::GROUP_MEMBUAT => $signers->where('signer_group', HppSigner::GROUP_MEMBUAT)->values(),
                HppSigner::GROUP_MENGETAHUI => $signers->where('signer_group', HppSigner::GROUP_MENGETAHUI)->values(),
                HppSigner::GROUP_MENYETUJUI => $signers->where('signer_group', HppSigner::GROUP_MENYETUJUI)->values(),
            ],
            'isDraftOrPreview' => true,
            'selectedAlternatives' => $revision->shippingAlternatives->where('is_selected_for_final', true)->values(),
            'logisticsTotal' => (float) ($calculated['logistics_total'] ?? 0),
        ])->render();

        $pdf = Pdf::loadHTML($html)->setPaper('a4', 'landscape');
        $pdf->getDomPDF()->set_option('isRemoteEnabled', false);
        $pdf->getDomPDF()->set_option('isHtml5ParserEnabled', true);

        return $pdf->output();
    }

    /**
     * Persist an immutable PDF archive for a fully approved HPP revision.
     */
    public function archiveApprovedPdf(HppRevision $revision): string
    {
        $bytes = $this->renderPdfBytes($revision, false);
        $safeNumber = preg_replace('/[^A-Za-z0-9\-_]/', '_', $revision->document_number) ?: 'hpp1';
        $relativePath = "hpp-archives/{$revision->hpp_document_id}/{$safeNumber}-rev{$revision->revision_number}.pdf";

        Storage::disk('local')->put($relativePath, $bytes);

        $revision->archived_pdf_path = $relativePath;
        $revision->archived_pdf_hash = hash('sha256', $bytes);
        $revision->save();

        return $relativePath;
    }
}
