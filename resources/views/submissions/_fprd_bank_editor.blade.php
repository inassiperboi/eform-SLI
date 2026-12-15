<div class="bg-white rounded-2xl p-5 sm:p-6 border border-amber-300 shadow-xs space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-100 pb-3">
        <div>
            <h2 class="text-xs font-black uppercase tracking-wider text-amber-900 flex items-center gap-2">
                <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                <span>Lengkapi / Edit Rekening Tujuan Transfer (Khusus HR)</span>
            </h2>
            <p class="text-[11px] text-slate-500 mt-0.5">
                Informasi rekening transfer bersifat opsional &mdash; HR dapat mengisi atau memperbarui rincian di bawah ini sebelum menyetujui dokumen.
            </p>
        </div>
        <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-200 text-[10px] font-bold">
            FPRD &bull; Rekening Transfer
        </span>
    </div>

    <form method="POST" action="{{ route('verifier.fprd-bank.update', $submission->id) }}" class="space-y-4">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Dibayarkan Kepada</label>
                <input type="text"
                       name="dibayarkan_kepada"
                       value="{{ old('dibayarkan_kepada', $submission->getValue('dibayarkan_kepada') ?? '') }}"
                       placeholder="Nama penerima transfer..."
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-[#007c36] focus:border-[#007c36]">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Bank</label>
                <input type="text"
                       name="transfer_bank"
                       value="{{ old('transfer_bank', $submission->getValue('transfer_bank') ?? '') }}"
                       placeholder="Contoh: BCA / Mandiri"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-[#007c36] focus:border-[#007c36]">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Pemilik Rekening</label>
                <input type="text"
                       name="transfer_atas_nama"
                       value="{{ old('transfer_atas_nama', $submission->getValue('transfer_atas_nama') ?? '') }}"
                       placeholder="Nama sesuai buku rekening..."
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-[#007c36] focus:border-[#007c36]">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">No. Rekening</label>
                <input type="text"
                       name="transfer_no_rekening"
                       value="{{ old('transfer_no_rekening', $submission->getValue('transfer_no_rekening') ?? '') }}"
                       placeholder="Nomor rekening..."
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white font-mono focus:ring-2 focus:ring-[#007c36] focus:border-[#007c36]">
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit"
                    class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs transition">
                Simpan Informasi Rekening
            </button>
        </div>
    </form>
</div>
