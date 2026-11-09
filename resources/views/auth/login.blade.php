@extends('layouts.auth')

@section('content')
<div class="w-full max-w-5xl bg-white rounded-2xl shadow-xl overflow-hidden border border-slate-200 grid grid-cols-1 lg:grid-cols-12">
    <!-- Left Column: Corporate Branding & Info -->
    <div class="lg:col-span-5 bg-gradient-to-br from-[#0a1d31] via-[#0f2b48] to-[#1e436a] text-white p-8 sm:p-10 flex flex-col justify-between relative overflow-hidden">
        <!-- Background Pattern -->
        <div class="absolute -right-12 -bottom-12 w-64 h-64 bg-blue-500/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -left-12 -top-12 w-64 h-64 bg-cyan-500/10 rounded-full blur-3xl pointer-events-none"></div>

        <div class="relative z-10">
            <!-- Logo & Company Name -->
            <div class="flex items-center space-x-3 mb-8">
                <div class="w-12 h-12 bg-white/10 backdrop-blur border border-white/20 rounded-xl flex items-center justify-center text-white font-extrabold text-xl shadow-inner">
                    SLI
                </div>
                <div>
                    <h1 class="text-lg font-bold tracking-tight text-white leading-tight">PT SARANA LOGISTIK INDONESIA</h1>
                    <p class="text-xs text-blue-200 tracking-wider">INTEGRATED LOGISTICS</p>
                </div>
            </div>

            <div class="space-y-4">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-blue-400/20 text-blue-200 border border-blue-400/30">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 mr-2 animate-pulse"></span>
                    Versi 2.0 Enterprise
                </span>
                <h2 class="text-2xl sm:text-3xl font-extrabold leading-snug">
                    Document Management System
                </h2>
                <p class="text-sm text-slate-300 leading-relaxed">
                    Sistem otomasi administrasi formulir digital, verifikasi berjenjang berbasis struktur organisasi, dan audit trail resmi PT Sarana Logistik Indonesia.
                </p>
            </div>

            <div class="mt-8 space-y-3 pt-6 border-t border-white/10 text-xs text-slate-300">
                <div class="flex items-center space-x-2">
                    <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <span>Dynamic Form Builder & Master Data Driven</span>
                </div>
                <div class="flex items-center space-x-2">
                    <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <span>Automatic GM & HCM Sequential Approval</span>
                </div>
                <div class="flex items-center space-x-2">
                    <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <span>Strict Document Locking & Audit Compliance</span>
                </div>
            </div>
        </div>

        <div class="relative z-10 pt-6 mt-6 border-t border-white/10 text-xs text-slate-400 flex justify-between items-center">
            <span>SLI Compliance System</span>
            <span class="text-blue-300 font-mono">WIB (UTC+7)</span>
        </div>
    </div>

    <!-- Right Column: Login Form & Quick Switcher -->
    <div class="lg:col-span-7 p-8 sm:p-10 flex flex-col justify-between bg-white">
        <div>
            <div class="mb-6">
                <h3 class="text-xl font-bold text-slate-900">Masuk ke Akun Anda</h3>
                <p class="text-xs text-slate-500 mt-1">Masukkan username atau email terdaftar beserta kata sandi Anda.</p>
            </div>

            @if(session('info'))
                <div class="mb-5 p-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-xs flex items-center space-x-2">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span>{{ session('info') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div class="mb-5 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs flex items-center space-x-2">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            <form action="{{ route('login') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="login" class="block text-xs font-semibold text-slate-700 mb-1">Username / ID Karyawan / Email</label>
                    <div class="relative">
                        <input type="text" id="login" name="login" value="{{ old('login') }}" required autofocus
                            class="w-full px-4 py-2.5 text-sm bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48] focus:border-transparent transition"
                            placeholder="Contoh: agustina, 601002, atau agustina@saranalogistikindonesia.com">
                    </div>
                    @error('login')
                        <p class="text-rose-600 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="password" class="block text-xs font-semibold text-slate-700">Kata Sandi</label>
                        <span class="text-[11px] text-slate-500">Pola: <span class="font-mono font-semibold text-[#0f2b48]">namadepan + id</span></span>
                    </div>
                    <div class="relative">
                        <input type="password" id="password" name="password" required
                            class="w-full px-4 py-2.5 text-sm bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48] focus:border-transparent transition"
                            placeholder="Contoh: agustina601002">
                    </div>
                    @error('password')
                        <p class="text-rose-600 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-between text-xs">
                    <label class="flex items-center space-x-2 cursor-pointer">
                        <input type="checkbox" name="remember" class="rounded border-slate-300 text-[#0f2b48] focus:ring-[#0f2b48]">
                        <span class="text-slate-600">Ingat sesi saya</span>
                    </label>
                    <span class="text-slate-500 text-[11px]">Admin: <code class="bg-slate-100 px-1 py-0.5 rounded text-slate-700">admin</code> / <code class="bg-slate-100 px-1 py-0.5 rounded text-slate-700">adminADM001</code></span>
                </div>

                <button type="submit"
                    class="w-full py-2.5 px-4 bg-[#0f2b48] hover:bg-[#1a3c63] text-white font-semibold rounded-xl text-sm shadow-md shadow-blue-900/10 transition flex items-center justify-center space-x-2">
                    <span>Masuk ke Sistem</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                </button>
            </form>
        </div>

        <!-- Quick Login Demo Buttons (Very useful for evaluating multi-role workflow) -->
        <div class="mt-8 pt-6 border-t border-slate-200">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Akses Cepat Login (Akun Pegawai PT SLI)</span>
                <span class="text-[10px] text-slate-400">1-Klik Langsung Masuk</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                @foreach($demoUsers as $du)
                    <form action="{{ route('quick-login') }}" method="POST">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $du->id }}">
                        <button type="submit"
                            class="w-full text-left p-2.5 rounded-xl border border-slate-200 hover:border-[#0f2b48] hover:bg-slate-50 transition group">
                            <div class="text-xs font-bold text-slate-800 group-hover:text-[#0f2b48] truncate">{{ $du->name }}</div>
                            <div class="text-[10px] text-slate-500 truncate">{{ $du->position?->name ?? 'Pegawai' }}</div>
                            <div class="mt-1">
                                <span class="inline-block px-1.5 py-0.5 text-[9px] font-medium rounded 
                                    @if($du->hasRole('Super Administrator')) bg-purple-100 text-purple-700
                                    @elseif($du->hasRole('Administrator')) bg-blue-100 text-blue-700
                                    @elseif($du->hasRole('Verifier')) bg-amber-100 text-amber-800
                                    @else bg-slate-100 text-slate-700 @endif">
                                    {{ $du->roles->first()?->name ?? 'Employee' }}
                                </span>
                            </div>
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
