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
            <div class="sm:col-span-4">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari user, NIP, no. dokumen, atau catatan..." 
                       class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
            </div>
            <div class="sm:col-span-3">
                <select name="action" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono">
                    <option value="">-- Semua Jenis Aksi --</option>
                    @foreach($actionTypes as $act)
                        <option value="{{ $act }}" {{ $action === $act ? 'selected' : '' }}>{{ $act }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-3 flex items-center space-x-2">
                <input type="date" name="date_from" value="{{ $dateFrom }}" class="w-full px-2 py-2 bg-slate-50 border border-slate-300 rounded-xl" title="Dari Tanggal">
                <span class="text-slate-400 font-bold">-</span>
                <input type="date" name="date_to" value="{{ $dateTo }}" class="w-full px-2 py-2 bg-slate-50 border border-slate-300 rounded-xl" title="Sampai Tanggal">
            </div>
            <div class="sm:col-span-2 flex items-center space-x-2">
                <button type="submit" class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-xl">
                    Filter
                </button>
                @if($search || $action || $dateFrom || $dateTo)
                    <a href="{{ route('admin.audit.index') }}" class="px-3 py-2 bg-slate-100 text-slate-600 font-semibold rounded-xl">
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
                                    default => 'bg-slate-100 text-slate-700 border-slate-200'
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
