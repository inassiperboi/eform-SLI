@extends('layouts.app', ['breadcrumb' => $revision->document_number])

@section('content')
<div x-data="{ showAmendModal: false, showCancelModal: false, showForceUnlockModal: false, historyDrawerOpen: false, viewMode: '{{ !empty($pdfPreviewHtml) ? 'pdf' : 'data' }}' }" class="space-y-6">
    @php
        $statusLabel = $document->displayStatusLabel();
        $statusBadgeClass = match ($statusLabel) {
            'Dokumen Selesai' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            'Menunggu Approval' => 'bg-amber-100 text-amber-800 border-amber-200',
            'Dibatalkan' => 'bg-rose-100 text-rose-800 border-rose-200',
            default => 'bg-slate-100 text-slate-700 border-slate-200',
        };
        $lockedByOther = $activeLock && (int) $activeLock->locked_by_user_id !== (int) auth()->id();
    @endphp

    <!-- Header Bar -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('hpp.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800">&larr; Daftar HPP 1</a>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-900 text-white font-mono">{{ $revision->document_number }}</span>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $statusBadgeClass }}">{{ $statusLabel }}</span>
                @if($document->isFinalCompleted() && $revision->archived_pdf_path)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-700 text-white">Arsip PDF Final Terkunci</span>
                @endif
            </div>
            <h1 class="text-xl font-bold text-slate-900 mt-1">{{ $revision->project_name ?: '-' }} &mdash; {{ $revision->customer_name ?: '-' }}</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Barang: <strong>{{ $revision->item_name ?: '-' }}</strong>
                @if($revision->quantity !== null)
                    ({{ number_format((float) $revision->quantity, 0, ',', '.') }} {{ $revision->unit }})
                @endif
                &bull; Atas Nama: <strong>{{ $document->displayOwnerName() }}</strong> &bull; {{ $revision->document_date?->translatedFormat('d F Y') ?? '-' }}
                <br>
                <span class="text-[11px] text-slate-600">
                    Terakhir diubah <strong>{{ ($document->last_modified_at ?? $document->updated_at)?->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') }}</strong>
                    @if($document->last_modified_at || $document->last_modified_by_name)
                        oleh <strong>{{ $document->displayLastModifiedByFor(auth()->user()) }}</strong>.
                    @endif
                </span>
                @if($document->isFinalCompleted() && $document->completed_at)
                    <span class="text-[11px] text-emerald-700 font-semibold block">
                        Selesai pada {{ $document->completed_at->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') }} WIB
                    </span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($actionableSigner)
                <a href="{{ route('hpp.approval.show', $document->id) }}" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-sm">
                    Tanda Tangani Sekarang
                </a>
            @endif

            @if($revision->id === $document->current_revision_id && $revision->isEditable() && !$document->isCancelled() && !$document->isFinalCompleted() && $document->canBeEditedBy(auth()->user()))
                @if($lockedByOther)
                    <span class="px-4 py-2 bg-slate-100 text-slate-400 border border-slate-200 text-xs font-bold rounded-xl cursor-not-allowed">
                        Sedang Diedit ({{ $activeLock->lockedByUser?->name }})
                    </span>
                @else
                    <a href="{{ route('hpp.edit', $document->id) }}" class="px-4 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold rounded-xl">
                        Edit Dokumen
                    </a>
                    <form method="POST" action="{{ route('hpp.submit', $document->id) }}" onsubmit="return confirm('Kirim dokumen untuk tanda tangan sekarang? Dokumen akan masuk ke status Menunggu Approval.');">
                        @csrf
                        <button type="submit" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs">
                            Ajukan Tanda Tangan
                        </button>
                    </form>
                @endif
            @endif

            @if(!$document->isFinalCompleted() && !$document->isCancelled() && $document->canBeEditedBy(auth()->user()))
                <button type="button" @click="showCancelModal = true" class="px-3.5 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold rounded-xl">
                    Batalkan Dokumen
                </button>
            @endif

            @if($revision->id === $document->current_revision_id && $document->isFinalCompleted() && $document->canBeEditedBy(auth()->user()))
                <button type="button" @click="showAmendModal = true" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold rounded-xl shadow-xs">
                    Buat Amendment / Revisi Baru
                </button>
            @endif

            <button type="button" @click="historyDrawerOpen = true" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 text-xs font-bold rounded-xl">
                Riwayat Edit
            </button>

            @if(!$document->isCancelled())
                <a href="{{ route('hpp.pdf.download', [$document->id, 'revision_id' => $revision->id]) }}"
                   class="px-4 py-2 {{ ($document->isFinalCompleted() || $revision->status === \App\Models\HppDocument::STATUS_APPROVED) ? 'bg-slate-900 hover:bg-slate-800 text-white' : 'bg-amber-500 hover:bg-amber-600 text-slate-900' }} text-xs font-bold rounded-xl shadow-xs">
                    {{ ($document->isFinalCompleted() || $revision->status === \App\Models\HppDocument::STATUS_APPROVED) ? 'Download PDF' : 'Download PDF (Draft)' }}
                </a>
            @endif

            @if($document->canBeDeletedBy(auth()->user()))
                <form method="POST" action="{{ route('hpp.destroy', $document->id) }}"
                      onsubmit="return confirm('Hapus permanen dokumen HPP 1 {{ $revision->document_number }}? Tindakan ini tidak dapat dibatalkan.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-3.5 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold rounded-xl">
                        Hapus Dokumen
                    </button>
                </form>
            @endif
        </div>
    </div>

    <!-- Single Editor Lock Status Banner -->
    @if($activeLock && !$document->isFinalCompleted() && !$document->isCancelled())
        <div class="rounded-2xl p-4 border text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3 {{ $lockedByOther ? 'bg-amber-50 border-amber-300 text-amber-950' : 'bg-indigo-50 border-indigo-200 text-indigo-950' }}">
            <div class="space-y-0.5">
                <div class="font-bold">
                    @if($lockedByOther)
                        Dokumen sedang diedit oleh {{ $activeLock->lockedByUser?->name ?? 'Pengguna lain' }}. Silakan tunggu hingga pengguna tersebut selesai mengedit.
                    @else
                        Anda sedang memegang kunci edit aktif pada dokumen ini (Mode Read-Only pada halaman ini).
                    @endif
                </div>
                <div class="text-[11px] opacity-80">
                    Editor: <strong>{{ $activeLock->lockedByUser?->name ?? '-' }}</strong>
                    &bull; Mulai mengedit: {{ $activeLock->locked_at?->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i:s') }} WIB
                    &bull; Status: <strong>Terkunci (Single Editor Lock)</strong>
                </div>
            </div>
            <div class="flex items-center gap-2">
                @if(!$lockedByOther)
                    <form method="POST" action="{{ route('hpp.lock.release', $document->id) }}">
                        @csrf
                        <button type="submit" class="px-3.5 py-1.5 bg-indigo-700 hover:bg-indigo-800 text-white font-bold rounded-xl">
                            Lepas Kunci Saya
                        </button>
                    </form>
                @elseif(auth()->user()->isAdmin())
                    <button type="button" @click="showForceUnlockModal = true" class="px-3.5 py-1.5 bg-rose-700 hover:bg-rose-800 text-white font-bold rounded-xl">
                        Admin: Lepas Kunci Paksa
                    </button>
                @endif
            </div>
        </div>
    @endif

    <!-- Cancelled Status Banner -->
    @if($document->isCancelled())
        <div class="rounded-2xl p-4 bg-rose-50 border border-rose-200 text-rose-900 text-xs space-y-1">
            <div class="font-bold">Dokumen Dibatalkan (Mode Read-Only)</div>
            <div>
                Dibatalkan oleh <strong>{{ $document->cancelledByUser?->name ?? '-' }}</strong>
                @if($document->cancelled_at)
                    pada {{ $document->cancelled_at->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') }} WIB
                @endif
                @if($document->cancel_reason)
                    &bull; Alasan: <em>"{{ $document->cancel_reason }}"</em>
                @endif
            </div>
        </div>
    @endif

    <!-- Collaboration / Contributors Panel (Multi-User Shared Document) -->
    @include('hpp._contributors')

    <!-- Revision Switcher & Comparison Selector -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs flex flex-wrap items-center justify-between gap-3 text-xs">
        <div class="flex flex-wrap items-center gap-2">
            <span class="font-bold text-slate-600">Riwayat Revisi:</span>
            @foreach($document->revisions as $revOption)
                <a href="{{ route('hpp.show', [$document->id, 'revision_id' => $revOption->id]) }}"
                   class="px-3 py-1.5 rounded-xl font-bold border transition {{ $revOption->id === $revision->id ? 'bg-[#007c36] text-white border-[#007c36]' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100' }}">
                    Rev.{{ $revOption->revision_number }} ({{ $revOption->document_number }}) &mdash; {{ $revOption->status }}
                </a>
            @endforeach
        </div>

        @if($document->revisions->count() > 1)
            <form method="GET" action="{{ route('hpp.show', $document->id) }}" class="flex items-center gap-2">
                <input type="hidden" name="revision_id" value="{{ $revision->id }}">
                <span class="text-slate-500 font-semibold">Bandingkan dengan:</span>
                <select name="compare_with" onchange="this.form.submit()" class="px-2.5 py-1.5 border border-slate-300 rounded-lg bg-white">
                    <option value="">Otomatis (Revisi Sebelumnya)</option>
                    @foreach($document->revisions as $cmpOpt)
                        @if($cmpOpt->id !== $revision->id)
                            <option value="{{ $cmpOpt->id }}" @selected($compareAgainst && $compareAgainst->id === $cmpOpt->id)>
                                Rev.{{ $cmpOpt->revision_number }} ({{ $cmpOpt->document_number }})
                            </option>
                        @endif
                    @endforeach
                </select>
            </form>
        @endif
    </div>

    <!-- Diff Comparison Panel (Requirement 7) -->
    @if($compareDiff && $compareAgainst)
        <div class="bg-white rounded-2xl p-6 border border-amber-300 shadow-xs space-y-4 text-xs">
            <div class="flex items-center justify-between border-b border-amber-100 pb-2">
                <h2 class="text-sm font-bold text-amber-900">
                    Perbandingan Perubahan Data: {{ $compareAgainst->document_number }} &rarr; {{ $revision->document_number }}
                </h2>
                <span class="text-[11px] text-amber-700">{{ $revision->revision_summary }}</span>
            </div>

            @php
                $totalChanges = count($compareDiff['header_changes']) + count($compareDiff['logistics_changes']) + count($compareDiff['material_changes']) + count($compareDiff['alternative_changes']);
            @endphp

            @if($totalChanges === 0)
                <p class="text-slate-500">Tidak ada perbedaan nilai antara kedua revisi ini.</p>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach([
                        ['title' => 'Perubahan Informasi Header', 'items' => $compareDiff['header_changes'], 'isHeader' => true],
                        ['title' => 'Perubahan Item Logistik', 'items' => $compareDiff['logistics_changes'], 'isHeader' => false],
                        ['title' => 'Perubahan Item Material', 'items' => $compareDiff['material_changes'], 'isHeader' => false],
                        ['title' => 'Perubahan Total Alternatif HPP 1', 'items' => $compareDiff['alternative_changes'], 'isHeader' => false],
                    ] as $section)
                        @if(count($section['items']) > 0)
                            <div class="p-3 rounded-xl bg-amber-50/50 border border-amber-200 space-y-2">
                                <div class="font-bold text-slate-800">{{ $section['title'] }}</div>
                                @foreach($section['items'] as $chg)
                                    <div class="p-2 bg-white rounded-lg border border-slate-200">
                                        <div class="font-semibold text-slate-800">{{ $chg['label'] }}</div>
                                        <div class="flex flex-wrap items-center gap-2 mt-1 text-[11px]">
                                            <span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 line-through">{{ $chg['old'] ?? '(Baru)' }}</span>
                                            <span>&rarr;</span>
                                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 font-bold">{{ $chg['new'] ?? '(Dihapus)' }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    <!-- View Mode Switcher & Official PDF Layout Preview -->
    @if(!empty($pdfPreviewHtml))
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 bg-[#fbf9f5] border-b border-[#e5e0d4]">
                <div class="flex items-center gap-2 text-xs">
                    <button type="button" @click="viewMode = 'pdf'"
                            :class="viewMode === 'pdf' ? 'bg-[#007c36] text-white shadow-xs' : 'bg-white text-slate-700 border border-slate-300 hover:bg-slate-50'"
                            class="px-3.5 py-1.5 rounded-xl font-bold transition">
                        Layout Dokumen (PDF)
                    </button>
                    <button type="button" @click="viewMode = 'data'"
                            :class="viewMode === 'data' ? 'bg-[#007c36] text-white shadow-xs' : 'bg-white text-slate-700 border border-slate-300 hover:bg-slate-50'"
                            class="px-3.5 py-1.5 rounded-xl font-bold transition">
                        Rincian Tabel &amp; Rekap
                    </button>
                </div>
                <span class="text-[11px] font-semibold text-slate-500">Mode Read-Only &bull; Pratinjau layout resmi PDF HPP 1</span>
            </div>

            <div x-show="viewMode === 'pdf'" class="p-2 sm:p-4 bg-slate-100/80">
                <div class="max-w-[1120px] mx-auto bg-white shadow-lg rounded-sm border border-slate-300 overflow-hidden">
                    <iframe srcdoc="{{ $pdfPreviewHtml }}"
                            class="w-full min-h-[1120px] border-0 bg-white block"
                            onload="try { const h = this.contentWindow.document.documentElement.scrollHeight; if (h > 400) { this.style.height = Math.max(h + 36, 1120) + 'px'; } } catch (e) {}"
                            sandbox="allow-same-origin"
                            title="Preview Layout Dokumen PDF FORM HPP 1"></iframe>
                </div>
            </div>
        </div>
    @endif

    <div x-show="viewMode === 'data'" x-cloak class="space-y-6">
    <!-- Bagian A: Logistik & Bagian B: Material -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-5 text-xs">
        <div class="space-y-2">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                <h2 class="text-sm font-bold text-slate-900">Bagian A &mdash; Logistik</h2>
                <span class="text-slate-500">Asal Pemuatan: <strong>{{ $revision->loading_origin ?: '-' }}</strong></span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 border-y border-slate-200 text-[10px] font-bold uppercase text-slate-600">
                        <tr>
                            <th class="p-2 text-center w-10">Opsi</th>
                            <th class="p-2 text-left">Nama Item</th>
                            <th class="p-2 text-left">Supplier</th>
                            <th class="p-2 text-center">Bulan Penawaran</th>
                            <th class="p-2 text-right">Harga Vendor</th>
                            <th class="p-2 text-center">Konversi</th>
                            <th class="p-2 text-right bg-emerald-50 text-emerald-900">Harga HPP 1</th>
                            <th class="p-2 text-left">Kondisi &amp; Pajak</th>
                            <th class="p-2 text-left">Ket. Tambahan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($revision->logisticsItems as $logItem)
                            <tr>
                                <td class="p-2 text-center font-bold">{{ $logItem->option_number }}</td>
                                <td class="p-2 font-semibold text-slate-900">{{ $logItem->item_name }}</td>
                                <td class="p-2">{{ $logItem->supplier_name ?: '-' }}</td>
                                <td class="p-2 text-center">{{ $logItem->offer_month ?: ($logItem->offer_date?->translatedFormat('F Y') ?? '-') }}</td>
                                <td class="p-2 text-right font-mono">Rp {{ number_format((float) $logItem->price, 0, ',', '.') }} /{{ $logItem->price_unit }}</td>
                                <td class="p-2 text-center font-mono text-[10px]">&times;{{ rtrim(rtrim(number_format((float) ($logItem->qty_factor ?: 1), 2, ',', '.'), '0'), ',') }} &divide;{{ rtrim(rtrim(number_format((float) ($logItem->conversion_quantity ?: 1), 2, ',', '.'), '0'), ',') }}</td>
                                <td class="p-2 text-right font-mono font-bold bg-emerald-50/50 text-emerald-900">Rp {{ number_format((float) $logItem->hpp1_amount, 0, ',', '.') }} /{{ $logItem->hpp1_unit ?: ($revision->unit ?: 'sak') }}</td>
                                <td class="p-2 text-[11px]">{{ $logItem->price_condition ?: '-' }} {{ $logItem->tax_inclusion ? '(' . $logItem->tax_inclusion . ')' : '' }}</td>
                                <td class="p-2 text-slate-500">{{ $logItem->additional_note ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="p-4 text-center text-slate-400">Belum ada baris logistik.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="space-y-2">
            <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">{{ $revision->material_section_title ?: 'Bagian B — Material / Semen' }}</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 border-y border-slate-200 text-[10px] font-bold uppercase text-slate-600">
                        <tr>
                            <th class="p-2 text-center w-10">Opsi</th>
                            <th class="p-2 text-left">Nama Item</th>
                            <th class="p-2 text-left">Supplier</th>
                            <th class="p-2 text-right">Harga Vendor</th>
                            <th class="p-2 text-right bg-emerald-50 text-emerald-900">Harga HPP 1</th>
                            <th class="p-2 text-left">Kondisi Harga</th>
                            <th class="p-2 text-left">SO Tujuan</th>
                            <th class="p-2 text-left">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($revision->materialItems as $matItem)
                            <tr>
                                <td class="p-2 text-center font-bold">{{ $matItem->option_number }}</td>
                                <td class="p-2 font-semibold text-slate-900">{{ $matItem->item_name }}</td>
                                <td class="p-2">{{ $matItem->supplier_name ?: '-' }}</td>
                                <td class="p-2 text-right font-mono">Rp {{ number_format((float) $matItem->price, 0, ',', '.') }} /{{ $matItem->unit }}</td>
                                <td class="p-2 text-right font-mono font-bold bg-emerald-50/50 text-emerald-900">Rp {{ number_format((float) ($matItem->hpp1_price ?: $matItem->price), 0, ',', '.') }} /{{ $matItem->hpp1_unit ?: $matItem->unit }}</td>
                                <td class="p-2">{{ $matItem->price_condition ?: '-' }}</td>
                                <td class="p-2">{{ $matItem->so_destination ?: '-' }}</td>
                                <td class="p-2 text-slate-500">{{ $matItem->note ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="p-4 text-center text-slate-400">Belum ada baris material.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Alternatives & Final HPP 1 Summary -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <h2 class="text-sm font-bold text-slate-900">Ringkasan Alternatif &amp; Hasil Perhitungan HPP 1</h2>
            <span class="text-xs text-slate-500">
                {{ $revision->additional_cost_label ?: 'Biaya Tambahan' }}:
                @if($revision->material_additional_cost_percent !== null || $revision->logistics_additional_cost_percent !== null)
                    Semen <strong>{{ rtrim(rtrim(number_format((float) ($revision->material_additional_cost_percent ?? $revision->additional_cost_percent), 2, ',', '.'), '0'), ',') }}%</strong>
                    &bull; Logistik <strong>{{ rtrim(rtrim(number_format((float) ($revision->logistics_additional_cost_percent ?? $revision->additional_cost_percent), 2, ',', '.'), '0'), ',') }}%</strong>
                @else
                    <strong>{{ rtrim(rtrim(number_format((float) $revision->additional_cost_percent, 2, ',', '.'), '0'), ',') }}%</strong>
                @endif
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 border-y border-slate-200 text-[10px] font-bold uppercase text-slate-600">
                    <tr>
                        <th class="p-2.5 text-left">Material &amp; Kondisi Harga</th>
                        <th class="p-2.5 text-left">Kondisi Pengiriman</th>
                        <th class="p-2.5 text-left">SO Tujuan</th>
                        <th class="p-2.5 text-right">Material</th>
                        <th class="p-2.5 text-right">Logistik</th>
                        <th class="p-2.5 text-right">Subtotal</th>
                        <th class="p-2.5 text-right">Biaya Tambahan</th>
                        <th class="p-2.5 text-right bg-emerald-50 text-emerald-900">Total HPP 1 (Round Up)</th>
                        <th class="p-2.5 text-center">Dok. Akhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($revision->shippingAlternatives as $alt)
                        <tr class="{{ $alt->is_selected_for_final ? 'bg-sky-50/40' : '' }}">
                            <td class="p-2.5">
                                <div class="font-bold text-slate-900">{{ $alt->material_name }}</div>
                                <div class="text-[10px] text-slate-500">{{ $alt->material_price_condition ?: '-' }}</div>
                            </td>
                            <td class="p-2.5">
                                <div class="font-semibold text-purple-900">Biaya Logistik</div>
                                <div class="text-[10px] text-slate-600">{{ $alt->shipping_condition_name }}</div>
                            </td>
                            <td class="p-2.5">{{ $alt->so_destination ?: '-' }}</td>
                            <td class="p-2.5 text-right font-mono">Rp {{ number_format((float) $alt->material_unit_price, 2, ',', '.') }}</td>
                            <td class="p-2.5 text-right font-mono">Rp {{ number_format((float) $alt->logistics_unit_price, 2, ',', '.') }}</td>
                            <td class="p-2.5 text-right font-mono font-semibold">Rp {{ number_format((float) $alt->subtotal_hpp1, 2, ',', '.') }}</td>
                            <td class="p-2.5 text-right font-mono text-amber-700">
                                <div>Rp {{ number_format((float) $alt->additional_cost_amount, 2, ',', '.') }}</div>
                                @if($alt->material_additional_cost_percent !== null && $alt->logistics_additional_cost_percent !== null && abs((float) $alt->material_additional_cost_percent - (float) $alt->logistics_additional_cost_percent) > 0.0001)
                                    <div class="text-[9.5px] text-slate-500">
                                        Semen {{ rtrim(rtrim(number_format((float) $alt->material_additional_cost_percent, 2, ',', '.'), '0'), ',') }}% &bull; Log {{ rtrim(rtrim(number_format((float) $alt->logistics_additional_cost_percent, 2, ',', '.'), '0'), ',') }}%
                                    </div>
                                @else
                                    <span class="text-[10px] text-slate-400">({{ rtrim(rtrim(number_format((float) $alt->additional_cost_percent, 2, ',', '.'), '0'), ',') }}%)</span>
                                @endif
                            </td>
                            <td class="p-2.5 text-right font-mono font-extrabold text-emerald-900 bg-emerald-50">
                                Rp {{ number_format((float) $alt->total_hpp1, 0, ',', '.') }} /{{ $alt->unit }}
                            </td>
                            <td class="p-2.5 text-center">
                                @if($alt->is_selected_for_final)
                                    <span class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 font-bold text-[10px]">Dipilih</span>
                                @else
                                    <span class="text-slate-400 text-[10px]">Opsional</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="p-6 text-center text-slate-400">Belum ada alternatif perhitungan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    </div> <!-- End viewMode data -->

    <!-- Signers & Approval Timeline (Compact below large PDF layout) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-2xs space-y-2.5 text-[11px]">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2">
                <h2 class="text-xs font-bold text-slate-900">Status Penandatangan ({{ $revision->approval_mode === 'parallel' ? 'Paralel' : 'Berurutan' }})</h2>
                <div class="flex flex-wrap gap-1 text-[9.5px]">
                    @foreach($groupProgress as $gp)
                        <span class="px-2 py-0.5 rounded-full font-bold {{ $gp['total'] > 0 && $gp['done'] === $gp['total'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">
                            {{ $gp['label'] }}: {{ $gp['done'] }}/{{ $gp['total'] }}
                        </span>
                    @endforeach
                </div>
            </div>
            <div class="space-y-1.5 max-h-56 overflow-y-auto pr-1">
                @foreach($revision->signers as $signer)
                    <div class="p-2 rounded-lg border border-slate-200 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[9.5px] font-bold uppercase">{{ $signer->groupLabel() }} #{{ $signer->order_index }}</span>
                                <span class="font-bold text-slate-900 truncate">{{ $signer->name }}</span>
                            </div>
                            <div class="text-[10px] text-slate-500 truncate mt-0.5">{{ $signer->position }} @if($signer->email) &bull; {{ $signer->email }} @endif</div>
                            @if($signer->decision_notes)
                                <div class="text-[10px] text-slate-600 mt-0.5 italic">"{{ $signer->decision_notes }}"</div>
                            @endif
                        </div>
                        <div class="text-right flex-shrink-0">
                            @php
                                $sColor = match ($signer->status) {
                                    'approved' => 'bg-emerald-100 text-emerald-800',
                                    'rejected' => 'bg-rose-100 text-rose-800',
                                    'revision_requested' => 'bg-orange-100 text-orange-800',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                            @endphp
                            <span class="px-2 py-0.5 rounded-full text-[9.5px] font-bold {{ $sColor }}">{{ strtoupper($signer->status) }}</span>
                            @if($signer->signed_at)
                                <div class="text-[9.5px] text-slate-400 mt-0.5">{{ $signer->signed_at->format('d/m/Y H:i') }}</div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-2xs space-y-2.5 text-[11px]">
            <h2 class="text-xs font-bold text-slate-900 border-b border-slate-100 pb-2">Riwayat Aktivitas &amp; Persetujuan</h2>
            <div class="space-y-1.5 max-h-56 overflow-y-auto pr-1">
                @forelse($document->approvalHistories as $hist)
                    @php
                        $isSignerDecision = $hist->hpp_signer_id !== null || in_array($hist->action, ['approved', 'rejected', 'revision_requested'], true);
                        $visibleActorName = ($isSignerDecision || auth()->user()->canViewDocumentAudit())
                            ? $hist->actor_name
                            : $document->displayOwnerName();
                    @endphp
                    <div class="p-2 rounded-lg bg-slate-50 border border-slate-200">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-slate-800 truncate">{{ strtoupper($hist->action) }} &mdash; {{ $visibleActorName }}</span>
                            <span class="text-[9.5px] text-slate-400 flex-shrink-0">{{ $hist->created_at?->format('d/m/Y H:i') }}</span>
                        </div>
                        <div class="text-[10px] text-slate-600 mt-0.5">{{ $hist->notes }}</div>
                        @if($hist->to_status)
                            <div class="text-[9.5px] text-slate-400 mt-0.5">{{ $hist->from_status ?? '-' }} &rarr; {{ $hist->to_status }}</div>
                        @endif
                    </div>
                @empty
                    <p class="text-slate-400">Belum ada catatan aktivitas.</p>
                @endforelse
            </div>
        </div>
    </div>

    @include('hpp._history_drawer', ['versions' => $document->versions])

    <!-- Cancel Document Modal -->
    <div x-show="showCancelModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <form method="POST" action="{{ route('hpp.cancel', $document->id) }}" class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl">
            @csrf
            <h3 class="text-base font-bold text-rose-900">Batalkan Dokumen HPP 1</h3>
            <p class="text-xs text-slate-600">
                Dokumen yang dibatalkan berstatus <strong>Dibatalkan (Read-Only)</strong>, tidak dapat diedit maupun diajukan kembali, serta tidak menyediakan PDF final.
            </p>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Pembatalan *</label>
                <textarea name="cancel_reason" rows="3" required placeholder="Jelaskan alasan pembatalan dokumen..."
                          class="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" @click="showCancelModal = false" class="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl">Tutup</button>
                <button type="submit" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl">Ya, Batalkan Dokumen</button>
            </div>
        </form>
    </div>

    <!-- Admin Emergency Force Unlock Modal -->
    @if(auth()->user()->isAdmin())
        <div x-show="showForceUnlockModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <form method="POST" action="{{ route('hpp.lock.force-unlock', $document->id) }}" class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl">
                @csrf
                <h3 class="text-base font-bold text-rose-900">Lepas Kunci Edit Secara Paksa (Darurat)</h3>
                <p class="text-xs text-slate-600">
                    Tindakan ini akan melepaskan kunci edit milik <strong>{{ $activeLock?->lockedByUser?->name ?? 'Editor' }}</strong> dan dicatat dalam Audit Trail.
                </p>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Darurat (Opsional)</label>
                    <input type="text" name="reason" placeholder="Contoh: Editor berhalangan / sesi terputus"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showForceUnlockModal = false" class="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl">Batal</button>
                    <button type="submit" class="px-4 py-2 bg-rose-700 hover:bg-rose-800 text-white text-xs font-bold rounded-xl">Lepas Kunci Paksa</button>
                </div>
            </form>
        </div>
    @endif

    <!-- Amendment Modal -->
    <div x-show="showAmendModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <form method="POST" action="{{ route('hpp.amend', $document->id) }}" class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl">
            @csrf
            <h3 class="text-base font-bold text-slate-900">Buat Amendment / Revisi Baru</h3>
            <p class="text-xs text-slate-600">
                Sistem akan membuat revisi baru dengan format <strong>{{ $document->formatRevisionNumber($document->current_revision_number + 1) }}</strong> sambil menyimpan seluruh data dan arsip revisi sebelumnya secara utuh.
            </p>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Alasan / Ringkasan Amendment</label>
                <textarea name="revision_reason" rows="3" required placeholder="Contoh: Update harga logistik pelabuhan & penyesuaian material"
                          class="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" @click="showAmendModal = false" class="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl">Batal</button>
                <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold rounded-xl">Buat Revisi Baru</button>
            </div>
        </form>
    </div>
</div>
@endsection
