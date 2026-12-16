<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\HppItem;
use App\Models\HppUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HppMasterDataController extends Controller
{
    public function itemsIndex(Request $request): View
    {
        $user = Auth::user();
        abort_unless($user->canManageHppMasters(), 403, 'Anda tidak memiliki izin untuk mengelola Master Item HPP 1.');

        $search = trim((string) $request->query('q', ''));
        $query = HppItem::with(['defaultUnit', 'units'])->orderByDesc('is_active')->orderBy('name');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        $items = $query->paginate(20)->withQueryString();
        $units = HppUnit::where('is_active', true)->orderBy('code')->get();

        return view('hpp.master.items', compact('items', 'units', 'search'));
    }

    public function storeItem(Request $request): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canManageHppMasters(), 403, 'Anda tidak memiliki izin untuk menambah Master Item.');

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:50', 'unique:hpp_items,code'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'default_unit_id' => ['nullable', 'integer', 'exists:hpp_units,id'],
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => ['integer', 'exists:hpp_units,id'],
            'standard_unit' => ['nullable', 'string', 'max:40'],
        ], [
            'code.unique' => 'Kode item sudah terdaftar pada Master Item.',
            'name.required' => 'Nama item wajib diisi.',
        ]);

        $code = trim((string) ($validated['code'] ?? ''));
        if ($code === '') {
            $nextNum = (int) HppItem::max('id') + 1;
            $code = 'ITM-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            while (HppItem::where('code', $code)->exists()) {
                $nextNum++;
                $code = 'ITM-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            }
        }

        $unitModel = !empty($validated['default_unit_id']) ? HppUnit::find((int) $validated['default_unit_id']) : null;
        $standardUnit = trim((string) ($validated['standard_unit'] ?? $unitModel?->code ?? 'SAK')) ?: 'SAK';

        $item = HppItem::create([
            'code' => strtoupper($code),
            'name' => trim($validated['name']),
            'category' => trim((string) ($validated['category'] ?? 'Material')) ?: 'Material',
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
            'default_unit_id' => $unitModel?->id,
            'standard_unit' => strtoupper($standardUnit),
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $this->syncItemUnits($item, $validated['unit_ids'] ?? [], $unitModel?->id);

        AuditLog::log(
            action: 'HPP1_CREATE_MASTER_ITEM',
            notes: "Menambahkan Master Item [{$item->code}] {$item->name}",
            auditable: $item
        );

        if ($request->expectsJson()) {
            return response()->json([
                'item' => $item->load(['defaultUnit', 'units']),
                'message' => 'Item baru berhasil ditambahkan ke Master Item.',
            ], 201);
        }

        return back()->with('success', "Master Item '{$item->name}' ({$item->code}) berhasil ditambahkan.");
    }

    public function updateItem(Request $request, HppItem $item): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canManageHppMasters(), 403, 'Anda tidak memiliki izin untuk mengubah Master Item.');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('hpp_items', 'code')->ignore($item->id)],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'default_unit_id' => ['nullable', 'integer', 'exists:hpp_units,id'],
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => ['integer', 'exists:hpp_units,id'],
            'standard_unit' => ['nullable', 'string', 'max:40'],
        ], [
            'code.required' => 'Kode item wajib diisi.',
            'code.unique' => 'Kode item sudah digunakan item lain.',
            'name.required' => 'Nama item wajib diisi.',
        ]);

        $unitModel = !empty($validated['default_unit_id']) ? HppUnit::find((int) $validated['default_unit_id']) : null;
        $standardUnit = trim((string) ($validated['standard_unit'] ?? $unitModel?->code ?? $item->standard_unit)) ?: 'SAK';

        $old = $item->only(['code', 'name', 'category', 'standard_unit']);
        $item->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => trim((string) ($validated['category'] ?? 'Material')) ?: 'Material',
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
            'default_unit_id' => $unitModel?->id,
            'standard_unit' => strtoupper($standardUnit),
        ]);

        $this->syncItemUnits($item, $validated['unit_ids'] ?? [], $unitModel?->id);

        AuditLog::log(
            action: 'HPP1_UPDATE_MASTER_ITEM',
            notes: "Memperbarui Master Item [{$item->code}] {$item->name}",
            auditable: $item,
            oldValues: $old,
            newValues: $item->only(['code', 'name', 'category', 'standard_unit'])
        );

        return back()->with('success', "Master Item '{$item->name}' berhasil diperbarui (dokumen lama tetap mempertahankan nama snapshot sebelumnya).");
    }

    public function toggleItem(HppItem $item): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canManageHppMasters(), 403, 'Akses ditolak.');

        $item->is_active = !$item->is_active;
        $item->save();

        $statusLabel = $item->is_active ? 'diaktifkan' : 'dinonaktifkan';
        AuditLog::log(
            action: 'HPP1_TOGGLE_MASTER_ITEM',
            notes: "Master Item [{$item->code}] {$item->name} {$statusLabel}.",
            auditable: $item
        );

        return back()->with('success', "Master Item '{$item->name}' berhasil {$statusLabel}.");
    }

    public function unitsIndex(Request $request): View
    {
        $user = Auth::user();
        abort_unless($user->canManageHppMasters(), 403, 'Anda tidak memiliki izin untuk mengelola Master Satuan HPP 1.');

        $search = trim((string) $request->query('q', ''));
        $query = HppUnit::orderByDesc('is_active')->orderBy('code');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $units = $query->paginate(20)->withQueryString();

        return view('hpp.master.units', compact('units', 'search'));
    }

    public function storeUnit(Request $request): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canManageHppMasters(), 403, 'Anda tidak memiliki izin untuk menambah Master Satuan.');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:hpp_units,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'code.required' => 'Kode satuan wajib diisi.',
            'code.unique' => 'Kode satuan sudah ada pada Master Satuan.',
            'name.required' => 'Nama satuan wajib diisi.',
        ]);

        $unit = HppUnit::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        AuditLog::log(
            action: 'HPP1_CREATE_MASTER_UNIT',
            notes: "Menambahkan Master Satuan [{$unit->code}] {$unit->name}",
            auditable: $unit
        );

        if ($request->expectsJson()) {
            return response()->json([
                'unit' => $unit,
                'message' => 'Satuan baru berhasil ditambahkan.',
            ], 201);
        }

        return back()->with('success', "Master Satuan '{$unit->code}' berhasil ditambahkan.");
    }

    public function updateUnit(Request $request, HppUnit $unit): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canManageHppMasters(), 403, 'Anda tidak memiliki izin untuk mengubah Master Satuan.');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('hpp_units', 'code')->ignore($unit->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'code.required' => 'Kode satuan wajib diisi.',
            'code.unique' => 'Kode satuan sudah digunakan.',
            'name.required' => 'Nama satuan wajib diisi.',
        ]);

        $unit->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'description' => !empty($validated['description']) ? trim((string) $validated['description']) : null,
        ]);

        AuditLog::log(
            action: 'HPP1_UPDATE_MASTER_UNIT',
            notes: "Memperbarui Master Satuan [{$unit->code}] {$unit->name}",
            auditable: $unit
        );

        return back()->with('success', "Master Satuan '{$unit->code}' berhasil diperbarui.");
    }

    public function toggleUnit(HppUnit $unit): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canManageHppMasters(), 403, 'Akses ditolak.');

        $unit->is_active = !$unit->is_active;
        $unit->save();

        $statusLabel = $unit->is_active ? 'diaktifkan' : 'dinonaktifkan';
        AuditLog::log(
            action: 'HPP1_TOGGLE_MASTER_UNIT',
            notes: "Master Satuan [{$unit->code}] {$unit->name} {$statusLabel}.",
            auditable: $unit
        );

        return back()->with('success', "Master Satuan '{$unit->code}' berhasil {$statusLabel}.");
    }

    /**
     * Sync allowed units (one or many) for an HPP Master Item.
     *
     * @param array<int, int|string> $unitIds
     */
    protected function syncItemUnits(HppItem $item, array $unitIds, ?int $defaultUnitId): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $unitIds))));
        if ($defaultUnitId && !in_array($defaultUnitId, $ids, true)) {
            $ids[] = $defaultUnitId;
        }

        $syncPayload = [];
        foreach ($ids as $uid) {
            $syncPayload[$uid] = ['is_default' => $defaultUnitId !== null && $uid === $defaultUnitId];
        }

        $item->units()->sync($syncPayload);
    }
}
