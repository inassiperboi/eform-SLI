@extends('layouts.app', ['breadcrumb' => 'Audit Trail & Kepatuhan'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-slate-200 text-slate-800">
                    Audit Compliance
                </span>
                <span class="text-xs text-slate-400">Jejak Digital & Kepatuhan Sistem</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Audit Trail & Log Aktivitas Sistem</h1>
            <p class="text-xs text-slate-500 mt-1">Seluruh aksi penting (login, pembuatan draft, submit, persetujuan, penolakan, void, dan download PDF) tercatat permanen dengan timestamp waktu (WIB) dan alamat IP.</p>
        </div>
    </div>

    <!-- Search & Filter Card -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('admin.audit.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 text-xs">
            <div class="sm:col-span-3">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari user, NIP, no. dokumen, atau catatan..." 
                       class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <div class="sm:col-span-3">
                <select name="action" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono">
                    <option value="">-- Semua Jenis Aksi --</option>
                    @foreach($actionTypes as $act)
                        <option value="{{ $act }}" {{ $action === $act ? 'selected' : '' }}>{{ $act }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-4 flex items-center space-x-2">
                <div class="relative flex items-center flex-1 min-w-0" data-dmy-picker>
                    <input type="text"
                           data-dmy-display
                           value="{{ $dateFrom ?? '' }}"
                           placeholder="dd/mm/yyyy"
                           inputmode="numeric"
                           maxlength="10"
                           autocomplete="off"
                           title="Dari Tanggal (dd/mm/yyyy)"
                           class="w-full pl-3 pr-8 py-2 text-xs font-mono bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <input type="hidden" name="date_from" data-dmy-value value="{{ $dateFromIso ?? '' }}">
                    <div class="absolute inset-y-0 right-0 flex items-center pr-1.5">
                        <button type="button" tabindex="-1" data-dmy-trigger title="Pilih tanggal (dd/mm/yyyy)"
                                class="relative p-1 text-slate-400 hover:text-[#007c36] rounded transition">
                            <svg class="w-4 h-4 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                            </svg>
                            <input type="date" data-dmy-native value="{{ $dateFromIso ?? '' }}" tabindex="-1" aria-label="Dari Tanggal"
                                   class="absolute inset-0 w-full h-full opacity-0 pointer-events-none">
                        </button>
                    </div>
                </div>
                <span class="text-slate-400 font-bold">-</span>
                <div class="relative flex items-center flex-1 min-w-0" data-dmy-picker>
                    <input type="text"
                           data-dmy-display
                           value="{{ $dateTo ?? '' }}"
                           placeholder="dd/mm/yyyy"
                           inputmode="numeric"
                           maxlength="10"
                           autocomplete="off"
                           title="Sampai Tanggal (dd/mm/yyyy)"
                           class="w-full pl-3 pr-8 py-2 text-xs font-mono bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <input type="hidden" name="date_to" data-dmy-value value="{{ $dateToIso ?? '' }}">
                    <div class="absolute inset-y-0 right-0 flex items-center pr-1.5">
                        <button type="button" tabindex="-1" data-dmy-trigger title="Pilih tanggal (dd/mm/yyyy)"
                                class="relative p-1 text-slate-400 hover:text-[#007c36] rounded transition">
                            <svg class="w-4 h-4 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                            </svg>
                            <input type="date" data-dmy-native value="{{ $dateToIso ?? '' }}" tabindex="-1" aria-label="Sampai Tanggal"
                                   class="absolute inset-0 w-full h-full opacity-0 pointer-events-none">
                        </button>
                    </div>
                </div>
            </div>
            <div class="sm:col-span-2 flex items-center space-x-2">
                <button type="submit" class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-xl">
                    Filter
                </button>
                @if($search || $action || $dateFrom || $dateTo)
                    <a href="{{ route('admin.audit.index') }}" class="px-3 py-2 bg-[#f7f5ef] text-slate-600 font-semibold rounded-xl">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Audit Logs Table -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="py-3.5 px-4">Waktu (WIB)</th>
                        <th class="py-3.5 px-4">Pegawai / User</th>
                        <th class="py-3.5 px-4">Aktivitas</th>
                        <th class="py-3.5 px-4">No. Dokumen</th>
                        <th class="py-3.5 px-4">Keterangan Aktivitas</th>
                        <th class="py-3.5 px-4">IP & Browser</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($auditLogs as $log)
                    <tr class="hover:bg-slate-50/70 transition">
                        <td class="py-3 px-4 font-mono text-[11px] text-slate-600 whitespace-nowrap">
                            <div class="font-bold text-slate-800">{{ $log->created_at->format('d/m/Y') }}</div>
                            <div class="text-[10px] text-blue-700">{{ $log->created_at->format('H:i:s') }} WIB</div>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            <div class="font-bold text-slate-900">{{ $log->user_name }}</div>
                            <div class="text-[10px] text-slate-400 font-mono">{{ $log->user_nip }}</div>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            @php
                                $badgeColor = match($log->action) {
                                    'SUBMIT_DOCUMENT' => 'bg-blue-100 text-blue-800 border-blue-200',
                                    'APPROVE_DOCUMENT' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                    'REJECT_DOCUMENT' => 'bg-rose-100 text-rose-800 border-rose-200',
                                    'DELETE_DOCUMENT', 'DELETE_DRAFT' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'VOID_DOCUMENT' => 'bg-zinc-200 text-zinc-800 border-zinc-300',
                                    'DOWNLOAD_PDF' => 'bg-teal-100 text-teal-800 border-teal-200',
                                    'LOGIN' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                                    default => 'bg-[#f7f5ef] text-slate-700 border-slate-200'
                                };
                            @endphp
                            <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold border {{ $badgeColor }}">
                                {{ $log->action }}
                            </span>
                        </td>
                        <td class="py-3 px-4 font-mono font-bold text-slate-800 whitespace-nowrap">
                            {{ $log->document_number ?: '-' }}
                        </td>
                        <td class="py-3 px-4 text-slate-700 max-w-md">
                            {{ $log->notes ?: '-' }}
                        </td>
                        <td class="py-3 px-4 font-mono text-[10px] text-slate-400 whitespace-nowrap">
                            <div>{{ $log->ip_address }}</div>
                            <div class="truncate max-w-xs">{{ substr($log->user_agent, 0, 45) }}...</div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="p-8 text-center text-slate-400">
                            Tidak ada jejak audit trail yang cocok dengan filter.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="px-4 py-3 border-t border-slate-200">
            {{ $auditLogs->links() }}
        </div>
    </div>

</div>
@endsection
