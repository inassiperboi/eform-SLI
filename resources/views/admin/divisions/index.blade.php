@extends('layouts.app', ['breadcrumb' => 'Master Divisi Perusahaan'])

@section('content')
<div class="space-y-6" x-data="{ addModal: false }">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800">
                    Master Struktur Organisasi
                </span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Master Divisi PT Sarana Logistik Indonesia</h1>
            <p class="text-xs text-slate-500 mt-1">Divisi menjadi basis penentuan otomatis General Manager (GM) dan pembatasan pemilihan pegawai.</p>
        </div>

        <button @click="addModal = true" class="px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center space-x-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            <span>Tambah Divisi Baru</span>
        </button>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                <tr>
                    <th class="py-3.5 px-4">Kode Divisi</th>
                    <th class="py-3.5 px-4">Nama Divisi</th>
                    <th class="py-3.5 px-4">Deskripsi Peran</th>
                    <th class="py-3.5 px-4 text-center">Departemen</th>
                    <th class="py-3.5 px-4 text-center">Pegawai Terdaftar</th>
                    <th class="py-3.5 px-4">Status</th>
                    <th class="py-3.5 px-4 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($divisions as $div)
                <tr class="hover:bg-slate-50/70 transition">
                    <td class="py-3 px-4 font-mono font-bold text-blue-700">
                        {{ $div->code }}
                    </td>
                    <td class="py-3 px-4 font-bold text-slate-900">
                        {{ $div->name }}
                    </td>
                    <td class="py-3 px-4 text-slate-500">
                        {{ $div->description ?: '-' }}
                    </td>
                    <td class="py-3 px-4 text-center font-bold text-slate-700">
                        {{ $div->departments_count }}
                    </td>
                    <td class="py-3 px-4 text-center font-bold text-slate-700">
                        {{ $div->users_count }}
                    </td>
                    <td class="py-3 px-4">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $div->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                            {{ $div->is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </td>
                    <td class="py-3 px-4 text-right">
                        <form action="{{ route('admin.divisions.toggle', $div->id) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="text-slate-400 hover:text-slate-700 text-[11px] underline">
                                {{ $div->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <div class="px-4 py-3 border-t border-slate-200">
            {{ $divisions->links() }}
        </div>
    </div>

    <!-- MODAL: Tambah Divisi -->
    <div x-show="addModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" x-cloak>
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4" @click.away="addModal = false">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Tambah Divisi Baru</h3>
                <button @click="addModal = false" class="text-slate-400 hover:text-slate-700 font-bold">&times;</button>
            </div>

            <form action="{{ route('admin.divisions.store') }}" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Kode Divisi <span class="text-rose-500">*</span></label>
                    <input type="text" name="code" required placeholder="Contoh: DIV-FIN, DIV-LOG"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono uppercase focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nama Divisi <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" required placeholder="Contoh: Divisi Keuangan & Akuntansi"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Deskripsi Peran</label>
                    <textarea name="description" rows="2" placeholder="Fungsi dan tanggung jawab divisi..."
                              class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]"></textarea>
                </div>

                <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-200">
                    <button type="button" @click="addModal = false" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs">
                        Simpan Divisi
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
