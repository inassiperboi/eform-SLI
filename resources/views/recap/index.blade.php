@extends('layouts.app', ['breadcrumb' => 'Rekap Pengajuan Pegawai (Folder)'])

@section('content')
@php
    $filterQuery = array_filter([
        'date_from' => $filters['date_from'],
        'date_to' => $filters['date_to'],
        'status' => $filters['status'],
        'form_type_id' => $filters['form_type_id'],
    ], static fn ($v): bool => $v !== '');
@endphp

<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-100 text-amber-800 border border-amber-200">
                    Folder Explorer Pegawai
                </span>
                <span class="text-xs text-slate-400">Rekap Pengajuan Digital</span>
            </div>
            <h1 class="text-xl font-bold text-slate-900 mt-1">Rekap Pengajuan per Pegawai</h1>
            <p class="text-xs text-slate-500 mt-0.5">Klik folder pegawai untuk melihat seluruh riwayat pengajuan (Cuti, Izin, Perjalanan Dinas, Lembur, dll.) sesuai filter kurun waktu, status, dan jenis pengajuan.</p>
        </div>

        <div class="flex items-center gap-2 text-xs">
            <div class="px-3.5 py-2 bg-white border border-slate-200 rounded-xl shadow-2xs">
                <span class="text-slate-400">Folder Pegawai:</span>
                <strong class="text-slate-900 ml-1">{{ $folders->count() }}</strong>
            </div>
            <div class="px-3.5 py-2 bg-emerald-50 border border-emerald-200 rounded-xl shadow-2xs">
                <span class="text-emerald-700">Total Dokumen Cocok:</span>
                <strong class="text-emerald-900 ml-1">{{ $totalMatchedDocuments }}</strong>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('recap.index') }}" class="bg-white rounded-2xl p-5 border border-slate-200 shadow-xs space-y-4 text-xs">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-3">
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Cari Pegawai / NIP</label>
                <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Nama atau NIP..."
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Divisi</label>
                <select name="division_id" class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <option value="">Semua Divisi</option>
                    @foreach($divisions as $div)
                        <option value="{{ $div->id }}" @selected((string) $filters['division_id'] === (string) $div->id)>{{ $div->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Jenis Pengajuan</label>
                <select name="form_type_id" class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <option value="">Semua Jenis Formulir</option>
                    @foreach($formTypes as $ft)
                        <option value="{{ $ft->id }}" @selected((string) $filters['form_type_id'] === (string) $ft->id)>{{ $ft->code }} &mdash; {{ $ft->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Status Pengajuan</label>
                <select name="status" class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <option value="">Semua Status</option>
                    @foreach($statusOptions as $val => $label)
                        <option value="{{ $val }}" @selected($filters['status'] === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Kurun Waktu (Dari)</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Kurun Waktu (Sampai)</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}"
                       class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
            <div class="flex flex-wrap items-center gap-3">
                <label class="inline-flex items-center gap-2 cursor-pointer text-slate-600 font-medium">
                    <input type="checkbox" name="only_with_submissions" value="1" @checked($onlyWithSubmissions) class="rounded border-slate-300 text-[#007c36]">
                    <span>Hanya tampilkan folder yang memiliki pengajuan cocok filter</span>
                </label>
                <div class="flex items-center gap-1.5 text-[11px]">
                    <span class="text-slate-400">Cepat:</span>
                    <a href="{{ route('recap.index', array_merge(request()->except(['date_from', 'date_to']), ['date_from' => now()->startOfMonth()->toDateString(), 'date_to' => now()->endOfMonth()->toDateString()])) }}"
                       class="px-2 py-0.5 bg-slate-100 hover:bg-emerald-100 text-slate-700 rounded-lg font-semibold">Bulan Ini</a>
                    <a href="{{ route('recap.index', array_merge(request()->except(['date_from', 'date_to']), ['date_from' => now()->startOfYear()->toDateString(), 'date_to' => now()->endOfYear()->toDateString()])) }}"
                       class="px-2 py-0.5 bg-slate-100 hover:bg-emerald-100 text-slate-700 rounded-lg font-semibold">Tahun Ini</a>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('recap.index') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl transition">Reset Filter</a>
                <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs transition">
                    Terapkan Filter
                </button>
            </div>
        </div>
    </form>

    <!-- Employee Folder Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        @forelse($folders as $folder)
            @php
                /** @var \App\Models\User $emp */
                $emp = $folder['employee'];
                $stat = $folder['stats'];
                $folderUrl = route('recap.show', array_merge(['employee' => $emp->id], $filterQuery));
            @endphp
            <a href="{{ $folderUrl }}"
               class="group bg-white rounded-2xl p-4 border border-slate-200 shadow-2xs hover:border-[#007c36] hover:shadow-md transition flex flex-col justify-between">
                <div>
                    <!-- Folder Icon & Total Badge -->
                    <div class="flex items-start justify-between gap-2 mb-3">
                        <div class="flex items-center space-x-3 min-w-0">
                            <div class="w-11 h-11 rounded-xl {{ $stat['total'] > 0 ? 'bg-amber-100 text-amber-600' : 'bg-slate-100 text-slate-400' }} flex items-center justify-center flex-shrink-0 group-hover:bg-amber-200/80 transition">
                                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M10 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2h-8l-2-2z"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm font-bold text-slate-900 truncate group-hover:text-[#007c36] transition" title="{{ $emp->name }}">{{ $emp->name }}</h3>
                                <div class="text-[11px] font-mono text-slate-500 truncate">{{ $emp->employee_id ?: '-' }}</div>
                            </div>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold flex-shrink-0 {{ $stat['total'] > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">
                            {{ $stat['total'] }} Dok
                        </span>
                    </div>

                    <div class="text-[11px] text-slate-500 truncate mb-3">
                        {{ $emp->division?->name ?? '-' }} &bull; {{ $emp->position?->name ?? 'Pegawai' }}
                    </div>

                    <!-- Mini breakdown by Form Type -->
                    @if(!empty($stat['by_form']))
                        <div class="flex flex-wrap gap-1 mb-3">
                            @foreach($stat['by_form'] as $code => $cnt)
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px] font-bold">
                                    {{ $code }}: {{ $cnt }}
                                </span>
                            @endforeach
                        </div>
                    @else
                        <div class="text-[11px] text-slate-400 italic mb-3">Tidak ada pengajuan sesuai filter</div>
                    @endif
                </div>

                <!-- Status Mini Summary Footer -->
                <div class="pt-2.5 border-t border-slate-100 flex items-center justify-between text-[10px] font-bold">
                    <div class="flex items-center gap-2">
                        @if($stat['approved'] > 0)
                            <span class="text-emerald-700">{{ $stat['approved'] }} Selesai</span>
                        @endif
                        @if($stat['pending'] > 0)
                            <span class="text-amber-700">{{ $stat['pending'] }} Proses</span>
                        @endif
                        @if($stat['rejected'] > 0)
                            <span class="text-rose-700">{{ $stat['rejected'] }} Ditolak</span>
                        @endif
                        @if($stat['total'] === 0)
                            <span class="text-slate-400">Folder Kosong</span>
                        @endif
                    </div>
                    <span class="text-[#007c36] opacity-0 group-hover:opacity-100 transition">Buka Folder &rarr;</span>
                </div>
            </a>
        @empty
            <div class="col-span-full bg-white rounded-2xl p-10 border border-dashed border-slate-300 text-center text-xs text-slate-400">
                Tidak ada folder pegawai yang sesuai dengan kriteria filter saat ini.
            </div>
        @endforelse
    </div>
</div>
@endsection
