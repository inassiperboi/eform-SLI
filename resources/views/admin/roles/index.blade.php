@extends('layouts.app', ['breadcrumb' => 'Role & Permission RBAC'])

@section('content')
<div class="space-y-6" x-data="{ addRoleModal: false }">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800">
                    Sistem Keamanan
                </span>
                <span class="text-xs text-slate-400">Role-Based Access Control (RBAC)</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Master Role & Hak Akses (Permissions)</h1>
            <p class="text-xs text-slate-500 mt-1">Kelola pembagian peran, hak akses menu, dan wewenang pengguna dalam sistem.</p>
        </div>

        <button @click="addRoleModal = true" class="px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center space-x-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            <span>Tambah Role Baru</span>
        </button>
    </div>

    <!-- Roles Grid with Permissions Matrix -->
    <div class="space-y-6">
        @foreach($roles as $role)
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-slate-200 pb-3 gap-2">
                <div class="flex items-center space-x-3">
                    <span class="w-3 h-3 rounded-full 
                        @if($role->name === 'Super Administrator') bg-purple-600
                        @elseif($role->name === 'Administrator') bg-blue-600
                        @elseif($role->name === 'Verifier') bg-amber-600
                        @else bg-slate-600 @endif"></span>
                    <div>
                        <h2 class="text-base font-bold text-slate-900">{{ $role->name }}</h2>
                        <span class="text-xs text-slate-500">{{ $role->users_count }} pegawai memiliki role ini</span>
                    </div>
                </div>

                @if($role->name === 'Super Administrator')
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-purple-100 text-purple-800 border border-purple-200">
                        Full Bypass (Seluruh Hak Akses)
                    </span>
                @endif
            </div>

            @if($role->name !== 'Super Administrator')
            <form action="{{ route('admin.roles.permissions', $role->id) }}" method="POST">
                @csrf
                <div class="space-y-3">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-600 block">Daftar Permissions Aktif:</span>
                    
                    @php $assignedPerms = $role->permissions->pluck('name')->toArray(); @endphp

                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2 text-xs">
                        @foreach($permissions as $perm)
                        <label class="flex items-center space-x-2 p-2 rounded-lg border border-slate-200 hover:bg-slate-50 cursor-pointer">
                            <input type="checkbox" name="permissions[]" value="{{ $perm->name }}"
                                   {{ in_array($perm->name, $assignedPerms) ? 'checked' : '' }}
                                   class="rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                            <span class="font-mono text-[11px] text-slate-800 truncate">{{ $perm->name }}</span>
                        </label>
                        @endforeach
                    </div>

                    <div class="pt-3 text-right">
                        <button type="submit" class="px-4 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs transition">
                            Simpan Perubahan Role {{ $role->name }}
                        </button>
                    </div>
                </div>
            </form>
            @endif
        </div>
        @endforeach
    </div>

    <!-- MODAL: Tambah Role -->
    <div x-show="addRoleModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" x-cloak>
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4" @click.away="addRoleModal = false">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Tambah Role Baru</h3>
                <button @click="addRoleModal = false" class="text-slate-400 hover:text-slate-700 font-bold">&times;</button>
            </div>

            <form action="{{ route('admin.roles.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nama Role Baru <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" required placeholder="Contoh: Auditor Internal, Supervisor Gudang"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-200">
                    <button type="button" @click="addRoleModal = false" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs">
                        Buat Role
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
