@php
    $drawerVersions = $versions ?? $documentVersions ?? collect();
    $canRestoreVersion = isset($document)
        && $document
        && !$document->isFinalCompleted()
        && !$document->isCancelled()
        && $document->currentRevision?->isEditable()
        && $document->canBeEditedBy(auth()->user());
@endphp

<!-- Slide-over Drawer / Modal: Riwayat Edit (Google Docs-style Version History) -->
<div x-show="historyDrawerOpen" x-cloak class="fixed inset-0 z-50 flex justify-end bg-slate-900/50 backdrop-blur-xs">
    <div class="w-full max-w-2xl bg-white h-full shadow-2xl flex flex-col overflow-hidden" @click.away="historyDrawerOpen = false">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between bg-[#fbf9f5]">
            <div>
                <h2 class="text-sm font-black text-slate-900">Riwayat Edit Dokumen</h2>
                <p class="text-[11px] text-slate-500">
                    Catatan seluruh perubahan selama pengisian dokumen (terpisah dari Amendment resmi).
                </p>
            </div>
            <button type="button" @click="historyDrawerOpen = false" class="p-1.5 rounded-lg text-slate-500 hover:bg-slate-200 hover:text-slate-900 font-bold text-base">&times;</button>
        </div>

        <div class="flex-1 overflow-y-auto p-6 space-y-4 text-xs">
            @if(isset($document) && $document)
                @if($document->isFinalCompleted())
                    <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-[11px]">
                        Dokumen ini sudah berstatus <strong>Dokumen Selesai</strong>. Restore versi lama dinonaktifkan; perubahan dokumen final wajib melalui <strong>Amendment / Revisi Baru</strong>.
                    </div>
                @endif

                @if($drawerVersions->count() >= 2)
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <span class="font-semibold text-slate-700">Ingin membandingkan dua versi secara penuh?</span>
                        <a href="{{ route('hpp.versions.index', $document->id) }}"
                           class="px-3 py-1.5 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-lg text-[11px]">
                            Buka Halaman Perbandingan Versi &rarr;
                        </a>
                    </div>
                @endif

                @forelse($drawerVersions as $ver)
                    @php
                        $verUserDisplay = (
                            $document->delegation_id !== null
                            && !auth()->user()->canViewDocumentAudit()
                            && (int) $ver->user_id === (int) ($document->created_by_user_id ?? $document->created_by)
                        )
                            ? $document->displayOwnerName()
                            : ($ver->user_name ?: 'User');
                    @endphp
                    <div class="border border-slate-200 rounded-2xl p-4 space-y-3 bg-white shadow-2xs">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded bg-slate-900 text-white font-mono font-bold text-[10px]">V{{ $ver->version_number }}</span>
                                    <span class="font-bold text-slate-900">{{ $verUserDisplay }}</span>
                                    @if((int) $ver->version_number === (int) $document->current_version_number)
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[9.5px]">Versi Terbaru</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    {{ $ver->created_at?->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') }} WIB
                                    &bull; {{ $ver->change_summary ?: ucfirst($ver->action_type) }}
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <a href="{{ route('hpp.versions.show', [$document->id, $ver->id]) }}"
                                   class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg text-[10.5px]">
                                    Lihat Read-Only
                                </a>
                                @if($canRestoreVersion && (int) $ver->version_number !== (int) $document->current_version_number)
                                    <form method="POST" action="{{ route('hpp.versions.restore', [$document->id, $ver->id]) }}"
                                          onsubmit="return confirm('Pulihkan data dari V{{ $ver->version_number }} menjadi versi baru tanpa menghapus riwayat saat ini?');">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 bg-amber-100 hover:bg-amber-200 text-amber-900 font-bold rounded-lg text-[10.5px]">
                                            Restore Versi
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>

                        @if($ver->details->isNotEmpty())
                            <div class="border-t border-slate-100 pt-2.5 space-y-1.5">
                                @foreach($ver->details as $d)
                                    @php
                                        $badgeColor = match ($d->change_type) {
                                            'added' => 'bg-emerald-100 text-emerald-800',
                                            'removed' => 'bg-rose-100 text-rose-800',
                                            default => 'bg-amber-100 text-amber-800',
                                        };
                                        $badgeText = match ($d->change_type) {
                                            'added' => 'Ditambahkan',
                                            'removed' => 'Dihapus',
                                            default => 'Diubah',
                                        };
                                    @endphp
                                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/80 text-[11px] space-y-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold text-slate-800">{{ $d->section_name }} &mdash; {{ $d->field_label }}</span>
                                            <span class="px-2 py-0.5 rounded font-bold text-[9.5px] {{ $badgeColor }}">{{ $badgeText }}</span>
                                        </div>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[10.5px]">
                                            @if($d->old_value !== null && $d->old_value !== '')
                                                <div class="px-2 py-1 rounded bg-rose-50 border border-rose-200 text-rose-900">
                                                    <span class="font-semibold text-rose-700 block text-[9.5px]">Sebelum:</span>
                                                    {{ $d->old_value }}
                                                </div>
                                            @endif
                                            @if($d->new_value !== null && $d->new_value !== '')
                                                <div class="px-2 py-1 rounded bg-emerald-50 border border-emerald-200 text-emerald-900">
                                                    <span class="font-semibold text-emerald-700 block text-[9.5px]">Sesudah:</span>
                                                    {{ $d->new_value }}
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-400">Belum ada riwayat perubahan tercatat pada dokumen ini.</div>
                @endforelse
            @else
                <div class="p-6 text-center text-slate-400">
                    Riwayat edit mulai tercatat otomatis setelah dokumen pertama kali disimpan sebagai Draft.
                </div>
            @endif
        </div>
    </div>
</div>
