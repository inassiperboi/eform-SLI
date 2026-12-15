@extends('layouts.app', ['breadcrumb' => 'Daftar FORM HPP 1'])

@section('content')
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">FORM HPP 1 &mdash; Harga Pokok Penjualan 1</h1>
            <p class="text-xs text-slate-500 mt-1">Dokumen perhitungan HPP Logistik, Material, Alternatif Kondisi Pengiriman, dan Persetujuan Berjenjang (Rahasia Internal Divisi Bisnis).</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($pendingSignCount > 0)
                <a href="{{ route('hpp.approvals.inbox') }}" class="inline-flex items-center px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-xs transition">
                    <span>{{ $pendingSignCount }} Menunggu Tanda Tangan Anda</span>
                </a>
            @endif
            <a href="{{ route('hpp.approvals.history') }}" class="inline-flex items-center px-3.5 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold rounded-xl transition">
                Approval History
            </a>
            @if(auth()->user()->canCreateHpp())
                <a href="{{ route('hpp.create') }}" class="inline-flex items-center px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-sm transition">
                    + Buat FORM HPP 1 Baru
                </a>
            @endif
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('hpp.index') }}" class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs grid grid-cols-1 md:grid-cols-4 gap-3 text-xs">
        <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Cari Dokumen / Customer / Barang</label>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Nomor HPP 1, proyek, customer..."
                   class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36]">
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Proyek</label>
            <select name="project_id" class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                <option value="">Semua Proyek</option>
                @foreach($projects as $proj)
                    <option value="{{ $proj->id }}" @selected((string) request('project_id') === (string) $proj->id)>{{ $proj->code }} &mdash; {{ $proj->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Status Dokumen</label>
            <select name="status" class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                <option value="">Semua Status</option>
                @foreach($statuses as $st)
                    <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end gap-2">
            <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-xl transition">Filter</button>
            <a href="{{ route('hpp.index') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-xl transition">Reset</a>
        </div>
    </form>

    <!-- Document Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Nomor HPP 1 &amp; Rev</th>
                        <th class="px-4 py-3">Customer &amp; Proyek</th>
                        <th class="px-4 py-3">Barang &amp; QTY</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Pembuat</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($documents as $doc)
                        @php
                            $rev = $doc->currentRevision;
                            $badgeClass = match ($doc->status) {
                                'Approved' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                'Waiting for Signature', 'Partially Approved' => 'bg-amber-100 text-amber-800 border-amber-200',
                                'Preview' => 'bg-sky-100 text-sky-800 border-sky-200',
                                'Revision Requested' => 'bg-orange-100 text-orange-800 border-orange-200',
                                'Rejected' => 'bg-rose-100 text-rose-800 border-rose-200',
                                'Amended' => 'bg-purple-100 text-purple-800 border-purple-200',
                                default => 'bg-slate-100 text-slate-700 border-slate-200',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900 font-mono">{{ $rev?->document_number ?? $doc->base_document_number }}</div>
                                <div class="text-[10px] text-slate-500">Revisi {{ $doc->current_revision_number }} &bull; {{ $rev?->document_date?->format('d/m/Y') }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900">{{ $rev?->customer_name ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500">{{ $doc->project?->code }} &mdash; {{ $rev?->project_name }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-800">{{ $rev?->item_name ?? '-' }}</div>
                                @if($rev && $rev->quantity !== null)
                                    <div class="text-[10px] text-slate-500">{{ number_format((float) $rev->quantity, 0, ',', '.') }} {{ $rev->unit }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $badgeClass }}">{{ $doc->status }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-800">{{ $doc->displayOwnerName() }}</div>
                                <div class="text-[10px] text-slate-500">
                                    Terakhir diubah {{ ($doc->last_modified_at ?? $doc->updated_at)?->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') }}
                                    @if($doc->last_modified_at || $doc->last_modified_by_name)
                                        oleh <strong>{{ $doc->displayLastModifiedByFor(auth()->user()) }}</strong>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                                <a href="{{ route('hpp.show', $doc->id) }}" class="inline-flex px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-lg">Detail</a>
                                @if($rev && $rev->isEditable() && $doc->canBeEditedBy(auth()->user()))
                                    <a href="{{ route('hpp.edit', $doc->id) }}" class="inline-flex px-2.5 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-semibold rounded-lg">Buka Editor PDF</a>
                                @endif
                                <a href="{{ route('hpp.versions.index', $doc->id) }}" class="inline-flex px-2.5 py-1 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-semibold rounded-lg">V{{ $doc->current_version_number ?: 1 }}</a>
                                <a href="{{ route('hpp.pdf.download', $doc->id) }}" class="inline-flex px-2.5 py-1 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-lg">Download PDF</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-400">
                                Belum ada dokumen FORM HPP 1. Klik <strong>Buat FORM HPP 1 Baru</strong> untuk memulai.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($documents->hasPages())
            <div class="px-4 py-3 border-t border-slate-100">
                {{ $documents->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
