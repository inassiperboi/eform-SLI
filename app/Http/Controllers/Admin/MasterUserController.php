<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Division;
use App\Models\Position;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class MasterUserController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $divisionId = $request->query('division_id');
        $positionId = $request->query('position_id');

        $query = User::with(['division', 'department', 'position', 'roles']);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_id', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($divisionId) {
            $query->where('division_id', $divisionId);
        }

        if ($positionId) {
            $query->where('position_id', $positionId);
        }

        $users = $query->orderBy('name')->paginate(12)->withQueryString();
        $divisions = Division::where('is_active', true)->orderBy('name')->get();
        $positions = Position::where('is_active', true)->orderBy('level', 'desc')->get();
        $departments = Department::where('is_active', true)->orderBy('name')->get();
        $roles = Role::all();

        return view('admin.users.index', compact('users', 'divisions', 'positions', 'departments', 'roles', 'search'));
    }

    public function create(): View
    {
        $divisions = Division::where('is_active', true)->orderBy('name')->get();
        $departments = Department::where('is_active', true)->orderBy('name')->get();
        $positions = Position::where('is_active', true)->orderBy('level', 'desc')->get();
        $roles = Role::all();

        return view('admin.users.create', compact('divisions', 'departments', 'positions', 'roles'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'employee_id' => ['required', 'string', 'max:50', 'unique:users,employee_id'],
            'username' => ['required', 'string', 'max:50', 'unique:users,username'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'position_id' => ['nullable', 'exists:positions,id'],
            'phone' => ['nullable', 'string', 'max:25'],
            'roles' => ['nullable', 'array'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'employee_id' => strtoupper(trim($validated['employee_id'])),
            'username' => strtolower(trim($validated['username'])),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'division_id' => $validated['division_id'] ?: null,
            'department_id' => $validated['department_id'] ?: null,
            'position_id' => $validated['position_id'] ?: null,
            'phone' => $validated['phone'] ?: null,
            'is_active' => true,
        ]);

        if (!empty($validated['roles'])) {
            $user->syncRoles($validated['roles']);
        } else {
            $user->assignRole('Employee');
        }

        AuditLog::log(
            action: 'CREATE_USER',
            notes: "Membuat akun pegawai baru: {$user->name} ({$user->employee_id}).",
            auditable: $user
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Akun pegawai '{$user->name}' berhasil dibuat.");
    }

    public function edit(User $user): View
    {
        $divisions = Division::where('is_active', true)->orderBy('name')->get();
        $departments = Department::where('is_active', true)->orderBy('name')->get();
        $positions = Position::where('is_active', true)->orderBy('level', 'desc')->get();
        $roles = Role::all();

        return view('admin.users.edit', compact('user', 'divisions', 'departments', 'positions', 'roles'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'employee_id' => ['required', 'string', 'max:50', Rule::unique('users')->ignore($user->id)],
            'username' => ['required', 'string', 'max:50', Rule::unique('users')->ignore($user->id)],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:6'],
            'division_id' => ['nullable', 'exists:divisions,id'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'position_id' => ['nullable', 'exists:positions,id'],
            'phone' => ['nullable', 'string', 'max:25'],
            'is_active' => ['nullable', 'boolean'],
            'roles' => ['nullable', 'array'],
        ]);

        $updateData = [
            'name' => $validated['name'],
            'employee_id' => strtoupper(trim($validated['employee_id'])),
            'username' => strtolower(trim($validated['username'])),
            'email' => strtolower(trim($validated['email'])),
            'division_id' => $validated['division_id'] ?: null,
            'department_id' => $validated['department_id'] ?: null,
            'position_id' => $validated['position_id'] ?: null,
            'phone' => $validated['phone'] ?: null,
            'is_active' => $request->boolean('is_active', true),
        ];

        if (!empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $user->update($updateData);

        if (isset($validated['roles'])) {
            $user->syncRoles($validated['roles']);
        }

        AuditLog::log(
            action: 'UPDATE_USER',
            notes: "Memperbarui data akun pegawai: {$user->name} ({$user->employee_id}).",
            auditable: $user
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Data pegawai '{$user->name}' berhasil diperbarui.");
    }

    public function toggleStatus(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $user->is_active = !$user->is_active;
        $user->save();

        $statusText = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';

        AuditLog::log(
            action: 'TOGGLE_USER_STATUS',
            notes: "Status akun {$user->name} {$statusText}.",
            auditable: $user
        );

        return back()->with('success', "Akun '{$user->name}' berhasil {$statusText}.");
    }
}
