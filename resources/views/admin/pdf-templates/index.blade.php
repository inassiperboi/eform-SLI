@extends('layouts.app', ['breadcrumb' => 'Template PDF & Custom Layout'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800">
                    PDF Generator Engine
                </span>
                <span class="text-xs text-slate-400">Custom HTML / CSS & Orientation</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Template PDF & Layout Dokumen Resmi</h1>
            <p class="text-xs text-slate-500 mt-1">Konfigurasikan tata letak cetak PDF, ukuran kertas, orientasi (Portrait/Landscape), margin, header perusahaan, dan tanda tangan digital untuk setiap formulir.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach($formTypes as $ft)
        @php $tpl = $ft->pdfTemplate; @endphp
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs hover:border-[#007c36] hover:shadow-md transition flex flex-col justify-between group">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800 font-mono">
                        {{ $ft->code }}
                    </span>
                    <span class="text-[10px] font-mono text-slate-500 font-bold uppercase">
                        {{ $tpl?->paper_size ?? 'A4' }} &bull; {{ $tpl?->orientation ?? 'portrait' }}
                    </span>
                </div>

                <h3 class="text-base font-bold text-slate-900 group-hover:text-[#007c36] transition">{{ $ft->name }}</h3>
                <div class="text-[11px] text-blue-600 font-semibold mt-0.5">{{ $ft->category }}</div>

                <div class="mt-4 p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs space-y-1">
                    <div class="flex justify-between text-slate-600">
                        <span>Margin (mm):</span>
                        <span class="font-mono">{{ $tpl?->margin_top ?? 15 }}T, {{ $tpl?->margin_right ?? 15 }}R, {{ $tpl?->margin_bottom ?? 15 }}B, {{ $tpl?->margin_left ?? 15 }}L</span>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <span>Kop Surat:</span>
                        <span class="font-semibold {{ ($tpl?->show_company_header ?? true) ? 'text-emerald-600' : 'text-slate-400' }}">
                            {{ ($tpl?->show_company_header ?? true) ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <span>Tanda Tangan Elektronik:</span>
                        <span class="font-semibold {{ ($tpl?->show_approval_signatures ?? true) ? 'text-emerald-600' : 'text-slate-400' }}">
                            {{ ($tpl?->show_approval_signatures ?? true) ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between">
                <a href="{{ route('admin.pdf-templates.preview', $ft->id) }}" target="_blank"
                   class="px-3 py-1.5 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
                    Test Cetak PDF
                </a>
                <a href="{{ route('admin.pdf-templates.edit', $ft->id) }}" 
                   class="px-4 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs transition">
                    Edit Layout &rarr;
                </a>
            </div>
        </div>
        @endforeach
    </div>

</div>
@endsection
