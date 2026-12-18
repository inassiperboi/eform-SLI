<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} - SLI Document Management System</title>
    @include('partials.favicon')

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
<body class="bg-[#f7f5ef] text-slate-800 antialiased min-h-screen flex flex-col"
      x-data="{ sidebarOpen: false, userMenuOpen: false, notifOpen: false, workspaceFullscreen: false }"
      @hpp-fullscreen-toggle.window="workspaceFullscreen = Boolean($event.detail); if (workspaceFullscreen) { sidebarOpen = false; }">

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
        <aside x-show="!workspaceFullscreen"
               :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
               class="fixed inset-y-0 left-0 z-50 w-72 bg-[#043919] text-white flex flex-col justify-between transition-transform duration-300 ease-in-out lg:translate-x-0 lg:static lg:inset-auto shadow-2xl lg:shadow-none border-r border-[#02240f]">

            <div class="flex flex-col h-full overflow-hidden">
                <!-- Brand Header -->
                <div class="h-20 px-5 flex items-center justify-between border-b border-[#032410] bg-[#02240f]">
                    <a href="{{ route('dashboard') }}" class="flex items-center space-x-2.5 bg-white py-1.5 px-3 rounded-xl shadow-xs hover:opacity-95 transition">
                        <img src="{{ asset('images/logo-sli.png') }}" alt="PT Sarana Logistik Indonesia" class="h-8 w-auto object-contain">
                    </a>
                    <button @click="sidebarOpen = false" class="text-emerald-300 hover:text-white lg:hidden p-1 rounded-lg">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <!-- Navigation Links Scrollable -->
                <div class="flex-1 overflow-y-auto px-4 py-5 space-y-6 text-xs font-medium">

                    <!-- Section: General -->
                    <div>
                        <div class="px-3 mb-2 text-[10px] font-bold uppercase tracking-wider text-[#d5c39e]">Utama</div>
                        <div class="space-y-1">
                            <a href="{{ route('dashboard') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('dashboard') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>
                                <span>Dashboard</span>
                            </a>
                        </div>
                    </div>

                    <!-- Section: Employee Document Management -->
                    <div>
                        <div class="px-3 mb-2 text-[10px] font-bold uppercase tracking-wider text-[#d5c39e]">Administrasi Dokumen</div>
                        <div class="space-y-1">
                            <a href="{{ route('submissions.create') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('submissions.create') || request()->routeIs('forms.apply') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                <span>Buat Pengajuan Baru</span>
                            </a>
                            <a href="{{ route('submissions.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('submissions.index') && !request()->query('status') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                <span>Semua Pengajuan Saya</span>
                            </a>
                            <a href="{{ route('submissions.index', ['status' => 'draft']) }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->query('status') === 'draft' ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                <span>Draft Dokumen</span>
                            </a>
                            <a href="{{ route('submissions.index', ['status' => 'waiting']) }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->query('status') === 'waiting' ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Menunggu Approval</span>
                            </a>
                            <a href="{{ route('submissions.index', ['status' => 'approved']) }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->query('status') === 'approved' ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Disetujui / Selesai</span>
                            </a>
                            <a href="{{ route('submissions.deviations') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('submissions.deviations') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                <span>Berita Penyimpangan</span>
                            </a>
                        </div>
                    </div>

                    <!-- Section: Persetujuan Pegawai Pengganti (Handover Cuti) -->
                    @php
                        $pendingHandoverCount = \App\Models\FormApproval::where('user_id', auth()->id())
                            ->where('status', \App\Models\FormApproval::STATUS_IN_REVIEW)
                            ->where(function($q) {
                                $q->where('step_name', 'like', '%pengganti%')
                                  ->orWhere('step_name', 'like', '%handover%')
                                  ->orWhere('step_name', 'like', '%serah terima%')
                                  ->orWhere(function ($sq) {
                                      $sq->where('step_order', 1)
                                          ->whereHas('submission.formType', function ($ftq) {
                                              $ftq->whereIn('code', ['FPC', 'FPI']);
                                          });
                                  });
                            })
                            ->whereHas('submission', function($q) {
                                $q->whereIn('status', [\App\Models\FormSubmission::STATUS_WAITING_APPROVAL, \App\Models\FormSubmission::STATUS_IN_REVIEW])
                                  ->whereColumn('form_submissions.current_step_order', 'form_approvals.step_order');
                            })->count();
                    @endphp
                    <div>
                        <div class="px-3 mb-2 flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-[#d5c39e]">
                            <span>Persetujuan Pengganti</span>
                            @if($pendingHandoverCount > 0)
                                <span class="px-1.5 py-0.2 rounded-full bg-amber-400 text-slate-900 font-extrabold text-[9px] animate-pulse">
                                    {{ $pendingHandoverCount }} Menunggu
                                </span>
                            @endif
                        </div>
                        <div class="space-y-1">
                            <a href="{{ route('verifier.handover') }}"
                               class="flex items-center justify-between px-3 py-2.5 rounded-xl transition {{ request()->routeIs('verifier.handover') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <div class="flex items-center min-w-0 pr-2">
                                    <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                                    <span class="truncate">Verifikasi Pengganti Cuti</span>
                                </div>
                                @if($pendingHandoverCount > 0)
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-500 text-white animate-pulse flex-shrink-0">{{ $pendingHandoverCount }}</span>
                                @endif
                            </a>
                        </div>
                    </div>

                    <!-- Section: Verifier Menu (Conditional for verifiers / GMs / HCM / Admins) -->
                    @if(auth()->user()->isVerifier() || auth()->user()->isAdmin())
                    <div>
                        <div class="px-3 mb-2 flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-[#d5c39e]">
                            <span>Wewenang Verifikasi</span>
                            <span class="px-1.5 py-0.2 rounded bg-emerald-500/30 text-emerald-200 text-[9px] border border-emerald-400/30">Verifier</span>
                        </div>
                        <div class="space-y-1">
                            <a href="{{ route('verifier.index') }}"
                               class="flex items-center justify-between px-3 py-2.5 rounded-xl transition {{ request()->routeIs('verifier.index') || request()->routeIs('verifier.review') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <div class="flex items-center">
                                    <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
                                    <span>Menunggu Verifikasi</span>
                                </div>
                                @php
                                    $pendingCount = \App\Models\FormApproval::pendingQueueFor((int) auth()->id())->count();
                                @endphp
                                @if($pendingCount > 0)
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-500 text-white animate-pulse">{{ $pendingCount }}</span>
                                @endif
                            </a>
                            <a href="{{ route('verifier.history') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('verifier.history') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Riwayat Verifikasi Saya</span>
                            </a>
                        </div>
                    </div>
                    @endif

                    {{-- Section: Manajemen Kebijakan Cuti (BOD & HR non-Admin) --}}
                    @if(auth()->user()->canManageAnnualLeave() && !auth()->user()->isAdmin())
                    <div>
                        <div class="px-3 mb-2 flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-[#d5c39e]">
                            <span>Manajemen Kebijakan</span>
                            <span class="px-1.5 py-0.2 rounded bg-emerald-500/30 text-emerald-200 text-[9px] border border-emerald-400/30">{{ auth()->user()->isBod() ? 'BOD' : 'HC/HR' }}</span>
                        </div>
                        <div class="space-y-1">
                            <a href="{{ route('admin.annual-leaves.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.annual-leaves.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                <span>Manajemen Cuti Tahunan</span>
                            </a>
                            <a href="{{ route('admin.work-calendar.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.work-calendar.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                <span>Kalender Kerja & Cuti Bersama</span>
                            </a>
                        </div>
                    </div>
                    @endif

                    <!-- Section: FORM HPP 1 (Divisi Bisnis & Penandatangan Terkait) -->
                    @if(auth()->user()->hasAnyHppVisibility())
                    @php
                        $pendingHppSignCount = (\Illuminate\Support\Facades\Schema::hasTable('hpp_documents') && \Illuminate\Support\Facades\Schema::hasTable('hpp_signers'))
                            ? \App\Models\HppDocument::whereIn('status', [
                                \App\Models\HppDocument::STATUS_WAITING_SIGNATURE,
                                \App\Models\HppDocument::STATUS_PARTIALLY_APPROVED,
                            ])->whereHas('currentRevision.signers', function ($q): void {
                                $q->where('status', 'pending')
                                    ->where(function ($uq): void {
                                        $uq->where('user_id', auth()->id())
                                            ->orWhere('email', auth()->user()->email);
                                    });
                            })->count()
                            : 0;
                    @endphp
                    <div>
                        <div class="px-3 mb-2 flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-[#d5c39e]">
                            <span>Divisi Bisnis & HPP 1</span>
                            <span class="px-1.5 py-0.2 rounded bg-amber-500/30 text-amber-200 text-[9px] border border-amber-400/30">Internal</span>
                        </div>
                        <div class="space-y-1">
                            <a href="{{ route('hpp.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('hpp.index') || request()->routeIs('hpp.show') || request()->routeIs('hpp.edit') || request()->routeIs('hpp.preview') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                <span>Daftar FORM HPP 1</span>
                            </a>
                            @if(auth()->user()->canCreateHpp())
                            <a href="{{ route('hpp.create') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('hpp.create') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                <span>Buat FORM HPP 1</span>
                            </a>
                            @endif
                            <a href="{{ route('hpp.approvals.inbox') }}"
                               class="flex items-center justify-between px-3 py-2.5 rounded-xl transition {{ request()->routeIs('hpp.approvals.inbox') || request()->routeIs('hpp.approval.show') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <div class="flex items-center min-w-0 pr-2">
                                    <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                    <span class="truncate">Persetujuan HPP 1</span>
                                </div>
                                @if($pendingHppSignCount > 0)
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-500 text-white animate-pulse flex-shrink-0">{{ $pendingHppSignCount }}</span>
                                @endif
                            </a>
                            <a href="{{ route('hpp.approvals.history') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('hpp.approvals.history') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Approval History HPP 1</span>
                            </a>
                            @if(auth()->user()->canManageHppMasters())
                            <a href="{{ route('hpp.master.items.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('hpp.master.items.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path></svg>
                                <span>Master Item HPP 1</span>
                            </a>
                            <a href="{{ route('hpp.master.units.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('hpp.master.units.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"></path></svg>
                                <span>Master Satuan HPP 1</span>
                            </a>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Section: Penerimaan Konfirmasi Dokumen HC -->
                    @if(auth()->user()->canAccessHcDocumentConfirmation())
                    @php
                        $pendingHcCount = \App\Models\HcDocumentConfirmation::where('status', \App\Models\HcDocumentConfirmation::STATUS_PENDING)->count();
                    @endphp
                    <div>
                        <div class="px-3 mb-2 flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-[#d5c39e]">
                            <span>Pengecekan Dokumen HC</span>
                            <span class="px-1.5 py-0.2 rounded bg-emerald-500/30 text-emerald-200 text-[9px] border border-emerald-400/30">HC Dept</span>
                        </div>
                        <div class="space-y-1">
                            <a href="{{ route('hc.confirmations.index') }}"
                               class="flex items-center justify-between px-3 py-2.5 rounded-xl transition {{ request()->routeIs('hc.confirmations.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <div class="flex items-center min-w-0 pr-2">
                                    <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                    <span class="truncate">Konfirmasi Dokumen Selesai</span>
                                </div>
                                @if($pendingHcCount > 0)
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-rose-500 text-white animate-pulse flex-shrink-0">{{ $pendingHcCount }}</span>
                                @endif
                            </a>
                        </div>
                    </div>
                    @endif

                    <!-- Section: Rekapitulasi Pengajuan Pegawai (Non-Admin HC/GM/BOD) -->
                    @if(auth()->user()->canAccessEmployeeRecap() && !auth()->user()->isAdmin())
                    <div>
                        <div class="px-3 mb-2 flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-[#d5c39e]">
                            <span>Rekapitulasi Pegawai</span>
                            <span class="px-1.5 py-0.2 rounded bg-amber-500/30 text-amber-200 text-[9px] border border-amber-400/30">Arsip</span>
                        </div>
                        <div class="space-y-1">
                            <a href="{{ route('recap.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('recap.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"></path></svg>
                                <span>Rekap Pengajuan (Folder)</span>
                            </a>
                        </div>
                    </div>
                    @endif

                    <!-- Section: Administrator Controls -->
                    @if(auth()->user()->isAdmin())
                    <div>
                        <div class="px-3 mb-2 text-[10px] font-bold uppercase tracking-wider text-[#d5c39e]">Administrator Control</div>
                        <div class="space-y-1">
                            <a href="{{ route('admin.forms.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.forms.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                                <span>Master Formulir & Builder</span>
                            </a>
                            <a href="{{ route('admin.workflows.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.workflows.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M5 5l7 7-7 7"></path></svg>
                                <span>Alur Approval Bertingkat</span>
                            </a>
                            <a href="{{ route('admin.pdf-templates.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.pdf-templates.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                                <span>Template PDF & Layout</span>
                            </a>
                            <a href="{{ route('admin.users.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.users.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                                <span>Master Pegawai & User</span>
                            </a>
                            <a href="{{ route('admin.annual-leaves.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.annual-leaves.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                <span>Manajemen Cuti Tahunan</span>
                            </a>
                            <a href="{{ route('admin.work-calendar.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.work-calendar.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                <span>Kalender Kerja & Cuti Bersama</span>
                            </a>
                            <a href="{{ route('admin.announcements.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.announcements.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"></path></svg>
                                <span>Pengumuman</span>
                            </a>
                            <a href="{{ route('admin.divisions.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.divisions.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                                <span>Master Divisi</span>
                            </a>
                            <a href="{{ route('admin.departments.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.departments.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"></path></svg>
                                <span>Master Departemen</span>
                            </a>
                            <a href="{{ route('admin.positions.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.positions.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                                <span>Master Jabatan</span>
                            </a>
                            <a href="{{ route('admin.roles.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.roles.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                                <span>Role & Permissions</span>
                            </a>
                            <a href="{{ route('admin.monitoring.submissions') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.monitoring.submissions') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                                <span>Semua Pengajuan Perusahaan</span>
                            </a>
                            <a href="{{ route('admin.monitoring.calendar') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.monitoring.calendar') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                <span>Kalender Monitoring Pegawai</span>
                            </a>
                            <a href="{{ route('recap.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('recap.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"></path></svg>
                                <span>Rekap Pengajuan (Folder)</span>
                            </a>
                            <a href="{{ route('admin.monitoring.approvals') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.monitoring.approvals') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                <span>Monitoring Antrean Approval</span>
                            </a>
                            <a href="{{ route('admin.audit.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.audit.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>Audit Trail & Kepatuhan</span>
                            </a>
                            <a href="{{ route('admin.settings.index') }}"
                               class="flex items-center px-3 py-2.5 rounded-xl transition {{ request()->routeIs('admin.settings.*') ? 'bg-[#007c36] text-white font-semibold shadow-sm' : 'text-emerald-100/80 hover:bg-white/10 hover:text-white' }}">
                                <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                <span>Pengaturan Sistem</span>
                            </a>
                        </div>
                    </div>
                    @endif

                </div>

                <!-- User Footer Badge in Sidebar -->
                <div class="p-4 border-t border-[#032410] bg-[#02240f]/90">
                    <div class="flex items-center space-x-3">
                        <div class="w-9 h-9 rounded-full bg-[#007c36] border border-emerald-400/40 text-white flex items-center justify-center font-bold text-sm shadow-xs">
                            {{ substr(auth()->user()->name, 0, 1) }}
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="text-xs font-bold text-white truncate">{{ auth()->user()->name }}</div>
                            <div class="text-[10px] text-[#d5c39e] truncate">{{ auth()->user()->position?->name ?? 'Pegawai' }}</div>
                        </div>
                        <form action="{{ route('logout') }}" method="POST">
                            @csrf
                            <button type="submit" title="Logout" class="text-emerald-300 hover:text-rose-400 transition p-1">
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
            <header x-show="!workspaceFullscreen" class="h-16 bg-white border-b border-[#e8e2d5] px-4 sm:px-6 flex items-center justify-between sticky top-0 z-30 shadow-xs">
                <div class="flex items-center space-x-3">
                    <button @click="sidebarOpen = true" class="text-slate-700 hover:text-[#007c36] lg:hidden p-1.5 rounded-lg hover:bg-[#f7f5ef] transition">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                    </button>

                    <!-- Mobile Brand Logo -->
                    <div class="lg:hidden flex items-center">
                        <img src="{{ asset('images/logo-sli.png') }}" alt="PT SLI" class="h-7 w-auto object-contain">
                    </div>

                    <!-- Breadcrumb / Location -->
                    <div class="hidden sm:flex items-center space-x-2 text-xs text-slate-500">
                        <span class="font-bold text-[#007c36]">PT Sarana Logistik Indonesia</span>
                        <span>/</span>
                        <span class="text-slate-700 font-medium truncate max-w-xs sm:max-w-md">{{ $breadcrumb ?? 'Sistem Manajemen Dokumen' }}</span>
                    </div>
                </div>

                <!-- Right Topbar Controls -->
                <div class="flex items-center space-x-3 sm:space-x-4">
                    <!-- Live Clock (Timestamp requirement) -->
                    <div class="hidden md:flex items-center space-x-2 px-3 py-1 bg-[#f7f5ef] border border-[#e8e2d5] rounded-lg text-xs font-mono text-slate-700"
                         x-data="{ timeStr: '' }"
                         x-init="
                            const fmt = new Intl.DateTimeFormat('en-GB', {
                                timeZone: 'Asia/Jakarta',
                                day: '2-digit',
                                month: '2-digit',
                                year: 'numeric',
                                hour: '2-digit',
                                minute: '2-digit',
                                second: '2-digit',
                                hour12: false
                            });
                            const update = () => {
                                const parts = Object.fromEntries(fmt.formatToParts(new Date()).map(p => [p.type, p.value]));
                                timeStr = `${parts.day}/${parts.month}/${parts.year} ${parts.hour}:${parts.minute}:${parts.second} WIB`;
                            };
                            update();
                            setInterval(update, 1000);
                         ">
                        <svg class="w-3.5 h-3.5 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <span x-text="timeStr"></span>
                    </div>

                    <!-- Notification Dropdown -->
                    <div class="relative" x-data="{ notifCount: 0 }"
                         x-init="
                            fetch('{{ route('notifications.unread-count') }}')
                                .then(r => r.json())
                                .then(d => notifCount = d.unread_count);
                         ">
                        <button @click="notifOpen = !notifOpen" class="relative p-2 text-slate-600 hover:text-[#007c36] rounded-xl hover:bg-[#f7f5ef] transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
                            <span x-show="notifCount > 0" x-text="notifCount" class="absolute top-1 right-1 px-1.5 py-0.2 text-[9px] font-bold text-white bg-rose-600 rounded-full animate-pulse" x-cloak></span>
                        </button>

                        <!-- Notification Dropdown Panel -->
                        <div x-show="notifOpen" @click.away="notifOpen = false" x-cloak
                             class="absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-2xl shadow-xl border border-[#e8e2d5] py-3 z-50">
                            <div class="px-4 py-2 border-b border-slate-100 flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-900">Notifikasi Dokumen</span>
                                <a href="{{ route('notifications.index') }}" class="text-[11px] text-[#007c36] font-semibold hover:underline">Lihat Semua</a>
                            </div>
                            <div class="p-3 text-center text-xs text-slate-500">
                                <a href="{{ route('notifications.index') }}" class="inline-flex items-center space-x-1 text-[#007c36] hover:text-[#00632b] font-semibold">
                                    <span>Buka Pusat Notifikasi Lengkap</span>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Profile Dropdown -->
                    <div class="relative">
                        <button @click="userMenuOpen = !userMenuOpen" class="flex items-center space-x-2 p-1 rounded-xl hover:bg-[#f7f5ef] transition">
                            <div class="w-8 h-8 rounded-full bg-[#007c36] text-white flex items-center justify-center font-bold text-xs shadow-xs">
                                {{ substr(auth()->user()->name, 0, 1) }}
                            </div>
                            <div class="hidden md:block text-left">
                                <div class="text-xs font-bold text-slate-800 leading-tight">{{ auth()->user()->name }}</div>
                                <div class="text-[10px] text-slate-500">{{ auth()->user()->roles->first()?->name ?? 'Employee' }}</div>
                            </div>
                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </button>

                        <div x-show="userMenuOpen" @click.away="userMenuOpen = false" x-cloak
                             class="absolute right-0 mt-2 w-56 bg-white rounded-2xl shadow-xl border border-[#e8e2d5] py-2 z-50 text-xs">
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

                @if(isset($activeBannerAnnouncements) && $activeBannerAnnouncements->isNotEmpty())
                    <div id="announcement-banner-stack" class="mb-6 space-y-3">
                        @foreach($activeBannerAnnouncements as $bannerAnn)
                            <div data-announcement-banner="{{ $bannerAnn->id }}"
                                 class="relative rounded-2xl border border-emerald-200 bg-white shadow-sm overflow-hidden">
                                <div class="flex flex-col sm:flex-row sm:items-start gap-4 p-4 pr-12">
                                    <div class="w-10 h-10 rounded-xl bg-emerald-50 text-[#007c36] flex items-center justify-center shrink-0">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"></path></svg>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2 mb-1">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-[#007c36]">
                                                Pengumuman
                                            </span>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-600">
                                                {{ $bannerAnn->target_scope === 'all' ? 'Seluruh Pegawai' : $bannerAnn->departments->pluck('name')->implode(', ') }}
                                            </span>
                                        </div>
                                        <h3 class="text-sm font-bold text-slate-900">{{ $bannerAnn->title }}</h3>
                                        @if($bannerAnn->content)
                                            <p class="mt-1 text-sm text-slate-600 whitespace-pre-line">{{ $bannerAnn->content }}</p>
                                        @endif
                                        @if($bannerAnn->attachment_path)
                                            <div class="mt-3">
                                                @if($bannerAnn->isImageAttachment())
                                                    <a href="{{ route('announcements.attachment', $bannerAnn->id) }}" target="_blank" class="inline-block">
                                                        <img src="{{ route('announcements.attachment', $bannerAnn->id) }}"
                                                             alt="{{ $bannerAnn->title }}"
                                                             class="max-h-56 rounded-xl border border-slate-200 object-contain">
                                                    </a>
                                                @else
                                                    <a href="{{ route('announcements.attachment', ['announcement' => $bannerAnn->id, 'download' => 1]) }}"
                                                       class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-semibold bg-emerald-50 text-[#007c36] hover:bg-emerald-100 transition">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                                        <span>Unduh Lampiran ({{ $bannerAnn->attachment_name ?: 'Dokumen' }})</span>
                                                    </a>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                <button type="button"
                                        onclick="window.dismissSliAnnouncement({{ $bannerAnn->id }}, this.closest('[data-announcement-banner]'))"
                                        aria-label="Tutup pengumuman"
                                        title="Tutup pengumuman"
                                        class="absolute top-3 right-3 w-8 h-8 rounded-lg flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif

                @yield('content')
            </main>

            <!-- Corporate Footer -->
            <footer class="bg-white border-t border-[#e8e2d5] px-4 sm:px-6 py-4 flex flex-col sm:flex-row items-center justify-between text-xs text-slate-500 gap-2">
                <div class="flex items-center space-x-2">
                    <img src="{{ asset('images/logo-sli.png') }}" alt="PT SLI" class="h-5 w-auto object-contain hidden sm:block">
                </div>
                <div class="text-[11px] text-slate-500 font-medium text-center sm:text-right">
                    Dibuat oleh IT Support PT. Sarana Logistik Indonesia 2026
                </div>
            </footer>
        </div>
    </div>

    @livewireScripts
    <script>
        window.SLIDatePicker = window.SLIDatePicker || {
            parseIso(val) {
                if (val === null || val === undefined) return '';
                const str = String(val).trim();
                if (!str) return '';

                let m = str.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
                if (m) {
                    const y = parseInt(m[1], 10), mo = parseInt(m[2], 10), d = parseInt(m[3], 10);
                    return this.isValidYmd(y, mo, d) ? this.padYmd(y, mo, d) : '';
                }

                m = str.match(/^(\d{1,2})\s*\/\s*(\d{1,2})\s*\/\s*(\d{4})$/);
                if (m) {
                    const d = parseInt(m[1], 10), mo = parseInt(m[2], 10), y = parseInt(m[3], 10);
                    return this.isValidYmd(y, mo, d) ? this.padYmd(y, mo, d) : '';
                }

                m = str.match(/^(\d{1,2})-(\d{1,2})-(\d{4})$/);
                if (m) {
                    const d = parseInt(m[1], 10), mo = parseInt(m[2], 10), y = parseInt(m[3], 10);
                    return this.isValidYmd(y, mo, d) ? this.padYmd(y, mo, d) : '';
                }

                return '';
            },
            isValidYmd(y, m, d) {
                if (y < 1900 || y > 2100 || m < 1 || m > 12 || d < 1 || d > 31) return false;
                const dt = new Date(y, m - 1, d);
                return dt.getFullYear() === y && dt.getMonth() === (m - 1) && dt.getDate() === d;
            },
            padYmd(y, m, d) {
                return String(y).padStart(4, '0') + '-' + String(m).padStart(2, '0') + '-' + String(d).padStart(2, '0');
            },
            formatDmy(val) {
                const iso = this.parseIso(val);
                if (!iso) return '';
                const [y, m, d] = iso.split('-');
                return `${d}/${m}/${y}`;
            },
            formatTyping(raw, isDelete, atEnd) {
                const trimmed = String(raw || '').trim();
                if (/^(\d{4})-(\d{1,2})-(\d{1,2})$/.test(trimmed)) {
                    const dmy = this.formatDmy(trimmed);
                    if (dmy) return dmy;
                }
                if (/^(\d{1,2})-(\d{1,2})-(\d{4})$/.test(trimmed)) {
                    const dmy = this.formatDmy(trimmed);
                    if (dmy) return dmy;
                }
                let cleaned = trimmed.replace(/-/g, '/').replace(/[^0-9/]/g, '').replace(/\/+/g, '/').replace(/^\//, '');
                if (/^\d{8}$/.test(cleaned)) {
                    return cleaned.slice(0, 2) + '/' + cleaned.slice(2, 4) + '/' + cleaned.slice(4, 8);
                }
                if (!isDelete && atEnd) {
                    if (/^\d{2}$/.test(cleaned) || /^\d{1,2}\/\d{2}$/.test(cleaned)) {
                        cleaned += '/';
                    }
                }
                return cleaned.slice(0, 10);
            },
            initPicker(container) {
                if (!container || container.dataset.dmyBound === '1') return;
                container.dataset.dmyBound = '1';

                const display = container.querySelector('[data-dmy-display]');
                const hidden = container.querySelector('[data-dmy-value]');
                const native = container.querySelector('[data-dmy-native]');
                const trigger = container.querySelector('[data-dmy-trigger]');
                if (!display || !hidden) return;

                const initialIso = this.parseIso(hidden.value || display.value);
                if (initialIso) {
                    hidden.value = initialIso;
                    display.value = this.formatDmy(initialIso);
                    if (native) native.value = initialIso;
                } else if (display.value.trim() !== '') {
                    display.setCustomValidity('Format tanggal harus dd/mm/yyyy (contoh: 16/11/2026).');
                }

                const emitHiddenChange = (prevVal, nextVal) => {
                    if (prevVal !== nextVal) {
                        hidden.dispatchEvent(new Event('input', { bubbles: true }));
                        hidden.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                };

                const syncFromDisplay = (e, reformatOnValid) => {
                    const isDelete = Boolean(e && e.inputType && e.inputType.startsWith('delete'));
                    const selStart = display.selectionStart;
                    const atEnd = selStart === display.value.length;

                    if (e && e.type === 'input') {
                        const formatted = this.formatTyping(display.value, isDelete, atEnd);
                        if (formatted !== display.value) {
                            const lenDiff = formatted.length - display.value.length;
                            display.value = formatted;
                            if (!atEnd && typeof selStart === 'number') {
                                const nextPos = Math.max(0, Math.min(formatted.length, selStart + lenDiff));
                                try {
                                    display.setSelectionRange(nextPos, nextPos);
                                } catch (err) {}
                            }
                        }
                    }

                    const prevHidden = hidden.value;
                    const trimmed = display.value.trim();
                    if (trimmed === '') {
                        hidden.value = '';
                        if (native) native.value = '';
                        display.setCustomValidity('');
                        emitHiddenChange(prevHidden, '');
                        return;
                    }

                    const iso = this.parseIso(trimmed);
                    if (iso) {
                        hidden.value = iso;
                        if (native) native.value = iso;
                        if (reformatOnValid) {
                            display.value = this.formatDmy(iso);
                        }
                        display.setCustomValidity('');
                        emitHiddenChange(prevHidden, iso);
                    } else {
                        hidden.value = '';
                        if (native) native.value = '';
                        display.setCustomValidity('Tanggal tidak valid. Gunakan format dd/mm/yyyy (contoh: 16/11/2026).');
                        emitHiddenChange(prevHidden, '');
                    }
                };

                display.addEventListener('input', (e) => syncFromDisplay(e, false));
                display.addEventListener('change', (e) => syncFromDisplay(e, true));
                display.addEventListener('blur', (e) => syncFromDisplay(e, true));

                container._syncDmy = () => syncFromDisplay(null, true);

                if (trigger && native) {
                    trigger.addEventListener('click', (ev) => {
                        ev.preventDefault();
                        if (typeof native.showPicker === 'function') {
                            try {
                                native.showPicker();
                                return;
                            } catch (err) {}
                        }
                        native.focus();
                        native.click();
                    });

                    native.addEventListener('input', () => {
                        const prevHidden = hidden.value;
                        const iso = this.parseIso(native.value);
                        if (iso) {
                            hidden.value = iso;
                            display.value = this.formatDmy(iso);
                            display.setCustomValidity('');
                            emitHiddenChange(prevHidden, iso);
                        }
                    });

                    native.addEventListener('change', () => {
                        const prevHidden = hidden.value;
                        const iso = this.parseIso(native.value);
                        if (iso) {
                            hidden.value = iso;
                            display.value = this.formatDmy(iso);
                            display.setCustomValidity('');
                            emitHiddenChange(prevHidden, iso);
                        } else {
                            hidden.value = '';
                            display.value = '';
                            display.setCustomValidity('');
                            emitHiddenChange(prevHidden, '');
                        }
                    });
                }
            },
            initAll(root = document) {
                root.querySelectorAll('[data-dmy-picker]').forEach((el) => this.initPicker(el));
                if (!document.body.dataset.dmyPageshowBound) {
                    document.body.dataset.dmyPageshowBound = '1';
                    window.addEventListener('pageshow', () => {
                        document.querySelectorAll('[data-dmy-picker]').forEach((el) => {
                            if (typeof el._syncDmy === 'function') {
                                el._syncDmy();
                            }
                        });
                    });
                }
            }
        };

        window.SLITimePicker = window.SLITimePicker || {
            parse24h(val) {
                if (val === null || val === undefined) return '';
                const str = String(val).trim();
                if (!str) return '';

                let m = str.match(/^(\d{1,2})\s*[:.]\s*(\d{2})(?::\d{2})?\s*(AM|PM)?$/i);
                if (m) {
                    let h = parseInt(m[1], 10);
                    const min = parseInt(m[2], 10);
                    const ampm = m[3] ? m[3].toUpperCase() : '';
                    if (ampm) {
                        if (h < 1 || h > 12 || min < 0 || min > 59) return '';
                        if (ampm === 'PM' && h < 12) h += 12;
                        if (ampm === 'AM' && h === 12) h = 0;
                    }
                    if (h >= 0 && h <= 23 && min >= 0 && min <= 59) {
                        return String(h).padStart(2, '0') + ':' + String(min).padStart(2, '0');
                    }
                    return '';
                }

                if (/^\d{4}$/.test(str)) {
                    const h = parseInt(str.slice(0, 2), 10);
                    const min = parseInt(str.slice(2, 4), 10);
                    if (h >= 0 && h <= 23 && min >= 0 && min <= 59) {
                        return str.slice(0, 2) + ':' + str.slice(2, 4);
                    }
                }

                return '';
            },
            formatTyping(raw, isDelete, atEnd) {
                const str = String(raw || '').trim();
                const parsed = this.parse24h(str);
                if (parsed && /^\d{1,2}\s*[:.]\s*\d{2}/.test(str)) {
                    return parsed;
                }
                let cleaned = str.replace(/[^0-9:]/g, '');
                if (/^\d{4}$/.test(cleaned)) {
                    return cleaned.slice(0, 2) + ':' + cleaned.slice(2, 4);
                }
                if (!isDelete && atEnd && /^\d{2}$/.test(cleaned)) {
                    cleaned += ':';
                }
                return cleaned.slice(0, 5);
            },
            closeAllPopovers(except = null) {
                document.querySelectorAll('[data-time24-popover]').forEach((pop) => {
                    if (pop !== except) {
                        pop.classList.add('hidden');
                    }
                });
            },
            buildPopover(input, container) {
                let popover = container.querySelector('[data-time24-popover]');
                if (popover) return popover;

                popover = document.createElement('div');
                popover.setAttribute('data-time24-popover', '1');
                popover.className = 'hidden absolute left-0 top-full mt-1.5 z-50 w-72 bg-white border border-slate-200 rounded-xl shadow-xl p-3 text-xs';

                const getParts = () => {
                    const normalized = this.parse24h(input.value);
                    if (normalized) {
                        return normalized.split(':');
                    }
                    return ['08', '00'];
                };

                const renderButtons = () => {
                    const [curH, curM] = getParts();
                    popover.innerHTML = '';

                    const header = document.createElement('div');
                    header.className = 'flex items-center justify-between border-b border-slate-100 pb-2 mb-2';
                    header.innerHTML = '<span class="font-bold text-slate-700">Pilih Jam (Format 24 Jam)</span><span class="font-mono font-bold text-[#007c36]">' + curH + ':' + curM + '</span>';
                    popover.appendChild(header);

                    const hLabel = document.createElement('div');
                    hLabel.className = 'text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1';
                    hLabel.textContent = 'Jam (00 - 23)';
                    popover.appendChild(hLabel);

                    const hGrid = document.createElement('div');
                    hGrid.className = 'grid grid-cols-6 gap-1 mb-2.5';
                    for (let h = 0; h < 24; h++) {
                        const hh = String(h).padStart(2, '0');
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.textContent = hh;
                        btn.className = 'py-1 rounded font-mono text-[11px] font-semibold border transition ' + (hh === curH ? 'bg-[#007c36] text-white border-[#007c36]' : 'bg-slate-50 hover:bg-emerald-50 text-slate-700 border-slate-200');
                        btn.addEventListener('click', (ev) => {
                            ev.stopPropagation();
                            const [, latestM] = getParts();
                            this.applyValue(input, hh + ':' + latestM);
                            renderButtons();
                        });
                        hGrid.appendChild(btn);
                    }
                    popover.appendChild(hGrid);

                    const mLabel = document.createElement('div');
                    mLabel.className = 'text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1';
                    mLabel.textContent = 'Menit (00 - 59)';
                    popover.appendChild(mLabel);

                    const mGrid = document.createElement('div');
                    mGrid.className = 'grid grid-cols-6 gap-1 mb-2';
                    for (let m = 0; m < 60; m += 5) {
                        const mm = String(m).padStart(2, '0');
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.textContent = mm;
                        btn.className = 'py-1 rounded font-mono text-[11px] font-semibold border transition ' + (mm === curM ? 'bg-[#007c36] text-white border-[#007c36]' : 'bg-slate-50 hover:bg-emerald-50 text-slate-700 border-slate-200');
                        btn.addEventListener('click', (ev) => {
                            ev.stopPropagation();
                            const [latestH] = getParts();
                            this.applyValue(input, latestH + ':' + mm);
                            popover.classList.add('hidden');
                        });
                        mGrid.appendChild(btn);
                    }
                    popover.appendChild(mGrid);

                    const footer = document.createElement('div');
                    footer.className = 'flex items-center justify-between pt-1 border-t border-slate-100 text-[10px] text-slate-400';
                    footer.innerHTML = '<span>Ketik langsung HH:mm untuk menit spesifik</span>';
                    const closeBtn = document.createElement('button');
                    closeBtn.type = 'button';
                    closeBtn.textContent = 'Tutup';
                    closeBtn.className = 'px-2 py-0.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded font-semibold';
                    closeBtn.addEventListener('click', (ev) => {
                        ev.stopPropagation();
                        popover.classList.add('hidden');
                    });
                    footer.appendChild(closeBtn);
                    popover.appendChild(footer);
                };

                popover._renderButtons = renderButtons;
                container.appendChild(popover);
                return popover;
            },
            applyValue(input, value) {
                input.value = value;
                input.setCustomValidity('');
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            },
            initPicker(container) {
                if (!container || container.dataset.time24Bound === '1') return;
                container.dataset.time24Bound = '1';

                const input = container.querySelector('[data-time24-input]');
                const trigger = container.querySelector('[data-time24-trigger]');
                if (!input) return;

                if (input.value.trim() !== '') {
                    const initial = this.parse24h(input.value);
                    if (initial) {
                        input.value = initial;
                    }
                }

                input.addEventListener('input', (e) => {
                    const isDelete = Boolean(e && e.inputType && e.inputType.startsWith('delete'));
                    const atEnd = input.selectionStart === input.value.length;
                    const formatted = this.formatTyping(input.value, isDelete, atEnd);
                    if (formatted !== input.value) {
                        input.value = formatted;
                    }
                    const trimmed = input.value.trim();
                    if (trimmed === '') {
                        input.setCustomValidity('');
                        return;
                    }
                    if (/^\d{2}:\d{2}$/.test(trimmed) && this.parse24h(trimmed)) {
                        input.setCustomValidity('');
                    } else {
                        input.setCustomValidity('Gunakan format jam 24 jam HH:mm (contoh: 08:30 atau 17:45).');
                    }
                });

                input.addEventListener('blur', () => {
                    const trimmed = input.value.trim();
                    if (trimmed === '') {
                        input.setCustomValidity('');
                        return;
                    }
                    const parsed = this.parse24h(trimmed);
                    if (parsed) {
                        if (input.value !== parsed) {
                            this.applyValue(input, parsed);
                        } else {
                            input.setCustomValidity('');
                        }
                    }
                });

                if (trigger) {
                    const popover = this.buildPopover(input, container);
                    trigger.addEventListener('click', (ev) => {
                        ev.preventDefault();
                        ev.stopPropagation();
                        const wasHidden = popover.classList.contains('hidden');
                        this.closeAllPopovers(popover);
                        if (wasHidden) {
                            if (typeof popover._renderButtons === 'function') {
                                popover._renderButtons();
                            }
                            popover.classList.remove('hidden');
                        } else {
                            popover.classList.add('hidden');
                        }
                    });
                }
            },
            initAll(root = document) {
                root.querySelectorAll('[data-time24-picker]').forEach((el) => this.initPicker(el));
                if (!document.body.dataset.time24DocBound) {
                    document.body.dataset.time24DocBound = '1';
                    document.addEventListener('click', (ev) => {
                        if (!ev.target.closest('[data-time24-picker]')) {
                            this.closeAllPopovers();
                        }
                    });
                }
            }
        };

        window.SLIParseNumber = window.SLIParseNumber || function (val) {
            if (typeof val === 'number') return isFinite(val) ? val : 0;
            if (val === null || val === undefined) return 0;
            const str = String(val).trim();
            if (!str) return 0;
            if (/^-?\d+(\.\d+)?$/.test(str)) return parseFloat(str) || 0;
            const cleaned = str.replace(/[^0-9,.\-]/g, '');
            if (!cleaned || cleaned === '-') return 0;
            if (cleaned.includes(',') && cleaned.includes('.')) {
                return parseFloat(cleaned.replace(/\./g, '').replace(',', '.')) || 0;
            }
            if (cleaned.includes(',')) {
                return parseFloat(cleaned.replace(',', '.')) || 0;
            }
            if (/^-?\d{1,3}(\.\d{3})+$/.test(cleaned)) {
                return parseFloat(cleaned.replace(/\./g, '')) || 0;
            }
            return parseFloat(cleaned) || 0;
        };

        window.SLIFormatRupiah = window.SLIFormatRupiah || function (val, decimals = 2) {
            const num = window.SLIParseNumber(val);
            const sign = num < 0 ? '-' : '';
            const absNum = Math.abs(num);
            const fixed = absNum.toFixed(decimals);
            const [intPart, decPart] = fixed.split('.');
            const intFormatted = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            return decimals > 0 ? `${sign}Rp ${intFormatted},${decPart}` : `${sign}Rp ${intFormatted}`;
        };

        window.SLITerbilang = window.SLITerbilang || function (val) {
            const units = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
            const spellInt = (n) => {
                if (n < 12) return units[n];
                if (n < 20) return spellInt(n - 10) + ' Belas';
                if (n < 100) {
                    const tens = spellInt(Math.floor(n / 10)) + ' Puluh';
                    const rem = n % 10;
                    return rem > 0 ? `${tens} ${spellInt(rem)}` : tens;
                }
                if (n < 200) {
                    const rem = n - 100;
                    return rem > 0 ? `Seratus ${spellInt(rem)}` : 'Seratus';
                }
                if (n < 1000) {
                    const h = spellInt(Math.floor(n / 100)) + ' Ratus';
                    const rem = n % 100;
                    return rem > 0 ? `${h} ${spellInt(rem)}` : h;
                }
                if (n < 2000) {
                    const rem = n - 1000;
                    return rem > 0 ? `Seribu ${spellInt(rem)}` : 'Seribu';
                }
                if (n < 1000000) {
                    const th = spellInt(Math.floor(n / 1000)) + ' Ribu';
                    const rem = n % 1000;
                    return rem > 0 ? `${th} ${spellInt(rem)}` : th;
                }
                if (n < 1000000000) {
                    const m = spellInt(Math.floor(n / 1000000)) + ' Juta';
                    const rem = n % 1000000;
                    return rem > 0 ? `${m} ${spellInt(rem)}` : m;
                }
                if (n < 1000000000000) {
                    const b = spellInt(Math.floor(n / 1000000000)) + ' Miliar';
                    const rem = n % 1000000000;
                    return rem > 0 ? `${b} ${spellInt(rem)}` : b;
                }
                const t = spellInt(Math.floor(n / 1000000000000)) + ' Triliun';
                const rem = n % 1000000000000;
                return rem > 0 ? `${t} ${spellInt(rem)}` : t;
            };

            const num = Math.round(window.SLIParseNumber(val) * 100) / 100;
            if (Math.abs(num) < 0.005) return 'Nol Rupiah';
            const prefix = num < 0 ? 'Minus ' : '';
            const fixed = Math.abs(num).toFixed(2);
            const [intStr, decStr] = fixed.split('.');
            const intVal = parseInt(intStr, 10);
            let words = intVal === 0 ? 'Nol' : spellInt(intVal).replace(/\s+/g, ' ').trim();
            if (parseInt(decStr, 10) > 0) {
                const digitWords = ['Nol', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan'];
                const decWords = decStr.split('').map((d) => digitWords[parseInt(d, 10)] || '');
                words += ' Koma ' + decWords.join(' ');
            }
            return `${prefix}${words} Rupiah`;
        };

        document.addEventListener('DOMContentLoaded', () => {
            window.SLIDatePicker.initAll();
            window.SLITimePicker.initAll();
        });

        window.dismissSliAnnouncement = async function(announcementId, elementToHide) {
            if (elementToHide) {
                elementToHide.style.display = 'none';
            }
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            try {
                await fetch(`/announcements/${announcementId}/dismiss`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                });
            } catch (e) {
                console.error('Gagal menutup pengumuman:', e);
            }
        };
    </script>

    @if(isset($activePopupAnnouncements) && $activePopupAnnouncements->isNotEmpty())
        <div id="announcement-popup-modal"
             class="fixed inset-0 z-50 flex items-start justify-center pt-5 sm:pt-7 px-4 pb-6 bg-slate-900/45 backdrop-blur-[1px] opacity-0 transition-opacity duration-300 ease-out"
             role="dialog"
             aria-modal="true"
             aria-labelledby="announcement-popup-title">
            <div id="announcement-popup-card"
                 class="relative w-full max-w-lg rounded-2xl bg-white shadow-2xl border border-slate-200/90 overflow-hidden max-h-[85vh] flex flex-col transform -translate-y-8 opacity-0 transition-all duration-300 ease-out">
                <div class="flex items-center justify-between px-5 pt-4 pb-2 shrink-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span id="announcement-popup-title"
                              class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-[#007c36]">
                            Pengumuman
                        </span>
                        @if($activePopupAnnouncements->count() > 1)
                            <span id="announcement-popup-counter" class="text-[11px] font-medium text-slate-400">
                                1 / {{ $activePopupAnnouncements->count() }}
                            </span>
                        @endif
                    </div>
                    <button type="button"
                            id="announcement-popup-close-x"
                            aria-label="Tutup pop-up pengumuman"
                            title="Tutup"
                            class="w-7 h-7 rounded-lg flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <div class="overflow-y-auto px-5 pb-4 space-y-3">
                    @foreach($activePopupAnnouncements as $idx => $popupAnn)
                        <div class="announcement-popup-slide {{ $idx === 0 ? '' : 'hidden' }}"
                             data-announcement-slide
                             data-announcement-id="{{ $popupAnn->id }}">
                            @if($popupAnn->target_scope === 'departments' && $popupAnn->departments->isNotEmpty())
                                <div class="mb-1.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-600">
                                        Departemen: {{ $popupAnn->departments->pluck('name')->implode(', ') }}
                                    </span>
                                </div>
                            @endif

                            <h3 class="text-base sm:text-lg font-bold text-slate-900 leading-snug">{{ $popupAnn->title }}</h3>

                            @if($popupAnn->content)
                                <div class="mt-1.5 text-sm text-slate-600 leading-relaxed whitespace-pre-line">{{ $popupAnn->content }}</div>
                            @endif

                            @if($popupAnn->attachment_path)
                                <div class="mt-3">
                                    @if($popupAnn->isImageAttachment())
                                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-2 flex justify-center">
                                            <a href="{{ route('announcements.attachment', $popupAnn->id) }}" target="_blank" class="block">
                                                <img src="{{ route('announcements.attachment', $popupAnn->id) }}"
                                                     alt="{{ $popupAnn->title }}"
                                                     class="max-h-72 w-auto rounded-lg object-contain">
                                            </a>
                                        </div>
                                    @else
                                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 flex items-center justify-between gap-3">
                                            <div class="flex items-center gap-3 min-w-0">
                                                <div class="w-9 h-9 rounded-lg bg-emerald-100 text-[#007c36] flex items-center justify-center shrink-0">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="text-xs font-semibold text-slate-800 truncate">{{ $popupAnn->attachment_name ?: 'Lampiran Pengumuman' }}</p>
                                                    <p class="text-[11px] text-slate-500">Klik untuk melihat atau mengunduh</p>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-1.5 shrink-0">
                                                <a href="{{ route('announcements.attachment', $popupAnn->id) }}" target="_blank"
                                                   class="px-2.5 py-1 rounded-lg text-xs font-semibold border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 transition">
                                                    Lihat
                                                </a>
                                                <a href="{{ route('announcements.attachment', ['announcement' => $popupAnn->id, 'download' => 1]) }}"
                                                   class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-[#007c36] text-white hover:bg-[#005f29] transition">
                                                    Unduh
                                                </a>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="px-5 py-3 bg-white border-t border-slate-100 flex items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-2">
                        @if($activePopupAnnouncements->count() > 1)
                            <button type="button" id="announcement-popup-prev"
                                    class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 transition disabled:opacity-40"
                                    disabled>
                                Sebelumnya
                            </button>
                            <button type="button" id="announcement-popup-next"
                                    class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 transition">
                                Berikutnya
                            </button>
                        @endif
                    </div>
                    <button type="button" id="announcement-popup-close-btn"
                            class="px-5 py-2 rounded-xl text-sm font-semibold bg-[#007c36] text-white hover:bg-[#005f29] shadow-xs transition">
                        Tutup
                    </button>
                </div>
            </div>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const modal = document.getElementById('announcement-popup-modal');
                const card = document.getElementById('announcement-popup-card');
                if (!modal || !card) {
                    return;
                }

                // Trigger smooth top slide-down entrance
                requestAnimationFrame(() => {
                    requestAnimationFrame(() => {
                        modal.classList.remove('opacity-0');
                        modal.classList.add('opacity-100');
                        card.classList.remove('-translate-y-8', 'opacity-0');
                        card.classList.add('translate-y-0', 'opacity-100');
                    });
                });

                const slides = Array.from(modal.querySelectorAll('[data-announcement-slide]'));
                let currentIndex = 0;

                const counter = document.getElementById('announcement-popup-counter');
                const prevBtn = document.getElementById('announcement-popup-prev');
                const nextBtn = document.getElementById('announcement-popup-next');
                const closeX = document.getElementById('announcement-popup-close-x');
                const closeBtn = document.getElementById('announcement-popup-close-btn');

                const updateSlideView = () => {
                    slides.forEach((slide, idx) => {
                        slide.classList.toggle('hidden', idx !== currentIndex);
                    });
                    if (counter) {
                        counter.textContent = `${currentIndex + 1} / ${slides.length}`;
                    }
                    if (prevBtn) {
                        prevBtn.disabled = currentIndex === 0;
                    }
                    if (nextBtn) {
                        nextBtn.disabled = currentIndex >= slides.length - 1;
                    }
                };

                const closeModalSmoothly = () => {
                    modal.classList.remove('opacity-100');
                    modal.classList.add('opacity-0');
                    card.classList.remove('translate-y-0', 'opacity-100');
                    card.classList.add('-translate-y-6', 'opacity-0');
                    setTimeout(() => {
                        modal.remove();
                    }, 240);
                };

                const dismissCurrentSlide = async () => {
                    const activeSlide = slides[currentIndex];
                    if (!activeSlide) {
                        closeModalSmoothly();
                        return;
                    }
                    const id = activeSlide.getAttribute('data-announcement-id');
                    await window.dismissSliAnnouncement(id, null);
                    slides.splice(currentIndex, 1);
                    activeSlide.remove();

                    if (slides.length === 0) {
                        closeModalSmoothly();
                        return;
                    }
                    if (currentIndex >= slides.length) {
                        currentIndex = slides.length - 1;
                    }
                    updateSlideView();
                };

                if (prevBtn) {
                    prevBtn.addEventListener('click', () => {
                        if (currentIndex > 0) {
                            currentIndex--;
                            updateSlideView();
                        }
                    });
                }
                if (nextBtn) {
                    nextBtn.addEventListener('click', () => {
                        if (currentIndex < slides.length - 1) {
                            currentIndex++;
                            updateSlideView();
                        }
                    });
                }
                if (closeX) {
                    closeX.addEventListener('click', dismissCurrentSlide);
                }
                if (closeBtn) {
                    closeBtn.addEventListener('click', dismissCurrentSlide);
                }
            });
        </script>
    @endif

    @stack('scripts')
</body>
</html>
