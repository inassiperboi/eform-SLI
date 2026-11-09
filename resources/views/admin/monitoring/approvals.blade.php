@extends('layouts.app', ['breadcrumb' => 'Monitoring Antrean Approval'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="w-2.5 h-2.5 rounded-full bg-amber-500 animate-ping"></span>
                <span class="text-xs font-bold uppercase tracking-wider text-amber-700">Live Monitoring SLA</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Monitoring Antrean Approval Berjalan</h1>
            <p class="text-xs text-slate-500 mt-1">Daftar dokumen yang sedang aktif menunggu persetujuan pada verifier bersangkutan di seluruh unit bisnis SLI.</p>
        </div>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        @if($pendingSubmissions->isEmpty())
            <div class="p-12 text-center text-xs text-slate-400">
                <div class="text-sm font-semibold text-slate-700">Tidak ada dokumen yang tertahan di antrean</div>
                <p class="mt-1">Seluruh alur persetujuan berjalan lancar tanpa hambatan.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <tr>
                            <th class="py-3.5 px-4">No. Dokumen & Formulir</th>
                            <th class="py-3.5 px-4">Pengaju</th>
                            <th class="py-3.5 px-4">Tahap Aktif</th>
                            <th class="py-3.5 px-4">Pejabat Verifier yang Ditugaskan</th>
                            <th class="py-3.5 px-4">Lama Menunggu</th>
                            <th class="py-3.5 px-4 text-right">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingSubmissions as $ps)
                        @php $activeApproval = $ps->currentApproval; @endphp
                        <tr class="hover:bg-amber-50/40 transition">
                            <td class="py-3 px-4">
                                <a href="{{ route('submissions.show', $ps->id) }}" class="font-bold text-slate-900 font-mono hover:text-blue-700">
                                    {{ $ps->document_number }}
                                </a>
                                <div class="text-[11px] text-slate-500">{{ $ps->formType->name }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-800">{{ $ps->submitter_name }}</div>
                                <div class="text-[10px] text-slate-500 font-mono">{{ $ps->submitter_division_name }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                    Tahap {{ $ps->current_step_order }}/{{ $ps->total_steps }}: {{ $activeApproval?->step_name ?? '-' }}
                                </span>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900">{{ $activeApproval?->verifier_name ?? '-' }}</div>
                                <div class="text-[10px] text-slate-500">{{ $activeApproval?->verifier_position }} &bull; {{ $activeApproval?->verifier_division }}</div>
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px] text-slate-600">
                                {{ $activeApproval?->received_at ? $activeApproval->received_at->diffForHumans() : '-' }}
                            </td>
                            <td class="py-3 px-4 text-right">
                                <a href="{{ route('submissions.show', $ps->id) }}" class="text-blue-600 hover:text-blue-800 font-bold">
                                    Buka Dokumen &rarr;
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3 border-t border-slate-200">
                {{ $pendingSubmissions->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
