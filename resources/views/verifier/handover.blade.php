@extends('layouts.app', ['breadcrumb' => 'Persetujuan Pegawai Pengganti (Handover Cuti)'])

@section('content')
<div class="space-y-6">

    <!-- Top Banner / Header -->
    <div class="bg-gradient-to-r from-[#02240f] via-[#043919] to-[#007c36] text-white rounded-3xl p-6 sm:p-8 shadow-xl relative overflow-hidden border border-[#e8e2d5]/30">
        <div class="absolute -right-10 -bottom-10 w-48 h-48 bg-emerald-400/10 rounded-full blur-2xl pointer-events-none"></div>
        
        <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="inline-flex items-center px-3 py-1 rounded-full text-[11px] font-bold uppercase tracking-wider bg-white/15 text-[#d5c39e] border border-white/20 mb-2">
                    <svg class="w-3.5 h-3.5 mr-1.5 text-[#d5c39e]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                    <span>Handover & Delegasi Tugas</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight">Persetujuan Pegawai Pengganti Cuti</h1>
                <p class="text-xs sm:text-sm text-emerald-100/90 mt-1.5 max-w-2xl leading-relaxed">
                    Daftar permohonan cuti rekan kerja yang menunjuk Anda sebagai pegawai pengganti sementara untuk serah terima operasional tugas.
                </p>
            </div>

            <div class="flex items-center space-x-3 flex-shrink-0">
                <div class="px-4 py-3 rounded-2xl bg-white/10 backdrop-blur border border-white/20 text-center">
                    <span class="block text-2xl font-black text-amber-300 font-mono">{{ $pendingCount }}</span>
                    <span class="text-[10px] uppercase font-bold text-emerald-100">Menunggu Respon</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs & Search Filter -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <!-- Tabs -->
        <div class="flex items-center p-1.5 bg-[#f2eee3] rounded-2xl border border-[#ded8cb] space-x-1">
            <a href="{{ route('verifier.handover', ['tab' => 'pending']) }}"
               class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center space-x-2 {{ $tab !== 'history' ? 'bg-[#007c36] text-white shadow-sm' : 'text-slate-700 hover:text-slate-900' }}">
                <span>Perlu Persetujuan</span>
                @if($pendingCount > 0)
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $tab !== 'history' ? 'bg-amber-400 text-slate-900' : 'bg-[#007c36] text-white' }}">
                        {{ $pendingCount }}
                    </span>
                @endif
            </a>
            <a href="{{ route('verifier.handover', ['tab' => 'history']) }}"
               class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center space-x-2 {{ $tab === 'history' ? 'bg-[#007c36] text-white shadow-sm' : 'text-slate-700 hover:text-slate-900' }}">
                <span>Riwayat Handover</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $tab === 'history' ? 'bg-white/20 text-white' : 'bg-slate-300 text-slate-800' }}">
                    {{ $historyCount }}
                </span>
            </a>
        </div>

        <!-- Search Bar -->
        <form method="GET" action="{{ route('verifier.handover') }}" class="flex items-center space-x-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="relative">
                <input type="text" name="search" value="{{ $search }}" 
                       placeholder="Cari nomor cuti atau nama rekan..." 
                       class="w-64 sm:w-80 px-3.5 py-2 text-xs bg-white border border-[#ded8cb] rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl transition shadow-xs">
                Cari
            </button>
            @if($search)
                <a href="{{ route('verifier.handover', ['tab' => $tab]) }}" class="px-3 py-2 bg-[#f7f5ef] text-slate-600 text-xs font-semibold rounded-xl border border-slate-200">
                    Reset
                </a>
            @endif
        </form>
    </div>

    <!-- Table of Handovers -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        @if($handoverApprovals->isEmpty())
            <div class="p-12 text-center text-xs text-slate-400">
                <div class="w-14 h-14 rounded-2xl bg-[#f7f5ef] text-[#007c36] flex items-center justify-center mx-auto mb-3 border border-[#ded8cb]">
                    <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </div>
                <div class="text-sm font-bold text-slate-800">
                    {{ $tab === 'history' ? 'Belum ada riwayat handover selesai' : 'Tidak ada permohonan handover cuti yang menunggu persetujuan Anda' }}
                </div>
                <p class="mt-1 text-slate-500">
                    {{ $tab === 'history' ? 'Semua persetujuan sebagai pegawai pengganti yang telah Anda putuskan akan tampil di sini.' : 'Saat rekan kerja di divisi Anda mengajukan cuti dan menunjuk Anda, permohonan akan muncul di sini.' }}
                </p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#f7f5ef] text-slate-700 font-bold border-b border-slate-200 uppercase tracking-wider text-[10px]">
                        <tr>
                            <th class="py-3.5 px-4">No. Dokumen & Formulir</th>
                            <th class="py-3.5 px-4">Rekan Pengaju Cuti</th>
                            <th class="py-3.5 px-4">Periode Cuti</th>
                            <th class="py-3.5 px-4">Peran Anda (Tahapan)</th>
                            <th class="py-3.5 px-4">Status Respon</th>
                            <th class="py-3.5 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($handoverApprovals as $ha)
                        @php
                            $sub = $ha->submission;
                            $tglMulai = $sub->values->firstWhere('field_name', 'tanggal_mulai')?->value;
                            $tglSelesai = $sub->values->firstWhere('field_name', 'tanggal_selesai')?->value;
                            $jumlahHari = $sub->values->firstWhere('field_name', 'jumlah_hari')?->value;
                            $jenisCuti = $sub->values->firstWhere('field_name', 'jenis_cuti')?->value;
                        @endphp
                        <tr class="hover:bg-amber-50/40 transition">
                            <td class="py-3.5 px-4">
                                <a href="{{ route('verifier.review', ['submission' => $sub->id, 'from' => 'handover']) }}" 
                                   class="font-bold text-slate-900 font-mono hover:text-[#007c36] block">
                                    {{ $sub->document_number }}
                                </a>
                                <span class="inline-block mt-0.5 px-2 py-0.5 rounded text-[10px] font-bold bg-[#ded8cb]/40 text-slate-700">
                                    {{ $sub->formType->name }}
                                </span>
                            </td>

                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900 text-xs">{{ $sub->submitter_name }}</div>
                                <div class="text-[10px] text-slate-500 font-mono mt-0.5">
                                    {{ $sub->submitter_employee_id }} &bull; {{ $sub->submitter_position_name }}
                                </div>
                                <div class="text-[10px] text-emerald-800 font-semibold mt-0.5">
                                    {{ $sub->submitter_division_name }}
                                </div>
                            </td>

                            <td class="py-3.5 px-4">
                                @if($tglMulai && $tglSelesai)
                                    <div class="font-semibold text-slate-800 text-xs">
                                        {{ \App\Models\FormSubmission::formatDateDisplay($tglMulai) }} s/d {{ \App\Models\FormSubmission::formatDateDisplay($tglSelesai) }}
                                    </div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">
                                        Total: <span class="font-bold text-slate-800 font-mono">{{ $jumlahHari ?? '-' }} Hari Kerja</span>
                                        @if($jenisCuti)
                                            &bull; <span class="capitalize">{{ $jenisCuti }}</span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-slate-400 italic">Lihat detail dokumen</span>
                                @endif
                            </td>

                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-200 block w-max">
                                    {{ $ha->step_name }}
                                </span>
                                <span class="text-[10px] text-slate-400 mt-1 block">
                                    Tahap {{ $ha->step_order }} dari {{ $sub->total_steps }} alur approval
                                </span>
                            </td>

                            <td class="py-3.5 px-4">
                                @if($ha->status === 'approved')
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-100 text-[#007c36] border border-emerald-200">
                                        <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                        Disetujui Handover
                                    </span>
                                    <div class="text-[10px] text-slate-400 font-mono mt-0.5">
                                        {{ $ha->decided_at?->format('d/m/Y H:i') }} WIB
                                    </div>
                                @elseif($ha->status === 'rejected')
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200">
                                        <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                        Ditolak
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200 animate-pulse">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 mr-1.5"></span>
                                        Menunggu Persetujuan Anda
                                    </span>
                                    <div class="text-[10px] text-slate-400 font-mono mt-0.5">
                                        Diterima: {{ $ha->received_at?->format('d/m/Y H:i') ?? '-' }} WIB
                                    </div>
                                @endif
                            </td>

                            <td class="py-3.5 px-4 text-right">
                                <a href="{{ route('verifier.review', ['submission' => $sub->id, 'from' => 'handover']) }}" 
                                   class="inline-flex items-center px-3.5 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition space-x-1">
                                    <span>{{ $ha->status === 'pending' ? 'Tinjau & Setujui' : 'Lihat Detail' }}</span>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($handoverApprovals->hasPages())
                <div class="p-4 border-t border-slate-200 bg-[#fbf9f5]">
                    {{ $handoverApprovals->links() }}
                </div>
            @endif
        @endif
    </div>

</div>
@endsection
