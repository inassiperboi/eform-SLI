@php
    $fbpdBiayaRows = $submission->getValue('biaya_lain_lain');
    if (is_string($fbpdBiayaRows)) {
        $decoded = json_decode($fbpdBiayaRows, true);
        $fbpdBiayaRows = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($fbpdBiayaRows)) {
        $fbpdBiayaRows = [];
    }
@endphp

<div class="bg-white rounded-2xl border-2 border-indigo-300 shadow-sm p-6 space-y-5" x-data="fbpdHrEditor({{ Js::from($fbpdBiayaRows) }})">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-indigo-100 pb-3">
        <div>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800 uppercase tracking-wide">Hak Edit Tahap HR</span>
            <h3 class="text-sm font-bold text-slate-900 mt-1">Pemeriksaan &amp; Koreksi Formulir Biaya Perjalanan Dinas (HR)</h3>
            <p class="text-[11px] text-slate-500">HR dapat menyesuaikan rincian perjalanan, nominal uang makan/transport, pembayaran dimuka, tiket/hotel, dan reimbursement sebelum menyelesaikan dokumen.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('verifier.fbpd.update', $submission->id) }}" class="space-y-4">
        @csrf

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Tempat / Kota Tujuan Dinas *</label>
                <input type="text" name="tempat_tujuan" required
                       value="{{ old('tempat_tujuan', $submission->getValue('tempat_tujuan')) }}"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Uraian Tugas / Agenda Dinas *</label>
                <textarea name="uraian_tugas" rows="2" required
                          class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-indigo-500">{{ old('uraian_tugas', $submission->getValue('uraian_tugas')) }}</textarea>
            </div>
        </div>

        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-3 text-xs">
            <div class="font-bold text-slate-800">A. Pembayaran Dimuka</div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-slate-600 font-semibold mb-1">Hari Uang Makan</label>
                    <input type="number" step="1" min="0" name="hari_uang_makan"
                           value="{{ old('hari_uang_makan', $submission->getValue('hari_uang_makan') ?? 0) }}"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
                </div>
                <div>
                    <label class="block text-slate-600 font-semibold mb-1">Tarif Uang Makan / Hari (Rp)</label>
                    <input type="number" step="1" min="0" name="tarif_uang_makan"
                           value="{{ old('tarif_uang_makan', $submission->getValue('tarif_uang_makan') ?? 0) }}"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
                </div>
                <div>
                    <label class="block text-slate-600 font-semibold mb-1">Nominal Pembayaran Dimuka Lainnya (Rp)</label>
                    <input type="number" step="1" min="0" name="nominal_pembayaran_dimuka"
                           value="{{ old('nominal_pembayaran_dimuka', $submission->getValue('nominal_pembayaran_dimuka') ?? 0) }}"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
                </div>
                <div>
                    <label class="block text-slate-600 font-semibold mb-1">Hari Uang Transport</label>
                    <input type="number" step="1" min="0" name="hari_uang_transport"
                           value="{{ old('hari_uang_transport', $submission->getValue('hari_uang_transport') ?? 0) }}"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
                </div>
                <div>
                    <label class="block text-slate-600 font-semibold mb-1">Tarif Uang Transport / Hari (Rp)</label>
                    <input type="number" step="1" min="0" name="tarif_uang_transport"
                           value="{{ old('tarif_uang_transport', $submission->getValue('tarif_uang_transport') ?? 0) }}"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
                </div>
                <div>
                    <label class="block text-slate-600 font-semibold mb-1">Keterangan Pembayaran Dimuka</label>
                    <input type="text" name="keterangan_pembayaran_dimuka"
                           value="{{ old('keterangan_pembayaran_dimuka', $submission->getValue('keterangan_pembayaran_dimuka')) }}"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
                </div>
            </div>
        </div>

        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-2.5 text-xs">
            <div class="flex items-center justify-between">
                <div class="font-bold text-slate-800">B. Rincian Biaya Tiket / Hotel / Lain-lain</div>
                <button type="button" @click="addRow()" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-lg text-[11px]">
                    + Tambah Baris
                </button>
            </div>
            <div class="space-y-2">
                <template x-for="(row, idx) in rows" :key="idx">
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center bg-white p-2 rounded-xl border border-slate-200">
                        <div class="sm:col-span-4">
                            <input type="text" :name="`biaya_lain_lain[${idx}][nama_biaya]`" x-model="row.nama_biaya" placeholder="Nama biaya..."
                                   class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg">
                        </div>
                        <div class="sm:col-span-3">
                            <input type="number" step="1" min="0" :name="`biaya_lain_lain[${idx}][nominal]`" x-model="row.nominal" placeholder="Nominal (Rp)"
                                   class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg font-mono">
                        </div>
                        <div class="sm:col-span-4">
                            <input type="text" :name="`biaya_lain_lain[${idx}][keterangan]`" x-model="row.keterangan" placeholder="Keterangan..."
                                   class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg">
                        </div>
                        <div class="sm:col-span-1 text-right">
                            <button type="button" @click="removeRow(idx)" class="px-2 py-1 text-rose-600 hover:bg-rose-50 rounded-lg font-bold">&times;</button>
                        </div>
                    </div>
                </template>
                <div x-show="rows.length === 0" class="text-[11px] text-slate-400 italic">Tidak ada baris rincian tiket/hotel/lain-lain.</div>
            </div>
        </div>

        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-12 gap-3 text-xs">
            <div class="sm:col-span-12 font-bold text-slate-800">C. Lain-lain / Reimbursement</div>
            <div class="sm:col-span-4">
                <label class="block text-slate-600 font-semibold mb-1">Nominal Reimbursement (Rp)</label>
                <input type="number" step="1" min="0" name="nominal_reimbursement"
                       value="{{ old('nominal_reimbursement', $submission->getValue('nominal_reimbursement') ?? 0) }}"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">
            </div>
            <div class="sm:col-span-8">
                <label class="block text-slate-600 font-semibold mb-1">Rincian &amp; Keterangan Reimbursement</label>
                <textarea name="keterangan_reimbursement" rows="2"
                          class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white">{{ old('keterangan_reimbursement', $submission->getValue('keterangan_reimbursement')) }}</textarea>
            </div>
        </div>

        <div class="text-xs">
            <label class="block font-bold text-slate-700 mb-1">Catatan Pemeriksaan HR (Opsional)</label>
            <input type="text" name="hr_edit_notes" placeholder="Catatan perubahan/pemeriksaan HR..."
                   class="w-full px-3 py-2 border border-slate-300 rounded-xl">
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
            <button type="submit" name="action_mode" value="save"
                    class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold rounded-xl transition">
                Simpan Perubahan HR
            </button>
            <button type="submit" name="action_mode" value="save_and_approve"
                    onclick="return confirm('Simpan perubahan HR dan selesaikan dokumen perjalanan dinas ini?');"
                    class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl transition">
                Simpan &amp; Selesaikan Dokumen &rarr;
            </button>
        </div>
    </form>
</div>

<script>
function fbpdHrEditor(initialRows) {
    return {
        rows: Array.isArray(initialRows) ? initialRows.map(r => ({
            nama_biaya: r.nama_biaya || '',
            nominal: r.nominal || 0,
            keterangan: r.keterangan || '',
        })) : [],
        addRow() {
            this.rows.push({ nama_biaya: '', nominal: 0, keterangan: '' });
        },
        removeRow(idx) {
            this.rows.splice(idx, 1);
        }
    };
}
</script>
