@extends('layouts.app', ['breadcrumb' => 'Penerimaan Konfirmasi Dokumen HC'])

@section('content')
<div class="space-y-6" x-data="hcConfirmationManager()">

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-amber-100 text-amber-800">
                    Human Capital Management
                </span>
                <span class="text-xs text-slate-400">Verifikasi Dokumen Final & Lampiran</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Penerimaan & Pemeriksaan Dokumen Selesai (HC)</h1>
            <p class="text-xs text-slate-500 mt-1">
                Daftar dokumen yang telah disetujui lengkap oleh para pejabat verifier dan dikonfirmasikan oleh pegawai ke Tim Human Capital beserta seluruh berkas lampirannya.
            </p>
        </div>
    </div>

    <!-- Quick Stats Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Total Dokumen Masuk</span>
                <span class="p-2 rounded-xl bg-blue-50 text-blue-600">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900 mt-2">{{ number_format($stats['total_received']) }}</div>
            <p class="text-[11px] text-slate-400 mt-0.5">Dikonfirmasi oleh pegawai</p>
        </div>

        <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Menunggu Pengecekan</span>
                <span class="p-2 rounded-xl bg-amber-50 text-amber-600">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-amber-600 mt-2">{{ number_format($stats['total_pending']) }}</div>
            <p class="text-[11px] text-slate-400 mt-0.5">Perlu diperiksa Tim HC</p>
        </div>

        <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Selesai Diperiksa</span>
                <span class="p-2 rounded-xl bg-emerald-50 text-emerald-600">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-2">{{ number_format($stats['total_verified']) }}</div>
            <p class="text-[11px] text-slate-400 mt-0.5">Diverifikasi & diarsipkan HC</p>
        </div>

        <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500">Total Berkas Lampiran</span>
                <span class="p-2 rounded-xl bg-purple-50 text-purple-600">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                </span>
            </div>
            <div class="text-2xl font-black text-purple-700 mt-2">{{ number_format($stats['total_attachments']) }}</div>
            <p class="text-[11px] text-slate-400 mt-0.5">Lampiran otomatis terhubung</p>
        </div>
    </div>

    <!-- Search & Date Filter Bar -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('hc.confirmations.index') }}" class="space-y-3 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                <!-- Search bar -->
                <div class="sm:col-span-5">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Pencarian</label>
                    <input type="text" name="search" value="{{ request('search') }}" 
                           placeholder="Cari No. Dokumen, judul, nama pegawai, NIP..." 
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <!-- Form Type Filter -->
                <div class="sm:col-span-3">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Jenis Formulir</label>
                    <select name="form_type_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="">-- Semua Jenis Formulir --</option>
                        @foreach($formTypes as $ft)
                            <option value="{{ $ft->id }}" {{ request('form_type_id') == $ft->id ? 'selected' : '' }}>
                                {{ $ft->code }} - {{ $ft->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- Status Filter -->
                <div class="sm:col-span-2">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Status Pemeriksaan</label>
                    <select name="status" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="">-- Semua Status --</option>
                        <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Menunggu Pengecekan</option>
                        <option value="verified" {{ request('status') === 'verified' ? 'selected' : '' }}>Selesai Diperiksa</option>
                        <option value="needs_revision" {{ request('status') === 'needs_revision' ? 'selected' : '' }}>Perlu Revisi</option>
                    </select>
                </div>

                <!-- Action Button -->
                <div class="sm:col-span-2 flex items-end space-x-2">
                    <button type="submit" class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-xl transition">
                        Terapkan
                    </button>
                    @if(request()->hasAny(['search', 'form_type_id', 'status', 'start_date', 'end_date', 'month', 'year']))
                        <a href="{{ route('hc.confirmations.index') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 font-semibold rounded-xl transition">
                            Reset
                        </a>
                    @endif
                </div>
            </div>

            <!-- Date Range & Period Filter -->
            <div class="pt-2 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-12 gap-3 items-center">
                <div class="sm:col-span-3">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Tanggal Mulai (dd/mm/yyyy)</label>
                    <input type="text" name="start_date" value="{{ request('start_date') }}" 
                           placeholder="dd/mm/yyyy (cth: 01/11/2026)"
                           class="w-full px-3.5 py-1.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-mono">
                </div>

                <div class="sm:col-span-3">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Tanggal Sampai (dd/mm/yyyy)</label>
                    <input type="text" name="end_date" value="{{ request('end_date') }}" 
                           placeholder="dd/mm/yyyy (cth: 30/11/2026)"
                           class="w-full px-3.5 py-1.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-mono">
                </div>

                <div class="sm:col-span-3">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Filter Bulan Cepat</label>
                    <select name="month" class="w-full px-3 py-1.5 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="">-- Pilih Bulan --</option>
                        @foreach([1=>'Januari', 2=>'Februari', 3=>'Maret', 4=>'April', 5=>'Mei', 6=>'Juni', 7=>'Juli', 8=>'Agustus', 9=>'September', 10=>'Oktober', 11=>'November', 12=>'Desember'] as $mNum => $mName)
                            <option value="{{ $mNum }}" {{ request('month') == $mNum ? 'selected' : '' }}>{{ $mName }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-3">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Filter Tahun</label>
                    <select name="year" class="w-full px-3 py-1.5 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="">-- Semua Tahun --</option>
                        @foreach(range(date('Y') - 2, date('Y') + 2) as $y)
                            <option value="{{ $y }}" {{ request('year') == $y ? 'selected' : '' }}>Tahun {{ $y }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </form>
    </div>

    <!-- Document Folders per Form Type -->
    @if($folderGroups->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-12 text-center text-xs text-slate-400">
            <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            </div>
            <div class="text-sm font-semibold text-slate-700">Belum ada dokumen masuk HC</div>
            <p class="mt-1">Tidak ada dokumen yang sesuai dengan filter atau belum ada dokumen selesai yang dikirim ke HC.</p>
        </div>
    @else
        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600 flex items-center gap-2">
                    <span>Folder Dokumen Masuk HC ({{ $folderGroups->count() }} Jenis)</span>
                    @if($stats['total_pending'] > 0)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black bg-rose-500 text-white animate-pulse">
                            <span class="w-1.5 h-1.5 rounded-full bg-white"></span>
                            {{ $stats['total_pending'] }} Belum Diperiksa
                        </span>
                    @endif
                </h2>
                @if($showTable)
                    <a href="{{ route('hc.confirmations.index') }}"
                       class="inline-flex items-center gap-1 px-3 py-1 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 rounded-xl text-[11px] font-bold shadow-2xs transition">
                        <span>&larr; Tutup Folder</span>
                    </a>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                @foreach($folderGroups as $folder)
                    @php
                        $isSelected = $selectedFormTypeId === $folder['form_type_id'];
                        $hasPending = $folder['pending_count'] > 0;
                        $keepParams = array_filter([
                            'search' => request('search'),
                            'status' => request('status'),
                            'start_date' => request('start_date'),
                            'end_date' => request('end_date'),
                            'month' => request('month'),
                            'year' => request('year'),
                        ], static fn ($v): bool => $v !== null && $v !== '');
                        $folderUrl = $isSelected
                            ? route('hc.confirmations.index', $keepParams)
                            : route('hc.confirmations.index', array_merge($keepParams, ['form_type_id' => $folder['form_type_id']]));
                    @endphp
                    <a href="{{ $folderUrl }}"
                       class="group relative bg-white rounded-2xl p-4 border transition flex flex-col justify-between {{ $isSelected ? 'border-[#007c36] ring-2 ring-[#007c36]/20 shadow-md bg-emerald-50/30' : ($hasPending ? 'border-amber-300 shadow-xs hover:border-[#007c36] hover:shadow-md' : 'border-slate-200 shadow-2xs hover:border-[#007c36] hover:shadow-md') }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center space-x-3 min-w-0">
                                <div class="w-11 h-11 rounded-xl flex items-center justify-center flex-shrink-0 transition {{ $isSelected ? 'bg-[#007c36] text-white' : ($hasPending ? 'bg-amber-100 text-amber-600 group-hover:bg-amber-200/80' : 'bg-emerald-100 text-emerald-700') }}">
                                    <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M10 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2h-8l-2-2z"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <span class="inline-block px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-[#f7f5ef] text-slate-700 border border-slate-200 mb-1">
                                        {{ $folder['code'] }}
                                    </span>
                                    <h3 class="text-xs font-extrabold text-slate-900 line-clamp-2 group-hover:text-[#007c36] transition" title="{{ $folder['name'] }}">
                                        {{ $folder['name'] }}
                                    </h3>
                                </div>
                            </div>

                            @if($hasPending)
                                <span class="relative inline-flex items-center justify-center min-w-[2.1rem] h-8 px-2.5 rounded-full text-xs font-black flex-shrink-0 bg-rose-500 text-white shadow-sm animate-pulse"
                                      title="{{ $folder['pending_count'] }} dokumen belum diperiksa HC">
                                    <span class="animate-ping absolute -top-0.5 -right-0.5 h-3 w-3 rounded-full bg-rose-400 opacity-75"></span>
                                    <span class="relative inline-flex h-2 w-2 rounded-full bg-amber-300 mr-1"></span>
                                    <span>{{ $folder['pending_count'] }}</span>
                                </span>
                            @else
                                <span class="min-w-[2rem] h-8 px-2.5 rounded-full flex items-center justify-center text-xs font-black flex-shrink-0 bg-emerald-100 text-emerald-800 border border-emerald-200"
                                      title="Semua dokumen ({{ $folder['total_count'] }}) sudah diperiksa">
                                    {{ $folder['total_count'] }}
                                </span>
                            @endif
                        </div>

                        <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                            <span class="{{ $hasPending ? 'text-rose-600 font-bold' : 'text-slate-500' }}">
                                @if($hasPending)
                                    {{ $folder['pending_count'] }} belum diperiksa &bull; {{ $folder['total_count'] }} total
                                @else
                                    Semua selesai ({{ $folder['total_count'] }})
                                @endif
                            </span>
                            <span class="font-bold {{ $isSelected ? 'text-[#007c36]' : 'text-slate-600 group-hover:text-[#007c36]' }}">
                                {{ $isSelected ? 'Terbuka ✓' : 'Buka Folder →' }}
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if($showTable)
    @php
        $selectedFolder = $selectedFormTypeId
            ? $folderGroups->firstWhere('form_type_id', $selectedFormTypeId)
            : null;
    @endphp
    <!-- Confirmations Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-4 py-3 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2 font-bold text-slate-800">
                @if($selectedFolder)
                    <span class="px-2 py-0.5 rounded bg-[#007c36] text-white text-[10px] font-mono">{{ $selectedFolder['code'] }}</span>
                    <span>Isi Folder HC: {{ $selectedFolder['name'] }}</span>
                    @if($selectedFolder['pending_count'] > 0)
                        <span class="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black animate-pulse">{{ $selectedFolder['pending_count'] }} Belum Diperiksa</span>
                    @else
                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-black">{{ $selectedFolder['total_count'] }} Dokumen</span>
                    @endif
                @else
                    <span>Hasil Filter Pemeriksaan Dokumen HC</span>
                    <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-800 text-[10px] font-black">{{ $confirmations->total() }}</span>
                @endif
            </div>
            <a href="{{ route('hc.confirmations.index') }}" class="text-[11px] font-bold text-[#007c36] hover:underline">
                &larr; Kembali ke Semua Folder
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200 text-slate-500 uppercase tracking-wider text-[10px]">
                        <th class="p-3">Waktu Masuk (WIB)</th>
                        <th class="p-3">Tanggal Permintaan</th>
                        <th class="p-3">Dokumen & Formulir</th>
                        <th class="p-3">Pegawai Pemohon</th>
                        <th class="p-3 text-center">Berkas Lampiran</th>
                        <th class="p-3 text-center">Dokumen PDF Resmi</th>
                        <th class="p-3">Status & Catatan HC</th>
                        <th class="p-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($confirmations as $c)
                        @php
                            $sub = $c->submission;
                            $attachments = $sub ? $sub->attachments : collect();
                            $reqDateMeta = $sub ? $sub->getRequestedDateMeta() : ['label' => null, 'date' => '-', 'note' => null];
                        @endphp
                        <tr class="hover:bg-slate-50/60 transition">
                            <td class="p-3 whitespace-nowrap text-slate-500 font-mono text-[11px]">
                                {{ $c->sent_at ? $c->sent_at->format('d/m/Y H:i') : '-' }} WIB
                            </td>
                            <td class="p-3 whitespace-nowrap">
                                @if(!empty($reqDateMeta['label']))
                                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ $reqDateMeta['label'] }}</div>
                                @endif
                                <div class="font-bold text-slate-800 font-mono text-[11px]">{{ $reqDateMeta['date'] }}</div>
                                @if(!empty($reqDateMeta['note']))
                                    <div class="text-[10px] font-semibold text-[#007c36]">{{ $reqDateMeta['note'] }}</div>
                                @endif
                            </td>
                            <td class="p-3">
                                <div class="font-bold text-slate-900">{{ $sub?->document_number ?: '-' }}</div>
                                <div class="text-[11px] font-medium text-slate-600 line-clamp-1">{{ $sub?->title ?: '-' }}</div>
                                <div class="text-[10px] text-emerald-700 font-semibold mt-0.5">
                                    {{ $sub?->formType?->name ?: '-' }} ({{ $sub?->formType?->code ?: '-' }})
                                </div>
                            </td>
                            <td class="p-3">
                                <div class="font-bold text-slate-900">{{ $sub?->submitter_name ?: $sub?->user?->name ?: '-' }}</div>
                                <div class="text-[11px] text-slate-400">NIP: {{ $sub?->submitter_employee_id ?: $sub?->user?->employee_id ?: '-' }}</div>
                                <div class="text-[10px] text-slate-500 mt-0.5">{{ $sub?->submitter_division_name ?: $sub?->user?->division?->name ?: '-' }}</div>
                            </td>
                            <td class="p-3 text-center">
                                @if($attachments->isNotEmpty())
                                    <div class="inline-flex flex-col items-center">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-100 text-purple-800 border border-purple-200">
                                            {{ $attachments->count() }} Berkas
                                        </span>
                                        <div class="text-[10px] text-slate-500 mt-1 max-w-[140px] truncate" title="{{ $attachments->pluck('file_name')->implode(', ') }}">
                                            {{ $attachments->pluck('file_name')->first() }}
                                            @if($attachments->count() > 1)
                                                +{{ $attachments->count() - 1 }} lainnya
                                            @endif
                                        </div>
                                    </div>
                                @else
                                    <span class="text-slate-400 text-[11px]">Tidak ada</span>
                                @endif
                            </td>
                            <td class="p-3 text-center whitespace-nowrap">
                                @if($sub)
                                    <div class="flex items-center justify-center space-x-1">
                                        <a href="{{ route('submissions.pdf-stream', $sub->id) }}" target="_blank"
                                           class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-lg text-[11px] transition" title="Lihat PDF di browser">
                                            Preview
                                        </a>
                                        <a href="{{ route('submissions.pdf', $sub->id) }}"
                                           class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-semibold rounded-lg text-[11px] transition" title="Download PDF Resmi">
                                            Unduh
                                        </a>
                                    </div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="p-3">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $c->getStatusBadgeClass() }}">
                                    {{ $c->getStatusLabel() }}
                                </span>
                                @if($c->hc_notes)
                                    <div class="text-[11px] text-slate-600 mt-1 italic line-clamp-2">
                                        "{{ $c->hc_notes }}"
                                    </div>
                                    <div class="text-[9px] text-slate-400 mt-0.5">
                                        Oleh: {{ $c->checkedBy?->name ?: 'HC' }} ({{ $c->checked_at ? $c->checked_at->format('d/m/Y H:i') : '' }})
                                    </div>
                                @endif
                                @if($c->sender_notes && !$c->hc_notes)
                                    <div class="text-[10px] text-slate-400 mt-1 line-clamp-1" title="{{ $c->sender_notes }}">
                                        Catatan Pemohon: {{ $c->sender_notes }}
                                    </div>
                                @endif
                            </td>
                            <td class="p-3 text-right">
                                <button type="button" 
                                        @click="openReviewModal({{ json_encode([
                                            'id' => $c->id,
                                            'document_number' => $sub?->document_number,
                                            'title' => $sub?->title,
                                            'submitter_name' => $sub?->submitter_name ?: $sub?->user?->name ?: '-',
                                            'sent_at' => $c->sent_at ? $c->sent_at->format('d/m/Y H:i') . ' WIB' : '-',
                                            'requested_date' => $reqDateMeta['date'] . (!empty($reqDateMeta['note']) ? ' (' . $reqDateMeta['note'] . ')' : ''),
                                            'requested_date_label' => $reqDateMeta['label'] ?? 'Tanggal Permintaan',
                                            'sender_notes' => $c->sender_notes ?: '-',
                                            'status' => $c->status,
                                            'hc_notes' => $c->hc_notes ?: '',
                                            'pdf_stream_url' => $sub ? route('submissions.pdf-stream', $sub->id) : '#',
                                            'pdf_download_url' => $sub ? route('submissions.pdf', $sub->id) : '#',
                                            'attachments' => $attachments->map(fn($a) => [
                                                'name' => $a->file_name,
                                                'size' => number_format($a->file_size / 1024, 1) . ' KB',
                                                'download_url' => route('submissions.attachments.download', [$sub->id, $a->id]),
                                                'preview_url' => route('submissions.attachments.preview', [$sub->id, $a->id]),
                                            ])->values(),
                                        ]) }})"
                                        class="px-3 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition">
                                    Periksa Dokumen
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-8 text-center text-slate-400">
                                Tidak ada konfirmasi dokumen yang sesuai dengan filter pencarian.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($confirmations->hasPages())
            <div class="p-4 border-t border-slate-100">
                {{ $confirmations->links() }}
            </div>
        @endif
    </div>
    @endif

    <!-- Review Modal for HC -->
    <div x-show="showModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-slate-900/60 transition-opacity" @click="showModal = false"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full border border-slate-200">
                <form :action="'{{ url('hc/confirmations') }}/' + activeDoc.id + '/review'" method="POST">
                    @csrf

                    <div class="p-6 space-y-4">
                        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                            <div>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-amber-100 text-amber-800">Verifikasi HC</span>
                                <h3 class="text-base font-black text-slate-900 mt-1" x-text="'Pemeriksaan Dokumen #' + (activeDoc.document_number || '')"></h3>
                                <p class="text-xs text-slate-500" x-text="activeDoc.title"></p>
                            </div>
                            <button type="button" @click="showModal = false" class="text-slate-400 hover:text-slate-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </button>
                        </div>

                        <!-- Document Details & Sender Info -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3 bg-slate-50 rounded-xl text-xs">
                            <div>
                                <div class="text-[10px] text-slate-400 uppercase font-bold">Pegawai Pemohon</div>
                                <div class="font-bold text-slate-900" x-text="activeDoc.submitter_name"></div>
                            </div>
                            <div>
                                <div class="text-[10px] text-slate-400 uppercase font-bold" x-text="activeDoc.requested_date_label || 'Tanggal Permintaan'"></div>
                                <div class="font-bold text-[#007c36] font-mono" x-text="activeDoc.requested_date || '-'"></div>
                            </div>
                            <div>
                                <div class="text-[10px] text-slate-400 uppercase font-bold">Waktu Konfirmasi Masuk</div>
                                <div class="font-semibold text-slate-700" x-text="activeDoc.sent_at"></div>
                            </div>
                            <div class="col-span-full" x-show="activeDoc.sender_notes && activeDoc.sender_notes !== '-'">
                                <div class="text-[10px] text-slate-400 uppercase font-bold">Catatan dari Pemohon</div>
                                <div class="text-slate-800 italic" x-text="activeDoc.sender_notes"></div>
                            </div>
                        </div>

                        <!-- PDF & Signed Document Access -->
                        <div class="p-3 bg-emerald-50/60 border border-emerald-200/60 rounded-xl flex items-center justify-between">
                            <div class="flex items-center space-x-2">
                                <svg class="w-5 h-5 text-emerald-700 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                <div>
                                    <div class="text-xs font-bold text-emerald-900">Dokumen PDF Resmi Bertanda Tangan Lengkap</div>
                                    <div class="text-[10px] text-emerald-700">Telah diverifikasi sah oleh seluruh pejabat yang bersangkutan</div>
                                </div>
                            </div>
                            <div class="flex items-center space-x-2">
                                <a :href="activeDoc.pdf_stream_url" target="_blank"
                                   class="px-3 py-1.5 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-lg text-xs transition">
                                    Preview PDF
                                </a>
                                <a :href="activeDoc.pdf_download_url"
                                   class="px-3 py-1.5 bg-white border border-emerald-300 text-emerald-800 hover:bg-emerald-50 font-bold rounded-lg text-xs transition">
                                    Unduh PDF
                                </a>
                            </div>
                        </div>

                        <!-- Attached Documents List -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-bold text-slate-700 uppercase tracking-wider">
                                    Berkas Lampiran Dokumen
                                </label>
                                <span class="text-[11px] font-semibold text-purple-700" x-text="activeDoc.attachments ? activeDoc.attachments.length + ' Berkas Terlampir' : '0 Berkas'"></span>
                            </div>

                            <template x-if="activeDoc.attachments && activeDoc.attachments.length > 0">
                                <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden max-h-40 overflow-y-auto">
                                    <template x-for="(att, idx) in activeDoc.attachments" :key="idx">
                                        <div class="p-2.5 bg-white hover:bg-slate-50 flex items-center justify-between text-xs transition">
                                            <div class="flex items-center space-x-2 min-w-0 pr-2">
                                                <svg class="w-4 h-4 text-purple-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                                <div class="truncate">
                                                    <div class="font-semibold text-slate-800 truncate" x-text="att.name"></div>
                                                    <div class="text-[10px] text-slate-400" x-text="att.size"></div>
                                                </div>
                                            </div>
                                            <div class="flex items-center space-x-1.5 flex-shrink-0">
                                                <a :href="att.preview_url" target="_blank" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded text-[11px]">
                                                    Lihat
                                                </a>
                                                <a :href="att.download_url" class="px-2 py-1 bg-purple-50 hover:bg-purple-100 text-purple-700 font-semibold rounded text-[11px]">
                                                    Unduh
                                                </a>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <template x-if="!activeDoc.attachments || activeDoc.attachments.length === 0">
                                <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-400 text-center">
                                    Tidak ada file lampiran yang diunggah pada formulir ini.
                                </div>
                            </template>
                        </div>

                        <!-- Verification Action Form -->
                        <div class="pt-3 border-t border-slate-100 space-y-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Status Hasil Pemeriksaan HC *</label>
                                <select name="status" x-model="activeDoc.status" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold">
                                    <option value="verified">Diterima & Selesai Diperiksa (Lengkap & Sah)</option>
                                    <option value="needs_revision">Perlu Revisi / Konfirmasi Tambahan</option>
                                    <option value="pending">Menunggu Pengecekan</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Catatan Hasil Pemeriksaan HC</label>
                                <textarea name="hc_notes" x-model="activeDoc.hc_notes" rows="2"
                                          placeholder="Contoh: Berkas telah dicek lengkap, data cuti/lembur/biaya telah diverifikasi sesuai SOP HC..."
                                          class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold focus:bg-white focus:ring-2 focus:ring-[#007c36]"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="p-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end space-x-2">
                        <button type="button" @click="showModal = false" class="px-4 py-2 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold rounded-xl text-xs transition">
                            Tutup
                        </button>
                        <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition">
                            Simpan Hasil Pemeriksaan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

</div>

@push('scripts')
<script>
function hcConfirmationManager() {
    return {
        showModal: false,
        activeDoc: {},

        openReviewModal(doc) {
            this.activeDoc = doc;
            this.showModal = true;
        }
    };
}
</script>
@endpush
@endsection
