@extends('layouts.app', ['breadcrumb' => 'Pilih Jenis Formulir'])

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Katalog Formulir Administrasi Digital</h1>
            <p class="text-xs text-slate-500 mt-1">Pilih jenis formulir yang ingin Anda ajukan. Seluruh formulir terintegrasi otomatis dengan alur persetujuan berjenjang.</p>
        </div>
        <a href="{{ route('submissions.index') }}" class="px-4 py-2 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 hover:bg-slate-50 shadow-xs">
            &larr; Kembali ke Pengajuan Saya
        </a>
    </div>

    <!-- Grouped Form Cards by Category -->
    @php
        $groupedForms = $formTypes->groupBy('category');
    @endphp

    @foreach($groupedForms as $category => $forms)
    <div class="space-y-3">
        <div class="flex items-center space-x-2 border-b border-slate-200 pb-2">
            <span class="w-2 h-2 rounded-full bg-[#007c36]"></span>
            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-800">{{ $category }}</h2>
            <span class="text-xs text-slate-400">({{ $forms->count() }} formulir)</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($forms as $form)
            <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs hover:border-[#007c36] hover:shadow-md transition flex flex-col justify-between group">
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-50 text-blue-700 border border-blue-200 font-mono">
                            {{ $form->code }}
                        </span>
                        <span class="text-[10px] font-mono text-slate-400">Prefix: {{ $form->document_number_prefix }}</span>
                    </div>

                    @if($form->form_identifier)
                        <div class="inline-block mb-1.5 px-2 py-0.5 rounded bg-[#f7f5ef] border border-[#ded8cb] text-[10px] font-mono font-bold text-[#007c36]">
                            {{ $form->form_identifier }}
                        </div>
                    @endif

                    <h3 class="text-base font-bold text-slate-900 group-hover:text-[#007c36] transition">
                        {{ $form->name }}
                    </h3>

                    <p class="text-xs text-slate-500 mt-2 line-clamp-3 leading-relaxed">
                        {{ $form->description ?: 'Formulir resmi PT Sarana Logistik Indonesia.' }}
                    </p>
                </div>

                <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between">
                    <span class="text-xs text-slate-400 font-medium">{{ $form->fields_count }} input field</span>
                    <a href="{{ route('forms.apply', $form->id) }}" 
                       class="inline-flex items-center px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-semibold rounded-xl shadow-xs transition">
                        <span>Buka Formulir</span>
                        <svg class="w-3.5 h-3.5 ml-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                    </a>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endforeach
</div>
@endsection
