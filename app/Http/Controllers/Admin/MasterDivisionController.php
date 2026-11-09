<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Division;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MasterDivisionController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $query = Division::withCount(['departments', 'users']);

        if ($search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%");
        }

        $divisions = $query->orderBy('name')->paginate(10)->withQueryString();

        return view('admin.divisions.index', compact('divisions', 'search'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:divisions,code'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
        ]);

        $division = Division::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        AuditLog::log(
            action: 'CREATE_DIVISION',
            notes: "Membuat master divisi baru: {$division->name} ({$division->code}).",
            auditable: $division
        );

        return back()->with('success', "Divisi '{$division->name}' berhasil ditambahkan.");
    }

    public function update(Request $request, Division $division): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('divisions')->ignore($division->id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $division->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLog::log(
            action: 'UPDATE_DIVISION',
            notes: "Memperbarui data divisi {$division->name}.",
            auditable: $division
        );

        return back()->with('success', "Divisi '{$division->name}' berhasil diperbarui.");
    }

    public function toggleStatus(Division $division): RedirectResponse
    {
        $division->is_active = !$division->is_active;
        $division->save();

        $status = $division->is_active ? 'diaktifkan' : 'dinonaktifkan';
        AuditLog::log(action: 'TOGGLE_DIVISION_STATUS', notes: "Divisi {$division->name} {$status}.", auditable: $division);

        return back()->with('success', "Divisi '{$division->name}' berhasil {$status}.");
    }
}
