<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Division;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MasterDepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $divisionId = $request->query('division_id');

        $query = Department::with('division')->withCount('users');

        if ($search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%");
        }

        if ($divisionId) {
            $query->where('division_id', $divisionId);
        }

        $departments = $query->orderBy('name')->paginate(10)->withQueryString();
        $divisions = Division::where('is_active', true)->orderBy('name')->get();

        return view('admin.departments.index', compact('departments', 'divisions', 'search', 'divisionId'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'division_id' => ['required', 'exists:divisions,id'],
            'code' => ['required', 'string', 'max:20', 'unique:departments,code'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
        ]);

        $department = Department::create([
            'division_id' => $validated['division_id'],
            'code' => strtoupper(trim($validated['code'])),
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        AuditLog::log(
            action: 'CREATE_DEPARTMENT',
            notes: "Membuat departemen baru: {$department->name} ({$department->code}).",
            auditable: $department
        );

        return back()->with('success', "Departemen '{$department->name}' berhasil ditambahkan.");
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $validated = $request->validate([
            'division_id' => ['required', 'exists:divisions,id'],
            'code' => ['required', 'string', 'max:20', Rule::unique('departments')->ignore($department->id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $department->update([
            'division_id' => $validated['division_id'],
            'code' => strtoupper(trim($validated['code'])),
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLog::log(
            action: 'UPDATE_DEPARTMENT',
            notes: "Memperbarui data departemen {$department->name}.",
            auditable: $department
        );

        return back()->with('success', "Departemen '{$department->name}' berhasil diperbarui.");
    }

    public function toggleStatus(Department $department): RedirectResponse
    {
        $department->is_active = !$department->is_active;
        $department->save();

        $status = $department->is_active ? 'diaktifkan' : 'dinonaktifkan';
        AuditLog::log(action: 'TOGGLE_DEPARTMENT_STATUS', notes: "Departemen {$department->name} {$status}.", auditable: $department);

        return back()->with('success', "Departemen '{$department->name}' berhasil {$status}.");
    }
}
