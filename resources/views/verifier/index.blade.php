@extends('layouts.app', ['breadcrumb' => 'Antrean Verifikasi'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="w-2.5 h-2.5 rounded-full bg-amber-500 animate-ping"></span>
                <span class="text-xs font-bold uppercase tracking-wider text-amber-700">Wewenang Approval</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Antrean Dokumen Menunggu Verifikasi</h1>
            <p class="text-xs text-slate-500 mt-1">Dokumen-dokumen di bawah ini sedang berada pada giliran Anda untuk ditinjau dan diputuskan.</p>
        </div>

        <a href="{{ route('verifier.history') }}" class="px-4 py-2 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 hover:bg-slate-50 shadow-xs">
            Riwayat Keputusan Saya &rarr;
        </a>
    </div>

    <!-- Search Form -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('verifier.index') }}" class="flex items-center space-x-3">
            <div class="flex-1">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari nomor dokumen, judul, atau nama pengaju..." 
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-xl">
                Cari
            </button>
            @if($search)
                <a href="{{ route('verifier.index') }}" class="px-3 py-2 bg-[#f7f5ef] text-slate-600 text-xs font-semibold rounded-xl">
                    Reset
                </a>
            @endif
        </form>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        @if($pendingApprovals->isEmpty())
            <div class="p-12 text-center text-xs text-slate-400">
                <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <div class="text-sm font-semibold text-slate-700">Tidak ada antrean pending</div>
                <p class="mt-1">Semua dokumen yang ditugaskan kepada Anda telah berhasil diproses.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="py-3.5 px-4">No. Dokumen & Judul</th>
                            <th class="py-3.5 px-4">Formulir</th>
                            <th class="py-3.5 px-4">Pengaju (NIP / Divisi)</th>
                            <th class="py-3.5 px-4">Tahapan Anda</th>
                            <th class="py-3.5 px-4">Waktu Diterima (WIB)</th>
                            <th class="py-3.5 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingApprovals as $pa)
                        <tr class="hover:bg-amber-50/40 transition">
                            <td class="py-3 px-4">
                                <a href="{{ route('verifier.review', $pa->form_submission_id) }}" class="font-bold text-slate-900 font-mono hover:text-[#007c36]">
                                    {{ $pa->submission->document_number }}
                                </a>
                                <div class="text-[11px] text-slate-500 truncate max-w-sm">{{ $pa->submission->title }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-[#f7f5ef] text-slate-700 border border-slate-200">
                                    {{ $pa->submission->formType->code }}
                                </span>
                                <div class="text-[11px] text-slate-600 mt-0.5">{{ $pa->submission->formType->name }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-800">{{ $pa->submission->submitter_name }}</div>
                                <div class="text-[10px] text-slate-500 font-mono">{{ $pa->submission->submitter_employee_id }} &bull; {{ $pa->submission->submitter_division_name }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                    {{ $pa->step_name }} (Tahap {{ $pa->step_order }}/{{ $pa->submission->total_steps }})
                                </span>
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px] text-slate-600">
                                {{ $pa->received_at ? $pa->received_at->format('d/m/Y H:i') . ' WIB' : '-' }}
                            </td>
                            <td class="py-3 px-4 text-right">
                                <a href="{{ route('verifier.review', $pa->form_submission_id) }}" 
                                   class="inline-flex items-center px-4 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition">
                                    <span>Tinjau Dokumen</span>
                                    <svg class="w-3.5 h-3.5 ml-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3 border-t border-slate-200">
                {{ $pendingApprovals->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
