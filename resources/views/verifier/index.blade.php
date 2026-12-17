@extends('layouts.app', ['breadcrumb' => 'Antrean Verifikasi'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="w-2.5 h-2.5 rounded-full bg-amber-500 animate-ping"></span>
                <span class="text-xs font-bold uppercase tracking-wider text-amber-700">Wewenang Approval</span>
                @if($totalPendingCount > 0)
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-500 text-white">
                        {{ $totalPendingCount }} Menunggu
                    </span>
                @endif
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Antrean Dokumen Menunggu Verifikasi</h1>
            <p class="text-xs text-slate-500 mt-1">Dokumen yang perlu Anda tinjau dikelompokkan berdasarkan jenis formulir. Hanya folder dengan antrean aktif yang ditampilkan.</p>
        </div>

        <a href="{{ route('verifier.history') }}" class="px-4 py-2 bg-white border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 hover:bg-slate-50 shadow-xs">
            Riwayat Keputusan Saya &rarr;
        </a>
    </div>

    <!-- Search Form -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('verifier.index') }}" class="flex items-center space-x-3">
            @if($selectedFormTypeId)
                <input type="hidden" name="form_type_id" value="{{ $selectedFormTypeId }}">
            @endif
            <div class="flex-1">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari nomor dokumen, judul, atau nama pengaju..." 
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-xl">
                Cari
            </button>
            @if($search || $selectedFormTypeId)
                <a href="{{ route('verifier.index') }}" class="px-3 py-2 bg-[#f7f5ef] text-slate-600 text-xs font-semibold rounded-xl">
                    Reset
                </a>
            @endif
        </form>
    </div>

    @if($folderGroups->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
            <div class="p-12 text-center text-xs text-slate-400">
                <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <div class="text-sm font-semibold text-slate-700">Tidak ada antrean pending</div>
                <p class="mt-1">Semua dokumen yang ditugaskan kepada Anda telah berhasil diproses.</p>
            </div>
        </div>
    @else
        <!-- Document Folders (Only forms with active pending items) -->
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600">
                    Folder Dokumen Menunggu Verifikasi ({{ $folderGroups->count() }} Jenis)
                </h2>
                @if($selectedFormTypeId)
                    <a href="{{ route('verifier.index', array_filter(['search' => $search])) }}"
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
                            ? route('verifier.index', array_filter(['search' => $search]))
                            : route('verifier.index', array_filter(['form_type_id' => $folder['form_type_id'], 'search' => $search]));
                    @endphp
                    <a href="{{ $folderRoute }}"
                       class="group relative bg-white rounded-2xl p-4 border transition flex flex-col justify-between {{ $isSelected ? 'border-[#007c36] ring-2 ring-[#007c36]/20 shadow-md bg-emerald-50/30' : 'border-slate-200 shadow-2xs hover:border-[#007c36] hover:shadow-md' }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center space-x-3 min-w-0">
                                <div class="w-11 h-11 rounded-xl flex items-center justify-center flex-shrink-0 transition {{ $isSelected ? 'bg-[#007c36] text-white' : 'bg-amber-100 text-amber-600 group-hover:bg-amber-200/80' }}">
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

                            <span class="min-w-[2rem] h-8 px-2.5 rounded-full flex items-center justify-center text-xs font-black flex-shrink-0 shadow-xs {{ $isSelected ? 'bg-[#007c36] text-white' : 'bg-rose-500 text-white' }}"
                                  title="{{ $folder['count'] }} dokumen menunggu verifikasi">
                                {{ $folder['count'] }}
                            </span>
                        </div>

                        <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                            <span class="text-slate-500">
                                {{ $folder['count'] }} dokumen menunggu ACC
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
                            <span>Isi Folder: {{ $selectedFolder['name'] }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-black">{{ $selectedFolder['count'] }}</span>
                        @else
                            <span>Hasil Pencarian Verifikasi</span>
                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-black">{{ $totalPendingCount }}</span>
                        @endif
                    </div>
                    <a href="{{ route('verifier.index') }}" class="text-[11px] font-bold text-[#007c36] hover:underline">
                        &larr; Kembali ke Semua Folder
                    </a>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                            <tr>
                                <th class="py-3.5 px-4">No. Dokumen &amp; Judul</th>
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
                                <td class="py-3 px-4 text-right space-x-1.5 whitespace-nowrap">
                                    @if($pa->submission->canBeEditedByHrAtHrStage(auth()->user()))
                                        <a href="{{ route('submissions.edit', ['submission' => $pa->form_submission_id, 'from' => 'review']) }}"
                                           class="inline-flex items-center px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl text-xs shadow-xs transition"
                                           style="background-color: #2563eb; color: #ffffff;">
                                            Edit
                                        </a>
                                    @endif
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
            </div>
        @endif
    @endif

</div>
@endsection
