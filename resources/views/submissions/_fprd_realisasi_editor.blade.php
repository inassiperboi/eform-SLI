@php
    $isAwaitingHrRealisasi = $submission->isFprdAwaitingHrRealisasi();
    $pengajuanNominalNum = (float) \App\Models\FormSubmission::parseNumericValue($submission->getValue('pengajuan_nominal') ?? 0);
    $realisasiTanggalIso = \App\Models\FormSubmission::normalizeDateIso((string) ($submission->getValue('realisasi_tanggal') ?? '')) ?? '';
    $realisasiNominalRaw = $submission->getValue('realisasi_nominal');
    $realisasiNominalNumeric = $realisasiNominalRaw !== null && $realisasiNominalRaw !== ''
        ? (float) \App\Models\FormSubmission::parseNumericValue($realisasiNominalRaw)
        : '';
    $realisasiNominalValue = old('realisasi_nominal', $realisasiNominalNumeric !== '' ? (string) (int) round($realisasiNominalNumeric) : '');
    $previewNominalNum = is_numeric($realisasiNominalValue) ? (float) $realisasiNominalValue : 0;

    $storedUseBod = strtolower(trim((string) ($submission->getValue('realisasi_use_bod') ?? '')));
    $defaultUseBod = $storedUseBod !== '' ? $storedUseBod : ($previewNominalNum > $pengajuanNominalNum && $pengajuanNominalNum > 0 ? 'ya' : 'tidak');
    $realisasiUseBod = old('realisasi_use_bod', $defaultUseBod);
    $realisasiBodReason = old('realisasi_bod_reason', (string) ($submission->getValue('realisasi_bod_reason') ?? ''));
    $rawBodIds = $submission->getValue('realisasi_bod_user_ids');
    $decodedBodIds = is_string($rawBodIds) ? json_decode($rawBodIds, true) : $rawBodIds;
    $selectedRealisasiBodIds = collect(old('realisasi_bod_user_ids', is_array($decodedBodIds) ? $decodedBodIds : []))
        ->map(fn ($id): int => (int) $id)
        ->all();

    $bodCandidates = app(\App\Services\WorkflowResolutionService::class)->findAllBodApprovers();
@endphp

<div x-data="{
        pengajuanNominal: {{ $pengajuanNominalNum }},
        realisasiNominal: {{ is_numeric($realisasiNominalValue) ? (float) $realisasiNominalValue : 0 }},
        useBod: @js($realisasiUseBod === 'ya' ? 'ya' : 'tidak'),
        isExcess() { return this.realisasiNominal > this.pengajuanNominal && this.pengajuanNominal > 0; }
     }"
     x-init="$watch('realisasiNominal', (val) => {
        if (Number(val) > Number(pengajuanNominal) && Number(pengajuanNominal) > 0) {
            useBod = 'ya';
        }
     })"
     class="bg-white rounded-2xl p-5 sm:p-6 border {{ $isAwaitingHrRealisasi ? 'border-[#007c36] ring-2 ring-[#007c36]/15' : 'border-emerald-300' }} shadow-xs space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-emerald-100 pb-3">
        <div>
            <h2 class="text-xs font-black uppercase tracking-wider text-[#007c36] flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full {{ $isAwaitingHrRealisasi ? 'bg-[#007c36] animate-pulse' : 'bg-emerald-500' }}"></span>
                <span>Pengisian &amp; Edit Realisasi Dana (Khusus HR)</span>
            </h2>
            <p class="text-[11px] text-slate-600 mt-0.5">
                @if($isAwaitingHrRealisasi)
                    Pengajuan Dana telah disetujui Finance. Lengkapi data <strong>Realisasi</strong> di bawah ini, lalu klik <strong>Simpan &amp; Kirim ke Finance</strong> (otomatis menyelesaikan persetujuan HR dan meneruskan ke Finance).
                @else
                    Hanya HR yang dapat mengisi atau memperbarui rincian Realisasi Dana pada dokumen ini.
                @endif
            </p>
        </div>
        <span class="px-2.5 py-0.5 rounded-full {{ $isAwaitingHrRealisasi ? 'bg-[#007c36] text-white' : 'bg-emerald-100 text-emerald-900 border border-emerald-200' }} text-[10px] font-bold">
            {{ $isAwaitingHrRealisasi ? 'Menunggu HR Isi Realisasi' : 'FPRD • Realisasi (HR)' }}
        </span>
    </div>

    <form method="POST" action="{{ route('verifier.fprd-realisasi.update', $submission->id) }}" enctype="multipart/form-data" class="space-y-4">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Tanggal Realisasi @if($isAwaitingHrRealisasi)<span class="text-rose-500">*</span>@endif</label>
                <input type="date"
                       name="realisasi_tanggal"
                       value="{{ old('realisasi_tanggal', $realisasiTanggalIso) }}"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white font-mono focus:ring-2 focus:ring-[#007c36] focus:border-[#007c36]">
                @error('realisasi_tanggal')
                    <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Nominal Realisasi (Rp) @if($isAwaitingHrRealisasi)<span class="text-rose-500">*</span>@endif</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">Rp</span>
                    <input type="number"
                           name="realisasi_nominal"
                           id="field_realisasi_nominal"
                           min="0"
                           step="any"
                           value="{{ $realisasiNominalValue }}"
                           placeholder="0"
                           x-model.number="realisasiNominal"
                           oninput="const p = document.getElementById('preview_currency_realisasi_nominal'); if (p && window.SLIFormatRupiah) { p.textContent = window.SLIFormatRupiah(this.value || 0); }"
                           class="w-full pl-10 pr-3.5 py-2 text-xs font-mono bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-[10px] text-slate-500 font-mono mt-0.5">
                    <span id="preview_currency_realisasi_nominal">{{ \App\Models\FormSubmission::formatCurrencyDisplay($previewNominalNum) }}</span>
                    <span>Pengajuan: <strong class="text-slate-700">{{ \App\Models\FormSubmission::formatCurrencyDisplay($pengajuanNominalNum) }}</strong></span>
                </div>
                <div x-show="isExcess()" x-cloak class="mt-1.5 px-2.5 py-1.5 rounded-lg bg-amber-50 border border-amber-300 text-amber-900 text-[11px] font-semibold">
                    Realisasi melebihi Nominal Pengajuan! Jika memerlukan persetujuan BOD, aktifkan pilihan BOD di bawah agar diteruskan ke BOD sebelum Finance.
                </div>
                @error('realisasi_nominal')
                    <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>
            <div class="sm:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Rincian Realisasi @if($isAwaitingHrRealisasi)<span class="text-rose-500">*</span>@endif</label>
                <textarea name="realisasi_rincian"
                          rows="3"
                          placeholder="Tuliskan rincian realisasi penggunaan dana..."
                          class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-[#007c36] focus:border-[#007c36]">{{ old('realisasi_rincian', $submission->getValue('realisasi_rincian') ?? '') }}</textarea>
                @error('realisasi_rincian')
                    <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>
            @if($isAwaitingHrRealisasi)
            <div class="sm:col-span-2 p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <label class="block font-bold text-slate-800">Persetujuan BOD atas Realisasi (Opsional)</label>
                        <p class="text-[11px] text-slate-500">Pilih opsi di bawah apabila nominal realisasi melebihi pengajuan atau memerlukan TTD BOD (ditampilkan di sebelah kanan HR).</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <label class="flex items-start gap-2 p-2.5 rounded-xl border cursor-pointer transition bg-white"
                           :class="useBod === 'tidak' ? 'border-[#007c36] ring-1 ring-[#007c36]/20' : 'border-slate-200'">
                        <input type="radio" name="realisasi_use_bod" value="tidak" x-model="useBod" class="mt-0.5 text-[#007c36]">
                        <div>
                            <div class="font-bold text-slate-800">Langsung ke Finance Manager</div>
                            <div class="text-[10px] text-slate-500">Tanpa persetujuan BOD tambahan.</div>
                        </div>
                    </label>
                    <label class="flex items-start gap-2 p-2.5 rounded-xl border cursor-pointer transition bg-white"
                           :class="useBod === 'ya' ? 'border-[#007c36] ring-1 ring-[#007c36]/20' : 'border-slate-200'">
                        <input type="radio" name="realisasi_use_bod" value="ya" x-model="useBod" class="mt-0.5 text-[#007c36]">
                        <div>
                            <div class="font-bold text-slate-800">Ya, Teruskan ke BOD Dulu</div>
                            <div class="text-[10px] text-slate-500">Masuk ke BOD pilihan di kanan HR lalu ke Finance.</div>
                        </div>
                    </label>
                </div>

                <div x-show="useBod === 'ya'" x-cloak class="pt-2 border-t border-slate-200 space-y-3">
                    <div class="text-[11px] font-bold text-slate-700">Pilih Anggota BOD (Direksi) yang Menyetujui <span class="text-rose-500">*</span></div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        @foreach($bodCandidates as $bodUser)
                            <label class="flex items-center gap-2 p-2.5 rounded-xl bg-white border border-slate-200 hover:border-[#007c36] cursor-pointer">
                                <input type="checkbox"
                                       name="realisasi_bod_user_ids[]"
                                       value="{{ $bodUser->id }}"
                                       @checked(in_array($bodUser->id, $selectedRealisasiBodIds, true))
                                       class="rounded border-slate-300 text-[#007c36]">
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 truncate">{{ $bodUser->name }}</div>
                                    <div class="text-[10px] text-slate-500 truncate">{{ $bodUser->position?->name ?? 'Direksi' }}</div>
                                </div>
                            </label>
                        @endforeach
                    </div>
                    @error('realisasi_bod_user_ids')
                        <p class="text-[11px] font-semibold text-rose-600">{{ $message }}</p>
                    @enderror

                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">
                            Alasan Penyerahan ke BOD <span class="text-rose-500">*</span>
                        </label>
                        <textarea name="realisasi_bod_reason"
                                  rows="2"
                                  placeholder="Jelaskan alasan mengapa nominal realisasi melebihi pengajuan atau memerlukan persetujuan BOD..."
                                  class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-[#007c36] focus:border-[#007c36]">{{ $realisasiBodReason }}</textarea>
                        @error('realisasi_bod_reason')
                            <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
                @error('realisasi_use_bod')
                    <p class="text-[11px] font-semibold text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="sm:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Catatan HR (Opsional)</label>
                <input type="text"
                       name="hr_realisasi_notes"
                       value="{{ old('hr_realisasi_notes') }}"
                       placeholder="Catatan tambahan saat mengirim realisasi ke BOD / Finance..."
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-[#007c36] focus:border-[#007c36]">
            </div>
            @endif
            <div class="sm:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Lampirkan Berkas / Nota Realisasi (Opsional)</label>
                <input type="file"
                       name="lampiran[]"
                       multiple
                       accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"
                       class="w-full px-3 py-2 border border-dashed border-emerald-300 rounded-xl bg-emerald-50/30 text-xs text-slate-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#007c36] file:text-white hover:file:bg-[#00632b] cursor-pointer">
                <p class="text-[11px] text-slate-500 mt-1">
                    Opsional. Dapat melampirkan foto/scan nota atau bukti pendukung realisasi (PDF, JPG, PNG, Word, Excel; maks. 2MB per berkas).
                </p>
                @if($submission->attachments->isNotEmpty())
                    <div class="mt-2 p-2.5 rounded-xl bg-[#f7f5ef] border border-[#ded8cb] text-[11px] text-slate-700">
                        <span class="font-bold text-slate-800 block mb-1">Berkas sudah terlampir saat ini ({{ $submission->attachments->count() }}):</span>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($submission->attachments as $att)
                                <a href="{{ route('submissions.attachments.preview', [$submission->id, $att->id]) }}" target="_blank"
                                   class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-white border border-slate-300 text-slate-700 hover:border-[#007c36] hover:text-[#007c36] font-semibold">
                                    <span>{{ $att->file_name }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
                @error('lampiran')
                    <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                @enderror
                @error('lampiran.*')
                    <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <button type="submit"
                    name="action_mode"
                    value="save"
                    class="px-4 py-2 bg-slate-100 hover:bg-slate-200 border border-slate-300 text-slate-800 text-xs font-bold rounded-xl transition">
                Simpan Realisasi
            </button>
            @if($isAwaitingHrRealisasi)
                <button type="submit"
                        name="action_mode"
                        value="send_to_finance"
                        class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs transition flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
                    <span x-text="useBod === 'ya' ? 'Simpan &amp; Serahkan ke BOD' : 'Simpan &amp; Kirim ke Finance'">Simpan &amp; Kirim ke Finance</span>
                </button>
            @endif
        </div>
    </form>
</div>
