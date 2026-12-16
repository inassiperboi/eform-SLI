@extends('layouts.app', ['breadcrumb' => 'Berita Acara Penyimpangan'])

@section('content')
<div class="space-y-6">

    <!-- Header & Action -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-black text-slate-900">Berita Acara Penyimpangan (BA Penyimpangan)</h1>
            <p class="text-xs text-slate-500 mt-1">
                @if($user->isAdmin() || $user->isBod())
                    Menampilkan seluruh dokumen BA Penyimpangan lintas divisi agar progres dan tindak lanjutnya dapat dipantau.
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
            <a href="{{ route('submissions.deviations', array_filter(['division_id' => $divisionId, 'search' => $search])) }}"
               class="px-3.5 py-1.5 rounded-xl transition {{ empty($status) ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-[#f7f5ef]' }}">
                Semua Dokumen
            </a>
            <a href="{{ route('submissions.deviations', array_filter(['status' => 'waiting', 'division_id' => $divisionId, 'search' => $search])) }}"
               class="px-3.5 py-1.5 rounded-xl transition {{ $status === 'waiting' ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-[#f7f5ef]' }}">
                Menunggu Approval
            </a>
            <a href="{{ route('submissions.deviations', array_filter(['status' => 'approved', 'division_id' => $divisionId, 'search' => $search])) }}"
               class="px-3.5 py-1.5 rounded-xl transition {{ $status === 'approved' ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-[#f7f5ef]' }}">
                Disetujui / Selesai
            </a>
            <a href="{{ route('submissions.deviations', array_filter(['status' => 'rejected', 'division_id' => $divisionId, 'search' => $search])) }}"
               class="px-3.5 py-1.5 rounded-xl transition {{ $status === 'rejected' ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-[#f7f5ef]' }}">
                Ditolak
            </a>
            <a href="{{ route('submissions.deviations', array_filter(['status' => 'draft', 'division_id' => $divisionId, 'search' => $search])) }}"
               class="px-3.5 py-1.5 rounded-xl transition {{ $status === 'draft' ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-[#f7f5ef]' }}">
                Draft Saya
            </a>
        </div>

        <form method="GET" action="{{ route('submissions.deviations') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3">
            @if($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <div class="{{ $divisions->isNotEmpty() ? 'sm:col-span-5' : 'sm:col-span-8' }}">
                <input type="text" name="search" value="{{ $search }}"
                       placeholder="Cari nomor dokumen, perihal penyimpangan, atau nama pengaju..."
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            @if($divisions->isNotEmpty())
                <div class="sm:col-span-3">
                    <select name="division_id" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                        <option value="">Semua Divisi</option>
                        @foreach($divisions as $div)
                            <option value="{{ $div->id }}" {{ (string) $divisionId === (string) $div->id ? 'selected' : '' }}>
                                {{ $div->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="sm:col-span-4 flex items-center space-x-2">
                <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-xl">
                    Cari Dokumen
                </button>
                @if($search || $status || $divisionId)
                    <a href="{{ route('submissions.deviations') }}" class="px-3 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-600 text-xs font-semibold rounded-xl">
                        Reset Filter
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        @if($submissions->isEmpty())
            <div class="p-12 text-center text-xs text-slate-400">
                <svg class="w-12 h-12 text-slate-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                <div class="text-sm font-semibold text-slate-700">Belum ada Berita Acara Penyimpangan</div>
                <p class="mt-1">Dokumen BA Penyimpangan yang diajukan di divisi Anda akan tampil di sini.</p>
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
                                <div class="text-[10px] text-slate-500">{{ $sub->user?->division?->name ?? 'Divisi tidak tercatat' }}</div>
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
                                       class="inline-flex items-center px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg text-xs shadow-xs transition">
                                        <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                        <span>PDF</span>
                                    </a>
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

</div>
@endsection
