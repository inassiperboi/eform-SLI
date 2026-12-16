@extends('layouts.app', ['breadcrumb' => 'Tambah Pegawai Baru'])

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Tambah Akun Pegawai Baru</h1>
            <p class="text-xs text-slate-500 mt-1">Daftarkan karyawan ke struktur organisasi SLI dan tetapkan role hak akses.</p>
        </div>
        <a href="{{ route('admin.users.index') }}" class="px-4 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
            &larr; Batal
        </a>
    </div>

    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs">
        @if($errors->any())
            <div class="mb-5 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                <div class="font-bold">Terjadi kesalahan validasi:</div>
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-4 text-xs">
            @csrf

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nama Lengkap Pegawai <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: Budi Setiawan"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">NIP / ID Karyawan <span class="text-rose-500">*</span></label>
                    <input type="text" name="employee_id" value="{{ old('employee_id') }}" required placeholder="Contoh: SLI-EMP-105"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono uppercase focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Username Login <span class="text-rose-500">*</span></label>
                    <input type="text" name="username" value="{{ old('username') }}" required placeholder="Contoh: budi.setiawan"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Email Perusahaan <span class="text-rose-500">*</span></label>
                    <input type="email" name="email" value="{{ old('email') }}" required placeholder="Contoh: budi@sli.co.id"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Kata Sandi Awal <span class="text-rose-500">*</span></label>
                    <input type="password" name="password" required placeholder="Minimal 6 karakter..."
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nomor Telepon / WhatsApp</label>
                    <input type="text" name="phone" value="{{ old('phone') }}" placeholder="08xxxxxxxxxx"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
            </div>

            <!-- Organization Placement -->
            <div class="pt-3 border-t border-slate-100">
                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider block mb-3">Penempatan Struktur Organisasi</span>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Divisi <span class="text-rose-500">*</span></label>
                        <select name="division_id" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="">-- Pilih Divisi --</option>
                            @foreach($divisions as $div)
                                <option value="{{ $div->id }}" {{ old('division_id') == $div->id ? 'selected' : '' }}>{{ $div->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Departemen</label>
                        <select name="department_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="">-- Tanpa Departemen / Semua --</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ old('department_id') == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Jabatan <span class="text-rose-500">*</span></label>
                        <select name="position_id" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="">-- Pilih Jabatan --</option>
                            @foreach($positions as $pos)
                                <option value="{{ $pos->id }}" {{ old('position_id') == $pos->id ? 'selected' : '' }}>{{ $pos->name }} (Level {{ $pos->level }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <!-- Approval Hierarchy Configuration (Optional) -->
            <div class="pt-3 border-t border-slate-100">
                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider block">Pengaturan Tingkatan Approval (Opsional)</span>
                <p class="text-[11px] text-slate-500 mt-0.5 mb-3">
                    Tahap 1 adalah Pemohon / Pegawai Pengganti (bila formulir membutuhkan serah terima tugas). Anda dapat menentukan <strong>Manager</strong> (standby khusus formulir yang membutuhkan persetujuan Manager seperti FPRD Project &amp; Berita Acara Penyimpangan), pejabat <strong>Tahap 2 (GM / BOD)</strong>, dan <strong>Tahap 3 (HR / Direksi)</strong>.
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Manager (Opsional / Standby)</label>
                        <select name="manager_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                            <option value="">-- Opsional / Otomatis Sesuai Departemen --</option>
                            @foreach($approverCandidates as $cand)
                                <option value="{{ $cand->id }}" {{ old('manager_id') == $cand->id ? 'selected' : '' }}>
                                    {{ $cand->name }} ({{ $cand->employee_id }}) &mdash; {{ $cand->position?->name ?? 'Pegawai' }}
                                </option>
                            @endforeach
                        </select>
                        <span class="text-[10px] text-slate-400 block mt-1">Tidak memengaruhi Cuti/Izin standar; hanya dipanggil saat ada berkas yang membutuhkan persetujuan Manager.</span>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Approval Level 2 (Atasan / GM / BOD)</label>
                        <select name="approver_level2_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                            <option value="">-- Opsional / Tidak Ada (Lewati Tahap Level 2) --</option>
                            @foreach($approverCandidates as $cand)
                                <option value="{{ $cand->id }}" {{ old('approver_level2_id') == $cand->id ? 'selected' : '' }}>
                                    {{ $cand->name }} ({{ $cand->employee_id }}) &mdash; {{ $cand->position?->name ?? 'Pegawai' }}
                                </option>
                            @endforeach
                        </select>
                        <span class="text-[10px] text-slate-400 block mt-1">Kosongkan bila pegawai ini tidak memerlukan tanda tangan / persetujuan Tahap 2.</span>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Approval Level 3 (HR &amp; Regulatory / Final)</label>
                        <select name="approver_level3_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                            <option value="">-- Opsional / Tidak Ada (Lewati Tahap Level 3) --</option>
                            @foreach($approverCandidates as $cand)
                                <option value="{{ $cand->id }}" {{ old('approver_level3_id', $defaultLevel3Id) == $cand->id ? 'selected' : '' }}>
                                    {{ $cand->name }} ({{ $cand->employee_id }}) &mdash; {{ $cand->position?->name ?? 'Pegawai' }}
                                </option>
                            @endforeach
                        </select>
                        <span class="text-[10px] text-slate-400 block mt-1">Default HR Manager; dapat diganti atau dikosongkan bila tahap akhir ingin dilewati.</span>
                    </div>
                </div>
            </div>

            <!-- Role Assignment -->
            <div class="pt-3 border-t border-slate-100">
                <label class="block font-semibold text-slate-700 mb-2">Role Hak Akses Pengguna</label>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach($roles as $r)
                    <label class="flex items-center space-x-2 p-2.5 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="roles[]" value="{{ $r->name }}" {{ in_array($r->name, old('roles', ['Employee'])) ? 'checked' : '' }} class="rounded border-slate-300 text-[#007c36]">
                        <span class="font-bold text-slate-800">{{ $r->name }}</span>
                    </label>
                    @endforeach
                </div>
            </div>

            <!-- Akses Khusus Menu HC & Manajemen Kebijakan -->
            <div class="pt-3 border-t border-slate-100 space-y-2.5">
                <label class="flex items-start space-x-2.5 p-3 rounded-xl border border-emerald-200 bg-emerald-50/40 hover:bg-emerald-50/80 cursor-pointer transition">
                    <input type="checkbox" name="has_hc_access" value="1" {{ old('has_hc_access') ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                    <div>
                        <span class="font-bold text-slate-900 block">Akses HC (Menu Pengecekan Dokumen HC)</span>
                        <span class="text-[11px] text-slate-500 block mt-0.5">Jika dicentang, akun ini akan menampilkan menu <strong>Pengecekan Dokumen HC</strong> (<em>Konfirmasi Dokumen Selesai</em>) di sidebar untuk memeriksa &amp; memverifikasi dokumen.</span>
                    </div>
                </label>

                <label class="flex items-start space-x-2.5 p-3 rounded-xl border border-emerald-200 bg-emerald-50/40 hover:bg-emerald-50/80 cursor-pointer transition">
                    <input type="checkbox" name="has_policy_access" value="1" {{ old('has_policy_access') ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                    <div>
                        <span class="font-bold text-slate-900 block">Akses Manajemen Kebijakan (Menu Manajemen Cuti Tahunan)</span>
                        <span class="text-[11px] text-slate-500 block mt-0.5">Jika dicentang, akun ini akan menampilkan menu <strong>Manajemen Kebijakan</strong> (<em>Manajemen Cuti Tahunan</em>) di sidebar untuk mengatur kuota &amp; potongan cuti pegawai.</span>
                    </div>
                </label>

                <label class="flex items-start space-x-2.5 p-3 rounded-xl border border-rose-200 bg-rose-50/40 hover:bg-rose-50/80 cursor-pointer transition">
                    <input type="checkbox" name="has_document_delete_access" value="1" {{ old('has_document_delete_access') ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-rose-600 focus:ring-rose-600">
                    <div>
                        <span class="font-bold text-slate-900 block">Akses Hapus Dokumen (FORM HPP 1 &amp; Berita Acara)</span>
                        <span class="text-[11px] text-slate-500 block mt-0.5">Jika dicentang, akun ini berwenang menghapus dokumen <strong>HPP 1</strong> &amp; <strong>BA</strong> sesuai tahapan approval aktif (Membuat &rarr; Mengetahui &rarr; Menyetujui).</span>
                    </div>
                </label>
            </div>

            @include('admin.users._delegation_manager')

            <div class="pt-4 border-t border-slate-100 flex items-center justify-end space-x-3">
                <a href="{{ route('admin.users.index') }}" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 font-semibold rounded-xl">
                    Batal
                </a>
                <button type="submit" class="px-6 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-md transition">
                    Simpan Pegawai Baru
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
