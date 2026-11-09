@extends('layouts.app', ['breadcrumb' => 'Detail Dokumen: ' . ($submission->document_number ?? 'Draft')])

@section('content')
<div class="max-w-5xl mx-auto space-y-6" x-data="{ voidModalOpen: false, deleteModalOpen: false }">

    <!-- Top Action Toolbar -->
    <div class="bg-white rounded-2xl p-4 sm:p-6 border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-slate-100 text-slate-700 border border-slate-200 font-mono">
                    {{ $submission->document_number ?? 'DRAFT (Belum Disubmit)' }}
                </span>
                <span class="text-xs text-slate-400 font-medium">{{ $submission->formType->name }}</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">{{ $submission->title }}</h1>
            <div class="flex items-center space-x-3 text-xs text-slate-500 mt-1 font-mono">
                <span>Diajukan: {{ $submission->submitted_at ? $submission->submitted_at->format('d M Y, H:i:s') . ' WIB' : ($submission->created_at->format('d M Y, H:i:s') . ' WIB (Draft)') }}</span>
                @if($submission->completed_at)
                    <span>&bull; Selesai: {{ $submission->completed_at->format('d M Y, H:i:s') . ' WIB' }}</span>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Back button -->
            <a href="{{ route('submissions.index') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-semibold transition">
                &larr; Daftar
            </a>

            <!-- Edit draft button (Only if draft and owner) -->
            @if($submission->canBeEditedBy(auth()->user()))
                <a href="{{ route('submissions.edit', $submission->id) }}" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-semibold shadow-xs transition">
                    Lanjutkan Pengisian Draft
                </a>
            @endif

            <!-- PDF Download Button (Only when fully approved!) -->
            @if($submission->canDownloadPdf())
                <a href="{{ route('submissions.pdf', $submission->id) }}" 
                   class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md transition flex items-center space-x-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                    <span>Unduh PDF Resmi</span>
                </a>
                <a href="{{ route('submissions.pdf-stream', $submission->id) }}" target="_blank"
                   class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-semibold transition">
                    Preview PDF
                </a>
            @else
                <button disabled title="PDF hanya dapat diunduh jika seluruh tahapan verifikasi telah selesai disetujui."
                        class="px-4 py-2 bg-slate-100 border border-slate-200 text-slate-400 rounded-xl text-xs font-semibold cursor-not-allowed flex items-center space-x-1.5">
                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                    <span>PDF Terkunci (Menunggu Approval)</span>
                </button>
            @endif

            <!-- Deletion Button with Strict Rules -->
            @if($submission->canBeDeletedBy(auth()->user()))
                <button @click="deleteModalOpen = true" 
                        class="px-3.5 py-2 bg-rose-50 border border-rose-200 hover:bg-rose-100 text-rose-700 rounded-xl text-xs font-semibold transition">
                    Hapus Dokumen
                </button>
            @elseif($submission->approved_steps_count >= 1)
                <button disabled title="Dokumen ini telah disetujui minimal 1 verifier dan TERKUNCI PERMANEN dari penghapusan."
                        class="px-3 py-2 bg-slate-50 border border-slate-200 text-slate-400 rounded-xl text-xs font-semibold cursor-not-allowed">
                    Terkunci dari Penghapusan (Disetujui: {{ $submission->approved_steps_count }})
                </button>
            @endif

            <!-- Void Button (Special cancellation for Admins) -->
            @if($submission->canBeVoidedBy(auth()->user()))
                <button @click="voidModalOpen = true" 
                        class="px-3 py-2 bg-zinc-100 border border-zinc-300 hover:bg-zinc-200 text-zinc-700 rounded-xl text-xs font-semibold transition">
                    Batalkan Dokumen (Void)
                </button>
            @endif
        </div>
    </div>

    <!-- Status Banner -->
    @php
        $statusConfig = match($submission->status) {
            'completed', 'approved' => [
                'bg' => 'bg-emerald-50 border-emerald-200',
                'title' => 'Dokumen Disetujui Sepenuhnya (Approved & Completed)',
                'desc' => 'Seluruh tahapan persetujuan telah selesai dengan sukses. Dokumen resmi berstatus sah dan PDF dapat diunduh.',
                'textColor' => 'text-emerald-800',
                'iconColor' => 'text-emerald-600',
            ],
            'waiting_approval', 'submitted' => [
                'bg' => 'bg-amber-50 border-amber-200',
                'title' => 'Dokumen Sedang Menunggu Verifikasi (In Queue)',
                'desc' => 'Dokumen berada dalam antrean tahapan persetujuan dan sedang menunggu verifikasi dari pejabat berwenang.',
                'textColor' => 'text-amber-800',
                'iconColor' => 'text-amber-600',
            ],
            'in_review' => [
                'bg' => 'bg-blue-50 border-blue-200',
                'title' => 'Dokumen Sedang Ditinjau (In Review)',
                'desc' => 'Dokumen sedang dipelajari oleh verifier pada tahapan aktif saat ini.',
                'textColor' => 'text-blue-800',
                'iconColor' => 'text-blue-600',
            ],
            'rejected' => [
                'bg' => 'bg-rose-50 border-rose-200',
                'title' => 'Pengajuan Dokumen Ditolak (Rejected)',
                'desc' => 'Pengajuan ini ditolak oleh verifier. Silakan periksa rincian alasan penolakan pada timeline di bawah.',
                'textColor' => 'text-rose-800',
                'iconColor' => 'text-rose-600',
            ],
            'draft' => [
                'bg' => 'bg-slate-100 border-slate-300',
                'title' => 'Dokumen Berstatus Draft',
                'desc' => 'Formulir ini belum disubmit ke alur persetujuan. Anda masih dapat mengedit atau menghapusnya.',
                'textColor' => 'text-slate-800',
                'iconColor' => 'text-slate-500',
            ],
            'void' => [
                'bg' => 'bg-zinc-100 border-zinc-300',
                'title' => 'Dokumen Telah Dibatalkan Resmi (Void)',
                'desc' => 'Dokumen ini telah dibatalkan secara resmi oleh administrator. Alasan pembatalan tersimpan dalam audit trail.',
                'textColor' => 'text-zinc-800',
                'iconColor' => 'text-zinc-600',
            ],
            default => [
                'bg' => 'bg-slate-100 border-slate-200',
                'title' => ucfirst($submission->status),
                'desc' => 'Status dokumen saat ini.',
                'textColor' => 'text-slate-800',
                'iconColor' => 'text-slate-600',
            ]
        };
    @endphp

    <div class="rounded-2xl p-5 border {{ $statusConfig['bg'] }} flex items-start space-x-4 shadow-xs">
        <div class="p-2 rounded-xl bg-white shadow-xs {{ $statusConfig['iconColor'] }}">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        </div>
        <div class="flex-1">
            <h2 class="text-sm font-bold {{ $statusConfig['textColor'] }}">{{ $statusConfig['title'] }}</h2>
            <p class="text-xs {{ $statusConfig['textColor'] }} opacity-90 mt-0.5 leading-relaxed">{{ $statusConfig['desc'] }}</p>

            @if($submission->void_reason)
                <div class="mt-2 p-2.5 rounded-lg bg-white/70 border border-zinc-300 text-xs text-zinc-800">
                    <span class="font-bold">Alasan Pembatalan (Void):</span> {{ $submission->void_reason }}
                </div>
            @endif
        </div>
    </div>

    <!-- Submitter Snapshot & Metadata Grid -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
            <svg class="w-4 h-4 text-[#0f2b48]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Snapshot Identitas Pengaju</h3>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Nama Lengkap</span>
                <span class="font-bold text-slate-900">{{ $submission->submitter_name }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">NIP / ID Karyawan</span>
                <span class="font-bold text-slate-900 font-mono">{{ $submission->submitter_employee_id }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Divisi & Departemen</span>
                <span class="font-bold text-slate-900 block truncate">{{ $submission->submitter_division_name ?? '-' }}</span>
                <span class="text-[10px] text-slate-500 block truncate">{{ $submission->submitter_department_name ?? '-' }}</span>
            </div>
            <div>
                <span class="text-[10px] text-slate-400 font-semibold uppercase block">Jabatan Pengaju</span>
                <span class="font-bold text-blue-700">{{ $submission->submitter_position_name ?? 'Staff' }}</span>
            </div>
        </div>
    </div>

    <!-- Dynamic Form Values Table -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
            <svg class="w-4 h-4 text-[#0f2b48]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Isian Formulir Permintaan</h3>
        </div>

        @if($submission->values->isEmpty())
            <div class="text-center py-6 text-xs text-slate-400">Belum ada isian data pada formulir ini.</div>
        @else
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
                                        @php
                                            $employeeUser = null;
                                            if (in_array($val->field_name, ['pegawai_pengganti', 'rekan_koordinasi']) && is_numeric($val->value)) {
                                                $employeeUser = \App\Models\User::find($val->value);
                                            }
                                        @endphp
                                        @if($employeeUser)
                                            <div class="inline-flex items-center space-x-2 bg-slate-100 px-2.5 py-1 rounded-lg border border-slate-200">
                                                <span class="font-bold text-slate-900">{{ $employeeUser->name }}</span>
                                                <span class="text-[11px] text-slate-500 font-mono">({{ $employeeUser->employee_id }} - {{ $employeeUser->position?->name ?? 'Pegawai' }})</span>
                                            </div>
                                        @else
                                            {!! nl2br(e($val->value)) !!}
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- SEQUENTIAL APPROVAL TIMELINE -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-6">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4 text-[#0f2b48]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Timeline & Riwayat Persetujuan Berjenjang</h3>
            </div>
            <span class="text-xs font-mono font-bold text-slate-500">
                Disetujui: {{ $submission->approved_steps_count }} dari {{ $submission->total_steps }} Tahap
            </span>
        </div>

        @if($submission->approvals->isEmpty())
            <div class="p-6 text-center text-xs text-slate-400">
                Alur persetujuan belum diinisialisasi untuk dokumen draft ini. Begitu dokumen disubmit, sistem akan menentukan General Manager dan Human Capital Manager secara otomatis.
            </div>
        @else
            <div class="relative pl-6 space-y-8 before:absolute before:left-3 before:top-2 before:bottom-2 before:w-0.5 before:bg-slate-200">
                @foreach($submission->approvals as $approval)
                    @php
                        $isCurrent = $submission->current_step_order == $approval->step_order && in_array($submission->status, ['waiting_approval', 'in_review']);
                        $isApproved = $approval->status === 'approved';
                        $isRejected = $approval->status === 'rejected';

                        $dotColor = match($approval->status) {
                            'approved' => 'bg-emerald-500 ring-4 ring-emerald-100',
                            'rejected' => 'bg-rose-500 ring-4 ring-rose-100',
                            'in_review' => 'bg-amber-500 ring-4 ring-amber-100 animate-pulse',
                            default => 'bg-slate-300 ring-4 ring-slate-100'
                        };
                    @endphp

                    <div class="relative flex items-start space-x-4">
                        <!-- Timeline Pin -->
                        <span class="absolute -left-6 top-1 w-3 h-3 rounded-full {{ $dotColor }} transition"></span>

                        <!-- Step Card -->
                        <div class="flex-1 bg-slate-50 rounded-2xl p-4 border {{ $isCurrent ? 'border-amber-300 bg-amber-50/30' : ($isApproved ? 'border-emerald-200 bg-emerald-50/20' : 'border-slate-200') }} shadow-xs">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                                <div class="flex items-center space-x-2">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase font-mono 
                                        {{ $isApproved ? 'bg-emerald-100 text-emerald-800' : ($isRejected ? 'bg-rose-100 text-rose-800' : ($isCurrent ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-600')) }}">
                                        Tahap {{ $approval->step_order }}: {{ $approval->step_name }}
                                    </span>
                                </div>
                                
                                <span class="text-[11px] font-mono text-slate-500">
                                    @if($approval->decided_at)
                                        Selesai: {{ $approval->decided_at->format('d/m/Y H:i:s') }} WIB
                                    @elseif($approval->received_at)
                                        Diterima: {{ $approval->received_at->format('d/m/Y H:i:s') }} WIB
                                    @else
                                        Menunggu Giliran
                                    @endif
                                </span>
                            </div>

                            <!-- Verifier Info -->
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs pt-2 border-t border-slate-200/60">
                                <div>
                                    <span class="text-[10px] text-slate-400 block">Pejabat Verifier</span>
                                    <span class="font-bold text-slate-800">{{ $approval->verifier_name }}</span>
                                    <span class="text-[10px] text-slate-500 font-mono block">NIP: {{ $approval->verifier_employee_id }}</span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-400 block">Jabatan & Divisi</span>
                                    <span class="font-semibold text-slate-700 block">{{ $approval->verifier_position }}</span>
                                    <span class="text-[10px] text-slate-500 block">{{ $approval->verifier_division }}</span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-400 block">Keputusan Status</span>
                                    @if($approval->status === 'approved')
                                        <span class="inline-flex items-center text-emerald-700 font-bold">
                                            <svg class="w-4 h-4 mr-1 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                            DISETUJUI (VALID)
                                        </span>
                                    @elseif($approval->status === 'rejected')
                                        <span class="inline-flex items-center text-rose-700 font-bold">
                                            <svg class="w-4 h-4 mr-1 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                            DITOLAK
                                        </span>
                                    @elseif($isCurrent)
                                        <span class="inline-flex items-center text-amber-700 font-bold animate-pulse">
                                            &bull; Sedang Menunggu Verifikasi
                                        </span>
                                    @else
                                        <span class="text-slate-400">Belum diproses</span>
                                    @endif
                                </div>
                            </div>

                            @if($approval->notes)
                                <div class="mt-3 p-2.5 rounded-lg bg-white border border-slate-200 text-xs text-slate-700">
                                    <span class="font-semibold text-slate-500">Catatan Verifier:</span> {{ $approval->notes }}
                                </div>
                            @endif

                            @if($approval->rejection_reason)
                                <div class="mt-3 p-2.5 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-800">
                                    <span class="font-bold">Alasan Penolakan Wajib:</span> {{ $approval->rejection_reason }}
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- MODAL: Hapus Dokumen -->
    <div x-show="deleteModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" x-cloak>
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4" @click.away="deleteModalOpen = false">
            <div class="w-12 h-12 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center mx-auto">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
            </div>
            <div class="text-center">
                <h4 class="text-base font-bold text-slate-900">Konfirmasi Penghapusan Dokumen</h4>
                <p class="text-xs text-slate-500 mt-1">
                    Dokumen ini belum pernah disetujui oleh verifier mana pun (jumlah approval = 0). Apakah Anda yakin ingin menghapus dokumen #{{ $submission->document_number ?? 'DRAFT' }}? Penghapusan akan dicatat ke Audit Trail.
                </p>
            </div>
            <form action="{{ route('submissions.destroy', $submission->id) }}" method="POST" class="flex items-center space-x-3 pt-2">
                @csrf
                @method('DELETE')
                <button type="button" @click="deleteModalOpen = false" class="w-1/2 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
                    Batal
                </button>
                <button type="submit" class="w-1/2 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-xs">
                    Ya, Hapus Dokumen
                </button>
            </form>
        </div>
    </div>

    <!-- MODAL: Pembatalan Resmi (VOID) -->
    <div x-show="voidModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" x-cloak>
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4" @click.away="voidModalOpen = false">
            <div class="flex items-center space-x-3 border-b border-slate-200 pb-3">
                <div class="w-8 h-8 rounded-lg bg-zinc-100 text-zinc-700 flex items-center justify-center">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path></svg>
                </div>
                <div>
                    <h4 class="text-sm font-bold text-slate-900">Pembatalan Resmi Dokumen (Void Mechanism)</h4>
                    <span class="text-[11px] text-slate-500 font-mono">Dokumen #{{ $submission->document_number }}</span>
                </div>
            </div>

            <p class="text-xs text-slate-600 leading-relaxed">
                Mekanisme Void digunakan untuk membatalkan dokumen yang sedang atau telah disetujui tanpa menghapus histori. Seluruh jejak audit trail akan tetap tersimpan secara permanen.
            </p>

            <form action="{{ route('submissions.void', $submission->id) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Pembatalan (Wajib Diisi) <span class="text-rose-500">*</span></label>
                    <textarea name="void_reason" rows="3" required placeholder="Jelaskan alasan resmi pembatalan dokumen ini..."
                              class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-zinc-500"></textarea>
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="voidModalOpen = false" class="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-zinc-800 hover:bg-zinc-900 text-white text-xs font-bold rounded-xl shadow-xs">
                        Konfirmasi Pembatalan (Void)
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
