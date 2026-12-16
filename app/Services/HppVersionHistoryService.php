<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\HppDocument;
use App\Models\HppDocumentVersion;
use App\Models\HppDocumentVersionDetail;
use App\Models\HppRevision;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class HppVersionHistoryService
{
    /**
     * Build a canonical JSON-serializable snapshot of a revision's current state.
     *
     * @return array<string, mixed>
     */
    public function buildSnapshotFromRevision(HppRevision $revision): array
    {
        $revision->loadMissing([
            'document',
            'logisticsItems',
            'materialItems',
            'shippingConditions',
            'shippingAlternatives',
            'documentNotes',
            'signers',
        ]);

        return [
            'hpp_project_id' => $revision->document?->hpp_project_id,
            'represented_employee_id' => $revision->represented_employee_id ?? $revision->document?->represented_employee_id,
            'document_date' => $revision->document_date?->format('Y-m-d') ?? '',
            'hpp_customer_id' => $revision->hpp_customer_id,
            'customer_name' => (string) ($revision->customer_name ?? ''),
            'project_name' => (string) ($revision->project_name ?? ''),
            'project_location' => (string) ($revision->project_location ?? ''),
            'loading_origin' => (string) ($revision->loading_origin ?? ''),
            'hpp_item_id' => $revision->hpp_item_id,
            'item_name' => (string) ($revision->item_name ?? ''),
            'quantity' => $revision->quantity !== null ? (float) $revision->quantity : null,
            'hpp_unit_id' => $revision->hpp_unit_id,
            'unit' => (string) ($revision->unit ?? 'sak'),
            'header_note' => (string) ($revision->header_note ?? ''),
            'logistics_section_label' => (string) ($revision->logistics_section_label ?? 'OPSI 1'),
            'material_section_title' => (string) ($revision->material_section_title ?? 'B. DATA BARANG / MATERIAL'),
            'additional_cost_percent' => (float) ($revision->additional_cost_percent ?? 0),
            'additional_cost_label' => (string) ($revision->additional_cost_label ?? 'Biaya Tambahan'),
            'tax_note' => (string) ($revision->tax_note ?? 'EXCLUDE PPN 11%'),
            'roundup_digits' => (int) ($revision->roundup_digits ?? 0),
            'valid_from' => $revision->valid_from?->format('Y-m-d') ?? '',
            'valid_until' => $revision->valid_until?->format('Y-m-d') ?? '',
            'validity_note' => (string) ($revision->validity_note ?? ''),
            'approval_mode' => (string) ($revision->approval_mode ?? 'sequential'),
            'revision_summary' => (string) ($revision->revision_summary ?? ''),
            'logistics_items' => $revision->logisticsItems->map(static fn ($i): array => [
                'hpp_item_id' => $i->hpp_item_id,
                'option_number' => (int) $i->option_number,
                'item_name' => (string) $i->item_name,
                'supplier_name' => (string) ($i->supplier_name ?? ''),
                'offer_month' => (string) ($i->offer_month ?? ''),
                'offer_date' => $i->offer_date?->format('Y-m-d') ?? '',
                'price' => (float) $i->price,
                'price_unit' => (string) $i->price_unit,
                'qty_factor' => (float) $i->qty_factor,
                'conversion_quantity' => (float) ($i->conversion_quantity ?: 1),
                'hpp1_amount' => (float) $i->hpp1_amount,
                'hpp1_unit' => (string) ($i->hpp1_unit ?? 'sak'),
                'price_condition' => (string) ($i->price_condition ?? ''),
                'tax_inclusion' => (string) ($i->tax_inclusion ?? ''),
                'additional_note' => (string) ($i->additional_note ?? ''),
            ])->values()->all(),
            'material_items' => $revision->materialItems->map(static fn ($m): array => [
                'hpp_item_id' => $m->hpp_item_id,
                'option_number' => (int) $m->option_number,
                'item_name' => (string) $m->item_name,
                'supplier_name' => (string) ($m->supplier_name ?? ''),
                'price' => (float) $m->price,
                'unit' => (string) $m->unit,
                'hpp1_unit' => (string) ($m->hpp1_unit ?: $m->unit),
                'conversion_factor' => (float) ($m->conversion_factor ?: 1),
                'conversion_quantity' => (float) ($m->conversion_quantity ?: 1),
                'hpp1_price' => (float) ($m->hpp1_price ?: $m->price),
                'price_condition' => (string) ($m->price_condition ?? ''),
                'so_destination' => (string) ($m->so_destination ?? ''),
                'note' => (string) ($m->note ?? ''),
            ])->values()->all(),
            'shipping_conditions' => $revision->shippingConditions->map(static fn ($c): array => [
                'code_key' => (string) $c->code_key,
                'name' => (string) $c->name,
                'selected_logistics_options' => $c->selected_logistics_options ?? [],
                'extra_fee' => (float) $c->extra_fee,
                'unit_divisor' => (float) ($c->unit_divisor ?: 1),
                'unit_label' => (string) $c->unit_label,
                'logistics_hpp1_per_unit' => (float) $c->logistics_hpp1_per_unit,
            ])->values()->all(),
            'alternatives' => $revision->shippingAlternatives->map(static fn ($a): array => [
                'material_option_number' => $a->material_option_number,
                'condition_code_key' => $a->condition_code_key,
                'material_name' => (string) $a->material_name,
                'material_price_condition' => (string) ($a->material_price_condition ?? ''),
                'shipping_condition_name' => (string) $a->shipping_condition_name,
                'so_destination' => (string) ($a->so_destination ?? ''),
                'additional_cost_percent' => $a->additional_cost_percent !== null ? (float) $a->additional_cost_percent : null,
                'material_unit_price' => (float) $a->material_unit_price,
                'logistics_unit_price' => (float) $a->logistics_unit_price,
                'total_hpp1' => (float) $a->total_hpp1,
                'unit' => (string) $a->unit,
                'marketing_note' => (string) ($a->marketing_note ?? ''),
                'is_selected_for_final' => (bool) $a->is_selected_for_final,
                'is_manual_composition' => (bool) $a->is_manual_composition,
            ])->values()->all(),
            'document_notes' => $revision->documentNotes->pluck('content')->values()->all(),
            'signers' => $revision->signers->map(static fn ($s): array => [
                'signer_group' => (string) $s->signer_group,
                'order_index' => (int) $s->order_index,
                'user_id' => $s->user_id,
                'name' => (string) $s->name,
                'position' => (string) $s->position,
                'email' => (string) ($s->email ?? ''),
            ])->values()->all(),
        ];
    }

    /**
     * Record a new immutable document version only when the canonical snapshot actually changed.
     */
    public function recordVersionIfChanged(
        HppDocument $document,
        HppRevision $revision,
        User $actor,
        string $actionType = 'updated',
        ?string $customSummary = null,
        ?int $restoredFromVersionId = null
    ): ?HppDocumentVersion {
        $snapshot = $this->buildSnapshotFromRevision($revision);
        $hash = hash('sha256', (string) json_encode($snapshot));

        $latest = HppDocumentVersion::where('hpp_document_id', $document->id)
            ->orderByDesc('version_number')
            ->first();

        if ($latest && $latest->snapshot_hash === $hash && $restoredFromVersionId === null) {
            return null;
        }

        $prevSnapshot = is_array($latest?->snapshot_payload) ? $latest->snapshot_payload : null;
        $diffs = $prevSnapshot !== null ? $this->computeSnapshotDiffs($prevSnapshot, $snapshot) : [];

        return DB::transaction(function () use ($document, $revision, $actor, $actionType, $customSummary, $restoredFromVersionId, $snapshot, $hash, $latest, $diffs): HppDocumentVersion {
            $nextNum = $latest ? ((int) $latest->version_number + 1) : 1;

            $summary = $customSummary;
            if ($summary === null || trim($summary) === '') {
                $summary = empty($diffs)
                    ? ($nextNum === 1 ? 'Versi awal dokumen dibuat.' : 'Pembaruan dokumen tersimpan.')
                    : count($diffs) . ' perubahan tercatat (' . collect($diffs)->pluck('section_name')->unique()->implode(', ') . ').';
            }

            $version = HppDocumentVersion::create([
                'hpp_document_id' => $document->id,
                'hpp_revision_id' => $revision->id,
                'version_number' => $nextNum,
                'user_id' => $actor->id,
                'user_name' => $actor->name,
                'action_type' => $actionType,
                'change_summary' => $summary,
                'snapshot_payload' => $snapshot,
                'snapshot_hash' => $hash,
                'restored_from_version_id' => $restoredFromVersionId,
            ]);

            foreach ($diffs as $diff) {
                HppDocumentVersionDetail::create([
                    'hpp_document_version_id' => $version->id,
                    'section_name' => $diff['section_name'],
                    'field_label' => $diff['field_label'],
                    'change_type' => $diff['change_type'],
                    'old_value' => $diff['old_value'],
                    'new_value' => $diff['new_value'],
                ]);
            }

            $document->current_version_number = $nextNum;
            $document->save();

            return $version;
        });
    }

    /**
     * Compute structured field and collection diffs between two snapshots.
     *
     * @param array<string, mixed> $oldSnapshot
     * @param array<string, mixed> $newSnapshot
     * @return array<int, array{section_name: string, field_label: string, change_type: string, old_value: ?string, new_value: ?string}>
     */
    public function computeSnapshotDiffs(array $oldSnapshot, array $newSnapshot): array
    {
        $diffs = [];

        $headerLabels = [
            'document_date' => 'Tanggal Dokumen',
            'customer_name' => 'Nama Customer',
            'project_name' => 'Nama Proyek',
            'project_location' => 'Lokasi Proyek',
            'loading_origin' => 'Asal Pemuatan',
            'item_name' => 'Nama Barang',
            'quantity' => 'Quantity',
            'unit' => 'Satuan Barang',
            'header_note' => 'Catatan Header',
            'additional_cost_percent' => 'Persentase Biaya Tambahan (%)',
            'additional_cost_label' => 'Label Biaya Tambahan',
            'tax_note' => 'Ketentuan Pajak',
            'approval_mode' => 'Alur Tanda Tangan',
        ];

        foreach ($headerLabels as $key => $label) {
            $oldStr = $this->formatScalar($oldSnapshot[$key] ?? null);
            $newStr = $this->formatScalar($newSnapshot[$key] ?? null);
            if ($oldStr !== $newStr) {
                $diffs[] = [
                    'section_name' => 'Informasi Dokumen',
                    'field_label' => $label,
                    'change_type' => $oldStr === '' ? 'added' : ($newStr === '' ? 'removed' : 'modified'),
                    'old_value' => $oldStr !== '' ? $oldStr : null,
                    'new_value' => $newStr !== '' ? $newStr : null,
                ];
            }
        }

        $diffs = array_merge(
            $diffs,
            $this->diffCollectionByKey(
                'A. Logistik',
                $oldSnapshot['logistics_items'] ?? [],
                $newSnapshot['logistics_items'] ?? [],
                static fn (array $r): string => 'Op.' . ($r['option_number'] ?? '?') . ' ' . ($r['item_name'] ?? 'Item'),
                static fn (array $r): string => 'Vendor Rp' . number_format((float) ($r['price'] ?? 0), 0, ',', '.')
                    . '/' . ($r['price_unit'] ?? '-')
                    . ' => HPP1 Rp' . number_format((float) ($r['hpp1_amount'] ?? 0), 0, ',', '.')
                    . '/' . ($r['hpp1_unit'] ?? 'sak')
                    . (!empty($r['offer_month']) ? ' [' . $r['offer_month'] . ']' : '')
            ),
            $this->diffCollectionByKey(
                'B. Material',
                $oldSnapshot['material_items'] ?? [],
                $newSnapshot['material_items'] ?? [],
                static fn (array $r): string => 'Op.' . ($r['option_number'] ?? '?') . ' ' . ($r['item_name'] ?? 'Material'),
                static fn (array $r): string => 'Rp' . number_format((float) ($r['price'] ?? 0), 0, ',', '.')
                    . '/' . ($r['unit'] ?? 'sak')
                    . ' => HPP1 Rp' . number_format((float) ($r['hpp1_price'] ?? $r['price'] ?? 0), 0, ',', '.')
                    . '/' . ($r['hpp1_unit'] ?? $r['unit'] ?? 'sak')
            ),
            $this->diffCollectionByKey(
                'Kondisi Pengiriman',
                $oldSnapshot['shipping_conditions'] ?? [],
                $newSnapshot['shipping_conditions'] ?? [],
                static fn (array $r): string => (string) ($r['name'] ?? $r['code_key'] ?? 'Kondisi'),
                static fn (array $r): string => 'Opsi [' . implode(',', (array) ($r['selected_logistics_options'] ?? []))
                    . '] | Per Unit Rp' . number_format((float) ($r['logistics_hpp1_per_unit'] ?? 0), 2, ',', '.')
            ),
            $this->diffCollectionByKey(
                'Alternatif HPP 1',
                $oldSnapshot['alternatives'] ?? [],
                $newSnapshot['alternatives'] ?? [],
                static fn (array $r): string => ($r['material_name'] ?? 'Mat') . ' | ' . ($r['shipping_condition_name'] ?? 'Kondisi'),
                static fn (array $r): string => 'Total HPP1 Rp' . number_format((float) ($r['total_hpp1'] ?? 0), 0, ',', '.')
                    . '/' . ($r['unit'] ?? 'sak')
            ),
            $this->diffCollectionByKey(
                'Penandatangan',
                $oldSnapshot['signers'] ?? [],
                $newSnapshot['signers'] ?? [],
                static fn (array $r): string => strtoupper((string) ($r['signer_group'] ?? '')) . ' #' . ($r['order_index'] ?? '1'),
                static fn (array $r): string => ($r['name'] ?? '-') . ' (' . ($r['position'] ?? '-') . ')'
            )
        );

        return $diffs;
    }

    /**
     * Restore an older saved version cleanly by creating a new version without deleting newer versions.
     */
    public function restoreVersion(
        HppDocument $document,
        HppDocumentVersion $targetVersion,
        User $actor,
        HppWorkflowService $workflowService
    ): HppRevision {
        if ((int) $targetVersion->hpp_document_id !== (int) $document->id) {
            throw new DomainException('Versi dokumen tidak cocok dengan dokumen HPP 1 yang dipilih.');
        }

        if ($document->isFinalCompleted() || $document->isCancelled()) {
            throw new DomainException('Dokumen yang sudah selesai atau dibatalkan tidak dapat dipulihkan secara langsung. Buat Amendment untuk perubahan dokumen final.');
        }

        $revision = $document->currentRevision()->firstOrFail();
        if ($revision->isLocked()) {
            throw new DomainException('Dokumen sedang dikunci karena sudah diajukan atau disetujui. Buat Amendment terlebih dahulu sebelum memulihkan versi.');
        }

        $payload = $targetVersion->snapshot_payload;
        if (!is_array($payload)) {
            throw new DomainException('Data snapshot versi ini tidak valid untuk dipulihkan.');
        }

        $payload['expected_version_lock'] = $document->version_lock;
        $restoredAt = $targetVersion->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-';
        $customSummary = "Dipulihkan dari V{$targetVersion->version_number} ({$restoredAt}) oleh {$actor->name}.";

        $updatedRevision = $workflowService->updateRevision(
            revision: $revision,
            user: $actor,
            payload: $payload,
            versionAction: 'restored',
            versionSummary: $customSummary,
            restoredFromVersionId: $targetVersion->id
        );

        AuditLog::log(
            action: 'HPP1_VERSION_RESTORED',
            notes: "Memulihkan HPP 1 {$updatedRevision->document_number} dari V{$targetVersion->version_number}",
            auditable: $document,
            newValues: [
                'restored_from_version' => 'V' . $targetVersion->version_number,
                'new_version' => 'V' . $document->fresh()->current_version_number,
                'restored_by' => $actor->name,
            ],
            documentNumber: $updatedRevision->document_number
        );

        return $updatedRevision;
    }

    private function formatScalar(mixed $val): string
    {
        if ($val === null || $val === '') {
            return '';
        }
        if (is_bool($val)) {
            return $val ? 'Ya' : 'Tidak';
        }
        if (is_float($val)) {
            return rtrim(rtrim(number_format($val, 4, ',', '.'), '0'), ',');
        }

        return trim((string) $val);
    }

    /**
     * @param array<int, array<string, mixed>> $oldItems
     * @param array<int, array<string, mixed>> $newItems
     * @return array<int, array{section_name: string, field_label: string, change_type: string, old_value: ?string, new_value: ?string}>
     */
    private function diffCollectionByKey(string $sectionName, array $oldItems, array $newItems, callable $keyFn, callable $valFn): array
    {
        $oldMap = [];
        foreach ($oldItems as $row) {
            if (is_array($row)) {
                $oldMap[$keyFn($row)] = $valFn($row);
            }
        }

        $newMap = [];
        foreach ($newItems as $row) {
            if (is_array($row)) {
                $newMap[$keyFn($row)] = $valFn($row);
            }
        }

        $out = [];
        foreach ($newMap as $label => $newVal) {
            if (!array_key_exists($label, $oldMap)) {
                $out[] = [
                    'section_name' => $sectionName,
                    'field_label' => $label,
                    'change_type' => 'added',
                    'old_value' => null,
                    'new_value' => $newVal,
                ];
            } elseif ($oldMap[$label] !== $newVal) {
                $out[] = [
                    'section_name' => $sectionName,
                    'field_label' => $label,
                    'change_type' => 'modified',
                    'old_value' => $oldMap[$label],
                    'new_value' => $newVal,
                ];
            }
        }

        foreach ($oldMap as $label => $oldVal) {
            if (!array_key_exists($label, $newMap)) {
                $out[] = [
                    'section_name' => $sectionName,
                    'field_label' => $label,
                    'change_type' => 'removed',
                    'old_value' => $oldVal,
                    'new_value' => null,
                ];
            }
        }

        return $out;
    }
}
