@extends('layouts.app', ['breadcrumb' => 'Verifikasi Dokumen: ' . $submission->document_number])

@section('content')
<div class="max-w-5xl mx-auto space-y-6" 
     x-data="{ 
         viewMode: '{{ !empty($pdfPreviewHtml) ? 'pdf' : 'data' }}',
         approveModalOpen: false, 
         rejectModalOpen: false, 
         previewModalOpen: false, 
         previewUrl: '', 
         previewName: '', 
         previewType: '', 
         previewDownloadUrl: '' 
     }">

    <!-- Top Action Card -->
    <div class="bg-gradient-to-r from-[#02240f] via-[#007c36] to-[#084d26] text-white rounded-2xl p-6 shadow-lg flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                @if($canDecide)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-400 text-slate-900 border border-amber-300">
                        Menunggu Keputusan Anda &bull; Tahap {{ $currentApproval?->step_order }}/{{ $submission->total_steps }}
                    </span>
                @elseif(isset($userApproval) && $userApproval && $userApproval->step_order > $submission->current_step_order)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-500/30 text-amber-200 border border-amber-400/40">
                        Menunggu Tahap {{ $submission->current_step_order }} &bull; Belum Giliran Anda
                    </span>
                @elseif(isset($userApproval) && $userApproval && $userApproval->status === 'approved')
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-400/30 text-emerald-200 border border-emerald-300/40">
                        Sudah Anda Setujui (Tahap {{ $userApproval->step_order }})
                    </span>
                @elseif($submission->isCompleted())
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-400 text-slate-900 border border-emerald-300">
                        Disetujui Penuh (Selesai)
                    </span>
                @elseif($submission->isRejected())
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-600 text-white border border-rose-400">
                        Ditolak
                    </span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-white/20 text-slate-200 border border-white/30">
                        Mode Pratinjau Dokumen
                    </span>
                @endif
                <span class="text-xs text-blue-200 font-mono">{{ $submission->document_number }}</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-black mt-1">{{ $submission->title }}</h1>
            <p class="text-xs text-slate-300 mt-1">Formulir: {{ $submission->formType->name }} &bull; Pengaju: {{ $submission->submitter_name }} ({{ $submission->submitter_division_name }})</p>
        </div>

        <div class="flex items-center space-x-3">
            @php
                $isHandover = request()->query('from') === 'handover' || str_contains(strtolower($currentApproval?->step_name ?? ''), 'pengganti');
                $backRoute = $isHandover ? route('verifier.handover') : route('verifier.index');
                $isAwaitingHrRealisasi = $submission->isFprdAwaitingHrRealisasi();
            @endphp
            <a href="{{ $backRoute }}" class="px-3.5 py-2 bg-white/10 hover:bg-white/20 text-white rounded-xl text-xs font-semibold backdrop-blur transition flex items-center space-x-1">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                <span>{{ $isHandover ? 'Kembali ke Handover' : 'Kembali ke Antrean' }}</span>
            </a>

            @if(auth()->user()?->isHr() && $submission->canDownloadPdf(auth()->user()))
                <a href="{{ route('submissions.pdf', $submission->id) }}"
                   class="px-4 py-2 bg-white text-[#007c36] hover:bg-emerald-50 text-xs font-bold rounded-xl shadow-md transition flex items-center space-x-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                    <span>Download PDF</span>
                </a>
            @endif

            @if($submission->canBeEditedByHrAtHrStage(auth()->user()))
                <a href="{{ route('submissions.edit', ['submission' => $submission->id, 'from' => 'review']) }}"
                   class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl shadow-md transition flex items-center space-x-1.5"
                   style="background-color: #2563eb; color: #ffffff;">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                    <span>Edit Formulir (HR)</span>
                </a>
            @endif

            @if($canDecide)
                <button @click="rejectModalOpen = true" 
                        class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-md transition flex items-center space-x-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    <span>Tolak Dokumen</span>
                </button>

                @if(!$isAwaitingHrRealisasi)
                    <button @click="approveModalOpen = true" 
                            class="px-5 py-2 bg-amber-400 hover:bg-amber-300 text-slate-900 border border-amber-300 text-xs font-bold rounded-xl shadow-md transition flex items-center space-x-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <span>Setujui Dokumen</span>
                    </button>
                @endif
            @endif
        </div>
    </div>

    @if(!empty($isFbapGmBypass))
        <div class="p-4 sm:p-5 rounded-2xl bg-sky-50 border border-sky-300 text-sky-950 text-xs shadow-xs flex items-start space-x-3.5">
            <div class="w-9 h-9 rounded-xl bg-sky-200 text-sky-900 flex items-center justify-center font-bold flex-shrink-0 mt-0.5">
                <svg class="w-5 h-5 text-sky-800" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
            </div>
            <div class="space-y-1 min-w-0">
                <div class="font-bold text-sm text-sky-950">Wewenang Bypass General Manager (Berita Acara Penyimpangan)</div>
                <p class="text-sky-900 leading-relaxed">
                    Saat ini dokumen masih menunggu <strong>Tahap 1: {{ $currentApproval?->step_name }} ({{ $currentApproval?->verifier_name }})</strong>.
                    Apabila Manager belum dapat memproses/tidak masuk, Anda sebagai <strong>General Manager</strong> dapat langsung menyetujui (bypass) dokumen ini agar langsung diteruskan ke tahap BOD.
                </p>
            </div>
        </div>
    @elseif(isset($userApproval) && $userApproval && $userApproval->step_order > $submission->current_step_order)
        <!-- Sequential Approval Gating Alert -->
        <div class="p-4 sm:p-5 rounded-2xl bg-amber-50/90 border border-amber-300 text-amber-950 text-xs shadow-xs flex items-start space-x-3.5">
            <div class="w-9 h-9 rounded-xl bg-amber-200 text-amber-900 flex items-center justify-center font-bold flex-shrink-0 mt-0.5">
                <svg class="w-5 h-5 text-amber-800" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            </div>
            <div class="space-y-1 min-w-0">
                <div class="font-bold text-sm text-amber-950 flex items-center gap-2">
                    <span>Alur Persetujuan Bertahap: Belum Giliran Anda</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] bg-amber-200/80 font-mono text-amber-900">Menunggu Tahap {{ $submission->current_step_order }}</span>
                </div>
                <p class="text-amber-900 leading-relaxed">
                    Dokumen ini saat ini sedang menunggu persetujuan pada <strong>Tahap {{ $currentApproval?->step_order }}: {{ $currentApproval?->step_name }} ({{ $currentApproval?->verifier_name }})</strong>.
                    Sesuai alur approval berjenjang PT Sarana Logistik Indonesia, Anda ditugaskan pada <strong>Tahap {{ $userApproval->step_order }}: {{ $userApproval->step_name }}</strong> dan baru dapat memproses persetujuan setelah tahap sebelumnya disetujui.
                </p>
            </div>
        </div>
    @elseif(isset($userApproval) && $userApproval && $userApproval->status === 'approved')
        <!-- Already Approved Step Alert -->
        <div class="p-4 sm:p-5 rounded-2xl bg-emerald-50/90 border border-emerald-300 text-emerald-950 text-xs shadow-xs flex items-start space-x-3.5">
            <div class="w-9 h-9 rounded-xl bg-emerald-200 text-emerald-900 flex items-center justify-center font-bold flex-shrink-0 mt-0.5">
                <svg class="w-5 h-5 text-emerald-800" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            </div>
            <div class="space-y-1 min-w-0">
                <div class="font-bold text-sm text-emerald-950">Persetujuan Anda Telah Dicatat</div>
                <p class="text-emerald-900 leading-relaxed">
                    Anda telah menyelesaikan persetujuan dokumen ini pada <strong>Tahap {{ $userApproval->step_order }}: {{ $userApproval->step_name }}</strong> pada {{ $userApproval->decided_at?->format('d/m/Y H:i') }} WIB.
                    @if($submission->isCompleted())
                        Seluruh tahapan persetujuan telah lengkap dan dokumen resmi telah diterbitkan.
                    @elseif($submission->isRejected())
                        Namun dokumen pengajuan ini telah ditolak pada proses verifikasi selanjutnya.
                    @else
                        Saat ini dokumen sedang berada pada <strong>Tahap {{ $currentApproval?->step_order }}: {{ $currentApproval?->step_name }} ({{ $currentApproval?->verifier_name }})</strong>.
                    @endif
                </p>
            </div>
        </div>
    @elseif(!$canDecide)
        <div class="p-4 rounded-xl bg-slate-100 border border-slate-300 text-slate-700 text-xs flex items-center space-x-2.5">
            <svg class="w-5 h-5 flex-shrink-0 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            <span>Saat ini dokumen tidak sedang menunggu persetujuan dari Anda, atau dokumen telah diputuskan sebelumnya.</span>
        </div>
    @endif

    @if($submission->canEditFprdRealisasiDetails(auth()->user()))
        @include('submissions._fprd_realisasi_editor')
    @endif

    @if($submission->canEditFprdBankDetails(auth()->user()))
        @include('submissions._fprd_bank_editor')
    @endif

    <!-- View Mode Switcher: Layout PDF (Default) vs Rincian Data -->
    <div class="bg-white rounded-2xl p-2 border border-slate-200 shadow-xs inline-flex items-center gap-1.5 text-xs">
        <button type="button"
                @click="viewMode = 'pdf'"
                :class="viewMode === 'pdf' ? 'bg-[#007c36] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2 rounded-xl font-bold transition flex items-center gap-1.5">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
            <span>Layout Dokumen (PDF)</span>
        </button>
        <button type="button"
                @click="viewMode = 'data'"
                :class="viewMode === 'data' ? 'bg-slate-900 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
                class="px-4 py-2 rounded-xl font-bold transition flex items-center gap-1.5">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"></path></svg>
            <span>Rincian Data Isian</span>
        </button>
    </div>

    <!-- Primary PDF Document Layout View -->
    @if(!empty($pdfPreviewHtml))
        <div x-show="viewMode === 'pdf'" class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="px-5 py-3 bg-slate-900 text-white text-xs flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 font-bold">
                    <span class="px-2 py-0.5 rounded bg-emerald-500 text-white text-[10px] uppercase">Layout PDF Asli</span>
                    <span>{{ $submission->formType->name }} &mdash; {{ $submission->document_number }}</span>
                </div>
                <span class="text-[11px] text-slate-300">Tampilan sesuai format cetak dokumen resmi PT SLI</span>
            </div>
            <div class="bg-slate-200/80 p-3 sm:p-6 overflow-x-auto">
                <div class="max-w-[840px] mx-auto bg-white shadow-xl rounded-lg overflow-hidden border border-slate-300">
                    <iframe srcdoc="{{ $pdfPreviewHtml }}"
                            title="Pratinjau Layout PDF {{ $submission->document_number }}"
                            sandbox="allow-same-origin"
                            onload="try { const h = this.contentWindow.document.documentElement.scrollHeight; if (h > 300) { this.style.height = (h + 24) + 'px'; } } catch (e) {}"
                            class="w-full min-h-[920px] border-0 bg-white block"></iframe>
                </div>
            </div>
        </div>
    @endif

    <div x-show="viewMode === 'data'" x-cloak class="space-y-6">
    <!-- Submitter Snapshot & Form Data -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
            <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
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
            <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Rincian Isian Formulir</h2>
        </div>

        @php
            $fieldsByName = $submission->formType?->fields?->keyBy('name') ?? collect();
        @endphp
        <div class="border border-slate-200 rounded-xl overflow-hidden">
            <table class="w-full text-left text-xs divide-y divide-slate-200">
                <tbody class="divide-y divide-slate-100">
                    @foreach($submission->values as $val)
                        @php
                            $parsed = json_decode($val->value, true);
                            $isJson = json_last_error() === JSON_ERROR_NONE && is_array($parsed);
                            $fieldDef = $val->formField ?? $fieldsByName->get($val->field_name);
                        @endphp
                        <tr class="hover:bg-slate-50/50">
                            <td class="py-3 px-4 w-1/3 font-semibold text-slate-600 bg-slate-50/70 border-r border-slate-200 align-top">
                                {{ $val->field_label }}
                            </td>
                            <td class="py-3 px-4 text-slate-800">
                                @if($isJson)
                                    @if(!empty($parsed) && isset($parsed[0]) && is_array($parsed[0]))
                                        <!-- Table Repeater Display -->
                                        @php
                                            $repColTypes = [];
                                            if ($fieldDef && is_array($fieldDef->repeater_columns)) {
                                                foreach ($fieldDef->repeater_columns as $rc) {
                                                    if (!empty($rc['name'])) {
                                                        $repColTypes[(string) $rc['name']] = (string) ($rc['type'] ?? 'text');
                                                    }
                                                }
                                            }
                                            $keys = array_keys($parsed[0]);
                                            $currencyCols = [];
                                            foreach ($keys as $k) {
                                                if (in_array($k, ['nominal', 'biaya', 'subtotal'], true) || ($repColTypes[$k] ?? '') === 'currency') {
                                                    $currencyCols[] = $k;
                                                }
                                            }
                                            $primarySumCol = $currencyCols[0] ?? null;
                                            $sumNominal = 0.0;
                                            if ($primarySumCol !== null) {
                                                foreach ($parsed as $r) {
                                                    $sumNominal += \App\Models\FormSubmission::parseNumericValue($r[$primarySumCol] ?? 0);
                                                }
                                            }
                                        @endphp
                                        <div class="border border-slate-200 rounded-lg overflow-x-auto shadow-xs mt-1">
                                            <table class="w-full text-left text-[11px]">
                                                <thead class="bg-[#f7f5ef] font-bold text-slate-700 border-b border-slate-200">
                                                    <tr>
                                                        @foreach($keys as $k)
                                                            @php $isCurrencyCol = in_array($k, $currencyCols, true); @endphp
                                                            <th class="py-1.5 px-3 capitalize {{ $isCurrencyCol ? 'text-right' : '' }}">{{ str_replace('_', ' ', $k) }}</th>
                                                        @endforeach
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-100">
                                                    @foreach($parsed as $row)
                                                    <tr>
                                                        @foreach($keys as $k)
                                                            @php
                                                                $isCurrencyCol = in_array($k, $currencyCols, true);
                                                                $isDateCol = (($repColTypes[$k] ?? '') === 'date' || \App\Models\FormSubmission::isDateFieldOrName(null, (string) $k));
                                                                $isTimeCol = (($repColTypes[$k] ?? '') === 'time' || \App\Models\FormSubmission::isTimeFieldOrName(null, (string) $k));
                                                            @endphp
                                                            @if($isCurrencyCol)
                                                                @if($k === 'estimasi_harga' && (!isset($row[$k]) || $row[$k] === ''))
                                                                    <td class="py-1.5 px-3 text-right font-mono text-slate-400">-</td>
                                                                @else
                                                                    <td class="py-1.5 px-3 text-right font-mono font-semibold whitespace-nowrap">{{ \App\Models\FormSubmission::formatCurrencyDisplay($row[$k] ?? 0) }}</td>
                                                                @endif
                                                            @elseif($isDateCol)
                                                                <td class="py-1.5 px-3 font-mono whitespace-nowrap">{{ \App\Models\FormSubmission::formatDateDisplay(isset($row[$k]) && is_scalar($row[$k]) ? (string) $row[$k] : null) }}</td>
                                                            @elseif($isTimeCol)
                                                                <td class="py-1.5 px-3 font-mono whitespace-nowrap">{{ \App\Models\FormSubmission::normalizeTime24h(isset($row[$k]) && is_scalar($row[$k]) ? (string) $row[$k] : null) ?? ($row[$k] ?? '-') }}</td>
                                                            @else
                                                                <td class="py-1.5 px-3">{{ $row[$k] ?? '-' }}</td>
                                                            @endif
                                                        @endforeach
                                                    </tr>
                                                    @endforeach
                                                </tbody>
                                                @if($primarySumCol !== null && ($primarySumCol !== 'estimasi_harga' || $sumNominal > 0))
                                                    <tfoot class="bg-emerald-50 border-t border-emerald-200">
                                                        <tr>
                                                            <td colspan="{{ max(1, count($keys) - 1) }}" class="py-1.5 px-3 text-right font-bold text-slate-800">{{ $val->field_name === 'daftar_barang' ? 'TOTAL ESTIMASI HARGA' : 'TOTAL BIAYA' }}</td>
                                                            <td class="py-1.5 px-3 text-right font-black font-mono text-[#007c36] whitespace-nowrap">{{ \App\Models\FormSubmission::formatCurrencyDisplay($sumNominal) }}</td>
                                                        </tr>
                                                        <tr class="bg-[#fbf9f5] border-t border-emerald-200/70">
                                                            <td colspan="{{ count($keys) }}" class="py-1.5 px-3 text-right text-[10px] text-slate-600">
                                                                <span class="font-bold">Terbilang:</span>
                                                                <span class="italic font-semibold text-slate-800">{{ \App\Models\FormSubmission::terbilang($sumNominal) }}</span>
                                                            </td>
                                                        </tr>
                                                    </tfoot>
                                                @endif
                                            </table>
                                        </div>
                                    @elseif(($fieldDef && $fieldDef->type === 'date_range') || (array_key_exists('start', $parsed) && array_key_exists('end', $parsed)))
                                        <span class="font-mono font-semibold text-slate-800">{{ \App\Models\FormSubmission::formatDateRangeDisplay($parsed) }}</span>
                                    @else
                                        <div class="flex flex-wrap gap-1">
                                            @foreach($parsed as $item)
                                                @php
                                                    $label = $item;
                                                    if ($fieldDef && is_array($fieldDef->options)) {
                                                        foreach ($fieldDef->options as $opt) {
                                                            if (($opt['value'] ?? '') == $item) {
                                                                $label = $opt['label'] ?? $item;
                                                                break;
                                                            }
                                                        }
                                                    }
                                                @endphp
                                                <span class="px-2 py-0.5 rounded bg-[#f7f5ef] text-slate-700 text-[11px] border border-slate-200">{{ is_array($label) ? json_encode($label) : $label }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                @else
                                    @php
                                        $employeeUser = null;
                                        if (in_array($val->field_name, ['pegawai_pengganti', 'rekan_koordinasi']) && is_numeric($val->value)) {
                                            $employeeUser = \App\Models\User::find($val->value);
                                        }
                                        $displayStr = $val->value;
                                        $currencyTerbilang = null;
                                        if (!$employeeUser && $fieldDef && in_array($fieldDef->type, ['radio', 'select']) && is_array($fieldDef->options)) {
                                            foreach ($fieldDef->options as $opt) {
                                                if (($opt['value'] ?? '') == $val->value) {
                                                    $displayStr = $opt['label'] ?? $val->value;
                                                    break;
                                                }
                                            }
                                        } elseif (!$employeeUser && (($fieldDef && $fieldDef->type === 'date') || preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $val->value) === 1 || \App\Models\FormSubmission::isDateFieldOrName($fieldDef, (string) $val->field_name))) {
                                            $displayStr = \App\Models\FormSubmission::formatDateDisplay((string) $val->value);
                                        } elseif (!$employeeUser && \App\Models\FormSubmission::isTimeFieldOrName($fieldDef, (string) $val->field_name)) {
                                            $displayStr = \App\Models\FormSubmission::normalizeTime24h((string) $val->value) ?? $val->value;
                                        } elseif ($fieldDef && $fieldDef->type === 'currency' && $val->value !== null && $val->value !== '') {
                                            $numVal = \App\Models\FormSubmission::parseNumericValue($val->value);
                                            $displayStr = \App\Models\FormSubmission::formatCurrencyDisplay($numVal);
                                            if (in_array($val->field_name, ['total_biaya_dinas', 'total_biaya', 'total_uang_makan', 'total_uang_transport'], true)) {
                                                $currencyTerbilang = \App\Models\FormSubmission::terbilang($numVal);
                                            }
                                        }
                                    @endphp
                                    @if($employeeUser)
                                        <div class="inline-flex items-center space-x-2 bg-[#f7f5ef] px-2.5 py-1 rounded-lg border border-slate-200">
                                            <span class="font-bold text-slate-900">{{ $employeeUser->name }}</span>
                                            <span class="text-[11px] text-slate-500 font-mono">({{ $employeeUser->employee_id }} - {{ $employeeUser->position?->name ?? 'Pegawai' }})</span>
                                        </div>
                                    @else
                                        <div>{!! nl2br(e(($displayStr !== null && $displayStr !== '') ? $displayStr : '-')) !!}</div>
                                        @if($currencyTerbilang)
                                            <div class="mt-1 text-[11px] text-slate-600 italic">
                                                <span class="font-semibold not-italic text-slate-500">Terbilang:</span> {{ $currencyTerbilang }}
                                            </div>
                                        @endif
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    </div> <!-- End viewMode data -->

    <!-- Berkas Lampiran Pendukung Section -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Berkas Lampiran Pendukung</h2>
            </div>
            @if($submission->attachments->isNotEmpty())
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-[#007c36]/10 text-[#007c36] border border-[#007c36]/20">
                    {{ $submission->attachments->count() }} Berkas Terlampir
                </span>
            @endif
        </div>

        @if($submission->attachments->isEmpty())
            <div class="py-4 px-4 bg-slate-50 border border-slate-200 rounded-xl text-center text-xs text-slate-400">
                Pengaju tidak melampirkan berkas fisik pendukung pada formulir ini.
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach($submission->attachments as $att)
                    @php
                        $ext = strtolower(pathinfo($att->file_name, PATHINFO_EXTENSION));
                        $iconColor = match($ext) {
                            'pdf' => 'text-rose-600 bg-rose-50 border-rose-200',
                            'doc', 'docx' => 'text-blue-600 bg-blue-50 border-blue-200',
                            'xls', 'xlsx' => 'text-emerald-600 bg-emerald-50 border-emerald-200',
                            'jpg', 'jpeg', 'png', 'webp' => 'text-amber-600 bg-amber-50 border-amber-200',
                            default => 'text-slate-600 bg-slate-50 border-slate-200'
                        };
                        $previewUrl = route('submissions.attachments.preview', [$submission->id, $att->id]);
                        $downloadUrl = route('submissions.attachments.download', [$submission->id, $att->id]);
                    @endphp
                    <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-xl flex items-center justify-between hover:bg-[#f7f5ef]/70 transition">
                        <div class="flex items-center space-x-3 min-w-0 pr-2 cursor-pointer"
                             @click="previewModalOpen = true; previewUrl = '{{ $previewUrl }}'; previewName = '{{ addslashes($att->file_name) }}'; previewType = '{{ $ext }}'; previewDownloadUrl = '{{ $downloadUrl }}'">
                            <div class="w-10 h-10 rounded-lg flex items-center justify-center font-bold text-xs uppercase border {{ $iconColor }} flex-shrink-0">
                                {{ $ext ?: 'FILE' }}
                            </div>
                            <div class="min-w-0">
                                <span class="font-bold text-slate-900 text-xs block truncate hover:text-[#007c36]" title="{{ $att->file_name }}">{{ $att->file_name }}</span>
                                <div class="text-[10px] text-slate-400 mt-0.5 flex items-center space-x-2">
                                    <span>{{ number_format($att->file_size / 1024, 1) }} KB</span>
                                    <span>&bull;</span>
                                    <span>{{ $att->created_at?->format('d/m/Y H:i') }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center space-x-1.5 flex-shrink-0">
                            <button type="button"
                                    @click="previewModalOpen = true; previewUrl = '{{ $previewUrl }}'; previewName = '{{ addslashes($att->file_name) }}'; previewType = '{{ $ext }}'; previewDownloadUrl = '{{ $downloadUrl }}'"
                                    class="px-2.5 py-1.5 bg-[#007c36]/10 hover:bg-[#007c36] text-[#007c36] hover:text-white border border-[#007c36]/30 rounded-lg text-xs font-semibold flex items-center space-x-1 transition shadow-xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                <span>Lihat</span>
                            </button>

                            <a href="{{ $downloadUrl }}"
                               class="px-2.5 py-1.5 bg-white hover:bg-slate-200 text-slate-700 hover:text-slate-900 border border-slate-300 rounded-lg text-xs font-semibold flex items-center space-x-1 shadow-xs transition">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                <span>Unduh</span>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Approval Progress & Timeline -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
            <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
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

    @if($submission->canEditFpiHrNotes(auth()->user()))
        @include('submissions._fpi_hr_notes_editor')
    @endif

    @if($canDecide)
    @if(!$isAwaitingHrRealisasi)
    <!-- MODAL: Approve Confirmation -->
    <div x-show="approveModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" x-cloak>
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4" @click.away="approveModalOpen = false">
            <div class="flex items-center space-x-3 border-b border-slate-200 pb-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">Konfirmasi Persetujuan Dokumen</h3>
                    <p class="text-xs text-slate-500">Tahap {{ $currentApproval?->step_order }}: {{ $currentApproval?->step_name }}</p>
                </div>
            </div>

            <p class="text-xs text-slate-600 leading-relaxed">
                Dengan menyetujui dokumen ini, pengajuan akan diteruskan ke tahapan verifikasi berikutnya atau dinyatakan selesai (jika ini tahapan akhir). Dokumen akan otomatis terkunci permanen dari penghapusan.
            </p>

            <form action="{{ route('verifier.approve', $submission->id) }}" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="from_source" value="{{ request()->query('from', '') }}">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Persetujuan (Opsional)</label>
                    <textarea name="notes" rows="2" placeholder="Tuliskan catatan tambahan jika ada..."
                              class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]"></textarea>
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="approveModalOpen = false" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 text-xs font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs transition">
                        Ya, Setujui Dokumen
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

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
                <input type="hidden" name="from_source" value="{{ request()->query('from', '') }}">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Penolakan Wajib <span class="text-rose-500">*</span></label>
                    <textarea name="rejection_reason" rows="3" required placeholder="Jelaskan secara spesifik alasan dokumen ini ditolak..."
                              class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-rose-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-rose-500"></textarea>
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="rejectModalOpen = false" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 text-xs font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-xs transition">
                        Tolak Dokumen Ini
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    <!-- PREVIEW MODAL FOR ATTACHMENTS (Images & PDFs) -->
    <div x-show="previewModalOpen" 
         class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6 bg-slate-900/80 backdrop-blur-sm" 
         x-cloak 
         @keydown.escape.window="previewModalOpen = false">
        <div class="bg-white rounded-3xl max-w-5xl w-full h-[90vh] flex flex-col shadow-2xl overflow-hidden border border-slate-200" 
             @click.away="previewModalOpen = false">
            <!-- Modal Header -->
            <div class="px-6 py-4 bg-[#fbf9f5] border-b border-[#ded8cb] flex items-center justify-between">
                <div class="flex items-center space-x-3 min-w-0 pr-4">
                    <div class="w-9 h-9 rounded-xl bg-[#007c36]/10 text-[#007c36] flex items-center justify-center flex-shrink-0 font-bold text-xs uppercase">
                        <span x-text="previewType"></span>
                    </div>
                    <div class="min-w-0">
                        <h4 class="text-sm font-bold text-slate-900 truncate" x-text="previewName"></h4>
                        <p class="text-[11px] text-slate-500">Pratinjau Berkas Lampiran Pendukung</p>
                    </div>
                </div>

                <div class="flex items-center space-x-2 flex-shrink-0">
                    <a :href="previewUrl" target="_blank" 
                       class="px-3 py-1.5 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-xl text-xs font-semibold flex items-center space-x-1.5 shadow-xs transition">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                        <span>Buka Tab Baru</span>
                    </a>
                    <a :href="previewDownloadUrl" 
                       class="px-3 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white rounded-xl text-xs font-bold flex items-center space-x-1.5 shadow-xs transition">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                        <span>Unduh</span>
                    </a>
                    <button type="button" @click="previewModalOpen = false" 
                            class="p-2 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-xl transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
            </div>

            <!-- Modal Body -->
            <div class="flex-1 bg-slate-900/5 p-4 overflow-auto flex items-center justify-center">
                <template x-if="['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'].includes(previewType.toLowerCase())">
                    <img :src="previewUrl" :alt="previewName" class="max-w-full max-h-full object-contain rounded-xl shadow-lg border border-slate-200">
                </template>
                <template x-if="previewType.toLowerCase() === 'pdf'">
                    <iframe :src="previewUrl" class="w-full h-full min-h-[500px] rounded-xl border border-slate-300 bg-white" title="PDF Preview"></iframe>
                </template>
                <template x-if="!['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'pdf'].includes(previewType.toLowerCase())">
                    <div class="text-center p-8 bg-white rounded-2xl shadow-sm border border-slate-200 max-w-md">
                        <div class="w-16 h-16 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center mx-auto mb-4 font-bold text-lg uppercase">
                            <span x-text="previewType"></span>
                        </div>
                        <h4 class="text-base font-bold text-slate-900 mb-1" x-text="previewName"></h4>
                        <p class="text-xs text-slate-500 mb-6">Format berkas ini tidak dapat dipratinjau langsung di peramban. Silakan unduh atau buka berkas untuk melihat isinya.</p>
                        <a :href="previewDownloadUrl" class="inline-flex items-center px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-md transition space-x-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                            <span>Unduh Berkas Sekarang</span>
                        </a>
                    </div>
                </template>
            </div>
        </div>
    </div>

</div>
@endsection
