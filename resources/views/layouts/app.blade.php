<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} - SLI Document Management System</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

    <!-- Styles & Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', monospace; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-slate-100 text-slate-800 antialiased min-h-screen flex flex-col" x-data="{ sidebarOpen: false, userMenuOpen: false, notifOpen: false }">

    <div class="flex flex-1 min-h-screen">
        <!-- Sidebar Backdrop (Mobile) -->
        <div x-show="sidebarOpen" 
             x-transition:enter="transition-opacity ease-linear duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition-opacity ease-linear duration-300"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @click="sidebarOpen = false"
             class="fixed inset-0 z-40 bg-slate-900/60 backdrop-blur-sm lg:hidden" x-cloak></div>

        <!-- Sidebar Navigation -->
        <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
               class="fixed inset-y-0 left-0 z-50 w-72 bg-[#0f2b48] text-white flex flex-col justify-between transition-transform duration-300 ease-in-out lg:translate-x-0 lg:static lg:inset-auto">
            
            <div class="flex flex-col h-full overflow-hidden">
                <!-- Brand Header -->
                <div class="h-16 px-6 flex items-center justify-between border-b border-blue-900/60 bg-[#0a1d31]">
                    <a href="{{ route('dashboard') }}" class="flex items-center space-x-3">
                        <div class="w-10 h-10 rounded-xl bg-blue-600/30 border border-blue-400/30 flex items-center justify-center font-extrabold text-lg text-white shadow-inner">
                            SLI
                        </div>
                        <div class="flex flex-col">
                            <span class="text-sm font-extrabold tracking-wide text-white">DMS PT SLI</span>
                            <span class="text-[10px] text-blue-300 font-medium tracking-wider">DOC MANAGEMENT SYSTEM</span>
                        </div>
                    </a>
                    <button @click="sidebarOpen = false" class="text-slate-400 hover:text-white lg:hidden">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <!-- Navigation Links Scrollable -->
                <div class="flex-1 overflow-y-auto px-4 py-5 space-y-6 text-xs font-medium">
                    
                    <!-- Section: General -->
                    <div>
                        <div class="px-3 mb-2 text-[10px] font-bold uppercase tracking-wider text-blue-300">Utama</div>
                        <div class="space-y-1">
                            <a href="{{ route('dashboard') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('dashboard') ? 'bg-blue-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>
                                <span>Dashboard</span>
                            </a>
                        </div>
                    </div>

                    <!-- Section: Employee Document Management -->
                    <div>
                        <div class="px-3 mb-2 text-[10px] font-bold uppercase tracking-wider text-blue-300">Administrasi Dokumen</div>
                        <div class="space-y-1">
                            <a href="{{ route('submissions.create') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('submissions.create') || request()->routeIs('forms.apply') ? 'bg-blue-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                <span>Buat Pengajuan Baru</span>
                            </a>
                            <a href="{{ route('submissions.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('submissions.index') && !request()->query('status') ? 'bg-blue-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                <span>Semua Pengajuan Saya</span>
                            </a>
                            <a href="{{ route('submissions.index', ['status' => 'draft']) }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->query('status') === 'draft' ? 'bg-blue-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                <span>Draft Dokumen</span>
                            </a>
                            <a href="{{ route('submissions.index', ['status' => 'waiting']) }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->query('status') === 'waiting' ? 'bg-blue-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Menunggu Approval</span>
                            </a>
                            <a href="{{ route('submissions.index', ['status' => 'approved']) }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->query('status') === 'approved' ? 'bg-blue-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Disetujui / Selesai</span>
                            </a>
                        </div>
                    </div>

                    <!-- Section: Verifier Menu (Conditional for verifiers / GMs / HCM / Admins) -->
                    @if(auth()->user()->isVerifier() || auth()->user()->isAdmin())
                    <div>
                        <div class="px-3 mb-2 flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-amber-300">
                            <span>Wewenang Verifikasi</span>
                            <span class="px-1.5 py-0.2 rounded bg-amber-400/20 text-amber-300 text-[9px]">Verifier</span>
                        </div>
                        <div class="space-y-1">
                            <a href="{{ route('verifier.index') }}" 
                               class="flex items-center justify-between px-3 py-2.5 rounded-xl transition {{ request()->routeIs('verifier.index') || request()->routeIs('verifier.review') ? 'bg-amber-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <div class="flex items-center">
                                    <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
                                    <span>Menunggu Verifikasi</span>
                                </div>
                                @php
                                    $pendingCount = \App\Models\FormApproval::where('user_id', auth()->id())
                                        ->whereIn('status', ['pending', 'in_review'])
                                        ->whereHas('submission', function($q) {
                                            $q->whereIn('status', ['waiting_approval', 'in_review']);
                                        })->count();
                                @endphp
                                @if($pendingCount > 0)
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-500 text-white animate-pulse">{{ $pendingCount }}</span>
                                @endif
                            </a>
                            <a href="{{ route('verifier.history') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('verifier.history') ? 'bg-amber-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Riwayat Verifikasi Saya</span>
                            </a>
                        </div>
                    </div>
                    @endif

                    <!-- Section: Administrator Controls -->
                    @if(auth()->user()->isAdmin())
                    <div>
                        <div class="px-3 mb-2 text-[10px] font-bold uppercase tracking-wider text-purple-300">Administrator Control</div>
                        <div class="space-y-1">
                            <a href="{{ route('admin.forms.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.forms.*') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                                <span>Master Formulir & Builder</span>
                            </a>
                            <a href="{{ route('admin.workflows.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.workflows.*') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M5 5l7 7-7 7"></path></svg>
                                <span>Alur Approval Bertingkat</span>
                            </a>
                            <a href="{{ route('admin.pdf-templates.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.pdf-templates.*') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                                <span>Template PDF & Layout</span>
                            </a>
                            <a href="{{ route('admin.users.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.users.*') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                                <span>Master Pegawai & User</span>
                            </a>
                            <a href="{{ route('admin.divisions.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.divisions.*') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                                <span>Master Divisi</span>
                            </a>
                            <a href="{{ route('admin.departments.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.departments.*') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"></path></svg>
                                <span>Master Departemen</span>
                            </a>
                            <a href="{{ route('admin.positions.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.positions.*') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                                <span>Master Jabatan</span>
                            </a>
                            <a href="{{ route('admin.roles.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.roles.*') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                                <span>Role & Permissions</span>
                            </a>
                            <a href="{{ route('admin.monitoring.submissions') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.monitoring.submissions') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                                <span>Semua Pengajuan Perusahaan</span>
                            </a>
                            <a href="{{ route('admin.monitoring.approvals') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.monitoring.approvals') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                <span>Monitoring Antrean Approval</span>
                            </a>
                            <a href="{{ route('admin.audit.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.audit.*') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Audit Trail & Kepatuhan</span>
                            </a>
                            <a href="{{ route('admin.settings.index') }}" 
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.settings.*') ? 'bg-purple-600 text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                <span>Pengaturan Sistem</span>
                            </a>
                        </div>
                    </div>
                    @endif

                </div>

                <!-- User Footer Badge in Sidebar -->
                <div class="p-4 border-t border-blue-900/60 bg-[#0a1d31]/80">
                    <div class="flex items-center space-x-3">
                        <div class="w-9 h-9 rounded-full bg-blue-500/20 border border-blue-400/40 text-blue-200 flex items-center justify-center font-bold text-sm">
                            {{ substr(auth()->user()->name, 0, 1) }}
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="text-xs font-bold text-white truncate">{{ auth()->user()->name }}</div>
                            <div class="text-[10px] text-blue-300 truncate">{{ auth()->user()->position?->name ?? 'Pegawai' }}</div>
                        </div>
                        <form action="{{ route('logout') }}" method="POST">
                            @csrf
                            <button type="submit" title="Logout" class="text-slate-400 hover:text-rose-400 transition p-1">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Main Workspace Area -->
        <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
            <!-- Top Navbar -->
            <header class="h-16 bg-white border-b border-slate-200 px-4 sm:px-6 flex items-center justify-between sticky top-0 z-30 shadow-xs">
                <div class="flex items-center space-x-3">
                    <button @click="sidebarOpen = true" class="text-slate-600 hover:text-slate-900 lg:hidden p-1.5 rounded-lg hover:bg-slate-100">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                    </button>

                    <!-- Breadcrumb / Location -->
                    <div class="flex items-center space-x-2 text-xs text-slate-500">
                        <span class="font-bold text-[#0f2b48]">PT Sarana Logistik Indonesia</span>
                        <span>/</span>
                        <span class="text-slate-700 font-medium">{{ $breadcrumb ?? 'Sistem Manajemen Dokumen' }}</span>
                    </div>
                </div>

                <!-- Right Topbar Controls -->
                <div class="flex items-center space-x-4">
                    <!-- Live Clock (Timestamp requirement) -->
                    <div class="hidden sm:flex items-center space-x-2 px-3 py-1 bg-slate-50 border border-slate-200 rounded-lg text-xs font-mono text-slate-600"
                         x-data="{ timeStr: '' }"
                         x-init="
                            const update = () => {
                                const d = new Date();
                                timeStr = d.toLocaleDateString('id-ID', { day:'2-digit', month:'short', year:'numeric' }) + ' ' + d.toLocaleTimeString('id-ID', { hour:'2-digit', minute:'2-digit', second:'2-digit' }) + ' WIB';
                            };
                            update();
                            setInterval(update, 1000);
                         ">
                        <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <span x-text="timeStr"></span>
                    </div>

                    <!-- Notification Dropdown -->
                    <div class="relative" x-data="{ notifCount: 0 }" 
                         x-init="
                            fetch('{{ route('notifications.unread-count') }}')
                                .then(r => r.json())
                                .then(d => notifCount = d.unread_count);
                         ">
                        <button @click="notifOpen = !notifOpen" class="relative p-2 text-slate-600 hover:text-slate-900 rounded-xl hover:bg-slate-100 transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
                            <span x-show="notifCount > 0" x-text="notifCount" class="absolute top-1 right-1 px-1.5 py-0.2 text-[9px] font-bold text-white bg-rose-600 rounded-full animate-pulse" x-cloak></span>
                        </button>

                        <!-- Notification Dropdown Panel -->
                        <div x-show="notifOpen" @click.away="notifOpen = false" x-cloak
                             class="absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-2xl shadow-xl border border-slate-200 py-3 z-50">
                            <div class="px-4 py-2 border-b border-slate-100 flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-900">Notifikasi Dokumen</span>
                                <a href="{{ route('notifications.index') }}" class="text-[11px] text-blue-600 hover:underline">Lihat Semua</a>
                            </div>
                            <div class="p-3 text-center text-xs text-slate-500">
                                <a href="{{ route('notifications.index') }}" class="inline-flex items-center space-x-1 text-blue-600 hover:text-blue-800 font-semibold">
                                    <span>Buka Pusat Notifikasi Lengkap</span>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Profile Dropdown -->
                    <div class="relative">
                        <button @click="userMenuOpen = !userMenuOpen" class="flex items-center space-x-2 p-1 rounded-xl hover:bg-slate-100 transition">
                            <div class="w-8 h-8 rounded-full bg-[#0f2b48] text-white flex items-center justify-center font-bold text-xs shadow-xs">
                                {{ substr(auth()->user()->name, 0, 1) }}
                            </div>
                            <div class="hidden md:block text-left">
                                <div class="text-xs font-bold text-slate-800 leading-tight">{{ auth()->user()->name }}</div>
                                <div class="text-[10px] text-slate-500">{{ auth()->user()->roles->first()?->name ?? 'Employee' }}</div>
                            </div>
                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </button>

                        <div x-show="userMenuOpen" @click.away="userMenuOpen = false" x-cloak
                             class="absolute right-0 mt-2 w-56 bg-white rounded-2xl shadow-xl border border-slate-200 py-2 z-50 text-xs">
                            <div class="px-4 py-2 border-b border-slate-100">
                                <div class="font-bold text-slate-900">{{ auth()->user()->name }}</div>
                                <div class="text-[11px] text-slate-500 font-mono">{{ auth()->user()->employee_id }}</div>
                                <div class="text-[11px] text-slate-500">{{ auth()->user()->division?->name ?? 'Divisi Umum' }}</div>
                            </div>

                            <a href="{{ route('profile.show') }}" class="flex items-center px-4 py-2 text-slate-700 hover:bg-slate-50">
                                <svg class="w-4 h-4 mr-2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                                <span>Profil Saya</span>
                            </a>
                            <a href="{{ route('submissions.index') }}" class="flex items-center px-4 py-2 text-slate-700 hover:bg-slate-50">
                                <svg class="w-4 h-4 mr-2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                <span>Pengajuan Saya</span>
                            </a>

                            <div class="border-t border-slate-100 mt-1">
                                <form action="{{ route('logout') }}" method="POST">
                                    @csrf
                                    <button type="submit" class="w-full flex items-center px-4 py-2 text-rose-600 hover:bg-rose-50 text-left">
                                        <svg class="w-4 h-4 mr-2 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                                        <span>Keluar (Logout)</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Main Scrollable Content Body -->
            <main class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
                <!-- Flash Messages -->
                @if(session('success'))
                    <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-start justify-between shadow-xs" x-data="{ show: true }" x-show="show">
                        <div class="flex items-center space-x-3">
                            <svg class="w-5 h-5 text-emerald-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <span>{{ session('success') }}</span>
                        </div>
                        <button @click="show = false" class="text-emerald-500 hover:text-emerald-800">&times;</button>
                    </div>
                @endif

                @if(session('error'))
                    <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm flex items-start justify-between shadow-xs" x-data="{ show: true }" x-show="show">
                        <div class="flex items-center space-x-3">
                            <svg class="w-5 h-5 text-rose-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <span>{{ session('error') }}</span>
                        </div>
                        <button @click="show = false" class="text-rose-500 hover:text-rose-800">&times;</button>
                    </div>
                @endif

                @if(session('warning'))
                    <div class="mb-6 p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm flex items-start justify-between shadow-xs" x-data="{ show: true }" x-show="show">
                        <div class="flex items-center space-x-3">
                            <svg class="w-5 h-5 text-amber-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                            <span>{{ session('warning') }}</span>
                        </div>
                        <button @click="show = false" class="text-amber-500 hover:text-amber-800">&times;</button>
                    </div>
                @endif

                @yield('content')
            </main>

            <!-- Corporate Footer -->
            <footer class="bg-white border-t border-slate-200 px-6 py-4 flex flex-col sm:flex-row items-center justify-between text-xs text-slate-500">
                <div class="flex items-center space-x-2">
                    <span class="font-bold text-[#0f2b48]">PT Sarana Logistik Indonesia (SLI)</span>
                    <span>&bull;</span>
                    <span>Document Management System (DMS)</span>
                </div>
                <div class="mt-2 sm:mt-0 text-[11px] text-slate-400">
                    Sistem Berbasis Master Data & Workflow Verifikasi Otomatis
                </div>
            </footer>
        </div>
    </div>

    @livewireScripts
</body>
</html>
