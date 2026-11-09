@extends('layouts.app', ['breadcrumb' => 'Tambah Pegawai Baru'])

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Tambah Akun Pegawai Baru</h1>
            <p class="text-xs text-slate-500 mt-1">Daftarkan karyawan ke struktur organisasi SLI dan tetapkan role hak akses.</p>
        </div>
        <a href="{{ route('admin.users.index') }}" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
            &larr; Batal
        </a>
    </div>

    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs">
        <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-4 text-xs">
            @csrf

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nama Lengkap Pegawai <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: Budi Setiawan"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">NIP / ID Karyawan <span class="text-rose-500">*</span></label>
                    <input type="text" name="employee_id" value="{{ old('employee_id') }}" required placeholder="Contoh: SLI-EMP-105"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono uppercase focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Username Login <span class="text-rose-500">*</span></label>
                    <input type="text" name="username" value="{{ old('username') }}" required placeholder="Contoh: budi.setiawan"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Email Perusahaan <span class="text-rose-500">*</span></label>
                    <input type="email" name="email" value="{{ old('email') }}" required placeholder="Contoh: budi@sli.co.id"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Kata Sandi Awal <span class="text-rose-500">*</span></label>
                    <input type="password" name="password" required placeholder="Minimal 6 karakter..."
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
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

            <!-- Role Assignment -->
            <div class="pt-3 border-t border-slate-100">
                <label class="block font-semibold text-slate-700 mb-2">Role Hak Akses Pengguna</label>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach($roles as $r)
                    <label class="flex items-center space-x-2 p-2.5 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="roles[]" value="{{ $r->name }}" {{ in_array($r->name, old('roles', ['Employee'])) ? 'checked' : '' }} class="rounded border-slate-300 text-[#0f2b48]">
                        <span class="font-bold text-slate-800">{{ $r->name }}</span>
                    </label>
                    @endforeach
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-end space-x-3">
                <a href="{{ route('admin.users.index') }}" class="px-4 py-2 bg-slate-100 text-slate-700 font-semibold rounded-xl">
                    Batal
                </a>
                <button type="submit" class="px-6 py-2.5 bg-[#0f2b48] hover:bg-[#1a3c63] text-white font-bold rounded-xl shadow-md transition">
                    Simpan Pegawai Baru
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
