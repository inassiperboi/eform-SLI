@extends('layouts.app', ['breadcrumb' => 'Edit Pegawai: ' . $user->name])

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Edit Akun Pegawai</h1>
            <p class="text-xs text-slate-500 mt-1">Perbarui profil karyawan, mutasi divisi/jabatan, atau perbarui hak akses.</p>
        </div>
        <a href="{{ route('admin.users.index') }}" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
            &larr; Kembali
        </a>
    </div>

    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs">
        <form action="{{ route('admin.users.update', $user->id) }}" method="POST" class="space-y-4 text-xs">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nama Lengkap Pegawai <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $user->name) }}" required
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">NIP / ID Karyawan <span class="text-rose-500">*</span></label>
                    <input type="text" name="employee_id" value="{{ old('employee_id', $user->employee_id) }}" required
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono uppercase focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Username Login <span class="text-rose-500">*</span></label>
                    <input type="text" name="username" value="{{ old('username', $user->username) }}" required
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Email Perusahaan <span class="text-rose-500">*</span></label>
                    <input type="email" name="email" value="{{ old('email', $user->email) }}" required
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Ganti Kata Sandi (Kosongkan jika tidak diubah)</label>
                    <input type="password" name="password" placeholder="••••••••"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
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

            <!-- Role Assignment -->
            <div class="pt-3 border-t border-slate-100">
                <label class="block font-semibold text-slate-700 mb-2">Role Hak Akses Pengguna</label>
                @php $userRoleNames = $user->roles->pluck('name')->toArray(); @endphp
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach($roles as $r)
                    <label class="flex items-center space-x-2 p-2.5 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="roles[]" value="{{ $r->name }}" {{ in_array($r->name, old('roles', $userRoleNames)) ? 'checked' : '' }} class="rounded border-slate-300 text-[#0f2b48]">
                        <span class="font-bold text-slate-800">{{ $r->name }}</span>
                    </label>
                    @endforeach
                </div>
            </div>

            <div class="pt-2">
                <label class="flex items-center space-x-2 cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $user->is_active) ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600">
                    <span class="font-bold text-slate-800">Status Akun Aktif (Dapat Login ke Sistem)</span>
                </label>
            </div>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-end space-x-3">
                <a href="{{ route('admin.users.index') }}" class="px-4 py-2 bg-slate-100 text-slate-700 font-semibold rounded-xl">
                    Batal
                </a>
                <button type="submit" class="px-6 py-2.5 bg-[#0f2b48] hover:bg-[#1a3c63] text-white font-bold rounded-xl shadow-md transition">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
