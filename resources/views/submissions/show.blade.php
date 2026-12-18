@extends('layouts.app', ['breadcrumb' => 'Detail Dokumen: ' . ($submission->document_number ?? 'Draft')])

@section('content')
<div class="max-w-5xl mx-auto space-y-6"
     x-data="{
         viewMode: '{{ !empty($pdfPreviewHtml) ? 'pdf' : 'data' }}',
         voidModalOpen: false,
         deleteModalOpen: false,
         previewModalOpen: false, 
         hcModalOpen: false,
         fprdNoticeModalOpen: {{ session('fprd_submitted_notice') ? 'true' : 'false' }},
         copiedDocNumber: false,
         previewUrl: '', 
         previewName: '', 
         previewType: '', 
         previewDownloadUrl: '',
         reassignModalOpen: false,
         reassignData: null,
         reassignSubmitting: false,
         openReassignModal(payload) {
             this.reassignData = payload;
             this.reassignModalOpen = true;
         }
     }">

    <!-- Top Action Toolbar -->
    <div class="bg-white rounded-2xl p-4 sm:p-6 border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#f7f5ef] text-slate-700 border border-slate-200 font-mono">
                    {{ $submission->document_number ?? 'DRAFT (Belum Disubmit)' }}
                </span>
                <span class="text-xs text-slate-400 font-medium">{{ $submission->formType->name }}</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">{{ $submission->title }}</h1>
            <div class="flex items-center space-x-3 text-xs text-slate-500 mt-1 font-mono">
                <span>Diajukan: {{ $submission->submitted_at ? $submission->submitted_at->format('d/m/Y H:i:s') . ' WIB' : ($submission->created_at->format('d/m/Y H:i:s') . ' WIB (Draft)') }}</span>
                @if($submission->completed_at)
                    <span>&bull; Selesai: {{ $submission->completed_at->format('d/m/Y H:i:s') . ' WIB' }}</span>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Back button -->
            @if(strtoupper((string) ($submission->formType?->code ?? '')) === 'FBAP' && (int) $submission->user_id !== (int) auth()->id())
                <a href="{{ route('submissions.deviations') }}" class="px-3.5 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-semibold transition">
                    &larr; Berita Penyimpangan
                </a>
            @else
                <a href="{{ route('submissions.index') }}" class="px-3.5 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-semibold transition">
                    &larr; Daftar
                </a>
            @endif

            <!-- Edit button (Draft owner OR submitted owner before approval OR HR at HR review stage) -->
            @if($submission->canBeEditedBy(auth()->user()))
                @php
                    $isOwnerBeforeApproval = $submission->canBeEditedByOwnerBeforeApproval(auth()->user());
                    $isHrEditBtn = $submission->canBeEditedByHrAtHrStage(auth()->user()) && !$isOwnerBeforeApproval;
                    $editBtnLabel = $submission->isDraft()
                        ? 'Lanjutkan Pengisian Draft'
                        : ($isHrEditBtn ? 'Edit Formulir (HR)' : 'Edit Pengajuan');
                @endphp
                <a href="{{ route('submissions.edit', ['submission' => $submission->id, 'from' => $isHrEditBtn ? 'show' : null]) }}"
                   class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-semibold shadow-xs transition"
                   style="background-color: #2563eb; color: #ffffff;">
                    {{ $editBtnLabel }}
                </a>
            @endif

            <!-- PDF Download Button (Fully approved, HR who already approved, OR FBAP with DRAFT watermark) -->
            @if($submission->canDownloadPdf(auth()->user()))
                <a href="{{ route('submissions.pdf', $submission->id) }}" 
                   class="px-4 py-2 {{ $submission->isFullyApproved() ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-amber-500 hover:bg-amber-600 text-slate-900' }} rounded-xl text-xs font-bold shadow-md transition flex items-center space-x-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                    <span>{{ $submission->isFullyApproved() ? 'Unduh PDF Resmi' : 'Download PDF (Draft)' }}</span>
                </a>
                <a href="{{ route('submissions.pdf-stream', $submission->id) }}" target="_blank"
                   class="px-3 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-semibold transition">
                    Preview PDF
                </a>
                @if($submission->canSendToHc() && !$submission->hcConfirmation && ((int) $submission->user_id === (int) auth()->id() || (int) $submission->created_by_user_id === (int) auth()->id() || auth()->user()->isHr() || auth()->user()->isAdmin()))
                    <button type="button" @click="hcModalOpen = true"
                            class="px-3.5 py-2 bg-amber-500 hover:bg-amber-600 text-slate-900 font-bold rounded-xl text-xs shadow-xs transition flex items-center space-x-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
                        <span>Konfirmasi ke HC</span>
                    </button>
                @endif
            @else
                <button disabled title="PDF hanya dapat diunduh jika seluruh tahapan verifikasi telah selesai disetujui."
                        class="px-4 py-2 bg-[#f7f5ef] border border-slate-200 text-slate-400 rounded-xl text-xs font-semibold cursor-not-allowed flex items-center space-x-1.5">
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
            @elseif($submission->approved_steps_count >= 1 && strtoupper((string) ($submission->formType?->code ?? '')) !== 'FBAP')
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

    @if($submission->canEditFprdRealisasiDetails(auth()->user()))
        @include('submissions._fprd_realisasi_editor')
    @endif

    @if($submission->canEditFprdBankDetails(auth()->user()))
        @include('submissions._fprd_bank_editor')
    @endif

    @if($submission->canEditFbpdByHr(auth()->user()))
        @include('submissions._fbpd_hr_editor')
    @endif

    @if($submission->canEditFpiHrNotes(auth()->user()))
        @include('submissions._fpi_hr_notes_editor')
    @endif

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
                'title' => $submission->getDetailedStatusLabel() . ' (In Queue)',
                'desc' => 'Dokumen berada dalam antrean tahapan persetujuan dan sedang menunggu verifikasi dari pejabat berwenang.',
                'textColor' => 'text-amber-800',
                'iconColor' => 'text-amber-600',
            ],
            'in_review' => [
                'bg' => 'bg-blue-50 border-blue-200',
                'title' => $submission->getDetailedStatusLabel() . ' (In Review)',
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
                'bg' => 'bg-[#f7f5ef] border-slate-300',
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
                'bg' => 'bg-[#f7f5ef] border-slate-200',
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

    <!-- Section: Konfirmasi Dokumen ke HC (Hanya untuk dokumen non-FBAP yang sudah selesai penuh) -->
    @if($submission->canSendToHc())
        @php
            $hcConf = $submission->hcConfirmation;
            $attCount = $submission->attachments->count();
        @endphp

        <div class="bg-white rounded-2xl p-6 border {{ $hcConf ? ($hcConf->isVerified() ? 'border-emerald-300 bg-emerald-50/20' : ($hcConf->needsRevision() ? 'border-rose-300 bg-rose-50/20' : 'border-amber-300 bg-amber-50/20')) : 'border-slate-200' }} shadow-xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-200/80 pb-3">
                <div class="flex items-center space-x-2.5">
                    <div class="w-8 h-8 rounded-xl bg-amber-100 text-amber-800 flex items-center justify-center font-bold">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    </div>
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-900">Konfirmasi Dokumen ke Human Capital (HC)</h3>
                        <p class="text-[11px] text-slate-500">Pengecekan berkas sah bertanda tangan lengkap & lampiran oleh Tim Human Capital.</p>
                    </div>
                </div>

                @if($hcConf)
                    <span class="px-3 py-1 rounded-full text-xs font-bold border {{ $hcConf->getStatusBadgeClass() }}">
                        {{ $hcConf->getStatusLabel() }}
                    </span>
                @else
                    <button type="button" @click="hcModalOpen = true"
                            class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition flex items-center space-x-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
                        <span>Kirim Konfirmasi ke HC</span>
                    </button>
                @endif
            </div>

            @if($hcConf)
                @if($hcConf->isVerified())
                    <div class="p-3.5 bg-emerald-50 border border-emerald-300 rounded-xl text-xs text-emerald-900 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                        <div class="flex items-center space-x-2.5">
                            <div class="w-6 h-6 rounded-full bg-emerald-600 text-white flex items-center justify-center flex-shrink-0 font-bold text-xs">
                                ✓
                            </div>
                            <div>
                                <span class="font-bold">Dokumen Telah Selesai Diverifikasi oleh Human Capital ({{ $hcConf->checkedBy?->name ?? 'HC Staff' }})</span>
                                <span class="text-[11px] text-emerald-700 block mt-0.5">Watermark verifikasi resmi telah tersemat pada header kanan atas berkas dokumen PDF.</span>
                            </div>
                        </div>
                        <div class="flex items-center space-x-2 flex-shrink-0">
                            <a href="{{ route('submissions.pdf-stream', $submission->id) }}" target="_blank"
                               class="px-3 py-1.5 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-lg text-xs shadow-xs transition flex items-center space-x-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                <span>Preview PDF Terverifikasi</span>
                            </a>
                        </div>
                    </div>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                    <div class="p-3 bg-white border border-slate-200 rounded-xl">
                        <span class="text-[10px] text-slate-400 font-bold uppercase block">Waktu Dikonfirmasikan</span>
                        <span class="font-bold text-slate-900 font-mono">{{ $hcConf->sent_at?->format('d/m/Y H:i') }} WIB</span>
                        <span class="text-[10px] text-slate-500 block mt-0.5">Penerima: {{ $hcConf->recipient?->name ?? 'Tim Human Capital' }}</span>
                    </div>

                    <div class="p-3 bg-white border border-slate-200 rounded-xl">
                        <span class="text-[10px] text-slate-400 font-bold uppercase block">Berkas Terhubung</span>
                        <span class="font-bold text-slate-900 block">Dokumen PDF Resmi (Sah)</span>
                        <span class="text-[10px] text-purple-700 font-bold block mt-0.5">
                            {{ $hcConf->attachments_count > 0 ? "{$hcConf->attachments_count} Berkas Lampiran Otomatis Dikirim" : 'Tidak ada berkas lampiran' }}
                        </span>
                    </div>

                    <div class="p-3 bg-white border border-slate-200 rounded-xl">
                        <span class="text-[10px] text-slate-400 font-bold uppercase block">Hasil Pemeriksaan HC</span>
                        @if($hcConf->hc_notes)
                            <span class="font-bold text-slate-800 italic block">"{{ $hcConf->hc_notes }}"</span>
                            <span class="text-[10px] text-slate-500 block mt-0.5">Oleh: {{ $hcConf->checkedBy?->name ?? 'HC' }} ({{ $hcConf->checked_at?->format('d/m/Y H:i') }})</span>
                        @else
                            <span class="text-slate-400 italic">Sedang dalam antrean pemeriksaan oleh Tim HC.</span>
                        @endif
                    </div>
                </div>

                @if($hcConf->sender_notes)
                    <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-700">
                        <span class="font-bold text-slate-900">Catatan Pengantar Pemohon:</span> {{ $hcConf->sender_notes }}
                    </div>
                @endif
            @else
                <div class="p-4 bg-emerald-50/50 border border-emerald-200/80 rounded-xl text-xs text-slate-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <div class="font-bold text-emerald-900">Dokumen Telah Disetujui Lengkap</div>
                        <div class="text-[11px] text-slate-600 mt-0.5">
                            Kirimkan konfirmasi ke Tim Human Capital (HC). Sistem akan secara otomatis menyertakan dokumen PDF resmi bertanda tangan lengkap beserta 
                            <strong>{{ $attCount > 0 ? "{$attCount} berkas lampiran" : 'seluruh isian formulir' }}</strong> agar dapat langsung diverifikasi dan diarsipkan oleh tim HC.
                        </div>
                    </div>
                    <button type="button" @click="hcModalOpen = true"
                            class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition flex-shrink-0 flex items-center space-x-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
                        <span>Kirim Konfirmasi ke HC</span>
                    </button>
                </div>
            @endif
        </div>
    @endif

    <!-- View Mode Switcher: Layout Dokumen PDF (Default) vs Rincian Isian -->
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
                    <span>{{ $submission->formType->name }} &mdash; {{ $submission->document_number ?? 'DRAFT' }}</span>
                </div>
                <span class="text-[11px] text-slate-300">Tampilan langsung sesuai dokumen PDF resmi</span>
            </div>
            <div class="p-3 sm:p-6 bg-slate-100/80 overflow-x-auto">
                <div class="max-w-[840px] mx-auto bg-white shadow-xl rounded-lg overflow-hidden border border-slate-300">
                    <iframe srcdoc="{{ $pdfPreviewHtml }}"
                            title="Pratinjau Layout PDF {{ $submission->document_number ?? $submission->id }}"
                            sandbox="allow-same-origin"
                            onload="try { const h = this.contentWindow.document.documentElement.scrollHeight; if (h > 300) { this.style.height = (h + 24) + 'px'; } } catch (e) {}"
                            class="w-full min-h-[920px] border-0 bg-white block"></iframe>
                </div>
            </div>
        </div>
    @endif

    <div x-show="viewMode === 'data'" x-cloak class="space-y-6">
    <!-- Submitter Snapshot & Metadata Grid -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
            <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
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
            <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Isian Formulir Permintaan</h3>
        </div>

        @if($submission->values->isEmpty())
            <div class="text-center py-6 text-xs text-slate-400">Belum ada isian data pada formulir ini.</div>
        @else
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
                                        @elseif($val->field_name === 'fprd_bod_user_ids')
                                            @if(empty($parsed))
                                                <span class="text-slate-400">-</span>
                                            @else
                                                <div class="flex flex-wrap gap-1.5">
                                                    @foreach($parsed as $bodId)
                                                        @php $bodObj = \App\Models\User::with('position')->find($bodId); @endphp
                                                        <span class="px-2.5 py-0.5 rounded-lg bg-[#f7f5ef] text-slate-800 text-[11px] font-semibold border border-slate-200">
                                                            {{ $bodObj ? ($bodObj->name . ' (' . ($bodObj->position?->name ?? 'Direksi') . ')') : ('BOD #' . $bodId) }}
                                                        </span>
                                                    @endforeach
                                                </div>
                                            @endif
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
                                            if ((in_array($val->field_name, ['pegawai_pengganti', 'rekan_koordinasi'], true) || ($fieldDef && $fieldDef->type === 'employee_selector')) && is_numeric($val->value)) {
                                                $employeeUser = \App\Models\User::find($val->value);
                                            }
                                            $displayStr = $val->value;
                                            if ($val->field_name === 'fprd_use_bod') {
                                                $displayStr = strtolower((string) $val->value) === 'ya'
                                                    ? 'Ya, Menggunakan Persetujuan BOD (Direksi)'
                                                    : 'Tidak Menggunakan Persetujuan BOD';
                                            }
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
        @endif
    </div>
    </div> <!-- End viewMode data -->

    @if(strtoupper((string) ($submission->formType?->code ?? '')) === 'FBPD')
        <div class="bg-white rounded-2xl p-6 border border-amber-300 shadow-xs space-y-2.5">
            <div class="bg-[#fef08a] text-slate-950 font-black uppercase tracking-wide text-xs px-3 py-1.5 rounded-lg">
                KETENTUAN &amp; KEWAJIBAN KARYAWAN
            </div>
            <ol class="list-decimal pl-5 space-y-1.5 text-xs text-slate-800 leading-relaxed">
                <li><strong>WAJIB melampirkan ITINERARY PERDIN</strong> (format dari HRD) yang telah di-approve oleh atasan.</li>
                <li>Totalan perdin <strong>WAJIB dilampiri LAPORAN PERJALANAN DINAS</strong> yang ditandatangani oleh atasan, paling lambat 3 hari kerja dari tanggal kembali.</li>
                <li>Tetap melakukan absensi sesuai ketentuan perusahaan. Apabila melakukan tugas di luar kantor, karyawan wajib melapor dan mengikuti prosedur absensi yang berlaku.</li>
            </ol>
        </div>
    @endif

    <!-- Berkas Lampiran Pendukung Section -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Berkas Lampiran Pendukung</h3>
            </div>
            @if($submission->attachments->isNotEmpty())
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800 border border-blue-200">
                    {{ $submission->attachments->count() }} Berkas Terlampir
                </span>
            @endif
        </div>

        @if($submission->attachments->isEmpty())
            <div class="py-4 px-4 bg-slate-50 border border-slate-200 rounded-xl text-center text-xs text-slate-400">
                Tidak ada berkas lampiran pendukung yang disertakan pada pengajuan ini.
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

    <!-- SEQUENTIAL APPROVAL TIMELINE -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-6">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Timeline & Riwayat Persetujuan Berjenjang</h3>
            </div>
            <span class="text-xs font-mono font-bold text-slate-500">
                Disetujui: {{ $submission->approved_steps_count }} dari {{ $submission->total_steps }} Tahap
            </span>
        </div>

        @if($submission->approvals->isEmpty())
            <div class="p-6 text-center text-xs text-slate-400">
                @if($submission->isCompleted())
                    Dokumen ini telah selesai secara otomatis tanpa tahapan persetujuan tambahan (Approval Level 2 dan Level 3 dilewati).
                @else
                    Alur persetujuan belum diinisialisasi untuk dokumen draft ini. Begitu dokumen disubmit, sistem akan menentukan approver sesuai konfigurasi Master Pegawai.
                @endif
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
                                    @if(auth()->user()?->isAdmin() && !empty($reassignmentContexts[$approval->id]['can_reassign']))
                                        @php
                                            $ctx = $reassignmentContexts[$approval->id];
                                            $reassignPayload = [
                                                'action_url' => route('admin.approvals.reassign', $approval->id),
                                                'step_label' => 'Tahap ' . $approval->step_order . ': ' . $approval->step_name,
                                                'old_name' => $approval->verifier_name,
                                                'old_position' => $approval->verifier_position,
                                                'old_division' => $approval->verifier_division,
                                                'target_role_label' => $ctx['target_role_label'],
                                                'candidates' => $ctx['candidates'],
                                            ];
                                        @endphp
                                        <button type="button"
                                                @click="openReassignModal(@js($reassignPayload))"
                                                class="px-2.5 py-0.5 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 text-[10px] font-bold transition cursor-pointer">
                                            Ubah Approver
                                        </button>
                                    @endif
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

                            @php
                                $stepReassigns = $submission->histories
                                    ->where('action', 'REASSIGN')
                                    ->where('form_approval_id', $approval->id);
                            @endphp
                            @if($stepReassigns->isNotEmpty())
                                <div class="mt-3 space-y-2">
                                    @foreach($stepReassigns as $rh)
                                        @php $rmeta = is_array($rh->metadata) ? $rh->metadata : []; @endphp
                                        <div class="p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-[11px] text-amber-950 space-y-1">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <span class="font-bold text-amber-900">Riwayat Pengalihan Approval</span>
                                                <span class="font-mono text-[10px] text-amber-700">{{ $rh->action_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB</span>
                                            </div>
                                            <div>{{ $rh->comments }}</div>
                                            @if(!empty($rmeta['new_division']) || !empty($rmeta['admin_name']))
                                                <div class="text-[10px] text-amber-800">
                                                    Divisi: <strong>{{ $rmeta['new_division'] ?? '-' }}</strong> &bull;
                                                    Dialihkan oleh Admin: <strong>{{ $rmeta['admin_name'] ?? ($rh->user?->name ?? '-') }}</strong>
                                                </div>
                                            @endif
                                            @if(!empty($rmeta['reason']))
                                                <div class="text-[10px] text-amber-900">
                                                    Alasan Pengalihan: <span class="italic">{{ $rmeta['reason'] }}</span>
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    @php
        $documentReassignNotes = $submission->histories->where('action', 'REASSIGN')->values();
    @endphp
    @if($documentReassignNotes->isNotEmpty())
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-3">
            <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
                <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Note / Catatan Dokumen</h3>
            </div>
            <div class="space-y-2.5">
                @foreach($documentReassignNotes as $rh)
                    @php
                        $rmeta = is_array($rh->metadata) ? $rh->metadata : [];
                        $docNote = (string) ($rmeta['document_note'] ?? '');
                        if ($docNote === '' && !empty($rmeta['old_name']) && !empty($rmeta['new_name'])) {
                            $docNote = "Approval diganti dari {$rmeta['old_name']} (" . ($rmeta['old_position'] ?? '-') . ") menjadi {$rmeta['new_name']} (" . ($rmeta['new_position'] ?? '-') . ") dengan persetujuan atasan.\n\nAlasan Pengalihan: " . ($rmeta['reason'] ?? '-');
                        }
                    @endphp
                    @if($docNote !== '')
                        <div class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 text-xs text-slate-800 leading-relaxed">
                            {!! nl2br(e($docNote)) !!}
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    @endif

    @if(auth()->user()?->isAdmin())
        <!-- MODAL: Ubah Approver / Pengalihan Approval (Admin) -->
        <div x-show="reassignModalOpen" x-cloak @keydown.escape.window="if (!reassignSubmitting) reassignModalOpen = false"
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 space-y-4"
                 @click.away="if (!reassignSubmitting) reassignModalOpen = false">
                <template x-if="reassignData">
                    <form :action="reassignData.action_url" method="POST" @submit="reassignSubmitting = true" class="space-y-4">
                        @csrf
                        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                            <div>
                                <h4 class="text-base font-bold text-slate-900">Ubah Approver / Pengalihan Approval</h4>
                                <p class="text-[11px] font-mono text-amber-700" x-text="reassignData.step_label"></p>
                            </div>
                            <button type="button" @click="if (!reassignSubmitting) reassignModalOpen = false"
                                    class="p-1.5 text-slate-400 hover:text-slate-700 rounded-lg text-lg leading-none">&times;</button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                            <div>
                                <span class="text-[10px] font-bold uppercase text-slate-400 block">Approver Sebelumnya</span>
                                <span class="font-bold text-slate-900" x-text="reassignData.old_name"></span>
                            </div>
                            <div>
                                <span class="text-[10px] font-bold uppercase text-slate-400 block">Jabatan &amp; Divisi</span>
                                <span class="font-semibold text-slate-700" x-text="reassignData.old_position + ' • ' + reassignData.old_division"></span>
                            </div>
                            <div class="sm:col-span-2 pt-1 border-t border-slate-200">
                                <span class="text-[10px] font-bold uppercase text-slate-400 block">Jabatan Pengganti Sesuai Ketentuan</span>
                                <span class="font-bold text-blue-700" x-text="reassignData.target_role_label"></span>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                Pilih Pejabat Pengganti <span class="text-rose-500">*</span>
                            </label>
                            <select name="new_verifier_id" required
                                    class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500">
                                <option value="">-- Pilih Pejabat Pengganti --</option>
                                <template x-for="cand in reassignData.candidates" :key="cand.id">
                                    <option :value="cand.id" x-text="cand.name + ' — ' + cand.position + ' (' + cand.division + ')'"></option>
                                </template>
                            </select>
                            <p x-show="!reassignData.candidates || reassignData.candidates.length === 0"
                               class="mt-1 text-[11px] font-semibold text-rose-600">
                                Tidak ada pejabat pengganti aktif yang memenuhi ketentuan jabatan &amp; divisi pada sistem.
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                Alasan Pengalihan <span class="text-rose-500">*</span>
                            </label>
                            <textarea name="reason" rows="3" required minlength="3" maxlength="1000"
                                      placeholder="Contoh: Approver sedang cuti / melakukan perjalanan dinas / berhalangan hadir..."
                                      class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500"></textarea>
                        </div>

                        <div class="flex items-center justify-end space-x-2 pt-3 border-t border-slate-100">
                            <button type="button" @click="if (!reassignSubmitting) reassignModalOpen = false"
                                    :disabled="reassignSubmitting"
                                    class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                                Batal
                            </button>
                            <button type="submit"
                                    :disabled="reassignSubmitting || !reassignData.candidates || reassignData.candidates.length === 0"
                                    class="px-5 py-2 bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold rounded-xl shadow-xs transition disabled:opacity-50">
                                <span x-text="reassignSubmitting ? 'Menyimpan...' : 'Simpan Perubahan'"></span>
                            </button>
                        </div>
                    </form>
                </template>
            </div>
        </div>
    @endif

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
                <button type="button" @click="deleteModalOpen = false" class="w-1/2 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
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
                    <button type="button" @click="voidModalOpen = false" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 text-xs font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-zinc-800 hover:bg-zinc-900 text-white text-xs font-bold rounded-xl shadow-xs">
                        Konfirmasi Pembatalan (Void)
                    </button>
                </div>
            </form>
        </div>
    </div>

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

    @if($submission->canSendToHc())
    <!-- Modal: Kirim Konfirmasi ke HC -->
    <div x-show="hcModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-slate-900/60 transition-opacity" @click="hcModalOpen = false"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            <div class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full border border-slate-200">
                <form action="{{ route('submissions.send-to-hc', $submission->id) }}" method="POST">
                    @csrf
                    <div class="p-6 space-y-4">
                        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                            <div>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-amber-100 text-amber-800">Human Capital</span>
                                <h3 class="text-base font-black text-slate-900 mt-1">Kirim Konfirmasi Dokumen ke HC</h3>
                                <p class="text-xs text-slate-500">Penerima: <strong>Tim Human Capital (HC)</strong></p>
                            </div>
                            <button type="button" @click="hcModalOpen = false" class="text-slate-400 hover:text-slate-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </button>
                        </div>

                        <!-- Info berkas yang akan otomatis terkirim -->
                        <div class="p-3.5 bg-emerald-50/70 border border-emerald-200 rounded-xl space-y-2 text-xs">
                            <div class="font-bold text-emerald-900 flex items-center space-x-1.5">
                                <svg class="w-4 h-4 text-emerald-700 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                <span>Berkas yang Otomatis Dikirimkan ke Tim HC:</span>
                            </div>
                            <ul class="space-y-1 text-slate-700 list-disc list-inside text-[11px]">
                                <li><strong>Dokumen PDF Resmi:</strong> Bertanda tangan digital sah seluruh pejabat (Level 1, 2, 3).</li>
                                <li>
                                    <strong>Berkas Lampiran Pendukung:</strong> 
                                    @if($submission->attachments->isNotEmpty())
                                        <span class="text-purple-700 font-bold">{{ $submission->attachments->count() }} file ({{ $submission->attachments->pluck('file_name')->implode(', ') }})</span>
                                    @else
                                        <span class="text-slate-500 italic">Tidak ada file lampiran</span>
                                    @endif
                                </li>
                            </ul>
                        </div>

                        <div>
                            <label for="sender_notes" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                                Catatan / Pesan Pengantar untuk Tim HC (Opsional)
                            </label>
                            <textarea name="sender_notes" id="sender_notes" rows="3"
                                      placeholder="Contoh: Dokumen cuti/lembur/biaya dinas telah selesai di-acc direksi/atasan, mohon dicek dan diarsipkan. Terima kasih."
                                      class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold focus:bg-white focus:ring-2 focus:ring-[#007c36]"></textarea>
                        </div>
                    </div>

                    <div class="p-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end space-x-2">
                        <button type="button" @click="hcModalOpen = false" class="px-4 py-2 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold rounded-xl text-xs transition">
                            Batal
                        </button>
                        <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition flex items-center space-x-1.5">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
                            <span>Kirim Konfirmasi ke HC</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    @if(session('fprd_submitted_notice') && strtoupper((string) ($submission->formType?->code ?? '')) === 'FPRD')
    <!-- MODAL: FPRD Submit Reminder Popup -->
    <div x-show="fprdNoticeModalOpen"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs"
         x-cloak>
        <div class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-2xl border border-emerald-200"
             @click.away="fprdNoticeModalOpen = false">
            <div class="bg-gradient-to-r from-[#02240f] via-[#007c36] to-[#084d26] p-5 text-white flex items-center justify-between gap-3">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 rounded-xl bg-white/15 border border-white/20 flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-amber-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    </div>
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-amber-300">Dokumen Berhasil Dikirim</span>
                        <h3 class="text-base font-black leading-tight">Catat Nomor Dokumen Anda</h3>
                    </div>
                </div>
                <button type="button" @click="fprdNoticeModalOpen = false" class="p-1.5 hover:bg-white/10 rounded-lg text-white/80 hover:text-white transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>

            <div class="p-5 sm:p-6 space-y-4">
                <div class="p-4 rounded-xl bg-[#f7f5ef] border border-[#ded8cb] flex items-center justify-between gap-3">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 block">Nomor Dokumen FPRD</span>
                        <span class="text-lg font-black font-mono text-[#007c36] tracking-wide">{{ $submission->document_number }}</span>
                    </div>
                    <button type="button"
                            @click="navigator.clipboard?.writeText('{{ $submission->document_number }}'); copiedDocNumber = true; setTimeout(() => copiedDocNumber = false, 2000);"
                            class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition flex-shrink-0">
                        <span x-show="!copiedDocNumber">Salin Nomor</span>
                        <span x-show="copiedDocNumber" x-cloak class="text-[#007c36]">Tersalin &#10003;</span>
                    </button>
                </div>

                <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-950 space-y-2 leading-relaxed">
                    <div class="font-extrabold flex items-center gap-1.5 text-amber-900">
                        <svg class="w-4 h-4 text-amber-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <span>Informasi Penting untuk Proses Realisasi</span>
                    </div>
                    <p>
                        Mohon <strong>catat dan simpan Nomor Dokumen di atas</strong>. Tuliskan nomor dokumen tersebut pada <strong>nota atau bukti pendukung realisasi</strong>, kemudian serahkan kepada <strong>tim HR (Human Capital)</strong> sebagai referensi saat pengajuan proses realisasi dana selanjutnya.
                    </p>
                </div>

                <div class="flex items-center justify-end pt-1">
                    <button type="button"
                            @click="fprdNoticeModalOpen = false"
                            class="px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-xs transition">
                        Saya Mengerti &amp; Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

</div>
@endsection
