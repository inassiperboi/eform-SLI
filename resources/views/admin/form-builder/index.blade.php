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
            <p class="text-xs text-slate-500 mt-1">Kelola seluruh jenis formulir dinamis tanpa perlu perubahan source code atau pembuatan tabel database baru.</p>
        </div>

        <a href="{{ route('admin.forms.create') }}" 
           class="px-5 py-2.5 bg-[#0f2b48] hover:bg-[#1a3c63] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center space-x-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            <span>Tambah Jenis Formulir Baru</span>
        </a>
    </div>

    <!-- Search Bar -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('admin.forms.index') }}" class="flex items-center space-x-3">
            <div class="flex-1">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari nama formulir, kode, atau kategori..." 
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
            </div>
            <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-xl">
                Cari
            </button>
            @if($search)
                <a href="{{ route('admin.forms.index') }}" class="px-3 py-2 bg-slate-100 text-slate-600 text-xs font-semibold rounded-xl">
                    Reset
                </a>
            @endif
        </form>
    </div>

    <!-- Forms Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach($formTypes as $ft)
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs hover:border-[#0f2b48] hover:shadow-md transition flex flex-col justify-between group">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800 border border-purple-200">
                        {{ $ft->code }} &bull; v{{ $ft->version }}
                    </span>
                    <span class="text-[10px] font-mono text-slate-400">Prefix: {{ $ft->document_number_prefix }}</span>
                </div>

                <h3 class="text-base font-bold text-slate-900 group-hover:text-[#0f2b48] transition">{{ $ft->name }}</h3>
                <div class="text-[11px] text-blue-600 font-semibold mt-0.5">{{ $ft->category }}</div>
                <p class="text-xs text-slate-500 mt-2 line-clamp-2 leading-relaxed">
                    {{ $ft->description ?: 'Formulir internal PT Sarana Logistik Indonesia.' }}
                </p>
            </div>

            <div class="mt-6 pt-4 border-t border-slate-100 space-y-3">
                <div class="flex items-center justify-between text-xs text-slate-500">
                    <span><b>{{ $ft->fields_count }}</b> fields konfigurasi</span>
                    <span><b>{{ $ft->submissions_count }}</b> kali diajukan</span>
                </div>

                <div class="grid grid-cols-2 gap-2 pt-1">
                    <a href="{{ route('admin.forms.builder', $ft->id) }}" 
                       class="py-2 px-3 bg-[#0f2b48] hover:bg-[#1a3c63] text-white text-xs font-bold rounded-xl text-center shadow-xs transition">
                        Form Builder
                    </a>
                    <a href="{{ route('admin.forms.preview', $ft->id) }}" target="_blank"
                       class="py-2 px-3 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl text-center transition">
                        Live Preview
                    </a>
                </div>
            </div>
        </div>
        @endforeach
    </div>

</div>
@endsection
