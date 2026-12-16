@extends('layouts.app', ['breadcrumb' => 'Riwayat Keputusan Verifikasi'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Arsip Keputusan</span>
                @if($totalHistoryCount > 0)
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200">
                        {{ $totalHistoryCount }} Dokumen
                    </span>
                @endif
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Riwayat Keputusan Verifikasi Saya</h1>
            <p class="text-xs text-slate-500 mt-1">Riwayat dokumen yang telah Anda setujui atau tolak dikelompokkan berdasarkan jenis formulir.</p>
        </div>

        <a href="{{ route('verifier.index') }}" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white rounded-xl text-xs font-semibold shadow-xs">
            &larr; Kembali ke Antrean Menunggu
        </a>
    </div>

    <!-- Search Form -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('verifier.history') }}" class="flex items-center space-x-3">
            @if($selectedFormTypeId)
                <input type="hidden" name="form_type_id" value="{{ $selectedFormTypeId }}">
            @endif
            <div class="flex-1">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari berdasarkan nomor dokumen, perihal, atau pengaju..." 
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-xl">
                Cari
            </button>
            @if($search || $selectedFormTypeId)
                <a href="{{ route('verifier.history') }}" class="px-3 py-2 bg-[#f7f5ef] text-slate-600 text-xs font-semibold rounded-xl">
                    Reset
                </a>
            @endif
        </form>
    </div>

    @if($folderGroups->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
            <div class="p-12 text-center text-xs text-slate-400">
                <div class="text-sm font-semibold text-slate-700">Belum ada riwayat verifikasi</div>
                <p class="mt-1">Keputusan yang Anda buat akan tercatat di sini.</p>
            </div>
        </div>
    @else
        <!-- Document Folders (Only forms with history items) -->
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600">
                    Folder Riwayat Verifikasi ({{ $folderGroups->count() }} Jenis)
                </h2>
                @if($selectedFormTypeId)
                    <a href="{{ route('verifier.history', array_filter(['search' => $search])) }}"
                       class="inline-flex items-center gap-1 px-3 py-1 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 rounded-xl text-[11px] font-bold shadow-2xs transition">
                        <span>&larr; Tutup Folder</span>
                    </a>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                @foreach($folderGroups as $folder)
                    @php
                        $isSelected = $selectedFormTypeId === $folder['form_type_id'];
                        $folderRoute = $isSelected
                            ? route('verifier.history', array_filter(['search' => $search]))
                            : route('verifier.history', array_filter(['form_type_id' => $folder['form_type_id'], 'search' => $search]));
                    @endphp
                    <a href="{{ $folderRoute }}"
                       class="group relative bg-white rounded-2xl p-4 border transition flex flex-col justify-between {{ $isSelected ? 'border-[#007c36] ring-2 ring-[#007c36]/20 shadow-md bg-emerald-50/30' : 'border-slate-200 shadow-2xs hover:border-[#007c36] hover:shadow-md' }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center space-x-3 min-w-0">
                                <div class="w-11 h-11 rounded-xl flex items-center justify-center flex-shrink-0 transition {{ $isSelected ? 'bg-[#007c36] text-white' : 'bg-emerald-100 text-emerald-700 group-hover:bg-emerald-200/80' }}">
                                    <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M10 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2h-8l-2-2z"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <span class="inline-block px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-[#f7f5ef] text-slate-700 border border-slate-200 mb-1">
                                        {{ $folder['code'] }}
                                    </span>
                                    <h3 class="text-xs font-extrabold text-slate-900 line-clamp-2 group-hover:text-[#007c36] transition" title="{{ $folder['name'] }}">
                                        {{ $folder['name'] }}
                                    </h3>
                                </div>
                            </div>

                            <span class="min-w-[2rem] h-8 px-2.5 rounded-full flex items-center justify-center text-xs font-black flex-shrink-0 shadow-xs {{ $isSelected ? 'bg-[#007c36] text-white' : 'bg-slate-800 text-white' }}"
                                  title="{{ $folder['count'] }} dokumen dalam riwayat">
                                {{ $folder['count'] }}
                            </span>
                        </div>

                        <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                            <span class="text-slate-500">
                                {{ $folder['count'] }} dokumen diputuskan
                            </span>
                            <span class="font-bold {{ $isSelected ? 'text-[#007c36]' : 'text-slate-600 group-hover:text-[#007c36]' }}">
                                {{ $isSelected ? 'Terbuka ✓' : 'Buka Folder →' }}
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>

        @if($selectedFormTypeId || $search !== '')
            @php
                $selectedFolder = $selectedFormTypeId
                    ? $folderGroups->firstWhere('form_type_id', $selectedFormTypeId)
                    : null;
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
                <div class="px-4 py-3 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 font-bold text-slate-800">
                        @if($selectedFolder)
                            <span class="px-2 py-0.5 rounded bg-[#007c36] text-white text-[10px] font-mono">{{ $selectedFolder['code'] }}</span>
                            <span>Isi Folder Riwayat: {{ $selectedFolder['name'] }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-black">{{ $selectedFolder['count'] }}</span>
                        @else
                            <span>Hasil Pencarian Riwayat</span>
                            <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-800 text-[10px] font-black">{{ $totalHistoryCount }}</span>
                        @endif
                    </div>
                    <a href="{{ route('verifier.history') }}" class="text-[11px] font-bold text-[#007c36] hover:underline">
                        &larr; Kembali ke Semua Folder
                    </a>
                </div>

                @php
                    $isHrViewer = auth()->user()?->isHr() ?? false;
                @endphp
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                            <tr>
                                <th class="py-3.5 px-4">No. Dokumen &amp; Judul</th>
                                <th class="py-3.5 px-4">Pengaju (NIP / Divisi)</th>
                                <th class="py-3.5 px-4">Keputusan Anda</th>
                                <th class="py-3.5 px-4">Waktu Keputusan (WIB)</th>
                                <th class="py-3.5 px-4">Catatan / Alasan</th>
                                @if($isHrViewer)
                                    <th class="py-3.5 px-4 text-center">Download PDF</th>
                                @endif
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
                                    <div class="font-bold text-slate-800">{{ $ra->submission->submitter_name ?: ($ra->submission->user?->name ?? '-') }}</div>
                                    <div class="text-[10px] text-slate-500 font-mono">
                                        {{ $ra->submission->submitter_employee_id ?: ($ra->submission->user?->employee_id ?? '-') }} &bull; {{ $ra->submission->submitter_division_name ?: ($ra->submission->user?->division?->name ?? '-') }}
                                    </div>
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
                                @if($isHrViewer)
                                    <td class="py-3 px-4 text-center whitespace-nowrap">
                                        @if($ra->status === \App\Models\FormApproval::STATUS_APPROVED)
                                            <a href="{{ route('submissions.pdf', $ra->form_submission_id) }}"
                                               class="inline-flex items-center gap-1 px-3 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-[11px] shadow-xs transition">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                                <span>Download PDF</span>
                                            </a>
                                        @else
                                            <span class="text-slate-400 text-[11px]">-</span>
                                        @endif
                                    </td>
                                @endif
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
            </div>
        @endif
    @endif

</div>
@endsection
