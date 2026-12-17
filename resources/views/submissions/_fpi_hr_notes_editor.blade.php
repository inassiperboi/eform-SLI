@php
    $fpiHrApproval = $submission->approvals
        ->sortByDesc('step_order')
        ->first(function ($appr): bool {
            $txt = strtolower((string) ($appr->step_name . ' ' . $appr->verifier_position));

            return str_contains($txt, 'hr')
                || str_contains($txt, 'human capital')
                || str_contains($txt, 'hcm');
        });
    $existingHrNote = old('hr_notes', $fpiHrApproval?->notes ?? $submission->getValue('catatan_hr') ?? '');
@endphp

<div class="bg-white rounded-2xl border-2 border-emerald-300 shadow-xs p-5 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-emerald-100 pb-2.5">
        <div>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 uppercase tracking-wide">Catatan HR</span>
            <h3 class="text-sm font-bold text-slate-900 mt-1">Catatan HR untuk Form Pengajuan Izin</h3>
            <p class="text-[11px] text-slate-500">Catatan yang disimpan akan langsung tampil pada riwayat persetujuan dan kotak Catatan di PDF dokumen ini.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('verifier.fpi-notes.update', $submission->id) }}" class="space-y-3">
        @csrf
        <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Isi Catatan HR</label>
            <textarea name="hr_notes" rows="2"
                      placeholder="Tuliskan catatan HR terkait pengajuan izin ini..."
                      class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">{{ $existingHrNote }}</textarea>
        </div>
        <div class="flex justify-end">
            <button type="submit"
                    class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs transition">
                Simpan Catatan HR
            </button>
        </div>
    </form>
</div>
