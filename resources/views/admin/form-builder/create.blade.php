@extends('layouts.app', ['breadcrumb' => 'Tambah Jenis Formulir'])

@section('content')
<div class="max-w-2xl mx-auto space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Tambah Jenis Formulir Baru</h1>
            <p class="text-xs text-slate-500 mt-1">Definisikan kode formulir, kategori, dan prefix penomoran resmi.</p>
        </div>
        <a href="{{ route('admin.forms.index') }}" class="px-4 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
            &larr; Batal
        </a>
    </div>

    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs">
        <form action="{{ route('admin.forms.store') }}" method="POST" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Formulir (Singkat) <span class="text-rose-500">*</span></label>
                    <input type="text" name="code" value="{{ old('code') }}" required placeholder="Contoh: FPB, FPD, FPP"
                           class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36] uppercase font-mono">
                    <span class="text-[10px] text-slate-400">Harus unik, huruf kapital.</span>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">ID Formulir Resmi</label>
                    <input type="text" name="form_identifier" value="{{ old('form_identifier') }}" placeholder="Contoh: FORM-CUTI-HC-001"
                           class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36] uppercase font-mono">
                    <span class="text-[10px] text-slate-400">Format: FORM-(NAMA)-HC-(ID)</span>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Prefix Nomor Dokumen <span class="text-rose-500">*</span></label>
                    <input type="text" name="document_number_prefix" value="{{ old('document_number_prefix') }}" required placeholder="Contoh: SLI/FPB, SLI/FPD"
                           class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36] uppercase font-mono">
                    <span class="text-[10px] text-slate-400">Format: {PREFIX}/YYYYMM/0001</span>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap Formulir <span class="text-rose-500">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: Form Permintaan Pembelian Aset"
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Kategori Formulir <span class="text-rose-500">*</span></label>
                <input type="text" name="category" value="{{ old('category', 'Operasional') }}" required placeholder="Contoh: Keuangan, Logistik & Gudang, SDM, Umum"
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Deskripsi / Petunjuk Pengisian Formulir</label>
                <textarea name="description" rows="3" placeholder="Jelaskan fungsi formulir dan peruntukannya..."
                          class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">{{ old('description') }}</textarea>
            </div>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-end space-x-3">
                <a href="{{ route('admin.forms.index') }}" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 text-xs font-semibold rounded-xl">
                    Batal
                </a>
                <button type="submit" class="px-6 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-md transition">
                    Simpan & Lanjutkan ke Form Builder &rarr;
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
