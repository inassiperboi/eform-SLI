@extends('layouts.app', ['breadcrumb' => 'Edit Pegawai: ' . $user->name])

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Edit Akun Pegawai</h1>
            <p class="text-xs text-slate-500 mt-1">Perbarui profil karyawan, mutasi divisi/jabatan, atau perbarui hak akses.</p>
        </div>
        <a href="{{ route('admin.users.index') }}" class="px-4 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
            &larr; Kembali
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

        <form action="{{ route('admin.users.update', $user->id) }}" method="POST" class="space-y-4 text-xs">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nama Lengkap Pegawai <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $user->name) }}" required
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">NIP / ID Karyawan <span class="text-rose-500">*</span></label>
                    <input type="text" name="employee_id" value="{{ old('employee_id', $user->employee_id) }}" required
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono uppercase focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Username Login <span class="text-rose-500">*</span></label>
                    <input type="text" name="username" value="{{ old('username', $user->username) }}" required
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Email Perusahaan <span class="text-rose-500">*</span></label>
                    <input type="email" name="email" value="{{ old('email', $user->email) }}" required
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Ganti Kata Sandi (Kosongkan jika tidak diubah)</label>
                    <input type="password" name="password" placeholder="••••••••"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nomor Telepon / WhatsApp</label>
                    <input type="text" name="phone" value="{{ old('phone', $user->phone) }}"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
            </div>

            <!-- Organization Placement -->
            <div class="pt-3 border-t border-slate-100">
                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider block mb-3">Penempatan Struktur Organisasi</span>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Divisi</label>
                        <select name="division_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="">-- Pilih Divisi --</option>
                            @foreach($divisions as $div)
                                <option value="{{ $div->id }}" {{ old('division_id', $user->division_id) == $div->id ? 'selected' : '' }}>{{ $div->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Departemen</label>
                        <select name="department_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="">-- Tanpa Departemen / Semua --</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ old('department_id', $user->department_id) == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Jabatan</label>
                        <select name="position_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="">-- Pilih Jabatan --</option>
                            @foreach($positions as $pos)
                                <option value="{{ $pos->id }}" {{ old('position_id', $user->position_id) == $pos->id ? 'selected' : '' }}>{{ $pos->name }} (Level {{ $pos->level }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <!-- Approval Hierarchy Configuration (Optional) -->
            <div class="pt-3 border-t border-slate-100">
                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider block">Pengaturan Tingkatan Approval (Opsional)</span>
                <p class="text-[11px] text-slate-500 mt-0.5 mb-3">
                    Atur pejabat penyetuju per pegawai. Pilih <strong>Manager</strong> (standby khusus formulir yang membutuhkan persetujuan Manager seperti FPRD Project &amp; Berita Acara Penyimpangan), pejabat <strong>Tahap 2 (GM / BOD)</strong>, dan <strong>Tahap 3 (HR / Final)</strong>.
                </p>

                @php
                    $selectedManager = old('manager_id', $user->manager_id);
                    $selectedL2 = old('approver_level2_id', $user->skip_level2_approval ? '' : $user->approver_level2_id);
                    $selectedL3 = old('approver_level3_id', $user->skip_level3_approval ? '' : $user->approver_level3_id);
                @endphp

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Manager (Opsional / Standby)</label>
                        <select name="manager_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                            <option value="">-- Opsional / Otomatis Sesuai Departemen --</option>
                            @foreach($approverCandidates as $cand)
                                <option value="{{ $cand->id }}" {{ (string) $selectedManager === (string) $cand->id ? 'selected' : '' }}>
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
                                <option value="{{ $cand->id }}" {{ (string) $selectedL2 === (string) $cand->id ? 'selected' : '' }}>
                                    {{ $cand->name }} ({{ $cand->employee_id }}) &mdash; {{ $cand->position?->name ?? 'Pegawai' }}
                                </option>
                            @endforeach
                        </select>
                        <span class="text-[10px] text-slate-400 block mt-1">Kosongkan bila tidak perlu persetujuan atasan tahap 2.</span>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Approval Level 3 (HR &amp; Regulatory / Final)</label>
                        <select name="approver_level3_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                            <option value="">-- Opsional / Tidak Ada (Lewati Tahap Level 3) --</option>
                            @foreach($approverCandidates as $cand)
                                <option value="{{ $cand->id }}" {{ (string) $selectedL3 === (string) $cand->id ? 'selected' : '' }}>
                                    {{ $cand->name }} ({{ $cand->employee_id }}) &mdash; {{ $cand->position?->name ?? 'Pegawai' }}
                                </option>
                            @endforeach
                        </select>
                        <span class="text-[10px] text-slate-400 block mt-1">Kosongkan bila tidak perlu persetujuan tahap akhir level 3.</span>
                    </div>
                </div>
            </div>

            <!-- Role Assignment -->
            <div class="pt-3 border-t border-slate-100">
                <label class="block font-semibold text-slate-700 mb-2">Role Hak Akses Pengguna</label>
                @php $userRoleNames = $user->roles->pluck('name')->toArray(); @endphp
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach($roles as $r)
                    <label class="flex items-center space-x-2 p-2.5 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="roles[]" value="{{ $r->name }}" {{ in_array($r->name, old('roles', $userRoleNames)) ? 'checked' : '' }} class="rounded border-slate-300 text-[#007c36]">
                        <span class="font-bold text-slate-800">{{ $r->name }}</span>
                    </label>
                    @endforeach
                </div>
            </div>

            <div class="pt-2 space-y-2.5">
                <label class="flex items-center space-x-2 cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $user->is_active) ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600">
                    <span class="font-bold text-slate-800">Status Akun Aktif (Dapat Login ke Sistem)</span>
                </label>

                <label class="flex items-start space-x-2.5 p-3 rounded-xl border border-emerald-200 bg-emerald-50/40 hover:bg-emerald-50/80 cursor-pointer transition">
                    <input type="checkbox" name="has_hc_access" value="1" {{ old('has_hc_access', $user->has_hc_access) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                    <div>
                        <span class="font-bold text-slate-900 block">Akses HC (Menu Pengecekan Dokumen HC)</span>
                        <span class="text-[11px] text-slate-500 block mt-0.5">Jika dicentang, akun ini akan menampilkan menu <strong>Pengecekan Dokumen HC</strong> (<em>Konfirmasi Dokumen Selesai</em>) di sidebar untuk memeriksa &amp; memverifikasi dokumen.</span>
                    </div>
                </label>

                <label class="flex items-start space-x-2.5 p-3 rounded-xl border border-emerald-200 bg-emerald-50/40 hover:bg-emerald-50/80 cursor-pointer transition">
                    <input type="checkbox" name="has_policy_access" value="1" {{ old('has_policy_access', $user->has_policy_access) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                    <div>
                        <span class="font-bold text-slate-900 block">Akses Manajemen Kebijakan (Menu Manajemen Cuti Tahunan)</span>
                        <span class="text-[11px] text-slate-500 block mt-0.5">Jika dicentang, akun ini akan menampilkan menu <strong>Manajemen Kebijakan</strong> (<em>Manajemen Cuti Tahunan</em>) di sidebar untuk mengatur kuota &amp; potongan cuti pegawai.</span>
                    </div>
                </label>

                <label class="flex items-start space-x-2.5 p-3 rounded-xl border border-rose-200 bg-rose-50/40 hover:bg-rose-50/80 cursor-pointer transition">
                    <input type="checkbox" name="has_document_delete_access" value="1" {{ old('has_document_delete_access', $user->has_document_delete_access) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-rose-600 focus:ring-rose-600">
                    <div>
                        <span class="font-bold text-slate-900 block">Akses Hapus Dokumen (FORM HPP 1 &amp; Berita Acara)</span>
                        <span class="text-[11px] text-slate-500 block mt-0.5">Jika dicentang, akun ini berwenang menghapus dokumen <strong>HPP 1</strong> &amp; <strong>BA</strong> sesuai tahapan approval aktif (Membuat &rarr; Mengetahui &rarr; Menyetujui).</span>
                    </div>
                </label>
            </div>

            @include('admin.users._delegation_manager')

            <div class="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                <div>
                    @if($user->id !== auth()->id() && (!$user->isSuperAdmin() || auth()->user()->isSuperAdmin()))
                        <button type="submit"
                                form="deleteUserForm"
                                onclick="return confirm('Yakin ingin menghapus permanen akun pegawai {{ addslashes($user->name) }}? Tindakan ini tidak dapat dibatalkan.');"
                                class="px-4 py-2 bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 font-bold rounded-xl transition">
                            Hapus Akun Pegawai
                        </button>
                    @endif
                </div>
                <div class="flex items-center space-x-3">
                    <a href="{{ route('admin.users.index') }}" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 font-semibold rounded-xl">
                        Batal
                    </a>
                    <button type="submit" class="px-6 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-md transition">
                        Simpan Perubahan
                    </button>
                </div>
            </div>
        </form>

        @if($user->id !== auth()->id() && (!$user->isSuperAdmin() || auth()->user()->isSuperAdmin()))
            <form id="deleteUserForm" action="{{ route('admin.users.destroy', $user->id) }}" method="POST" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        @endif
    </div>

</div>
@endsection
