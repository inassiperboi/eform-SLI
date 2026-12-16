<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Division;
use App\Models\FormMenu;
use App\Models\Position;
use App\Models\User;
use App\Services\FormDelegationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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

        $query = User::with([
            'division',
            'department',
            'position',
            'roles',
            'manager.position',
            'approverLevel2.position',
            'approverLevel3.position',
        ])->withCount(['submissions', 'activeFormDelegations']);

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
        $approverCandidates = $this->getApproverCandidates();
        $defaultLevel3Id = $this->resolveDefaultLevel3Id();
        $delegatableEmployees = $this->getDelegatableEmployees();
        $formMenus = FormMenu::getOrderedCatalog();

        return view('admin.users.create', compact(
            'divisions',
            'departments',
            'positions',
            'roles',
            'approverCandidates',
            'defaultLevel3Id',
            'delegatableEmployees',
            'formMenus'
        ));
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
            'manager_id' => ['nullable', 'integer', 'exists:users,id'],
            'approver_level2_id' => ['nullable', 'integer', 'exists:users,id'],
            'approver_level3_id' => ['nullable', 'integer', 'exists:users,id'],
            'phone' => ['nullable', 'string', 'max:25'],
            'has_hc_access' => ['nullable', 'boolean'],
            'has_policy_access' => ['nullable', 'boolean'],
            'has_document_delete_access' => ['nullable', 'boolean'],
            'roles' => ['nullable', 'array'],
        ]);

        $managerId = !empty($validated['manager_id']) ? (int) $validated['manager_id'] : null;
        $level2Id = !empty($validated['approver_level2_id']) ? (int) $validated['approver_level2_id'] : null;
        $level3Id = !empty($validated['approver_level3_id']) ? (int) $validated['approver_level3_id'] : null;

        $user = User::create([
            'name' => $validated['name'],
            'employee_id' => strtoupper(trim($validated['employee_id'])),
            'username' => strtolower(trim($validated['username'])),
            'email' => strtolower(trim($validated['email'])),
            'password' => $validated['password'],
            'division_id' => !empty($validated['division_id']) ? $validated['division_id'] : null,
            'department_id' => !empty($validated['department_id']) ? $validated['department_id'] : null,
            'position_id' => !empty($validated['position_id']) ? $validated['position_id'] : null,
            'manager_id' => $managerId,
            'approver_level2_id' => $level2Id,
            'skip_level2_approval' => $level2Id === null,
            'approver_level3_id' => $level3Id,
            'skip_level3_approval' => $level3Id === null,
            'phone' => !empty($validated['phone']) ? $validated['phone'] : null,
            'is_active' => true,
            'has_hc_access' => $request->boolean('has_hc_access'),
            'has_policy_access' => $request->boolean('has_policy_access'),
            'has_document_delete_access' => $request->boolean('has_document_delete_access'),
        ]);

        if (!empty($validated['roles'])) {
            $user->syncRoles($validated['roles']);
        } else {
            $user->assignRole('Employee');
        }

        if ($request->boolean('delegations_present')) {
            app(FormDelegationService::class)->syncUserDelegations(
                $user,
                (array) $request->input('delegations', []),
                auth()->user()
            );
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
        $approverCandidates = $this->getApproverCandidates($user->id);
        $delegatableEmployees = $this->getDelegatableEmployees($user->id);
        $formMenus = FormMenu::getOrderedCatalog();
        $existingDelegations = $user->formDelegations()
            ->with(['representedEmployee.position', 'formMenu'])
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get();

        return view('admin.users.edit', compact(
            'user',
            'divisions',
            'departments',
            'positions',
            'roles',
            'approverCandidates',
            'delegatableEmployees',
            'formMenus',
            'existingDelegations'
        ));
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
            'manager_id' => ['nullable', 'integer', 'exists:users,id', Rule::notIn([$user->id])],
            'approver_level2_id' => ['nullable', 'integer', 'exists:users,id', Rule::notIn([$user->id])],
            'approver_level3_id' => ['nullable', 'integer', 'exists:users,id', Rule::notIn([$user->id])],
            'phone' => ['nullable', 'string', 'max:25'],
            'is_active' => ['nullable', 'boolean'],
            'has_hc_access' => ['nullable', 'boolean'],
            'has_policy_access' => ['nullable', 'boolean'],
            'has_document_delete_access' => ['nullable', 'boolean'],
            'roles' => ['nullable', 'array'],
        ], [
            'manager_id.not_in' => 'Pegawai tidak dapat memilih dirinya sendiri sebagai Manager.',
            'approver_level2_id.not_in' => 'Pegawai tidak dapat memilih dirinya sendiri sebagai Approval Level 2.',
            'approver_level3_id.not_in' => 'Pegawai tidak dapat memilih dirinya sendiri sebagai Approval Level 3.',
        ]);

        $updateData = [
            'name' => $validated['name'],
            'employee_id' => strtoupper(trim($validated['employee_id'])),
            'username' => strtolower(trim($validated['username'])),
            'email' => strtolower(trim($validated['email'])),
            'division_id' => !empty($validated['division_id']) ? $validated['division_id'] : null,
            'department_id' => !empty($validated['department_id']) ? $validated['department_id'] : null,
            'position_id' => !empty($validated['position_id']) ? $validated['position_id'] : null,
            'phone' => !empty($validated['phone']) ? $validated['phone'] : null,
            'is_active' => $request->boolean('is_active', true),
            'has_hc_access' => $request->boolean('has_hc_access'),
            'has_policy_access' => $request->boolean('has_policy_access'),
            'has_document_delete_access' => $request->boolean('has_document_delete_access'),
        ];

        if ($request->exists('manager_id')) {
            $updateData['manager_id'] = !empty($validated['manager_id']) ? (int) $validated['manager_id'] : null;
        }

        if ($request->exists('approver_level2_id')) {
            $managerId = !empty($validated['manager_id']) ? (int) $validated['manager_id'] : null;
        $level2Id = !empty($validated['approver_level2_id']) ? (int) $validated['approver_level2_id'] : null;
            $updateData['approver_level2_id'] = $level2Id;
            $updateData['skip_level2_approval'] = $level2Id === null;
        }

        if ($request->exists('approver_level3_id')) {
            $level3Id = !empty($validated['approver_level3_id']) ? (int) $validated['approver_level3_id'] : null;
            $updateData['approver_level3_id'] = $level3Id;
            $updateData['skip_level3_approval'] = $level3Id === null;
        }

        if (!empty($validated['password'])) {
            $updateData['password'] = $validated['password'];
        }

        $user->update($updateData);

        if (isset($validated['roles'])) {
            $user->syncRoles($validated['roles']);
        }

        if ($request->boolean('delegations_present')) {
            app(FormDelegationService::class)->syncUserDelegations(
                $user,
                (array) $request->input('delegations', []),
                auth()->user()
            );
        }

        AuditLog::log(
            action: 'UPDATE_USER',
            notes: "Memperbarui data akun pegawai: {$user->name} ({$user->employee_id}).",
            auditable: $user
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Data pegawai '{$user->name}' berhasil diperbarui.");
    }

    /**
     * Fetch active candidate users ordered by seniority/position level descending.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    protected function getApproverCandidates(?int $excludeUserId = null): \Illuminate\Support\Collection
    {
        $query = User::with(['position', 'division'])
            ->where('is_active', true);

        if ($excludeUserId !== null) {
            $query->where('id', '!=', $excludeUserId);
        }

        return $query->get()
            ->sortBy([
                fn (User $u): int => -((int) ($u->position?->level ?? 0)),
                fn (User $u): string => strtolower($u->name),
            ])
            ->values();
    }

    /**
     * Fetch active employees eligible as Atas Nama targets for delegation.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    protected function getDelegatableEmployees(?int $excludeUserId = null): \Illuminate\Support\Collection
    {
        $query = User::with(['position', 'division'])
            ->where('is_active', true)
            ->orderBy('name');

        if ($excludeUserId !== null) {
            $query->where('id', '!=', $excludeUserId);
        }

        return $query->get();
    }

    /**
     * Resolve default active Human Capital Manager ID for new employee creation form.
     */
    protected function resolveDefaultLevel3Id(): ?int
    {
        $hcm = User::where('is_active', true)
            ->where(function ($q) {
                $q->where('employee_id', '301031')
                    ->orWhere('username', 'imelda.i')
                    ->orWhere('name', 'like', '%IMELDA INGKIRIWANG%');
            })->first();

        if ($hcm) {
            return $hcm->id;
        }

        $hrFallback = User::where('is_active', true)
            ->whereHas('position', function ($q) {
                $q->where('name', 'like', '%HR Manager%')
                    ->orWhere('name', 'like', '%Human Capital Manager%');
            })->first();

        return $hrFallback?->id;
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

    /**
     * Permanently delete an employee/user account and clean up related references safely.
     */
    public function destroy(User $user): RedirectResponse
    {
        /** @var User|null $actor */
        $actor = auth()->user();

        if ($actor && $user->id === $actor->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri yang sedang digunakan.');
        }

        if ($user->isSuperAdmin()) {
            if ($actor && !$actor->isSuperAdmin()) {
                return back()->with('error', 'Hanya Super Administrator yang berwenang menghapus akun Super Administrator.');
            }

            if (User::role('Super Administrator')->count() <= 1) {
                return back()->with('error', 'Tidak dapat menghapus satu-satunya akun Super Administrator di sistem.');
            }
        }

        $deletedSnapshot = [
            'id' => $user->id,
            'name' => $user->name,
            'employee_id' => $user->employee_id,
            'username' => $user->username,
            'email' => $user->email,
        ];

        DB::transaction(function () use ($user): void {
            // Clear approver references on subordinate accounts
            User::where('manager_id', $user->id)->update(['manager_id' => null]);
            User::where('approver_level2_id', $user->id)->update(['approver_level2_id' => null]);
            User::where('approver_level3_id', $user->id)->update(['approver_level3_id' => null]);

            // Remove physical attachment files for submissions owned by this user
            $submissions = $user->submissions()->with('attachments')->get();
            foreach ($submissions as $submission) {
                foreach ($submission->attachments as $attachment) {
                    if ($attachment->file_path && Storage::disk('public')->exists($attachment->file_path)) {
                        Storage::disk('public')->delete($attachment->file_path);
                    }
                }
            }

            // Clear active sessions and Spatie role/permission assignments
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->syncRoles([]);
            $user->syncPermissions([]);

            $user->delete();
        });

        AuditLog::log(
            action: 'DELETE_USER',
            notes: "Menghapus permanen akun pegawai: {$deletedSnapshot['name']} ({$deletedSnapshot['employee_id']} / {$deletedSnapshot['username']}).",
            oldValues: $deletedSnapshot
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Akun pegawai '{$deletedSnapshot['name']}' berhasil dihapus permanen.");
    }
}
