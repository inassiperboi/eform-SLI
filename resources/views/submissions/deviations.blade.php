@extends('layouts.app', ['breadcrumb' => 'Berita Acara Penyimpangan'])

@section('content')
<div class="space-y-6">

    <!-- Header & Action -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-black text-slate-900">Berita Acara Penyimpangan (BA Penyimpangan)</h1>
            <p class="text-xs text-slate-500 mt-1">
                @if($canViewAllDivisions)
                    Seluruh dokumen BA Penyimpangan lintas divisi/departemen dikelompokkan ke dalam folder divisi agar mudah dipantau.
                @else
                    Menampilkan seluruh dokumen BA Penyimpangan di lingkungan <strong>{{ $user->division?->name ?? 'Divisi Anda' }}</strong> agar sesama tim divisi dapat memantau progresnya.
                @endif
            </p>
        </div>
        @if($fbapForm && $fbapForm->is_active)
            <a href="{{ route('forms.apply', $fbapForm->id) }}"
               class="px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-md transition inline-flex items-center space-x-2 shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                <span>Buat BA Penyimpangan</span>
            </a>
        @endif
    </div>

    <!-- Filter Tabs & Search Bar -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs space-y-4">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 pb-3 text-xs font-semibold">
            <a href="{{ route('submissions.deviations', array_filter(['division_id' => $selectedDivisionId, 'search' => $search])) }}"
               class="px-3.5 py-1.5 rounded-xl transition {{ empty($status) ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-[#f7f5ef]' }}">
                Semua Dokumen
            </a>
            <a href="{{ route('submissions.deviations', array_filter(['status' => 'waiting', 'division_id' => $selectedDivisionId, 'search' => $search])) }}"
               class="px-3.5 py-1.5 rounded-xl transition {{ $status === 'waiting' ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-[#f7f5ef]' }}">
                Menunggu Approval
            </a>
            <a href="{{ route('submissions.deviations', array_filter(['status' => 'approved', 'division_id' => $selectedDivisionId, 'search' => $search])) }}"
               class="px-3.5 py-1.5 rounded-xl transition {{ $status === 'approved' ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-[#f7f5ef]' }}">
                Disetujui / Selesai
            </a>
            <a href="{{ route('submissions.deviations', array_filter(['status' => 'rejected', 'division_id' => $selectedDivisionId, 'search' => $search])) }}"
               class="px-3.5 py-1.5 rounded-xl transition {{ $status === 'rejected' ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-[#f7f5ef]' }}">
                Ditolak
            </a>
            <a href="{{ route('submissions.deviations', array_filter(['status' => 'draft', 'division_id' => $selectedDivisionId, 'search' => $search])) }}"
               class="px-3.5 py-1.5 rounded-xl transition {{ $status === 'draft' ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-[#f7f5ef]' }}">
                Draft Saya
            </a>
        </div>

        <form method="GET" action="{{ route('submissions.deviations') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3">
            @if($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            @if($selectedDivisionId)
                <input type="hidden" name="division_id" value="{{ $selectedDivisionId }}">
            @endif
            <div class="sm:col-span-8">
                <input type="text" name="search" value="{{ $search }}"
                       placeholder="Cari nomor dokumen, perihal penyimpangan, atau nama pengaju..."
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <div class="sm:col-span-4 flex items-center space-x-2">
                <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-xl">
                    Cari Dokumen
                </button>
                @if($search || $status || $selectedDivisionId)
                    <a href="{{ route('submissions.deviations') }}" class="px-3 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-600 text-xs font-semibold rounded-xl">
                        Reset Filter
                    </a>
                @endif
            </div>
        </form>
    </div>

    @if($canViewAllDivisions && $divisionFolders->isNotEmpty())
        <!-- Folder Explorer per Divisi / Departemen -->
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600">
                    Folder Divisi / Departemen BA Penyimpangan ({{ $divisionFolders->count() }} Divisi)
                </h2>
                @if($selectedDivisionId !== null)
                    <a href="{{ route('submissions.deviations', array_filter(['status' => $status, 'search' => $search])) }}"
                       class="inline-flex items-center gap-1 px-3 py-1 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 rounded-xl text-[11px] font-bold shadow-2xs transition">
                        <span>&larr; Tutup Folder</span>
                    </a>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                @foreach($divisionFolders as $folder)
                    @php
                        $isSelected = $selectedDivisionId !== null && (string) $selectedDivisionId === (string) $folder['division_id'];
                        $folderRoute = $isSelected
                            ? route('submissions.deviations', array_filter(['status' => $status, 'search' => $search]))
                            : route('submissions.deviations', array_filter(['division_id' => $folder['division_id'], 'status' => $status, 'search' => $search]));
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
                                    @if(!empty($folder['departments']))
                                        <div class="text-[10px] text-slate-500 truncate mt-0.5" title="{{ $folder['departments'] }}">
                                            Dept: {{ $folder['departments'] }}
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <span class="min-w-[2rem] h-8 px-2.5 rounded-full flex items-center justify-center text-xs font-black flex-shrink-0 shadow-xs {{ $isSelected ? 'bg-[#007c36] text-white' : ($folder['waiting_count'] > 0 ? 'bg-amber-500 text-white' : 'bg-slate-800 text-white') }}"
                                  title="{{ $folder['count'] }} dokumen BA Penyimpangan">
                                {{ $folder['count'] }}
                            </span>
                        </div>

                        <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                            <span class="text-slate-500">
                                {{ $folder['count'] }} dokumen
                                @if($folder['waiting_count'] > 0)
                                    <span class="text-amber-700 font-semibold">({{ $folder['waiting_count'] }} proses)</span>
                                @endif
                            </span>
                            <span class="font-bold {{ $isSelected ? 'text-[#007c36]' : 'text-slate-600 group-hover:text-[#007c36]' }}">
                                {{ $isSelected ? 'Terbuka ✓' : 'Buka Folder →' }}
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @elseif($canViewAllDivisions && $divisionFolders->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
            <div class="p-12 text-center text-xs text-slate-400">
                <svg class="w-12 h-12 text-slate-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"></path></svg>
                <div class="text-sm font-semibold text-slate-700">Belum ada folder BA Penyimpangan</div>
                <p class="mt-1">Folder divisi/departemen akan muncul otomatis setelah ada pengajuan BA Penyimpangan.</p>
            </div>
        </div>
    @endif

    @if($showTable)
        <!-- Table Card -->
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
            @if($canViewAllDivisions)
                @php
                    $openedFolder = $selectedDivisionId !== null
                        ? $divisionFolders->firstWhere('division_id', (string) $selectedDivisionId)
                        : null;
                @endphp
                <div class="px-4 py-3 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 font-bold text-slate-800">
                        @if($openedFolder)
                            <span class="px-2 py-0.5 rounded bg-[#007c36] text-white text-[10px] font-mono">{{ $openedFolder['code'] }}</span>
                            <span>Isi Folder: {{ $openedFolder['name'] }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-black">{{ $submissions->total() }}</span>
                        @else
                            <span>Hasil Filter BA Penyimpangan</span>
                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-black">{{ $submissions->total() }}</span>
                        @endif
                    </div>
                    <a href="{{ route('submissions.deviations') }}" class="text-[11px] font-bold text-[#007c36] hover:underline">
                        &larr; Kembali ke Semua Folder
                    </a>
                </div>
            @endif

            @if($submissions->isEmpty())
                <div class="p-12 text-center text-xs text-slate-400">
                    <svg class="w-12 h-12 text-slate-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    <div class="text-sm font-semibold text-slate-700">Belum ada Berita Acara Penyimpangan</div>
                    <p class="mt-1">Dokumen BA Penyimpangan yang sesuai akan tampil di sini.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                            <tr>
                                <th class="py-3.5 px-4">No. Dokumen &amp; Perihal</th>
                                <th class="py-3.5 px-4">Pengaju &amp; Divisi</th>
                                <th class="py-3.5 px-4">Waktu Pengajuan (WIB)</th>
                                <th class="py-3.5 px-4">Posisi Verifikasi Terkini</th>
                                <th class="py-3.5 px-4">Status</th>
                                <th class="py-3.5 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($submissions as $sub)
                            <tr class="hover:bg-slate-50/70 transition">
                                <td class="py-3 px-4">
                                    <a href="{{ route('submissions.show', $sub->id) }}" class="font-bold text-slate-900 font-mono hover:text-blue-700">
                                        {{ $sub->document_number ?? 'DRAFT (Belum Bernomor)' }}
                                    </a>
                                    <div class="text-[11px] text-slate-600 truncate max-w-sm mt-0.5">{{ $sub->title }}</div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-semibold text-slate-800">{{ $sub->submitter_name }}</div>
                                    <div class="text-[10px] text-slate-500">
                                        {{ $sub->user?->division?->name ?? 'Divisi tidak tercatat' }}
                                        @if($sub->user?->department?->name)
                                            &bull; {{ $sub->user->department->name }}
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3 px-4 font-mono text-[11px] text-slate-600">
                                    {{ $sub->submitted_at ? $sub->submitted_at->format('d/m/Y H:i') . ' WIB' : ($sub->created_at->format('d/m/Y H:i') . ' (Draft)') }}
                                </td>
                                <td class="py-3 px-4">
                                    @if(in_array($sub->status, ['waiting_approval', 'in_review']))
                                        @if($sub->currentApproval)
                                            <div class="font-semibold text-slate-800 text-[11px]">{{ $sub->currentApproval->step_name }}</div>
                                            <div class="text-[10px] text-slate-500 font-medium">Verifier: {{ $sub->currentApproval->verifier_name }}</div>
                                        @else
                                            <span class="text-slate-400">Dalam antrean</span>
                                        @endif
                                    @elseif(in_array($sub->status, ['approved', 'completed']))
                                        <span class="text-emerald-700 font-semibold text-[11px]">Selesai (Semua Verifier Menyetujui)</span>
                                    @elseif($sub->status === 'rejected')
                                        <span class="text-rose-600 font-semibold text-[11px]">Ditolak</span>
                                    @elseif($sub->status === 'draft')
                                        <span class="text-slate-400 text-[11px]">Belum diajukan</span>
                                    @elseif($sub->status === 'void')
                                        <span class="text-zinc-500 font-mono text-[11px]">Dokumen Dibatalkan</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4">
                                    @php
                                        $badgeClass = match($sub->status) {
                                            'completed', 'approved' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                            'waiting_approval', 'submitted' => 'bg-amber-100 text-amber-800 border-amber-200',
                                            'in_review' => 'bg-blue-100 text-blue-800 border-blue-200',
                                            'rejected' => 'bg-rose-100 text-rose-800 border-rose-200',
                                            'draft' => 'bg-[#f7f5ef] text-slate-700 border-slate-200',
                                            'void' => 'bg-zinc-200 text-zinc-700 border-zinc-300',
                                            default => 'bg-[#f7f5ef] text-slate-700'
                                        };
                                        $statusLabel = match($sub->status) {
                                            'completed', 'approved' => 'Approved / Selesai',
                                            'waiting_approval', 'submitted' => 'Menunggu Approval',
                                            'in_review' => 'Sedang Diverifikasi',
                                            'rejected' => 'Ditolak',
                                            'draft' => 'Draft',
                                            'void' => 'Void',
                                            default => ucfirst($sub->status)
                                        };
                                    @endphp
                                    <span class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $badgeClass }}">
                                        {{ $statusLabel }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right space-x-1.5 whitespace-nowrap">
                                    <a href="{{ route('submissions.show', $sub->id) }}"
                                       class="inline-flex items-center px-2.5 py-1 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 font-semibold rounded-lg text-xs transition">
                                        <span>Detail</span>
                                    </a>

                                    @if($sub->canBeEditedBy(auth()->user()))
                                        <a href="{{ route('submissions.edit', $sub->id) }}"
                                           class="inline-flex items-center px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 font-semibold rounded-lg text-xs transition">
                                            <span>Lanjutkan Draft</span>
                                        </a>
                                    @endif

                                    @if($sub->canDownloadPdf(auth()->user()))
                                        <a href="{{ route('submissions.pdf', $sub->id) }}"
                                           class="inline-flex items-center px-2.5 py-1 {{ $sub->isFullyApproved() ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-amber-500 hover:bg-amber-600 text-slate-900' }} font-semibold rounded-lg text-xs shadow-xs transition">
                                            <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                            <span>{{ $sub->isFullyApproved() ? 'PDF' : 'PDF Draft' }}</span>
                                        </a>
                                    @endif

                                    @if($sub->canBeDeletedBy(auth()->user()))
                                        <form action="{{ route('submissions.destroy', $sub->id) }}" method="POST" class="inline-block"
                                              onsubmit="return confirm('Hapus permanen BA {{ $sub->document_number ?? 'DRAFT' }}? Tindakan ini tidak dapat dibatalkan.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="inline-flex items-center px-2.5 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-semibold rounded-lg text-xs transition">
                                                Hapus
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="px-4 py-3 border-t border-slate-200">
                    {{ $submissions->links() }}
                </div>
            @endif
        </div>
    @endif

</div>
@endsection
