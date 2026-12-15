@extends('layouts.app', ['breadcrumb' => 'Monitoring Semua Pengajuan'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800">
                    Administrator Monitoring
                </span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Monitoring Seluruh Pengajuan Dokumen PT SLI</h1>
            <p class="text-xs text-slate-500 mt-1">Pantau seluruh siklus administrasi dokumen internal dari seluruh divisi dan departemen perusahaan.</p>
        </div>
    </div>

    <!-- Search & Filter Card -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('admin.monitoring.submissions') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 text-xs">
            <div class="sm:col-span-4">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari nomor dokumen, judul, atau pengaju..." 
                       class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <div class="sm:col-span-3">
                <select name="division_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                    <option value="">-- Semua Divisi --</option>
                    @foreach($divisions as $div)
                        <option value="{{ $div->id }}" {{ $divisionId == $div->id ? 'selected' : '' }}>{{ $div->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-3">
                <select name="form_type_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                    <option value="">-- Semua Jenis Formulir --</option>
                    @foreach($formTypes as $ft)
                        <option value="{{ $ft->id }}" {{ $formTypeId == $ft->id ? 'selected' : '' }}>{{ $ft->name }} ({{ $ft->code }})</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2 flex items-center space-x-2">
                <button type="submit" class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-xl">
                    Filter
                </button>
                @if($search || $divisionId || $formTypeId || $status)
                    <a href="{{ route('admin.monitoring.submissions') }}" class="px-3 py-2 bg-[#f7f5ef] text-slate-600 font-semibold rounded-xl">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Submissions Table -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="py-3.5 px-4">No. Dokumen & Judul</th>
                        <th class="py-3.5 px-4">Pengaju (NIP)</th>
                        <th class="py-3.5 px-4">Divisi & Dept</th>
                        <th class="py-3.5 px-4">Waktu Submit (WIB)</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4">Aksi</th>
                        <th class="py-3.5 px-4 text-right">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($submissions as $sub)
                    <tr class="hover:bg-slate-50/70 transition">
                        <td class="py-3 px-4">
                            <a href="{{ route('submissions.show', $sub->id) }}" class="font-bold text-slate-900 font-mono hover:text-blue-700">
                                {{ $sub->document_number ?? 'DRAFT' }}
                            </a>
                            <div class="text-[11px] text-slate-500 truncate max-w-xs">{{ $sub->title }}</div>
                        </td>
                        <td class="py-3 px-4">
                            <div class="font-bold text-slate-800">{{ $sub->submitter_name }}</div>
                            <div class="text-[10px] text-slate-500 font-mono">{{ $sub->submitter_employee_id }}</div>
                        </td>
                        <td class="py-3 px-4">
                            <div class="font-semibold text-slate-700">{{ $sub->submitter_division_name }}</div>
                            <div class="text-[10px] text-slate-400">{{ $sub->submitter_department_name ?? '-' }}</div>
                        </td>
                        <td class="py-3 px-4 font-mono text-[11px] text-slate-600">
                            {{ $sub->submitted_at ? $sub->submitted_at->format('d/m/Y H:i:s') : ($sub->created_at->format('d/m/Y H:i:s') . ' (Draft)') }}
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
                            @endphp
                            <span class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $badgeClass }}">
                                {{ ucfirst(str_replace('_', ' ', $sub->status)) }}
                            </span>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            @if($sub->canDownloadPdf())
                                @if($sub->hcConfirmation)
                                    <button type="button" disabled
                                            class="inline-flex items-center px-3 py-1.5 bg-slate-100 text-slate-500 border border-slate-200 font-bold rounded-lg text-[11px] cursor-not-allowed opacity-80">
                                        Sudah Dikirim ke HC
                                    </button>
                                    <div class="text-[10px] text-slate-400 mt-0.5">
                                        {{ $sub->hcConfirmation->isVerified() ? 'Terverifikasi HC' : 'Menunggu Cek HC' }}
                                    </div>
                                @else
                                    <form method="POST" action="{{ route('submissions.send-to-hc', $sub->id) }}" onsubmit="return confirm('Kirim dokumen #{{ $sub->document_number }} ke Tim HC?');">
                                        @csrf
                                        <input type="hidden" name="redirect_back" value="1">
                                        <button type="submit"
                                                class="inline-flex items-center px-3 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-lg text-[11px] shadow-2xs transition">
                                            Kirim ke HC
                                        </button>
                                    </form>
                                @endif
                            @elseif($sub->currentApproval)
                                <div class="text-[11px] text-slate-500">Menunggu: {{ $sub->currentApproval->verifier_name }}</div>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-right whitespace-nowrap">
                            <a href="{{ route('submissions.show', $sub->id) }}" class="text-blue-600 hover:text-blue-800 font-bold">
                                Buka &rarr;
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="px-4 py-3 border-t border-slate-200">
            {{ $submissions->links() }}
        </div>
    </div>

</div>
@endsection
