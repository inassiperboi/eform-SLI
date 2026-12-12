@extends('layouts.app', ['breadcrumb' => 'Persetujuan FORM HPP 1'])

@section('content')
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Persetujuan &amp; Tanda Tangan FORM HPP 1</h1>
            <p class="text-xs text-slate-500 mt-1">Daftar dokumen HPP 1 yang menunjuk Anda sebagai penandatangan (Membuat, Mengetahui, atau Menyetujui).</p>
        </div>
        <a href="{{ route('hpp.approvals.history') }}" class="px-4 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl">
            Lihat Approval History
        </a>
    </div>

    <!-- Pending Approvals -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase tracking-wide text-slate-700">
            Menunggu Persetujuan Anda ({{ $pendingDocuments->count() }})
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($pendingDocuments as $entry)
                @php
                    $doc = $entry['document'];
                    $rev = $entry['revision'];
                @endphp
                <div class="p-4 flex flex-col md:flex-row md:items-center md:justify-between gap-4 text-xs hover:bg-slate-50/70">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-bold text-slate-900">{{ $rev?->document_number }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">{{ $doc->status }}</span>
                            @if($entry['is_your_turn'])
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-600 text-white">Giliran Anda Menandatangani</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">Menunggu Penandatangan Sebelumnya</span>
                            @endif
                        </div>
                        <div class="font-semibold text-slate-800 mt-1">{{ $rev?->project_name }} &mdash; {{ $rev?->customer_name }}</div>
                        <div class="text-slate-500 mt-0.5">Diajukan oleh {{ $doc->creator?->name ?? '-' }} &bull; {{ $rev?->submitted_at?->diffForHumans() }}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('hpp.approval.show', $doc->id) }}" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs">
                            Periksa &amp; Tanda Tangani
                        </a>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-xs text-slate-400">Tidak ada dokumen FORM HPP 1 yang menunggu tanda tangan Anda saat ini.</div>
            @endforelse
        </div>
    </div>

    <!-- Previously Acted Documents -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase tracking-wide text-slate-700">
            Dokumen yang Pernah Anda Proses
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($signedDocuments as $sDoc)
                <div class="p-4 flex items-center justify-between text-xs">
                    <div>
                        <span class="font-mono font-bold text-slate-900">{{ $sDoc->currentRevision?->document_number }}</span>
                        <span class="ml-2 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">{{ $sDoc->status }}</span>
                        <div class="text-slate-600 mt-0.5">{{ $sDoc->currentRevision?->project_name }} &mdash; {{ $sDoc->currentRevision?->customer_name }}</div>
                    </div>
                    <a href="{{ route('hpp.show', $sDoc->id) }}" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl">Lihat Detail</a>
                </div>
            @empty
                <div class="p-6 text-center text-xs text-slate-400">Belum ada riwayat tanda tangan Anda.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
