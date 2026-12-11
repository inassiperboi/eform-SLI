@extends('layouts.app', ['breadcrumb' => 'Master Jabatan & Leveling'])

@section('content')
<div class="space-y-6" x-data="{ addModal: false }">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800">
                    Master Struktur Organisasi
                </span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Master Jabatan & Leveling Organisasi</h1>
            <p class="text-xs text-slate-500 mt-1">Level jabatan menentukan hierarki wewenang persetujuan (Level 5: General Manager, Level 6: Human Capital Manager).</p>
        </div>

        <button @click="addModal = true" class="px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center space-x-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            <span>Tambah Jabatan Baru</span>
        </button>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                <tr>
                    <th class="py-3.5 px-4">Kode Jabatan</th>
                    <th class="py-3.5 px-4">Nama Jabatan</th>
                    <th class="py-3.5 px-4 text-center">Tingkat Level</th>
                    <th class="py-3.5 px-4 text-center">Pegawai Pemegang</th>
                    <th class="py-3.5 px-4">Status</th>
                    <th class="py-3.5 px-4 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($positions as $pos)
                <tr class="hover:bg-slate-50/70 transition">
                    <td class="py-3 px-4 font-mono font-bold text-blue-700">
                        {{ $pos->code }}
                    </td>
                    <td class="py-3 px-4 font-bold text-slate-900">
                        {{ $pos->name }}
                    </td>
                    <td class="py-3 px-4 text-center">
                        <span class="px-2 py-0.5 rounded font-mono font-bold 
                            @if($pos->level >= 6) bg-purple-100 text-purple-800
                            @elseif($pos->level == 5) bg-blue-100 text-blue-800
                            @elseif($pos->level >= 3) bg-amber-100 text-amber-800
                            @else bg-[#f7f5ef] text-slate-700 @endif">
                            Level {{ $pos->level }}
                        </span>
                    </td>
                    <td class="py-3 px-4 text-center font-bold text-slate-700">
                        {{ $pos->users_count }} orang
                    </td>
                    <td class="py-3 px-4">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $pos->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                            {{ $pos->is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </td>
                    <td class="py-3 px-4 text-right">
                        <form action="{{ route('admin.positions.toggle', $pos->id) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="text-slate-400 hover:text-slate-700 text-[11px] underline">
                                {{ $pos->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <div class="px-4 py-3 border-t border-slate-200">
            {{ $positions->links() }}
        </div>
    </div>

    <!-- MODAL: Tambah Jabatan -->
    <div x-show="addModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" x-cloak>
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4" @click.away="addModal = false">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Tambah Jabatan Baru</h3>
                <button @click="addModal = false" class="text-slate-400 hover:text-slate-700 font-bold">&times;</button>
            </div>

            <form action="{{ route('admin.positions.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Kode Jabatan <span class="text-rose-500">*</span></label>
                    <input type="text" name="code" required placeholder="Contoh: POS-MGR, POS-SPV"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono uppercase focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nama Jabatan <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" required placeholder="Contoh: Manager Operasional"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Level Hierarki (1 - 7) <span class="text-rose-500">*</span></label>
                    <input type="number" name="level" required min="1" max="10" value="1"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <span class="text-[10px] text-slate-400">1: Staff, 2: Supervisor, 3: Asst Mgr, 4: Mgr, 5: General Manager, 6: Human Capital Manager, 7: Direktur</span>
                </div>

                <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-200">
                    <button type="button" @click="addModal = false" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs">
                        Simpan Jabatan
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
