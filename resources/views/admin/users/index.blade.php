@extends('layouts.app', ['breadcrumb' => 'Master Pegawai & Pengguna'])

@section('content')
<div class="space-y-6">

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
           class="px-5 py-2.5 bg-[#0f2b48] hover:bg-[#1a3c63] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center space-x-2">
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
                       class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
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
                    <a href="{{ route('admin.users.index') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 font-semibold rounded-xl">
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
                        <td class="py-3 px-4">
                            @foreach($u->roles as $r)
                                <span class="inline-block px-2 py-0.5 rounded text-[9px] font-bold 
                                    @if($r->name === 'Super Administrator') bg-purple-100 text-purple-700
                                    @elseif($r->name === 'Administrator') bg-blue-100 text-blue-700
                                    @elseif($r->name === 'Verifier') bg-amber-100 text-amber-800
                                    @else bg-slate-100 text-slate-700 @endif">
                                    {{ $r->name }}
                                </span>
                            @endforeach
                        </td>
                        <td class="py-3 px-4">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $u->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                {{ $u->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="py-3 px-4 text-right space-x-1.5">
                            <a href="{{ route('admin.users.edit', $u->id) }}" class="text-blue-600 hover:text-blue-800 font-bold">
                                Edit
                            </a>
                            <form action="{{ route('admin.users.toggle', $u->id) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="text-slate-400 hover:text-slate-700 text-[11px] underline">
                                    {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </form>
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

</div>
@endsection
