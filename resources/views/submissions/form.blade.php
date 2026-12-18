@php
    $isHrEdit = !empty($isHrStageEdit) && $submission;
    $isOwnerSubmittedEdit = !empty($isSubmittedOwnerEdit) && $submission && !$isHrEdit;
@endphp
@extends('layouts.app', ['breadcrumb' => ($isHrEdit ? 'Edit HR (' . $submission->document_number . '): ' : ($isOwnerSubmittedEdit ? 'Edit Pengajuan (' . $submission->document_number . '): ' : ($submission ? 'Edit Draft: ' : 'Pengisian Formulir: '))) . $formType->name])

@section('content')
<div class="max-w-5xl mx-auto space-y-6">

    @if($isHrEdit)
        <div class="bg-blue-50 border-2 border-blue-400 rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs" style="background-color: #eff6ff; border-color: #60a5fa;">
            <div class="text-xs text-blue-950 space-y-1">
                <div class="inline-flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-600 text-white" style="background-color: #2563eb; color: #ffffff;">
                        Mode Edit HR
                    </span>
                    <span class="font-bold text-[11px] text-blue-800 font-mono">{{ $submission->document_number }}</span>
                </div>
                <p class="mt-0.5 text-blue-900">Anda sedang mengedit formulir yang telah masuk ke tahap HR. Seluruh kolom dapat diperbarui tanpa mengubah pembuat asli (<strong>{{ $submission->submitter_name }}</strong>) maupun riwayat approval.</p>
            </div>
            <a href="{{ request()->query('from') === 'show' ? route('submissions.show', $submission->id) : route('verifier.review', $submission->id) }}"
               class="px-3.5 py-2 bg-white border border-blue-300 hover:bg-blue-100 text-blue-800 text-xs font-bold rounded-xl shrink-0 transition">
                &larr; Kembali ke Review
            </a>
        </div>
    @elseif($isOwnerSubmittedEdit)
        <div class="bg-amber-50 border-2 border-amber-300 rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs">
            <div class="text-xs text-amber-950 space-y-1">
                <div class="inline-flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-600 text-white">
                        Mode Edit Pengajuan
                    </span>
                    <span class="font-bold text-[11px] text-amber-900 font-mono">{{ $submission->document_number }}</span>
                </div>
                <p class="mt-0.5 text-amber-900">Pengajuan Anda masih dapat diedit dan dilengkapi (termasuk lampiran) karena belum ada approver yang memberikan persetujuan. Perubahan akan langsung memperbarui dokumen tanpa mengubah nomor dokumen maupun antrean approval.</p>
            </div>
            <a href="{{ route('submissions.show', $submission->id) }}"
               class="px-3.5 py-2 bg-white border border-amber-300 hover:bg-amber-100 text-amber-900 text-xs font-bold rounded-xl shrink-0 transition">
                &larr; Kembali ke Detail
            </a>
        </div>
    @endif

    <!-- Header & Instructions -->
    <div class="bg-white rounded-2xl p-6 border {{ $isHrEdit ? 'border-blue-300' : 'border-slate-200' }} shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-100 text-blue-800 border border-blue-200 font-mono">
                    {{ $formType->code }} &bull; Versi {{ $formType->version }}
                </span>
                @if($formType->form_identifier)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $isHrEdit ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-[#f7f5ef] text-[#007c36] border-[#ded8cb]' }} border font-mono">
                        {{ $formType->form_identifier }}
                    </span>
                @endif
                <span class="text-xs text-slate-400 font-medium">{{ $formType->category }}</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">{{ $formType->name }}</h1>
            <p class="text-xs text-slate-500 mt-1">{{ $formType->description ?: 'Isi formulir dengan data yang valid dan dapat dipertanggungjawabkan.' }}</p>
        </div>

        <div class="flex items-center space-x-2">
            <a href="{{ route('submissions.create') }}" class="px-4 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                &larr; Ganti Formulir
            </a>
        </div>
    </div>

    <form action="{{ $isHrEdit ? route('submissions.hr-update', $submission->id) : ($isOwnerSubmittedEdit ? route('submissions.owner-update', $submission->id) : route('forms.submit', $formType->id)) }}" method="POST" enctype="multipart/form-data" id="dynamicForm" class="space-y-6">
        @csrf
        @if($isHrEdit || $isOwnerSubmittedEdit)
            @method('PUT')
            @if($isHrEdit)
                <input type="hidden" name="return_to" value="{{ request()->query('from', 'review') }}">
            @endif
        @endif
        @if($submission)
            <input type="hidden" name="submission_id" value="{{ $submission->id }}">
        @endif

        <!-- SECTION 1: Submitter / Represented Employee Identity -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-200 pb-3">
                <div class="flex items-center space-x-2">
                    <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">
                        {{ $hasDelegationAccess ? 'Identitas Pegawai pada Dokumen (Atas Nama)' : 'Informasi Umum Pengajuan' }}
                    </h2>
                </div>
                @if($hasDelegationAccess)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200 self-start sm:self-auto">
                        Delegasi Pembuatan Form Aktif
                    </span>
                @endif
            </div>

            @if($hasDelegationAccess)
                <div class="p-4 rounded-xl bg-[#fbf9f5] border border-[#ded8cb] space-y-2">
                    <label for="representedEmployeeSelect" class="block text-xs font-bold text-slate-800">
                        Atas Nama <span class="text-rose-500">*</span>
                    </label>
                    <select name="represented_employee_id"
                            id="representedEmployeeSelect"
                            required
                            onchange="const url = new URL(window.location.href); url.searchParams.set('represented_employee_id', this.value); window.location.href = url.toString();"
                            class="w-full px-3.5 py-2.5 text-xs bg-white border border-slate-300 rounded-xl font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                        @foreach($selectableEmployees as $empOption)
                            <option value="{{ $empOption->id }}" {{ (int) $representedUser->id === (int) $empOption->id ? 'selected' : '' }}>
                                {{ $empOption->name }} ({{ $empOption->employee_id ?? 'SLI-EMP-' . $empOption->id }}) &mdash; {{ $empOption->position?->name ?? 'Pegawai' }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-slate-500">
                        Identitas dokumen, kuota cuti, dan jalur persetujuan akan mengikuti pegawai yang dipilih pada dropdown <strong>Atas Nama</strong> ini.
                    </p>
                    @error('represented_employee_id')
                        <p class="text-[11px] font-semibold text-rose-600">{{ $message }}</p>
                    @enderror
                </div>
            @else
                <input type="hidden" name="represented_employee_id" value="{{ $representedUser->id }}">
            @endif

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Judul / Perihal Ringkas Pengajuan <span class="text-rose-500">*</span></label>
                <input type="text" name="submission_title" required
                       value="{{ old('submission_title', $submission?->title ?? ($formType->name . ' - ' . date('d/m/Y'))) }}"
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]"
                       placeholder="Contoh: Permintaan ATK Gudang Triwulan I">
            </div>
        </div>

        <!-- SECTION 2: Dynamic Form Fields -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-6">
            <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
                <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Isian Formulir Dinamis</h2>
            </div>

            @if(isset($leaveStats) && $leaveStats)
                <!-- Leave Quota Status Card for FPC -->
                <div class="p-4 sm:p-5 rounded-2xl bg-gradient-to-r from-[#fbf9f5] via-[#f7f5ef] to-[#efe9db] border border-[#ded8cb] shadow-xs">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center space-x-2.5">
                            <span class="w-2.5 h-2.5 rounded-full bg-[#007c36]"></span>
                            <div>
                                <span class="text-xs font-bold uppercase tracking-wider text-[#007c36] block">Jatah Cuti Tersedia</span>
                                <span class="text-[11px] text-slate-500">Tahun Berjalan <span class="font-mono font-semibold" id="displayJatahYear">{{ $leaveStats['year'] }}</span></span>
                            </div>
                        </div>
                        <div class="px-4 py-2.5 bg-white rounded-xl border border-[#ded8cb] shadow-2xs text-right">
                            <span class="text-xl sm:text-2xl font-black text-[#007c36] font-mono" id="displayJatahTersedia">{{ $leaveStats['remaining'] }} <span class="text-xs font-semibold text-slate-500">Hari</span></span>
                        </div>
                    </div>
                    <div id="leaveQuotaWarning" class="hidden mt-3 p-2.5 rounded-xl bg-rose-50 border border-rose-300 text-rose-800 text-xs flex items-center space-x-2">
                        <svg class="w-4 h-4 text-rose-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        <span>Jumlah hari cuti yang Anda ajukan melebihi jatah cuti tersedia.</span>
                    </div>
                </div>
            @endif

            @if($formType->code === 'FPI')
                <div class="p-4 sm:p-5 rounded-2xl bg-gradient-to-r from-amber-50 via-[#fbf9f5] to-rose-50/40 border border-amber-300/80 shadow-xs space-y-2 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-200/80 pb-2">
                        <div class="flex items-center space-x-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-rose-600"></span>
                            <span class="font-bold uppercase tracking-wider text-rose-900">Pengajuan Izin Tidak Masuk Kerja (Potong Gaji / Unpaid Leave)</span>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                            Tidak Mengurangi Saldo Cuti
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-700 leading-relaxed">
                        Formulir ini khusus bagi pegawai yang <strong>belum memiliki jatah cuti</strong> atau <strong>jatah cuti tahunannya telah habis</strong>. Jumlah hari izin dihitung otomatis mengikuti hari kerja aktif (mengecualikan Sabtu/Minggu dan hari libur kalender perusahaan), dan <strong>diperhitungkan sebagai potong gaji (tidak memotong saldo cuti)</strong>.
                    </p>
                </div>
            @endif

            @if($formType->code === 'FPRD')
                <div class="p-4 rounded-2xl bg-gradient-to-r from-amber-50 via-[#fbf9f5] to-emerald-50/40 border border-amber-200/80 text-xs text-slate-700 space-y-1.5">
                    <div class="font-bold text-slate-900 flex items-center space-x-2">
                        <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                        <span>Ketentuan Pengajuan &amp; Realisasi Dana (FORM-FAT-001/REV1)</span>
                    </div>
                    <ul class="list-disc pl-5 space-y-0.5 text-[11px] text-slate-600">
                        <li>Pencairan dana akan diproses <strong>2 hari kerja</strong> setelah seluruh approval selesai.</li>
                        <li>Pilih kategori <strong>PROJECT</strong> atau <strong>NON PROJECT (OVERHEAD)</strong> sesuai jenis pengeluaran.</li>
                        <li>Jika langsung mencentang <strong>REALISASI</strong> dari awal (reimburse), pengajuan diproses langsung sampai selesai.</li>
                    </ul>
                    <div id="fprdBodAlert" class="hidden mt-2 p-2.5 rounded-xl bg-amber-100/80 border border-amber-300 text-amber-900 text-[11px] font-semibold">
                        Rekomendasi: Karena kategori biaya adalah Non Project (Overhead) atau nominal Realisasi melebihi Pengajuan, pengajuan ini disarankan memilih opsi persetujuan BOD (Direksi) di bagian pengaturan BOD di bawah.
                    </div>
                </div>
            @endif

            @php
                $currentSection = null;
            @endphp

            <div class="grid grid-cols-12 gap-5">
                @foreach($fields as $field)
                    <!-- Section Header if changed -->
                    @if($field->section_name && $field->section_name !== $currentSection)
                        @php $currentSection = $field->section_name; @endphp
                        <div class="col-span-12 pt-3 border-t border-slate-200 first:border-t-0 first:pt-0"
                             data-section-header="{{ $currentSection }}">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-[#007c36] flex items-center space-x-2">
                                <span class="w-1.5 h-3 bg-[#007c36] rounded-full"></span>
                                <span>{{ $currentSection }}</span>
                            </h3>
                        </div>
                    @endif

                    @php
                        $widthClass = match($field->column_width) {
                            'col-span-12' => 'col-span-12',
                            'col-span-6' => 'col-span-12 sm:col-span-6',
                            'col-span-4' => 'col-span-12 sm:col-span-4',
                            'col-span-3' => 'col-span-12 sm:col-span-3',
                            default => 'col-span-12'
                        };

                        $fieldVal = old($field->name, $existingValues[$field->name] ?? $field->default_value);
                    @endphp

                    <!-- Render Field based on its type -->
                    <div class="{{ $widthClass }} space-y-1"
                         data-field-name="{{ $field->name }}"
                         data-field-section="{{ $field->section_name ?? '' }}">
                        @if($field->type !== 'section' && $field->type !== 'hidden')
                            <label class="block text-xs font-semibold text-slate-700">
                                {{ $field->label }}
                                @if($field->is_required)
                                    <span class="text-rose-500 font-bold">*</span>
                                @endif
                            </label>
                        @endif

                        @switch($field->type)
                            @case('text')
                                @php $isAutoText = in_array($field->name, ['total_jam_lembur']); @endphp
                                <input type="text" name="{{ $field->name }}" 
                                       id="field_{{ $field->name }}"
                                       value="{{ $fieldVal }}" 
                                       placeholder="{{ $field->placeholder }}" 
                                       {{ $field->is_required ? 'required' : '' }}
                                       @if($isAutoText) readonly @endif
                                       class="w-full px-3.5 py-2 text-xs border rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36] {{ $isAutoText ? 'bg-blue-50/60 font-bold text-[#007c36] border-blue-200 cursor-not-allowed' : 'bg-slate-50 border-slate-300 focus:bg-white' }}">
                                @if($isAutoText)
                                    <div class="text-[10px] text-blue-700 mt-0.5 font-medium">Otomatis terhitung dari Jam Mulai s/d Jam Selesai</div>
                                @endif
                                @break

                            @case('textarea')
                                <textarea name="{{ $field->name }}" rows="3"
                                          placeholder="{{ $field->placeholder }}"
                                          {{ $field->is_required ? 'required' : '' }}
                                          class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">{{ $fieldVal }}</textarea>
                                @break

                            @case('number')
                                @php $isAutoNum = in_array($field->name, ['jumlah_hari', 'sisa_cuti']); @endphp
                                <input type="number" name="{{ $field->name }}" 
                                       id="field_{{ $field->name }}"
                                       value="{{ $fieldVal }}" 
                                       placeholder="{{ $field->placeholder }}" 
                                       {{ $field->is_required ? 'required' : '' }}
                                       @if($isAutoNum) readonly @endif
                                       class="w-full px-3.5 py-2 text-xs border rounded-xl focus:outline-none focus:ring-2 focus:ring-[#007c36] {{ $isAutoNum ? 'bg-blue-50/60 font-bold text-[#007c36] border-blue-200 cursor-not-allowed' : 'bg-slate-50 border-slate-300 focus:bg-white' }}">
                                @if($field->name === 'jumlah_hari')
                                    <div class="flex items-center space-x-1.5 mt-1 text-[11px] text-blue-700 bg-blue-50/70 px-2 py-1 rounded-lg border border-blue-200">
                                        <svg class="w-3.5 h-3.5 flex-shrink-0 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                        <span><strong>Otomatis Terhitung:</strong> Sistem otomatis memeriksa kalender kerja (Sabtu/Minggu, libur perusahaan, dan cuti bersama).</span>
                                    </div>
                                    <div id="fpcCalendarBreakdown" class="hidden mt-1.5 p-2.5 rounded-xl bg-emerald-50/70 border border-emerald-200 text-emerald-900 text-[11px] space-y-1">
                                        <div class="font-bold" data-breakdown-summary></div>
                                        <div class="text-[10px] text-emerald-700" data-breakdown-details></div>
                                    </div>
                                    <div id="fpcDateRangeWarning" class="hidden mt-1.5 p-2.5 rounded-xl bg-rose-50 border border-rose-300 text-rose-800 text-[11px] font-medium flex items-start space-x-2">
                                        <svg class="w-4 h-4 text-rose-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                        <span data-warning-text></span>
                                    </div>
                                @elseif($field->name === 'sisa_cuti')
                                    <div class="text-[10px] text-emerald-700 mt-0.5 font-medium">Otomatis dihitung berdasarkan jatah 12 hari tahun berjalan.</div>
                                @endif
                                @break

                            @case('currency')
                                @php
                                    $isAutoCurrency = in_array($field->name, ['total_uang_makan', 'total_uang_transport', 'total_biaya_dinas', 'total_biaya']);
                                    $rawNumericCurrency = $fieldVal !== null && $fieldVal !== ''
                                        ? \App\Models\FormSubmission::parseNumericValue($fieldVal)
                                        : '';
                                @endphp
                                @if($isAutoCurrency)
                                    @php $calcNum = (float) ($rawNumericCurrency !== '' ? $rawNumericCurrency : 0); @endphp
                                    <input type="hidden"
                                           name="{{ $field->name }}"
                                           id="field_{{ $field->name }}"
                                           data-currency-value
                                           value="{{ $calcNum }}">
                                    <div class="w-full px-3.5 py-2.5 text-sm font-black font-mono text-[#007c36] bg-emerald-50/80 border border-emerald-300 rounded-xl flex items-center justify-between">
                                        <span class="text-[10px] font-sans uppercase tracking-wider text-emerald-700 font-bold">Total Otomatis</span>
                                        <span id="display_currency_{{ $field->name }}">{{ \App\Models\FormSubmission::formatCurrencyDisplay($calcNum) }}</span>
                                    </div>
                                    <div id="terbilang_currency_{{ $field->name }}"
                                         class="mt-1 px-3 py-1.5 rounded-lg bg-[#f7f5ef] border border-[#ded8cb] text-[11px] text-slate-700">
                                        <span class="font-bold text-slate-500">Terbilang:</span>
                                        <span class="italic font-semibold text-slate-900" data-terbilang-text>{{ \App\Models\FormSubmission::terbilang($calcNum) }}</span>
                                    </div>
                                @else
                                    <div class="relative">
                                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">Rp</span>
                                        <input type="number" name="{{ $field->name }}"
                                               id="field_{{ $field->name }}"
                                               data-currency-input
                                               min="0"
                                               step="any"
                                               value="{{ $rawNumericCurrency }}"
                                               placeholder="{{ $field->placeholder ?: '0' }}"
                                               {{ $field->is_required ? 'required' : '' }}
                                               class="w-full pl-10 pr-3.5 py-2 text-xs font-mono bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                                    </div>
                                    <div class="text-[10px] text-slate-500 font-mono mt-0.5" id="preview_currency_{{ $field->name }}">
                                        {{ \App\Models\FormSubmission::formatCurrencyDisplay($rawNumericCurrency ?: 0) }}
                                    </div>
                                @endif
                                @break

                            @case('date')
                                @php
                                    $dateIsoVal = \App\Models\FormSubmission::normalizeDateIso(is_scalar($fieldVal) ? (string) $fieldVal : null) ?? '';
                                    $dateDmyVal = $dateIsoVal !== ''
                                        ? \App\Models\FormSubmission::formatDateDisplay($dateIsoVal, '')
                                        : (is_scalar($fieldVal) ? (string) $fieldVal : '');
                                @endphp
                                <div class="relative flex items-center" data-dmy-picker>
                                    <input type="text"
                                           id="field_{{ $field->name }}_display"
                                           data-dmy-display
                                           value="{{ $dateDmyVal }}"
                                           placeholder="dd/mm/yyyy"
                                           inputmode="numeric"
                                           maxlength="10"
                                           autocomplete="off"
                                           {{ $field->is_required ? 'required' : '' }}
                                           class="w-full pl-3.5 pr-10 py-2 text-xs font-mono bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                                    <input type="hidden"
                                           id="field_{{ $field->name }}"
                                           name="{{ $field->name }}"
                                           data-dmy-value
                                           value="{{ $dateIsoVal }}">
                                    <div class="absolute inset-y-0 right-0 flex items-center pr-2">
                                        <input type="date"
                                               data-dmy-native
                                               value="{{ $dateIsoVal }}"
                                               tabindex="-1"
                                               aria-hidden="true"
                                               aria-label="Pilih {{ $field->label }}"
                                               class="absolute inset-0 w-full h-full opacity-0 pointer-events-none">
                                        <button type="button"
                                                tabindex="-1"
                                                data-dmy-trigger
                                                title="Pilih tanggal (dd/mm/yyyy)"
                                                class="relative z-10 p-1.5 text-slate-400 hover:text-[#007c36] rounded-lg transition">
                                            <svg class="w-4 h-4 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                                @break

                            @case('date_range')
                                @php
                                    $rangeStartRaw = is_array($fieldVal) && is_scalar($fieldVal['start'] ?? null) ? (string) $fieldVal['start'] : null;
                                    $rangeEndRaw = is_array($fieldVal) && is_scalar($fieldVal['end'] ?? null) ? (string) $fieldVal['end'] : null;
                                    $rangeStartIso = \App\Models\FormSubmission::normalizeDateIso($rangeStartRaw) ?? '';
                                    $rangeEndIso = \App\Models\FormSubmission::normalizeDateIso($rangeEndRaw) ?? '';
                                    $rangeStartDmy = $rangeStartIso !== '' ? \App\Models\FormSubmission::formatDateDisplay($rangeStartIso, '') : ($rangeStartRaw ?? '');
                                    $rangeEndDmy = $rangeEndIso !== '' ? \App\Models\FormSubmission::formatDateDisplay($rangeEndIso, '') : ($rangeEndRaw ?? '');
                                @endphp
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <div>
                                        <span class="text-[10px] text-slate-400 block mb-0.5">Mulai</span>
                                        <div class="relative flex items-center" data-dmy-picker>
                                            <input type="text"
                                                   data-dmy-display
                                                   value="{{ $rangeStartDmy }}"
                                                   placeholder="dd/mm/yyyy"
                                                   inputmode="numeric"
                                                   maxlength="10"
                                                   autocomplete="off"
                                                   {{ $field->is_required ? 'required' : '' }}
                                                   class="w-full pl-3 pr-9 py-1.5 text-xs font-mono bg-slate-50 border border-slate-300 rounded-lg focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                                            <input type="hidden" name="{{ $field->name }}[start]" data-dmy-value value="{{ $rangeStartIso }}">
                                            <div class="absolute inset-y-0 right-0 flex items-center pr-1.5">
                                                <input type="date" data-dmy-native value="{{ $rangeStartIso }}" tabindex="-1" aria-hidden="true" aria-label="{{ $field->label }} Mulai"
                                                       class="absolute inset-0 w-full h-full opacity-0 pointer-events-none">
                                                <button type="button" tabindex="-1" data-dmy-trigger title="Pilih tanggal (dd/mm/yyyy)"
                                                        class="relative z-10 p-1 text-slate-400 hover:text-[#007c36] rounded transition">
                                                    <svg class="w-4 h-4 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                    </svg>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div>
                                        <span class="text-[10px] text-slate-400 block mb-0.5">Selesai</span>
                                        <div class="relative flex items-center" data-dmy-picker>
                                            <input type="text"
                                                   data-dmy-display
                                                   value="{{ $rangeEndDmy }}"
                                                   placeholder="dd/mm/yyyy"
                                                   inputmode="numeric"
                                                   maxlength="10"
                                                   autocomplete="off"
                                                   {{ $field->is_required ? 'required' : '' }}
                                                   class="w-full pl-3 pr-9 py-1.5 text-xs font-mono bg-slate-50 border border-slate-300 rounded-lg focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                                            <input type="hidden" name="{{ $field->name }}[end]" data-dmy-value value="{{ $rangeEndIso }}">
                                            <div class="absolute inset-y-0 right-0 flex items-center pr-1.5">
                                                <input type="date" data-dmy-native value="{{ $rangeEndIso }}" tabindex="-1" aria-hidden="true" aria-label="{{ $field->label }} Selesai"
                                                       class="absolute inset-0 w-full h-full opacity-0 pointer-events-none">
                                                <button type="button" tabindex="-1" data-dmy-trigger title="Pilih tanggal (dd/mm/yyyy)"
                                                        class="relative z-10 p-1 text-slate-400 hover:text-[#007c36] rounded transition">
                                                    <svg class="w-4 h-4 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                    </svg>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @break

                            @case('time')
                                @php
                                    $time24Val = \App\Models\FormSubmission::normalizeTime24h(is_scalar($fieldVal) ? (string) $fieldVal : null) ?? '';
                                @endphp
                                <div class="relative flex items-center" data-time24-picker>
                                    <input type="text"
                                           id="field_{{ $field->name }}"
                                           name="{{ $field->name }}"
                                           data-time24-input
                                           value="{{ $time24Val }}"
                                           placeholder="HH:mm (contoh: 08:30 / 17:45)"
                                           inputmode="numeric"
                                           maxlength="5"
                                           autocomplete="off"
                                           {{ $field->is_required ? 'required' : '' }}
                                           class="w-full pl-3.5 pr-10 py-2 text-xs font-mono bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                                    <button type="button"
                                            tabindex="-1"
                                            data-time24-trigger
                                            title="Pilih waktu format 24 jam (HH:mm)"
                                            class="absolute right-2 p-1.5 text-slate-400 hover:text-[#007c36] rounded-lg transition">
                                        <svg class="w-4 h-4 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                    </button>
                                </div>
                                <div class="text-[10px] text-slate-400 mt-0.5">Format 24 jam (00:00 &ndash; 23:59)</div>
                                @break

                            @case('select')
                                <select name="{{ $field->name }}" 
                                        {{ $field->is_required ? 'required' : '' }}
                                        class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                                    <option value="">-- Pilih {{ $field->label }} --</option>
                                    @if(is_array($field->options))
                                        @foreach($field->options as $opt)
                                            <option value="{{ $opt['value'] ?? $opt['label'] }}" {{ $fieldVal == ($opt['value'] ?? $opt['label']) ? 'selected' : '' }}>
                                                {{ $opt['label'] ?? $opt['value'] }}
                                            </option>
                                        @endforeach
                                    @endif
                                </select>
                                @break

                            @case('radio')
                                <div class="space-y-1.5 pt-1">
                                    @if(is_array($field->options))
                                        @foreach($field->options as $opt)
                                            <label class="flex items-center space-x-2 text-xs text-slate-700 cursor-pointer">
                                                <input type="radio" name="{{ $field->name }}" value="{{ $opt['value'] ?? $opt['label'] }}"
                                                       {{ $fieldVal == ($opt['value'] ?? $opt['label']) ? 'checked' : '' }}
                                                       {{ $field->is_required ? 'required' : '' }}
                                                       class="text-[#007c36] focus:ring-[#007c36]">
                                                <span>{{ $opt['label'] ?? $opt['value'] }}</span>
                                            </label>
                                        @endforeach
                                    @endif
                                </div>
                                @break

                            @case('checkbox')
                                <div class="pt-1">
                                    <label class="flex items-center space-x-2 text-xs text-slate-700 cursor-pointer">
                                        <input type="checkbox" name="{{ $field->name }}" value="1" 
                                               {{ $fieldVal ? 'checked' : '' }}
                                               class="rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                                        <span>{{ $field->placeholder ?: 'Ya, saya menyetujui pernyataan ini' }}</span>
                                    </label>
                                </div>
                                @break

                            @case('multiple_checkbox')
                                @if($field->name === 'persetujuan_ketentuan_fbpd')
                                    <input type="hidden" name="persetujuan_ketentuan_fbpd_required" value="1">
                                    <div class="mb-3 rounded-xl border border-amber-300 bg-amber-50/70 p-3.5 text-xs text-slate-800 space-y-1.5">
                                        <div class="bg-[#fef08a] text-slate-950 font-black uppercase tracking-wide text-[11px] px-2.5 py-1 rounded">KETENTUAN &amp; KEWAJIBAN KARYAWAN</div>
                                        <ol class="list-decimal pl-4 space-y-1 text-[11.5px] leading-relaxed">
                                            <li><strong>WAJIB melampirkan ITINERARY PERDIN</strong> (format dari HRD) yang telah di-approve oleh atasan.</li>
                                            <li>Totalan perdin <strong>WAJIB dilampiri LAPORAN PERJALANAN DINAS</strong> yang ditandatangani oleh atasan, paling lambat 3 hari kerja dari tanggal kembali.</li>
                                            <li>Tetap melakukan absensi sesuai ketentuan perusahaan. Apabila melakukan tugas di luar kantor, karyawan wajib melapor dan mengikuti prosedur absensi yang berlaku.</li>
                                        </ol>
                                    </div>
                                @endif
                                <div class="space-y-1.5 pt-1">
                                    @php $checkedVals = is_array($fieldVal) ? $fieldVal : []; @endphp
                                    @if(is_array($field->options))
                                        @foreach($field->options as $opt)
                                            @php $val = $opt['value'] ?? $opt['label']; @endphp
                                            <label class="flex items-center space-x-2 text-xs text-slate-700 cursor-pointer {{ $field->name === 'persetujuan_ketentuan_fbpd' ? 'font-semibold text-slate-900' : '' }}">
                                                <input type="checkbox" name="{{ $field->name }}[]" value="{{ $val }}"
                                                       {{ in_array($val, $checkedVals) ? 'checked' : '' }}
                                                       {{ $field->name === 'persetujuan_ketentuan_fbpd' ? 'data-fbpd-agree="1"' : '' }}
                                                       class="rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                                                <span>{{ $opt['label'] ?? $val }}</span>
                                            </label>
                                        @endforeach
                                    @endif
                                </div>
                                @break

                            @case('employee_selector')
                                <select name="{{ $field->name }}" 
                                        id="field_{{ $field->name }}"
                                        {{ $field->is_required ? 'required' : '' }}
                                        class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                                    <option value="">-- Pilih Pegawai --</option>
                                    @foreach($divisionEmployees as $emp)
                                        <option value="{{ $emp->id }}"
                                                data-nip="{{ $emp->employee_id ?? '' }}"
                                                data-position="{{ $emp->position?->name ?? '' }}"
                                                data-department="{{ $emp->department?->name ?? '' }}"
                                                data-division="{{ $emp->division?->name ?? '' }}"
                                                {{ ((string) $fieldVal === (string) $emp->id || strcasecmp((string) $fieldVal, (string) $emp->name) === 0) ? 'selected' : '' }}>
                                            {{ $emp->name }} ({{ $emp->employee_id }}) - {{ $emp->position?->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @if($field->name === 'pegawai_pengganti')
                                    <div class="flex items-start space-x-1.5 mt-1.5 text-[11px] text-amber-800 bg-amber-50 p-2 rounded-lg border border-amber-200">
                                        <svg class="w-4 h-4 flex-shrink-0 text-amber-600 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                        <span><strong>Alur Persetujuan Handover:</strong> Pegawai pengganti yang dipilih wajib memeriksa dan menandatangani/menyetujui serah terima tugas (Tahap 1) terlebih dahulu sebelum diteruskan ke General Manager.</span>
                                    </div>
                                @elseif($field->name === 'penerima_tugas_nama')
                                    <span class="text-[10px] text-blue-600">Terbatas pada pegawai sedivisi ({{ $representedUser->division?->name ?? $user->division?->name }}). NIP &amp; Jabatan terisi otomatis dan dapat disesuaikan.</span>
                                    <script>
                                        document.addEventListener('DOMContentLoaded', function () {
                                            const sel = document.getElementById('field_penerima_tugas_nama');
                                            if (!sel) return;
                                            const syncRecipientMeta = () => {
                                                const opt = sel.options[sel.selectedIndex];
                                                const nipInput = document.querySelector('input[name="penerima_tugas_nip"]');
                                                const posInput = document.querySelector('input[name="penerima_tugas_jabatan"]');
                                                if (!opt || !opt.value) {
                                                    if (nipInput) nipInput.value = '';
                                                    if (posInput) posInput.value = '';
                                                    return;
                                                }
                                                if (nipInput) nipInput.value = opt.dataset.nip || '';
                                                if (posInput) posInput.value = opt.dataset.position || '';
                                            };
                                            sel.addEventListener('change', syncRecipientMeta);
                                        });
                                    </script>
                                @else
                                    <span class="text-[10px] text-blue-600">Terbatas pada pegawai dalam divisi Anda: {{ $representedUser->division?->name ?? $user->division?->name }}</span>
                                @endif
                                @break

                            @case('department_selector')
                                <select name="{{ $field->name }}" 
                                        {{ $field->is_required ? 'required' : '' }}
                                        class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                                    <option value="">-- Pilih Departemen --</option>
                                    @foreach($allDepartments as $d)
                                        <option value="{{ $d->id }}" {{ $fieldVal == $d->id ? 'selected' : '' }}>
                                            {{ $d->name }} ({{ $d->division?->name }})
                                        </option>
                                    @endforeach
                                </select>
                                @break

                            @case('division_selector')
                                <select name="{{ $field->name }}" 
                                        {{ $field->is_required ? 'required' : '' }}
                                        class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                                    <option value="">-- Pilih Divisi --</option>
                                    @foreach($allDivisions as $div)
                                        <option value="{{ $div->id }}" {{ $fieldVal == $div->id ? 'selected' : '' }}>
                                            {{ $div->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @break

                            @case('file')
                            @case('attachment')
                                <input type="file" name="{{ $field->name }}" 
                                       {{ $field->is_required && empty($fieldVal) ? 'required' : '' }}
                                       class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                                @if(!empty($fieldVal))
                                    <span class="text-[10px] text-emerald-600 block mt-1">File telah terlampir sebelumnya: {{ basename($fieldVal) }}</span>
                                @endif
                                @break

                            @case('hidden')
                                <input type="hidden" name="{{ $field->name }}" value="{{ $fieldVal }}">
                                @break

                            @case('table_repeater')
                                <!-- Dynamic Table Repeater using Alpine.js -->
                                @php
                                    $repeaterCols = is_array($field->repeater_columns) && !empty($field->repeater_columns)
                                        ? $field->repeater_columns
                                        : [
                                            ['name' => 'item_name', 'label' => 'Nama Item', 'type' => 'text'],
                                            ['name' => 'qty', 'label' => 'Qty', 'type' => 'number'],
                                            ['name' => 'unit', 'label' => 'Satuan', 'type' => 'text'],
                                            ['name' => 'notes', 'label' => 'Keterangan', 'type' => 'text'],
                                        ];

                                    if (is_array($fieldVal) && !empty($fieldVal)) {
                                        $initialRows = array_values($fieldVal);
                                    } elseif (is_scalar($fieldVal) && trim((string) $fieldVal) !== '' && \App\Models\FormSubmission::parseNumericValue($fieldVal) > 0 && $field->name === 'biaya_lain_lain') {
                                        $initialRows = [['nama_biaya' => 'Biaya Lain-lain', 'nominal' => \App\Models\FormSubmission::parseNumericValue($fieldVal)]];
                                    } else {
                                        $initialRows = [[]];
                                    }

                                    $sumColName = null;
                                    $repeaterDateCols = [];
                                    $repeaterTimeCols = [];
                                    foreach ($repeaterCols as $rc) {
                                        $rcName = (string) ($rc['name'] ?? '');
                                        $rcType = (string) ($rc['type'] ?? 'text');
                                        if (!$sumColName && ($rcType === 'currency' || in_array($rcName, ['nominal', 'biaya', 'subtotal'], true))) {
                                            $sumColName = $rcName;
                                        }
                                        if ($rcType === 'date' || \App\Models\FormSubmission::isDateFieldOrName(null, $rcName)) {
                                            $repeaterDateCols[] = $rcName;
                                        }
                                        if ($rcType === 'time' || \App\Models\FormSubmission::isTimeFieldOrName(null, $rcName)) {
                                            $repeaterTimeCols[] = $rcName;
                                        }
                                    }
                                @endphp

                                <div x-data="{
                                    fieldName: {{ json_encode($field->name) }},
                                    rows: {{ json_encode($initialRows) }},
                                    sumCol: {{ json_encode($sumColName) }},
                                    dateCols: {{ json_encode($repeaterDateCols) }},
                                    timeCols: {{ json_encode($repeaterTimeCols) }},
                                    get totalSum() {
                                        if (!this.sumCol) return 0;
                                        return this.rows.reduce((sum, row) => {
                                            const v = window.SLIParseNumber ? window.SLIParseNumber(row[this.sumCol]) : (parseFloat(row[this.sumCol]) || 0);
                                            return sum + v;
                                        }, 0);
                                    },
                                    formatRupiah(num) {
                                        if (window.SLIFormatRupiah) {
                                            return window.SLIFormatRupiah(num || 0, 2);
                                        }
                                        return 'Rp ' + (num || 0);
                                    },
                                    terbilangRupiah(num) {
                                        if (window.SLITerbilang) {
                                            return window.SLITerbilang(num || 0);
                                        }
                                        return '';
                                    },
                                    toIsoDate(val) {
                                        return window.SLIDatePicker ? window.SLIDatePicker.parseIso(val) : '';
                                    },
                                    toDmyDate(val) {
                                        if (!val) return '';
                                        if (window.SLIDatePicker) {
                                            const dmy = window.SLIDatePicker.formatDmy(val);
                                            if (dmy) return dmy;
                                        }
                                        return String(val);
                                    },
                                    to24hTime(val) {
                                        if (!val) return '';
                                        if (window.SLITimePicker) {
                                            const t = window.SLITimePicker.parse24h(val);
                                            if (t) return t;
                                        }
                                        return String(val);
                                    },
                                    formatDateCellInput(row, col, e) {
                                        const isDelete = Boolean(e && e.inputType && e.inputType.startsWith('delete'));
                                        const target = e && e.target ? e.target : null;
                                        const atEnd = target ? target.selectionStart === target.value.length : false;
                                        const raw = row[col] || '';
                                        if (window.SLIDatePicker) {
                                            const next = window.SLIDatePicker.formatTyping(raw, isDelete, atEnd);
                                            if (next !== raw) {
                                                row[col] = next;
                                            }
                                            if (target) {
                                                const trimmed = next.trim();
                                                if (trimmed !== '' && !window.SLIDatePicker.parseIso(trimmed)) {
                                                    target.setCustomValidity('Tanggal tidak valid. Gunakan format dd/mm/yyyy.');
                                                } else {
                                                    target.setCustomValidity('');
                                                }
                                            }
                                        }
                                    },
                                    padDateCellBlur(row, col, e) {
                                        const target = e && e.target ? e.target : null;
                                        const raw = (row[col] || '').trim();
                                        if (raw === '') {
                                            if (target) target.setCustomValidity('');
                                            return;
                                        }
                                        if (window.SLIDatePicker) {
                                            const iso = window.SLIDatePicker.parseIso(raw);
                                            if (iso) {
                                                row[col] = window.SLIDatePicker.formatDmy(iso);
                                                if (target) target.setCustomValidity('');
                                            }
                                        }
                                    },
                                    formatTimeCellInput(row, col, e) {
                                        const isDelete = Boolean(e && e.inputType && e.inputType.startsWith('delete'));
                                        const target = e && e.target ? e.target : null;
                                        const atEnd = target ? target.selectionStart === target.value.length : false;
                                        const raw = row[col] || '';
                                        if (window.SLITimePicker) {
                                            const next = window.SLITimePicker.formatTyping(raw, isDelete, atEnd);
                                            if (next !== raw) {
                                                row[col] = next;
                                            }
                                            if (target) {
                                                const trimmed = next.trim();
                                                if (trimmed !== '' && (!/^\d{2}:\d{2}$/.test(trimmed) || !window.SLITimePicker.parse24h(trimmed))) {
                                                    target.setCustomValidity('Gunakan format jam 24 jam HH:mm (contoh: 08:30).');
                                                } else {
                                                    target.setCustomValidity('');
                                                }
                                            }
                                        }
                                    },
                                    padTimeCellBlur(row, col, e) {
                                        const target = e && e.target ? e.target : null;
                                        const raw = (row[col] || '').trim();
                                        if (raw === '') {
                                            if (target) target.setCustomValidity('');
                                            return;
                                        }
                                        if (window.SLITimePicker) {
                                            const norm = window.SLITimePicker.parse24h(raw);
                                            if (norm) {
                                                row[col] = norm;
                                                if (target) target.setCustomValidity('');
                                            }
                                        }
                                    },
                                    openRowDatePicker(btnEl) {
                                        const native = btnEl.querySelector('input[type=date]');
                                        if (!native) return;
                                        if (typeof native.showPicker === 'function') {
                                            try {
                                                native.showPicker();
                                                return;
                                            } catch (err) {}
                                        }
                                        native.focus();
                                        native.click();
                                    },
                                    syncTotalField() {
                                        if (this.sumCol) {
                                            if (this.fieldName === 'rincian_biaya' || this.fieldName !== 'biaya_lain_lain') {
                                                const totalField = document.querySelector('input[name=total_biaya]');
                                                if (totalField) {
                                                    totalField.value = this.totalSum;
                                                    totalField.dispatchEvent(new Event('input', { bubbles: true }));
                                                    totalField.dispatchEvent(new Event('change', { bubbles: true }));
                                                }
                                            }
                                            window.dispatchEvent(new CustomEvent('sli:repeater-sum-updated', {
                                                detail: { fieldName: this.fieldName, totalSum: this.totalSum }
                                            }));
                                        }
                                    },
                                    init() {
                                        this.rows.forEach((row) => {
                                            this.dateCols.forEach((col) => {
                                                if (row[col]) {
                                                    row[col] = this.toDmyDate(row[col]);
                                                }
                                            });
                                            this.timeCols.forEach((col) => {
                                                if (row[col]) {
                                                    row[col] = this.to24hTime(row[col]);
                                                }
                                            });
                                        });
                                        this.$watch('rows', () => this.syncTotalField(), { deep: true });
                                        this.$nextTick(() => this.syncTotalField());
                                    },
                                    addRow() {
                                        this.rows.push({});
                                        this.$nextTick(() => this.syncTotalField());
                                    },
                                    removeRow(index) {
                                        if (this.rows.length > 1) {
                                            this.rows.splice(index, 1);
                                            this.$nextTick(() => this.syncTotalField());
                                        }
                                    }
                                }"
                                     data-repeater-field="{{ $field->name }}"
                                     :data-repeater-sum="totalSum"
                                     class="space-y-3">
                                    <div class="border border-slate-200 rounded-xl overflow-x-auto shadow-xs">
                                        <table class="w-full min-w-[600px] text-left text-xs">
                                            <thead class="bg-[#f7f5ef] text-slate-700 font-bold border-b border-slate-200">
                                                <tr>
                                                    <th class="py-2 px-3 w-10 text-center">#</th>
                                                    @foreach($repeaterCols as $col)
                                                        <th class="py-2 px-3">{{ $col['label'] }}</th>
                                                    @endforeach
                                                    <th class="py-2 px-3 w-16 text-center">Hapus</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100">
                                                <template x-for="(row, rIndex) in rows" :key="rIndex">
                                                    <tr class="hover:bg-slate-50">
                                                        <td class="py-2 px-3 text-center text-slate-400 font-mono text-[11px]" x-text="rIndex + 1"></td>
                                                        @foreach($repeaterCols as $col)
                                                            @php
                                                                $colType = $col['type'] ?? 'text';
                                                                $colName = (string) ($col['name'] ?? '');
                                                                $colInputType = $colType === 'currency' ? 'number' : $colType;
                                                                $isRepeaterDateCol = ($colType === 'date' || \App\Models\FormSubmission::isDateFieldOrName(null, $colName));
                                                                $isRepeaterTimeCol = ($colType === 'time' || \App\Models\FormSubmission::isTimeFieldOrName(null, $colName));
                                                            @endphp
                                                            <td class="py-2 px-3">
                                                                @if($colType === 'currency')
                                                                    <div class="relative">
                                                                        <span class="absolute inset-y-0 left-0 flex items-center pl-2.5 text-[11px] font-bold text-slate-400">Rp</span>
                                                                        <input type="number"
                                                                               min="0"
                                                                               step="any"
                                                                               :name="'{{ $field->name }}[' + rIndex + '][{{ $col['name'] }}]'"
                                                                               x-model="row.{{ $col['name'] }}"
                                                                               class="w-full pl-8 pr-2.5 py-1.5 text-xs bg-slate-50 border border-slate-300 rounded-lg focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#007c36] font-mono text-right"
                                                                               placeholder="0">
                                                                    </div>
                                                                @elseif($isRepeaterDateCol)
                                                                    <div class="relative flex items-center min-w-[130px]">
                                                                        <input type="text"
                                                                               :name="'{{ $field->name }}[' + rIndex + '][{{ $col['name'] }}]'"
                                                                               x-model="row.{{ $col['name'] }}"
                                                                               @input="formatDateCellInput(row, '{{ $col['name'] }}', $event)"
                                                                               @blur="padDateCellBlur(row, '{{ $col['name'] }}', $event)"
                                                                               inputmode="numeric"
                                                                               maxlength="10"
                                                                               autocomplete="off"
                                                                               class="w-full pl-2.5 pr-8 py-1.5 text-xs font-mono bg-slate-50 border border-slate-300 rounded-lg focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#007c36]"
                                                                               placeholder="dd/mm/yyyy">
                                                                        <div class="absolute inset-y-0 right-0 flex items-center pr-1.5">
                                                                            <button type="button"
                                                                                    tabindex="-1"
                                                                                    @click="openRowDatePicker($el)"
                                                                                    title="Pilih tanggal (dd/mm/yyyy)"
                                                                                    class="relative p-1 text-slate-400 hover:text-[#007c36] rounded transition overflow-hidden">
                                                                                <svg class="w-3.5 h-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                                                </svg>
                                                                                <input type="date"
                                                                                       tabindex="-1"
                                                                                       :value="toIsoDate(row.{{ $col['name'] }})"
                                                                                       @change="row.{{ $col['name'] }} = toDmyDate($event.target.value); $el.closest('td')?.querySelector('input[type=text]')?.setCustomValidity('')"
                                                                                       class="absolute inset-0 w-full h-full opacity-0 pointer-events-none">
                                                                            </button>
                                                                        </div>
                                                                    </div>
                                                                @elseif($isRepeaterTimeCol)
                                                                    <input type="text"
                                                                           :name="'{{ $field->name }}[' + rIndex + '][{{ $col['name'] }}]'"
                                                                           x-model="row.{{ $col['name'] }}"
                                                                           @input="formatTimeCellInput(row, '{{ $col['name'] }}', $event)"
                                                                           @blur="padTimeCellBlur(row, '{{ $col['name'] }}', $event)"
                                                                           inputmode="numeric"
                                                                           maxlength="5"
                                                                           autocomplete="off"
                                                                           class="w-full min-w-[85px] px-2.5 py-1.5 text-xs font-mono bg-slate-50 border border-slate-300 rounded-lg focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#007c36]"
                                                                           placeholder="HH:mm">
                                                                @else
                                                                    <input type="{{ $colInputType }}"
                                                                           :name="'{{ $field->name }}[' + rIndex + '][{{ $col['name'] }}]'"
                                                                           x-model="row.{{ $col['name'] }}"
                                                                           class="w-full px-2.5 py-1.5 text-xs bg-slate-50 border border-slate-300 rounded-lg focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#007c36]"
                                                                           placeholder="{{ $col['label'] }}">
                                                                @endif
                                                            </td>
                                                        @endforeach
                                                        <td class="py-2 px-3 text-center">
                                                            <button type="button" @click="removeRow(rIndex)" class="text-rose-500 hover:text-rose-700 font-bold text-base leading-none">
                                                                &times;
                                                            </button>
                                                        </td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                            @if($sumColName)
                                                <tfoot class="bg-emerald-50/70 border-t-2 border-emerald-200">
                                                    <tr>
                                                        <td colspan="{{ count($repeaterCols) }}" class="py-2 px-3 text-right font-bold text-slate-800 uppercase tracking-wide text-[11px]">
                                                            Subtotal Rincian (Otomatis)
                                                        </td>
                                                        <td class="py-2 px-3 font-black text-[#007c36] font-mono text-right text-sm whitespace-nowrap" x-text="formatRupiah(totalSum)"></td>
                                                        <td></td>
                                                    </tr>
                                                    <tr class="bg-[#fbf9f5] border-t border-emerald-200/70">
                                                        <td colspan="{{ count($repeaterCols) + 2 }}" class="py-1.5 px-3 text-right text-[11px] text-slate-600">
                                                            <span class="font-bold">Terbilang:</span>
                                                            <span class="italic font-semibold text-slate-800" x-text="terbilangRupiah(totalSum)"></span>
                                                        </td>
                                                    </tr>
                                                </tfoot>
                                            @endif
                                        </table>
                                    </div>

                                    <button type="button" @click="addRow()" class="px-3 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-semibold rounded-lg border border-blue-200 inline-flex items-center space-x-1 transition">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                        <span>Tambah Baris Baru</span>
                                    </button>
                                </div>
                                @break

                            @default
                                <input type="text" name="{{ $field->name }}" value="{{ $fieldVal }}" class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl">
                        @endswitch

                        @if($field->help_text)
                            <p class="text-[10px] text-slate-400">{{ $field->help_text }}</p>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($formType->code === 'FPRD')
                @php
                    $rawExistingBodIds = $existingValues['fprd_bod_user_ids'] ?? [];
                    if (is_string($rawExistingBodIds)) {
                        $decodedExistingBodIds = json_decode($rawExistingBodIds, true);
                        $rawExistingBodIds = is_array($decodedExistingBodIds) ? $decodedExistingBodIds : [];
                    }
                    $selectedBodIds = collect(old('fprd_bod_user_ids', is_array($rawExistingBodIds) ? $rawExistingBodIds : []))
                        ->map(fn ($id): int => (int) $id)
                        ->filter()
                        ->all();
                    $selectedUseBod = strtolower((string) old('fprd_use_bod', $existingValues['fprd_use_bod'] ?? (!empty($selectedBodIds) ? 'ya' : 'tidak')));
                    if (!in_array($selectedUseBod, ['ya', 'tidak'], true)) {
                        $selectedUseBod = 'tidak';
                    }
                @endphp
                <div class="pt-4 border-t border-slate-200 space-y-3" x-data="{ useBod: '{{ $selectedUseBod }}' }">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-[#007c36] flex items-center space-x-2">
                            <span class="w-1.5 h-3 bg-[#007c36] rounded-full"></span>
                            <span>Pengaturan Persetujuan BOD (Direksi) <span class="text-rose-500">*</span></span>
                        </h3>
                        <span class="text-[10px] font-semibold text-slate-500">Opsional sesuai kebutuhan pengajuan dana</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="flex items-start space-x-3 p-3.5 rounded-xl border cursor-pointer transition"
                               :class="useBod === 'tidak' ? 'border-[#007c36] bg-emerald-50/50 ring-1 ring-[#007c36]' : 'border-slate-200 bg-slate-50/70 hover:bg-slate-50'">
                            <input type="radio" name="fprd_use_bod" value="tidak" x-model="useBod" class="mt-0.5 text-[#007c36] focus:ring-[#007c36]">
                            <div class="text-xs">
                                <span class="font-bold text-slate-900 block">Tidak Menggunakan Persetujuan BOD</span>
                            </div>
                        </label>

                        <label class="flex items-start space-x-3 p-3.5 rounded-xl border cursor-pointer transition"
                               :class="useBod === 'ya' ? 'border-[#007c36] bg-emerald-50/50 ring-1 ring-[#007c36]' : 'border-slate-200 bg-slate-50/70 hover:bg-slate-50'">
                            <input type="radio" name="fprd_use_bod" value="ya" x-model="useBod" class="mt-0.5 text-[#007c36] focus:ring-[#007c36]">
                            <div class="text-xs">
                                <span class="font-bold text-slate-900 block">Ya, Menggunakan Persetujuan BOD (Direksi)</span>
                                <span class="text-[11px] text-slate-500">Pilih satu atau lebih anggota Direksi (BOD) yang berwenang menyetujui.</span>
                            </div>
                        </label>
                    </div>

                    <div x-show="useBod === 'ya'" x-cloak class="p-4 rounded-xl bg-[#fbf9f5] border border-amber-200/90 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                            <span class="text-xs font-bold text-slate-800">Pilih BOD (Direksi) Penyetuju <span class="text-rose-500">*</span></span>
                            <span class="text-[10px] font-medium text-amber-800 bg-amber-100/80 px-2 py-0.5 rounded-full border border-amber-200 self-start sm:self-auto">
                                Bisa memilih lebih dari 1 BOD (Direksi)
                            </span>
                        </div>

                        @if(isset($bodUsers) && $bodUsers->isNotEmpty())
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                                @foreach($bodUsers as $bodUser)
                                    <label class="flex items-start space-x-2.5 p-3 rounded-xl bg-white border border-slate-200 hover:border-[#007c36] cursor-pointer transition shadow-2xs">
                                        <input type="checkbox"
                                               name="fprd_bod_user_ids[]"
                                               value="{{ $bodUser->id }}"
                                               :disabled="useBod !== 'ya'"
                                               {{ in_array((int) $bodUser->id, $selectedBodIds, true) ? 'checked' : '' }}
                                               class="mt-0.5 rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                                        <div class="min-w-0">
                                            <span class="text-xs font-bold text-slate-900 block truncate">{{ $bodUser->name }}</span>
                                            <span class="text-[10px] text-slate-500 block truncate">{{ $bodUser->position?->name ?? 'Direksi' }}</span>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        @else
                            <div class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-700">
                                Belum ada akun BOD (Direksi) aktif yang terdaftar dalam sistem.
                            </div>
                        @endif

                        @error('fprd_bod_user_ids')
                            <p class="text-[11px] font-semibold text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            @endif
        </div>

        <!-- SECTION 2.5: Universal File Attachments (Optional, max 2MB) -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4" x-data="attachmentHandler()">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-200 pb-3">
                <div class="flex items-center space-x-2">
                    <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Lampiran Berkas Pendukung <span class="text-slate-400 font-normal normal-case">(Opsional)</span></h2>
                </div>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-blue-50 text-blue-700 border border-blue-200 self-start sm:self-auto">
                    Maks. 2MB per file &bull; PDF, JPG, PNG, DOC, XLS
                </span>
            </div>

            <p class="text-xs text-slate-500">
                Unggah berkas atau dokumen pendukung seperti invoice, nota pembelian, foto fisik, surat dokter, tiket perjalanan, atau scan dokumen terkait bila diperlukan.
            </p>

            @if($submission && $submission->attachments->isNotEmpty())
                <!-- Existing Attachments if Editing Draft -->
                <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl space-y-2">
                    <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wider block">Berkas yang Sudah Terlampir:</span>
                    <div class="divide-y divide-slate-200">
                        @foreach($submission->attachments as $att)
                            <div class="py-2 flex items-center justify-between text-xs">
                                <div class="flex items-center space-x-2">
                                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                    <span class="font-medium text-slate-800">{{ $att->file_name }}</span>
                                    <span class="text-[10px] text-slate-400 font-mono">({{ number_format($att->file_size / 1024, 1) }} KB)</span>
                                </div>
                                <label class="inline-flex items-center space-x-1.5 text-rose-600 hover:text-rose-700 cursor-pointer">
                                    <input type="checkbox" name="remove_attachments[]" value="{{ $att->id }}" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                    <span class="text-[11px] font-semibold">Hapus berkas ini</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- File Upload Drop Area -->
            <div class="border-2 border-dashed border-slate-300 hover:border-[#007c36] rounded-xl p-5 text-center transition bg-slate-50/50 hover:bg-slate-50">
                <input type="file" name="lampiran[]" id="lampiranInput" multiple
                       accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"
                       @change="handleFiles($event)"
                       class="hidden">
                <label for="lampiranInput" class="cursor-pointer block">
                    <div class="mx-auto w-10 h-10 rounded-full bg-blue-50 text-[#007c36] flex items-center justify-center mb-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path></svg>
                    </div>
                    <span class="text-xs font-bold text-[#007c36] hover:underline">Klik di sini untuk memilih berkas</span>
                    <span class="text-xs text-slate-500"> dari perangkat Anda</span>
                    <p class="text-[11px] text-slate-400 mt-1">Format didukung: PDF, DOC, DOCX, XLS, XLSX, JPG, JPEG, PNG (Maksimal 2MB per berkas)</p>
                </label>
            </div>

            <!-- Error Alert -->
            <div x-show="errorMessage" x-cloak class="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-700 flex items-start space-x-2">
                <svg class="w-4 h-4 text-rose-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span x-text="errorMessage"></span>
            </div>

            <!-- Selected Files Preview -->
            <template x-if="selectedFiles.length > 0">
                <div class="space-y-1.5 pt-1">
                    <span class="text-[11px] font-bold text-slate-700 block">Berkas Baru Siap Diunggah:</span>
                    <div class="space-y-1.5">
                        <template x-for="(file, index) in selectedFiles" :key="index">
                            <div class="flex items-center justify-between p-2.5 bg-blue-50/60 border border-blue-200 rounded-xl text-xs">
                                <div class="flex items-center space-x-2 min-w-0 pr-2">
                                    <svg class="w-4 h-4 text-blue-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                    <span class="font-semibold text-slate-800 truncate" x-text="file.name"></span>
                                    <span class="text-[10px] text-slate-500 font-mono" x-text="'(' + file.sizeFormatted + ')'"></span>
                                </div>
                                <span class="text-[10px] text-emerald-700 font-bold px-2 py-0.5 bg-emerald-100/70 border border-emerald-300 rounded-md">Valid &le; 2MB</span>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        <!-- SECTION 3: Action Buttons (Draft / Submit / HR Update) -->
        @if($isHrEdit)
            <div x-data="{
                    hrConfirmModalOpen: false,
                    hrSubmitting: false,
                    openConfirm() {
                        const form = document.getElementById('dynamicForm');
                        if (form && typeof form.reportValidity === 'function' && !form.reportValidity()) {
                            return;
                        }
                        this.hrConfirmModalOpen = true;
                    },
                    submitHrForm() {
                        if (this.hrSubmitting) {
                            return;
                        }
                        const form = document.getElementById('dynamicForm');
                        if (form && typeof form.reportValidity === 'function' && !form.reportValidity()) {
                            this.hrConfirmModalOpen = false;
                            return;
                        }
                        this.hrSubmitting = true;
                        form.submit();
                    }
                 }"
                 class="bg-blue-50 rounded-2xl p-5 sm:p-6 border-2 border-blue-300 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4"
                 style="background-color: #eff6ff; border-color: #93c5fd;">
                <div class="flex items-start space-x-3 bg-blue-100/80 border border-blue-300 rounded-xl p-3.5 max-w-xl"
                     style="background-color: #dbeafe; border-color: #93c5fd;">
                    <svg class="w-5 h-5 text-blue-700 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <p class="text-xs text-blue-950 leading-relaxed">
                        <span class="font-bold text-blue-800">Catatan Edit HR:</span> Perubahan akan langsung memperbarui data dokumen di database tanpa mengubah pembuat asli maupun urutan approval yang berjalan.
                    </p>
                </div>

                <div class="flex flex-wrap sm:flex-nowrap items-center gap-3 w-full md:w-auto justify-end flex-shrink-0">
                    <a href="{{ request()->query('from') === 'show' ? route('submissions.show', $submission->id) : route('verifier.review', $submission->id) }}"
                       class="w-full sm:w-auto px-5 py-2.5 bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 font-semibold rounded-xl text-xs shadow-xs transition text-center whitespace-nowrap">
                        Batal
                    </a>
                    <button type="button"
                            @click="openConfirm()"
                            class="w-full sm:w-auto px-6 py-2.5 bg-red-600 hover:bg-red-700 active:bg-red-800 text-white font-bold rounded-xl text-xs shadow-md transition flex items-center justify-center space-x-1.5 text-center whitespace-nowrap cursor-pointer"
                            style="background-color: #dc2626; color: #ffffff;">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                        <span>Simpan Perubahan (HR)</span>
                    </button>
                </div>

                <!-- MODAL: Konfirmasi Simpan Perubahan (HR) -->
                <div x-show="hrConfirmModalOpen"
                     x-cloak
                     @keydown.escape.window="if (!hrSubmitting) hrConfirmModalOpen = false"
                     class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
                    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-blue-200 space-y-4"
                         @click.away="if (!hrSubmitting) hrConfirmModalOpen = false">
                        <div class="flex items-center space-x-3 border-b border-slate-200 pb-3">
                            <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Konfirmasi Simpan Perubahan</h3>
                                <p class="text-[11px] font-mono text-blue-700">{{ $submission->document_number }}</p>
                            </div>
                        </div>

                        <p class="text-xs text-slate-600 leading-relaxed">
                            Apakah Anda yakin ingin menyimpan perubahan pada form ini? Seluruh perubahan yang dilakukan akan langsung memperbarui data dokumen.
                        </p>

                        <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-100">
                            <button type="button"
                                    @click="if (!hrSubmitting) hrConfirmModalOpen = false"
                                    :disabled="hrSubmitting"
                                    class="px-4 py-2 bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 text-xs font-semibold rounded-xl transition disabled:opacity-50">
                                Batal
                            </button>
                            <button type="button"
                                    @click="submitHrForm()"
                                    :disabled="hrSubmitting"
                                    class="px-5 py-2 bg-red-600 hover:bg-red-700 active:bg-red-800 text-white text-xs font-bold rounded-xl shadow-md transition flex items-center space-x-2 disabled:opacity-60 cursor-pointer"
                                    style="background-color: #dc2626; color: #ffffff;">
                                <svg x-show="hrSubmitting" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                </svg>
                                <span x-text="hrSubmitting ? 'Menyimpan...' : 'Ya, Simpan Perubahan'"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @elseif($isOwnerSubmittedEdit)
            <div class="bg-amber-50/70 rounded-2xl p-5 sm:p-6 border border-amber-300 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4 overflow-hidden">
                <div class="text-xs text-amber-950 max-w-xl leading-relaxed">
                    <span class="font-bold text-amber-900">Catatan Edit Pengajuan:</span> Perubahan data dan lampiran akan langsung memperbarui dokumen #{{ $submission->document_number }} tanpa membuat pengajuan baru maupun mengubah antrean persetujuan.
                </div>

                <div class="flex flex-wrap sm:flex-nowrap items-center gap-3 w-full md:w-auto justify-end flex-shrink-0">
                    <a href="{{ route('submissions.show', $submission->id) }}"
                       class="w-full sm:w-auto px-5 py-2.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold rounded-xl text-xs shadow-xs transition text-center whitespace-nowrap">
                        Batal
                    </a>

                    <button type="submit" name="action" value="owner_update"
                            class="w-full sm:w-auto px-6 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center justify-center space-x-1.5 text-center whitespace-nowrap">
                        <span>Simpan Perubahan</span>
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    </button>
                </div>
            </div>
        @else
            <div class="bg-white rounded-2xl p-5 sm:p-6 border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4 overflow-hidden">
                <div class="text-xs text-slate-500 max-w-xl leading-relaxed">
                    <span class="font-semibold text-slate-700">Catatan Pengajuan:</span> Draft dapat diedit dan dihapus kapan saja. Pengajuan yang disubmit akan langsung masuk ke antrean approval berjenjang.
                </div>

                <div class="flex flex-wrap sm:flex-nowrap items-center gap-3 w-full md:w-auto justify-end flex-shrink-0">
                    <button type="submit" name="action" value="draft"
                            class="w-full sm:w-auto px-5 py-2.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold rounded-xl text-xs shadow-xs transition text-center whitespace-nowrap">
                        Simpan sebagai Draft
                    </button>

                    <button type="submit" name="action" value="submit"
                            onclick="return confirm('Apakah Anda yakin data formulir sudah lengkap dan siap diajukan untuk proses approval?');"
                            class="w-full sm:w-auto px-6 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center justify-center space-x-1.5 text-center whitespace-nowrap">
                        <span>Submit Pengajuan</span>
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                    </button>
                </div>
            </div>
        @endif
    </form>

</div>

<script>
function attachmentHandler() {
    return {
        selectedFiles: [],
        errorMessage: '',
        handleFiles(event) {
            this.errorMessage = '';
            this.selectedFiles = [];
            const files = event.target.files;
            const maxSize = 2 * 1024 * 1024; // 2MB in bytes

            for (let i = 0; i < files.length; i++) {
                const file = files[i];
                if (file.size > maxSize) {
                    const mbSize = (file.size / (1024 * 1024)).toFixed(2);
                    this.errorMessage = `Berkas "${file.name}" berukuran ${mbSize} MB, melebihi batas maksimal 2MB. Silakan pilih berkas yang lebih kecil.`;
                    event.target.value = '';
                    this.selectedFiles = [];
                    return;
                }
                this.selectedFiles.push({
                    name: file.name,
                    sizeFormatted: (file.size / 1024).toFixed(1) + ' KB'
                });
            }
        }
    };
}

document.addEventListener('DOMContentLoaded', function () {
    if (window.SLIDatePicker) {
        window.SLIDatePicker.initAll();
    }
    if (window.SLITimePicker) {
        window.SLITimePicker.initAll();
    }

    function parseIsoDateValue(val) {
        if (window.SLIDatePicker) {
            return window.SLIDatePicker.parseIso(val);
        }
        return /^\d{4}-\d{2}-\d{2}$/.test(String(val || '')) ? String(val) : '';
    }

    function parseNum(val) {
        if (window.SLIParseNumber) {
            return window.SLIParseNumber(val);
        }
        return parseFloat(val) || 0;
    }

    function formatRupiah(val) {
        if (window.SLIFormatRupiah) {
            return window.SLIFormatRupiah(val, 2);
        }
        return 'Rp ' + parseNum(val);
    }

    function formatTerbilang(val) {
        if (window.SLITerbilang) {
            return window.SLITerbilang(val);
        }
        return '';
    }

    function syncCurrencyDisplay(inputEl) {
        if (!inputEl || !inputEl.name) return;
        const val = parseNum(inputEl.value);
        const displayEl = document.getElementById('display_currency_' + inputEl.name);
        if (displayEl) {
            displayEl.textContent = formatRupiah(val);
        }
        const terbilangWrapper = document.getElementById('terbilang_currency_' + inputEl.name);
        if (terbilangWrapper) {
            const textEl = terbilangWrapper.querySelector('[data-terbilang-text]');
            if (textEl) {
                textEl.textContent = formatTerbilang(val);
            }
        }
        const previewEl = document.getElementById('preview_currency_' + inputEl.name);
        if (previewEl) {
            previewEl.textContent = formatRupiah(val);
        }
    }

    document.querySelectorAll('[data-currency-input], [data-currency-value]').forEach(el => {
        el.addEventListener('input', () => syncCurrencyDisplay(el));
        el.addEventListener('change', () => syncCurrencyDisplay(el));
        syncCurrencyDisplay(el);
    });

    const tglMulai = document.querySelector('input[name="tanggal_mulai"]');
    const tglSelesai = document.querySelector('input[name="tanggal_selesai"]');
    const jmlHari = document.querySelector('input[name="jumlah_hari"]');
    const sisaCutiInput = document.querySelector('input[name="sisa_cuti"]');
    const displayJatahTersedia = document.getElementById('displayJatahTersedia');
    const displayJatahYear = document.getElementById('displayJatahYear');
    const leaveQuotaWarning = document.getElementById('leaveQuotaWarning');
    const fpcDateRangeWarning = document.getElementById('fpcDateRangeWarning');
    const fpcCalendarBreakdown = document.getElementById('fpcCalendarBreakdown');
    const jenisCutiRadios = document.querySelectorAll('input[name="jenis_cuti"]');

    const isIzinForm = @json($formType->code === 'FPI');
    const leaveDefaultYear = '{{ isset($leaveStats) && $leaveStats ? (string) $leaveStats['year'] : date('Y') }}';
    const leaveRemainingByYear = @json($leaveStats['remainingByYear'] ?? [(string) date('Y') => 12]);
    const leaveCalendarYears = @json($leaveStats['calendarYears'] ?? ($izinCalendarYears ?? []));
    const leaveRemainingInitial = {{ isset($leaveStats) && $leaveStats ? (int) $leaveStats['remaining'] : 12 }};
    const workCalendarCalculateUrl = '{{ route('work-calendar.calculate-leave') }}';
    const excludeSubmissionId = '{{ $submission?->id ?? '' }}';
    let lastApiRequestSeq = 0;

    function getSelectedJenisCuti() {
        const checked = document.querySelector('input[name="jenis_cuti"]:checked');
        return checked ? String(checked.value).toLowerCase() : 'tahunan';
    }

    function calculateFromLocalCalendar(startIso, endIso) {
        const startDate = new Date(startIso + 'T00:00:00');
        const endDate = new Date(endIso + 'T00:00:00');
        if (endDate < startDate) {
            return null;
        }

        let totalCalendarDays = 0;
        let countedDays = 0;
        let excludedDays = 0;
        let excludedWeekend = 0;
        let excludedHoliday = 0;
        let excludedJointNoDeduct = 0;
        let excludedJointDeduct = 0;
        let missingYear = false;

        const cursor = new Date(startDate.getTime());
        let guard = 0;
        while (cursor <= endDate && guard < 400) {
            totalCalendarDays++;
            const yStr = String(cursor.getFullYear());
            const mNum = cursor.getMonth() + 1;
            const mPad = String(mNum).padStart(2, '0');
            const dPad = String(cursor.getDate()).padStart(2, '0');
            const ymd = `${yStr}-${mPad}-${dPad}`;

            const yearCfg = leaveCalendarYears[yStr];
            if (!yearCfg) {
                missingYear = true;
                countedDays++;
            } else {
                const isActive = !!(yearCfg.active_months && yearCfg.active_months[mNum]);
                if (!isActive) {
                    countedDays++;
                } else {
                    const ov = yearCfg.overrides ? yearCfg.overrides[ymd] : null;
                    if (ov) {
                        if (ov.category === 'normal_workday') {
                            countedDays++;
                        } else if (ov.category === 'company_holiday') {
                            excludedDays++;
                            excludedHoliday++;
                        } else if (ov.category === 'joint_leave_no_deduct') {
                            excludedDays++;
                            excludedJointNoDeduct++;
                        } else if (ov.category === 'joint_leave_deduct') {
                            excludedDays++;
                            excludedJointDeduct++;
                        } else {
                            countedDays++;
                        }
                    } else {
                        const dow = cursor.getDay();
                        if (dow === 0 || dow === 6) {
                            excludedDays++;
                            excludedWeekend++;
                        } else {
                            countedDays++;
                        }
                    }
                }
            }

            cursor.setDate(cursor.getDate() + 1);
            guard++;
        }

        return {
            missingYear,
            total_calendar_days: totalCalendarDays,
            counted_days: countedDays,
            excluded_days: excludedDays,
            excluded_weekend_days: excludedWeekend,
            excluded_company_holiday_days: excludedHoliday,
            excluded_joint_leave_no_deduct_days: excludedJointNoDeduct,
            excluded_joint_leave_deduct_days: excludedJointDeduct,
        };
    }

    function renderBreakdownAndRemaining(calc, startVal) {
        const diffDays = calc ? Number(calc.counted_days || 0) : 0;

        if (jmlHari) {
            jmlHari.value = diffDays;
        }

        if (fpcCalendarBreakdown) {
            if (calc && calc.total_calendar_days > 0) {
                const summaryEl = fpcCalendarBreakdown.querySelector('[data-breakdown-summary]');
                const detailsEl = fpcCalendarBreakdown.querySelector('[data-breakdown-details]');
                const parts = [];
                if (calc.excluded_weekend_days > 0) parts.push(`${calc.excluded_weekend_days} hr Sabtu/Minggu`);
                if (calc.excluded_company_holiday_days > 0) parts.push(`${calc.excluded_company_holiday_days} hr Libur Perusahaan`);
                if (calc.excluded_joint_leave_no_deduct_days > 0) parts.push(`${calc.excluded_joint_leave_no_deduct_days} hr Cuti Bersama (Tidak Memotong)`);
                if (calc.excluded_joint_leave_deduct_days > 0) parts.push(`${calc.excluded_joint_leave_deduct_days} hr Cuti Bersama (Sudah Terpotong Kolektif)`);

                if (summaryEl) {
                    summaryEl.textContent = isIzinForm
                        ? `Total rentang: ${calc.total_calendar_days} hari • Hari kerja izin (Potong Gaji): ${diffDays} hari • Tidak mengurangi saldo cuti`
                        : `Total rentang: ${calc.total_calendar_days} hari • Tidak memotong cuti: ${calc.excluded_days} hari • Hari cuti terhitung: ${diffDays} hari`;
                }
                if (detailsEl) {
                    detailsEl.textContent = parts.length > 0
                        ? 'Hari dikecualikan: ' + parts.join(', ') + '.'
                        : 'Seluruh tanggal pada rentang ini merupakan hari kerja terhitung.';
                }
                fpcCalendarBreakdown.classList.remove('hidden');
            } else {
                fpcCalendarBreakdown.classList.add('hidden');
            }
        }

        if (isIzinForm) {
            return;
        }

        const activeYear = startVal ? startVal.slice(0, 4) : leaveDefaultYear;
        const remainingForYear = Object.prototype.hasOwnProperty.call(leaveRemainingByYear, activeYear)
            ? Number(leaveRemainingByYear[activeYear])
            : (activeYear === leaveDefaultYear ? leaveRemainingInitial : 12);

        const jenisCuti = getSelectedJenisCuti();
        const deductsAnnual = (jenisCuti === '' || jenisCuti === 'tahunan');
        const remainingAfter = deductsAnnual ? (remainingForYear - diffDays) : remainingForYear;

        if (sisaCutiInput) {
            sisaCutiInput.value = remainingAfter;
        }

        if (displayJatahTersedia) {
            displayJatahTersedia.innerHTML = remainingForYear + ' <span class="text-xs font-semibold text-slate-500">Hari</span>';
        }
        if (displayJatahYear) {
            displayJatahYear.textContent = activeYear;
        }

        if (leaveQuotaWarning) {
            if (deductsAnnual && diffDays > remainingForYear) {
                leaveQuotaWarning.classList.remove('hidden');
            } else {
                leaveQuotaWarning.classList.add('hidden');
            }
        }
    }

    function getDmyDisplayInput(hiddenEl) {
        return hiddenEl ? hiddenEl.closest('[data-dmy-picker]')?.querySelector('[data-dmy-display]') : null;
    }

    function getDmyNativeInput(hiddenEl) {
        return hiddenEl ? hiddenEl.closest('[data-dmy-picker]')?.querySelector('[data-dmy-native]') : null;
    }

    function getPickerIsoValue(hiddenEl) {
        if (!hiddenEl) return '';
        const hiddenIso = parseIsoDateValue(hiddenEl.value);
        if (hiddenIso) return hiddenIso;
        const disp = getDmyDisplayInput(hiddenEl);
        return disp ? parseIsoDateValue(disp.value) : '';
    }

    function formatIsoToDmyDisplay(iso) {
        if (!iso) return '';
        if (window.SLIDatePicker) {
            return window.SLIDatePicker.formatDmy(iso) || iso;
        }
        const parts = iso.split('-');
        return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : iso;
    }

    function updateCalculatedDays() {
        if (!tglMulai || !tglSelesai) return;
        const startVal = getPickerIsoValue(tglMulai);
        const endVal = getPickerIsoValue(tglSelesai);
        const tglSelesaiDisplay = getDmyDisplayInput(tglSelesai);
        const tglSelesaiNative = getDmyNativeInput(tglSelesai);

        if (tglSelesaiNative) {
            if (startVal) {
                tglSelesaiNative.min = startVal;
            } else {
                tglSelesaiNative.removeAttribute('min');
            }
        }

        let isReversedRange = false;
        let localCalc = null;

        if (startVal && endVal) {
            const startDate = new Date(startVal + 'T00:00:00');
            const endDate = new Date(endVal + 'T00:00:00');

            if (endDate >= startDate) {
                localCalc = calculateFromLocalCalendar(startVal, endVal);
            } else {
                isReversedRange = true;
            }
        }

        if (fpcDateRangeWarning) {
            const warningTextEl = fpcDateRangeWarning.querySelector('[data-warning-text]');
            if (isReversedRange) {
                if (warningTextEl) {
                    warningTextEl.textContent = `Tanggal Selesai (${formatIsoToDmyDisplay(endVal)}) lebih awal dari Tanggal Mulai (${formatIsoToDmyDisplay(startVal)}). Pastikan tanggal & tahun sudah benar agar Total Hari Cuti dapat terhitung otomatis.`;
                }
                fpcDateRangeWarning.classList.remove('hidden');
            } else {
                fpcDateRangeWarning.classList.add('hidden');
            }
        }

        if (tglSelesaiDisplay) {
            if (isReversedRange) {
                tglSelesaiDisplay.classList.add('border-rose-500', 'ring-2', 'ring-rose-200');
                tglSelesaiDisplay.setCustomValidity('Tanggal Selesai Cuti tidak boleh lebih awal dari Tanggal Mulai Cuti.');
            } else {
                tglSelesaiDisplay.classList.remove('border-rose-500', 'ring-2', 'ring-rose-200');
                if (endVal) {
                    tglSelesaiDisplay.setCustomValidity('');
                }
            }
        }

        renderBreakdownAndRemaining(localCalc, startVal);

        // Sync authoritatively with server API when date range spans un-preloaded years or for exact breakdown
        if (startVal && endVal && !isReversedRange) {
            const seq = ++lastApiRequestSeq;
            const params = new URLSearchParams({
                start_date: startVal,
                end_date: endVal,
            });
            if (excludeSubmissionId) {
                params.set('exclude_submission_id', excludeSubmissionId);
            }
            fetch(`${workCalendarCalculateUrl}?${params.toString()}`, {
                headers: { 'Accept': 'application/json' },
            })
                .then(r => r.ok ? r.json() : null)
                .then(data => {
                    if (!data || !data.valid || seq !== lastApiRequestSeq) return;
                    if (data.year && data.leave_breakdown) {
                        leaveRemainingByYear[String(data.year)] = Number(data.leave_breakdown.remaining);
                    }
                    renderBreakdownAndRemaining(data.calculation, startVal);
                })
                .catch(() => {});
        }
    }

    if (tglMulai && tglSelesai) {
        const tglMulaiDisplay = getDmyDisplayInput(tglMulai);
        const tglSelesaiDisplay = getDmyDisplayInput(tglSelesai);

        [tglMulai, tglSelesai, tglMulaiDisplay, tglSelesaiDisplay].forEach(el => {
            if (el) {
                el.addEventListener('change', updateCalculatedDays);
                el.addEventListener('input', updateCalculatedDays);
                el.addEventListener('blur', updateCalculatedDays);
            }
        });
        jenisCutiRadios.forEach(r => r.addEventListener('change', updateCalculatedDays));
        window.addEventListener('pageshow', updateCalculatedDays);

        // Calculate initially if dates are pre-filled
        updateCalculatedDays();
    }

    // 2. Overtime (FLH) Auto-Calculation (24-hour HH:mm)
    const jamMulai = document.querySelector('input[name="jam_mulai"]');
    const jamSelesai = document.querySelector('input[name="jam_selesai"]');
    const totalJamLembur = document.querySelector('input[name="total_jam_lembur"]');

    function parse24hTime(val) {
        if (window.SLITimePicker) {
            return window.SLITimePicker.parse24h(val);
        }
        const m = String(val || '').trim().match(/^(\d{2}):(\d{2})$/);
        return m ? `${m[1]}:${m[2]}` : '';
    }

    function updateOvertimeDuration() {
        if (!jamMulai || !jamSelesai || !totalJamLembur) return;
        const startNorm = parse24hTime(jamMulai.value);
        const endNorm = parse24hTime(jamSelesai.value);
        if (!startNorm || !endNorm) {
            totalJamLembur.value = '';
            return;
        }
        const [sh, sm] = startNorm.split(':').map(Number);
        const [eh, em] = endNorm.split(':').map(Number);
        let diffMinutes = (eh * 60 + em) - (sh * 60 + sm);
        if (diffMinutes < 0) diffMinutes += 24 * 60; // overnight
        const hours = Math.floor(diffMinutes / 60);
        const mins = diffMinutes % 60;
        totalJamLembur.value = mins > 0 ? `${hours} Jam ${mins} Menit` : `${hours} Jam`;
    }

    if (jamMulai && jamSelesai && totalJamLembur) {
        jamMulai.addEventListener('change', updateOvertimeDuration);
        jamSelesai.addEventListener('change', updateOvertimeDuration);
        jamMulai.addEventListener('input', updateOvertimeDuration);
        jamSelesai.addEventListener('input', updateOvertimeDuration);
        updateOvertimeDuration();
    }

    // 3. Business Travel Cost (FBPD) Auto-Calculation
    const tglBerangkat = document.querySelector('input[name="tanggal_berangkat"]');
    const tglKembali = document.querySelector('input[name="tanggal_kembali"]');
    const hariMakan = document.querySelector('input[name="hari_uang_makan"]');
    const tarifMakan = document.querySelector('input[name="tarif_uang_makan"]');
    const totalMakan = document.querySelector('input[name="total_uang_makan"]');
    const hariTransport = document.querySelector('input[name="hari_uang_transport"]');
    const tarifTransport = document.querySelector('input[name="tarif_uang_transport"]');
    const totalTransport = document.querySelector('input[name="total_uang_transport"]');
    const biayaLainScalar = document.querySelector('input[name="biaya_lain_lain"]');
    const biayaLainContainer = document.querySelector('[data-repeater-field="biaya_lain_lain"]');
    const nominalDimukaInput = document.querySelector('input[name="nominal_pembayaran_dimuka"]');
    const nominalReimburseInput = document.querySelector('input[name="nominal_reimbursement"]');
    const totalBiayaDinas = document.querySelector('input[name="total_biaya_dinas"]');

    function getBiayaLainTotal() {
        const nominalInputs = document.querySelectorAll('input[name^="biaya_lain_lain["][name$="[nominal]"]');
        if (nominalInputs.length > 0) {
            let sum = 0;
            nominalInputs.forEach(input => {
                sum += parseNum(input.value);
            });
            return sum;
        }
        if (biayaLainContainer && biayaLainContainer.dataset.repeaterSum !== undefined) {
            return parseNum(biayaLainContainer.dataset.repeaterSum);
        }
        return biayaLainScalar ? parseNum(biayaLainScalar.value) : 0;
    }

    function updateTravelDaysFromDates() {
        if (!tglBerangkat || !tglKembali) return;
        const startVal = getPickerIsoValue(tglBerangkat);
        const endVal = getPickerIsoValue(tglKembali);
        const tglKembaliNative = getDmyNativeInput(tglKembali);
        if (tglKembaliNative) {
            if (startVal) {
                tglKembaliNative.min = startVal;
            } else {
                tglKembaliNative.removeAttribute('min');
            }
        }
        if (!startVal || !endVal) return;
        const s = new Date(startVal + 'T00:00:00');
        const e = new Date(endVal + 'T00:00:00');
        if (e >= s) {
            const d = Math.round((e - s) / (1000 * 60 * 60 * 24)) + 1;
            if (hariMakan) hariMakan.value = d;
            if (hariTransport) hariTransport.value = d;
        }
        updateTravelCosts();
    }

    function updateTravelCosts() {
        if (!totalMakan && !totalTransport && !totalBiayaDinas) return;
        const hm = parseNum(hariMakan?.value);
        const tm = parseNum(tarifMakan?.value);
        const sm = hm * tm;
        if (totalMakan) {
            totalMakan.value = sm;
            syncCurrencyDisplay(totalMakan);
        }

        const ht = parseNum(hariTransport?.value);
        const tt = parseNum(tarifTransport?.value);
        const st = ht * tt;
        if (totalTransport) {
            totalTransport.value = st;
            syncCurrencyDisplay(totalTransport);
        }

        const dimukaExtra = nominalDimukaInput ? parseNum(nominalDimukaInput.value) : 0;
        const lain = getBiayaLainTotal();
        const reimburseExtra = nominalReimburseInput ? parseNum(nominalReimburseInput.value) : 0;
        if (totalBiayaDinas) {
            totalBiayaDinas.value = sm + st + dimukaExtra + lain + reimburseExtra;
            syncCurrencyDisplay(totalBiayaDinas);
        }
    }

    if (totalBiayaDinas) {
        if (tglBerangkat && tglKembali) {
            const tglBerangkatDisplay = getDmyDisplayInput(tglBerangkat);
            const tglKembaliDisplay = getDmyDisplayInput(tglKembali);
            [tglBerangkat, tglKembali, tglBerangkatDisplay, tglKembaliDisplay].forEach(el => {
                if (el) {
                    el.addEventListener('change', updateTravelDaysFromDates);
                    el.addEventListener('input', updateTravelDaysFromDates);
                    el.addEventListener('blur', updateTravelDaysFromDates);
                }
            });
        }
        [hariMakan, tarifMakan, hariTransport, tarifTransport, nominalDimukaInput, nominalReimburseInput, biayaLainScalar].forEach(el => {
            if (el) {
                el.addEventListener('input', updateTravelCosts);
                el.addEventListener('change', updateTravelCosts);
            }
        });
        if (biayaLainContainer) {
            biayaLainContainer.addEventListener('input', updateTravelCosts);
            biayaLainContainer.addEventListener('change', updateTravelCosts);
        }
        window.addEventListener('sli:repeater-sum-updated', function (e) {
            if (e.detail && e.detail.fieldName === 'biaya_lain_lain') {
                updateTravelCosts();
            }
        });
        updateTravelCosts();
    }

    // 4. Form Pengajuan & Realisasi Dana (FPRD) Category & BOD Alert Helper
    const fprdCategoryRadios = document.querySelectorAll('input[name="kategori_biaya"]');
    const fprdTahapChecks = document.querySelectorAll('input[name="tahap_dana[]"]');
    const fprdPengajuanNominal = document.querySelector('input[name="pengajuan_nominal"]');
    const fprdRealisasiNominal = document.querySelector('input[name="realisasi_nominal"]');
    const fprdBodAlert = document.getElementById('fprdBodAlert');

    function syncFprdVisibility() {
        if (fprdCategoryRadios.length === 0) return;

        const checkedCat = document.querySelector('input[name="kategori_biaya"]:checked')?.value || '';
        const toggleSection = (sectionName, show) => {
            document.querySelectorAll(`[data-section-header="${sectionName}"], [data-field-section="${sectionName}"]`)
                .forEach(el => el.classList.toggle('hidden', !show));
        };

        if (checkedCat === 'PROJECT') {
            toggleSection('Kategori Biaya - PROJECT', true);
            toggleSection('Kategori Biaya - NON PROJECT (OVERHEAD)', false);
        } else if (checkedCat === 'NON_PROJECT') {
            toggleSection('Kategori Biaya - PROJECT', false);
            toggleSection('Kategori Biaya - NON PROJECT (OVERHEAD)', true);
        } else {
            toggleSection('Kategori Biaya - PROJECT', true);
            toggleSection('Kategori Biaya - NON PROJECT (OVERHEAD)', true);
        }

        const checkedTahap = Array.from(fprdTahapChecks).filter(c => c.checked).map(c => c.value);
        if (checkedTahap.length > 0) {
            toggleSection('Rincian Pengajuan Dana', checkedTahap.includes('PENGAJUAN'));
            toggleSection('Rincian Realisasi Dana', checkedTahap.includes('REALISASI'));
        } else {
            toggleSection('Rincian Pengajuan Dana', true);
            toggleSection('Rincian Realisasi Dana', true);
        }

        if (fprdBodAlert) {
            const pNom = parseNum(fprdPengajuanNominal?.value);
            const rNom = parseNum(fprdRealisasiNominal?.value);
            const needBod = (checkedCat === 'NON_PROJECT') || (rNom > pNom);
            fprdBodAlert.classList.toggle('hidden', !needBod);
        }
    }

    if (fprdCategoryRadios.length > 0) {
        fprdCategoryRadios.forEach(r => r.addEventListener('change', syncFprdVisibility));
        fprdTahapChecks.forEach(c => c.addEventListener('change', syncFprdVisibility));
        [fprdPengajuanNominal, fprdRealisasiNominal].forEach(el => {
            if (el) {
                el.addEventListener('input', syncFprdVisibility);
                el.addEventListener('change', syncFprdVisibility);
            }
        });
        syncFprdVisibility();
    }

    // 5. Conditional "Lain-lain" text box for Moda Transportasi (FPD & FBPD)
    const modaTransportasiSelect = document.querySelector('select[name="moda_transportasi"]');
    const modaTransportasiLainWrapper = document.querySelector('[data-field-name="moda_transportasi_lainnya"]');
    const modaTransportasiLainInput = document.querySelector('input[name="moda_transportasi_lainnya"]');

    function syncFpdOtherTransport() {
        if (!modaTransportasiSelect || !modaTransportasiLainWrapper) return;
        const isOther = modaTransportasiSelect.value === 'lainnya';
        modaTransportasiLainWrapper.classList.toggle('hidden', !isOther);
        if (modaTransportasiLainInput) {
            modaTransportasiLainInput.required = isOther;
            if (!isOther) {
                modaTransportasiLainInput.setCustomValidity('');
            }
        }
    }

    if (modaTransportasiSelect && modaTransportasiLainWrapper) {
        modaTransportasiSelect.addEventListener('change', syncFpdOtherTransport);
        syncFpdOtherTransport();
    }

    const fbpdTransportChecks = document.querySelectorAll('input[name="transportasi[]"]');
    const fbpdTransportLainWrapper = document.querySelector('[data-field-name="transportasi_lainnya"]');
    const fbpdTransportLainInput = document.querySelector('input[name="transportasi_lainnya"]');

    function syncFbpdOtherTransport() {
        if (fbpdTransportChecks.length === 0 || !fbpdTransportLainWrapper) return;
        const otherChk = document.querySelector('input[name="transportasi[]"][value="lainnya"]');
        const isOther = Boolean(otherChk && otherChk.checked);
        fbpdTransportLainWrapper.classList.toggle('hidden', !isOther);
        if (fbpdTransportLainInput) {
            fbpdTransportLainInput.required = isOther;
            if (!isOther) {
                fbpdTransportLainInput.setCustomValidity('');
            }
        }
    }

    if (fbpdTransportChecks.length > 0 && fbpdTransportLainWrapper) {
        fbpdTransportChecks.forEach(c => c.addEventListener('change', syncFbpdOtherTransport));
        syncFbpdOtherTransport();
    }

    const fbpdPenginapanChecks = document.querySelectorAll('input[name="penginapan[]"]');
    const fbpdPenginapanLainWrapper = document.querySelector('[data-field-name="penginapan_lainnya"]');
    const fbpdPenginapanLainInput = document.querySelector('input[name="penginapan_lainnya"]');

    function syncFbpdOtherPenginapan() {
        if (fbpdPenginapanChecks.length === 0 || !fbpdPenginapanLainWrapper) return;
        const otherChk = document.querySelector('input[name="penginapan[]"][value="lainnya"]');
        const isOther = Boolean(otherChk && otherChk.checked);
        fbpdPenginapanLainWrapper.classList.toggle('hidden', !isOther);
        if (fbpdPenginapanLainInput) {
            fbpdPenginapanLainInput.required = isOther;
            if (!isOther) {
                fbpdPenginapanLainInput.setCustomValidity('');
            }
        }
    }

    if (fbpdPenginapanChecks.length > 0 && fbpdPenginapanLainWrapper) {
        fbpdPenginapanChecks.forEach(c => c.addEventListener('change', syncFbpdOtherPenginapan));
        syncFbpdOtherPenginapan();
    }

    // Require Ketentuan & Kewajiban checkbox on FBPD submit (not draft)
    const fbpdAgreeChk = document.querySelector('input[data-fbpd-agree="1"]');
    if (fbpdAgreeChk) {
        const mainForm = fbpdAgreeChk.closest('form');
        if (mainForm) {
            mainForm.addEventListener('submit', function (ev) {
                const submitter = ev.submitter;
                const actionVal = submitter && submitter.value ? submitter.value : 'submit';
                if (actionVal !== 'draft' && !fbpdAgreeChk.checked) {
                    ev.preventDefault();
                    alert('Harap centang persetujuan Ketentuan dan Kewajiban Perjalanan Dinas sebelum mengajukan formulir.');
                    fbpdAgreeChk.focus();
                }
            });
        }
    }
});
</script>
@endsection
