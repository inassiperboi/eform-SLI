@extends('layouts.app', ['breadcrumb' => 'Dashboard Utama'])

@section('content')
<div class="space-y-8">

    <!-- Welcome Banner with User Profile Summary -->
    <div class="bg-gradient-to-r from-[#02240f] via-[#007c36] to-[#084d26] rounded-2xl p-6 sm:p-8 text-white shadow-lg relative overflow-hidden">
        <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div class="space-y-2">
                <div class="flex items-center space-x-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-500/30 text-blue-200 border border-blue-400/30">
                        {{ auth()->user()->roles->first()?->name ?? 'Pegawai' }}
                    </span>
                    <span class="text-xs text-blue-200">&bull; {{ auth()->user()->division?->name ?? 'Kantor Pusat' }}</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-black tracking-tight">
                    Selamat Datang, {{ auth()->user()->name }}
                </h1>
                <p class="text-xs sm:text-sm text-slate-300 max-w-2xl leading-relaxed">
                    Sistem Manajemen Administrasi & Persetujuan Dokumen PT Sarana Logistik Indonesia.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('submissions.create') }}"
                   class="px-5 py-2.5 bg-blue-500 hover:bg-blue-600 text-white font-bold rounded-xl text-xs shadow-md transition flex items-center space-x-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span>Buat Pengajuan Baru</span>
                </a>
                @if(auth()->user()->isVerifier() && $pendingApprovalsCount > 0)
                <a href="{{ route('verifier.index') }}"
                   class="px-5 py-2.5 bg-amber-500 hover:bg-amber-600 text-slate-900 font-bold rounded-xl text-xs shadow-md transition flex items-center space-x-2 animate-bounce">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span>Verifikasi Menunggu ({{ $pendingApprovalsCount }})</span>
                </a>
                @endif
            </div>
        </div>

        <!-- Decorative blur element -->
        <div class="absolute -right-10 -bottom-10 w-72 h-72 bg-blue-400/10 rounded-full blur-3xl pointer-events-none"></div>
    </div>

    <!-- 1. EMPLOYEE STATS CARDS -->
    <div>
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-700">Ringkasan Dokumen Saya</h2>
            <a href="{{ route('submissions.index') }}" class="text-xs text-blue-600 hover:underline font-semibold">Lihat Semua Pengajuan &rarr;</a>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
            <!-- Total Pengajuan -->
            <a href="{{ route('submissions.index') }}" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs hover:border-[#007c36] hover:shadow-md transition">
                <div class="flex items-center justify-between text-slate-400 mb-3">
                    <span class="text-xs font-semibold text-slate-600">Total Pengajuan</span>
                    <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    </div>
                </div>
                <div class="text-2xl font-black text-slate-900">{{ $employeeStats['total_submissions'] }}</div>
                <div class="text-[11px] text-slate-500 mt-1">Diajukan ke sistem</div>
            </a>

            <!-- Total Draft -->
            <a href="{{ route('submissions.index', ['status' => 'draft']) }}" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs hover:border-[#007c36] hover:shadow-md transition">
                <div class="flex items-center justify-between text-slate-400 mb-3">
                    <span class="text-xs font-semibold text-slate-600">Draft Dokumen</span>
                    <div class="w-8 h-8 rounded-lg bg-[#f7f5ef] text-slate-600 flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                    </div>
                </div>
                <div class="text-2xl font-black text-slate-900">{{ $employeeStats['total_drafts'] }}</div>
                <div class="text-[11px] text-slate-500 mt-1">Dapat diedit & dihapus</div>
            </a>

            <!-- Menunggu Approval -->
            <a href="{{ route('submissions.index', ['status' => 'waiting']) }}" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs hover:border-amber-500 hover:shadow-md transition">
                <div class="flex items-center justify-between text-amber-500 mb-3">
                    <span class="text-xs font-semibold text-slate-600">Menunggu Approval</span>
                    <div class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                </div>
                <div class="text-2xl font-black text-amber-600">{{ $employeeStats['waiting_approval'] }}</div>
                <div class="text-[11px] text-slate-500 mt-1">Sedang dalam proses verifikasi</div>
            </a>

            <!-- Approved / Completed -->
            <a href="{{ route('submissions.index', ['status' => 'approved']) }}" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs hover:border-emerald-500 hover:shadow-md transition">
                <div class="flex items-center justify-between text-emerald-500 mb-3">
                    <span class="text-xs font-semibold text-slate-600">Disetujui Penuh</span>
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                </div>
                <div class="text-2xl font-black text-emerald-600">{{ $employeeStats['approved'] }}</div>
                <div class="text-[11px] text-emerald-700 mt-1">PDF Resmi Siap Diunduh</div>
            </a>

            <!-- Rejected -->
            <a href="{{ route('submissions.index', ['status' => 'rejected']) }}" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs hover:border-rose-500 hover:shadow-md transition">
                <div class="flex items-center justify-between text-rose-500 mb-3">
                    <span class="text-xs font-semibold text-slate-600">Ditolak</span>
                    <div class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                </div>
                <div class="text-2xl font-black text-rose-600">{{ $employeeStats['rejected'] }}</div>
                <div class="text-[11px] text-slate-500 mt-1">Terdapat alasan penolakan</div>
            </a>
        </div>
    </div>

    <!-- 1B. PERSONAL LEAVE & WORK CALENDAR SUMMARY -->
    @if(isset($leaveBreakdown))
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 flex-1 text-xs">
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                <span class="text-[10px] font-bold uppercase text-slate-400 block">Jatah Cuti ({{ $leaveBreakdown['year'] }})</span>
                <span class="text-lg font-black text-slate-900">{{ $leaveBreakdown['default_quota'] }} Hari</span>
            </div>
            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                <span class="text-[10px] font-bold uppercase text-emerald-700 block">Hari Libur yang Memotong Jatah Cuti</span>
                <span class="text-lg font-black text-emerald-800">{{ $leaveBreakdown['joint_leave_deduct'] }} Hari</span>
            </div>
            <div class="p-3 rounded-xl bg-[#007c36] text-white border border-emerald-800">
                <span class="text-[10px] font-bold uppercase text-emerald-100 block">Jatah Cuti Tersedia</span>
                <span class="text-lg font-black">{{ $leaveBreakdown['remaining'] }} Hari</span>
            </div>
            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200">
                <span class="text-[10px] font-bold uppercase text-amber-700 block">Cuti Pribadi yang Sudah Terpakai</span>
                <span class="text-lg font-black text-amber-700">{{ $leaveBreakdown['used'] }} Hari</span>
            </div>
        </div>
    </div>
    @endif

    <!-- 2. VERIFIER SECTION (If applicable) -->
    @if(auth()->user()->isVerifier() || auth()->user()->isAdmin())
    <div class="bg-gradient-to-r from-amber-50 to-orange-50 border border-amber-200 rounded-2xl p-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4">
            <div>
                <div class="flex items-center space-x-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500 animate-ping"></span>
                    <h2 class="text-sm font-bold uppercase tracking-wider text-amber-900">Tugas Verifikasi Anda (Verifier Dashboard)</h2>
                </div>
                <p class="text-xs text-amber-700 mt-0.5">Daftar dokumen yang sedang menunggu keputusan Anda sesuai alur approval berjenjang.</p>
            </div>
            <div class="flex items-center space-x-3 text-xs">
                <a href="{{ route('verifier.index') }}" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-lg shadow-xs">
                    Kelola Semua Antrean ({{ $pendingApprovalsCount }})
                </a>
                <a href="{{ route('verifier.history') }}" class="px-3 py-1.5 bg-white border border-amber-300 text-amber-900 hover:bg-amber-100 font-semibold rounded-lg">
                    Riwayat Keputusan Saya
                </a>
            </div>
        </div>

        @if($pendingApprovals->isEmpty())
            <div class="bg-white/80 rounded-xl p-6 text-center text-xs text-slate-500 border border-amber-100">
                <svg class="w-8 h-8 text-amber-400 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span>Saat ini tidak ada dokumen yang sedang menunggu verifikasi dari Anda. Seluruh antrean telah diproses.</span>
            </div>
        @else
            <div class="bg-white rounded-xl border border-amber-200 overflow-hidden shadow-xs">
                <table class="w-full text-left text-xs">
                    <thead class="bg-amber-100/60 text-amber-900 font-bold border-b border-amber-200">
                        <tr>
                            <th class="py-3 px-4">Nomor & Formulir</th>
                            <th class="py-3 px-4">Pengaju (NIP)</th>
                            <th class="py-3 px-4">Tahapan Approval</th>
                            <th class="py-3 px-4">Waktu Diterima</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-amber-100">
                        @foreach($pendingApprovals as $pa)
                        <tr class="hover:bg-amber-50/50 transition">
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900 font-mono">{{ $pa->submission->document_number }}</div>
                                <div class="text-[11px] text-slate-500">{{ $pa->submission->formType->name }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-800">{{ $pa->submission->submitter_name }}</div>
                                <div class="text-[10px] text-slate-500">{{ $pa->submission->submitter_division_name }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                    {{ $pa->step_name }} (Tahap {{ $pa->step_order }}/{{ $pa->submission->total_steps }})
                                </span>
                            </td>
                            <td class="py-3 px-4 text-slate-600 font-mono text-[11px]">
                                {{ $pa->received_at ? $pa->received_at->format('d/m/Y H:i') . ' WIB' : '-' }}
                            </td>
                            <td class="py-3 px-4 text-right">
                                <a href="{{ route('verifier.review', $pa->form_submission_id) }}"
                                   class="inline-flex items-center px-3 py-1 bg-[#007c36] hover:bg-[#00632b] text-white font-semibold rounded-lg shadow-xs">
                                    <span>Tinjau & Verifikasi</span>
                                    <svg class="w-3.5 h-3.5 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    @endif

    <!-- 3. AVAILABLE FORMS LAUNCHER -->
    <div>
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wider text-slate-700">Katalog Formulir Digital</h2>
                <p class="text-xs text-slate-500">Pilih jenis dokumen untuk mulai membuat pengajuan baru.</p>
            </div>
            <a href="{{ route('submissions.create') }}" class="text-xs text-blue-600 hover:underline font-semibold">Semua Formulir &rarr;</a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            @foreach($availableForms as $form)
            <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-xs hover:border-[#007c36] hover:shadow-md transition flex flex-col justify-between group">
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#f7f5ef] text-slate-700 border border-slate-200">
                            {{ $form->category }}
                        </span>
                        <span class="text-[10px] font-mono font-bold text-blue-600 bg-blue-50 px-2 py-0.5 rounded">
                            {{ $form->document_number_prefix }}
                        </span>
                    </div>

                    <h3 class="text-base font-bold text-slate-900 group-hover:text-[#007c36] transition">{{ $form->name }}</h3>
                    <p class="text-xs text-slate-500 mt-2 line-clamp-2 leading-relaxed">
                        {{ $form->description ?: 'Formulir administrasi resmi PT Sarana Logistik Indonesia.' }}
                    </p>
                </div>

                <div class="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between">
                    <span class="text-[11px] text-slate-400">{{ $form->fields_count }} input field</span>
                    <a href="{{ route('forms.apply', $form->id) }}"
                       class="inline-flex items-center px-3 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-semibold rounded-xl shadow-xs transition">
                        <span>Isi Formulir</span>
                        <svg class="w-3.5 h-3.5 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                    </a>
                </div>
            </div>
            @endforeach
        </div>
    </div>

    <!-- 4. RECENT SUBMISSIONS & RECENT NOTIFICATIONS -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
        <!-- Recent Submissions Table (col-span-8) -->
        <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs">
            <div class="flex items-center justify-between mb-5">
                <div>
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-800">Pengajuan Terakhir Saya</h3>
                    <p class="text-xs text-slate-500">Status terkini dokumen yang telah Anda ajukan.</p>
                </div>
                <a href="{{ route('submissions.index') }}" class="text-xs text-blue-600 hover:underline font-semibold">Lihat Semua</a>
            </div>

            @if($recentSubmissions->isEmpty())
                <div class="p-8 text-center text-xs text-slate-400">
                    <svg class="w-10 h-10 text-slate-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    <span>Belum ada dokumen yang diajukan. Klik "Buat Pengajuan Baru" untuk memulai.</span>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                            <tr>
                                <th class="py-3 px-3">No. Dokumen / Judul</th>
                                <th class="py-3 px-3">Formulir</th>
                                <th class="py-3 px-3">Tanggal (WIB)</th>
                                <th class="py-3 px-3">Status Dokumen</th>
                                <th class="py-3 px-3 text-right">Detail</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($recentSubmissions as $sub)
                            <tr class="hover:bg-slate-50 transition">
                                <td class="py-3 px-3">
                                    <div class="font-bold text-slate-900 font-mono">{{ $sub->document_number ?? 'DRAFT' }}</div>
                                    <div class="text-[11px] text-slate-500 truncate max-w-xs">{{ $sub->title }}</div>
                                </td>
                                <td class="py-3 px-3 text-slate-700">
                                    {{ $sub->formType->name }}
                                </td>
                                <td class="py-3 px-3 text-slate-600 font-mono text-[11px]">
                                    {{ $sub->submitted_at ? $sub->submitted_at->format('d/m/Y H:i') : ($sub->created_at->format('d/m/Y H:i') . ' (Draft)') }}
                                </td>
                                <td class="py-3 px-3">
                                    @php
                                        $badgeClass = match($sub->status) {
                                            'completed', 'approved' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                            'waiting_approval', 'submitted' => 'bg-amber-100 text-amber-800 border-amber-200',
                                            'in_review' => 'bg-blue-100 text-blue-800 border-blue-200',
                                            'rejected' => 'bg-rose-100 text-rose-800 border-rose-200',
                                            'draft' => 'bg-[#f7f5ef] text-slate-700 border-slate-200',
                                            'void' => 'bg-zinc-200 text-zinc-700 border-zinc-300',
                                            default => 'bg-[#f7f5ef] text-slate-700'
                                        };
                                        $statusLabel = match($sub->status) {
                                            'completed', 'approved' => 'Approved / Selesai',
                                            'waiting_approval', 'submitted' => 'Menunggu Approval',
                                            'in_review' => 'Sedang Diverifikasi',
                                            'rejected' => 'Ditolak',
                                            'draft' => 'Draft',
                                            'void' => 'Dibatalkan (Void)',
                                            default => ucfirst($sub->status)
                                        };
                                    @endphp
                                    <span class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $badgeClass }}">
                                        {{ $statusLabel }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-right">
                                    <a href="{{ route('submissions.show', $sub->id) }}" class="text-blue-600 hover:text-blue-800 font-bold">
                                        Buka &rarr;
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <!-- Recent Notifications (col-span-4) -->
        <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-6 shadow-xs flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-800">Notifikasi Terbaru</h3>
                    <a href="{{ route('notifications.index') }}" class="text-xs text-blue-600 hover:underline font-semibold">Semua</a>
                </div>

                @if($recentNotifications->isEmpty())
                    <div class="p-6 text-center text-xs text-slate-400">
                        <svg class="w-8 h-8 text-slate-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
                        <span>Belum ada notifikasi baru.</span>
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach($recentNotifications as $notif)
                        <div class="p-3 rounded-xl border border-slate-100 hover:bg-slate-50 transition text-xs {{ $notif->is_read ? 'opacity-70' : 'bg-blue-50/40 border-blue-100 font-medium' }}">
                            <div class="flex items-center justify-between text-[10px] text-slate-400 mb-1">
                                <span class="font-bold text-[#007c36]">{{ $notif->title }}</span>
                                <span class="font-mono">{{ $notif->created_at->diffForHumans() }}</span>
                            </div>
                            <p class="text-slate-600 line-clamp-2 text-[11px]">{{ $notif->message }}</p>
                            @if($notif->action_url)
                            <div class="mt-2 text-right">
                                <form action="{{ route('notifications.read', $notif->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="text-[10px] text-blue-600 font-bold hover:underline">Lihat Dokumen &rarr;</button>
                                </form>
                            </div>
                            @endif
                        </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="mt-4 pt-3 border-t border-slate-100 text-center">
                <a href="{{ route('notifications.index') }}" class="text-xs text-blue-600 font-bold hover:underline">
                    Buka Pusat Notifikasi Lengkap
                </a>
            </div>
        </div>
    </div>

    <!-- 5. ADMINISTRATOR STATS & MONITORING (If Admin) -->
    @if(auth()->user()->isAdmin())
    <div class="mt-8 pt-8 border-t border-slate-200 space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800 border border-purple-200">
                    Administrator Overview
                </span>
                <h2 class="text-lg font-bold text-slate-900 mt-1">Statistik Master Data & Monitoring Perusahaan</h2>
            </div>
            <div class="flex items-center space-x-2">
                <a href="{{ route('admin.monitoring.submissions') }}" class="px-3 py-1.5 bg-[#007c36] text-white rounded-lg text-xs font-semibold hover:bg-[#00632b]">
                    Monitoring Seluruh Dokumen
                </a>
                <a href="{{ route('admin.audit.index') }}" class="px-3 py-1.5 bg-slate-200 text-slate-700 rounded-lg text-xs font-semibold hover:bg-slate-300">
                    Audit Trail Lengkap
                </a>
            </div>
        </div>

        <!-- Master Count Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Pegawai Aktif</div>
                <div class="text-2xl font-black text-slate-900 mt-1">{{ $adminStats['total_users'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 mt-1">Terdaftar dalam sistem</div>
            </div>
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Divisi Organisasi</div>
                <div class="text-2xl font-black text-slate-900 mt-1">{{ $adminStats['total_divisions'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 mt-1">{{ $adminStats['total_departments'] ?? 0 }} Departemen</div>
            </div>
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Tingkat Jabatan</div>
                <div class="text-2xl font-black text-slate-900 mt-1">{{ $adminStats['total_positions'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 mt-1">Level 1 s/d Level 7</div>
            </div>
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Jenis Formulir</div>
                <div class="text-2xl font-black text-slate-900 mt-1">{{ $adminStats['total_form_types'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 mt-1">Dikelola dinamis</div>
            </div>
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Total Pengajuan SLI</div>
                <div class="text-2xl font-black text-purple-700 mt-1">{{ $adminStats['total_all_submissions'] ?? 0 }}</div>
                <div class="text-[10px] text-purple-600 mt-1">{{ $adminStats['total_waiting'] ?? 0 }} menunggu approval</div>
            </div>
        </div>

        <!-- Recent Audit Trail in Dashboard -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Log Aktivitas & Audit Trail Terkini</h3>
                <a href="{{ route('admin.audit.index') }}" class="text-xs text-blue-600 hover:underline font-semibold">Buka Audit Trail Lengkap &rarr;</a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="py-2 px-3">Waktu (WIB)</th>
                            <th class="py-2 px-3">Pegawai / User</th>
                            <th class="py-2 px-3">Aktivitas</th>
                            <th class="py-2 px-3">No. Dokumen</th>
                            <th class="py-2 px-3">Keterangan</th>
                            <th class="py-2 px-3">IP Address</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($recentAuditLogs as $al)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="py-2.5 px-3 font-mono text-[11px] text-slate-500">
                                {{ $al->created_at->format('d/m/Y H:i:s') }}
                            </td>
                            <td class="py-2.5 px-3 font-semibold text-slate-900">
                                {{ $al->user_name }} <span class="text-[10px] text-slate-400">({{ $al->user_nip }})</span>
                            </td>
                            <td class="py-2.5 px-3">
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-[#f7f5ef] text-slate-700">
                                    {{ $al->action }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3 font-mono text-[11px] font-bold text-blue-700">
                                {{ $al->document_number ?: '-' }}
                            </td>
                            <td class="py-2.5 px-3 text-slate-600 truncate max-w-sm">
                                {{ $al->notes ?: '-' }}
                            </td>
                            <td class="py-2.5 px-3 font-mono text-[11px] text-slate-400">
                                {{ $al->ip_address }}
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

</div>
@endsection
