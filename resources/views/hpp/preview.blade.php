@extends('layouts.app', ['breadcrumb' => 'Preview PDF FORM HPP 1'])

@section('content')
<div x-data="{ showSubmitModal: false }" class="space-y-6">
    <!-- Top Banner & Flow Navigation -->
    <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 text-[10px] font-bold rounded-full bg-sky-100 text-sky-800 border border-sky-200">Tahap Preview PDF</span>
                <span class="font-mono font-bold text-xs text-slate-800">{{ $revision->document_number }}</span>
            </div>
            <h1 class="text-lg font-bold text-slate-900 mt-1">Preview Dokumen PDF Sebelum Pengajuan Tanda Tangan</h1>
            <p class="text-xs text-slate-500">Periksa seluruh tabel logistik, material, alternatif kondisi pengiriman, catatan, dan kolom tanda tangan di bawah ini sebelum mengirim ke penandatangan.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($revision->isEditable())
                <a href="{{ route('hpp.edit', $document->id) }}" class="px-4 py-2.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition">
                    &larr; Kembali ke Form
                </a>
            @else
                <a href="{{ route('hpp.show', $document->id) }}" class="px-4 py-2.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition">
                    &larr; Kembali ke Detail
                </a>
            @endif

            <a href="{{ $pdfDownloadUrl }}" class="px-4 py-2.5 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold rounded-xl transition">
                Download PDF
            </a>

            @if($revision->isEditable() && (auth()->user()->canAccessHpp() || (int) $document->created_by === (int) auth()->id()))
                <button type="button" @click="showSubmitModal = true" class="px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-md transition">
                    Submit / Ajukan Tanda Tangan &rarr;
                </button>
            @endif
        </div>
    </div>

    <!-- Pre-Submit Summary Checklist -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-xs">
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="text-[10px] font-bold uppercase text-slate-400">Customer &amp; Proyek</div>
            <div class="font-bold text-slate-900 mt-1">{{ $revision->customer_name }}</div>
            <div class="text-slate-600">{{ $revision->project_name }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="text-[10px] font-bold uppercase text-slate-400">Alternatif Terhitung</div>
            <div class="font-bold text-slate-900 mt-1">{{ $revision->shippingAlternatives->count() }} Alternatif</div>
            <div class="text-emerald-700">{{ $revision->shippingAlternatives->where('is_selected_for_final', true)->count() }} dipilih untuk Marketing</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="text-[10px] font-bold uppercase text-slate-400">Biaya Tambahan</div>
            <div class="font-bold text-slate-900 mt-1">{{ rtrim(rtrim(number_format((float) $revision->additional_cost_percent, 2, ',', '.'), '0'), ',') }}%</div>
            <div class="text-slate-600">{{ $revision->additional_cost_label }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="text-[10px] font-bold uppercase text-slate-400">Daftar Penandatangan</div>
            <div class="font-bold text-slate-900 mt-1">{{ $revision->signers->count() }} Orang ({{ $revision->approval_mode === 'parallel' ? 'Paralel' : 'Berurutan' }})</div>
            <div class="text-slate-500 truncate">{{ $revision->signers->pluck('name')->implode(', ') ?: 'Belum diatur' }}</div>
        </div>
    </div>

    <!-- Embedded Live PDF Viewer -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 bg-slate-900 text-white flex items-center justify-between text-xs">
            <span class="font-bold">PDF Viewer &mdash; {{ $revision->document_number }}.pdf</span>
            <span class="text-slate-300">Preview ini menggunakan data form terbaru dan belum bersifat final.</span>
        </div>
        <div class="w-full bg-slate-200" style="height: 78vh; min-height: 540px;">
            <iframe src="{{ $pdfStreamUrl }}" class="w-full h-full border-0" title="Preview PDF FORM HPP 1"></iframe>
        </div>
    </div>

    <!-- Submit Confirmation Modal -->
    <div x-show="showSubmitModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 shadow-2xl">
            <h3 class="text-base font-bold text-slate-900">Konfirmasi Pengajuan Tanda Tangan</h3>
            <p class="text-xs text-slate-600 leading-relaxed">
                Dokumen <strong>{{ $revision->document_number }}</strong> akan dikunci dari pengeditan langsung dan dikirimkan kepada <strong>{{ $revision->signers->count() }} penandatangan</strong> berikut:
            </p>
            <div class="max-h-44 overflow-y-auto bg-slate-50 rounded-xl p-3 border border-slate-200 space-y-1.5 text-xs">
                @forelse($revision->signers as $signer)
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-slate-800">{{ $signer->name }} <span class="text-slate-500">({{ $signer->position }})</span></span>
                        <span class="px-2 py-0.5 rounded bg-slate-200 text-slate-700 text-[10px] font-bold uppercase">{{ $signer->signer_group }}</span>
                    </div>
                @empty
                    <div class="text-rose-600 font-semibold">Belum ada penandatangan. Kembali ke form untuk menambahkan penandatangan terlebih dahulu.</div>
                @endforelse
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="showSubmitModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl">Batal</button>
                <form method="POST" action="{{ route('hpp.submit', $document->id) }}">
                    @csrf
                    <button type="submit" @disabled($revision->signers->isEmpty()) class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] disabled:opacity-50 text-white text-xs font-bold rounded-xl">
                        Ya, Kirim untuk Tanda Tangan
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
