@extends('layouts.app', ['breadcrumb' => 'Riwayat Keputusan Verifikasi'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-black text-slate-900">Riwayat Keputusan Verifikasi Saya</h1>
            <p class="text-xs text-slate-500 mt-1">Daftar dokumen yang telah Anda setujui atau tolak beserta jejak waktu dan catatan.</p>
        </div>

        <a href="{{ route('verifier.index') }}" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white rounded-xl text-xs font-semibold shadow-xs">
            &larr; Kembali ke Antrean Menunggu
        </a>
    </div>

    <!-- Search Form -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('verifier.history') }}" class="flex items-center space-x-3">
            <div class="flex-1">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari berdasarkan nomor dokumen atau perihal..." 
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-xl">
                Cari
            </button>
            @if($search)
                <a href="{{ route('verifier.history') }}" class="px-3 py-2 bg-[#f7f5ef] text-slate-600 text-xs font-semibold rounded-xl">
                    Reset
                </a>
            @endif
        </form>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        @if($reviewedApprovals->isEmpty())
            <div class="p-12 text-center text-xs text-slate-400">
                <div class="text-sm font-semibold text-slate-700">Belum ada riwayat verifikasi</div>
                <p class="mt-1">Keputusan yang Anda buat akan tercatat di sini.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="py-3.5 px-4">No. Dokumen & Judul</th>
                            <th class="py-3.5 px-4">Tahapan Approval</th>
                            <th class="py-3.5 px-4">Keputusan Anda</th>
                            <th class="py-3.5 px-4">Waktu Keputusan (WIB)</th>
                            <th class="py-3.5 px-4">Catatan / Alasan</th>
                            <th class="py-3.5 px-4 text-right">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($reviewedApprovals as $ra)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="py-3 px-4">
                                <a href="{{ route('submissions.show', $ra->form_submission_id) }}" class="font-bold text-slate-900 font-mono hover:text-[#007c36]">
                                    {{ $ra->submission->document_number }}
                                </a>
                                <div class="text-[11px] text-slate-500 truncate max-w-sm">{{ $ra->submission->title }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-700">{{ $ra->step_name }}</div>
                                <div class="text-[10px] text-slate-400">Tahap {{ $ra->step_order }}/{{ $ra->submission->total_steps }}</div>
                            </td>
                            <td class="py-3 px-4">
                                @if($ra->status === 'approved')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        Disetujui
                                    </span>
                                @elseif($ra->status === 'rejected')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                        Ditolak
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px] text-slate-600">
                                {{ $ra->decided_at ? $ra->decided_at->format('d/m/Y H:i:s') . ' WIB' : '-' }}
                            </td>
                            <td class="py-3 px-4 text-slate-600 truncate max-w-xs">
                                {{ $ra->notes ?: ($ra->rejection_reason ?: '-') }}
                            </td>
                            <td class="py-3 px-4 text-right">
                                <a href="{{ route('submissions.show', $ra->form_submission_id) }}" class="text-[#007c36] hover:text-[#00632b] font-bold">
                                    Lihat &rarr;
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3 border-t border-slate-200">
                {{ $reviewedApprovals->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
