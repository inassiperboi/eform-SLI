@extends('layouts.app', ['breadcrumb' => 'Riwayat Perubahan - ' . ($document->currentRevision?->document_number ?? $document->base_document_number)])

@section('content')
<div class="space-y-6">
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('hpp.show', $document->id) }}" class="text-xs font-semibold text-slate-500 hover:text-slate-900">&larr; Detail Dokumen</a>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-900 text-white font-mono">{{ $document->currentRevision?->document_number ?? $document->base_document_number }}</span>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800">Versi Saat Ini: V{{ $document->current_version_number }}</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Riwayat Perubahan (Version History) FORM HPP 1</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                @if($document->last_modified_at)
                    Terakhir diubah {{ $document->last_modified_at->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') }} oleh <strong>{{ $document->displayLastModifiedByFor(auth()->user()) }}</strong>.
                @endif
                Riwayat versi bersifat permanen dan tidak dapat dihapus.
            </p>
        </div>

        @if($document->currentRevision?->isEditable() && $document->canBeEditedBy(auth()->user()))
            <a href="{{ route('hpp.edit', $document->id) }}" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs">
                Buka Live PDF Editor
            </a>
        @endif
    </div>

    <!-- Compare Any Two Versions -->
    @if($versions->count() >= 2)
        <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-xs space-y-4 text-xs">
            <h2 class="text-sm font-bold text-slate-900">Bandingkan Perubahan Antar Versi</h2>
            <form method="GET" action="{{ route('hpp.versions.index', $document->id) }}" class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Versi Sebelumnya</label>
                    <select name="compare_from" class="px-3 py-2 border border-slate-300 rounded-xl bg-slate-50">
                        @foreach($versions as $v)
                            <option value="{{ $v->id }}" @selected(($compareFromVersion?->id ?? $versions->get(1)?->id) === $v->id)>
                                V{{ $v->version_number }} &mdash; {{ $v->user_name }} ({{ $v->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Versi Pembanding</label>
                    <select name="compare_to" class="px-3 py-2 border border-slate-300 rounded-xl bg-slate-50">
                        @foreach($versions as $v)
                            <option value="{{ $v->id }}" @selected(($compareToVersion?->id ?? $versions->first()?->id) === $v->id)>
                                V{{ $v->version_number }} &mdash; {{ $v->user_name }} ({{ $v->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-xl">Bandingkan Versi</button>
            </form>

            @if($compareDiff !== null && $compareFromVersion && $compareToVersion)
                <div class="p-4 rounded-xl bg-[#fbf9f5] border border-amber-200 space-y-2">
                    <div class="font-bold text-slate-800">
                        Hasil Perbandingan: V{{ $compareFromVersion->version_number }} &rarr; V{{ $compareToVersion->version_number }}
                    </div>
                    @if(empty($compareDiff))
                        <p class="text-slate-500">Tidak ada perbedaan nilai antara kedua versi ini.</p>
                    @else
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                            @foreach($compareDiff as $d)
                                <div class="p-2.5 bg-white rounded-lg border border-slate-200 space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-bold text-slate-800">[{{ $d['section_name'] }}] {{ $d['field_label'] }}</span>
                                        @php
                                            $badge = match ($d['change_type']) {
                                                'added' => 'bg-emerald-100 text-emerald-800',
                                                'removed' => 'bg-rose-100 text-rose-800',
                                                default => 'bg-amber-100 text-amber-800',
                                            };
                                            $badgeLabel = match ($d['change_type']) {
                                                'added' => 'Ditambahkan',
                                                'removed' => 'Dihapus',
                                                default => 'Diubah',
                                            };
                                        @endphp
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $badge }}">{{ $badgeLabel }}</span>
                                    </div>
                                    <div class="text-[11px] space-y-0.5">
                                        @if($d['old_value'] !== null)
                                            <div class="text-rose-700 line-through">Sebelum: {{ $d['old_value'] }}</div>
                                        @endif
                                        @if($d['new_value'] !== null)
                                            <div class="text-emerald-800 font-semibold">Sesudah: {{ $d['new_value'] }}</div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif

    <!-- Chronological Version Timeline (Newest on Top) -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden text-xs">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-sm font-bold text-slate-900">Daftar Versi Tersimpan ({{ $versions->count() }})</h2>
            <span class="text-[11px] text-slate-500">Versi terbaru tampil paling atas</span>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($versions as $ver)
                <div class="p-5 space-y-3 hover:bg-slate-50/50">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-lg bg-slate-900 text-white font-mono font-bold">V{{ $ver->version_number }}</span>
                            <span class="font-bold text-slate-900">{{ $ver->user_name }}</span>
                            <span class="text-slate-400">&bull;</span>
                            <span class="font-mono text-slate-600">{{ $ver->created_at?->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i:s') }} WIB</span>
                            <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold uppercase">{{ $ver->action_type }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('hpp.versions.show', [$document->id, $ver->id]) }}"
                               class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold rounded-xl">
                                Lihat Versi (Read-Only)
                            </a>
                            @if((int) $ver->version_number !== (int) $document->current_version_number && $document->currentRevision?->isEditable() && $document->canBeEditedBy(auth()->user()))
                                <form method="POST" action="{{ route('hpp.versions.restore', [$document->id, $ver->id]) }}"
                                      onsubmit="return confirm('Pulihkan dokumen ke V{{ $ver->version_number }}? Versi terbaru saat ini tetap tersimpan dan sistem akan membuat versi baru.');">
                                    @csrf
                                    <button type="submit" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-xl">
                                        Pulihkan Versi Ini
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <div class="text-slate-600">{{ $ver->change_summary }}</div>

                    @if($ver->details->isNotEmpty())
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 pt-1">
                            @foreach($ver->details as $det)
                                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-[11px]">
                                    <div class="font-bold text-slate-800">[{{ $det->section_name }}] {{ $det->field_label }}</div>
                                    @if($det->old_value !== null)
                                        <div class="text-rose-700 line-through">Sebelum: {{ $det->old_value }}</div>
                                    @endif
                                    @if($det->new_value !== null)
                                        <div class="text-emerald-800 font-semibold">Sesudah: {{ $det->new_value }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <div class="p-8 text-center text-slate-400">Belum ada riwayat versi tercatat.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
