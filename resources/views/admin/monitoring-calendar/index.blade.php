@extends('layouts.app', ['breadcrumb' => 'Kalender Monitoring Pegawai'])

@section('content')
<div x-data="monitoringCalendarModal()" class="space-y-6">

    <!-- Header & Month Navigation -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center space-x-2 px-2.5 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-[10px] font-bold uppercase tracking-wider text-[#007c36]">
                <span>Monitoring Admin</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Kalender Monitoring Pegawai</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Jadwal kegiatan pegawai (Cuti, Perjalanan Dinas, Izin, dan lainnya) berdasarkan <strong>tanggal pelaksanaan kegiatan</strong> secara real-time.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.monitoring.calendar', array_merge($filters, ['year' => $prevMonth['year'], 'month' => $prevMonth['month']])) }}"
               class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-xl text-xs font-bold transition flex items-center space-x-1">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
                <span>Bulan Sebelumnya</span>
            </a>

            <div class="px-4 py-2 bg-[#0b3b23] text-white rounded-xl text-xs font-black tracking-wide min-w-[140px] text-center">
                {{ $monthLabel }}
            </div>

            <a href="{{ route('admin.monitoring.calendar', array_merge($filters, ['year' => $nextMonth['year'], 'month' => $nextMonth['month']])) }}"
               class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-xl text-xs font-bold transition flex items-center space-x-1">
                <span>Bulan Berikutnya</span>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
            </a>

            <a href="{{ route('admin.monitoring.calendar', array_merge($filters, ['year' => $todayYear, 'month' => $todayMonth])) }}"
               class="px-3.5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white rounded-xl text-xs font-bold shadow-xs transition">
                Hari Ini
            </a>
        </div>
    </div>

    <!-- Summary Badges -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Total Kegiatan Bulan Ini</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $summary['total_submissions'] }}</div>
        </div>
        <div class="bg-blue-50/70 rounded-2xl p-4 border border-blue-200 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-blue-700">Cuti</div>
            <div class="text-2xl font-black text-blue-900 mt-1">{{ $summary['cuti'] }}</div>
        </div>
        <div class="bg-purple-50/70 rounded-2xl p-4 border border-purple-200 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-purple-700">Perjalanan Dinas</div>
            <div class="text-2xl font-black text-purple-900 mt-1">{{ $summary['perdin'] }}</div>
        </div>
        <div class="bg-orange-50/70 rounded-2xl p-4 border border-orange-200 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-orange-700">Izin</div>
            <div class="text-2xl font-black text-orange-900 mt-1">{{ $summary['izin'] }}</div>
        </div>
        <div class="bg-teal-50/70 rounded-2xl p-4 border border-teal-200 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-teal-700">Lainnya</div>
            <div class="text-2xl font-black text-teal-900 mt-1">{{ $summary['lainnya'] }}</div>
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('admin.monitoring.calendar') }}" class="bg-white rounded-2xl p-5 border border-slate-200 shadow-xs space-y-4">
        <input type="hidden" name="year" value="{{ $year }}">
        <input type="hidden" name="month" value="{{ $month }}">

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Nama Pegawai</label>
                <input type="text" name="search" value="{{ $filters['search'] }}"
                       placeholder="Cari nama pegawai / no. dok..."
                       class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Divisi</label>
                <select name="division_id" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <option value="">Semua Divisi</option>
                    @foreach($divisions as $div)
                        <option value="{{ $div->id }}" {{ (string) $filters['division_id'] === (string) $div->id ? 'selected' : '' }}>
                            {{ $div->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Departemen</label>
                <select name="department_id" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <option value="">Semua Departemen</option>
                    @foreach($departments as $dept)
                        <option value="{{ $dept->id }}" {{ (string) $filters['department_id'] === (string) $dept->id ? 'selected' : '' }}>
                            {{ $dept->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Jenis Pengajuan</label>
                <select name="category" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <option value="">Semua Jenis</option>
                    <option value="cuti" {{ $filters['category'] === 'cuti' ? 'selected' : '' }}>Cuti</option>
                    <option value="perdin" {{ $filters['category'] === 'perdin' ? 'selected' : '' }}>Perjalanan Dinas</option>
                    <option value="izin" {{ $filters['category'] === 'izin' ? 'selected' : '' }}>Izin</option>
                    <option value="lainnya" {{ $filters['category'] === 'lainnya' ? 'selected' : '' }}>Lainnya</option>
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Status Pengajuan</label>
                <select name="status" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <option value="">Semua Status</option>
                    <option value="waiting" {{ $filters['status'] === 'waiting' ? 'selected' : '' }}>Menunggu Approval</option>
                    <option value="approved" {{ $filters['status'] === 'approved' ? 'selected' : '' }}>Disetujui</option>
                    <option value="rejected" {{ $filters['status'] === 'rejected' ? 'selected' : '' }}>Ditolak</option>
                    <option value="void" {{ $filters['status'] === 'void' ? 'selected' : '' }}>Dibatalkan</option>
                </select>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
            <!-- Legend -->
            <div class="flex flex-wrap items-center gap-3 text-[11px]">
                <span class="inline-flex items-center gap-1.5 font-semibold text-blue-800"><span class="w-2.5 h-2.5 rounded-full bg-blue-600"></span>Cuti</span>
                <span class="inline-flex items-center gap-1.5 font-semibold text-purple-800"><span class="w-2.5 h-2.5 rounded-full bg-purple-600"></span>Perjalanan Dinas</span>
                <span class="inline-flex items-center gap-1.5 font-semibold text-orange-800"><span class="w-2.5 h-2.5 rounded-full bg-orange-500"></span>Izin</span>
                <span class="inline-flex items-center gap-1.5 font-semibold text-teal-800"><span class="w-2.5 h-2.5 rounded-full bg-teal-600"></span>Lainnya</span>
                <span class="text-slate-300">|</span>
                <span class="text-slate-600"><span class="font-bold text-amber-700">M</span> = Menunggu Approval</span>
                <span class="text-slate-600"><span class="font-bold text-emerald-700">OK</span> = Disetujui</span>
                <span class="text-slate-500 line-through">Ditolak / Dibatalkan</span>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('admin.monitoring.calendar', ['year' => $year, 'month' => $month]) }}"
                   class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                    Reset
                </a>
                <button type="submit"
                        class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs transition">
                    Terapkan Filter
                </button>
            </div>
        </div>
    </form>

    <!-- Monthly Calendar Grid -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <div class="min-w-[920px]">
                <!-- Weekday Header -->
                <div class="grid grid-cols-7 bg-slate-100 border-b border-slate-200 text-center text-[11px] font-bold uppercase tracking-wider text-slate-700">
                    <div class="py-2.5 border-r border-slate-200">Senin</div>
                    <div class="py-2.5 border-r border-slate-200">Selasa</div>
                    <div class="py-2.5 border-r border-slate-200">Rabu</div>
                    <div class="py-2.5 border-r border-slate-200">Kamis</div>
                    <div class="py-2.5 border-r border-slate-200">Jumat</div>
                    <div class="py-2.5 border-r border-slate-200 text-rose-700">Sabtu</div>
                    <div class="py-2.5 text-rose-700">Minggu</div>
                </div>

                <!-- Weeks -->
                <div class="divide-y divide-slate-200">
                    @foreach($weeks as $week)
                        <div class="grid grid-cols-7 divide-x divide-slate-200">
                            @foreach($week as $day)
                                @php
                                    $events = $day['events'];
                                    $totalCount = count($events);
                                    $visibleEvents = array_slice($events, 0, 3);
                                    $extraCount = max(0, $totalCount - 3);
                                @endphp
                                <div class="min-h-[135px] p-2 flex flex-col justify-between {{ !$day['in_month'] ? 'bg-slate-50/70' : ($day['is_today'] ? 'bg-emerald-50/50 ring-2 ring-inset ring-[#007c36]' : ($day['is_weekend'] ? 'bg-rose-50/20' : 'bg-white')) }}">
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <span class="inline-flex items-center justify-center w-6 h-6 rounded-full text-xs font-bold {{ $day['is_today'] ? 'bg-[#007c36] text-white' : ($day['in_month'] ? ($day['is_weekend'] ? 'text-rose-700' : 'text-slate-800') : 'text-slate-400') }}">
                                                {{ $day['day_number'] }}
                                            </span>
                                            @if($totalCount > 0)
                                                <span class="text-[10px] font-mono font-semibold text-slate-400">{{ $totalCount }}</span>
                                            @endif
                                        </div>

                                        <div class="space-y-1">
                                            @foreach($visibleEvents as $ev)
                                                @php
                                                    $catClasses = match ($ev['category_key']) {
                                                        'cuti' => 'bg-blue-100 text-blue-900 border-blue-300 hover:bg-blue-200/80',
                                                        'perdin' => 'bg-purple-100 text-purple-900 border-purple-300 hover:bg-purple-200/80',
                                                        'izin' => 'bg-orange-100 text-orange-900 border-orange-300 hover:bg-orange-200/80',
                                                        default => 'bg-teal-100 text-teal-900 border-teal-300 hover:bg-teal-200/80',
                                                    };
                                                    $inactiveClasses = $ev['is_inactive_history'] ? 'opacity-60 line-through' : '';
                                                    $statusShort = match ($ev['status_group']) {
                                                        'approved' => 'OK',
                                                        'rejected' => 'Ditolak',
                                                        'void' => 'Batal',
                                                        default => 'M',
                                                    };
                                                    $statusPillClass = match ($ev['status_group']) {
                                                        'approved' => 'bg-emerald-600 text-white',
                                                        'rejected' => 'bg-rose-600 text-white',
                                                        'void' => 'bg-zinc-600 text-white',
                                                        default => 'bg-amber-500 text-white',
                                                    };
                                                @endphp
                                                <button type="button"
                                                        @click="openDetail(@js($ev))"
                                                        class="w-full text-left px-1.5 py-1 rounded-lg border text-[10.5px] leading-tight transition cursor-pointer {{ $catClasses }} {{ $inactiveClasses }}">
                                                    <div class="flex items-center justify-between gap-1">
                                                        <span class="font-bold truncate">{{ $ev['employee_name'] }}</span>
                                                        <span class="px-1 py-0.2 rounded text-[8.5px] font-bold shrink-0 {{ $statusPillClass }}">{{ $statusShort }}</span>
                                                    </div>
                                                    <div class="text-[9.5px] opacity-85 truncate">{{ $ev['category_label'] }}</div>
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>

                                    @if($extraCount > 0)
                                        <button type="button"
                                                @click="openDayList('{{ $day['date_display'] }}', @js($events))"
                                                class="mt-1.5 w-full text-center py-0.5 rounded-md bg-slate-100 hover:bg-slate-200 text-[10px] font-bold text-slate-700 transition cursor-pointer">
                                            +{{ $extraCount }} lainnya
                                        </button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: Daftar Kegiatan Tanggal (+N lainnya) -->
    <div x-show="dayModalOpen" x-cloak @keydown.escape.window="dayModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-slate-200 space-y-4 max-h-[85vh] flex flex-col"
             @click.away="dayModalOpen = false">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Daftar Kegiatan Pegawai</h3>
                    <p class="text-xs text-slate-500">Tanggal <span class="font-mono font-semibold" x-text="selectedDayLabel"></span></p>
                </div>
                <button type="button" @click="dayModalOpen = false" class="p-1.5 text-slate-400 hover:text-slate-700 rounded-lg">&times;</button>
            </div>

            <div class="overflow-y-auto space-y-2 pr-1">
                <template x-for="ev in selectedDayEvents" :key="'day_' + ev.id">
                    <button type="button"
                            @click="dayModalOpen = false; openDetail(ev)"
                            class="w-full text-left p-3 rounded-xl border border-slate-200 hover:bg-slate-50 transition flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-bold text-xs text-slate-900" :class="ev.is_inactive_history ? 'line-through opacity-65' : ''" x-text="ev.employee_name"></div>
                            <div class="text-[11px] text-slate-500" x-text="ev.category_label + ' (' + ev.date_range_display + ')'"></div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                              :class="{
                                  'bg-emerald-100 text-emerald-800': ev.status_group === 'approved',
                                  'bg-amber-100 text-amber-800': ev.status_group === 'waiting',
                                  'bg-rose-100 text-rose-800': ev.status_group === 'rejected',
                                  'bg-zinc-200 text-zinc-700': ev.status_group === 'void'
                              }"
                              x-text="ev.status_label"></span>
                    </button>
                </template>
            </div>
        </div>
    </div>

    <!-- MODAL: Detail Pengajuan -->
    <div x-show="detailModalOpen" x-cloak @keydown.escape.window="detailModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-slate-200 space-y-4 max-h-[90vh] overflow-y-auto"
             @click.away="detailModalOpen = false">
            <template x-if="selectedEvent">
                <div class="space-y-4">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-3">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase"
                                      :class="{
                                          'bg-blue-100 text-blue-800': selectedEvent.category_key === 'cuti',
                                          'bg-purple-100 text-purple-800': selectedEvent.category_key === 'perdin',
                                          'bg-orange-100 text-orange-800': selectedEvent.category_key === 'izin',
                                          'bg-teal-100 text-teal-800': selectedEvent.category_key === 'lainnya'
                                      }"
                                      x-text="selectedEvent.category_label"></span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                      :class="{
                                          'bg-emerald-100 text-emerald-800': selectedEvent.status_group === 'approved',
                                          'bg-amber-100 text-amber-800': selectedEvent.status_group === 'waiting',
                                          'bg-rose-100 text-rose-800': selectedEvent.status_group === 'rejected',
                                          'bg-zinc-200 text-zinc-700': selectedEvent.status_group === 'void'
                                      }"
                                      x-text="selectedEvent.status_label"></span>
                            </div>
                            <h3 class="text-base font-bold text-slate-900 mt-1" x-text="selectedEvent.employee_name"></h3>
                            <p class="text-[11px] font-mono text-slate-500" x-text="selectedEvent.document_number + ' • ' + selectedEvent.form_name"></p>
                        </div>
                        <button type="button" @click="detailModalOpen = false" class="p-1.5 text-slate-400 hover:text-slate-700 rounded-lg text-lg leading-none">&times;</button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-slate-50 p-4 rounded-xl border border-slate-200">
                        <div>
                            <span class="text-[10px] uppercase font-bold text-slate-400 block">Divisi / Departemen</span>
                            <span class="font-semibold text-slate-800" x-text="selectedEvent.division_name + ' / ' + selectedEvent.department_name"></span>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase font-bold text-slate-400 block">Jabatan / NIP</span>
                            <span class="font-semibold text-slate-800" x-text="selectedEvent.position_name + ' (' + selectedEvent.employee_nip + ')'"></span>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase font-bold text-slate-400 block">Tanggal Mulai</span>
                            <span class="font-mono font-bold text-slate-900" x-text="selectedEvent.start_date_display"></span>
                        </div>
                        <div>
                            <span class="text-[10px] uppercase font-bold text-slate-400 block">Tanggal Selesai</span>
                            <span class="font-mono font-bold text-slate-900" x-text="selectedEvent.end_date_display"></span>
                        </div>
                    </div>

                    <div class="text-xs space-y-1.5">
                        <span class="text-[10px] uppercase font-bold text-slate-400 block">Keterangan / Alasan Pengajuan</span>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 leading-relaxed" x-text="selectedEvent.reason"></div>
                    </div>

                    <template x-if="selectedEvent.extra_info && selectedEvent.extra_info.length > 0">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
                            <template x-for="info in selectedEvent.extra_info" :key="info.label">
                                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                                    <span class="text-[10px] text-slate-400 block" x-text="info.label"></span>
                                    <span class="font-semibold text-slate-800" x-text="info.value"></span>
                                </div>
                            </template>
                        </div>
                    </template>

                    <template x-if="selectedEvent.approvals && selectedEvent.approvals.length > 0">
                        <div class="space-y-1.5">
                            <span class="text-[10px] uppercase font-bold text-slate-400 block">Status &amp; Tahapan Approval</span>
                            <div class="space-y-1.5">
                                <template x-for="appr in selectedEvent.approvals" :key="appr.step_order">
                                    <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-[11px]">
                                        <div>
                                            <span class="font-bold text-slate-800" x-text="'Tahap ' + appr.step_order + ': ' + appr.verifier_name"></span>
                                            <span class="text-slate-500 block text-[10px]" x-text="appr.step_name"></span>
                                        </div>
                                        <span class="font-semibold uppercase text-[10px]"
                                              :class="{
                                                  'text-emerald-700': appr.status === 'approved',
                                                  'text-rose-700': appr.status === 'rejected',
                                                  'text-amber-700': appr.status === 'in_review' || appr.status === 'pending'
                                              }"
                                              x-text="appr.status"></span>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-200">
                        <button type="button" @click="detailModalOpen = false"
                                class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                            Tutup
                        </button>
                        <a :href="selectedEvent.show_url"
                           class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs transition">
                            Buka Dokumen Lengkap &rarr;
                        </a>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>

<script>
function monitoringCalendarModal() {
    return {
        detailModalOpen: false,
        selectedEvent: null,
        dayModalOpen: false,
        selectedDayLabel: '',
        selectedDayEvents: [],
        openDetail(ev) {
            this.selectedEvent = ev;
            this.detailModalOpen = true;
        },
        openDayList(label, events) {
            this.selectedDayLabel = label;
            this.selectedDayEvents = events || [];
            this.dayModalOpen = true;
        }
    };
}
</script>
@endsection
