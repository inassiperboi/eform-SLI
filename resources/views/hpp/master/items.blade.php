@extends('layouts.app', ['breadcrumb' => 'Master Item HPP 1'])

@section('content')
<div class="space-y-6" x-data="{ editingItem: null }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-black text-slate-900">Master Item / Master Barang FORM HPP 1</h1>
            <p class="text-xs text-slate-500 mt-1">Seragamkan penamaan barang pada HPP 1. Dokumen lama tidak akan berubah apabila master diperbarui atau dinonaktifkan.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('hpp.master.units.index') }}" class="px-3.5 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl">
                Kelola Master Satuan
            </a>
            <a href="{{ route('hpp.index') }}" class="px-3.5 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl">
                &larr; Daftar HPP 1
            </a>
        </div>
    </div>

    <!-- Form Tambah Item -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4 text-xs">
        <h2 class="text-xs font-bold uppercase tracking-wider text-[#007c36]">Tambah Item Baru</h2>
        <form method="POST" action="{{ route('hpp.master.items.store') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
            @csrf
            <div class="sm:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Kode Item</label>
                <input type="text" name="code" value="{{ old('code') }}" placeholder="Otomatis / ITM-001"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-slate-50 uppercase font-mono">
            </div>
            <div class="sm:col-span-4">
                <label class="block font-bold text-slate-700 mb-1">Nama Item <span class="text-rose-500">*</span></label>
                <input type="text" name="name" required value="{{ old('name') }}" placeholder="Contoh: Semen Portland 40 Kg"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-slate-50">
            </div>
            <div class="sm:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Kategori</label>
                <input type="text" name="category" value="{{ old('category', 'Material') }}" placeholder="Material / Logistik"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-slate-50">
            </div>
            <div class="sm:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Satuan Standar</label>
                <select name="default_unit_id" class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-slate-50">
                    @foreach($units as $u)
                        <option value="{{ $u->id }}">{{ $u->code }} &mdash; {{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="w-full py-2 px-4 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs">
                    + Simpan Item
                </button>
            </div>
            <div class="sm:col-span-12">
                <label class="block font-bold text-slate-700 mb-1.5">Satuan Tersedia untuk Item Ini (Bisa Pilih Beberapa Satuan)</label>
                <div class="flex flex-wrap gap-2">
                    @foreach($units as $u)
                        <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-emerald-50 cursor-pointer">
                            <input type="checkbox" name="unit_ids[]" value="{{ $u->id }}" class="rounded border-slate-300 text-[#007c36]">
                            <span class="font-mono font-bold text-slate-800">{{ $u->code }}</span>
                            <span class="text-slate-500">({{ $u->name }})</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="sm:col-span-12">
                <input type="text" name="description" value="{{ old('description') }}" placeholder="Deskripsi singkat barang (opsional)..."
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-slate-50">
            </div>
        </form>
    </div>

    <!-- Search & List -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <form method="GET" action="{{ route('hpp.master.items.index') }}" class="p-4 border-b border-slate-100 flex flex-wrap gap-2 text-xs">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari kode, nama item, atau kategori..."
                   class="flex-1 min-w-[220px] px-3 py-2 border border-slate-300 rounded-xl bg-slate-50">
            <button type="submit" class="px-4 py-2 bg-slate-800 text-white font-bold rounded-xl">Cari</button>
            @if($search)
                <a href="{{ route('hpp.master.items.index') }}" class="px-3 py-2 bg-slate-100 text-slate-700 font-semibold rounded-xl">Reset</a>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Kode Item</th>
                        <th class="px-4 py-3">Nama Item</th>
                        <th class="px-4 py-3">Kategori</th>
                        <th class="px-4 py-3">Satuan Standar</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($items as $item)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-mono font-bold text-slate-900">{{ $item->code }}</td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $item->name }}</div>
                                @if($item->description)
                                    <div class="text-[10px] text-slate-500">{{ $item->description }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-700">{{ $item->category }}</td>
                            <td class="px-4 py-3">
                                <div class="font-mono font-bold text-[#007c36]">{{ $item->standard_unit }} <span class="text-[9px] font-normal text-slate-400">(Default)</span></div>
                                @php
                                    $extraUnitCodes = $item->units->pluck('code')->map(fn ($c) => strtoupper((string) $c))->reject(fn ($c) => $c === strtoupper((string) $item->standard_unit))->values();
                                @endphp
                                @if($extraUnitCodes->isNotEmpty())
                                    <div class="flex flex-wrap gap-1 mt-1">
                                        @foreach($extraUnitCodes as $eCode)
                                            <span class="px-1.5 py-0.2 rounded bg-slate-100 border border-slate-200 text-[9px] font-mono font-bold text-slate-700">{{ $eCode }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $item->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $item->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                @php
                                    $editUnitIds = $item->units->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                                    if ($item->default_unit_id && !in_array((int) $item->default_unit_id, $editUnitIds, true)) {
                                        $editUnitIds[] = (int) $item->default_unit_id;
                                    }
                                @endphp
                                <button type="button"
                                        @click="editingItem = {{ json_encode(['id' => $item->id, 'code' => $item->code, 'name' => $item->name, 'category' => $item->category, 'description' => $item->description, 'default_unit_id' => $item->default_unit_id, 'standard_unit' => $item->standard_unit, 'unit_ids' => $editUnitIds]) }}"
                                        class="text-blue-600 hover:underline font-bold">Edit</button>
                                <form method="POST" action="{{ route('hpp.master.items.toggle', $item->id) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="text-slate-500 hover:text-slate-900 underline text-[11px]">
                                        {{ $item->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-slate-400">Belum ada data Master Item.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100">{{ $items->links() }}</div>
    </div>

    <!-- Modal Edit Item -->
    <div x-show="editingItem" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60">
        <form method="POST" :action="'{{ url('/hpp/master/items') }}/' + (editingItem?.id || '')" class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 shadow-2xl text-xs" @click.away="editingItem = null">
            @csrf
            @method('PUT')
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-sm font-bold text-slate-900">Edit Master Item</h3>
                <button type="button" @click="editingItem = null" class="text-slate-400 font-bold text-lg">&times;</button>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Item *</label>
                    <input type="text" name="code" required x-model="editingItem.code" class="w-full px-3 py-2 border border-slate-300 rounded-xl font-mono uppercase">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kategori</label>
                    <input type="text" name="category" x-model="editingItem.category" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div class="col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">Nama Item *</label>
                    <input type="text" name="name" required x-model="editingItem.name" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div class="col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">Satuan Standar (Default)</label>
                    <select name="default_unit_id" x-model="editingItem.default_unit_id" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                        @foreach($units as $u)
                            <option value="{{ $u->id }}">{{ $u->code }} &mdash; {{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-span-2">
                    <label class="block font-bold text-slate-700 mb-1.5">Satuan Tersedia (Bisa Pilih Beberapa Satuan)</label>
                    <div class="flex flex-wrap gap-2">
                        @foreach($units as $u)
                            <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-emerald-50 cursor-pointer">
                                <input type="checkbox" name="unit_ids[]" value="{{ $u->id }}"
                                       :checked="(editingItem?.unit_ids || []).map(Number).includes({{ (int) $u->id }})"
                                       class="rounded border-slate-300 text-[#007c36]">
                                <span class="font-mono font-bold text-slate-800">{{ $u->code }}</span>
                                <span class="text-slate-500">({{ $u->name }})</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="col-span-2">
                    <label class="block font-bold text-slate-700 mb-1">Deskripsi</label>
                    <textarea name="description" rows="2" x-model="editingItem.description" class="w-full px-3 py-2 border border-slate-300 rounded-xl"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="editingItem = null" class="px-4 py-2 bg-slate-100 rounded-xl font-bold">Batal</button>
                <button type="submit" class="px-4 py-2 bg-[#007c36] text-white rounded-xl font-bold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
@endsection
