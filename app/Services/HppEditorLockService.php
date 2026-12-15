<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\HppDocument;
use App\Models\HppDocumentLock;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class HppEditorLockService
{
    public const LOCK_TTL_SECONDS = 300;

    /**
     * Acquire or refresh the exclusive Single Editor Lock inside a database transaction.
     *
     * @throws DomainException
     */
    public function acquireLock(HppDocument $document, User $user): HppDocumentLock
    {
        return DB::transaction(function () use ($document, $user): HppDocumentLock {
            $lockedDoc = HppDocument::where('id', $document->id)->lockForUpdate()->firstOrFail();

            if ($lockedDoc->isFinalCompleted() || $lockedDoc->isCancelled()) {
                throw new DomainException('Dokumen yang sudah selesai atau dibatalkan tidak dapat dibuka dalam mode edit.');
            }

            $existing = HppDocumentLock::with('lockedByUser')
                ->where('hpp_document_id', $lockedDoc->id)
                ->lockForUpdate()
                ->first();

            $now = now();

            if ($existing && !$existing->isExpired() && (int) $existing->locked_by_user_id !== (int) $user->id) {
                $holderName = $existing->lockedByUser?->name ?? 'Pengguna lain';

                throw new DomainException(
                    "Dokumen sedang diedit oleh {$holderName}. Silakan tunggu hingga pengguna tersebut selesai mengedit."
                );
            }

            if ($existing) {
                $isTakeoverOrNew = (int) $existing->locked_by_user_id !== (int) $user->id || $existing->isExpired();
                $existing->update([
                    'locked_by_user_id' => $user->id,
                    'locked_at' => $isTakeoverOrNew ? $now : ($existing->locked_at ?? $now),
                    'last_heartbeat_at' => $now,
                    'expires_at' => $now->copy()->addSeconds(self::LOCK_TTL_SECONDS),
                ]);

                $lock = $existing->fresh(['lockedByUser']);
            } else {
                $lock = HppDocumentLock::create([
                    'hpp_document_id' => $lockedDoc->id,
                    'locked_by_user_id' => $user->id,
                    'locked_at' => $now,
                    'last_heartbeat_at' => $now,
                    'expires_at' => $now->copy()->addSeconds(self::LOCK_TTL_SECONDS),
                ])->load('lockedByUser');
            }

            $lockedDoc->update([
                'editing_by_user_id' => $user->id,
                'editing_heartbeat_at' => $now,
            ]);

            return $lock;
        });
    }

    /**
     * Assert caller holds the active lock (or acquire if unlocked/expired) before saving changes.
     *
     * @throws DomainException
     */
    public function assertUserCanSave(HppDocument $document, User $user): HppDocumentLock
    {
        return $this->acquireLock($document, $user);
    }

    /**
     * Refresh heartbeat for current lock holder; rejects if lock was released or held by someone else.
     *
     * @throws DomainException
     */
    public function refreshHeartbeat(HppDocument $document, User $user): HppDocumentLock
    {
        return DB::transaction(function () use ($document, $user): HppDocumentLock {
            $lockedDoc = HppDocument::where('id', $document->id)->lockForUpdate()->firstOrFail();
            $existing = HppDocumentLock::with('lockedByUser')
                ->where('hpp_document_id', $lockedDoc->id)
                ->lockForUpdate()
                ->first();

            if ($existing && !$existing->isExpired() && (int) $existing->locked_by_user_id !== (int) $user->id) {
                $holderName = $existing->lockedByUser?->name ?? 'Pengguna lain';

                throw new DomainException(
                    "Dokumen sedang diedit oleh {$holderName}. Silakan tunggu hingga pengguna tersebut selesai mengedit."
                );
            }

            $now = now();

            if (!$existing || $existing->isExpired()) {
                return $this->acquireLock($lockedDoc, $user);
            }

            $existing->update([
                'last_heartbeat_at' => $now,
                'expires_at' => $now->copy()->addSeconds(self::LOCK_TTL_SECONDS),
            ]);

            $lockedDoc->update([
                'editing_by_user_id' => $user->id,
                'editing_heartbeat_at' => $now,
            ]);

            return $existing->fresh(['lockedByUser']);
        });
    }

    /**
     * Release the editor lock cleanly when the active editor finishes/exits.
     */
    public function releaseLock(HppDocument $document, User $user): void
    {
        DB::transaction(function () use ($document, $user): void {
            $existing = HppDocumentLock::where('hpp_document_id', $document->id)->lockForUpdate()->first();
            if ($existing && ((int) $existing->locked_by_user_id === (int) $user->id || $existing->isExpired())) {
                $existing->delete();
            }

            if ((int) $document->editing_by_user_id === (int) $user->id) {
                $document->update([
                    'editing_by_user_id' => null,
                    'editing_heartbeat_at' => null,
                ]);
            }
        });
    }

    /**
     * Force-release any active lock on a document in an emergency (Administrator only) with audit trail.
     *
     * @throws DomainException
     */
    public function forceUnlock(HppDocument $document, User $admin, ?string $reason = null): void
    {
        if (!$admin->isAdmin()) {
            throw new DomainException('Hanya Administrator yang berwenang melepaskan kunci edit secara paksa.');
        }

        DB::transaction(function () use ($document, $admin, $reason): void {
            $existing = HppDocumentLock::with('lockedByUser')
                ->where('hpp_document_id', $document->id)
                ->lockForUpdate()
                ->first();

            $previousUser = $existing?->lockedByUser?->name
                ?? ($document->editing_by_user_id ? ('User #' . $document->editing_by_user_id) : 'Tidak ada');

            if ($existing) {
                $existing->delete();
            }

            $document->update([
                'editing_by_user_id' => null,
                'editing_heartbeat_at' => null,
            ]);

            $noteReason = trim((string) $reason) ?: 'Pelepasan kunci edit darurat oleh Administrator';

            AuditLog::log(
                action: 'HPP1_FORCE_UNLOCK',
                notes: "Melepaskan kunci edit paksa pada {$document->base_document_number} (sebelumnya dikunci oleh {$previousUser}). Alasan: {$noteReason}",
                auditable: $document,
                oldValues: ['locked_by' => $previousUser],
                newValues: ['released_by' => $admin->name, 'reason' => $noteReason],
                documentNumber: $document->base_document_number
            );
        });
    }
}
