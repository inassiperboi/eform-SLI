@extends('layouts.app', ['breadcrumb' => 'Manajemen Cuti Tahunan'])

@section('content')
<script>
function annualLeaveManager() {
    return {
        selectedUserIds: [],
        showGlobalModal: false,
        showSelectedModal: false,
        globalActionType: 'add',
        globalDays: 1,
        selectedActionType: 'add',
        selectedDays: 1,
        targetScope: 'all',
        deductQuota: true,
        activeUserName: null,
        activeUserQuota: 12,
        activeUserRemaining: 12,

        allPageUserIds: @json($employees->pluck('id')),

        get isAllSelected() {
            if (!this.allPageUserIds || this.allPageUserIds.length === 0) return false;
            return this.allPageUserIds.every(id => this.selectedUserIds.includes(Number(id)));
        },

        toggleSelectAll(e) {
            if (e.target.checked) {
                this.allPageUserIds.forEach(id => {
                    const num = Number(id);
                    if (!this.selectedUserIds.includes(num)) {
                        this.selectedUserIds.push(num);
                    }
                });
            } else {
                const idsToExclude = this.allPageUserIds.map(Number);
                this.selectedUserIds = this.selectedUserIds.filter(id => !idsToExclude.includes(id));
            }
        },

        toggleUser(id) {
            const numId = Number(id);
            const idx = this.selectedUserIds.indexOf(numId);
            if (idx > -1) {
                this.selectedUserIds.splice(idx, 1);
            } else {
                this.selectedUserIds.push(numId);
            }
            this.activeUserName = null;
        },

        deselectAll() {
            this.selectedUserIds = [];
            this.activeUserName = null;
        },

        openGlobalModal() {
            this.globalActionType = 'add';
            this.globalDays = 1;
            this.showGlobalModal = true;
        },

        openSelectedModal(action = 'add') {
            if (this.selectedUserIds.length === 0) {
                alert('Pilih minimal satu pegawai melalui kotak centang (checkbox).');
                return;
            }
            this.activeUserName = null;
            this.selectedActionType = action;
            this.selectedDays = 1;
            this.showSelectedModal = true;
        },

        openSingleUserModal(id, name, quota, balance) {
            this.selectedUserIds = [Number(id)];
            this.activeUserName = name;
            this.activeUserQuota = quota;
            this.activeUserRemaining = balance;
            this.selectedActionType = 'add';
            this.selectedDays = 1;
            this.showSelectedModal = true;
        }
    };
}
window.annualLeaveManager = annualLeaveManager;
document.addEventListener('alpine:init', function() {
    if (window.Alpine) {
        window.Alpine.data('annualLeaveManager', annualLeaveManager);
    }
});
</script>

<div class="space-y-6" x-data="annualLeaveManager()">

    <!-- Header & Year Selector -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-emerald-100 text-emerald-800">
                    Kebijakan Human Capital
                </span>
                <span class="text-xs text-slate-400">Jatah & Saldo Cuti Tahunan Pegawai</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Manajemen Cuti Tahunan Pegawai</h1>
            <p class="text-xs text-slate-500 mt-1">
                Jatah cuti standar <strong>12 hari/tahun</strong>. Admin IT, BOD, dan HR dapat menyesuaikan kuota secara global, individual, maupun massal untuk hari libur perusahaan (seperti libur Idulfitri).
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Year Selector Form -->
            <form method="GET" action="{{ route('admin.annual-leaves.index') }}" class="flex items-center space-x-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label for="year" class="text-xs font-bold text-slate-700">Tahun:</label>
                <select name="year" id="year" onchange="this.form.submit()" 
                        class="px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-800 shadow-xs focus:ring-2 focus:ring-[#007c36]">
                    @foreach(range(date('Y') - 2, date('Y') + 2) as $y)
                        <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>Tahun {{ $y }}</option>
                    @endforeach
                </select>
            </form>

            <!-- Open Work Calendar Dashboard -->
            <a href="{{ route('admin.work-calendar.index', ['year' => $year]) }}"
               class="px-4 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-300 font-bold rounded-xl text-xs shadow-xs transition flex items-center space-x-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                <span>Atur Kalender Kerja</span>
            </a>

            <!-- Export CSV -->
            <a href="{{ route('admin.annual-leaves.export', ['year' => $year]) }}"
               class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-xl text-xs shadow-xs transition flex items-center space-x-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                <span>Export CSV</span>
            </a>

            <!-- Global Adjustment Trigger Button -->
            <button type="button" @click="openGlobalModal()"
                    class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition flex items-center space-x-1.5 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"></path></svg>
                <span>Penyesuaian Global</span>
            </button>
        </div>
    </div>

    <!-- Calendar Policy Summary Banner -->
    @if(isset($calendarSummary))
    <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-3 text-xs">
        <div class="flex flex-wrap items-center gap-3">
            <span class="px-2.5 py-1 rounded-lg bg-slate-100 font-bold text-slate-800">
                Default {{ $year }}: {{ $calendarSummary['default_quota'] }} Hari
            </span>
            <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold">
                Cuti Bersama (Memotong): -{{ $calendarSummary['joint_leave_deduct_days'] }} Hari
            </span>
            <span class="px-2.5 py-1 rounded-lg bg-blue-50 text-blue-800 border border-blue-200 font-bold">
                Cuti Bersama (Tdk Memotong): {{ $calendarSummary['joint_leave_no_deduct_days'] }} Hari
            </span>
            <span class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-800 border border-rose-200 font-bold">
                Libur Perusahaan: {{ $calendarSummary['company_holiday_days'] }} Hari
            </span>
            <span class="px-2.5 py-1 rounded-lg bg-[#007c36] text-white font-black">
                Sisa Jatah Dasar: {{ $calendarSummary['policy_remaining_quota'] }} Hari
            </span>
        </div>
        <a href="{{ route('admin.work-calendar.index', ['year' => $year]) }}" class="text-xs font-bold text-[#007c36] hover:underline whitespace-nowrap">
            Kelola Kalender & Aktivasi Bulan &rarr;
        </a>
    </div>
    @endif

    <!-- Navigation Tabs -->
    <div class="border-b border-slate-200">
        <nav class="flex space-x-4" aria-label="Tabs">
            <a href="{{ route('admin.annual-leaves.index', ['year' => $year, 'tab' => 'employees']) }}"
               class="py-3 px-4 border-b-2 font-bold text-xs flex items-center space-x-2 transition {{ $tab === 'employees' ? 'border-[#007c36] text-[#007c36]' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                <span>Daftar Pegawai & Penyesuaian</span>
                <span class="ml-1 px-2 py-0.5 text-[10px] rounded-full {{ $tab === 'employees' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                    {{ $employees->total() }}
                </span>
            </a>

            <a href="{{ route('admin.annual-leaves.index', ['year' => $year, 'tab' => 'mass_holiday']) }}"
               class="py-3 px-4 border-b-2 font-bold text-xs flex items-center space-x-2 transition {{ $tab === 'mass_holiday' ? 'border-[#007c36] text-[#007c36]' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                <span>Pengurangan Massal Libur Perusahaan</span>
                <span class="px-1.5 py-0.5 text-[9px] rounded bg-amber-100 text-amber-800 font-extrabold uppercase">Cuti Bersama / Idulfitri</span>
            </a>

            <a href="{{ route('admin.work-calendar.index', ['year' => $year]) }}"
               class="py-3 px-4 border-b-2 font-bold text-xs flex items-center space-x-2 transition border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                <span>Kalender Kerja & Cuti Bersama</span>
            </a>

            <a href="{{ route('admin.annual-leaves.index', ['year' => $year, 'tab' => 'history']) }}"
               class="py-3 px-4 border-b-2 font-bold text-xs flex items-center space-x-2 transition {{ $tab === 'history' ? 'border-[#007c36] text-[#007c36]' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span>Riwayat & Transparansi Perubahan</span>
                <span class="ml-1 px-2 py-0.5 text-[10px] rounded-full {{ $tab === 'history' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                    {{ $histories->total() }}
                </span>
            </a>
        </nav>
    </div>

    <!-- TAB 1: DAFTAR PEGAWAI & PENYESUAIAN -->
    @if($tab === 'employees')
    <div class="space-y-4">
        <!-- Filter Card -->
        <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs">
            <form method="GET" action="{{ route('admin.annual-leaves.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 text-xs">
                <input type="hidden" name="tab" value="employees">
                <input type="hidden" name="year" value="{{ $year }}">

                <div class="sm:col-span-4">
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" 
                           placeholder="Cari nama pegawai atau NIP..." 
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div class="sm:col-span-3">
                    <select name="division_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="">-- Semua Divisi --</option>
                        @foreach($divisions as $div)
                            <option value="{{ $div->id }}" {{ ($filters['division_id'] ?? '') == $div->id ? 'selected' : '' }}>{{ $div->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-3">
                    <select name="department_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="">-- Semua Departemen --</option>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->id }}" {{ ($filters['department_id'] ?? '') == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2 flex items-center space-x-2">
                    <button type="submit" class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-xl transition cursor-pointer">
                        Filter
                    </button>
                    @if(!empty($filters['search']) || !empty($filters['division_id']) || !empty($filters['department_id']))
                        <a href="{{ route('admin.annual-leaves.index', ['year' => $year, 'tab' => 'employees']) }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 font-semibold rounded-xl">
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <!-- Floating / Sticky Selection Bar for Bulk Actions -->
        <div x-show="selectedUserIds.length > 0" x-cloak
             style="background: linear-gradient(135deg, #022c15 0%, #064e3b 100%) !important; color: #ffffff !important;"
             class="p-4 rounded-2xl shadow-lg flex flex-col sm:flex-row items-center justify-between gap-3 border border-emerald-900">
            <div class="flex items-center space-x-3 text-xs">
                <span class="w-7 h-7 rounded-full bg-emerald-500 text-white font-black flex items-center justify-center text-xs" x-text="selectedUserIds.length"></span>
                <span style="color: #ffffff !important; font-weight: 700;">Pegawai terpilih untuk penyesuaian khusus (Metode B: Individual/Terpilih)</span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="openSelectedModal('add')"
                        class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl text-xs transition flex items-center space-x-1 shadow-xs cursor-pointer">
                    <span>+ Tambah Cuti</span>
                </button>
                <button type="button" @click="openSelectedModal('deduct')"
                        class="px-3 py-1.5 bg-rose-600 hover:bg-rose-500 text-white font-bold rounded-xl text-xs transition flex items-center space-x-1 shadow-xs cursor-pointer">
                    <span>- Kurang Cuti</span>
                </button>
                <button type="button" @click="openSelectedModal('set')"
                        class="px-3 py-1.5 bg-blue-600 hover:bg-blue-500 text-white font-bold rounded-xl text-xs transition flex items-center space-x-1 shadow-xs cursor-pointer">
                    <span>= Tetapkan Kuota</span>
                </button>
                <button type="button" @click="deselectAll()"
                        class="px-2.5 py-1.5 bg-emerald-950 hover:bg-black text-emerald-200 rounded-xl text-xs transition border border-emerald-800 cursor-pointer">
                    Batal Pilih
                </button>
            </div>
        </div>

        <!-- Employee Leave Table -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px]">
                            <th class="p-3 w-10 text-center">
                                <input type="checkbox" @change="toggleSelectAll($event)" :checked="isAllSelected"
                                       class="rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                            </th>
                            <th class="p-3">Nama Pegawai & NIP</th>
                            <th class="p-3">Divisi & Departemen</th>
                            <th class="p-3">Jabatan</th>
                            <th class="p-3 text-center">Jatah Kuota {{ $year }}</th>
                            <th class="p-3 text-center">Terpakai</th>
                            <th class="p-3 text-center">Sisa Saldo</th>
                            <th class="p-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse($employees as $emp)
                            @php
                                $leaveRecord = $emp->annualLeaves->first();
                                $isCustomized = $leaveRecord && ($leaveRecord->quota !== 12 || $leaveRecord->adjustment_days !== 0);
                            @endphp
                            <tr class="hover:bg-slate-50/60 transition" :class="selectedUserIds.includes({{ $emp->id }}) ? 'bg-emerald-50/50' : ''">
                                <td class="p-3 text-center">
                                    <input type="checkbox" value="{{ $emp->id }}" 
                                           :checked="selectedUserIds.includes({{ $emp->id }})"
                                           @change="toggleUser({{ $emp->id }})"
                                           class="rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                                </td>
                                <td class="p-3">
                                    <div class="flex items-center space-x-2.5">
                                        <div class="w-8 h-8 rounded-full bg-[#007c36]/10 text-[#007c36] font-bold flex items-center justify-center text-xs flex-shrink-0">
                                            {{ strtoupper(substr($emp->name, 0, 1)) }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-slate-900">{{ $emp->name }}</div>
                                            <div class="text-[11px] text-slate-400">NIP / ID: {{ $emp->employee_id ?: '-' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-3">
                                    <div class="font-medium text-slate-800">{{ $emp->division?->name ?: '-' }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $emp->department?->name ?: '-' }}</div>
                                </td>
                                <td class="p-3 font-medium text-slate-700">
                                    {{ $emp->position?->name ?: '-' }}
                                </td>
                                <td class="p-3 text-center">
                                    <div class="inline-flex items-center space-x-1">
                                        <span class="font-black text-slate-900 text-sm">{{ $emp->annual_quota }}</span>
                                        <span class="text-[10px] text-slate-400">Hari</span>
                                    </div>
                                    @if(($emp->annual_breakdown['joint_leave_deduct'] ?? 0) > 0)
                                        <div class="text-[9px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.2 rounded border border-emerald-200/60 mt-0.5">
                                            {{ $emp->annual_breakdown['default_quota'] }} - {{ $emp->annual_breakdown['joint_leave_deduct'] }} Cuti Bersama
                                        </div>
                                    @endif
                                    @if($isCustomized)
                                        <div class="text-[9px] font-bold text-amber-700 bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200/60 mt-0.5" title="{{ $leaveRecord->notes }}">
                                            Disesuaikan ({{ $leaveRecord->adjustment_days > 0 ? '+' : '' }}{{ $leaveRecord->adjustment_days }})
                                        </div>
                                    @endif
                                </td>
                                <td class="p-3 text-center">
                                    <span class="font-bold text-amber-600">{{ $emp->annual_used }}</span>
                                    <span class="text-[10px] text-slate-400">Hari</span>
                                </td>
                                <td class="p-3 text-center">
                                    <span class="px-2.5 py-1 rounded-full font-black text-xs {{ $emp->annual_remaining > 0 ? 'bg-emerald-100 text-emerald-800' : ($emp->annual_remaining == 0 ? 'bg-slate-100 text-slate-600' : 'bg-rose-100 text-rose-800') }}">
                                        {{ $emp->annual_remaining }} Hari
                                    </span>
                                </td>
                                <td class="p-3 text-right">
                                    <button type="button" 
                                            @click="openSingleUserModal({{ $emp->id }}, @js($emp->name), {{ (int)$emp->annual_quota }}, {{ (int)$emp->annual_remaining }})"
                                            class="px-2.5 py-1.5 bg-slate-100 hover:bg-[#007c36] hover:text-white text-slate-700 font-semibold rounded-lg text-xs transition cursor-pointer">
                                        Sesuaikan
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="p-8 text-center text-slate-400">
                                    Tidak ada data pegawai yang sesuai dengan filter pencarian.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($employees->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $employees->links() }}
                </div>
            @endif
        </div>
    </div>
    @endif

    <!-- TAB 2: PENGURANGAN MASSAL LIBUR PERUSAHAAN (IDULFITRI / CUTI BERSAMA) -->
    @if($tab === 'mass_holiday')
    <div class="max-w-4xl mx-auto space-y-6">
        <div style="background: linear-gradient(135deg, #022c15 0%, #064e3b 50%, #0f3d2e 100%) !important; color: #ffffff !important;" class="rounded-2xl p-6 shadow-lg border border-emerald-900 relative overflow-hidden">
            <div class="relative z-10">
                <span style="background-color: rgba(16, 185, 129, 0.25) !important; color: #6ee7b7 !important; border: 1px solid rgba(110, 231, 183, 0.5) !important;" class="px-2.5 py-1 rounded text-[10px] font-extrabold uppercase tracking-wider inline-block">
                    Antisipasi Hari Libur Perusahaan / Cuti Bersama
                </span>
                <h2 style="color: #ffffff !important;" class="text-xl font-black mt-2">
                    Pengurangan Cuti Tahunan Massal
                </h2>
                <p style="color: #e2e8f0 !important;" class="text-xs mt-1.5 max-w-2xl leading-relaxed font-medium">
                    Fitur ini memfasilitasi penetapan kebijakan libur bersama perusahaan (misalnya libur Idulfitri). HR/BOD dapat membebankan jumlah hari libur tersebut langsung ke jatah cuti tahunan pegawai secara otomatis, atau menetapkan opsi fleksibel apakah libur bersama tersebut memotong cuti atau tidak.
                </p>
            </div>
        </div>

        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs">
            <form method="POST" action="{{ route('admin.annual-leaves.mass-holiday') }}" 
                  onsubmit="return confirm('KONFIRMASI PENGURANGAN MASSAL:\n\nApakah Anda yakin ingin menerapkan kebijakan pengurangan cuti massal untuk Tahun {{ $year }}?\nPerubahan ini akan langsung memperbarui saldo cuti pegawai sesuai target yang ditentukan.');">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">

                <div class="space-y-5">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                            Tahun Berlaku Kebijakan *
                        </label>
                        <input type="text" value="Tahun {{ $year }}" readonly
                               class="w-full px-3.5 py-2.5 bg-slate-100 border border-slate-300 rounded-xl text-xs font-bold text-slate-700">
                    </div>

                    <div>
                        <label for="holiday_name" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                            Nama Libur Bersama / Kebijakan Perusahaan *
                        </label>
                        <input type="text" name="holiday_name" id="holiday_name" required
                               placeholder="Contoh: Libur Cuti Bersama Hari Raya Idulfitri 1447 H"
                               class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold focus:bg-white focus:ring-2 focus:ring-[#007c36]">
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="mass_days" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                                Jumlah Hari Libur (Hari) *
                            </label>
                            <input type="number" name="days" id="mass_days" required min="1" max="30" value="5"
                                   class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold focus:bg-white focus:ring-2 focus:ring-[#007c36]">
                            <p class="text-[11px] text-slate-400 mt-1">Jumlah hari yang akan dibebankan ke cuti pegawai.</p>
                        </div>

                        <div>
                            <label for="target_scope" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                                Target Sasaran Pegawai *
                            </label>
                            <select name="target_scope" id="target_scope" x-model="targetScope" required
                                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold focus:bg-white focus:ring-2 focus:ring-[#007c36]">
                                <option value="all">Seluruh Pegawai Aktif (Global)</option>
                                <option value="division">Berdasarkan Divisi Tertentu</option>
                                <option value="selected">Pilih Pegawai Tertentu Saja</option>
                            </select>
                        </div>
                    </div>

                    <!-- Division Dropdown (when targetScope == 'division') -->
                    <div x-show="targetScope === 'division'" x-cloak class="p-4 bg-slate-50 rounded-xl border border-slate-200">
                        <label for="division_id" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                            Pilih Divisi Sasaran *
                        </label>
                        <select name="division_id" id="division_id"
                                class="w-full px-3.5 py-2 bg-white border border-slate-300 rounded-xl text-xs font-semibold">
                            <option value="">-- Pilih Divisi --</option>
                            @foreach($divisions as $div)
                                <option value="{{ $div->id }}">{{ $div->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Selected Users Selection (when targetScope == 'selected') -->
                    <div x-show="targetScope === 'selected'" x-cloak class="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                            Pilih Pegawai Sasaran Libur *
                        </label>
                        <div class="max-h-48 overflow-y-auto space-y-1 p-2 bg-white border border-slate-200 rounded-xl">
                            @foreach(\App\Models\User::where('is_active', true)->orderBy('name')->get() as $u)
                                <label class="flex items-center space-x-2 text-xs p-1 hover:bg-slate-50 rounded cursor-pointer">
                                    <input type="checkbox" name="selected_user_ids[]" value="{{ $u->id }}"
                                           class="rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                                    <span class="font-medium text-slate-800">{{ $u->name }}</span>
                                    <span class="text-[10px] text-slate-400">({{ $u->division?->name ?: '-' }})</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <!-- Fleksibilitas: Potong Cuti atau Tidak -->
                    <div class="p-4 bg-amber-50/70 border border-amber-200 rounded-xl space-y-2">
                        <div class="text-xs font-bold text-amber-900">Fleksibilitas Kebijakan Pengurangan:</div>
                        <label class="flex items-start space-x-3 cursor-pointer">
                            <input type="checkbox" name="deduct_quota" value="1" checked x-model="deductQuota"
                                   class="mt-0.5 rounded border-amber-400 text-[#007c36] focus:ring-[#007c36]">
                            <div>
                                <div class="text-xs font-bold text-slate-900">Potong jatah cuti tahunan pegawai</div>
                                <div class="text-[11px] text-slate-600">
                                    Jika dicentang, saldo cuti tahunan pegawai terkait akan langsung dikurangi sebesar hari libur. Jika tidak dicentang, libur ini dicatat sebagai kebijakan libur resmi tanpa mengurangi jatah tahunan pegawai.
                                </div>
                            </div>
                        </label>
                    </div>

                    <!-- Saldo Negatif Checkbox -->
                    <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl space-y-2" x-show="deductQuota">
                        <label class="flex items-start space-x-3 cursor-pointer">
                            <input type="checkbox" name="allow_negative" value="1"
                                   class="mt-0.5 rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                            <div>
                                <div class="text-xs font-bold text-slate-900">Izinkan Saldo Cuti Menjadi Negatif (Kebijakan Khusus / Utang Cuti)</div>
                                <div class="text-[11px] text-slate-500">
                                    Secara default, sistem akan menolak pengurangan jika terdapat pegawai yang saldo cutinya tidak mencukupi (menjadi negatif). Centang kotak ini jika manajemen menyetujui saldo cuti pegawai menjadi negatif (minus).
                                </div>
                            </div>
                        </label>
                    </div>

                    <div>
                        <label for="notes" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                            Keterangan / Alasan Perubahan *
                        </label>
                        <textarea name="notes" id="notes" rows="2" required
                                  placeholder="Contoh: Berdasarkan Surat Edaran Direksi No. 012/SE-BOD/SLI/2027 terkait Libur Idulfitri."
                                  class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold focus:bg-white focus:ring-2 focus:ring-[#007c36]"></textarea>
                    </div>

                    <div class="pt-2 flex justify-end">
                        <button type="submit"
                                class="px-6 py-3 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center space-x-2 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            <span>Terapkan Pengurangan Cuti Massal</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    @endif

    <!-- TAB 3: RIWAYAT & TRANSPARANSI PERUBAHAN CUTI -->
    @if($tab === 'history')
    <div class="space-y-4">
        <!-- Filter Card -->
        <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs">
            <form method="GET" action="{{ route('admin.annual-leaves.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 text-xs">
                <input type="hidden" name="tab" value="history">

                <div class="sm:col-span-3">
                    <select name="year" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="">-- Semua Tahun --</option>
                        @foreach(range(date('Y') - 2, date('Y') + 2) as $hy)
                            <option value="{{ $hy }}" {{ ($filters['year'] ?? '') == $hy ? 'selected' : '' }}>Tahun {{ $hy }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-3">
                    <select name="action_type" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="">-- Semua Jenis Perubahan --</option>
                        @foreach($actionTypes as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}" {{ ($filters['action_type'] ?? '') == $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-4">
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" 
                           placeholder="Cari alasan, nama pegawai, atau admin..." 
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div class="sm:col-span-2 flex items-center space-x-2">
                    <button type="submit" class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-xl transition cursor-pointer">
                        Filter
                    </button>
                    @if(!empty($filters['search']) || !empty($filters['action_type']))
                        <a href="{{ route('admin.work-calendar.index', ['year' => $year]) }}"
               class="py-3 px-4 border-b-2 font-bold text-xs flex items-center space-x-2 transition border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                <span>Kalender Kerja & Cuti Bersama</span>
            </a>

            <a href="{{ route('admin.annual-leaves.index', ['year' => $year, 'tab' => 'history']) }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 font-semibold rounded-xl">
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <!-- History Table -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px]">
                            <th class="p-3">Waktu Perubahan (WIB)</th>
                            <th class="p-3">Pegawai Terkait</th>
                            <th class="p-3">Jenis Perubahan</th>
                            <th class="p-3 text-center">Jumlah Hari</th>
                            <th class="p-3 text-center">Saldo (Sebelum → Sesudah)</th>
                            <th class="p-3 text-center">Kuota (Sebelum → Sesudah)</th>
                            <th class="p-3">Keterangan / Alasan</th>
                            <th class="p-3">Disesuaikan Oleh</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse($histories as $h)
                            @php
                                $badgeClass = match($h->action_type) {
                                    'add' => 'bg-emerald-100 text-emerald-800',
                                    'deduct' => 'bg-rose-100 text-rose-800',
                                    'mass_holiday' => 'bg-indigo-100 text-indigo-800',
                                    'set' => 'bg-blue-100 text-blue-800',
                                    'reset' => 'bg-amber-100 text-amber-800',
                                    default => 'bg-slate-100 text-slate-700'
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/60 transition">
                                <td class="p-3 whitespace-nowrap text-slate-500 font-mono text-[11px]">
                                    {{ $h->created_at ? $h->created_at->format('d/m/Y H:i') : '-' }} WIB
                                </td>
                                <td class="p-3">
                                    <div class="font-bold text-slate-900">{{ $h->user?->name ?: '-' }}</div>
                                    <div class="text-[10px] text-slate-400">NIP / ID: {{ $h->user?->employee_id ?: '-' }}</div>
                                </td>
                                <td class="p-3">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $badgeClass }}">
                                        {{ $h->getActionLabel() }}
                                    </span>
                                    <div class="text-[10px] text-slate-400 capitalize mt-0.5">Scope: {{ $h->scope }}</div>
                                </td>
                                <td class="p-3 text-center">
                                    @if($h->action_type === 'add')
                                        <span class="font-black text-emerald-700">+{{ $h->days }} Hari</span>
                                    @elseif(in_array($h->action_type, ['deduct', 'mass_holiday']) && $h->days > 0)
                                        <span class="font-black text-rose-700">-{{ $h->days }} Hari</span>
                                    @else
                                        <span class="font-bold text-slate-700">{{ $h->days }} Hari</span>
                                    @endif
                                </td>
                                <td class="p-3 text-center font-mono text-xs">
                                    <span class="text-slate-500">{{ $h->balance_before }}</span>
                                    <span class="text-slate-400 mx-1">→</span>
                                    <span class="font-bold {{ $h->balance_after < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $h->balance_after }}</span>
                                </td>
                                <td class="p-3 text-center font-mono text-xs">
                                    <span class="text-slate-500">{{ $h->quota_before }}</span>
                                    <span class="text-slate-400 mx-1">→</span>
                                    <span class="font-bold text-slate-900">{{ $h->quota_after }}</span>
                                </td>
                                <td class="p-3 max-w-xs">
                                    <div class="text-slate-800 font-medium leading-snug">{{ $h->reason }}</div>
                                    <div class="text-[10px] text-slate-400 mt-0.5">Tahun: {{ $h->year }}</div>
                                </td>
                                <td class="p-3">
                                    <div class="font-bold text-slate-900">{{ $h->adjustedBy?->name ?: 'Sistem' }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $h->adjustedBy?->position?->name ?: 'Administrator' }}</div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="p-8 text-center text-slate-400">
                                    Belum ada catatan riwayat perubahan cuti.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($histories->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $histories->links() }}
                </div>
            @endif
        </div>
    </div>
    @endif

    <!-- MODAL 1: PENYESUAIAN GLOBAL (Seluruh Pegawai Aktif) -->
    <div x-show="showGlobalModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-slate-900/60 transition-opacity" @click="showGlobalModal = false"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full border border-slate-200">
                <form method="POST" action="{{ route('admin.annual-leaves.adjust-global') }}" 
                      onsubmit="return confirm('Apakah Anda yakin ingin menerapkan penyesuaian cuti secara GLOBAL kepada seluruh pegawai aktif untuk Tahun {{ $year }}?');">
                    @csrf
                    <input type="hidden" name="year" value="{{ $year }}">

                    <div class="p-6 space-y-4">
                        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                            <div>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-emerald-100 text-emerald-800">Metode A</span>
                                <h3 class="text-base font-black text-slate-900 mt-1">Penyesuaian Cuti Global</h3>
                                <p class="text-xs text-slate-500">Terapkan perubahan jatah cuti untuk <strong>seluruh pegawai aktif</strong> pada Tahun {{ $year }}.</p>
                            </div>
                            <button type="button" @click="showGlobalModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </button>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Jenis Aksi Penyesuaian *</label>
                            <select name="action_type" x-model="globalActionType" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold">
                                <option value="add">+ Tambahkan Hari Cuti</option>
                                <option value="deduct">- Kurangkan Hari Cuti</option>
                                <option value="set">= Tetapkan Kuota Baru</option>
                                <option value="reset">↺ Reset ke Standar (12 Hari)</option>
                            </select>
                        </div>

                        <div x-show="globalActionType !== 'reset'">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1" x-text="globalActionType === 'set' ? 'Jumlah Kuota Baru (Hari) *' : 'Jumlah Hari *'"></label>
                            <input type="number" name="days" min="0" max="365" value="1" x-model="globalDays" required
                                   class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold">
                        </div>

                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl space-y-1" x-show="globalActionType === 'deduct' || globalActionType === 'set'">
                            <label class="flex items-start space-x-2.5 cursor-pointer">
                                <input type="checkbox" name="allow_negative" value="1" class="mt-0.5 rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                <div class="text-[11px] text-slate-700">
                                    <span class="font-bold">Izinkan Saldo Cuti Negatif</span>
                                    <p class="text-slate-500 text-[10px]">Cegah pembatalan jika terdapat pegawai yang saldo cutinya tidak mencukupi.</p>
                                </div>
                            </label>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Keterangan / Alasan Perubahan *</label>
                            <textarea name="reason" rows="2" required placeholder="Contoh: Penyesuaian jatah cuti bersama tahun berjalan berdasarkan rapat pimpinan..."
                                      class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold"></textarea>
                        </div>
                    </div>

                    <div class="p-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end space-x-2">
                        <button type="button" @click="showGlobalModal = false" class="px-4 py-2 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold rounded-xl text-xs transition cursor-pointer">
                            Batal
                        </button>
                        <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition cursor-pointer">
                            Terapkan ke Seluruh Pegawai
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL 2: PENYESUAIAN INDIVIDUAL / TERPILIH (Checkboxes / Tombol Sesuaikan) -->
    <div x-show="showSelectedModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-slate-900/60 transition-opacity" @click="showSelectedModal = false"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full border border-slate-200">
                <form method="POST" action="{{ route('admin.annual-leaves.adjust-selected') }}" 
                      onsubmit="if (selectedUserIds.length === 0) { alert('Silakan pilih minimal satu pegawai.'); return false; } return confirm('Apakah Anda yakin ingin menyimpan perubahan penyesuaian cuti ini untuk Tahun {{ $year }}?');">
                    @csrf
                    <input type="hidden" name="year" value="{{ $year }}">

                    <!-- Hidden inputs for each selected user -->
                    <template x-for="uid in selectedUserIds" :key="uid">
                        <input type="hidden" name="user_ids[]" :value="uid">
                    </template>

                    <div class="p-6 space-y-4">
                        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                            <div>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-emerald-100 text-emerald-800">Metode B</span>
                                <h3 class="text-base font-black text-slate-900 mt-1" x-text="activeUserName ? 'Penyesuaian Cuti: ' + activeUserName : 'Penyesuaian Pegawai Tertentu'">Penyesuaian Pegawai Tertentu</h3>
                                <p class="text-xs text-slate-500" x-text="activeUserName ? 'Sisa cuti saat ini: ' + activeUserRemaining + ' hari (Kuota: ' + activeUserQuota + ' hari)' : 'Menerapkan perubahan kepada ' + selectedUserIds.length + ' pegawai terpilih.'"></p>
                            </div>
                            <button type="button" @click="showSelectedModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </button>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Jenis Aksi Penyesuaian *</label>
                            <select name="action_type" x-model="selectedActionType" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold">
                                <option value="add">+ Tambahkan Hari Cuti</option>
                                <option value="deduct">- Kurangkan Hari Cuti</option>
                                <option value="set">= Tetapkan Kuota Baru</option>
                                <option value="reset">↺ Reset ke Standar (12 Hari)</option>
                            </select>
                        </div>

                        <div x-show="selectedActionType !== 'reset'">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1" x-text="selectedActionType === 'set' ? 'Jumlah Kuota Baru (Hari) *' : 'Jumlah Hari *'"></label>
                            <input type="number" name="days" min="0" max="365" value="1" x-model="selectedDays" required
                                   class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold">
                        </div>

                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl space-y-1" x-show="selectedActionType === 'deduct' || selectedActionType === 'set'">
                            <label class="flex items-start space-x-2.5 cursor-pointer">
                                <input type="checkbox" name="allow_negative" value="1" class="mt-0.5 rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                <div class="text-[11px] text-slate-700">
                                    <span class="font-bold">Izinkan Saldo Cuti Negatif</span>
                                    <p class="text-slate-500 text-[10px]">Cegah penolakan sistem jika saldo pegawai terkait tidak mencukupi.</p>
                                </div>
                            </label>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Keterangan / Alasan Perubahan *</label>
                            <textarea name="reason" rows="2" required placeholder="Contoh: Bonus kompensasi lembur proyek, penyesuaian individual..."
                                      class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold"></textarea>
                        </div>
                    </div>

                    <div class="p-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end space-x-2">
                        <button type="button" @click="showSelectedModal = false" class="px-4 py-2 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold rounded-xl text-xs transition cursor-pointer">
                            Batal
                        </button>
                        <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition cursor-pointer">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

</div>

@push('scripts')
<script>
if (typeof window.annualLeaveManager === 'undefined') {
    window.annualLeaveManager = annualLeaveManager;
}
</script>
@endpush
@endsection
