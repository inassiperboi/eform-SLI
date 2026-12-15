@extends('layouts.app', ['breadcrumb' => $revision->document_number])

@section('content')
<div x-data="{ showAmendModal: false }" class="space-y-6">
    <!-- Header Bar -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('hpp.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800">&larr; Daftar HPP 1</a>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-900 text-white font-mono">{{ $revision->document_number }}</span>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ $revision->status }}</span>
                @if($revision->archived_pdf_path)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-700 text-white">Arsip PDF Terkunci</span>
                @endif
            </div>
            <h1 class="text-xl font-bold text-slate-900 mt-1">{{ $revision->project_name }} &mdash; {{ $revision->customer_name }}</h1>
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
                        oleh <strong>{{ $document->displayLastModifiedByFor(auth()->user()) }}</strong>
                    @endif
                    &bull; Versi Tersimpan: <strong>V{{ $document->current_version_number ?: 1 }}</strong>
                </span>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($actionableSigner)
                <a href="{{ route('hpp.approval.show', $document->id) }}" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-sm">
                    Tanda Tangani Sekarang
                </a>
            @endif

            @if($revision->id === $document->current_revision_id && $revision->isEditable() && $document->canBeEditedBy(auth()->user()))
                <a href="{{ route('hpp.edit', $document->id) }}" class="px-4 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold rounded-xl">
                    Buka Live PDF Editor
                </a>
                <form method="POST" action="{{ route('hpp.submit', $document->id) }}" onsubmit="return confirm('Kirim dokumen untuk tanda tangan sekarang? Dokumen akan dikunci.');">
                    @csrf
                    <button type="submit" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs">
                        Ajukan Tanda Tangan
                    </button>
                </form>
            @endif

            @if($revision->id === $document->current_revision_id && !$revision->isEditable() && $document->canBeEditedBy(auth()->user()))
                <button type="button" @click="showAmendModal = true" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold rounded-xl shadow-xs">
                    Buat Amendment / Revisi Baru
                </button>
            @endif

            <a href="{{ route('hpp.versions.index', $document->id) }}" class="px-3.5 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 text-xs font-bold rounded-xl">
                Riwayat Perubahan (V{{ $document->current_version_number ?: 1 }})
            </a>

            <a href="{{ route('hpp.pdf.download', [$document->id, 'revision_id' => $revision->id]) }}" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold rounded-xl">
                Download PDF
            </a>
        </div>
    </div>

    <!-- Collaboration / Contributors Panel (Multi-User Shared Document) -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4 text-xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Kolaborasi &amp; Kontributor Dokumen (Shared Access)</h2>
                <p class="text-[11px] text-slate-500">Pembuat dokumen dapat menambahkan beberapa pegawai sebagai Editor (mengisi/melanjutkan) atau Viewer (melihat saja).</p>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 font-bold text-[10px]">
                {{ $document->contributors->count() }} Kontributor
            </span>
        </div>

        @if($document->canManageContributors(auth()->user()) && $collaboratorCandidates->isNotEmpty())
            <form method="POST" action="{{ route('hpp.contributors.store', $document->id) }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end p-3 rounded-xl bg-[#fbf9f5] border border-[#ded8cb]">
                @csrf
                <div class="sm:col-span-6">
                    <label class="block font-bold text-slate-700 mb-1">Tambah Kontributor</label>
                    <select name="user_id" required class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
                        <option value="">-- Pilih Pegawai --</option>
                        @foreach($collaboratorCandidates as $cand)
                            <option value="{{ $cand->id }}">{{ $cand->name }} ({{ $cand->employee_id ?? '-' }}) &mdash; {{ $cand->position?->name ?? 'Pegawai' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-3">
                    <label class="block font-bold text-slate-700 mb-1">Hak Akses</label>
                    <select name="role" class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
                        <option value="editor">Editor (Dapat Mengisi &amp; Edit)</option>
                        <option value="viewer">Viewer (Hanya Lihat)</option>
                    </select>
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" class="w-full py-2 px-4 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl">
                        + Tambah Kontributor
                    </button>
                </div>
            </form>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
            @forelse($document->contributors as $contrib)
                <div class="p-3 rounded-xl border border-slate-200 flex items-center justify-between gap-2 bg-slate-50/60">
                    <div class="min-w-0">
                        <div class="font-bold text-slate-900 truncate">{{ $contrib->user?->name ?? '-' }}</div>
                        <div class="text-[10px] text-slate-500 truncate">{{ $contrib->user?->position?->name ?? 'Pegawai' }}</div>
                        <span class="inline-block mt-1 px-2 py-0.5 rounded text-[9px] font-bold uppercase {{ $contrib->role === 'editor' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                            {{ $contrib->role === 'editor' ? 'Editor' : 'Viewer' }}
                        </span>
                    </div>
                    @if($document->canManageContributors(auth()->user()))
                        <form method="POST" action="{{ route('hpp.contributors.destroy', [$document->id, $contrib->id]) }}"
                              onsubmit="return confirm('Hapus akses kontributor {{ addslashes($contrib->user?->name ?? '') }}?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-2 py-1 text-[10px] font-bold text-rose-600 hover:bg-rose-50 rounded-lg">Hapus</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="col-span-full text-slate-400 text-[11px]">Belum ada kontributor tambahan pada dokumen ini.</div>
            @endforelse
        </div>
    </div>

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

    <!-- Alternatives & Final HPP 1 Summary -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <h2 class="text-sm font-bold text-slate-900">Ringkasan Alternatif &amp; Hasil Perhitungan HPP 1</h2>
            <span class="text-xs text-slate-500">Biaya Tambahan: <strong>{{ rtrim(rtrim(number_format((float) $revision->additional_cost_percent, 2, ',', '.'), '0'), ',') }}%</strong> ({{ $revision->additional_cost_label }})</span>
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
                            <td class="p-2.5 font-semibold text-purple-800">{{ $alt->shipping_condition_name }}</td>
                            <td class="p-2.5">{{ $alt->so_destination ?: '-' }}</td>
                            <td class="p-2.5 text-right font-mono">Rp {{ number_format((float) $alt->material_unit_price, 2, ',', '.') }}</td>
                            <td class="p-2.5 text-right font-mono">Rp {{ number_format((float) $alt->logistics_unit_price, 2, ',', '.') }}</td>
                            <td class="p-2.5 text-right font-mono font-semibold">Rp {{ number_format((float) $alt->subtotal_hpp1, 2, ',', '.') }}</td>
                            <td class="p-2.5 text-right font-mono text-amber-700">
                                Rp {{ number_format((float) $alt->additional_cost_amount, 2, ',', '.') }}
                                <span class="text-[10px] text-slate-400">({{ rtrim(rtrim(number_format((float) $alt->additional_cost_percent, 2, ',', '.'), '0'), ',') }}%)</span>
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

    <!-- Signers & Approval Timeline -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-3 text-xs">
            <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Status Penandatangan ({{ $revision->approval_mode === 'parallel' ? 'Paralel' : 'Berurutan' }})</h2>
            <div class="space-y-2.5">
                @foreach($revision->signers as $signer)
                    <div class="p-3 rounded-xl border border-slate-200 flex items-center justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold uppercase">{{ $signer->groupLabel() }} #{{ $signer->order_index }}</span>
                                <span class="font-bold text-slate-900">{{ $signer->name }}</span>
                            </div>
                            <div class="text-[11px] text-slate-500 mt-0.5">{{ $signer->position }} @if($signer->email) &bull; {{ $signer->email }} @endif</div>
                            @if($signer->decision_notes)
                                <div class="text-[11px] text-slate-600 mt-1 italic">"{{ $signer->decision_notes }}"</div>
                            @endif
                        </div>
                        <div class="text-right">
                            @php
                                $sColor = match ($signer->status) {
                                    'approved' => 'bg-emerald-100 text-emerald-800',
                                    'rejected' => 'bg-rose-100 text-rose-800',
                                    'revision_requested' => 'bg-orange-100 text-orange-800',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                            @endphp
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $sColor }}">{{ strtoupper($signer->status) }}</span>
                            @if($signer->signed_at)
                                <div class="text-[10px] text-slate-400 mt-1">{{ $signer->signed_at->format('d/m/Y H:i') }} WIB</div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-3 text-xs">
            <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Riwayat Aktivitas &amp; Persetujuan</h2>
            <div class="space-y-2 max-h-80 overflow-y-auto">
                @forelse($document->approvalHistories as $hist)
                    @php
                        $isSignerDecision = $hist->hpp_signer_id !== null || in_array($hist->action, ['approved', 'rejected', 'revision_requested'], true);
                        $visibleActorName = ($isSignerDecision || auth()->user()->canViewDocumentAudit())
                            ? $hist->actor_name
                            : $document->displayOwnerName();
                    @endphp
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-800">{{ strtoupper($hist->action) }} &mdash; {{ $visibleActorName }}</span>
                            <span class="text-[10px] text-slate-400">{{ $hist->created_at?->format('d/m/Y H:i') }}</span>
                        </div>
                        <div class="text-[11px] text-slate-600 mt-1">{{ $hist->notes }}</div>
                        @if($hist->to_status)
                            <div class="text-[10px] text-slate-400 mt-1">{{ $hist->from_status ?? '-' }} &rarr; {{ $hist->to_status }}</div>
                        @endif
                    </div>
                @empty
                    <p class="text-slate-400">Belum ada catatan aktivitas.</p>
                @endforelse
            </div>
        </div>
    </div>

    @if(auth()->user()->canViewDocumentAudit())
        <!-- INTERNAL DOCUMENT AUDIT PANEL (Strictly Admin / Audit Permission Only) -->
        <div class="bg-slate-900 text-slate-100 rounded-2xl p-6 border border-slate-700 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-700 pb-3">
                <div class="flex items-center space-x-2">
                    <span class="px-2 py-0.5 rounded bg-amber-400 text-slate-900 font-bold text-[10px] uppercase tracking-wider">Audit Internal</span>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-white">Detail Audit Dokumen FORM HPP 1</h2>
                </div>
                <span class="text-[10px] text-slate-400">Hanya terlihat oleh Administrator &amp; Pemilik Izin Audit</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-slate-800/80 border border-slate-700">
                    <span class="text-[10px] text-slate-400 uppercase block">Nomor Dokumen</span>
                    <span class="font-mono font-bold text-white">{{ $revision->document_number }}</span>
                </div>
                <div class="p-3 rounded-xl bg-slate-800/80 border border-slate-700">
                    <span class="text-[10px] text-slate-400 uppercase block">Dibuat Oleh (Created By)</span>
                    <span class="font-bold text-amber-300">{{ $document->createdByUser?->name ?? $document->creator?->name ?? '-' }}</span>
                </div>
                <div class="p-3 rounded-xl bg-slate-800/80 border border-slate-700">
                    <span class="text-[10px] text-slate-400 uppercase block">Atas Nama (Represented Employee)</span>
                    <span class="font-bold text-emerald-300">{{ $document->displayOwnerName() }}</span>
                </div>
                <div class="p-3 rounded-xl bg-slate-800/80 border border-slate-700">
                    <span class="text-[10px] text-slate-400 uppercase block">Menu Form</span>
                    <span class="font-semibold text-white">FORM HPP 1 (HPP1)</span>
                </div>
                <div class="p-3 rounded-xl bg-slate-800/80 border border-slate-700">
                    <span class="text-[10px] text-slate-400 uppercase block">Tanggal Pembuatan</span>
                    <span class="font-mono font-semibold text-white">{{ $document->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB</span>
                </div>
                <div class="p-3 rounded-xl bg-slate-800/80 border border-slate-700">
                    <span class="text-[10px] text-slate-400 uppercase block">Terakhir Diubah Oleh</span>
                    <span class="font-bold text-sky-300">{{ $document->updatedByUser?->name ?? $document->createdByUser?->name ?? $document->creator?->name ?? '-' }}</span>
                    <span class="text-[10px] text-slate-400 font-mono block">{{ $document->updated_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB</span>
                </div>
            </div>

            <div class="space-y-2 pt-2">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-300">Riwayat Aktivitas &amp; Perubahan Audit</div>
                <div class="space-y-2 max-h-60 overflow-y-auto pr-1 text-[11px]">
                    @forelse($auditLogs ?? collect() as $log)
                        <div class="p-3 rounded-xl bg-slate-800/60 border border-slate-700 space-y-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-mono font-bold text-amber-300">{{ $log->action }}</span>
                                <span class="text-[10px] text-slate-400 font-mono">{{ $log->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB &bull; Aktor: {{ $log->user_name }}</span>
                            </div>
                            <div class="text-slate-200">{{ $log->notes }}</div>
                            @if(!empty($log->old_values) || !empty($log->new_values))
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2 pt-1 text-[10px] font-mono">
                                    @if(!empty($log->old_values))
                                        <div class="p-2 rounded bg-rose-950/50 border border-rose-800/60 text-rose-200 break-all">
                                            <span class="font-bold block text-rose-300">Nilai Lama:</span>
                                            {{ json_encode($log->old_values, JSON_UNESCAPED_UNICODE) }}
                                        </div>
                                    @endif
                                    @if(!empty($log->new_values))
                                        <div class="p-2 rounded bg-emerald-950/50 border border-emerald-800/60 text-emerald-200 break-all">
                                            <span class="font-bold block text-emerald-300">Nilai Baru:</span>
                                            {{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE) }}
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="text-slate-400">Belum ada catatan log audit tambahan untuk dokumen ini.</div>
                    @endforelse
                </div>
            </div>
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
