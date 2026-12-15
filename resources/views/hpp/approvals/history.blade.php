@extends('layouts.app', ['breadcrumb' => 'Approval History HPP 1'])

@section('content')
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Approval History &amp; Audit Trail FORM HPP 1</h1>
            <p class="text-xs text-slate-500 mt-1">Rekam jejak penandatangan (Membuat, Mengetahui, Menyetujui), tanggal pengajuan, persetujuan, alasan penolakan, dan histori revisi.</p>
        </div>
        <a href="{{ route('hpp.index') }}" class="px-4 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl">
            &larr; Daftar HPP 1
        </a>
    </div>

    <form method="GET" action="{{ route('hpp.approvals.history') }}" class="bg-white rounded-2xl p-4 border border-slate-200 grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nomor HPP 1 / proyek / customer..." class="px-3 py-2 border border-slate-300 rounded-xl">
        <select name="status" class="px-3 py-2 border border-slate-300 rounded-xl">
            <option value="">Semua Status</option>
            @foreach(['Draft', 'Preview', 'Waiting for Signature', 'Partially Approved', 'Revision Requested', 'Rejected', 'Approved', 'Amended'] as $st)
                <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
            @endforeach
        </select>
        <div class="flex gap-2">
            <button type="submit" class="px-4 py-2 bg-slate-800 text-white font-bold rounded-xl">Filter</button>
            <a href="{{ route('hpp.approvals.history') }}" class="px-3 py-2 bg-slate-100 text-slate-700 font-semibold rounded-xl">Reset</a>
        </div>
    </form>

    <!-- Document Matrix -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Nomor HPP 1</th>
                        <th class="px-4 py-3">Proyek &amp; Pembuat</th>
                        <th class="px-4 py-3">Tanggal Pengajuan</th>
                        <th class="px-4 py-3">Penandatangan &amp; Kelompok</th>
                        <th class="px-4 py-3">Status Dokumen</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($documents as $doc)
                        @php
                            $rev = $doc->currentRevision;
                        @endphp
                        <tr class="align-top hover:bg-slate-50/70">
                            <td class="px-4 py-3">
                                <a href="{{ route('hpp.show', $doc->id) }}" class="font-mono font-bold text-[#007c36] hover:underline">{{ $rev?->document_number ?? $doc->base_document_number }}</a>
                                <div class="text-[10px] text-slate-500">{{ $doc->revisions->count() }} Revisi tersimpan</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $rev?->project_name }}</div>
                                <div class="text-[11px] text-slate-500">Atas Nama: {{ $doc->displayOwnerName() }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div>{{ $rev?->submitted_at?->format('d/m/Y H:i') ?? 'Belum diajukan' }}</div>
                                @if($rev?->approved_at)
                                    <div class="text-[10px] text-emerald-700 font-semibold">Disetujui: {{ $rev->approved_at->format('d/m/Y H:i') }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 space-y-1">
                                @if($rev)
                                    @foreach($rev->signers as $signer)
                                        <div class="flex flex-wrap items-center justify-between gap-2 p-1.5 rounded bg-slate-50 border border-slate-200">
                                            <span>
                                                <strong class="uppercase text-[10px] text-slate-600">[{{ $signer->groupLabel() }}]</strong>
                                                {{ $signer->name }} ({{ $signer->position }})
                                            </span>
                                            <span class="text-[10px] font-bold {{ $signer->status === 'approved' ? 'text-emerald-700' : ($signer->status === 'rejected' ? 'text-rose-700' : 'text-amber-700') }}">
                                                {{ strtoupper($signer->status) }}
                                                @if($signer->signed_at) &bull; {{ $signer->signed_at->format('d/m/Y H:i') }} @endif
                                            </span>
                                        </div>
                                        @if($signer->decision_notes)
                                            <div class="text-[10px] text-rose-700 pl-2">Catatan: {{ $signer->decision_notes }}</div>
                                        @endif
                                    @endforeach
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-800">{{ $doc->status }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada riwayat dokumen HPP 1.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($documents->hasPages())
            <div class="px-4 py-3 border-t border-slate-100">{{ $documents->links() }}</div>
        @endif
    </div>

    <!-- Chronological Activity Log -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-3">
        <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Log Aktivitas Persetujuan Terbaru</h2>
        <div class="space-y-2 text-xs">
            @forelse($recentLogs as $log)
                @php
                    $isSignerDecision = $log->hpp_signer_id !== null || in_array($log->action, ['approved', 'rejected', 'revision_requested'], true);
                    $visibleActorName = ($isSignerDecision || auth()->user()->canViewDocumentAudit())
                        ? $log->actor_name
                        : ($log->document?->displayOwnerName() ?? '-');
                @endphp
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex flex-col md:flex-row md:items-center md:justify-between gap-2">
                    <div>
                        <span class="font-mono font-bold text-slate-900">{{ $log->revision?->document_number ?? '-' }}</span>
                        <span class="mx-1.5 px-2 py-0.5 rounded bg-slate-200 text-slate-700 font-bold text-[10px] uppercase">{{ $log->action }}</span>
                        <span class="font-semibold text-slate-800">{{ $visibleActorName }}</span>
                        @if($log->signer_group)
                            <span class="text-slate-500">({{ ucfirst($log->signer_group) }})</span>
                        @endif
                        <div class="text-slate-600 mt-0.5">{{ $log->notes }}</div>
                    </div>
                    <div class="text-[11px] text-slate-400 whitespace-nowrap">
                        {{ $log->created_at?->format('d/m/Y H:i') }} WIB
                    </div>
                </div>
            @empty
                <div class="text-slate-400">Belum ada log aktivitas persetujuan.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
