<div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-xs space-y-4 text-xs">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
        <div>
            <h2 class="text-sm font-bold text-slate-900">Kolaborasi &amp; Kontributor Dokumen (Shared Access)</h2>
            <p class="text-[11px] text-slate-500">Khusus Divisi Bisnis &amp; BOD &mdash; tambahkan pegawai tertentu atau tampilkan ke semua Divisi Bisnis &amp; BOD.</p>
        </div>
        <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 font-bold text-[10px]">
            {{ $document->contributors->count() }} Kontributor
        </span>
    </div>

    @if($document->canManageContributors(auth()->user()) && $collaboratorCandidates->isNotEmpty())
        <form method="POST" action="{{ route('hpp.contributors.store', $document->id) }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end p-3 rounded-xl bg-[#fbf9f5] border border-[#ded8cb]">
            @csrf
            <div class="sm:col-span-6">
                <label class="block font-bold text-slate-700 mb-1">Tambah Kontributor (Divisi Bisnis &amp; BOD)</label>
                <select name="user_id" required class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white font-semibold">
                    <option value="">-- Pilih Pegawai Divisi Bisnis / BOD --</option>
                    <option value="all_bisnis_bod">&#9733; Tampilkan &amp; Bagikan ke Semua Divisi Bisnis &amp; BOD ({{ $collaboratorCandidates->count() }} Orang)</option>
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
