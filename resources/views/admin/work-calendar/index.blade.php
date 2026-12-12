@extends('layouts.app', ['breadcrumb' => 'Kalender Kerja & Cuti Bersama'])

@section('content')
@php
    $summary = $overview['summary'];
    $months = $overview['months'];
    $configuredDates = $overview['configured_dates'];
    $histories = $overview['histories'];
    $clientDates = $overview['client_dates'];
    $minYear = min((int) date('Y') - 2, $year - 2, 2025);
    $maxYear = max((int) date('Y') + 3, $year + 2, 2030);
@endphp

<script>
function workCalendarAdmin(initialDates) {
    return {
        datesMap: initialDates || {},
        selectedDates: [],
        title: '',
        notes: '',
        rangeStart: '',
        rangeEnd: '',
        showRangeHelper: false,
        showQuotaDrawer: false,

        get selectedHasOverride() {
            return this.selectedDates.some(d => this.datesMap[d] && this.datesMap[d].has_override);
        },

        toggleDate(ymd) {
            const idx = this.selectedDates.indexOf(ymd);
            if (idx > -1) {
                this.selectedDates.splice(idx, 1);
            } else {
                this.selectedDates.push(ymd);
                this.selectedDates.sort();
                if (this.selectedDates.length === 1) {
                    this.loadDateIntoEditor(ymd);
                }
            }
        },

        editSingleDate(ymd) {
            this.selectedDates = [ymd];
            this.loadDateIntoEditor(ymd);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        loadDateIntoEditor(ymd) {
            const info = this.datesMap[ymd];
            if (!info) return;
            if (info.has_override) {
                this.title = info.title || '';
                this.notes = info.notes || '';
            } else if (this.selectedDates.length === 1) {
                this.title = '';
                this.notes = '';
            }
        },

        selectRange() {
            if (!this.rangeStart || !this.rangeEnd) {
                alert('Pilih Tanggal Mulai dan Tanggal Selesai rentang terlebih dahulu.');
                return;
            }
            if (this.rangeEnd < this.rangeStart) {
                alert('Tanggal Selesai rentang tidak boleh lebih awal dari Tanggal Mulai.');
                return;
            }
            let cur = new Date(this.rangeStart + 'T00:00:00');
            const end = new Date(this.rangeEnd + 'T00:00:00');
            let guard = 0;
            while (cur <= end && guard < 400) {
                const y = cur.getFullYear();
                const m = String(cur.getMonth() + 1).padStart(2, '0');
                const d = String(cur.getDate()).padStart(2, '0');
                const ymd = `${y}-${m}-${d}`;
                if (this.datesMap[ymd] && !this.selectedDates.includes(ymd)) {
                    this.selectedDates.push(ymd);
                }
                cur.setDate(cur.getDate() + 1);
                guard++;
            }
            this.selectedDates.sort();
            this.showRangeHelper = false;
        },

        clearSelection() {
            this.selectedDates = [];
            this.title = '';
            this.notes = '';
        },

        formatDmy(ymd) {
            const parts = String(ymd).split('-');
            return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : ymd;
        },

        isSelected(ymd) {
            return this.selectedDates.includes(ymd);
        }
    };
}
window.workCalendarAdmin = workCalendarAdmin;
document.addEventListener('alpine:init', function () {
    if (window.Alpine) {
        window.Alpine.data('workCalendarAdmin', workCalendarAdmin);
    }
});
</script>

<div class="space-y-5 pb-28" x-data="workCalendarAdmin(@js($clientDates))">

    <!-- Header & Dynamic Year Switcher -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-emerald-100 text-emerald-800">
                    Kalender Kerja & Cuti Terpusat
                </span>
                <span class="text-xs text-slate-400">PT Sarana Logistik Indonesia</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Manajemen Kalender Kerja & Pengaturan Cuti Tahun {{ $year }}</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Klik langsung satu atau beberapa tanggal di kotak kalender, lalu klik tombol <strong>Tetapkan Sebagai</strong> di bawah untuk menetapkan hari libur atau cuti bersama.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Dynamic Year Navigation -->
            <div class="flex items-center bg-white border border-slate-300 rounded-xl shadow-xs overflow-hidden">
                <a href="{{ route('admin.work-calendar.index', ['year' => $year - 1]) }}"
                   class="px-3 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 border-r border-slate-200 transition">
                    &larr; {{ $year - 1 }}
                </a>
                <form method="GET" action="{{ route('admin.work-calendar.index') }}" class="flex items-center">
                    <select name="year" onchange="this.form.submit()"
                            class="px-3 py-2 bg-white text-xs font-black text-slate-900 focus:outline-none cursor-pointer">
                        @foreach(range($minYear, $maxYear) as $y)
                            <option value="{{ $y }}" {{ $year === $y ? 'selected' : '' }}>Tahun {{ $y }}</option>
                        @endforeach
                    </select>
                </form>
                <a href="{{ route('admin.work-calendar.index', ['year' => $year + 1]) }}"
                   class="px-3 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 border-l border-slate-200 transition">
                    {{ $year + 1 }} &rarr;
                </a>
            </div>

            <button type="button" @click="showQuotaDrawer = !showQuotaDrawer"
                    class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-bold rounded-xl text-xs shadow-xs transition cursor-pointer">
                Atur Jatah Default ({{ $summary['default_quota'] }} Hr)
            </button>

            <a href="{{ route('admin.annual-leaves.index', ['year' => $year]) }}"
               class="px-3.5 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-xl text-xs shadow-xs transition">
                Rekap Saldo Karyawan
            </a>
        </div>
    </div>

    <!-- Collapsible Default Quota Editor -->
    <div x-show="showQuotaDrawer" x-cloak class="bg-white rounded-2xl p-4 border border-emerald-300 shadow-xs">
        <form method="POST" action="{{ route('admin.work-calendar.quota') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end text-xs">
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <div class="sm:col-span-3">
                <label for="default_quota" class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Default Jatah Cuti {{ $year }} (Hari) *</label>
                <input type="number" name="default_quota" id="default_quota" min="0" max="60" required
                       value="{{ $summary['default_quota'] }}"
                       class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-black text-slate-900 focus:bg-white focus:ring-2 focus:ring-[#007c36]">
            </div>
            <div class="sm:col-span-6">
                <label for="quota_notes" class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Catatan Kebijakan (Opsional)</label>
                <input type="text" name="notes" id="quota_notes" value="{{ $summary['notes'] }}"
                       placeholder="Misal: Kebijakan Cuti Tahunan PT SLI {{ $year }}"
                       class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:ring-2 focus:ring-[#007c36]">
            </div>
            <div class="sm:col-span-3 flex items-center space-x-2">
                <button type="submit" class="w-full py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl transition cursor-pointer">
                    Simpan Jatah
                </button>
                <button type="button" @click="showQuotaDrawer = false" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold rounded-xl cursor-pointer">
                    Tutup
                </button>
            </div>
        </form>
    </div>

    <!-- Compact Policy Summary + Legend + Quick Tools Bar -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs space-y-3">
        <!-- 5 Summary Counters -->
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5 text-xs">
            <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between">
                <span class="text-[11px] font-semibold text-slate-500">Default Cuti</span>
                <span class="text-sm font-black text-slate-900">{{ $summary['default_quota'] }} Hr</span>
            </div>
            <div class="px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between">
                <span class="text-[11px] font-semibold text-emerald-700">Cuti Bersama (Potong)</span>
                <span class="text-sm font-black text-emerald-800">-{{ $summary['joint_leave_deduct_days'] }} Hr</span>
            </div>
            <div class="px-3 py-2 rounded-xl bg-blue-50 border border-blue-200 flex items-center justify-between">
                <span class="text-[11px] font-semibold text-blue-700">Cuti Bersama (Tdk Potong)</span>
                <span class="text-sm font-black text-blue-800">{{ $summary['joint_leave_no_deduct_days'] }} Hr</span>
            </div>
            <div class="px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 flex items-center justify-between">
                <span class="text-[11px] font-semibold text-rose-700">Libur (Tgl Merah)</span>
                <span class="text-sm font-black text-rose-800">{{ $summary['company_holiday_days'] }} Hr</span>
            </div>
            <div class="px-3 py-2 rounded-xl bg-[#007c36] text-white border border-emerald-800 flex items-center justify-between col-span-2 sm:col-span-1">
                <span class="text-[11px] font-semibold text-emerald-100">Sisa Jatah Dasar</span>
                <span class="text-sm font-black">{{ $summary['policy_remaining_quota'] }} Hr</span>
            </div>
        </div>

        <!-- Legend + Quick Range Toggle -->
        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 text-[11px]">
            <div class="flex flex-wrap items-center gap-3 font-semibold">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Legenda:</span>
                <span class="inline-flex items-center space-x-1.5">
                    <span class="w-3 h-3 rounded bg-white border border-slate-300 inline-block"></span>
                    <span>Hari Kerja Normal</span>
                </span>
                <span class="inline-flex items-center space-x-1.5">
                    <span class="w-3 h-3 rounded bg-rose-500 border border-rose-600 inline-block"></span>
                    <span>Hari Libur (Tanggal Merah)</span>
                </span>
                <span class="inline-flex items-center space-x-1.5">
                    <span class="w-3 h-3 rounded bg-emerald-600 border border-emerald-700 inline-block"></span>
                    <span>Cuti Bersama (Memotong Cuti)</span>
                </span>
                <span class="inline-flex items-center space-x-1.5">
                    <span class="w-3 h-3 rounded bg-blue-600 border border-blue-700 inline-block"></span>
                    <span>Cuti Bersama (Tidak Memotong)</span>
                </span>
                <span class="inline-flex items-center space-x-1.5">
                    <span class="w-3 h-3 rounded bg-slate-100 border border-rose-300 inline-block"></span>
                    <span class="text-rose-600">Sabtu & Minggu</span>
                </span>
            </div>

            <div class="flex items-center space-x-2">
                <span class="text-slate-500">{{ $summary['active_months_count'] }}/12 bulan aktif</span>
                <button type="button" @click="showRangeHelper = !showRangeHelper"
                        class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold cursor-pointer">
                    + Pilih Rentang Tanggal
                </button>
            </div>
        </div>

        <!-- Optional Quick Range Picker -->
        <div x-show="showRangeHelper" x-cloak class="p-3 bg-slate-50 rounded-xl border border-slate-200 flex flex-wrap items-end gap-2 text-xs">
            <div>
                <label class="block text-[10px] font-bold text-slate-500 mb-1">Dari Tanggal</label>
                <input type="date" x-model="rangeStart" min="{{ $year }}-01-01" max="{{ $year }}-12-31"
                       class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-500 mb-1">Sampai Tanggal</label>
                <input type="date" x-model="rangeEnd" min="{{ $year }}-01-01" max="{{ $year }}-12-31"
                       class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs">
            </div>
            <button type="button" @click="selectRange()"
                    class="px-3.5 py-1.5 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-lg cursor-pointer">
                Tambahkan Rentang
            </button>
        </div>

        @if($summary['inactive_configured_dates_count'] > 0)
            <div class="px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-900">
                Catatan: Terdapat <strong>{{ $summary['inactive_configured_dates_count'] }}</strong> tanggal pada bulan <strong>Nonaktif</strong>. Aktifkan bulan terkait agar masuk ke perhitungan cuti.
            </div>
        @endif
    </div>

    <!-- 12-Month Compact Wall-Calendar Grid (4 columns x 3 rows on desktop) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">
        @foreach($months as $m)
            <div class="bg-white rounded-xl border {{ $m['is_active'] ? 'border-emerald-400 shadow-xs' : 'border-slate-200' }} overflow-hidden flex flex-col">
                <!-- Month Header + Activation Toggle -->
                <div class="px-3 py-2 {{ $m['is_active'] ? 'bg-[#007c36] text-white' : 'bg-slate-100 text-slate-700 border-b border-slate-200' }} flex items-center justify-between gap-2">
                    <div class="flex items-center space-x-1.5 min-w-0">
                        <span class="font-black text-xs uppercase tracking-wide truncate">{{ $m['name'] }} {{ $year }}</span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold uppercase {{ $m['is_active'] ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-500' }}">
                            {{ $m['is_active'] ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <form method="POST" action="{{ route('admin.work-calendar.months.toggle') }}" class="flex-shrink-0">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <input type="hidden" name="month" value="{{ $m['month'] }}">
                        <input type="hidden" name="is_active" value="{{ $m['is_active'] ? '0' : '1' }}">
                        <button type="submit"
                                class="px-2 py-0.5 rounded text-[9px] font-extrabold uppercase transition cursor-pointer {{ $m['is_active'] ? 'bg-white text-emerald-800 hover:bg-emerald-50' : 'bg-[#007c36] text-white hover:bg-[#00632b]' }}">
                            {{ $m['is_active'] ? 'Nonaktifkan' : 'Aktifkan' }}
                        </button>
                    </form>
                </div>

                <!-- Day-of-week Header (7 columns) -->
                <div class="grid grid-cols-7 text-center text-[9px] font-extrabold uppercase py-1 border-b border-slate-100 bg-slate-50">
                    <div class="text-rose-600">M</div>
                    <div class="text-slate-600">S</div>
                    <div class="text-slate-600">S</div>
                    <div class="text-slate-600">R</div>
                    <div class="text-slate-600">K</div>
                    <div class="text-slate-600">J</div>
                    <div class="text-rose-600">S</div>
                </div>

                <!-- Days Matrix (7 columns) -->
                <div class="grid grid-cols-7 gap-0.5 p-1.5 text-[11px] flex-1 {{ $m['is_active'] ? '' : 'opacity-80' }}">
                    @for($b = 0; $b < $m['leading_blanks']; $b++)
                        <div class="h-7"></div>
                    @endfor

                    @foreach($m['days'] as $d)
                        @php
                            $cellClass = match($d['category']) {
                                'company_holiday' => 'bg-rose-500 text-white border-rose-600 font-bold hover:bg-rose-600',
                                'joint_leave_deduct' => 'bg-emerald-600 text-white border-emerald-700 font-bold hover:bg-emerald-700',
                                'joint_leave_no_deduct' => 'bg-blue-600 text-white border-blue-700 font-bold hover:bg-blue-700',
                                'weekend' => 'bg-slate-100 text-rose-500 border-slate-200 hover:bg-slate-200',
                                default => $d['is_special_workday']
                                    ? 'bg-amber-50 text-slate-900 border-amber-400 font-bold hover:bg-amber-100'
                                    : 'bg-white text-slate-800 border-slate-200 hover:bg-slate-50',
                            };
                            $tooltip = $d['dmy'] . ' — ' . match($d['category']) {
                                'company_holiday' => 'Hari Libur (Tanggal Merah)',
                                'joint_leave_deduct' => 'Cuti Bersama (Memotong Cuti)',
                                'joint_leave_no_deduct' => 'Cuti Bersama (Tidak Memotong Cuti)',
                                'weekend' => 'Sabtu / Minggu (Default Libur)',
                                default => $d['is_special_workday'] ? 'Hari Kerja Khusus (Pengecualian Akhir Pekan)' : 'Hari Kerja Normal',
                            };
                            if (!empty($d['title'])) {
                                $tooltip .= ': ' . $d['title'];
                            }
                        @endphp
                        <button type="button"
                                @click="toggleDate('{{ $d['date'] }}')"
                                :class="isSelected('{{ $d['date'] }}') ? 'ring-2 ring-amber-400 ring-offset-1 scale-105 z-10 font-black' : ''"
                                title="{{ $tooltip }}"
                                class="h-7 rounded border text-center flex items-center justify-center relative transition cursor-pointer {{ $cellClass }}">
                            <span class="leading-none">{{ $d['day'] }}</span>
                            @if($d['has_override'])
                                <span class="w-1 h-1 rounded-full absolute bottom-0.5 {{ in_array($d['category'], ['company_holiday', 'joint_leave_deduct', 'joint_leave_no_deduct'], true) ? 'bg-white/90' : 'bg-amber-600' }}"></span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    <!-- Sticky Action Bar: "Tetapkan Sebagai" when 1+ dates selected -->
    <div x-show="selectedDates.length > 0" x-cloak
         class="fixed bottom-4 left-4 right-4 lg:left-72 z-40 max-w-6xl mx-auto bg-slate-900 text-white rounded-2xl shadow-2xl border border-slate-700 p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center flex-wrap gap-1.5 text-xs">
                <span class="px-2.5 py-0.5 rounded-full bg-amber-400 text-slate-900 font-black" x-text="selectedDates.length + ' tanggal dipilih'"></span>
                <template x-for="d in selectedDates.slice(0, 8)" :key="d">
                    <span class="inline-flex items-center px-2 py-0.5 rounded bg-slate-800 border border-slate-600 font-mono text-[11px]">
                        <span x-text="formatDmy(d)"></span>
                        <button type="button" @click="selectedDates = selectedDates.filter(x => x !== d)" class="ml-1 text-slate-400 hover:text-rose-400">&times;</button>
                    </span>
                </template>
                <span x-show="selectedDates.length > 8" class="text-[11px] text-slate-300 font-semibold" x-text="'+ ' + (selectedDates.length - 8) + ' tanggal lainnya'"></span>
            </div>
            <button type="button" @click="clearSelection()" class="text-xs text-slate-300 hover:text-white underline cursor-pointer">
                Bersihkan Pilihan
            </button>
        </div>

        <form method="POST" action="{{ route('admin.work-calendar.dates.save') }}" class="space-y-2.5 text-xs">
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <input type="hidden" name="dates_csv" :value="selectedDates.join(',')">

            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                <div class="sm:col-span-7">
                    <input type="text" name="title" x-model="title"
                           placeholder="Keterangan / Nama Hari Libur (opsional, misal: Cuti Bersama Idulfitri)"
                           class="w-full px-3 py-2 bg-slate-800 border border-slate-600 rounded-xl text-white placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-amber-400">
                </div>
                <div class="sm:col-span-5">
                    <input type="text" name="notes" x-model="notes"
                           placeholder="Catatan tambahan (opsional)"
                           class="w-full px-3 py-2 bg-slate-800 border border-slate-600 rounded-xl text-white placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-amber-400">
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mr-1">Tetapkan Sebagai:</span>

                <button type="submit" name="category" value="company_holiday"
                        class="px-3.5 py-2 bg-rose-600 hover:bg-rose-500 text-white font-bold rounded-xl transition cursor-pointer shadow-xs">
                    Hari Libur (Tanggal Merah)
                </button>

                <button type="submit" name="category" value="joint_leave_deduct"
                        class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl transition cursor-pointer shadow-xs">
                    Cuti Bersama (Memotong Cuti)
                </button>

                <button type="submit" name="category" value="joint_leave_no_deduct"
                        class="px-3.5 py-2 bg-blue-600 hover:bg-blue-500 text-white font-bold rounded-xl transition cursor-pointer shadow-xs">
                    Cuti Bersama (Tidak Memotong Cuti)
                </button>

                <button type="submit" name="category" value="normal_workday"
                        class="px-3.5 py-2 bg-slate-700 hover:bg-slate-600 text-white font-semibold rounded-xl border border-slate-500 transition cursor-pointer">
                    Hari Kerja Normal
                </button>
            </div>
        </form>

        <form method="POST" action="{{ route('admin.work-calendar.dates.delete') }}"
              x-show="selectedHasOverride" x-cloak
              onsubmit="return confirm('Hapus pengaturan pada tanggal terpilih dan kembalikan ke default kalender?');"
              class="pt-1 flex justify-end">
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <input type="hidden" name="dates_csv" :value="selectedDates.join(',')">
            <button type="submit"
                    class="px-3 py-1 bg-rose-950 hover:bg-rose-900 text-rose-200 border border-rose-700 font-bold rounded-lg text-[11px] transition cursor-pointer">
                Hapus Pengaturan Tanggal Terpilih
            </button>
        </form>
    </div>

    <!-- Configured Dates List Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-black text-slate-900">Daftar Libur & Cuti Bersama Tahun {{ $year }}</h3>
                <p class="text-[11px] text-slate-500">Total {{ $configuredDates->count() }} tanggal telah dikonfigurasi pada tahun {{ $year }}.</p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px]">
                        <th class="p-3">Tanggal</th>
                        <th class="p-3">Status Bulan</th>
                        <th class="p-3">Kategori</th>
                        <th class="p-3">Keterangan / Nama Libur</th>
                        <th class="p-3">Catatan</th>
                        <th class="p-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @php
                        $activeMonthsLookup = [];
                        foreach ($months as $mm) {
                            $activeMonthsLookup[$mm['month']] = $mm['is_active'];
                        }
                    @endphp
                    @forelse($configuredDates as $cd)
                        @php
                            $isMonthActive = $activeMonthsLookup[(int) $cd->month] ?? false;
                            $catBadge = match($cd->category) {
                                'company_holiday' => 'bg-rose-100 text-rose-800 border-rose-200',
                                'joint_leave_deduct' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                'joint_leave_no_deduct' => 'bg-blue-100 text-blue-800 border-blue-200',
                                default => 'bg-amber-100 text-amber-800 border-amber-200',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="p-3 font-mono font-bold text-slate-900 whitespace-nowrap">
                                {{ $cd->calendar_date->format('d/m/Y') }}
                                <span class="text-[10px] font-sans font-normal text-slate-400">({{ $cd->calendar_date->locale('id')->isoFormat('dddd') }})</span>
                            </td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $isMonthActive ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500 border border-slate-200' }}">
                                    {{ $isMonthActive ? 'Bulan Aktif' : 'Bulan Nonaktif' }}
                                </span>
                            </td>
                            <td class="p-3">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $catBadge }}">
                                    {{ $cd->getCategoryLabel() }}
                                </span>
                            </td>
                            <td class="p-3 font-semibold text-slate-800">{{ $cd->title ?: '-' }}</td>
                            <td class="p-3 text-slate-500">{{ $cd->notes ?: '-' }}</td>
                            <td class="p-3 text-right whitespace-nowrap space-x-1">
                                <button type="button" @click="editSingleDate('{{ $cd->calendar_date->format('Y-m-d') }}')"
                                        class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg text-[11px] cursor-pointer">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('admin.work-calendar.dates.delete') }}" class="inline"
                                      onsubmit="return confirm('Hapus pengaturan tanggal {{ $cd->calendar_date->format('d/m/Y') }}?');">
                                    @csrf
                                    <input type="hidden" name="year" value="{{ $year }}">
                                    <input type="hidden" name="dates_csv" value="{{ $cd->calendar_date->format('Y-m-d') }}">
                                    <button type="submit"
                                            class="px-2.5 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold rounded-lg text-[11px] cursor-pointer">
                                        Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6 text-center text-slate-400">
                                Belum ada tanggal yang dikonfigurasi pada tahun {{ $year }}. Klik tanggal di kalender untuk mulai mengatur.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Calendar Configuration Change History -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100">
            <h3 class="text-sm font-black text-slate-900">Riwayat Perubahan Konfigurasi Kalender {{ $year }}</h3>
            <p class="text-[11px] text-slate-500">Audit log setiap aktivasi bulan, perubahan jatah default, dan perubahan kategori tanggal.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px]">
                        <th class="p-3">Waktu (WIB)</th>
                        <th class="p-3">Aksi</th>
                        <th class="p-3">Detail Perubahan</th>
                        <th class="p-3">Diubah Oleh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($histories as $h)
                        <tr class="hover:bg-slate-50/70">
                            <td class="p-3 font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                {{ $h->created_at ? $h->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '-' }} WIB
                            </td>
                            <td class="p-3 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-800 font-bold text-[10px]">
                                    {{ $h->getActionLabel() }}
                                </span>
                            </td>
                            <td class="p-3 text-slate-800">{{ $h->description }}</td>
                            <td class="p-3 font-semibold text-slate-700 whitespace-nowrap">{{ $h->changedBy?->name ?: 'Sistem' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="p-6 text-center text-slate-400">
                                Belum ada riwayat perubahan konfigurasi kalender untuk tahun {{ $year }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
