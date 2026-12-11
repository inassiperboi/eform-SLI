@extends('layouts.auth')

@section('content')
<div class="w-full max-w-4xl bg-white rounded-3xl shadow-2xl overflow-hidden border border-[#e8e2d5] grid grid-cols-1 lg:grid-cols-12">
    <!-- Left Column: Corporate Branding (Khaki & Logo Forest Green) -->
    <div class="lg:col-span-5 bg-gradient-to-br from-[#02240f] via-[#043919] to-[#007c36] text-white p-8 sm:p-10 flex flex-col justify-between relative overflow-hidden">
        <!-- Background Ambient Accents -->
        <div class="absolute -right-12 -bottom-12 w-64 h-64 bg-emerald-400/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -left-12 -top-12 w-64 h-64 bg-amber-400/10 rounded-full blur-3xl pointer-events-none"></div>

        <div class="relative z-10">
            <!-- Official Logo -->
            <div class="mb-8">
                <div class="inline-flex items-center bg-white py-3 px-5 rounded-2xl shadow-lg border border-white/30">
                    <img src="{{ asset('images/logo-sli.png') }}" alt="PT Sarana Logistik Indonesia" class="h-10 w-auto object-contain">
                </div>
            </div>

            <div class="space-y-3">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-white/15 text-[#d5c39e] border border-white/20">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 mr-2 animate-pulse"></span>
                    Versi 2.0 Enterprise
                </span>
                <h2 class="text-2xl sm:text-3xl font-extrabold leading-snug tracking-tight">
                    Document Management System
                </h2>
                <p class="text-sm text-emerald-100/90 font-medium">
                    PT Sarana Logistik Indonesia
                </p>
            </div>
        </div>

        <div class="relative z-10 pt-6 mt-8 border-t border-white/15 text-xs text-emerald-200/70 flex justify-between items-center">
            <span class="font-medium text-[#d5c39e]">SLI Internal Portal</span>
            <span class="text-white font-mono">WIB (UTC+7)</span>
        </div>
    </div>

    <!-- Right Column: Clean Login Form -->
    <div class="lg:col-span-7 p-8 sm:p-12 flex flex-col justify-center bg-white">
        <div>
            <div class="mb-8 flex items-start justify-between">
                <div>
                    <h3 class="text-2xl font-bold text-slate-900 tracking-tight">Masuk ke Akun Anda</h3>
                    <p class="text-xs text-slate-500 mt-1.5">Silakan masuk menggunakan email dan kata sandi terdaftar Anda.</p>
                </div>
                <div class="lg:hidden">
                    <img src="{{ asset('images/logo-sli.png') }}" alt="PT SLI" class="h-7 w-auto object-contain">
                </div>
            </div>

            @if(session('info'))
                <div class="mb-5 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs flex items-center space-x-2">
                    <svg class="w-4 h-4 flex-shrink-0 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span>{{ session('info') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div class="mb-5 p-4 rounded-2xl bg-rose-50 border border-rose-300 text-rose-800 text-xs flex items-start space-x-3 shadow-xs">
                    <div class="w-8 h-8 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center flex-shrink-0 mt-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    </div>
                    <div>
                        <div class="font-bold text-rose-900 text-sm">Gagal Masuk</div>
                        <div class="mt-0.5 text-rose-700 leading-relaxed">{{ session('error') }}</div>
                    </div>
                </div>
            @elseif($errors->any())
                <div class="mb-5 p-4 rounded-2xl bg-rose-50 border border-rose-300 text-rose-800 text-xs flex items-start space-x-3 shadow-xs">
                    <div class="w-8 h-8 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center flex-shrink-0 mt-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    </div>
                    <div>
                        <div class="font-bold text-rose-900 text-sm">Gagal Masuk</div>
                        <div class="mt-0.5 text-rose-700 leading-relaxed">{{ $errors->first() }}</div>
                    </div>
                </div>
            @endif

            <form action="{{ route('login') }}" method="POST" class="space-y-5">
                @csrf
                <div>
                    <label for="login" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Email</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"></path></svg>
                        </div>
                        <input type="text" id="login" name="login" value="{{ old('login') }}" required autofocus
                            class="w-full pl-10 pr-4 py-3 text-sm bg-[#fbf9f5] border @error('login') border-rose-400 bg-rose-50/20 focus:ring-rose-500 @else border-[#ded8cb] focus:ring-[#007c36] @enderror rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:border-transparent transition"
                            placeholder="nama@saranalogistikindonesia.com">
                    </div>
                    @error('login')
                        <p class="text-rose-600 text-xs mt-1.5 font-medium flex items-center space-x-1">
                            <svg class="w-3.5 h-3.5 flex-shrink-0 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <span>{{ $message }}</span>
                        </p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Kata Sandi</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                        </div>
                        <input type="password" id="password" name="password" required
                            class="w-full pl-10 pr-11 py-3 text-sm bg-[#fbf9f5] border @error('password') border-rose-400 bg-rose-50/20 focus:ring-rose-500 @else border-[#ded8cb] focus:ring-[#007c36] @enderror rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:border-transparent transition"
                            placeholder="Masukkan kata sandi">
                        <button type="button" 
                            id="togglePasswordBtn"
                            onclick="togglePassword()"
                            class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-700 transition focus:outline-none"
                            title="Tampilkan / Sembunyikan Kata Sandi"
                            aria-label="Tampilkan atau sembunyikan kata sandi">
                            <!-- Icon Mata Tertutup / Silang (saat kata sandi tersembunyi / titik-titik) -->
                            <svg id="eyeClosedIcon" class="w-4 h-4 text-slate-400 hover:text-slate-600 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"></path>
                            </svg>
                            <!-- Icon Mata Terbuka (saat kata sandi terbuka / terlihat) -->
                            <svg id="eyeOpenIcon" class="w-4 h-4 text-[#007c36] transition hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                            </svg>
                        </button>
                    </div>
                    @error('password')
                        <p class="text-rose-600 text-xs mt-1.5 font-medium flex items-center space-x-1">
                            <svg class="w-3.5 h-3.5 flex-shrink-0 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <span>{{ $message }}</span>
                        </p>
                    @enderror
                </div>

                <div class="flex items-center justify-between text-xs pt-1">
                    <label class="flex items-center space-x-2 cursor-pointer">
                        <input type="checkbox" name="remember" class="rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                        <span class="text-slate-600">Ingat sesi saya</span>
                    </label>
                </div>

                <button type="submit"
                    class="w-full py-3 px-4 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-sm shadow-md shadow-emerald-900/15 transition flex items-center justify-center space-x-2">
                    <span>Masuk ke Sistem</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                </button>
            </form>
        </div>
    </div>
</div>

<script>
    function togglePassword() {
        const passwordInput = document.getElementById('password');
        const eyeOpen = document.getElementById('eyeOpenIcon');
        const eyeClosed = document.getElementById('eyeClosedIcon');

        if (!passwordInput || !eyeOpen || !eyeClosed) return;

        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            eyeOpen.classList.remove('hidden');
            eyeClosed.classList.add('hidden');
        } else {
            passwordInput.type = 'password';
            eyeOpen.classList.add('hidden');
            eyeClosed.classList.remove('hidden');
        }
    }
</script>
@endsection
