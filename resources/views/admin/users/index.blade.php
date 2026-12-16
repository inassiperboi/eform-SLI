@extends('layouts.app', ['breadcrumb' => 'Master Pegawai & Pengguna'])

@section('content')
<div class="space-y-6"
     x-data="{
         deleteModalOpen: false,
         deleteAction: '',
         deleteUserName: '',
         deleteEmployeeId: '',
         deleteUsername: '',
         deleteSubmissionsCount: 0,
         openDeleteModal(action, name, employeeId, username, submissionsCount) {
             this.deleteAction = action;
             this.deleteUserName = name;
             this.deleteEmployeeId = employeeId;
             this.deleteUsername = username;
             this.deleteSubmissionsCount = submissionsCount;
             this.deleteModalOpen = true;
         }
     }">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800">
                    Master Data
                </span>
                <span class="text-xs text-slate-400">Struktur Organisasi & Karyawan</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Master Pegawai & Akun Pengguna</h1>
            <p class="text-xs text-slate-500 mt-1">Kelola data karyawan PT Sarana Logistik Indonesia, penempatan jabatan, divisi, dan hak akses.</p>
        </div>

        <a href="{{ route('admin.users.create') }}" 
           class="px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center space-x-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path></svg>
            <span>Tambah Pegawai Baru</span>
        </a>
    </div>

    <!-- Search & Filter -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('admin.users.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 text-xs">
            <div class="sm:col-span-5">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari nama pegawai, NIP, username, atau email..." 
                       class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <div class="sm:col-span-3">
                <select name="division_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                    <option value="">-- Semua Divisi --</option>
                    @foreach($divisions as $div)
                        <option value="{{ $div->id }}" {{ request('division_id') == $div->id ? 'selected' : '' }}>{{ $div->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <select name="position_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                    <option value="">-- Semua Jabatan --</option>
                    @foreach($positions as $pos)
                        <option value="{{ $pos->id }}" {{ request('position_id') == $pos->id ? 'selected' : '' }}>{{ $pos->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2 flex items-center space-x-2">
                <button type="submit" class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-xl">
                    Filter
                </button>
                @if($search || request('division_id') || request('position_id'))
                    <a href="{{ route('admin.users.index') }}" class="px-3 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-600 font-semibold rounded-xl">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Users Table -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="py-3.5 px-4">Nama Pegawai & NIP</th>
                        <th class="py-3.5 px-4">Username & Email</th>
                        <th class="py-3.5 px-4">Password</th>
                        <th class="py-3.5 px-4">Divisi & Departemen</th>
                        <th class="py-3.5 px-4">Jabatan (Level)</th>
                        <th class="py-3.5 px-4">Alur Approval (Lvl 2 &amp; Lvl 3)</th>
                        <th class="py-3.5 px-4">Role Akses</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($users as $u)
                    <tr class="hover:bg-slate-50/70 transition">
                        <td class="py-3 px-4">
                            <div class="font-bold text-slate-900">{{ $u->name }}</div>
                            <div class="text-[10px] text-slate-500 font-mono">{{ $u->employee_id ?? 'N/A' }}</div>
                        </td>
                        <td class="py-3 px-4 font-mono text-[11px]">
                            <div class="text-blue-700 font-bold">{{ $u->username }}</div>
                            <div class="text-[10px] text-slate-400">{{ $u->email }}</div>
                        </td>
                        <td class="py-3 px-4 font-mono text-[11px]" x-data="{ show: false }">
                            <div class="flex items-center space-x-1.5">
                                <span class="bg-amber-50 text-amber-800 border border-amber-200 px-2 py-0.5 rounded font-mono font-semibold"
                                      x-text="show ? '{{ $u->password }}' : '••••••••'"></span>
                                <button type="button" @click="show = !show" class="text-slate-400 hover:text-slate-700 p-0.5 focus:outline-hidden" title="Lihat / Sembunyikan Password">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    </svg>
                                </button>
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            <div class="font-semibold text-slate-800">{{ $u->division?->name ?? 'Belum Ditentukan' }}</div>
                            <div class="text-[10px] text-slate-500">{{ $u->department?->name ?? '-' }}</div>
                        </td>
                        <td class="py-3 px-4">
                            <span class="font-bold text-slate-800">{{ $u->position?->name ?? 'Staff' }}</span>
                            <span class="text-[10px] text-slate-400 block font-mono">Level {{ $u->position?->level ?? 1 }}</span>
                        </td>
                        <td class="py-3 px-4 space-y-1">
                            <div class="flex items-center space-x-1 text-[10px]">
                                <span class="px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 font-mono font-bold">L2:</span>
                                @if($u->skip_level2_approval)
                                    <span class="text-slate-400 italic">Dilewati (Opsional)</span>
                                @elseif($u->approverLevel2)
                                    <span class="font-semibold text-blue-800">{{ $u->approverLevel2->name }}</span>
                                @else
                                    <span class="text-slate-500">Otomatis GM/BOD</span>
                                @endif
                            </div>
                            <div class="flex items-center space-x-1 text-[10px]">
                                <span class="px-1.5 py-0.2 rounded bg-emerald-50 text-emerald-700 font-mono font-bold">L3:</span>
                                @if($u->skip_level3_approval)
                                    <span class="text-slate-400 italic">Dilewati (Opsional)</span>
                                @elseif($u->approverLevel3)
                                    <span class="font-semibold text-[#007c36]">{{ $u->approverLevel3->name }}</span>
                                @else
                                    <span class="text-slate-500">Otomatis HR Manager</span>
                                @endif
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            @foreach($u->roles as $r)
                                <span class="inline-block px-2 py-0.5 rounded text-[9px] font-bold 
                                    @if($r->name === 'Super Administrator') bg-purple-100 text-purple-700
                                    @elseif($r->name === 'Administrator') bg-blue-100 text-blue-700
                                    @elseif($r->name === 'Verifier') bg-amber-100 text-amber-800
                                    @else bg-[#f7f5ef] text-slate-700 @endif">
                                    {{ $r->name }}
                                </span>
                            @endforeach
                            @if($u->has_hc_access)
                                <span class="inline-block px-2 py-0.5 rounded text-[9px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200 mt-1">
                                    Akses HC
                                </span>
                            @endif
                            @if($u->has_policy_access)
                                <span class="inline-block px-2 py-0.5 rounded text-[9px] font-bold bg-teal-100 text-teal-800 border border-teal-200 mt-1">
                                    Manajemen Kebijakan
                                </span>
                            @endif
                            @if($u->has_document_delete_access)
                                <span class="inline-block px-2 py-0.5 rounded text-[9px] font-bold bg-rose-100 text-rose-800 border border-rose-200 mt-1">
                                    Hapus Dokumen
                                </span>
                            @endif
                            @if(($u->active_form_delegations_count ?? 0) > 0)
                                <span class="inline-block px-2 py-0.5 rounded text-[9px] font-bold bg-indigo-100 text-indigo-800 border border-indigo-200 mt-1">
                                    Delegasi: {{ $u->active_form_delegations_count }} Form
                                </span>
                            @endif
                        </td>
                        <td class="py-3 px-4">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $u->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                {{ $u->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="py-3 px-4 text-right whitespace-nowrap">
                            <div class="inline-flex items-center space-x-2">
                                <a href="{{ route('admin.users.edit', $u->id) }}" class="text-blue-600 hover:text-blue-800 font-bold">
                                    Edit
                                </a>
                                <form action="{{ route('admin.users.toggle', $u->id) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="text-slate-400 hover:text-slate-700 text-[11px] underline">
                                        {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                                @if($u->id !== auth()->id() && (!$u->isSuperAdmin() || auth()->user()->isSuperAdmin()))
                                    <button type="button"
                                            @click="openDeleteModal('{{ route('admin.users.destroy', $u->id) }}', {{ json_encode($u->name) }}, {{ json_encode($u->employee_id ?? 'N/A') }}, {{ json_encode($u->username) }}, {{ (int) ($u->submissions_count ?? 0) }})"
                                            class="text-rose-600 hover:text-rose-800 text-[11px] font-bold">
                                        Hapus
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="px-4 py-3 border-t border-slate-200">
            {{ $users->links() }}
        </div>
    </div>

    <!-- MODAL: Konfirmasi Hapus Pegawai & Akun Pengguna -->
    <div x-show="deleteModalOpen"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs"
         x-cloak>
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4 border border-slate-200"
             @click.away="deleteModalOpen = false">
            <div class="flex items-start space-x-3 border-b border-slate-200 pb-3">
                <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <h3 class="text-base font-bold text-slate-900">Hapus Permanen Akun Pegawai</h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">Tindakan ini akan menghapus data pegawai dari Master Pegawai &amp; Akun Pengguna.</p>
                </div>
                <button type="button" @click="deleteModalOpen = false" class="text-slate-400 hover:text-slate-700 font-bold">&times;</button>
            </div>

            <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-xl text-xs space-y-1">
                <div><span class="text-slate-400">Nama Pegawai:</span> <strong class="text-slate-900" x-text="deleteUserName"></strong></div>
                <div><span class="text-slate-400">NIP / ID:</span> <span class="font-mono font-semibold text-slate-700" x-text="deleteEmployeeId"></span></div>
                <div><span class="text-slate-400">Username:</span> <span class="font-mono font-semibold text-blue-700" x-text="deleteUsername"></span></div>
            </div>

            <div x-show="deleteSubmissionsCount > 0" class="p-3 bg-amber-50 border border-amber-300 rounded-xl text-[11px] text-amber-900 leading-relaxed">
                <strong>Perhatian:</strong> Pegawai ini memiliki <strong x-text="deleteSubmissionsCount"></strong> dokumen pengajuan terkait. Menghapus akun secara permanen juga akan menghapus riwayat pengajuan milik pegawai tersebut. Jika hanya ingin mencabut akses login sambil menjaga arsip dokumen, gunakan tombol <strong>Nonaktifkan</strong>.
            </div>

            <form :action="deleteAction" method="POST" class="flex items-center justify-end space-x-3 pt-2 border-t border-slate-200 text-xs">
                @csrf
                @method('DELETE')
                <button type="button" @click="deleteModalOpen = false"
                        class="px-4 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 font-semibold rounded-xl transition">
                    Batal
                </button>
                <button type="submit"
                        class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl shadow-xs transition">
                    Ya, Hapus Permanen
                </button>
            </form>
        </div>
    </div>

</div>
@endsection
