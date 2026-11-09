<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class MasterRoleController extends Controller
{
    public function index(): View
    {
        $roles = Role::with('permissions')->withCount('users')->get();
        $permissions = Permission::all();

        return view('admin.roles.index', compact('roles', 'permissions'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:roles,name'],
            'permissions' => ['nullable', 'array'],
        ]);

        $role = Role::create([
            'name' => $request->input('name'),
            'guard_name' => 'web',
        ]);

        if ($request->has('permissions')) {
            $role->syncPermissions($request->input('permissions'));
        }

        AuditLog::log(action: 'CREATE_ROLE', notes: "Membuat role baru: {$role->name}.");

        return back()->with('success', "Role '{$role->name}' berhasil dibuat.");
    }

    public function updatePermissions(Request $request, Role $role): RedirectResponse
    {
        if ($role->name === 'Super Administrator') {
            return back()->with('error', 'Hak akses Super Administrator tidak dapat dikurangi.');
        }

        $permissions = $request->input('permissions', []);
        $role->syncPermissions($permissions);

        AuditLog::log(action: 'UPDATE_ROLE_PERMISSIONS', notes: "Memperbarui permissions untuk role {$role->name}.");

        return back()->with('success', "Hak akses role '{$role->name}' berhasil diperbarui.");
    }
}
