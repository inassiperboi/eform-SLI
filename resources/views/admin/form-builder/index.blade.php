@extends('layouts.app', ['breadcrumb' => 'Master Formulir & Dynamic Form Builder'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800">
                    Administrator
                </span>
                <span class="text-xs text-slate-400">Master Data Driven Engine</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Master Formulir & Form Builder</h1>
            <p class="text-xs text-slate-500 mt-1">Kelola seluruh jenis formulir dinamis, aktif/nonaktifkan formulir, atau hapus formulir yang sudah tidak terpakai.</p>
        </div>

        <a href="{{ route('admin.forms.create') }}" 
           class="px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center justify-center space-x-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            <span>Tambah Jenis Formulir Baru</span>
        </a>
    </div>

    <!-- Search Bar -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('admin.forms.index') }}" class="flex items-center space-x-3">
            <div class="flex-1">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari nama formulir, ID FORM-..., kode, atau kategori..." 
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-xl">
                Cari
            </button>
            @if($search)
                <a href="{{ route('admin.forms.index') }}" class="px-3 py-2 bg-[#f7f5ef] text-slate-600 text-xs font-semibold rounded-xl">
                    Reset
                </a>
            @endif
        </form>
    </div>

    <!-- Forms Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach($formTypes as $ft)
        <div class="rounded-2xl p-6 border shadow-xs transition flex flex-col justify-between group {{ $ft->is_active ? 'bg-white border-slate-200 hover:border-[#007c36] hover:shadow-md' : 'bg-slate-50/80 border-slate-300 opacity-85' }}">
            <div>
                <div class="flex items-start justify-between gap-2 mb-3">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800 border border-purple-200 font-mono">
                            {{ $ft->code }} &bull; v{{ $ft->version }}
                        </span>
                        @if($ft->is_active)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                Aktif
                            </span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                Nonaktif
                            </span>
                        @endif
                    </div>
                </div>

                @if($ft->form_identifier)
                    <div class="inline-block mb-1.5 px-2 py-0.5 rounded bg-[#f7f5ef] border border-[#ded8cb] text-[10px] font-mono font-bold text-[#007c36]">
                        {{ $ft->form_identifier }}
                    </div>
                @endif

                <h3 class="text-base font-bold text-slate-900 group-hover:text-[#007c36] transition">{{ $ft->name }}</h3>
                <div class="flex items-center justify-between text-[11px] mt-0.5">
                    <span class="text-blue-600 font-semibold">{{ $ft->category }}</span>
                    <span class="font-mono text-slate-400">Prefix: {{ $ft->document_number_prefix }}</span>
                </div>
                <p class="text-xs text-slate-500 mt-2 line-clamp-2 leading-relaxed">
                    {{ $ft->description ?: 'Formulir internal PT Sarana Logistik Indonesia.' }}
                </p>
            </div>

            <div class="mt-6 pt-4 border-t border-slate-200/70 space-y-3">
                <div class="flex items-center justify-between text-xs text-slate-500">
                    <span><b>{{ $ft->fields_count }}</b> fields konfigurasi</span>
                    <span><b>{{ $ft->submissions_count }}</b> kali diajukan</span>
                </div>

                <div class="grid grid-cols-2 gap-2 pt-1">
                    <a href="{{ route('admin.forms.builder', $ft->id) }}" 
                       class="py-2 px-3 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl text-center shadow-xs transition">
                        Form Builder
                    </a>
                    <a href="{{ route('admin.forms.preview', $ft->id) }}" target="_blank"
                       class="py-2 px-3 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl text-center transition border border-[#ded8cb]">
                        Live Preview
                    </a>
                </div>

                <!-- Toggle Active / Delete Unused Form -->
                <div class="grid grid-cols-2 gap-2 pt-1 border-t border-slate-100">
                    <form action="{{ route('admin.forms.toggle', $ft->id) }}" method="POST">
                        @csrf
                        <button type="submit" 
                                class="w-full py-1.5 px-2.5 text-[11px] font-semibold rounded-lg border transition {{ $ft->is_active ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border-emerald-200' }}">
                            {{ $ft->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                        </button>
                    </form>

                    @php
                        $confirmMsg = $ft->submissions_count > 0
                            ? "PERHATIAN: Formulir '{$ft->name}' sudah memiliki {$ft->submissions_count} riwayat pengajuan. Jika tidak ingin digunakan lagi, disarankan menggunakan tombol Nonaktifkan saja. Tetap HAPUS PERMANEN beserta seluruh datanya?"
                            : "Hapus permanen formulir '{$ft->name}' ({$ft->code}) yang tidak terpakai ini?";
                    @endphp
                    <form action="{{ route('admin.forms.destroy', $ft->id) }}" method="POST" onsubmit="return confirm({{ json_encode($confirmMsg) }});">
                        @csrf
                        @method('DELETE')
                        <button type="submit" 
                                class="w-full py-1.5 px-2.5 text-[11px] font-semibold rounded-lg border bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-200 transition">
                            Hapus Formulir
                        </button>
                    </form>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    @if($formTypes->hasPages())
        <div class="pt-4">
            {{ $formTypes->links() }}
        </div>
    @endif

</div>
@endsection
