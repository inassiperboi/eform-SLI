@extends('layouts.app', ['breadcrumb' => 'Profil Saya'])

@section('content')
<div class="max-w-2xl mx-auto space-y-6">

    <div>
        <h1 class="text-xl font-bold text-slate-900">Profil Pegawai & Keamanan Akun</h1>
        <p class="text-xs text-slate-500 mt-1">Informasi kepegawaian resmi dan pengelolaan kata sandi.</p>
    </div>

    <!-- Read-only Official Info -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800 border-b border-slate-200 pb-2">Data Kepegawaian Resmi</h2>

        <div class="grid grid-cols-2 gap-4 text-xs">
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Nama Lengkap</span>
                <span class="font-bold text-slate-900">{{ $user->name }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">NIP / ID Karyawan</span>
                <span class="font-bold text-slate-900 font-mono">{{ $user->employee_id }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Username</span>
                <span class="font-bold text-blue-700 font-mono">{{ $user->username }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Email Perusahaan</span>
                <span class="font-bold text-slate-900">{{ $user->email }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Divisi Organisasi</span>
                <span class="font-bold text-slate-900">{{ $user->division?->name ?? '-' }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Departemen</span>
                <span class="font-bold text-slate-900">{{ $user->department?->name ?? '-' }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Jabatan</span>
                <span class="font-bold text-purple-700">{{ $user->position?->name ?? 'Staff' }} (Level {{ $user->position?->level ?? 1 }})</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Hak Akses Role</span>
                <span class="font-bold text-slate-900">{{ $user->roles->pluck('name')->implode(', ') }}</span>
            </div>
        </div>
    </div>

    <!-- Update Password & Phone -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs">
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800 border-b border-slate-200 pb-2 mb-4">Pengaturan Kontak & Kata Sandi</h2>

        <form action="{{ route('profile.update') }}" method="POST" class="space-y-4 text-xs">
            @csrf
            @method('PUT')

            <div>
                <label class="block font-semibold text-slate-700 mb-1">Nomor Telepon / WhatsApp</label>
                <input type="text" name="phone" value="{{ old('phone', $user->phone) }}"
                       class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>

            <div class="pt-2 border-t border-slate-100">
                <span class="font-bold text-slate-700 block mb-2">Ganti Kata Sandi</span>

                <div class="space-y-3">
                    <div>
                        <label class="block text-slate-600 mb-1">Kata Sandi Saat Ini</label>
                        <input type="password" name="current_password" placeholder="••••••••"
                               class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                        @error('current_password')
                            <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-600 mb-1">Kata Sandi Baru</label>
                            <input type="password" name="new_password" placeholder="Minimal 6 karakter"
                                   class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                            @error('new_password')
                                <p class="mt-1 text-[11px] font-semibold text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label class="block text-slate-600 mb-1">Konfirmasi Kata Sandi Baru</label>
                            <input type="password" name="new_password_confirmation" placeholder="Ulangi kata sandi baru"
                                   class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                        </div>
                    </div>
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 text-right">
                <button type="submit" class="px-6 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-md transition">
                    Simpan Perubahan Profil
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
