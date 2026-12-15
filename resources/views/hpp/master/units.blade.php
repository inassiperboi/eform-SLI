@extends('layouts.app', ['breadcrumb' => 'Master Satuan HPP 1'])

@section('content')
<div class="space-y-6" x-data="{ editingUnit: null }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-black text-slate-900">Master Satuan Harga &amp; Barang FORM HPP 1</h1>
            <p class="text-xs text-slate-500 mt-1">Kelola daftar satuan (CTN, SAK, TON, KG, PCS, M3, UNIT, atau satuan khusus proyek lainnya).</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('hpp.master.items.index') }}" class="px-3.5 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl">
                Kelola Master Item
            </a>
            <a href="{{ route('hpp.index') }}" class="px-3.5 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl">
                &larr; Daftar HPP 1
            </a>
        </div>
    </div>

    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4 text-xs">
        <h2 class="text-xs font-bold uppercase tracking-wider text-[#007c36]">Tambah Satuan Baru</h2>
        <form method="POST" action="{{ route('hpp.master.units.store') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
            @csrf
            <div class="sm:col-span-3">
                <label class="block font-bold text-slate-700 mb-1">Kode Satuan <span class="text-rose-500">*</span></label>
                <input type="text" name="code" required value="{{ old('code') }}" placeholder="Contoh: RIT / PALLET"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-slate-50 uppercase font-mono">
            </div>
            <div class="sm:col-span-4">
                <label class="block font-bold text-slate-700 mb-1">Nama Satuan <span class="text-rose-500">*</span></label>
                <input type="text" name="name" required value="{{ old('name') }}" placeholder="Contoh: Ritase (RIT)"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-slate-50">
            </div>
            <div class="sm:col-span-3">
                <label class="block font-bold text-slate-700 mb-1">Keterangan</label>
                <input type="text" name="description" value="{{ old('description') }}" placeholder="Opsional..."
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-slate-50">
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="w-full py-2 px-4 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs">
                    + Simpan Satuan
                </button>
            </div>
        </form>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Kode Satuan</th>
                        <th class="px-4 py-3">Nama Satuan</th>
                        <th class="px-4 py-3">Keterangan</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($units as $u)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-mono font-bold text-[#007c36]">{{ $u->code }}</td>
                            <td class="px-4 py-3 font-bold text-slate-900">{{ $u->name }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $u->description ?: '-' }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $u->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $u->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                <button type="button"
                                        @click="editingUnit = {{ json_encode(['id' => $u->id, 'code' => $u->code, 'name' => $u->name, 'description' => $u->description]) }}"
                                        class="text-blue-600 hover:underline font-bold">Edit</button>
                                <form method="POST" action="{{ route('hpp.master.units.toggle', $u->id) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="text-slate-500 hover:text-slate-900 underline text-[11px]">
                                        {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-8 text-center text-slate-400">Belum ada satuan terdaftar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100">{{ $units->links() }}</div>
    </div>

    <div x-show="editingUnit" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60">
        <form method="POST" :action="'{{ url('/hpp/master/units') }}/' + (editingUnit?.id || '')" class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl text-xs" @click.away="editingUnit = null">
            @csrf
            @method('PUT')
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-sm font-bold text-slate-900">Edit Master Satuan</h3>
                <button type="button" @click="editingUnit = null" class="text-slate-400 font-bold text-lg">&times;</button>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Satuan *</label>
                    <input type="text" name="code" required x-model="editingUnit.code" class="w-full px-3 py-2 border border-slate-300 rounded-xl font-mono uppercase">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Satuan *</label>
                    <input type="text" name="name" required x-model="editingUnit.name" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Keterangan</label>
                    <input type="text" name="description" x-model="editingUnit.description" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="editingUnit = null" class="px-4 py-2 bg-slate-100 rounded-xl font-bold">Batal</button>
                <button type="submit" class="px-4 py-2 bg-[#007c36] text-white rounded-xl font-bold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
@endsection
