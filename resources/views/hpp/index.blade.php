@extends('layouts.app', ['breadcrumb' => 'Daftar FORM HPP 1'])

@section('content')
<div class="space-y-6">
    <!-- Top Header & Quick Actions -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-100 text-emerald-800 border border-emerald-200">
                    Divisi Bisnis &bull; Confidential
                </span>
                <span class="text-xs text-slate-400">PT Sarana Logistik Indonesia</span>
            </div>
            <h1 class="text-2xl font-black text-slate-900 mt-1">FORM HPP 1 Retail (Harga Pokok Penjualan 1)</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Pengelolaan dokumen HPP 1, perhitungan kondisi pengiriman dinamis, Single Editor Lock, riwayat edit, dan persetujuan bertingkat.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(auth()->user()->canAccessHpp() || $pendingSignCount > 0)
                <a href="{{ route('hpp.approvals.inbox') }}"
                   class="px-4 py-2.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl shadow-xs flex items-center gap-2">
                    <span>Kotak Persetujuan HPP 1</span>
                    @if($pendingSignCount > 0)
                        <span class="px-2 py-0.5 rounded-full bg-rose-600 text-white text-[10px]">{{ $pendingSignCount }}</span>
                    @endif
                </a>
            @endif
            @if(auth()->user()->canCreateHpp())
                <a href="{{ route('hpp.create') }}"
                   class="px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-md transition">
                    + Buat FORM HPP 1
                </a>
            @endif
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('hpp.index') }}" class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
        <div class="lg:col-span-2">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nomor HPP 1, customer, proyek, atau barang..."
                   class="w-full px-3.5 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36]">
        </div>
        <div>
            <select name="project_id" class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
                <option value="">-- Semua Proyek --</option>
                @foreach($projects as $proj)
                    <option value="{{ $proj->id }}" @selected((string) request('project_id') === (string) $proj->id)>{{ $proj->code }} &mdash; {{ $proj->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <select name="status" class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
                <option value="">-- Semua Status --</option>
                @foreach($statuses as $st)
                    <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl">Filter</button>
            <a href="{{ route('hpp.index') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-xl">Reset</a>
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
                        <th class="px-4 py-3">Barang &amp; Qty</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Pembuat</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($documents as $doc)
                        @php
                            $rev = $doc->currentRevision;
                            $statusLabel = $doc->displayStatusLabel();
                            $badgeClass = match ($statusLabel) {
                                'Dokumen Selesai' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                'Menunggu Approval' => 'bg-amber-100 text-amber-800 border-amber-200',
                                'Dibatalkan' => 'bg-rose-100 text-rose-800 border-rose-200',
                                default => 'bg-slate-100 text-slate-700 border-slate-200',
                            };
                            $activeLock = $doc->getValidActiveLock();
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900 font-mono">{{ $rev?->document_number ?? $doc->base_document_number }}</div>
                                <div class="text-[10px] text-slate-500">Revisi {{ $doc->current_revision_number }} &bull; {{ $rev?->document_date?->format('d/m/Y') ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900">{{ $rev?->customer_name ?: '-' }}</div>
                                <div class="text-[11px] text-slate-500">{{ $doc->project?->code }} &mdash; {{ $rev?->project_name ?: '-' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-800">{{ $rev?->item_name ?: '-' }}</div>
                                @if($rev && $rev->quantity !== null)
                                    <div class="text-[10px] text-slate-500">{{ number_format((float) $rev->quantity, 0, ',', '.') }} {{ $rev->unit }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 space-y-1">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $badgeClass }}">{{ $statusLabel }}</span>
                                @if($activeLock && !$doc->isFinalCompleted() && !$doc->isCancelled())
                                    <div class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-800 border border-indigo-200 text-[9.5px] font-bold">
                                        <span>Sedang Diedit</span>
                                        <span>&bull; {{ $activeLock->lockedByUser?->name ?? 'Editor' }}</span>
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900 uppercase">{{ $doc->displayOwnerName() }}</div>
                                <div class="text-[10px] text-slate-500">
                                    Terakhir diubah {{ ($doc->last_modified_at ?? $doc->updated_at)?->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') }}
                                    @if($doc->last_modified_at || $doc->last_modified_by_name)
                                        oleh <strong>{{ $doc->displayLastModifiedByFor(auth()->user()) }}</strong>.
                                    @endif
                                </div>
                            </td>
                            @php
                                $lockedByAnotherUser = $activeLock
                                    && !$doc->isFinalCompleted()
                                    && !$doc->isCancelled()
                                    && (int) $activeLock->locked_by_user_id !== (int) auth()->id();
                                $canOpenDirectEdit = $rev
                                    && $rev->isEditable()
                                    && !$doc->isCancelled()
                                    && !$doc->isFinalCompleted()
                                    && !$lockedByAnotherUser
                                    && $doc->canBeEditedBy(auth()->user());
                                $openDocUrl = $canOpenDirectEdit ? route('hpp.edit', $doc->id) : route('hpp.show', $doc->id);
                            @endphp
                            <td class="px-4 py-3 text-right space-x-1.5 whitespace-nowrap">
                                <a href="{{ $openDocUrl }}"
                                   class="inline-flex px-3 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-lg text-[11px]">
                                    Buka Dokumen
                                </a>
                                @if(!$doc->isCancelled())
                                    <a href="{{ route('hpp.pdf.download', $doc->id) }}"
                                       class="inline-flex px-3 py-1.5 {{ $doc->isFinalCompleted() ? 'bg-slate-800 hover:bg-slate-900 text-white' : 'bg-amber-500 hover:bg-amber-600 text-slate-900' }} font-bold rounded-lg text-[11px]">
                                        {{ $doc->isFinalCompleted() ? 'Download PDF' : 'Download PDF (Draft)' }}
                                    </a>
                                @endif
                                @if($doc->canBeDeletedBy(auth()->user()))
                                    <form method="POST" action="{{ route('hpp.destroy', $doc->id) }}" class="inline-block"
                                          onsubmit="return confirm('Hapus permanen dokumen HPP 1 {{ $rev?->document_number ?? $doc->base_document_number }}? Tindakan ini tidak dapat dibatalkan.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="inline-flex px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold rounded-lg text-[11px] transition">
                                            Hapus
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-12 text-center text-slate-400">
                                Belum ada dokumen FORM HPP 1. Klik <strong>+ Buat FORM HPP 1</strong> untuk memulai pengajuan baru.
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
