@extends('layouts.app', ['breadcrumb' => 'Folder Rekap: ' . $employee->name])

@section('content')
@php
    $backQuery = array_filter([
        'date_from' => $filters['date_from'],
        'date_to' => $filters['date_to'],
        'status' => $filters['status'],
        'form_type_id' => $filters['form_type_id'],
    ], static fn ($v): bool => $v !== '');
@endphp

<div class="space-y-6">
    <!-- Folder Explorer Breadcrumb & Employee Header -->
    <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center space-x-3.5">
            <div class="w-12 h-12 rounded-2xl bg-amber-100 text-amber-600 flex items-center justify-center flex-shrink-0">
                <svg class="w-7 h-7" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M20 6h-8l-2-2H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2z"/>
                </svg>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                    <a href="{{ route('recap.index', $backQuery) }}" class="font-bold text-[#007c36] hover:underline">Rekap Pengajuan Pegawai</a>
                    <span>/</span>
                    <span class="font-semibold text-slate-800">{{ $employee->name }}</span>
                </div>
                <h1 class="text-xl font-bold text-slate-900 mt-0.5">{{ $employee->name }}</h1>
                <p class="text-xs text-slate-500">
                    NIP: <span class="font-mono font-semibold text-slate-700">{{ $employee->employee_id ?: '-' }}</span>
                    &bull; {{ $employee->division?->name ?? '-' }}
                    &bull; {{ $employee->position?->name ?? 'Pegawai' }}
                </p>
            </div>
        </div>

        <a href="{{ route('recap.index', $backQuery) }}"
           class="inline-flex items-center px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold rounded-xl transition">
            &larr; Kembali ke Semua Folder
        </a>
    </div>

    <!-- Summary Counters & Breakdown by Form Type -->
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <span class="text-[10px] font-bold uppercase text-slate-400 block">Total Pengajuan</span>
            <span class="text-xl font-black text-slate-900">{{ $summaryByStatus['total'] }}</span>
        </div>
        <div class="bg-emerald-50 p-4 rounded-2xl border border-emerald-200">
            <span class="text-[10px] font-bold uppercase text-emerald-700 block">Disetujui / Selesai</span>
            <span class="text-xl font-black text-emerald-800">{{ $summaryByStatus['approved'] }}</span>
        </div>
        <div class="bg-amber-50 p-4 rounded-2xl border border-amber-200">
            <span class="text-[10px] font-bold uppercase text-amber-700 block">Menunggu / Proses</span>
            <span class="text-xl font-black text-amber-800">{{ $summaryByStatus['pending'] }}</span>
        </div>
        <div class="bg-rose-50 p-4 rounded-2xl border border-rose-200">
            <span class="text-[10px] font-bold uppercase text-rose-700 block">Ditolak</span>
            <span class="text-xl font-black text-rose-800">{{ $summaryByStatus['rejected'] }}</span>
        </div>
        <div class="bg-slate-50 p-4 rounded-2xl border border-slate-200">
            <span class="text-[10px] font-bold uppercase text-slate-500 block">Draft / Void</span>
            <span class="text-xl font-black text-slate-700">{{ $summaryByStatus['draft'] + $summaryByStatus['voided'] }}</span>
        </div>
    </div>

    @if(!empty($summaryByForm))
        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs flex flex-wrap items-center gap-2 text-xs">
            <span class="text-[11px] font-bold uppercase text-slate-500 mr-2">Jenis Pengajuan:</span>
            @foreach($summaryByForm as $formStat)
                <a href="{{ route('recap.show', array_merge(['employee' => $employee->id], $filters, ['form_type_id' => $formTypes->firstWhere('code', $formStat['code'])?->id])) }}"
                   class="px-3 py-1 rounded-xl bg-slate-100 hover:bg-emerald-100 text-slate-800 font-semibold transition">
                    <span class="font-mono font-bold text-[#007c36]">{{ $formStat['code'] }}</span>
                    <span>&bull; {{ $formStat['name'] }}:</span>
                    <strong>{{ $formStat['count'] }}</strong>
                </a>
            @endforeach
        </div>
    @endif

    <!-- Filter Bar inside Employee Folder -->
    <form method="GET" action="{{ route('recap.show', $employee->id) }}" class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs grid grid-cols-1 md:grid-cols-5 gap-3 text-xs">
        <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Jenis Pengajuan</label>
            <select name="form_type_id" class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                <option value="">Semua Jenis</option>
                @foreach($formTypes as $ft)
                    <option value="{{ $ft->id }}" @selected((string) $filters['form_type_id'] === (string) $ft->id)>{{ $ft->code }} &mdash; {{ $ft->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Status Pengajuan</label>
            <select name="status" class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                <option value="">Semua Status</option>
                @foreach($statusOptions as $val => $label)
                    <option value="{{ $val }}" @selected($filters['status'] === $val)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Dari Tanggal</label>
            <input type="date" name="date_from" value="{{ $filters['date_from'] }}"
                   class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36]">
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Sampai Tanggal</label>
            <input type="date" name="date_to" value="{{ $filters['date_to'] }}"
                   class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36]">
        </div>
        <div class="flex items-end gap-2">
            <button type="submit" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl transition">Filter</button>
            <a href="{{ route('recap.show', $employee->id) }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl transition">Reset</a>
        </div>
    </form>

    <!-- Submissions Table inside Folder -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Nomor Dokumen</th>
                        <th class="px-4 py-3">Jenis Formulir</th>
                        <th class="px-4 py-3">Judul &amp; Periode</th>
                        <th class="px-4 py-3">Tanggal Diajukan</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($submissions as $sub)
                        @php
                            $period = $sub->getRequestedDateMeta();
                            $badgeClass = match ($sub->status) {
                                \App\Models\FormSubmission::STATUS_APPROVED, \App\Models\FormSubmission::STATUS_COMPLETED => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                \App\Models\FormSubmission::STATUS_WAITING_APPROVAL, \App\Models\FormSubmission::STATUS_IN_REVIEW, \App\Models\FormSubmission::STATUS_SUBMITTED => 'bg-amber-100 text-amber-800 border-amber-200',
                                \App\Models\FormSubmission::STATUS_REJECTED => 'bg-rose-100 text-rose-800 border-rose-200',
                                \App\Models\FormSubmission::STATUS_VOID => 'bg-slate-200 text-slate-700 border-slate-300',
                                default => 'bg-slate-100 text-slate-600 border-slate-200',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-mono font-bold text-slate-900">
                                {{ $sub->document_number ?? ('DRAFT-' . $sub->id) }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 font-mono font-bold text-[10px]">
                                    {{ $sub->formType?->code }}
                                </span>
                                <div class="text-[11px] text-slate-600 mt-0.5">{{ $sub->formType?->name }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900">{{ $sub->title }}</div>
                                @if(!empty($period['date']))
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        {{ $period['label'] }}: {{ $period['date'] }}
                                        @if(!empty($period['note']))
                                            &bull; <strong class="text-slate-700">{{ $period['note'] }}</strong>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                                {{ ($sub->submitted_at ?? $sub->created_at)?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $badgeClass }}">
                                    {{ strtoupper(str_replace('_', ' ', $sub->status)) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                                <a href="{{ route('submissions.show', $sub->id) }}" class="inline-flex px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold rounded-lg">Detail</a>
                                @if($sub->canDownloadPdf(auth()->user()))
                                    <a href="{{ route('submissions.pdf', $sub->id) }}" class="inline-flex px-2.5 py-1 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-lg">PDF</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-400">
                                Belum ada pengajuan pegawai ini yang cocok dengan filter kurun waktu / status / jenis pengajuan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($submissions->hasPages())
            <div class="px-4 py-3 border-t border-slate-100">
                {{ $submissions->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
