<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FormDelegation;
use App\Models\FormMenu;
use App\Models\FormSubmission;
use App\Models\HppDocument;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FormDelegationService
{
    /**
     * Determine whether the given user has at least one active delegation grant for the specified menu.
     */
    public function hasActiveDelegationForMenu(User $actor, FormMenu $menu): bool
    {
        return FormDelegation::where('delegator_user_id', $actor->id)
            ->where('form_menu_id', $menu->id)
            ->where('is_active', true)
            ->whereHas('representedEmployee', fn ($q) => $q->where('is_active', true))
            ->exists();
    }

    /**
     * Get the ordered selectable employee list for the "Atas Nama" dropdown on a specific menu.
     * Always puts the logged-in actor first, followed by actively delegated employees for that menu.
     *
     * @return Collection<int, User>
     */
    public function getSelectableEmployeesForMenu(User $actor, FormMenu $menu): Collection
    {
        $actor->loadMissing(['position', 'division', 'department']);

        $delegatedUsers = FormDelegation::with([
            'representedEmployee.position',
            'representedEmployee.division',
            'representedEmployee.department',
        ])
            ->where('delegator_user_id', $actor->id)
            ->where('form_menu_id', $menu->id)
            ->where('is_active', true)
            ->whereHas('representedEmployee', fn ($q) => $q->where('is_active', true))
            ->get()
            ->pluck('representedEmployee')
            ->filter()
            ->reject(fn (User $u): bool => (int) $u->id === (int) $actor->id)
            ->sortBy('name')
            ->values();

        return collect([$actor])->merge($delegatedUsers)->values();
    }

    /**
     * Resolve and strictly authorize the target Represented Employee ("Atas Nama") for a menu action.
     *
     * @return array{represented_user: User, delegation: ?FormDelegation, delegation_id: ?int, is_delegated: bool}
     *
     * @throws DomainException
     */
    public function resolveRepresentedEmployee(
        User $actor,
        FormMenu $menu,
        mixed $requestedEmployeeId,
        ?FormSubmission $existingSubmission = null,
        ?HppDocument $existingHpp = null
    ): array {
        $actor->loadMissing(['position', 'division', 'department']);

        if ($requestedEmployeeId === null || $requestedEmployeeId === '' || (int) $requestedEmployeeId === (int) $actor->id) {
            return [
                'represented_user' => $actor,
                'delegation' => null,
                'delegation_id' => null,
                'is_delegated' => false,
            ];
        }

        $targetId = (int) $requestedEmployeeId;

        $activeGrant = FormDelegation::with([
            'representedEmployee.position',
            'representedEmployee.division',
            'representedEmployee.department',
        ])
            ->where('delegator_user_id', $actor->id)
            ->where('form_menu_id', $menu->id)
            ->where('represented_employee_id', $targetId)
            ->where('is_active', true)
            ->first();

        if ($activeGrant && $activeGrant->representedEmployee && $activeGrant->representedEmployee->is_active) {
            return [
                'represented_user' => $activeGrant->representedEmployee,
                'delegation' => $activeGrant,
                'delegation_id' => $activeGrant->id,
                'is_delegated' => true,
            ];
        }

        // Preserve already-assigned represented employee when saving unchanged existing draft whose grant was later modified,
        // unless this is a new creation or changing target employee.
        $existingRepId = $existingSubmission?->represented_employee_id ?? $existingHpp?->represented_employee_id;
        if ($existingRepId !== null && (int) $existingRepId === $targetId) {
            $preservedUser = User::with(['position', 'division', 'department'])->find($targetId);
            if ($preservedUser) {
                $existingDelegationId = $existingSubmission?->delegation_id ?? $existingHpp?->delegation_id;

                return [
                    'represented_user' => $preservedUser,
                    'delegation' => $existingDelegationId ? FormDelegation::find($existingDelegationId) : null,
                    'delegation_id' => $existingDelegationId,
                    'is_delegated' => true,
                ];
            }
        }

        throw new DomainException("Anda tidak memiliki akses delegasi aktif untuk membuat formulir '{$menu->name}' atas nama pegawai tersebut.");
    }

    /**
     * Synchronize delegation grants for a delegator user from Admin Master User management.
     *
     * @param array<int, array{represented_employee_id?: mixed, form_menu_id?: mixed, is_active?: mixed}> $entries
     */
    public function syncUserDelegations(User $delegator, array $entries, ?User $admin = null): void
    {
        $normalized = collect($entries)
            ->map(function (array $row) use ($delegator): ?array {
                $repId = isset($row['represented_employee_id']) ? (int) $row['represented_employee_id'] : 0;
                $menuId = isset($row['form_menu_id']) ? (int) $row['form_menu_id'] : 0;

                if ($repId <= 0 || $menuId <= 0 || $repId === (int) $delegator->id) {
                    return null;
                }

                return [
                    'represented_employee_id' => $repId,
                    'form_menu_id' => $menuId,
                    'is_active' => filter_var($row['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
                ];
            })
            ->filter()
            ->unique(fn (array $row): string => $row['represented_employee_id'] . ':' . $row['form_menu_id'])
            ->values();

        // Filter to valid existing employees & menus
        $validUserIds = User::whereIn('id', $normalized->pluck('represented_employee_id')->all())->pluck('id')->all();
        $validMenuIds = FormMenu::whereIn('id', $normalized->pluck('form_menu_id')->all())->pluck('id')->all();

        $cleanRows = $normalized->filter(fn (array $row): bool => in_array($row['represented_employee_id'], $validUserIds, true)
            && in_array($row['form_menu_id'], $validMenuIds, true)
        )->values();

        DB::transaction(function () use ($delegator, $cleanRows, $admin): void {
            $existing = FormDelegation::with(['representedEmployee', 'formMenu'])
                ->where('delegator_user_id', $delegator->id)
                ->get();

            $oldSnapshot = $existing->map(fn (FormDelegation $d): array => [
                'represented_employee' => $d->representedEmployee?->name ?? ('User #' . $d->represented_employee_id),
                'represented_employee_id' => $d->represented_employee_id,
                'form_menu' => $d->formMenu?->code ?? ('Menu #' . $d->form_menu_id),
                'form_menu_id' => $d->form_menu_id,
                'is_active' => (bool) $d->is_active,
            ])->values()->all();

            $keepIds = [];
            foreach ($cleanRows as $row) {
                $grant = FormDelegation::updateOrCreate(
                    [
                        'delegator_user_id' => $delegator->id,
                        'represented_employee_id' => $row['represented_employee_id'],
                        'form_menu_id' => $row['form_menu_id'],
                    ],
                    [
                        'is_active' => $row['is_active'],
                        'granted_by' => $admin?->id ?? auth()->id(),
                    ]
                );
                $keepIds[] = $grant->id;
            }

            if (!empty($keepIds)) {
                FormDelegation::where('delegator_user_id', $delegator->id)
                    ->whereNotIn('id', $keepIds)
                    ->delete();
            } else {
                FormDelegation::where('delegator_user_id', $delegator->id)->delete();
            }

            $fresh = FormDelegation::with(['representedEmployee', 'formMenu'])
                ->where('delegator_user_id', $delegator->id)
                ->get();

            $newSnapshot = $fresh->map(fn (FormDelegation $d): array => [
                'represented_employee' => $d->representedEmployee?->name ?? ('User #' . $d->represented_employee_id),
                'represented_employee_id' => $d->represented_employee_id,
                'form_menu' => $d->formMenu?->code ?? ('Menu #' . $d->form_menu_id),
                'form_menu_id' => $d->form_menu_id,
                'is_active' => (bool) $d->is_active,
            ])->values()->all();

            if ($oldSnapshot !== $newSnapshot) {
                AuditLog::log(
                    action: 'UPDATE_USER_DELEGATIONS',
                    notes: "Memperbarui Akses Delegasi Pembuatan Form untuk {$delegator->name} (" . count($newSnapshot) . ' aturan).',
                    auditable: $delegator,
                    oldValues: ['delegations' => $oldSnapshot],
                    newValues: ['delegations' => $newSnapshot]
                );
            }
        });
    }
}
