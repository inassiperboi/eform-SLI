@extends('layouts.app', ['breadcrumb' => 'Verifikasi Dokumen: ' . $submission->document_number])

@section('content')
<div class="max-w-5xl mx-auto space-y-6" x-data="{ approveModalOpen: false, rejectModalOpen: false }">

    <!-- Top Action Card -->
    <div class="bg-gradient-to-r from-[#0a1d31] via-[#0f2b48] to-[#1e436a] text-white rounded-2xl p-6 shadow-lg flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-400/20 text-amber-300 border border-amber-400/30">
                    Menunggu Keputusan Anda
                </span>
                <span class="text-xs text-blue-200 font-mono">{{ $submission->document_number }}</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-black mt-1">{{ $submission->title }}</h1>
            <p class="text-xs text-slate-300 mt-1">Formulir: {{ $submission->formType->name }} &bull; Pengaju: {{ $submission->submitter_name }} ({{ $submission->submitter_division_name }})</p>
        </div>

        <div class="flex items-center space-x-3">
            <a href="{{ route('verifier.index') }}" class="px-3.5 py-2 bg-white/10 hover:bg-white/20 text-white rounded-xl text-xs font-semibold backdrop-blur transition">
                &larr; Kembali
            </a>

            @if($canDecide)
                <button @click="rejectModalOpen = true" 
                        class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-md transition flex items-center space-x-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    <span>Tolak Dokumen</span>
                </button>

                <button @click="approveModalOpen = true" 
                        class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-md transition flex items-center space-x-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <span>Setujui Dokumen</span>
                </button>
            @endif
        </div>
    </div>

    @if(!$canDecide)
        <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-center space-x-2">
            <svg class="w-5 h-5 flex-shrink-0 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            <span>Saat ini dokumen tidak sedang menunggu persetujuan dari Anda, atau dokumen telah diputuskan sebelumnya.</span>
        </div>
    @endif

    <!-- Submitter Snapshot & Form Data -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
            <svg class="w-4 h-4 text-[#0f2b48]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Profil Pegawai Pengaju</h2>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Nama Pengaju</span>
                <span class="font-bold text-slate-900">{{ $submission->submitter_name }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">NIP</span>
                <span class="font-bold text-slate-900 font-mono">{{ $submission->submitter_employee_id }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Divisi & Departemen</span>
                <span class="font-bold text-slate-900 block truncate">{{ $submission->submitter_division_name }}</span>
                <span class="text-[10px] text-slate-500 block truncate">{{ $submission->submitter_department_name ?? '-' }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Jabatan</span>
                <span class="font-bold text-blue-700">{{ $submission->submitter_position_name }}</span>
            </div>
        </div>
    </div>

    <!-- Field Values Display -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
            <svg class="w-4 h-4 text-[#0f2b48]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Rincian Isian Formulir</h2>
        </div>

        <div class="border border-slate-200 rounded-xl overflow-hidden">
            <table class="w-full text-left text-xs divide-y divide-slate-200">
                <tbody class="divide-y divide-slate-100">
                    @foreach($submission->values as $val)
                        @php
                            $parsed = json_decode($val->value, true);
                            $isJson = json_last_error() === JSON_ERROR_NONE && is_array($parsed);
                        @endphp
                        <tr class="hover:bg-slate-50/50">
                            <td class="py-3 px-4 w-1/3 font-semibold text-slate-600 bg-slate-50/70 border-r border-slate-200 align-top">
                                {{ $val->field_label }}
                            </td>
                            <td class="py-3 px-4 text-slate-800">
                                @if($isJson)
                                    @if(!empty($parsed) && isset($parsed[0]) && is_array($parsed[0]))
                                        <!-- Table Repeater Display -->
                                        <div class="border border-slate-200 rounded-lg overflow-hidden shadow-xs mt-1">
                                            <table class="w-full text-left text-[11px]">
                                                <thead class="bg-slate-100 font-bold text-slate-700 border-b border-slate-200">
                                                    <tr>
                                                        @foreach(array_keys($parsed[0]) as $k)
                                                            <th class="py-1.5 px-3 capitalize">{{ str_replace('_', ' ', $k) }}</th>
                                                        @endforeach
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-100">
                                                    @foreach($parsed as $row)
                                                    <tr>
                                                        @foreach(array_keys($parsed[0]) as $k)
                                                            <td class="py-1.5 px-3">{{ $row[$k] ?? '-' }}</td>
                                                        @endforeach
                                                    </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @else
                                        <div class="flex flex-wrap gap-1">
                                            @foreach($parsed as $item)
                                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[11px] border border-slate-200">{{ is_array($item) ? json_encode($item) : $item }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                @else
                                    {!! nl2br(e($val->value)) !!}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Approval Progress & Timeline -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
            <svg class="w-4 h-4 text-[#0f2b48]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Progres Alur Persetujuan Bertingkat</h2>
        </div>

        <div class="relative pl-6 space-y-6 before:absolute before:left-3 before:top-2 before:bottom-2 before:w-0.5 before:bg-slate-200">
            @foreach($submission->approvals as $appr)
                @php
                    $isCurrentStep = $submission->current_step_order == $appr->step_order && in_array($submission->status, ['waiting_approval', 'in_review']);
                    $dot = match($appr->status) {
                        'approved' => 'bg-emerald-500 ring-4 ring-emerald-100',
                        'rejected' => 'bg-rose-500 ring-4 ring-rose-100',
                        'in_review' => 'bg-amber-500 ring-4 ring-amber-100 animate-pulse',
                        default => 'bg-slate-300 ring-4 ring-slate-100'
                    };
                @endphp

                <div class="relative flex items-start space-x-4">
                    <span class="absolute -left-6 top-1 w-3 h-3 rounded-full {{ $dot }}"></span>
                    <div class="flex-1 bg-slate-50 p-4 rounded-xl border {{ $isCurrentStep ? 'border-amber-300 bg-amber-50/40' : 'border-slate-200' }}">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-900 text-xs">Tahap {{ $appr->step_order }}: {{ $appr->step_name }}</span>
                            <span class="font-mono text-[10px] text-slate-500">
                                {{ $appr->decided_at ? $appr->decided_at->format('d/m/Y H:i:s') . ' WIB' : ($appr->received_at ? $appr->received_at->format('d/m/Y H:i:s') . ' WIB' : 'Menunggu') }}
                            </span>
                        </div>
                        <div class="text-xs text-slate-600 mt-1">
                            Verifier: <span class="font-semibold text-slate-800">{{ $appr->verifier_name }}</span> ({{ $appr->verifier_position }} &bull; {{ $appr->verifier_division }})
                        </div>
                        @if($appr->notes)
                            <div class="mt-2 text-xs text-slate-700 bg-white p-2 rounded border border-slate-200">
                                <b>Catatan:</b> {{ $appr->notes }}
                            </div>
                        @endif
                        @if($appr->rejection_reason)
                            <div class="mt-2 text-xs text-rose-800 bg-rose-50 p-2 rounded border border-rose-200">
                                <b>Alasan Penolakan:</b> {{ $appr->rejection_reason }}
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- MODAL: Approve Confirmation -->
    <div x-show="approveModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" x-cloak>
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4" @click.away="approveModalOpen = false">
            <div class="flex items-center space-x-3 border-b border-slate-200 pb-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">Konfirmasi Persetujuan Dokumen</h3>
                    <p class="text-xs text-slate-500">Tahap: {{ $currentApproval?->step_name }}</p>
                </div>
            </div>

            <p class="text-xs text-slate-600 leading-relaxed">
                Dengan menyetujui dokumen ini, pengajuan akan diteruskan ke tahapan verifikasi berikutnya atau dinyatakan selesai (jika ini tahapan akhir). Dokumen akan otomatis terkunci permanen dari penghapusan.
            </p>

            <form action="{{ route('verifier.approve', $submission->id) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Persetujuan (Opsional)</label>
                    <textarea name="notes" rows="2" placeholder="Tuliskan catatan tambahan jika ada..."
                              class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="approveModalOpen = false" class="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-xs">
                        Ya, Setujui Dokumen
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: Reject Confirmation -->
    <div x-show="rejectModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" x-cloak>
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4" @click.away="rejectModalOpen = false">
            <div class="flex items-center space-x-3 border-b border-slate-200 pb-3">
                <div class="w-10 h-10 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">Konfirmasi Penolakan Dokumen</h3>
                    <p class="text-xs text-rose-600">Alasan penolakan wajib dicantumkan</p>
                </div>
            </div>

            <p class="text-xs text-slate-600 leading-relaxed">
                Penolakan akan menghentikan seluruh proses persetujuan dokumen ini. Pengaju akan menerima notifikasi resmi beserta alasan penolakan yang Anda berikan. Dokumen tetap tidak dapat dihapus jika sebelumnya telah mendapatkan persetujuan.
            </p>

            <form action="{{ route('verifier.reject', $submission->id) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Penolakan Wajib <span class="text-rose-500">*</span></label>
                    <textarea name="rejection_reason" rows="3" required placeholder="Jelaskan secara spesifik alasan dokumen ini ditolak..."
                              class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-rose-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-rose-500"></textarea>
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="rejectModalOpen = false" class="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-xs">
                        Tolak Dokumen Ini
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
