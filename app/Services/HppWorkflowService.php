<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FormMenu;
use App\Models\HppApprovalHistory;
use App\Models\HppCustomer;
use App\Models\HppDocument;
use App\Models\HppItem;
use App\Models\HppProject;
use App\Models\HppRevision;
use App\Models\HppShippingCondition;
use App\Models\HppSigner;
use App\Models\HppSupplier;
use App\Models\HppUnit;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HppWorkflowService
{
    public function __construct(
        public HppCalculationService $calculationService,
        public HppPdfService $pdfService,
        public ?FormDelegationService $delegationService = null,
        public ?HppVersionHistoryService $versionService = null,
        public ?HppEditorLockService $lockService = null
    ) {
        $this->delegationService = $this->delegationService ?? app(FormDelegationService::class);
        $this->versionService = $this->versionService ?? app(HppVersionHistoryService::class);
        $this->lockService = $this->lockService ?? app(HppEditorLockService::class);
    }

    /**
     * Create a new HPP 1 document with per-project sequence numbering: NOMER/SLI/{PROJECT_CODE}/{BULAN_ROMAWI}/{TAHUN}.
     *
     * @param array<string, mixed> $payload
     */
    public function createDocument(User $user, array $payload): HppDocument
    {
        return DB::transaction(function () use ($user, $payload): HppDocument {
            $project = $this->resolveOrCreateProject($payload, $user);

            $docDate = Carbon::parse($payload['document_date'] ?? now()->toDateString());
            $romanMonth = self::toRomanMonth((int) $docDate->month);
            $year = $docDate->format('Y');
            $projectCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $project->code) ?: 'PRJ');

            $sequenceNumber = max(1, (int) $project->next_sequence);
            while (HppDocument::where('hpp_project_id', $project->id)->where('sequence_number', $sequenceNumber)->exists()) {
                $sequenceNumber++;
            }

            $buildNumber = static function (int $seq) use ($projectCode, $romanMonth, $year): string {
                $padded = str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
                if ($projectCode === 'SLI') {
                    return "{$padded}/SLI/{$romanMonth}/{$year}";
                }

                return "{$padded}/SLI/{$projectCode}/{$romanMonth}/{$year}";
            };

            $baseNumber = $buildNumber($sequenceNumber);
            while (HppDocument::where('base_document_number', $baseNumber)->exists()) {
                $sequenceNumber++;
                $baseNumber = $buildNumber($sequenceNumber);
            }

            $project->next_sequence = $sequenceNumber + 1;
            $project->save();

            $customer = $this->resolveOrCreateCustomer($payload, $user);
            $this->registerMasterSuppliersAndConditions($payload, $project, $user);

            $menu = FormMenu::resolveForHpp1();
            $resolved = $this->delegationService->resolveRepresentedEmployee(
                actor: $user,
                menu: $menu,
                requestedEmployeeId: $payload['represented_employee_id'] ?? null
            );
            $representedUser = $resolved['represented_user'];

            $resolvedItem = !empty($payload['hpp_item_id']) ? HppItem::find((int) $payload['hpp_item_id']) : null;
            $resolvedUnit = !empty($payload['hpp_unit_id']) ? HppUnit::find((int) $payload['hpp_unit_id']) : null;
            $itemName = trim((string) ($payload['item_name'] ?? $resolvedItem?->name ?? ''));
            $unitLabel = trim((string) ($payload['unit'] ?? $resolvedUnit?->code ?? $resolvedItem?->standard_unit ?? 'sak')) ?: 'sak';

            $document = HppDocument::create([
                'hpp_project_id' => $project->id,
                'sequence_number' => $sequenceNumber,
                'base_document_number' => $baseNumber,
                'current_revision_number' => 0,
                'status' => HppDocument::STATUS_DRAFT,
                'version_lock' => 1,
                'current_version_number' => 1,
                'created_by' => $user->id,
                'created_by_user_id' => $user->id,
                'represented_employee_id' => $representedUser->id,
                'delegation_id' => $resolved['delegation_id'],
                'updated_by' => $user->id,
                'last_modified_at' => now(),
                'last_modified_by_name' => $user->name,
                'editing_by_user_id' => $user->id,
                'editing_heartbeat_at' => now(),
            ]);

            $revision = HppRevision::create([
                'hpp_document_id' => $document->id,
                'revision_number' => 0,
                'document_number' => $baseNumber,
                'status' => HppDocument::STATUS_DRAFT,
                'document_date' => !empty($payload['document_date']) ? (string) $payload['document_date'] : now()->toDateString(),
                'hpp_customer_id' => $customer?->id,
                'customer_name' => trim((string) ($payload['customer_name'] ?? '')),
                'project_name' => trim((string) (($payload['project_name'] ?? '') ?: $project->name)),
                'project_location' => trim((string) ($payload['project_location'] ?? $project->default_location ?? '')),
                'loading_origin' => trim((string) ($payload['loading_origin'] ?? $project->default_loading_origin ?? '')),
                'hpp_item_id' => $resolvedItem?->id,
                'item_name' => $itemName,
                'quantity' => isset($payload['quantity']) && $payload['quantity'] !== '' ? (float) $payload['quantity'] : null,
                'hpp_unit_id' => $resolvedUnit?->id,
                'unit' => $unitLabel,
                'header_note' => trim((string) ($payload['header_note'] ?? '')),
                'logistics_section_label' => trim((string) ($payload['logistics_section_label'] ?? 'OPSI 1')) ?: 'OPSI 1',
                'material_section_title' => trim((string) ($payload['material_section_title'] ?? 'B. DATA BARANG / MATERIAL')) ?: 'B. DATA BARANG / MATERIAL',
                'additional_cost_percent' => max(0.0, (float) ($payload['additional_cost_percent'] ?? 0)),
                'material_additional_cost_percent' => isset($payload['material_additional_cost_percent']) && $payload['material_additional_cost_percent'] !== '' && $payload['material_additional_cost_percent'] !== null ? max(0.0, (float) $payload['material_additional_cost_percent']) : null,
                'logistics_additional_cost_percent' => isset($payload['logistics_additional_cost_percent']) && $payload['logistics_additional_cost_percent'] !== '' && $payload['logistics_additional_cost_percent'] !== null ? max(0.0, (float) $payload['logistics_additional_cost_percent']) : null,
                'additional_cost_label' => trim((string) ($payload['additional_cost_label'] ?? 'Biaya Tambahan')) ?: 'Biaya Tambahan',
                'tax_note' => trim((string) ($payload['tax_note'] ?? 'EXCLUDE PPN 11%')) ?: 'EXCLUDE PPN 11%',
                'roundup_digits' => max(-3, min(4, (int) ($payload['roundup_digits'] ?? 0))),
                'valid_from' => !empty($payload['valid_from']) ? (string) $payload['valid_from'] : null,
                'valid_until' => !empty($payload['valid_until']) ? (string) $payload['valid_until'] : null,
                'validity_note' => trim((string) ($payload['validity_note'] ?? 'Harga dapat berubah sewaktu-waktu')),
                'approval_mode' => ($payload['approval_mode'] ?? 'sequential') === 'parallel' ? 'parallel' : 'sequential',
                'revision_summary' => trim((string) ($payload['revision_summary'] ?? 'Dokumen awal')),
                'created_by' => $user->id,
                'created_by_user_id' => $user->id,
                'updated_by_user_id' => $user->id,
                'represented_employee_id' => $representedUser->id,
                'delegation_id' => $resolved['delegation_id'],
            ]);

            $document->current_revision_id = $revision->id;
            $document->save();

            $this->calculationService->syncRevisionItemsAndCalculations($revision, $payload);
            $this->syncSigners($revision, $payload['signers'] ?? []);

            $this->versionService->recordVersionIfChanged(
                document: $document,
                revision: $revision->fresh(),
                actor: $user,
                actionType: 'created',
                customSummary: 'Versi awal dokumen dibuat.'
            );

            $this->recordHistory(
                document: $document,
                revision: $revision,
                user: $user,
                action: 'created',
                fromStatus: null,
                toStatus: HppDocument::STATUS_DRAFT,
                notes: "Dokumen {$revision->document_number} dibuat."
            );

            AuditLog::log(
                action: 'HPP1_CREATED',
                notes: "Membuat dokumen HPP 1 {$revision->document_number} atas nama {$representedUser->name}",
                auditable: $document,
                newValues: [
                    'created_by_user_id' => $user->id,
                    'created_by_name' => $user->name,
                    'represented_employee_id' => $representedUser->id,
                    'represented_employee_name' => $representedUser->name,
                    'delegation_id' => $resolved['delegation_id'],
                    'form_menu' => FormMenu::CODE_HPP1,
                ],
                documentNumber: $revision->document_number
            );

            return $document->fresh(['project', 'currentRevision']);
        });
    }

    /**
     * Update an editable HPP revision and recalculate all totals.
     *
     * @param array<string, mixed> $payload
     */
    public function updateRevision(
        HppRevision $revision,
        User $user,
        array $payload,
        string $versionAction = 'updated',
        ?string $versionSummary = null,
        ?int $restoredFromVersionId = null
    ): HppRevision {
        if ($revision->isLocked()) {
            throw new DomainException('Dokumen yang sudah diajukan atau disetujui tidak dapat diedit secara langsung. Gunakan fitur Amendment / Revisi.');
        }

        return DB::transaction(function () use ($revision, $user, $payload, $versionAction, $versionSummary, $restoredFromVersionId): HppRevision {
            $document = $revision->document()->lockForUpdate()->firstOrFail();

            $this->lockService->assertUserCanSave($document, $user);

            if (
                isset($payload['expected_version_lock'])
                && (int) $payload['expected_version_lock'] > 0
                && (int) $payload['expected_version_lock'] !== (int) $document->version_lock
            ) {
                $editorName = $document->last_modified_by_name ?: 'pengguna lain';

                throw new DomainException(
                    "Konflik versi terdeteksi: dokumen ini baru saja disimpan oleh {$editorName} (versi #{$document->version_lock}). Muat ulang halaman agar perubahan Anda tidak menimpa data terbaru."
                );
            }

            $project = $document->project;

            $customer = $this->resolveOrCreateCustomer($payload, $user);
            $this->registerMasterSuppliersAndConditions($payload, $project, $user);

            $oldStatus = $revision->status;
            $newStatus = $oldStatus === HppDocument::STATUS_REVISION_REQUESTED
                ? HppDocument::STATUS_DRAFT
                : $oldStatus;

            $menu = FormMenu::resolveForHpp1();
            $requestedRepId = $payload['represented_employee_id'] ?? $revision->represented_employee_id ?? $document->represented_employee_id;
            $oldRepId = $revision->represented_employee_id ?? $document->represented_employee_id;

            $resolved = $this->delegationService->resolveRepresentedEmployee(
                actor: $user,
                menu: $menu,
                requestedEmployeeId: $requestedRepId,
                existingHpp: $document
            );
            $representedUser = $resolved['represented_user'];

            $resolvedItem = !empty($payload['hpp_item_id']) ? HppItem::find((int) $payload['hpp_item_id']) : null;
            $resolvedUnit = !empty($payload['hpp_unit_id']) ? HppUnit::find((int) $payload['hpp_unit_id']) : null;
            $itemName = trim((string) ($payload['item_name'] ?? $resolvedItem?->name ?? ''));
            $unitLabel = trim((string) ($payload['unit'] ?? $resolvedUnit?->code ?? $resolvedItem?->standard_unit ?? 'sak')) ?: 'sak';

            $revision->update([
                'status' => $newStatus,
                'document_date' => !empty($payload['document_date']) ? (string) $payload['document_date'] : $revision->document_date,
                'hpp_customer_id' => $customer?->id ?? $revision->hpp_customer_id,
                'customer_name' => trim((string) ($payload['customer_name'] ?? '')),
                'project_name' => trim((string) (($payload['project_name'] ?? '') ?: $project->name)),
                'project_location' => array_key_exists('project_location', $payload)
                    ? trim((string) ($payload['project_location'] ?? ''))
                    : (string) ($revision->project_location ?? ''),
                'loading_origin' => array_key_exists('loading_origin', $payload)
                    ? trim((string) ($payload['loading_origin'] ?? ''))
                    : (string) ($revision->loading_origin ?? ''),
                'hpp_item_id' => $resolvedItem?->id ?? $revision->hpp_item_id,
                'item_name' => $itemName,
                'quantity' => isset($payload['quantity']) && $payload['quantity'] !== '' ? (float) $payload['quantity'] : null,
                'hpp_unit_id' => $resolvedUnit?->id ?? $revision->hpp_unit_id,
                'unit' => $unitLabel,
                'header_note' => trim((string) ($payload['header_note'] ?? '')),
                'logistics_section_label' => trim((string) ($payload['logistics_section_label'] ?? 'OPSI 1')) ?: 'OPSI 1',
                'material_section_title' => trim((string) ($payload['material_section_title'] ?? 'B. DATA BARANG / MATERIAL')) ?: 'B. DATA BARANG / MATERIAL',
                'additional_cost_percent' => max(0.0, (float) ($payload['additional_cost_percent'] ?? 0)),
                'material_additional_cost_percent' => isset($payload['material_additional_cost_percent']) && $payload['material_additional_cost_percent'] !== '' && $payload['material_additional_cost_percent'] !== null ? max(0.0, (float) $payload['material_additional_cost_percent']) : null,
                'logistics_additional_cost_percent' => isset($payload['logistics_additional_cost_percent']) && $payload['logistics_additional_cost_percent'] !== '' && $payload['logistics_additional_cost_percent'] !== null ? max(0.0, (float) $payload['logistics_additional_cost_percent']) : null,
                'additional_cost_label' => trim((string) ($payload['additional_cost_label'] ?? 'Biaya Tambahan')) ?: 'Biaya Tambahan',
                'tax_note' => trim((string) ($payload['tax_note'] ?? 'EXCLUDE PPN 11%')) ?: 'EXCLUDE PPN 11%',
                'roundup_digits' => max(-3, min(4, (int) ($payload['roundup_digits'] ?? ($revision->roundup_digits ?? 0)))),
                'valid_from' => !empty($payload['valid_from']) ? (string) $payload['valid_from'] : null,
                'valid_until' => !empty($payload['valid_until']) ? (string) $payload['valid_until'] : null,
                'validity_note' => trim((string) ($payload['validity_note'] ?? 'Harga dapat berubah sewaktu-waktu')),
                'approval_mode' => ($payload['approval_mode'] ?? 'sequential') === 'parallel' ? 'parallel' : 'sequential',
                'revision_summary' => trim((string) ($payload['revision_summary'] ?? $revision->revision_summary ?? '')),
                'updated_by_user_id' => $user->id,
                'represented_employee_id' => $representedUser->id,
                'delegation_id' => $resolved['delegation_id'],
            ]);

            $this->calculationService->syncRevisionItemsAndCalculations($revision, $payload);
            $this->syncSigners($revision, $payload['signers'] ?? []);

            $recordedVersion = $this->versionService->recordVersionIfChanged(
                document: $document,
                revision: $revision->fresh(),
                actor: $user,
                actionType: $versionAction,
                customSummary: $versionSummary,
                restoredFromVersionId: $restoredFromVersionId
            );

            $nextLock = $recordedVersion !== null || $versionAction !== 'autosaved'
                ? ((int) $document->version_lock + 1)
                : (int) $document->version_lock;

            $document->update([
                'status' => $newStatus,
                'version_lock' => $nextLock,
                'updated_by' => $user->id,
                'represented_employee_id' => $representedUser->id,
                'delegation_id' => $resolved['delegation_id'],
                'last_modified_at' => now(),
                'last_modified_by_name' => $user->name,
                'editing_by_user_id' => $user->id,
                'editing_heartbeat_at' => now(),
            ]);

            if ($oldRepId !== null && (int) $oldRepId !== (int) $representedUser->id) {
                $oldRepUser = User::find($oldRepId);
                AuditLog::log(
                    action: 'HPP1_UPDATE_REPRESENTED_EMPLOYEE',
                    notes: "Mengubah Atas Nama {$revision->document_number} dari " . ($oldRepUser?->name ?? ('User #' . $oldRepId)) . " ke {$representedUser->name}.",
                    auditable: $document,
                    oldValues: ['represented_employee_id' => $oldRepId, 'represented_employee_name' => $oldRepUser?->name],
                    newValues: ['represented_employee_id' => $representedUser->id, 'represented_employee_name' => $representedUser->name],
                    documentNumber: $revision->document_number
                );
            }

            if ($versionAction !== 'autosaved' || $recordedVersion !== null) {
                $this->recordHistory(
                    document: $document,
                    revision: $revision,
                    user: $user,
                    action: $versionAction === 'autosaved' ? 'autosaved' : ($versionAction === 'restored' ? 'restored' : 'updated'),
                    fromStatus: $oldStatus,
                    toStatus: $newStatus,
                    notes: $versionSummary ?: "Memperbarui data {$revision->document_number}."
                );

                AuditLog::log(
                    action: $versionAction === 'autosaved' ? 'HPP1_AUTOSAVED' : 'HPP1_UPDATED',
                    notes: "Memperbarui dokumen HPP 1 {$revision->document_number} atas nama {$representedUser->name}",
                    auditable: $document,
                    newValues: [
                        'created_by_user_id' => $document->created_by_user_id ?? $document->created_by,
                        'updated_by_user_id' => $user->id,
                        'updated_by_name' => $user->name,
                        'represented_employee_id' => $representedUser->id,
                        'represented_employee_name' => $representedUser->name,
                        'delegation_id' => $resolved['delegation_id'],
                        'form_menu' => FormMenu::CODE_HPP1,
                        'version_number' => $document->current_version_number,
                    ],
                    documentNumber: $revision->document_number
                );
            }

            return $revision->fresh([
                'document.project',
                'logisticsItems',
                'materialItems',
                'shippingConditions',
                'shippingAlternatives',
                'documentNotes',
                'signers',
            ]);
        });
    }

    /**
     * Mark a revision as Previewed prior to formal submission.
     */
    public function markPreviewed(HppRevision $revision, User $user): HppRevision
    {
        if (in_array($revision->status, [HppDocument::STATUS_DRAFT, HppDocument::STATUS_REVISION_REQUESTED], true)) {
            $oldStatus = $revision->status;
            $revision->status = HppDocument::STATUS_PREVIEW;
            $revision->previewed_at = now();
            $revision->save();

            $revision->document->update(['status' => HppDocument::STATUS_PREVIEW, 'updated_by' => $user->id]);

            $this->recordHistory(
                document: $revision->document,
                revision: $revision,
                user: $user,
                action: 'previewed',
                fromStatus: $oldStatus,
                toStatus: HppDocument::STATUS_PREVIEW,
                notes: "Dokumen {$revision->document_number} masuk tahap Preview PDF sebelum pengajuan."
            );
        } elseif ($revision->status === HppDocument::STATUS_PREVIEW && $revision->previewed_at === null) {
            $revision->previewed_at = now();
            $revision->save();
        }

        return $revision;
    }

    /**
     * Submit an HPP revision for multi-level signature approval and lock editing.
     */
    public function submitForApproval(HppRevision $revision, User $user): HppRevision
    {
        if (!in_array($revision->status, [
            HppDocument::STATUS_DRAFT,
            HppDocument::STATUS_PREVIEW,
            HppDocument::STATUS_REVISION_REQUESTED,
        ], true)) {
            throw new DomainException('Dokumen ini sudah diajukan atau telah selesai diproses.');
        }

        if ($revision->document_date === null) {
            throw new DomainException('Tanggal dokumen wajib diisi sebelum mengajukan tanda tangan.');
        }
        if (trim((string) $revision->customer_name) === '') {
            throw new DomainException('Nama Customer wajib diisi sebelum mengajukan tanda tangan.');
        }
        if (trim((string) $revision->project_name) === '') {
            throw new DomainException('Nama Proyek wajib diisi sebelum mengajukan tanda tangan.');
        }
        if (trim((string) $revision->item_name) === '') {
            throw new DomainException('Nama Barang / Item wajib diisi sebelum mengajukan tanda tangan.');
        }

        $signers = $revision->signers()->orderByRaw($this->signerGroupOrderSql())->orderBy('order_index')->orderBy('id')->get();
        if ($signers->isEmpty()) {
            throw new DomainException('Tambahkan minimal satu penandatangan pada kelompok Membuat, Mengetahui, atau Menyetujui sebelum mengajukan dokumen.');
        }

        return DB::transaction(function () use ($revision, $user, $signers): HppRevision {
            $document = $revision->document()->lockForUpdate()->firstOrFail();
            $this->lockService->assertUserCanSave($document, $user);
            $oldStatus = $revision->status;

            // Reset signers to pending for a clean approval cycle
            foreach ($signers as $signer) {
                $signer->update([
                    'status' => HppSigner::STATUS_PENDING,
                    'signed_at' => null,
                    'signature_data' => null,
                    'signature_ip' => null,
                    'decision_notes' => null,
                ]);
            }

            $revision->update([
                'status' => HppDocument::STATUS_WAITING_SIGNATURE,
                'submitted_at' => now(),
                'submitted_by' => $user->id,
            ]);

            $document->update([
                'status' => HppDocument::STATUS_WAITING_SIGNATURE,
                'updated_by' => $user->id,
                'last_modified_at' => now(),
                'last_modified_by_name' => $user->name,
            ]);

            $this->versionService->recordVersionIfChanged(
                document: $document,
                revision: $revision->fresh(),
                actor: $user,
                actionType: 'submitted',
                customSummary: "Dokumen {$revision->document_number} diajukan untuk persetujuan tanda tangan."
            );

            $this->notifyNextSigners($revision, $signers);

            $this->recordHistory(
                document: $document,
                revision: $revision,
                user: $user,
                action: 'submitted',
                fromStatus: $oldStatus,
                toStatus: HppDocument::STATUS_WAITING_SIGNATURE,
                notes: "Dokumen {$revision->document_number} diajukan untuk tanda tangan ({$revision->approval_mode})."
            );

            AuditLog::log(
                action: 'HPP1_SUBMITTED',
                notes: "Mengajukan dokumen HPP 1 {$revision->document_number} untuk persetujuan tanda tangan",
                auditable: $document,
                documentNumber: $revision->document_number
            );

            $this->lockService->releaseLock($document, $user);

            return $revision->fresh(['document', 'signers']);
        });
    }

    /**
     * Cancel an HPP 1 document (Draft or in-progress) with mandatory reason and immutable read-only archival.
     *
     * @throws DomainException
     */
    public function cancelDocument(HppDocument $document, User $actor, string $reason): HppDocument
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new DomainException('Alasan pembatalan dokumen wajib diisi.');
        }

        if ($document->isFinalCompleted()) {
            throw new DomainException('Dokumen yang sudah selesai (Approved) tidak dapat dibatalkan.');
        }

        if ($document->isCancelled()) {
            throw new DomainException('Dokumen ini sudah berstatus Dibatalkan.');
        }

        return DB::transaction(function () use ($document, $actor, $cleanReason): HppDocument {
            $lockedDoc = HppDocument::where('id', $document->id)->lockForUpdate()->firstOrFail();
            $revision = $lockedDoc->currentRevision()->firstOrFail();
            $oldStatus = $lockedDoc->status;

            $revision->update([
                'status' => HppDocument::STATUS_CANCELLED,
                'updated_by_user_id' => $actor->id,
            ]);

            $lockedDoc->update([
                'status' => HppDocument::STATUS_CANCELLED,
                'updated_by' => $actor->id,
                'cancelled_by_user_id' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $cleanReason,
                'last_modified_at' => now(),
                'last_modified_by_name' => $actor->name,
                'editing_by_user_id' => null,
                'editing_heartbeat_at' => null,
            ]);

            $lockedDoc->activeLock()->delete();

            $this->recordHistory(
                document: $lockedDoc,
                revision: $revision,
                user: $actor,
                action: 'cancelled',
                fromStatus: $oldStatus,
                toStatus: HppDocument::STATUS_CANCELLED,
                notes: "Dokumen dibatalkan oleh {$actor->name}. Alasan: {$cleanReason}"
            );

            AuditLog::log(
                action: 'HPP1_CANCELLED',
                notes: "Membatalkan dokumen HPP 1 {$revision->document_number}. Alasan: {$cleanReason}",
                auditable: $lockedDoc,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => HppDocument::STATUS_CANCELLED, 'reason' => $cleanReason],
                documentNumber: $revision->document_number
            );

            return $lockedDoc->fresh(['currentRevision']);
        });
    }

    /**
     * Process an approval, rejection, or revision request from an authorized designated signer.
     */
    public function processSignerDecision(
        HppRevision $revision,
        User $user,
        string $decision,
        ?string $signatureData = null,
        ?string $notes = null,
        ?string $ip = null
    ): HppRevision {
        if (!in_array($revision->status, [
            HppDocument::STATUS_WAITING_SIGNATURE,
            HppDocument::STATUS_PARTIALLY_APPROVED,
        ], true)) {
            throw new DomainException('Dokumen ini tidak sedang dalam status menunggu tanda tangan.');
        }

        if (!in_array($decision, ['approved', 'rejected', 'revision_requested'], true)) {
            throw new DomainException('Tindakan persetujuan tidak valid.');
        }

        if (in_array($decision, ['rejected', 'revision_requested'], true) && trim((string) $notes) === '') {
            throw new DomainException('Alasan atau catatan wajib diisi saat menolak atau meminta revisi.');
        }

        return DB::transaction(function () use ($revision, $user, $decision, $signatureData, $notes, $ip): HppRevision {
            $document = $revision->document()->lockForUpdate()->firstOrFail();
            $orderedSigners = $this->getOrderedSigners($revision);

            /** @var HppSigner|null $targetSigner */
            $targetSigner = $orderedSigners->first(function (HppSigner $signer) use ($user): bool {
                return $signer->status === HppSigner::STATUS_PENDING && $signer->matchesUser($user);
            });

            if (!$targetSigner) {
                throw new DomainException('Anda tidak terdaftar sebagai penandatangan aktif yang menunggu persetujuan pada dokumen ini.');
            }

            if ($revision->approval_mode === 'sequential') {
                $firstPending = $orderedSigners->firstWhere('status', HppSigner::STATUS_PENDING);
                if ($firstPending && (int) $firstPending->id !== (int) $targetSigner->id) {
                    throw new DomainException(
                        "Mode persetujuan berurutan aktif: menunggu tanda tangan dari {$firstPending->name} ({$firstPending->groupLabel()}) terlebih dahulu."
                    );
                }
            }

            $oldDocStatus = $revision->status;

            if ($decision === 'approved') {
                $cleanSig = trim((string) $signatureData);
                if ($cleanSig === '') {
                    throw new DomainException('Tanda tangan digital wajib dibubuhkan sebelum menyetujui dokumen.');
                }

                $targetSigner->update([
                    'status' => HppSigner::STATUS_APPROVED,
                    'signed_at' => now(),
                    'signature_data' => $cleanSig,
                    'signature_ip' => $ip,
                    'decision_notes' => $notes ? trim($notes) : null,
                ]);

                $remainingPending = $revision->signers()->where('status', HppSigner::STATUS_PENDING)->count();

                if ($remainingPending === 0) {
                    $revision->update([
                        'status' => HppDocument::STATUS_APPROVED,
                        'approved_at' => now(),
                    ]);
                    $document->update([
                        'status' => HppDocument::STATUS_APPROVED,
                        'completed_at' => now(),
                        'updated_by' => $user->id,
                    ]);

                    $this->pdfService->archiveApprovedPdf($revision);

                    if ($revision->creator) {
                        NotificationService::send(
                            recipient: $revision->creator,
                            title: 'FORM HPP 1 Disetujui Sepenuhnya',
                            message: "Seluruh penandatangan telah menyetujui dokumen {$revision->document_number}. Arsip PDF final telah tersedia.",
                            type: 'HPP1_APPROVED',
                            status: HppDocument::STATUS_APPROVED,
                            actionUrl: route('hpp.show', $document->id)
                        );
                    }
                } else {
                    $revision->update(['status' => HppDocument::STATUS_PARTIALLY_APPROVED]);
                    $document->update([
                        'status' => HppDocument::STATUS_PARTIALLY_APPROVED,
                        'updated_by' => $user->id,
                    ]);

                    if ($revision->creator) {
                        NotificationService::send(
                            recipient: $revision->creator,
                            title: 'Tanda Tangan HPP 1 Diterima (Sebagian)',
                            message: "{$user->name} ({$targetSigner->position}) telah menandatangani {$revision->document_number}.",
                            type: 'HPP1_PARTIALLY_APPROVED',
                            status: HppDocument::STATUS_PARTIALLY_APPROVED,
                            actionUrl: route('hpp.show', $document->id)
                        );
                    }

                    $this->notifyNextSigners($revision, $this->getOrderedSigners($revision));
                }

                $this->recordHistory(
                    document: $document,
                    revision: $revision,
                    user: $user,
                    action: 'approved',
                    fromStatus: $oldDocStatus,
                    toStatus: $revision->status,
                    notes: $notes ? trim($notes) : "Disetujui dan ditandatangani oleh {$targetSigner->name}.",
                    signer: $targetSigner
                );

                AuditLog::log(
                    action: 'HPP1_SIGNED',
                    notes: "Penandatangan {$targetSigner->name} ({$targetSigner->position}) menyetujui {$revision->document_number}",
                    auditable: $document,
                    documentNumber: $revision->document_number
                );
            } elseif ($decision === 'rejected') {
                $targetSigner->update([
                    'status' => HppSigner::STATUS_REJECTED,
                    'signed_at' => now(),
                    'signature_ip' => $ip,
                    'decision_notes' => trim((string) $notes),
                ]);

                $revision->update(['status' => HppDocument::STATUS_REJECTED]);
                $document->update([
                    'status' => HppDocument::STATUS_REJECTED,
                    'updated_by' => $user->id,
                ]);

                if ($revision->creator) {
                    NotificationService::send(
                        recipient: $revision->creator,
                        title: 'FORM HPP 1 Ditolak',
                        message: "{$user->name} menolak dokumen {$revision->document_number}. Alasan: " . trim((string) $notes),
                        type: 'HPP1_REJECTED',
                        status: HppDocument::STATUS_REJECTED,
                        actionUrl: route('hpp.show', $document->id)
                    );
                }

                $this->recordHistory(
                    document: $document,
                    revision: $revision,
                    user: $user,
                    action: 'rejected',
                    fromStatus: $oldDocStatus,
                    toStatus: HppDocument::STATUS_REJECTED,
                    notes: trim((string) $notes),
                    signer: $targetSigner
                );

                AuditLog::log(
                    action: 'HPP1_REJECTED',
                    notes: "Penandatangan {$targetSigner->name} menolak {$revision->document_number}: " . trim((string) $notes),
                    auditable: $document,
                    documentNumber: $revision->document_number
                );
            } else {
                $targetSigner->update([
                    'status' => HppSigner::STATUS_REVISION_REQUESTED,
                    'signed_at' => now(),
                    'signature_ip' => $ip,
                    'decision_notes' => trim((string) $notes),
                ]);

                $revision->update(['status' => HppDocument::STATUS_REVISION_REQUESTED]);
                $document->update([
                    'status' => HppDocument::STATUS_REVISION_REQUESTED,
                    'updated_by' => $user->id,
                ]);

                if ($revision->creator) {
                    NotificationService::send(
                        recipient: $revision->creator,
                        title: 'Permintaan Revisi FORM HPP 1',
                        message: "{$user->name} meminta revisi pada dokumen {$revision->document_number}. Catatan: " . trim((string) $notes),
                        type: 'HPP1_REVISION_REQUESTED',
                        status: HppDocument::STATUS_REVISION_REQUESTED,
                        actionUrl: route('hpp.edit', $document->id)
                    );
                }

                $this->recordHistory(
                    document: $document,
                    revision: $revision,
                    user: $user,
                    action: 'revision_requested',
                    fromStatus: $oldDocStatus,
                    toStatus: HppDocument::STATUS_REVISION_REQUESTED,
                    notes: trim((string) $notes),
                    signer: $targetSigner
                );

                AuditLog::log(
                    action: 'HPP1_REVISION_REQUESTED',
                    notes: "Penandatangan {$targetSigner->name} meminta revisi {$revision->document_number}: " . trim((string) $notes),
                    auditable: $document,
                    documentNumber: $revision->document_number
                );
            }

            return $revision->fresh(['document', 'signers']);
        });
    }

    /**
     * Create a new amendment (-1, -2, ...) while keeping all previous revisions intact.
     */
    public function createAmendment(HppDocument $document, User $user, ?string $reason = null): HppRevision
    {
        return DB::transaction(function () use ($document, $user, $reason): HppRevision {
            $document = HppDocument::where('id', $document->id)->lockForUpdate()->firstOrFail();
            $previous = $document->currentRevision()->with([
                'logisticsItems',
                'materialItems',
                'shippingConditions',
                'shippingAlternatives',
                'additionalCosts',
                'calculationDetails',
                'documentNotes',
                'signers',
            ])->firstOrFail();

            if (in_array($previous->status, [HppDocument::STATUS_DRAFT, HppDocument::STATUS_PREVIEW], true)) {
                throw new DomainException('Revisi saat ini masih berstatus Draft/Preview dan masih dapat diedit langsung tanpa membuat amendment baru.');
            }

            $oldStatus = $previous->status;
            $previous->update(['status' => HppDocument::STATUS_AMENDED]);

            $nextRevisionNumber = (int) $document->current_revision_number + 1;
            $nextDocumentNumber = $document->formatRevisionNumber($nextRevisionNumber);

            $newRevision = $previous->replicate([
                'revision_number',
                'document_number',
                'parent_revision_id',
                'status',
                'previewed_at',
                'submitted_at',
                'submitted_by',
                'approved_at',
                'archived_pdf_path',
                'archived_pdf_hash',
                'created_by',
            ]);

            $newRevision->revision_number = $nextRevisionNumber;
            $newRevision->document_number = $nextDocumentNumber;
            $newRevision->parent_revision_id = $previous->id;
            $newRevision->status = HppDocument::STATUS_DRAFT;
            $newRevision->revision_summary = trim((string) ($reason ?: "Revisi ke-{$nextRevisionNumber} dari {$previous->document_number}"));
            $newRevision->previewed_at = null;
            $newRevision->submitted_at = null;
            $newRevision->submitted_by = null;
            $newRevision->approved_at = null;
            $newRevision->archived_pdf_path = null;
            $newRevision->archived_pdf_hash = null;
            $newRevision->created_by = $user->id;
            $newRevision->created_by_user_id = $user->id;
            $newRevision->updated_by_user_id = $user->id;
            $newRevision->represented_employee_id = $previous->represented_employee_id ?? $document->represented_employee_id ?? $user->id;
            $newRevision->delegation_id = $previous->delegation_id ?? $document->delegation_id;
            $newRevision->save();

            foreach ($previous->logisticsItems as $item) {
                $copy = $item->replicate(['hpp_revision_id']);
                $copy->hpp_revision_id = $newRevision->id;
                $copy->save();
            }

            $materialIdMap = [];
            foreach ($previous->materialItems as $mat) {
                $copy = $mat->replicate(['hpp_revision_id']);
                $copy->hpp_revision_id = $newRevision->id;
                $copy->save();
                $materialIdMap[$mat->id] = $copy->id;
            }

            $condIdMap = [];
            foreach ($previous->shippingConditions as $cond) {
                $copy = $cond->replicate(['hpp_revision_id']);
                $copy->hpp_revision_id = $newRevision->id;
                $copy->save();
                $condIdMap[$cond->id] = $copy->id;
            }

            $altIdMap = [];
            foreach ($previous->shippingAlternatives as $alt) {
                $copy = $alt->replicate(['hpp_revision_id', 'hpp_material_item_id', 'hpp_revision_shipping_condition_id']);
                $copy->hpp_revision_id = $newRevision->id;
                $copy->hpp_material_item_id = $materialIdMap[$alt->hpp_material_item_id] ?? null;
                $copy->hpp_revision_shipping_condition_id = $condIdMap[$alt->hpp_revision_shipping_condition_id] ?? null;
                $copy->save();
                $altIdMap[$alt->id] = $copy->id;
            }

            foreach ($previous->additionalCosts as $cost) {
                $copy = $cost->replicate(['hpp_revision_id']);
                $copy->hpp_revision_id = $newRevision->id;
                $copy->save();
            }

            foreach ($previous->calculationDetails as $detail) {
                $copy = $detail->replicate(['hpp_revision_id', 'hpp_shipping_alternative_id']);
                $copy->hpp_revision_id = $newRevision->id;
                $copy->hpp_shipping_alternative_id = $altIdMap[$detail->hpp_shipping_alternative_id] ?? null;
                $copy->save();
            }

            foreach ($previous->documentNotes as $note) {
                $copy = $note->replicate(['hpp_revision_id']);
                $copy->hpp_revision_id = $newRevision->id;
                $copy->save();
            }

            foreach ($previous->signers as $signer) {
                $copy = $signer->replicate(['hpp_revision_id', 'status', 'signed_at', 'signature_data', 'signature_ip', 'decision_notes']);
                $copy->hpp_revision_id = $newRevision->id;
                $copy->status = HppSigner::STATUS_PENDING;
                $copy->save();
            }

            $document->update([
                'current_revision_number' => $nextRevisionNumber,
                'current_revision_id' => $newRevision->id,
                'status' => HppDocument::STATUS_DRAFT,
                'version_lock' => (int) $document->version_lock + 1,
                'updated_by' => $user->id,
                'last_modified_at' => now(),
                'last_modified_by_name' => $user->name,
            ]);

            $this->versionService->recordVersionIfChanged(
                document: $document,
                revision: $newRevision->fresh(),
                actor: $user,
                actionType: 'amended',
                customSummary: "Membuat Amendment resmi {$newRevision->document_number}."
            );

            $this->recordHistory(
                document: $document,
                revision: $newRevision,
                user: $user,
                action: 'amended',
                fromStatus: $oldStatus,
                toStatus: HppDocument::STATUS_DRAFT,
                notes: "Membuat amendment {$newRevision->document_number} dari {$previous->document_number}. Alasan: {$newRevision->revision_summary}"
            );

            AuditLog::log(
                action: 'HPP1_AMENDED',
                notes: "Membuat revisi/amendment {$newRevision->document_number}",
                auditable: $document,
                documentNumber: $newRevision->document_number
            );

            return $newRevision->fresh(['document', 'signers']);
        });
    }

    /**
     * Get signers in deterministic group + order_index sequence.
     *
     * @return Collection<int, HppSigner>
     */
    public function getOrderedSigners(HppRevision $revision): Collection
    {
        return $revision->signers()
            ->orderByRaw($this->signerGroupOrderSql())
            ->orderBy('order_index')
            ->orderBy('id')
            ->get();
    }

    /**
     * Determine whether the specified user can act on the revision right now.
     */
    public function getActionableSignerForUser(HppRevision $revision, User $user): ?HppSigner
    {
        if (!in_array($revision->status, [
            HppDocument::STATUS_WAITING_SIGNATURE,
            HppDocument::STATUS_PARTIALLY_APPROVED,
        ], true)) {
            return null;
        }

        $ordered = $this->getOrderedSigners($revision);
        if ($revision->approval_mode === 'sequential') {
            $next = $ordered->firstWhere('status', HppSigner::STATUS_PENDING);
            if ($next && $next->matchesUser($user)) {
                return $next;
            }

            return null;
        }

        return $ordered->first(function (HppSigner $signer) use ($user): bool {
            return $signer->status === HppSigner::STATUS_PENDING && $signer->matchesUser($user);
        });
    }

    /**
     * SQL expression ordering signer groups as Membuat -> Mengetahui -> Menyetujui.
     */
    private function signerGroupOrderSql(): string
    {
        return "CASE signer_group WHEN 'membuat' THEN 1 WHEN 'mengetahui' THEN 2 WHEN 'menyetujui' THEN 3 ELSE 4 END";
    }

    /**
     * Notify eligible pending signers according to sequential or parallel mode.
     *
     * @param Collection<int, HppSigner> $orderedSigners
     */
    private function notifyNextSigners(HppRevision $revision, Collection $orderedSigners): void
    {
        $pending = $orderedSigners->where('status', HppSigner::STATUS_PENDING);
        if ($pending->isEmpty()) {
            return;
        }

        $targets = $revision->approval_mode === 'parallel'
            ? $pending
            : collect([$pending->first()]);

        foreach ($targets as $signer) {
            if (!$signer instanceof HppSigner) {
                continue;
            }

            $recipient = $signer->user ?: ($signer->email ? User::where('email', $signer->email)->first() : null);
            if ($recipient) {
                NotificationService::send(
                    recipient: $recipient,
                    title: 'Menunggu Tanda Tangan FORM HPP 1',
                    message: "Dokumen {$revision->document_number} ({$revision->project_name}) membutuhkan persetujuan Anda sebagai {$signer->groupLabel()} ({$signer->position}).",
                    type: 'HPP1_SIGN_REQUESTED',
                    status: $revision->status,
                    actionUrl: route('hpp.approval.show', $revision->hpp_document_id)
                );
            }
        }
    }

    /**
     * Sync dynamic signers for all 3 groups cleanly.
     *
     * @param array<int, array<string, mixed>> $signers
     */
    private function syncSigners(HppRevision $revision, array $signers): void
    {
        $revision->signers()->delete();

        $orderCounters = [
            HppSigner::GROUP_MEMBUAT => 1,
            HppSigner::GROUP_MENGETAHUI => 1,
            HppSigner::GROUP_MENYETUJUI => 1,
        ];

        foreach ($signers as $signerRow) {
            $group = strtolower(trim((string) ($signerRow['signer_group'] ?? HppSigner::GROUP_MEMBUAT)));
            if (!in_array($group, [HppSigner::GROUP_MEMBUAT, HppSigner::GROUP_MENGETAHUI, HppSigner::GROUP_MENYETUJUI], true)) {
                continue;
            }

            $userId = !empty($signerRow['user_id']) ? (int) $signerRow['user_id'] : null;
            $linkedUser = $userId ? User::with('position')->find($userId) : null;

            $name = trim((string) ($signerRow['name'] ?? $linkedUser?->name ?? ''));
            $position = trim((string) ($signerRow['position'] ?? $linkedUser?->position?->name ?? ''));
            $email = trim((string) ($signerRow['email'] ?? $linkedUser?->email ?? ''));

            if ($name === '') {
                continue;
            }

            $orderIndex = !empty($signerRow['order_index'])
                ? (int) $signerRow['order_index']
                : $orderCounters[$group]++;

            HppSigner::create([
                'hpp_revision_id' => $revision->id,
                'signer_group' => $group,
                'order_index' => $orderIndex,
                'user_id' => $linkedUser?->id,
                'name' => $name,
                'position' => $position ?: '-',
                'email' => $email ?: null,
                'status' => HppSigner::STATUS_PENDING,
            ]);
        }
    }

    /**
     * Resolve customer master entry or auto-create a reusable customer without breaking manual input.
     *
     * @param array<string, mixed> $payload
     */
    private function resolveOrCreateCustomer(array $payload, User $user): ?HppCustomer
    {
        if (!empty($payload['hpp_customer_id'])) {
            return HppCustomer::find((int) $payload['hpp_customer_id']);
        }

        $name = trim((string) ($payload['customer_name'] ?? ''));
        if ($name === '') {
            return null;
        }

        return HppCustomer::firstOrCreate(
            ['name' => $name],
            ['created_by' => $user->id, 'is_active' => true]
        );
    }

    /**
     * Resolve project from explicit ID or auto-create from project_name without forcing master dropdown selection.
     *
     * @param array<string, mixed> $payload
     */
    private function resolveOrCreateProject(array $payload, User $user): HppProject
    {
        if (!empty($payload['hpp_project_id'])) {
            $existing = HppProject::where('id', (int) $payload['hpp_project_id'])->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }
        }

        $projectName = trim((string) ($payload['project_name'] ?? ''));
        if ($projectName === '') {
            $fallback = HppProject::where('is_active', true)->orderBy('id')->lockForUpdate()->first();
            if ($fallback) {
                return $fallback;
            }
            $projectName = 'Proyek Umum SLI';
        }
        $matched = HppProject::whereRaw('LOWER(name) = ?', [strtolower($projectName)])
            ->lockForUpdate()
            ->first();

        if ($matched) {
            return $matched;
        }

        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $projectName) ?: 'PRJ', 0, 8));
        $code = $prefix;
        $counter = 1;
        while (HppProject::where('code', $code)->exists()) {
            $code = substr($prefix, 0, 5) . '-' . $counter;
            $counter++;
        }

        return HppProject::create([
            'code' => $code,
            'name' => $projectName,
            'default_location' => !empty($payload['project_location']) ? trim((string) $payload['project_location']) : null,
            'default_loading_origin' => !empty($payload['loading_origin']) ? trim((string) $payload['loading_origin']) : null,
            'next_sequence' => 1,
            'created_by' => $user->id,
            'is_active' => true,
        ]);
    }

    /**
     * Convert month integer (1-12) to Roman numeral for SLI document numbering.
     */
    public static function toRomanMonth(int $month): string
    {
        return match ($month) {
            1 => 'I',
            2 => 'II',
            3 => 'III',
            4 => 'IV',
            5 => 'V',
            6 => 'VI',
            7 => 'VII',
            8 => 'VIII',
            9 => 'IX',
            10 => 'X',
            11 => 'XI',
            12 => 'XII',
            default => 'I',
        };
    }

    /**
     * Store newly entered suppliers and custom shipping conditions into master suggestions cleanly.
     *
     * @param array<string, mixed> $payload
     */
    private function registerMasterSuppliersAndConditions(array $payload, HppProject $project, User $user): void
    {
        foreach ((array) ($payload['logistics_items'] ?? []) as $row) {
            $supplierName = trim((string) ($row['supplier_name'] ?? ''));
            if ($supplierName !== '') {
                HppSupplier::firstOrCreate(
                    ['name' => $supplierName],
                    ['category' => 'logistics', 'created_by' => $user->id, 'is_active' => true]
                );
            }
        }

        foreach ((array) ($payload['material_items'] ?? []) as $row) {
            $supplierName = trim((string) ($row['supplier_name'] ?? ''));
            if ($supplierName !== '') {
                HppSupplier::firstOrCreate(
                    ['name' => $supplierName],
                    ['category' => 'material', 'created_by' => $user->id, 'is_active' => true]
                );
            }
        }

        foreach ((array) ($payload['shipping_conditions'] ?? []) as $idx => $cond) {
            $condName = trim((string) ($cond['name'] ?? ''));
            if ($condName !== '' && !empty($cond['save_as_template'])) {
                HppShippingCondition::firstOrCreate(
                    ['hpp_project_id' => $project->id, 'name' => $condName],
                    [
                        'default_divisor' => max(0.0001, (float) ($cond['unit_divisor'] ?? 1)),
                        'sort_order' => $idx + 1,
                        'is_active' => true,
                    ]
                );
            }
        }
    }

    private function recordHistory(
        HppDocument $document,
        HppRevision $revision,
        User $user,
        string $action,
        ?string $fromStatus,
        ?string $toStatus,
        ?string $notes,
        ?HppSigner $signer = null
    ): void {
        HppApprovalHistory::create([
            'hpp_document_id' => $document->id,
            'hpp_revision_id' => $revision->id,
            'hpp_signer_id' => $signer?->id,
            'actor_user_id' => $user->id,
            'actor_name' => $user->name,
            'actor_position' => $signer?->position ?? ($user->position?->name ?? null),
            'signer_group' => $signer?->signer_group,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'notes' => $notes,
        ]);
    }
}
