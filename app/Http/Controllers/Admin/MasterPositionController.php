<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Position;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MasterPositionController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $query = Position::withCount('users');

        if ($search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%");
        }

        $positions = $query->orderBy('level', 'desc')->paginate(10)->withQueryString();

        return view('admin.positions.index', compact('positions', 'search'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:positions,code'],
            'name' => ['required', 'string', 'max:150'],
            'level' => ['required', 'integer', 'min:1', 'max:10'],
            'description' => ['nullable', 'string'],
        ]);

        $position = Position::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => $validated['name'],
            'level' => $validated['level'],
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        AuditLog::log(
            action: 'CREATE_POSITION',
            notes: "Membuat master jabatan baru: {$position->name} (Level {$position->level}).",
            auditable: $position
        );

        return back()->with('success', "Jabatan '{$position->name}' berhasil ditambahkan.");
    }

    public function update(Request $request, Position $position): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('positions')->ignore($position->id)],
            'name' => ['required', 'string', 'max:150'],
            'level' => ['required', 'integer', 'min:1', 'max:10'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $position->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => $validated['name'],
            'level' => $validated['level'],
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLog::log(
            action: 'UPDATE_POSITION',
            notes: "Memperbarui jabatan {$position->name}.",
            auditable: $position
        );

        return back()->with('success', "Jabatan '{$position->name}' berhasil diperbarui.");
    }

    public function toggleStatus(Position $position): RedirectResponse
    {
        $position->is_active = !$position->is_active;
        $position->save();

        $status = $position->is_active ? 'diaktifkan' : 'dinonaktifkan';
        AuditLog::log(action: 'TOGGLE_POSITION_STATUS', notes: "Jabatan {$position->name} {$status}.", auditable: $position);

        return back()->with('success', "Jabatan '{$position->name}' berhasil {$status}.");
    }
}
