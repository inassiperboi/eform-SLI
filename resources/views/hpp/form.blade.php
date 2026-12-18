@extends('layouts.app', ['breadcrumb' => $document ? 'Edit FORM HPP 1 - ' . $revision->document_number : 'Buat FORM HPP 1 Retail'])

@section('content')
@php
    $isEdit = $document !== null && $revision !== null;
    $initialPayload = [
        'expected_version_lock' => (int) ($document?->version_lock ?? 1),
        'represented_employee_id' => $selectedRepresentedId,
        'hpp_project_id' => $revision?->document?->hpp_project_id ?? $selectedProjectId ?? ($projects->first()?->id ?? ''),
        'document_date' => $revision?->document_date?->format('Y-m-d') ?? now()->toDateString(),
        'hpp_customer_id' => $revision?->hpp_customer_id ?? '',
        'customer_name' => $revision?->customer_name ?? '',
        'project_name' => $revision?->project_name ?? ($projects->firstWhere('id', $selectedProjectId ?? $projects->first()?->id)?->name ?? ''),
        'project_location' => $revision?->project_location ?? ($projects->firstWhere('id', $selectedProjectId ?? $projects->first()?->id)?->default_location ?? ''),
        'loading_origin' => $revision?->loading_origin ?? ($projects->firstWhere('id', $selectedProjectId ?? $projects->first()?->id)?->default_loading_origin ?? ''),
        'hpp_item_id' => $revision?->hpp_item_id ?? '',
        'item_name' => $revision?->item_name ?? '',
        'quantity' => $revision?->quantity ?? '',
        'hpp_unit_id' => $revision?->hpp_unit_id ?? '',
        'unit' => $revision?->unit ?? 'sak',
        'header_note' => $revision?->header_note ?? '',
        'logistics_section_label' => $revision?->logistics_section_label ?? 'OPSI 1',
        'material_section_title' => $revision?->material_section_title ?? 'B. DATA BARANG / MATERIAL',
        'additional_cost_percent' => ($revision && (float) $revision->additional_cost_percent > 0)
            ? (float) $revision->additional_cost_percent
            : (float) ($revision?->material_additional_cost_percent ?? 0),
        'material_additional_cost_percent' => $revision?->material_additional_cost_percent,
        'logistics_additional_cost_percent' => $revision?->logistics_additional_cost_percent,
        'additional_cost_label' => $revision?->additional_cost_label ?? 'Biaya Tambahan',
        'tax_note' => $revision?->tax_note ?? 'EXCLUDE PPN 11%',
        'roundup_digits' => (int) ($revision?->roundup_digits ?? 0),
        'valid_from' => $revision?->valid_from?->format('Y-m-d') ?? now()->toDateString(),
        'valid_until' => $revision?->valid_until?->format('Y-m-d') ?? now()->addDays(30)->toDateString(),
        'validity_note' => $revision?->validity_note ?? 'Harga dapat berubah sewaktu-waktu',
        'approval_mode' => $revision?->approval_mode ?? 'sequential',
        'revision_summary' => $revision?->revision_summary ?? 'Dokumen awal',
        'logistics_items' => $revision
            ? $revision->logisticsItems->map(fn ($i) => [
                'hpp_item_id' => $i->hpp_item_id ?? '',
                'item_name' => $i->item_name,
                'supplier_name' => $i->supplier_name ?? '',
                'offer_month' => $i->offer_month ?: ($i->offer_date ? $i->offer_date->translatedFormat('F Y') : ''),
                'offer_date' => $i->offer_date?->format('Y-m-d') ?? '',
                'price' => (float) $i->price,
                'price_unit' => $i->price_unit ?: ($revision->unit ?? 'SAK'),
                'qty_factor' => (float) ($i->qty_factor ?: 1),
                'conversion_quantity' => (float) ($i->conversion_quantity ?: 1),
                'hpp1_unit' => $i->hpp1_unit ?? ($revision->unit ?? 'sak'),
                'price_condition' => $i->price_condition ?? '',
                'tax_inclusion' => $i->tax_inclusion ?? '',
                'additional_note' => $i->additional_note ?? '',
            ])->values()->all()
            : [],
        'material_items' => $revision
            ? $revision->materialItems->map(fn ($m) => [
                'hpp_item_id' => $m->hpp_item_id ?? '',
                'option_number' => (int) $m->option_number,
                'item_name' => $m->item_name,
                'supplier_name' => $m->supplier_name ?? '',
                'price' => (float) $m->price,
                'unit' => $m->unit ?? 'sak',
                'hpp1_unit' => $m->hpp1_unit ?? ($m->unit ?? 'sak'),
                'conversion_factor' => (float) ($m->conversion_factor ?: 1),
                'conversion_quantity' => (float) ($m->conversion_quantity ?: 1),
                'price_condition' => $m->price_condition ?? '',
                'so_destination' => $m->so_destination ?? '',
                'note' => $m->note ?? '',
            ])->values()->all()
            : [],
        'shipping_conditions' => $revision
            ? $revision->shippingConditions->map(fn ($c) => [
                'code_key' => $c->code_key,
                'name' => $c->name,
                'selected_logistics_options' => $c->selected_logistics_options ?? [],
                'formula_label' => $c->formula_label ?? '',
                'extra_fee' => (float) $c->extra_fee,
                'unit_divisor' => (float) ($c->unit_divisor ?: 1),
                'unit_label' => $c->unit_label ?? 'sak',
                'save_as_template' => false,
            ])->values()->all()
            : [],
        'alternatives' => $revision
            ? $revision->shippingAlternatives->map(fn ($a) => [
                'material_option_number' => $a->material_option_number ?? '',
                'condition_code_key' => $a->condition_code_key ?? '',
                'material_name' => $a->material_name,
                'material_price_condition' => $a->material_price_condition ?? '',
                'shipping_condition_name' => $a->shipping_condition_name,
                'so_destination' => $a->so_destination ?? '',
                'material_unit_price' => (float) $a->material_unit_price,
                'logistics_unit_price' => (float) $a->logistics_unit_price,
                'additional_cost_percent' => $a->additional_cost_percent,
                'material_additional_cost_percent' => $a->material_additional_cost_percent ?? $a->additional_cost_percent,
                'logistics_additional_cost_percent' => $a->logistics_additional_cost_percent ?? $a->additional_cost_percent,
                'marketing_note' => $a->marketing_note ?? '',
                'is_selected_for_final' => (bool) $a->is_selected_for_final,
                'is_manual_composition' => (bool) $a->is_manual_composition,
            ])->values()->all()
            : [],
        'document_notes' => $revision && $revision->documentNotes->isNotEmpty()
            ? $revision->documentNotes->pluck('content')->values()->all()
            : [''],
        'signers' => $revision
            ? $revision->signers->map(fn ($s) => [
                'signer_group' => $s->signer_group,
                'order_index' => (int) $s->order_index,
                'user_id' => $s->user_id,
                'name' => $s->name,
                'position' => $s->position,
                'email' => $s->email ?? '',
            ])->values()->all()
            : [
                $hasDelegationAccess
                    ? ['signer_group' => 'membuat', 'order_index' => 1, 'user_id' => null, 'name' => '', 'position' => '', 'email' => '']
                    : ['signer_group' => 'membuat', 'order_index' => 1, 'user_id' => auth()->id(), 'name' => auth()->user()->name, 'position' => auth()->user()->position?->name ?? 'Pembuat', 'email' => auth()->user()->email],
                ['signer_group' => 'mengetahui', 'order_index' => 1, 'user_id' => null, 'name' => '', 'position' => '', 'email' => ''],
                ['signer_group' => 'menyetujui', 'order_index' => 1, 'user_id' => null, 'name' => '', 'position' => '', 'email' => ''],
            ],
    ];

    if (old('payload_json')) {
        $restoredOld = json_decode((string) old('payload_json'), true);
        if (is_array($restoredOld)) {
            $initialPayload = array_merge($initialPayload, $restoredOld);
        }
    }

    $masterItemsMeta = $masterItems->map(fn ($item) => [
        'id' => $item->id,
        'code' => $item->code,
        'name' => $item->name,
        'category' => $item->category ?? '',
        'default_unit_id' => $item->default_unit_id,
        'standard_unit' => $item->standard_unit ?? ($item->defaultUnit?->code ?? 'sak'),
        'unit_codes' => $item->availableUnitCodes(),
        'is_active' => (bool) $item->is_active,
    ])->values();

    $masterUnitsMeta = $masterUnits->map(fn ($u) => [
        'id' => $u->id,
        'code' => $u->code,
        'name' => $u->name,
    ])->values();

    $projectsMeta = $projects->map(fn ($p) => [
        'id' => $p->id,
        'code' => $p->code,
        'name' => $p->name,
        'default_location' => $p->default_location ?? '',
        'default_loading_origin' => $p->default_loading_origin ?? '',
        'next_sequence' => (int) $p->next_sequence,
    ])->values();

    $defaultConditionSuggestions = [
        'Franco Gudang Kota (dari gudang supplier)',
        'Franco Gudang Kota (dari pelabuhan)',
        'Franco Gudang Semangga (dari pelabuhan)',
        'CY Pelabuhan / FOT Pelabuhan',
        'FOT Gudang SLI',
        'FOB',
    ];

    $lastModifiedInitialText = $document && $document->last_modified_at
        ? 'Terakhir diubah ' . $document->last_modified_at->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') . ' oleh ' . $document->displayLastModifiedByFor(auth()->user()) . '.'
        : '';
    $lockedAtText = isset($activeLock) && $activeLock?->locked_at
        ? $activeLock->locked_at->timezone('Asia/Jakarta')->format('H:i') . ' WIB'
        : now()->timezone('Asia/Jakarta')->format('H:i') . ' WIB';
@endphp

<div x-data="hppStructuredForm()"
     x-init="init()"
     @keydown.escape.window="if (isFullscreen && !showSubmitConfirm && !showProjectModal && !showItemModal && !showUnitModal && !historyDrawerOpen) { setFullscreen(false) }"
     :style="isFullscreen ? 'position: fixed; inset: 0; z-index: 9999; background-color: #f7f5ef; overflow-y: auto; padding: 16px 24px;' : ''"
     :class="isFullscreen ? 'fixed inset-0 z-50 bg-[#f7f5ef] overflow-y-auto px-3 sm:px-6 py-4' : ''">
<div :style="isFullscreen ? 'max-width: 1480px; margin-left: auto; margin-right: auto;' : ''"
     :class="isFullscreen ? 'mx-auto space-y-4 pb-16' : 'max-w-[1220px] mx-auto space-y-4 pb-16'">
    <!-- Top Floating Action Bar -->
    <div :class="isFullscreen ? 'sticky top-0 z-30 shadow-md border-slate-300' : 'shadow-xs border-slate-200'"
         class="bg-white rounded-2xl px-3.5 py-2.5 border space-y-2 transition">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                <a href="{{ route('hpp.index') }}" @click.prevent="exitToIndex()" class="font-bold text-slate-500 hover:text-slate-900 whitespace-nowrap">&larr; Daftar HPP 1</a>
                <span class="text-slate-300">|</span>
                <label class="font-bold text-slate-700 whitespace-nowrap">Proyek Master <span class="text-rose-600">*</span></label>
                <select x-model="form.hpp_project_id" @change="onProjectChange()" :disabled="Boolean(documentId)"
                        class="w-auto max-w-[200px] truncate px-2 py-1 border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 font-bold text-slate-900 text-[11px] focus:ring-2 focus:ring-[#007c36]">
                    <option value="">-- Pilih Proyek Master --</option>
                    <template x-for="p in projects" :key="p.id">
                        <option :value="p.id" x-text="p.code + ' - ' + p.name + ' (Seq #' + String(p.next_sequence || 1).padStart(3, '0') + ')'"></option>
                    </template>
                </select>
                <template x-if="!documentId">
                    <button type="button" @click="showProjectModal = true" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold rounded-lg whitespace-nowrap">
                        + Proyek
                    </button>
                </template>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" @click="toggleFullscreen()"
                        :title="isFullscreen ? 'Minimize ke tampilan normal (Esc)' : 'Tampilkan halaman form secara fullscreen'"
                        :class="isFullscreen ? 'bg-amber-50 hover:bg-amber-100 text-amber-900 border-amber-300' : 'bg-white hover:bg-slate-50 text-slate-700 border-slate-300'"
                        class="inline-flex items-center gap-1 px-2.5 py-1 border text-[11px] font-bold rounded-lg transition whitespace-nowrap">
                    <svg x-show="!isFullscreen" class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
                    </svg>
                    <svg x-show="isFullscreen" x-cloak class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9V4H4m0 0l5 5M15 9V4h5m0 0l-5 5M9 15v5H4m0 0l5-5m6 0l5 5m0-5v5h-5"></path>
                    </svg>
                    <span x-text="isFullscreen ? 'Minimize' : 'Fullscreen'"></span>
                </button>
                <button type="button" x-show="documentId" x-cloak @click="historyDrawerOpen = true"
                        class="px-2.5 py-1 bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 text-[11px] font-bold rounded-lg transition whitespace-nowrap">
                    Riwayat Edit
                </button>
                <button type="button" @click="submitAction('draft')"
                        class="px-2.5 py-1 bg-slate-800 hover:bg-slate-900 text-white text-[11px] font-bold rounded-lg transition whitespace-nowrap">
                    Simpan Draft
                </button>
                <button type="button" @click="submitAction('draft_and_exit')"
                        class="px-2.5 py-1 bg-indigo-700 hover:bg-indigo-800 text-white text-[11px] font-bold rounded-lg transition whitespace-nowrap">
                    Simpan &amp; Selesai Edit
                </button>
                @if($document && $document->isFinalCompleted())
                    <a href="{{ route('hpp.pdf.download', $document->id) }}"
                       class="px-2.5 py-1 bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 text-[11px] font-bold rounded-lg transition whitespace-nowrap">
                        Download PDF
                    </a>
                @elseif(!$document || !$document->isCancelled())
                    <button type="button" @click="downloadDraftPdf()"
                            class="px-2.5 py-1 bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 text-[11px] font-bold rounded-lg transition whitespace-nowrap">
                        Download PDF (Draft)
                    </button>
                @endif
                <button type="button" @click="openSubmitConfirm()"
                        class="px-3 py-1 bg-[#007c36] hover:bg-[#00632b] text-white text-[11px] font-bold rounded-lg shadow-sm transition whitespace-nowrap">
                    Ajukan Tanda Tangan &rarr;
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 text-[11px]">
            <div class="flex flex-wrap items-center gap-2.5">
                <template x-if="documentId">
                    <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-800 border border-indigo-200 font-bold">
                        Single Editor Lock Aktif ({{ auth()->user()->name }} &bull; {{ $lockedAtText }})
                    </span>
                </template>
                <span x-show="autosaveStatus"
                      :class="{
                          'bg-emerald-50 text-emerald-700 border-emerald-200': autosaveState === 'saved',
                          'bg-amber-50 text-amber-800 border-amber-200': autosaveState === 'saving' || autosaveState === 'offline',
                          'bg-rose-50 text-rose-700 border-rose-200': autosaveState === 'error'
                      }"
                      class="px-2 py-0.5 rounded-md border font-semibold"
                      x-text="autosaveStatus"></span>
                <span x-show="lastModifiedText" x-text="lastModifiedText" class="text-slate-500 font-medium"></span>
            </div>
        </div>
    </div>

    @if($document)
        @include('hpp._contributors')
    @else
        <div class="bg-white rounded-2xl px-4 py-3 border border-slate-200 shadow-xs text-[11px] text-slate-500 flex items-center justify-between">
            <span><strong class="text-slate-700">Kolaborasi &amp; Kontributor Dokumen (Shared Access):</strong> Simpan Draft terlebih dahulu untuk menambahkan atau membagikan ke Divisi Bisnis &amp; BOD.</span>
        </div>
    @endif

    <div x-show="lockOrConflictMessage" x-cloak class="p-4 bg-rose-50 border border-rose-300 rounded-2xl text-xs text-rose-900 flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="font-bold">Akses Edit / Sinkronisasi Terhenti</div>
            <p x-text="lockOrConflictMessage"></p>
        </div>
        <button type="button" @click="window.location.href = showUrl || '{{ route('hpp.index') }}'" class="px-3 py-1.5 bg-rose-700 hover:bg-rose-800 text-white font-bold rounded-xl">
            Buka Mode Read-Only
        </button>
    </div>

    @if ($errors->any())
        <div id="validationErrorAlert" class="p-4 bg-rose-50 border border-rose-200 rounded-2xl text-xs text-rose-800 space-y-1">
            <div class="font-bold">Periksa pengisian dokumen sebelum mengajukan tanda tangan:</div>
            <ul class="list-disc pl-4">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Hidden Release Lock Form -->
    <form x-ref="unlockForm" method="POST" :action="unlockUrl || '#'" class="hidden">
        @csrf
    </form>

    <!-- Main Form Styled as A4 Official Document Sheet -->
    <form x-ref="mainForm" method="POST" :action="updateUrl || storeUrl" @submit="prepareSubmit">
        @csrf
        <input type="hidden" name="_method" :value="documentId ? 'PUT' : 'POST'">
        <input type="hidden" name="payload_json" x-model="serializedPayload">
        <input type="hidden" name="after_save" x-model="afterSaveAction">

        <div class="bg-white border border-slate-300 shadow-lg p-5 md:p-7 rounded-sm text-[11px] text-slate-900 space-y-3">
            <!-- 1. Official PDF Header Box -->
            <table class="w-full border border-slate-800 border-collapse">
                <tr>
                    <td class="border border-slate-800 p-2.5 w-[22%] align-middle">
                        @if(file_exists(public_path('images/logo-sli.png')))
                            <img src="{{ asset('images/logo-sli.png') }}" class="h-10 w-auto object-contain" alt="PT Sarana Logistik Indonesia">
                        @else
                            <div class="font-black text-xs text-[#064e3b]">PT SARANA LOGISTIK INDONESIA</div>
                        @endif
                    </td>
                    <td class="border border-slate-800 p-2.5 w-[48%] text-center align-middle">
                        <div class="text-xl font-black tracking-wide text-[#064e3b] leading-tight">FORM HPP 1</div>
                        <div class="text-[9.5px] font-semibold tracking-wider text-slate-500 mt-0.5">HARGA POKOK PENJUALAN 1 &mdash; DIVISI BISNIS</div>
                    </td>
                    <td class="border border-slate-800 px-3 py-2 w-[30%] align-middle text-[11px] space-y-0.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-slate-700">NO. HPP 1 :</span>
                            <span class="font-mono font-bold text-slate-900" x-text="previewDocNumber()"></span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-slate-700">TANGGAL :</span>
                            <input type="date" x-model="form.document_date" :required="afterSaveAction === 'submit'"
                                   class="bg-transparent border-0 border-b border-dashed border-slate-300 text-right font-semibold text-slate-900 p-0 focus:outline-none focus:border-[#007c36]">
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-slate-700">STATUS :</span>
                            <span class="font-semibold text-slate-800">{{ $document ? $document->displayStatusLabel() : 'Draft' }} (Rev. {{ $isEdit ? $revision->revision_number : 0 }})</span>
                        </div>
                    </td>
                </tr>
            </table>

            <!-- 2. Project / Customer Info Grid + Pink Revision Box -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-center">
                <div class="lg:col-span-8">
                    <table class="w-full border-collapse text-[11px]">
                        <tr>
                            <td class="w-40 font-bold text-slate-800 py-1 pr-2">
                                Nama Customer <span class="text-rose-600">*</span>
                            </td>
                            <td class="bg-[#fef3c7] px-2 py-1">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-bold">:</span>
                                    <input type="text" list="customerSuggestions" x-model="form.customer_name" :required="afterSaveAction === 'submit'"
                                           placeholder="Ketik nama customer..."
                                           class="w-full bg-transparent border-0 font-bold text-slate-900 placeholder-slate-400 focus:outline-none">
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td class="font-bold text-slate-800 py-1 pr-2">
                                Nama Proyek <span class="text-rose-600">*</span>
                            </td>
                            <td class="bg-[#fef3c7] px-2 py-1">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-bold">:</span>
                                    <input type="text" x-model="form.project_name" :required="afterSaveAction === 'submit'"
                                           placeholder="Nama proyek..."
                                           class="w-full bg-transparent border-0 font-bold text-slate-900 placeholder-slate-400 focus:outline-none">
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td class="font-bold text-slate-800 py-1 pr-2">Lokasi Proyek</td>
                            <td class="px-2 py-1">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-bold">:</span>
                                    <input type="text" x-model="form.project_location" placeholder="Lokasi kota / kabupaten..."
                                           class="w-full bg-transparent border-0 border-b border-dashed border-slate-200 text-slate-900 placeholder-slate-400 focus:outline-none focus:border-[#007c36]">
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td class="font-bold text-slate-800 py-1 pr-2">
                                Nama Barang &amp; QTY <span class="text-rose-600">*</span>
                            </td>
                            <td class="px-2 py-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-bold">:</span>
                                    <div class="relative flex-1 min-w-[200px]" @click.away="showHeaderItemDropdown = false">
                                        <div class="flex items-center gap-1">
                                            <input type="text"
                                                   x-model="form.item_name"
                                                   @focus="showHeaderItemDropdown = true"
                                                   @input="form.hpp_item_id = ''; showHeaderItemDropdown = true"
                                                   :required="afterSaveAction === 'submit'"
                                                   placeholder="Cari kode / nama item di Master Item..."
                                                   class="w-full bg-transparent border-0 border-b border-dashed border-slate-300 font-semibold text-slate-900 placeholder-slate-400 focus:outline-none focus:border-[#007c36]">
                                            @if(auth()->user()->canManageHppMasters())
                                                <button type="button" @click="openQuickItemModal()"
                                                        class="px-1.5 py-0.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 rounded text-[10px] font-bold whitespace-nowrap">
                                                    + Item
                                                </button>
                                            @endif
                                        </div>
                                        <div x-show="showHeaderItemDropdown && filteredMasterItems(form.item_name).length > 0" x-cloak
                                             class="absolute left-0 right-0 top-full mt-1 bg-white border border-slate-300 rounded-lg shadow-xl max-h-48 overflow-y-auto z-40">
                                            <template x-for="mi in filteredMasterItems(form.item_name)" :key="mi.id">
                                                <button type="button" @click="selectHeaderMasterItem(mi)"
                                                        class="w-full text-left px-2.5 py-1.5 hover:bg-emerald-50 border-b border-slate-100 last:border-0 flex items-center justify-between gap-2 text-[11px]">
                                                    <div>
                                                        <span class="font-mono text-[10px] text-slate-500 mr-1" x-text="mi.code"></span>
                                                        <strong class="text-slate-900" x-text="mi.name"></strong>
                                                    </div>
                                                    <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 text-[10px] font-bold" x-text="mi.standard_unit"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                    <span class="text-slate-500 font-semibold ml-1">QTY:</span>
                                    <input type="text" inputmode="decimal"
                                           :value="formatInputNum($el, form.quantity)"
                                           @input="handleFormattedPriceInput(form, 'quantity', $event.target.value, $event)"
                                           @blur="clearRawDraft($el, form.quantity)"
                                           placeholder="0"
                                           class="w-24 border-b border-dashed border-slate-300 text-right font-mono font-bold bg-transparent focus:outline-none focus:border-[#007c36]">
                                    <input type="text" list="headerUnitSuggestions" x-model="form.unit" @input="syncHeaderUnitId()" placeholder="sak"
                                           class="w-16 border-b border-dashed border-slate-300 text-center font-bold uppercase bg-transparent focus:outline-none focus:border-[#007c36]">
                                    <datalist id="headerUnitSuggestions">
                                        <template x-for="uCode in itemUnitOptions(form.hpp_item_id, form.item_name)" :key="'hu_' + uCode">
                                            <option :value="uCode"></option>
                                        </template>
                                    </datalist>
                                    <template x-if="itemRegisteredUnits(form.hpp_item_id, form.item_name).length > 1">
                                        <div class="flex items-center gap-1 ml-1">
                                            <template x-for="uCode in itemRegisteredUnits(form.hpp_item_id, form.item_name)" :key="'hup_' + uCode">
                                                <button type="button" @click="form.unit = uCode; syncHeaderUnitId()"
                                                        :class="String(form.unit || '').toUpperCase() === uCode ? 'bg-[#007c36] text-white border-[#007c36]' : 'bg-slate-100 text-slate-600 border-slate-200'"
                                                        class="px-1.5 py-0.5 border rounded text-[9px] font-bold leading-none"
                                                        x-text="uCode"></button>
                                            </template>
                                        </div>
                                    </template>
                                    @if(auth()->user()->canManageHppMasters())
                                        <button type="button" @click="showUnitModal = true" title="Tambah Master Satuan"
                                                class="px-1.5 py-0.5 bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 rounded text-[10px] font-bold">+Sat</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td class="font-bold text-slate-800 py-1 pr-2">note</td>
                            <td class="px-2 py-1">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-bold">:</span>
                                    <input type="text" x-model="form.header_note" placeholder="Catatan singkat header (opsional)..."
                                           class="w-full bg-transparent border-0 border-b border-dashed border-slate-200 text-slate-900 placeholder-slate-400 focus:outline-none focus:border-[#007c36]">
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="lg:col-span-4">
                    <div class="border border-slate-800 bg-[#fff1f2] px-3 py-2.5 text-center">
                        <div class="font-bold text-[#991b1b] text-[11px]">
                            REV.{{ $isEdit ? $revision->revision_number : 0 }} KETERANGAN
                        </div>
                        <input type="text" x-model="form.revision_summary" placeholder="Dokumen awal"
                               class="w-full mt-1 bg-transparent border-b border-dashed border-rose-300 text-center text-[11px] font-semibold text-[#991b1b] placeholder-rose-300 focus:outline-none">
                    </div>
                </div>
            </div>

            <!-- 3. Green Section Bar (OPSI 1) -->
            <div class="bg-[#a7f3d0] border border-slate-800 px-2.5 py-1 flex items-center justify-between">
                <input type="text" x-model="form.logistics_section_label"
                       class="bg-transparent font-black text-slate-900 text-[11px] w-40 focus:outline-none">
                <span class="text-[10px] font-semibold text-[#064e3b]">Live Document Table &mdash; Perubahan langsung dihitung</span>
            </div>

            <!-- 4. Sub-header A. LOGISTIK & Asal Pemuatan -->
            <div class="flex flex-wrap items-center justify-between gap-2 pt-0.5">
                <div class="flex flex-wrap items-center gap-2 text-[11px]">
                    <span class="font-black text-slate-900">A. LOGISTIK</span>
                    <span class="font-bold text-slate-700 ml-2">Asal Pemuatan :</span>
                    <input type="text" x-model="form.loading_origin" placeholder="Lokasi / pelabuhan muat..."
                           class="border-b border-dashed border-slate-300 px-1 py-0.5 w-60 text-slate-900 placeholder-slate-400 focus:outline-none focus:border-[#007c36]">
                </div>
                <button type="button" @click="addLogisticsRow()"
                        class="px-2.5 py-1 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded text-[10.5px] shadow-2xs">
                    + Tambah Baris Logistik
                </button>
            </div>

            <!-- 5. Table A: Logistik + Condition Summaries (Exact PDF Bordered Table) -->
            <div class="overflow-x-auto">
                <table class="w-full min-w-[980px] border border-slate-800 border-collapse text-[10.5px]">
                    <thead class="bg-[#f3f4f6] text-slate-900 font-bold text-center">
                        <tr>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[17%]">Nama Item</th>
                            <th class="border border-slate-800 px-1 py-1.5 w-[4%]">op.</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[11%]">Nama Supplier</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[10%]">Bulan Penawaran</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[20%]">Harga Vendor &amp; Konversi</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[12%]">HPP 1</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[8%]">Kondisi harga</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[7%]">Inc. PPN/PPH</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[7%]">Ket. Tambahan</th>
                            <th class="border border-slate-800 px-1 py-1.5 w-[4%]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, idx) in form.logistics_items" :key="idx">
                            <tr class="hover:bg-slate-50/70">
                                <td class="border border-slate-700 p-1">
                                    <input type="text" list="masterItemSuggestions" x-model="row.item_name" @change="matchLogisticsMasterItem(row)"
                                           placeholder="Nama item..."
                                           class="w-full bg-transparent border-0 px-1 py-0.5 focus:outline-none focus:bg-emerald-50/40">
                                </td>
                                <td class="border border-slate-700 p-1 text-center font-bold" x-text="idx + 1"></td>
                                <td class="border border-slate-700 p-1">
                                    <input type="text" list="supplierSuggestions" x-model="row.supplier_name" placeholder="Supplier"
                                           class="w-full bg-transparent border-0 px-1 py-0.5 text-center focus:outline-none focus:bg-emerald-50/40">
                                </td>
                                <td class="border border-slate-700 p-1">
                                    <input type="text" x-model="row.offer_month" placeholder="Desember 2026"
                                           class="w-full bg-transparent border-0 px-1 py-0.5 text-center focus:outline-none focus:bg-emerald-50/40">
                                </td>
                                <td class="border border-slate-700 p-1">
                                    <div class="flex items-center justify-end gap-0.5">
                                        <input type="text" inputmode="decimal"
                                               :value="formatInputNum($el, row.price)"
                                               @input="handleFormattedPriceInput(row, 'price', $event.target.value, $event)"
                                               @blur="clearRawDraft($el, row.price)"
                                               placeholder="0"
                                               class="w-24 bg-transparent border-b border-dashed border-slate-300 text-right font-mono font-semibold focus:outline-none">
                                        <span class="text-slate-400">/</span>
                                        <input type="text" :list="'logPriceUnits_' + idx" x-model="row.price_unit"
                                               @input="row._unitTouched = true"
                                               placeholder="sak"
                                               class="w-11 bg-transparent border-b border-dashed border-slate-300 text-center uppercase text-[10px] focus:outline-none">
                                        <datalist :id="'logPriceUnits_' + idx">
                                            <template x-for="uCode in itemUnitOptions(row.hpp_item_id, row.item_name)" :key="'lpu_' + idx + '_' + uCode">
                                                <option :value="uCode"></option>
                                            </template>
                                        </datalist>
                                        <span class="text-slate-400">&times;</span>
                                        <input type="text" inputmode="decimal"
                                               :value="formatInputNum($el, row.qty_factor)"
                                               @input="handleFormattedPriceInput(row, 'qty_factor', $event.target.value, $event)"
                                               @blur="clearRawDraft($el, row.qty_factor)"
                                               title="Faktor Pengali"
                                               class="w-10 bg-transparent border-b border-dashed border-slate-300 text-center font-mono text-[10px] focus:outline-none">
                                        <span class="text-slate-400">&divide;</span>
                                        <input type="text" inputmode="decimal"
                                               :value="formatInputNum($el, row.conversion_quantity)"
                                               @input="handleFormattedPriceInput(row, 'conversion_quantity', $event.target.value, $event)"
                                               @blur="clearRawDraft($el, row.conversion_quantity)"
                                               title="Konversi ke Satuan HPP 1"
                                               class="w-10 bg-transparent border-b border-dashed border-slate-300 text-center font-mono text-[10px] focus:outline-none">
                                    </div>
                                </td>
                                <td class="border border-slate-700 p-1 text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <span class="font-mono font-bold text-slate-900" x-text="formatNum(logisticsRowTotal(row))"></span>
                                        <span class="text-slate-400">/</span>
                                        <input type="text" :list="'logPriceUnits_' + idx" x-model="row.hpp1_unit" placeholder="sak"
                                               class="w-11 bg-emerald-50/60 border-b border-dashed border-emerald-400 text-center uppercase font-bold text-emerald-950 text-[10px] focus:outline-none">
                                    </div>
                                </td>
                                <td class="border border-slate-700 p-1">
                                    <input type="text" x-model="row.price_condition" placeholder="Kondisi"
                                           class="w-full bg-transparent border-0 px-1 py-0.5 text-center focus:outline-none">
                                </td>
                                <td class="border border-slate-700 p-1">
                                    <input type="text" x-model="row.tax_inclusion" placeholder="PPN/PPH"
                                           class="w-full bg-transparent border-0 px-1 py-0.5 text-center focus:outline-none">
                                </td>
                                <td class="border border-slate-700 p-1">
                                    <input type="text" x-model="row.additional_note" placeholder="Ket..."
                                           class="w-full bg-transparent border-0 px-1 py-0.5 focus:outline-none">
                                </td>
                                <td class="border border-slate-700 p-1 text-center whitespace-nowrap">
                                    <button type="button" @click="duplicateLogisticsRow(idx)" class="text-sky-700 hover:underline font-bold mr-1">Dup</button>
                                    <button type="button" @click="removeLogisticsRow(idx)" class="text-rose-600 hover:underline font-bold">&times;</button>
                                </td>
                            </tr>
                        </template>

                        <!-- Total Row -->
                        <tr class="bg-[#ecfdf5] font-bold">
                            <td colspan="5" class="border border-slate-800 px-2 py-1.5 text-right text-slate-900">HPP 1 LOGISTIK (Total)</td>
                            <td class="border border-slate-800 px-2 py-1.5 text-right font-mono text-slate-900" x-text="formatNum(logisticsTotal())"></td>
                            <td colspan="4" class="border border-slate-800 px-2 py-1.5"></td>
                        </tr>

                        <!-- Dynamic Shipping Conditions Inline Rows -->
                        <template x-for="(cond, cIdx) in form.shipping_conditions" :key="cond.code_key">
                            <tr class="bg-slate-50/60">
                                <td colspan="5" class="border border-slate-700 px-2 py-1">
                                    <div class="flex flex-wrap items-center justify-between gap-1.5">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <span class="font-bold text-slate-800">HPP 1 LOGISTIK :</span>
                                            <template x-for="(lItem, lIdx) in form.logistics_items" :key="lIdx">
                                                <button type="button"
                                                        @click="toggleConditionOption(cond, lIdx + 1)"
                                                        :class="isOptionSelected(cond, lIdx + 1) ? 'bg-[#007c36] text-white border-[#007c36]' : 'bg-white text-slate-600 border-slate-300'"
                                                        class="px-1.5 py-0.5 border rounded text-[10px] font-bold leading-none">
                                                    <span x-text="lIdx + 1"></span>
                                                </button>
                                            </template>
                                            <button type="button" @click="selectAllConditionOptions(cond)" class="text-[10px] font-bold text-sky-700 hover:underline ml-0.5">All</button>
                                        </div>
                                        <div class="flex items-center gap-1 text-[10px]">
                                            <span class="text-slate-600 font-semibold">+Jasa:</span>
                                            <input type="text" inputmode="decimal"
                                                   :value="formatInputNum($el, cond.extra_fee)"
                                                   @input="handleFormattedPriceInput(cond, 'extra_fee', $event.target.value, $event)"
                                                   @blur="clearRawDraft($el, cond.extra_fee)"
                                                   placeholder="0"
                                                   class="w-20 bg-white border border-slate-300 rounded px-1 py-0.5 text-right font-mono">
                                            <span class="text-slate-500 font-bold">&divide;</span>
                                            <input type="text" inputmode="decimal"
                                                   :value="formatInputNum($el, cond.unit_divisor)"
                                                   @input="handleFormattedPriceInput(cond, 'unit_divisor', $event.target.value, $event)"
                                                   @blur="clearRawDraft($el, cond.unit_divisor)"
                                                   class="w-14 bg-white border border-slate-300 rounded px-1 py-0.5 text-center font-mono">
                                            <input type="text" list="unitSuggestions" x-model="cond.unit_label"
                                                   class="w-11 bg-white border border-slate-300 rounded px-1 py-0.5 text-center uppercase font-bold">
                                        </div>
                                    </div>
                                </td>
                                <td class="border border-slate-700 px-2 py-1 text-right font-mono font-bold text-emerald-950"
                                    x-text="formatNum(roundUpValue(conditionPerUnit(cond)))"></td>
                                <td colspan="2" class="border border-slate-700 p-1">
                                    <input type="text" list="shippingConditionSuggestions" x-model="cond.name"
                                           placeholder="Nama kondisi pengiriman..."
                                           class="w-full bg-white border border-slate-200 rounded px-1.5 py-0.5 font-bold text-slate-900">
                                </td>
                                <td class="border border-slate-700 px-1.5 py-1 text-[10px] text-slate-600"
                                    x-text="'Sub: ' + formatNum(conditionSubtotal(cond))"></td>
                                <td class="border border-slate-700 p-1 text-center">
                                    <button type="button" @click="removeShippingCondition(cIdx)" class="text-rose-600 font-bold">&times;</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <!-- Shipping Conditions Quick Buttons Strip -->
            <div class="flex flex-wrap items-center gap-1.5 text-[10.5px] pb-1">
                <button type="button" @click="addShippingCondition('')" class="px-2.5 py-1 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded">
                    + Tambah Kondisi Pengiriman
                </button>
                <span class="text-slate-400">|</span>
                <span class="text-slate-500 font-semibold">Saran cepat:</span>
                @foreach($defaultConditionSuggestions as $sug)
                    <button type="button" @click="addShippingCondition(@js($sug))"
                            class="px-2 py-0.5 bg-slate-100 hover:bg-emerald-100 text-slate-700 rounded border border-slate-200">
                        + {{ $sug }}
                    </button>
                @endforeach
            </div>

            <!-- 6. Section B: Data Barang / Material -->
            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <input type="text" x-model="form.material_section_title"
                       class="font-black text-slate-900 text-[11px] bg-transparent border-0 focus:outline-none w-72">
                <button type="button" @click="addMaterialRow()"
                        class="px-2.5 py-1 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded text-[10.5px] shadow-2xs">
                    + Tambah Baris Material
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[980px] border border-slate-800 border-collapse text-[10.5px]">
                    <thead class="bg-[#f3f4f6] text-slate-900 font-bold text-center">
                        <tr>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[18%]">Nama Item</th>
                            <th class="border border-slate-800 px-1 py-1.5 w-[4%]">op.</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[12%]">Supplier</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[19%]">Harga Vendor &amp; Konversi</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[12%]">HPP 1</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[10%]">Kondisi Harga</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[10%]">SO Tujuan</th>
                            <th class="border border-slate-800 px-1.5 py-1.5 w-[11%]">Catatan Material</th>
                            <th class="border border-slate-800 px-1 py-1.5 w-[4%]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(mat, mIdx) in form.material_items" :key="mIdx">
                            <tr class="hover:bg-slate-50/70">
                                <td class="border border-slate-700 p-1">
                                    <input type="text" list="masterItemSuggestions" x-model="mat.item_name" @change="matchMaterialMasterItem(mat)"
                                           placeholder="Nama barang/material..."
                                           class="w-full bg-transparent border-0 px-1 py-0.5 focus:outline-none focus:bg-emerald-50/40">
                                </td>
                                <td class="border border-slate-700 p-1 text-center">
                                    <input type="number" min="1" x-model.number="mat.option_number"
                                           class="w-full bg-transparent border-0 text-center font-bold focus:outline-none">
                                </td>
                                <td class="border border-slate-700 p-1">
                                    <input type="text" list="supplierSuggestions" x-model="mat.supplier_name" placeholder="Supplier"
                                           class="w-full bg-transparent border-0 px-1 py-0.5 text-center focus:outline-none">
                                </td>
                                <td class="border border-slate-700 p-1">
                                    <div class="flex items-center justify-end gap-0.5">
                                        <input type="text" inputmode="decimal"
                                               :value="formatInputNum($el, mat.price)"
                                               @input="handleFormattedPriceInput(mat, 'price', $event.target.value, $event)"
                                               @blur="clearRawDraft($el, mat.price)"
                                               placeholder="0"
                                               class="w-24 bg-transparent border-b border-dashed border-slate-300 text-right font-mono font-bold focus:outline-none">
                                        <span class="text-slate-400">/</span>
                                        <input type="text" :list="'matUnits_' + mIdx" x-model="mat.unit" placeholder="sak"
                                               class="w-11 bg-transparent border-b border-dashed border-slate-300 text-center uppercase text-[10px] focus:outline-none">
                                        <datalist :id="'matUnits_' + mIdx">
                                            <template x-for="uCode in itemUnitOptions(mat.hpp_item_id, mat.item_name)" :key="'mu_' + mIdx + '_' + uCode">
                                                <option :value="uCode"></option>
                                            </template>
                                        </datalist>
                                        <span class="text-slate-400">&times;</span>
                                        <input type="text" inputmode="decimal"
                                               :value="formatInputNum($el, mat.conversion_factor)"
                                               @input="handleFormattedPriceInput(mat, 'conversion_factor', $event.target.value, $event)"
                                               @blur="clearRawDraft($el, mat.conversion_factor)"
                                               class="w-10 bg-transparent border-b border-dashed border-slate-300 text-center font-mono text-[10px] focus:outline-none">
                                        <span class="text-slate-400">&divide;</span>
                                        <input type="text" inputmode="decimal"
                                               :value="formatInputNum($el, mat.conversion_quantity)"
                                               @input="handleFormattedPriceInput(mat, 'conversion_quantity', $event.target.value, $event)"
                                               @blur="clearRawDraft($el, mat.conversion_quantity)"
                                               class="w-10 bg-transparent border-b border-dashed border-slate-300 text-center font-mono text-[10px] focus:outline-none">
                                    </div>
                                    <template x-if="itemRegisteredUnits(mat.hpp_item_id, mat.item_name).length > 1">
                                        <div class="flex flex-wrap justify-end gap-1 mt-1">
                                            <template x-for="uCode in itemRegisteredUnits(mat.hpp_item_id, mat.item_name)" :key="'mup_' + mIdx + '_' + uCode">
                                                <button type="button" @click="mat.unit = uCode"
                                                        :class="String(mat.unit || '').toUpperCase() === uCode ? 'bg-slate-800 text-white border-slate-800' : 'bg-slate-100 text-slate-600 border-slate-200'"
                                                        class="px-1 py-0.2 border rounded text-[8.5px] font-bold leading-none"
                                                        x-text="uCode"></button>
                                            </template>
                                        </div>
                                    </template>
                                </td>
                                <td class="border border-slate-700 p-1 text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <span class="font-mono font-bold text-slate-900" x-text="formatNum(materialHpp1Price(mat))"></span>
                                        <span class="text-slate-400">/</span>
                                        <input type="text" :list="'matUnits_' + mIdx" x-model="mat.hpp1_unit" placeholder="sak"
                                               class="w-11 bg-emerald-50/60 border-b border-dashed border-emerald-400 text-center uppercase font-bold text-emerald-950 text-[10px] focus:outline-none">
                                    </div>
                                </td>
                                <td class="border border-slate-700 p-1">
                                    <input type="text" x-model="mat.price_condition" placeholder="FOB / Franco"
                                           class="w-full bg-transparent border-0 px-1 py-0.5 text-center focus:outline-none">
                                </td>
                                <td class="border border-slate-700 p-1">
                                    <input type="text" x-model="mat.so_destination" @input="syncAlternativesForMaterial(mat)" placeholder="SO Tujuan"
                                           class="w-full bg-transparent border-0 px-1 py-0.5 text-center focus:outline-none">
                                </td>
                                <td class="border border-slate-700 p-1">
                                    <input type="text" x-model="mat.note" placeholder="Catatan material..."
                                           class="w-full bg-transparent border-0 px-1 py-0.5 focus:outline-none">
                                </td>
                                <td class="border border-slate-700 p-1 text-center whitespace-nowrap">
                                    <button type="button" @click="duplicateMaterialRow(mIdx)" class="text-sky-700 hover:underline font-bold mr-1">Dup</button>
                                    <button type="button" @click="removeMaterialRow(mIdx)" class="text-rose-600 hover:underline font-bold">&times;</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <!-- 7. Alternatif Kondisi Pengiriman Toolbar & PDF-like Cards -->
            <div class="bg-slate-50 border border-slate-300 rounded px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-[10.5px]">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="font-black text-slate-900">Alternatif Kondisi Pengiriman</span>
                    <div class="flex items-center gap-1" title="Berlaku untuk Barang + Logistik">
                        <span class="text-slate-600">Biaya Tambahan (%):</span>
                        <input type="text" inputmode="decimal"
                               :value="formatInputNum($el, form.additional_cost_percent)"
                               @input="handleFormattedPriceInput(form, 'additional_cost_percent', $event.target.value, $event); syncUnifiedAdditionalCostPercent()"
                               @blur="clearRawDraft($el, form.additional_cost_percent)"
                               placeholder="0"
                               class="w-16 bg-white border border-slate-300 rounded px-1.5 py-0.5 text-center font-mono font-bold">
                    </div>
                    <div class="flex items-center gap-1">
                        <span class="text-slate-600">Label:</span>
                        <input type="text" x-model="form.additional_cost_label"
                               class="w-28 bg-white border border-slate-300 rounded px-1.5 py-0.5">
                    </div>
                    <div class="flex items-center gap-1">
                        <span class="text-slate-600">Pajak:</span>
                        <input type="text" x-model="form.tax_note"
                               class="w-32 bg-white border border-slate-300 rounded px-1.5 py-0.5 font-semibold">
                    </div>
                    <div class="flex items-center gap-1">
                        <span class="text-slate-600">Round Up:</span>
                        <select x-model.number="form.roundup_digits"
                                class="bg-white border border-slate-300 rounded px-1.5 py-0.5 font-bold text-slate-900">
                            <option value="0">Satuan (0 desimal)</option>
                            <option value="1">1 Desimal (0,1)</option>
                            <option value="2">2 Desimal (0,01)</option>
                            <option value="-1">Puluhan (10)</option>
                            <option value="-2">Ratusan (100)</option>
                            <option value="-3">Ribuan (1.000)</option>
                        </select>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <button type="button" @click="generateAllAlternatives()"
                            class="px-2.5 py-1 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded">
                        Generate Kombinasi Material &times; Kondisi
                    </button>
                    <button type="button" @click="addManualAlternative()"
                            class="px-2.5 py-1 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded">
                        + Alternatif
                    </button>
                </div>
            </div>

            <!-- HPP 1 Biru: Satu Tampilan Pengisian & Alternatif Kondisi Pengiriman -->
            <div class="space-y-3 pt-1">
                <template x-for="(alt, aIdx) in form.alternatives" :key="'hpp_blue_' + aIdx">
                    <div class="rounded-xl border border-sky-300 bg-[#e0f2fe] shadow-xs overflow-hidden text-[11px]">
                        <!-- Header Card -->
                        <div class="bg-[#f3f4f6] border-b border-sky-200 px-3 py-2 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2 flex-1 min-w-0">
                                <div class="inline-flex items-center gap-1.5 shrink-0">
                                    <span class="font-black text-slate-900">HPP 1 (#<span x-text="aIdx + 1"></span>)</span>
                                    <button type="button" @click="toggleAltManualMode(alt)"
                                            :style="alt.is_manual_composition ? 'background-color: #0284c7; color: #ffffff;' : 'background-color: #e2e8f0; color: #334155;'"
                                            class="px-2 py-0.5 rounded text-[9.5px] font-bold whitespace-nowrap"
                                            title="Aktifkan/matikan input harga manual / komposisi campuran">
                                        <span x-text="alt.is_manual_composition ? 'Manual/Campuran' : 'Auto'"></span>
                                    </button>
                                </div>

                                <select x-model="alt.material_option_number" @change="syncAltMaterial(alt)"
                                        class="min-w-[180px] flex-1 sm:flex-initial sm:max-w-[230px] bg-white border border-slate-300 rounded-lg px-2 py-1 text-[10.5px] font-semibold text-slate-900">
                                    <option value="">-- Pilih Item / Input Manual --</option>
                                    <template x-for="m in form.material_items" :key="m.option_number">
                                        <option :value="m.option_number" x-text="'Op.' + m.option_number + ' - ' + (m.item_name || 'Material')"></option>
                                    </template>
                                </select>

                                <div class="min-w-[200px] flex-1 bg-[#e9d5ff] border border-purple-300 rounded-lg px-2 py-1">
                                    <select x-model="alt.condition_code_key" @change="syncAltCondition(alt)"
                                            class="w-full bg-transparent border-0 text-[10.5px] font-bold text-purple-950 focus:outline-none">
                                        <option value="">-- Pilih Kondisi Pengiriman --</option>
                                        <template x-for="c in form.shipping_conditions" :key="c.code_key">
                                            <option :value="c.code_key" x-text="c.name"></option>
                                        </template>
                                    </select>
                                </div>

                                <div class="min-w-[155px] bg-[#86efac] border border-emerald-400/70 rounded-lg px-2 py-1 flex items-center gap-1">
                                    <template x-if="!alt._so_custom && isKnownSoDestination(alt.so_destination)">
                                        <select :value="alt.so_destination || ''"
                                                x-effect="$nextTick(() => { $el.value = alt.so_destination || ''; })"
                                                @change="onSelectAltSoDestination(alt, $event.target.value)"
                                                class="w-full bg-transparent border-0 text-[10.5px] font-bold text-emerald-950 focus:outline-none">
                                            <option value="" x-text="selectedMaterialHasNoSo(alt) ? '-- Konfigurasi SO belum tersedia --' : '-- Pilih SO Tujuan --'"></option>
                                            <template x-for="so in distinctSoDestinations()" :key="'so_' + aIdx + '_' + so">
                                                <option :value="so" :selected="so === (alt.so_destination || '')" x-text="so"></option>
                                            </template>
                                            <option value="__custom__">Ketik Manual...</option>
                                        </select>
                                    </template>
                                    <template x-if="alt._so_custom || !isKnownSoDestination(alt.so_destination)">
                                        <div class="flex-1 flex items-center gap-1 min-w-0">
                                            <input type="text" x-model="alt.so_destination"
                                                   placeholder="Ketik SO Tujuan..."
                                                   class="flex-1 min-w-0 bg-white/80 border-b border-dashed border-emerald-700/60 px-1.5 py-0.5 text-[10px] font-bold text-emerald-950 placeholder-emerald-900/50 focus:outline-none">
                                            <button type="button" @click="alt._so_custom = false; if (!isKnownSoDestination(alt.so_destination)) alt.so_destination = '';"
                                                    title="Kembali ke pilihan dropdown"
                                                    class="px-1 text-[10px] font-bold text-emerald-900 hover:text-emerald-700">&larr;</button>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 shrink-0">
                                <button type="button" @click="removeAlternative(aIdx)"
                                        class="px-1.5 py-0.5 rounded text-rose-700 hover:bg-rose-100 font-bold text-sm leading-none"
                                        title="Hapus alternatif">&times;</button>
                            </div>
                        </div>

                        <!-- Two-Column Balanced Body -->
                        <div class="grid grid-cols-1 lg:grid-cols-12">
                            <!-- Kolom Kiri: Rincian Komponen HPP 1 -->
                            <div class="lg:col-span-7 bg-[#bae6fd] divide-y divide-sky-300/70">
                                <!-- Row 1: Nama Barang + Harga Awal + Toleransi + Harga Barang Akhir -->
                                <div class="px-3 py-2 flex items-center justify-between gap-3">
                                    <div class="min-w-0 flex-1 font-semibold text-slate-900 break-words">
                                        <template x-if="alt.is_manual_composition || !alt.material_option_number">
                                            <input type="text" x-model="alt.material_name" placeholder="Nama barang / komposisi..."
                                                   class="w-full bg-white/85 border-b border-dashed border-slate-400 px-1.5 py-0.5 font-semibold focus:outline-none">
                                        </template>
                                        <template x-if="!alt.is_manual_composition && alt.material_option_number">
                                            <span x-text="alt.material_name || '-'"></span>
                                        </template>
                                        <div class="text-[9.5px] text-slate-700 font-normal mt-0.5" x-show="altMaterialPercent(alt) > 0">
                                            Dasar: <span class="font-mono" x-text="formatNum(altMaterialPrice(alt))"></span>
                                            + <span x-text="formatNum(altMaterialPercent(alt))"></span>%
                                            (<span class="font-mono" x-text="formatNum(altMaterialAdditionalAmount(alt))"></span>)
                                        </div>
                                    </div>
                                    <div class="shrink-0 text-right font-mono font-semibold text-slate-900">
                                        <template x-if="alt.is_manual_composition || !alt.material_option_number">
                                            <div class="inline-flex items-center justify-end gap-1">
                                                <input type="text" inputmode="decimal"
                                                       :value="formatInputNum($el, alt.material_unit_price)"
                                                       @input="handleFormattedPriceInput(alt, 'material_unit_price', $event.target.value, $event)"
                                                       @blur="clearRawDraft($el, alt.material_unit_price)"
                                                       placeholder="0"
                                                       class="w-24 bg-white/90 border-b border-dashed border-slate-500 px-1.5 py-0.5 text-right font-mono font-semibold focus:outline-none">
                                                <span>/<span x-text="altUnit(alt)"></span></span>
                                                <span x-show="altMaterialPercent(alt) > 0" class="text-[10px] font-bold text-[#0369a1]" x-text="'→ ' + formatNum(altMaterialFinalPrice(alt))"></span>
                                            </div>
                                        </template>
                                        <template x-if="!alt.is_manual_composition && alt.material_option_number">
                                            <span x-text="formatNum(altMaterialFinalPrice(alt)) + ' /' + altUnit(alt)"></span>
                                        </template>
                                    </div>
                                </div>

                                <!-- Row 2: Biaya Logistik + Metode Pengiriman + Toleransi + Biaya Logistik Akhir -->
                                <div class="px-3 py-2 flex items-center justify-between gap-3">
                                    <div class="min-w-0 flex-1 break-words">
                                        <div class="font-semibold text-slate-900">Biaya Logistik</div>
                                        <template x-if="alt.is_manual_composition || !alt.condition_code_key">
                                            <input type="text" x-model="alt.shipping_condition_name" placeholder="Keterangan metode pengiriman..."
                                                   class="w-full mt-0.5 bg-white/85 border-b border-dashed border-slate-400 px-1.5 py-0.5 text-[10px] text-slate-700 focus:outline-none">
                                        </template>
                                        <template x-if="!alt.is_manual_composition && alt.condition_code_key">
                                            <div class="text-[10px] text-slate-600 leading-snug" x-show="alt.shipping_condition_name" x-text="alt.shipping_condition_name"></div>
                                        </template>
                                        <div class="text-[9.5px] text-slate-700 font-normal mt-0.5" x-show="altLogisticsPercent(alt) > 0">
                                            Dasar: <span class="font-mono" x-text="formatNum(altLogisticsPrice(alt))"></span>
                                            + <span x-text="formatNum(altLogisticsPercent(alt))"></span>%
                                            (<span class="font-mono" x-text="formatNum(altLogisticsAdditionalAmount(alt))"></span>)
                                        </div>
                                    </div>
                                    <div class="shrink-0 text-right font-mono font-semibold text-slate-900">
                                        <template x-if="alt.is_manual_composition || !alt.condition_code_key">
                                            <div class="inline-flex items-center justify-end gap-1">
                                                <input type="text" inputmode="decimal"
                                                       :value="formatInputNum($el, alt.logistics_unit_price)"
                                                       @input="handleFormattedPriceInput(alt, 'logistics_unit_price', $event.target.value, $event)"
                                                       @blur="clearRawDraft($el, alt.logistics_unit_price)"
                                                       placeholder="0"
                                                       class="w-24 bg-white/90 border-b border-dashed border-slate-500 px-1.5 py-0.5 text-right font-mono font-semibold focus:outline-none">
                                                <span>/<span x-text="altUnit(alt)"></span></span>
                                                <span x-show="altLogisticsPercent(alt) > 0" class="text-[10px] font-bold text-[#0369a1]" x-text="'→ ' + formatNum(altLogisticsFinalPrice(alt))"></span>
                                            </div>
                                        </template>
                                        <template x-if="!alt.is_manual_composition && alt.condition_code_key">
                                            <span x-text="formatNum(altLogisticsFinalPrice(alt)) + ' /' + altUnit(alt)"></span>
                                        </template>
                                    </div>
                                </div>

                                <!-- Row 3: Subtotal HPP 1 (Penjumlahan Nominal Final Barang + Logistik) -->
                                <div class="px-3 py-1.5 flex items-center justify-between gap-3 bg-sky-200/40">
                                    <span class="font-bold text-slate-900">Subtotal HPP 1</span>
                                    <span class="font-mono font-bold text-slate-950" x-text="formatNum(altFinalSubtotal(alt)) + ' /' + altUnit(alt)"></span>
                                </div>

                                <!-- Row 4: Toleransi Susut (Sudah termasuk di komponen) -->
                                <div class="px-3 py-1.5 flex items-center justify-between gap-3">
                                    <span class="text-slate-800">
                                        <span x-text="(form.additional_cost_label || 'Toleransi Susut') + ' (' + formatNum(altEffectivePercent(alt)) + '%)'"></span>
                                        <span x-show="altEffectivePercent(alt) > 0" class="text-[9.5px] text-slate-600 italic">(termasuk di atas)</span>
                                    </span>
                                    <span class="font-mono text-slate-900" x-text="formatNum(altAdditionalAmount(alt)) + ' /' + altUnit(alt)"></span>
                                </div>

                                <!-- Row 5: TOTAL HPP 1 -->
                                <div class="px-3 py-2.5 flex items-center justify-between gap-3 bg-sky-200/70">
                                    <div>
                                        <div class="font-black text-xs text-slate-950">TOTAL HPP 1</div>
                                        <div class="text-[9.5px] font-bold text-slate-700" x-text="form.tax_note"></div>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-base sm:text-lg font-black font-mono text-[#0c4a6e]" x-text="formatRp(altFinalTotal(alt)) + ' /' + altUnit(alt)"></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Kolom Kanan: Ringkasan Perhitungan & Catatan Marketing -->
                            <div class="lg:col-span-5 bg-[#e0f2fe] p-3.5 flex flex-col justify-between gap-3 border-t lg:border-t-0 lg:border-l border-sky-300/70">
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between gap-2 text-[11px]">
                                        <span class="text-slate-700 font-semibold">Subtotal HPP 1</span>
                                        <strong class="font-mono text-slate-950" x-text="formatRp(altFinalSubtotal(alt))"></strong>
                                    </div>
                                    <div class="flex items-start justify-between gap-2 text-[11px]">
                                        <div>
                                            <div class="text-slate-700 font-semibold" x-text="(form.additional_cost_label || 'Toleransi Susut') + ' (' + formatNum(altEffectivePercent(alt)) + '%)'"></div>
                                            <div class="text-[9.5px] text-slate-500 italic">(Barang + Logistik)</div>
                                        </div>
                                        <strong class="font-mono text-slate-950 shrink-0" x-text="formatRp(altAdditionalAmount(alt))"></strong>
                                    </div>
                                </div>
                                <input type="text" x-model="alt.marketing_note" placeholder="Catatan marketing / komposisi campuran..."
                                       class="w-full bg-white/85 border border-sky-200 rounded-lg px-2.5 py-1.5 text-[10.5px] focus:outline-none focus:border-sky-400">
                            </div>
                        </div>
                    </div>
                </template>
                <div x-show="form.alternatives.length === 0"
                     class="px-4 py-4 rounded-xl border border-dashed border-sky-300 bg-sky-50/70 text-center text-xs text-sky-900">
                    Belum ada baris HPP 1. Klik <strong>Generate Kombinasi Material &times; Kondisi</strong> atau <strong>+ Alternatif</strong> di atas.
                </div>
            </div>

            <!-- 8. Notes & Validity Box -->
            <div>
                <table class="w-full border border-slate-900 border-collapse text-[10.5px]">
                    <tr>
                        <td class="border border-slate-900 p-2 w-[20%] align-top">
                            <div class="font-bold text-slate-900 mb-1.5">NOTES :</div>
                            <button type="button" @click="form.document_notes.push('')"
                                    class="px-2 py-0.5 bg-slate-100 hover:bg-slate-200 border border-slate-300 text-slate-800 font-bold rounded text-[10px]">
                                + Tambah Note
                            </button>
                            <div class="text-[9.5px] text-slate-500 mt-1.5 leading-snug">
                                Blok teks di note lalu klik <strong>B / I / U / Stabilo</strong>.
                            </div>
                        </td>
                        <td class="border border-slate-900 p-2 w-[80%] align-top space-y-2">
                            <template x-for="(noteText, nIdx) in form.document_notes" :key="'note_' + nIdx">
                                <div class="border border-slate-200 rounded-lg p-1.5 bg-slate-50/60 space-y-1">
                                    <div class="flex flex-wrap items-center justify-between gap-1 pb-1 border-b border-slate-200">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <button type="button" @mousedown.prevent="applyNoteFormat($event, 'bold')" title="Tebal (Bold)"
                                                    class="px-1.5 py-0.5 bg-white hover:bg-slate-200 border border-slate-300 rounded font-black text-[10px]">B</button>
                                            <button type="button" @mousedown.prevent="applyNoteFormat($event, 'italic')" title="Miring (Italic)"
                                                    class="px-1.5 py-0.5 bg-white hover:bg-slate-200 border border-slate-300 rounded italic font-serif font-bold text-[10px]">I</button>
                                            <button type="button" @mousedown.prevent="applyNoteFormat($event, 'underline')" title="Garis Bawah"
                                                    class="px-1.5 py-0.5 bg-white hover:bg-slate-200 border border-slate-300 rounded underline font-bold text-[10px]">U</button>
                                            <span class="text-slate-300 mx-0.5">|</span>
                                            <span class="text-[9.5px] font-semibold text-slate-500">Stabilo:</span>
                                            <button type="button" @mousedown.prevent="applyNoteHighlight($event, '#fef08a')" title="Stabilo Kuning"
                                                    class="w-4 h-4 rounded border border-amber-400 bg-[#fef08a]"></button>
                                            <button type="button" @mousedown.prevent="applyNoteHighlight($event, '#bbf7d0')" title="Stabilo Hijau"
                                                    class="w-4 h-4 rounded border border-emerald-400 bg-[#bbf7d0]"></button>
                                            <button type="button" @mousedown.prevent="applyNoteHighlight($event, '#bae6fd')" title="Stabilo Biru"
                                                    class="w-4 h-4 rounded border border-sky-400 bg-[#bae6fd]"></button>
                                            <button type="button" @mousedown.prevent="applyNoteHighlight($event, '#fecdd3')" title="Stabilo Pink"
                                                    class="w-4 h-4 rounded border border-rose-400 bg-[#fecdd3]"></button>
                                            <button type="button" @mousedown.prevent="applyNoteHighlight($event, 'transparent')" title="Hapus Stabilo"
                                                    class="px-1.5 py-0.5 bg-white hover:bg-slate-200 border border-slate-300 rounded text-[9px] text-slate-600">No Stabilo</button>
                                            <button type="button" @mousedown.prevent="applyNoteFormat($event, 'removeFormat')" title="Bersihkan Format"
                                                    class="px-1.5 py-0.5 bg-white hover:bg-slate-200 border border-slate-300 rounded text-[9px] text-slate-600">Reset</button>
                                        </div>
                                        <button type="button" @click="form.document_notes.splice(nIdx, 1)" x-show="form.document_notes.length > 1"
                                                class="text-rose-600 font-bold px-1.5 text-xs">&times;</button>
                                    </div>
                                    <div class="flex items-start gap-1.5">
                                        <span class="font-bold text-slate-600 pt-0.5">*</span>
                                        <div contenteditable="true"
                                             data-note-editor
                                             x-init="$el.innerHTML = form.document_notes[nIdx] || ''"
                                             @input="form.document_notes[nIdx] = $el.innerHTML"
                                             class="flex-1 min-h-[24px] bg-white border border-slate-200 rounded px-2 py-1 focus:outline-none focus:ring-1 focus:ring-[#007c36] text-[11px] leading-relaxed"></div>
                                    </div>
                                </div>
                            </template>
                        </td>
                    </tr>
                </table>
                <div class="border border-t-0 border-slate-900 bg-[#fef08a] px-3 py-1.5 font-bold flex flex-wrap items-center gap-3 text-[10.5px]">
                    <div class="flex items-center gap-1.5">
                        <span>* HPP1 ini berlaku mulai</span>
                        <input type="date" x-model="form.valid_from" class="bg-white/90 border border-amber-400 rounded px-1.5 py-0.5 font-semibold text-[10.5px]">
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span>* Valid sampai</span>
                        <input type="date" x-model="form.valid_until" class="bg-white/90 border border-amber-400 rounded px-1.5 py-0.5 font-semibold text-[10.5px]">
                    </div>
                </div>
                <div class="border border-t-0 border-slate-900 bg-[#86efac] px-3 py-1">
                    <input type="text" x-model="form.validity_note"
                           class="w-full bg-transparent border-0 font-bold text-slate-900 text-[10.5px] focus:outline-none">
                </div>
            </div>

            <!-- 9. Dynamic 3-Group Approval Signature Table -->
            <div class="pt-1 space-y-1.5">
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                    <span class="font-bold text-slate-800">Tabel Tanda Tangan Persetujuan (Otomatis Terbawa ke PDF)</span>
                    <div class="flex items-center gap-1.5">
                        <span class="text-[10.5px] font-semibold text-slate-600">Urutan Approval:</span>
                        <select x-model="form.approval_mode" class="px-2 py-0.5 border border-slate-300 rounded bg-white text-[10.5px] font-bold">
                            <option value="sequential">Berurutan (Sequential)</option>
                            <option value="parallel">Paralel (Bersamaan)</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full border border-slate-900 border-collapse text-[10.5px]">
                        <thead>
                            <tr class="bg-[#f3f4f6] font-bold">
                                <th :colspan="Math.max(1, signersInGroup('membuat').length)" class="border border-slate-900 px-2.5 py-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>Membuat</span>
                                        <button type="button" @click="addSigner('membuat')" title="Tambah penandatangan Membuat kesamping"
                                                class="w-5 h-5 inline-flex items-center justify-center bg-[#007c36] hover:bg-[#00632b] text-white rounded font-black text-xs">+</button>
                                    </div>
                                </th>
                                <th :colspan="Math.max(1, signersInGroup('mengetahui').length)" class="border border-slate-900 px-2.5 py-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>Mengetahui</span>
                                        <button type="button" @click="addSigner('mengetahui')" title="Tambah penandatangan Mengetahui kesamping"
                                                class="w-5 h-5 inline-flex items-center justify-center bg-[#007c36] hover:bg-[#00632b] text-white rounded font-black text-xs">+</button>
                                    </div>
                                </th>
                                <th :colspan="Math.max(1, signersInGroup('menyetujui').length)" class="border border-slate-900 px-2.5 py-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>Menyetujui</span>
                                        <button type="button" @click="addSigner('menyetujui')" title="Tambah penandatangan Menyetujui kesamping"
                                                class="w-5 h-5 inline-flex items-center justify-center bg-[#007c36] hover:bg-[#00632b] text-white rounded font-black text-xs">+</button>
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <template x-for="(signer, colIdx) in orderedSignersForTable()" :key="signer.signer_group + '_' + colIdx">
                                    <td class="border border-slate-900 p-2 align-top min-w-[205px] bg-white">
                                        <div class="flex justify-end mb-1">
                                            <button type="button" @click="removeSignerObj(signer)" title="Hapus penandatangan"
                                                    class="text-rose-600 hover:text-rose-800 font-bold text-xs leading-none">&times;</button>
                                        </div>
                                        <select x-model="signer.user_id" @change="onSelectSignerUser(signer)"
                                                class="w-full px-2 py-1 border border-slate-300 rounded bg-white font-semibold text-[10.5px]">
                                            <option value="">-- Akun / Master Pegawai --</option>
                                            <template x-for="u in users" :key="u.id">
                                                <option :value="u.id" x-text="u.name + ' (' + u.position + ')'"></option>
                                            </template>
                                        </select>
                                        <div class="h-9 flex items-center justify-center text-[10px] italic text-slate-400 border-b border-dashed border-slate-200 my-1">
                                            [Tanda Tangan Digital]
                                        </div>
                                        <input type="text" x-model="signer.name" placeholder="Nama lengkap penandatangan"
                                               class="w-full text-center font-bold text-slate-900 border-0 border-b border-transparent focus:border-slate-300 focus:outline-none">
                                        <input type="text" x-model="signer.position" placeholder="Jabatan penandatangan"
                                               class="w-full text-center text-[10px] text-slate-600 border-0 border-b border-transparent focus:border-slate-300 focus:outline-none">
                                        <input type="email" x-model="signer.email" placeholder="email@saranalogistikindonesia.com"
                                               class="w-full text-center text-[10px] text-slate-400 border-0 focus:outline-none">
                                    </td>
                                </template>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </form>

    @include('hpp._history_drawer', ['versions' => $documentVersions ?? collect()])

    <datalist id="customerSuggestions">
        @foreach($customers as $cust)
            <option value="{{ $cust->name }}"></option>
        @endforeach
    </datalist>
    <datalist id="supplierSuggestions">
        @foreach($suppliers as $sup)
            <option value="{{ $sup->name }}"></option>
        @endforeach
    </datalist>
    <datalist id="masterItemSuggestions">
        @foreach($masterItems as $mi)
            <option value="{{ $mi->name }}">{{ $mi->code }} ({{ $mi->standard_unit ?? $mi->defaultUnit?->code ?? 'sak' }})</option>
        @endforeach
    </datalist>
    <datalist id="unitSuggestions">
        @foreach($masterUnits as $mu)
            <option value="{{ $mu->code }}">{{ $mu->name }}</option>
        @endforeach
    </datalist>
    <datalist id="shippingConditionSuggestions">
        @foreach($defaultConditionSuggestions as $sug)
            <option value="{{ $sug }}"></option>
        @endforeach
        @foreach($shippingConditionTemplates as $tpl)
            <option value="{{ $tpl->name }}"></option>
        @endforeach
    </datalist>

    <!-- Submit Confirmation Modal -->
    <div x-show="showSubmitConfirm" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 shadow-2xl">
            <h3 class="text-base font-bold text-slate-900">Ajukan Tanda Tangan FORM HPP 1</h3>
            <p class="text-xs text-slate-600 leading-relaxed">
                Dokumen <strong class="font-mono" x-text="previewDocNumber()"></strong> akan masuk ke status <strong>Menunggu Approval</strong>, dikunci dari pengeditan langsung, dan dikirimkan kepada para penandatangan yang dipilih.
            </p>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="showSubmitConfirm = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl">Batal</button>
                <button type="button" @click="submitAction('submit')" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl">
                    Ya, Ajukan Sekarang
                </button>
            </div>
        </div>
    </div>

    <!-- Quick Add Project Modal -->
    <div x-show="showProjectModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-sm font-bold text-slate-900">Tambah Proyek Master Baru</h3>
                <button type="button" @click="showProjectModal = false" class="text-slate-400 hover:text-slate-700 font-bold">&times;</button>
            </div>
            <div class="space-y-3 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Proyek (Unik) *</label>
                    <input type="text" x-model="newProject.code" placeholder="Contoh: MRK" class="w-full px-3 py-2 border border-slate-300 rounded-xl uppercase">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Proyek *</label>
                    <input type="text" x-model="newProject.name" placeholder="Nama lengkap proyek" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Lokasi Default</label>
                    <input type="text" x-model="newProject.default_location" placeholder="Kota / Lokasi" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Asal Pemuatan Default</label>
                    <input type="text" x-model="newProject.default_loading_origin" placeholder="Pelabuhan muat" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div x-show="projectModalError" x-text="projectModalError" class="text-rose-600 font-semibold"></div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="showProjectModal = false" class="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl">Batal</button>
                <button type="button" @click="saveNewProject()" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl">Simpan Proyek</button>
            </div>
        </div>
    </div>

    <!-- Quick Add Master Item Modal -->
    <div x-show="showItemModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-sm font-bold text-slate-900">Tambah Master Item HPP 1</h3>
                <button type="button" @click="showItemModal = false" class="text-slate-400 hover:text-slate-700 font-bold">&times;</button>
            </div>
            <div class="space-y-3 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Item / Barang *</label>
                    <input type="text" x-model="newItem.name" placeholder="Contoh: Semen Portland 50kg" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Item (Opsional)</label>
                    <input type="text" x-model="newItem.code" placeholder="Otomatis jika dikosongkan" class="w-full px-3 py-2 border border-slate-300 rounded-xl uppercase">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kategori</label>
                    <input type="text" x-model="newItem.category" placeholder="Material / Logistik / dll" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Satuan Standar (Default)</label>
                    <input type="text" list="unitSuggestions" x-model="newItem.standard_unit" placeholder="SAK / TON / CTN" class="w-full px-3 py-2 border border-slate-300 rounded-xl uppercase">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Satuan Tambahan Item (Bisa Pilih Beberapa)</label>
                    <div class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto p-1 border border-slate-200 rounded-xl bg-slate-50">
                        <template x-for="u in masterUnits" :key="'nmu_' + u.id">
                            <label class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white border border-slate-200 text-[11px] cursor-pointer">
                                <input type="checkbox" :value="u.id" x-model="newItem.unit_ids" class="rounded text-[#007c36]">
                                <span class="font-mono font-bold" x-text="u.code"></span>
                            </label>
                        </template>
                    </div>
                </div>
                <div x-show="itemModalError" x-text="itemModalError" class="text-rose-600 font-semibold"></div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="showItemModal = false" class="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl">Batal</button>
                <button type="button" @click="saveNewMasterItem()" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl">Simpan Master Item</button>
            </div>
        </div>
    </div>

    <!-- Quick Add Master Satuan Modal -->
    <div x-show="showUnitModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-sm font-bold text-slate-900">Tambah Master Satuan HPP 1</h3>
                <button type="button" @click="showUnitModal = false" class="text-slate-400 hover:text-slate-700 font-bold">&times;</button>
            </div>
            <div class="space-y-3 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Satuan *</label>
                    <input type="text" x-model="newUnit.code" placeholder="Contoh: SAK / TON / M3" class="w-full px-3 py-2 border border-slate-300 rounded-xl uppercase">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Satuan *</label>
                    <input type="text" x-model="newUnit.name" placeholder="Contoh: Sak 50 Kg" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div x-show="unitModalError" x-text="unitModalError" class="text-rose-600 font-semibold"></div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="showUnitModal = false" class="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl">Batal</button>
                <button type="button" @click="saveNewMasterUnit()" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl">Simpan Satuan</button>
            </div>
        </div>
    </div>
</div>
</div>

<script>
function hppStructuredForm() {
    return {
        documentId: {{ $document ? (int) $document->id : 'null' }},
        storeUrl: '{{ route('hpp.store') }}',
        updateUrl: '{{ $document ? route('hpp.update', $document->id) : '' }}',
        showUrl: '{{ $document ? route('hpp.show', $document->id) : '' }}',
        unlockUrl: '{{ $document ? route('hpp.lock.release', $document->id) : '' }}',
        autosaveUrl: '{{ route('hpp.autosave') }}',
        heartbeatUrl: '{{ $document ? route('hpp.heartbeat', $document->id) : '' }}',
        autosavedDocNumber: @json($revision?->document_number ?? ''),
        lastModifiedText: @json($lastModifiedInitialText),
        lockOrConflictMessage: '',
        historyDrawerOpen: false,
        isFullscreen: false,
        autosaveState: 'saved',
        autosaveTimer: null,
        isDirtyForAutosave: false,
        projects: @json($projectsMeta),
        masterItems: @json($masterItemsMeta),
        masterUnits: @json($masterUnitsMeta),
        users: @json($users),
        form: @json($initialPayload),
        afterSaveAction: 'draft',
        serializedPayload: '',
        autosaveStatus: '',
        showSubmitConfirm: false,
        showProjectModal: false,
        projectModalError: '',
        newProject: { code: '', name: '', default_location: '', default_loading_origin: '' },
        showHeaderItemDropdown: false,
        showItemModal: false,
        itemModalError: '',
        newItem: { name: '', code: '', category: '', standard_unit: 'SAK', unit_ids: [] },
        showUnitModal: false,
        unitModalError: '',
        newUnit: { code: '', name: '' },
        rawInputDrafts: new WeakMap(),
        storageKey: 'hpp1_form_{{ $isEdit ? "doc_" . $document->id . "_rev_" . $revision->id : "new" }}',
        offlineSyncKey: 'hpp1_offline_pending_{{ $isEdit ? "doc_" . $document->id : "new" }}',

        init() {
            if (!this.form.hpp_project_id && this.projects.length > 0) {
                this.form.hpp_project_id = this.projects[0].id;
                this.onProjectChange();
            }

            if (this.form.logistics_items.length === 0) {
                this.addLogisticsRow();
            }
            if (this.form.material_items.length === 0) {
                this.addMaterialRow();
            }

            ['membuat', 'mengetahui', 'menyetujui'].forEach(g => {
                if (this.signersInGroup(g).length === 0) {
                    this.addSigner(g);
                }
            });

            this.syncAllAlternativesFromMaterials();

            // Scroll cleanly to validation error summary if submit failed
            const errBox = document.getElementById('validationErrorAlert');
            if (errBox) {
                errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }

            // Pulihkan perubahan offline jika sempat terputus koneksi
            try {
                const pendingOffline = localStorage.getItem(this.offlineSyncKey);
                if (pendingOffline) {
                    const parsed = JSON.parse(pendingOffline);
                    if (parsed && typeof parsed === 'object') {
                        this.form = Object.assign({}, this.form, parsed);
                        if (navigator.onLine) {
                            setTimeout(() => this.triggerDbAutosave(), 600);
                        }
                    }
                }
            } catch (e) {}

            this.$watch('form', () => {
                this.isDirtyForAutosave = true;
                try {
                    localStorage.setItem(this.storageKey, JSON.stringify(this.form));
                } catch (e) {}

                if (!navigator.onLine) {
                    this.autosaveState = 'offline';
                    this.autosaveStatus = 'Koneksi terputus — perubahan disimpan lokal';
                    try {
                        localStorage.setItem(this.offlineSyncKey, JSON.stringify(this.form));
                    } catch (e) {}
                    return;
                }

                this.scheduleDbAutosave();
            }, { deep: true });

            setInterval(() => {
                if (this.isDirtyForAutosave && navigator.onLine) {
                    this.triggerDbAutosave();
                }
            }, 30000);

            window.addEventListener('online', () => {
                if (localStorage.getItem(this.offlineSyncKey) || this.isDirtyForAutosave) {
                    this.triggerDbAutosave();
                }
            });

            if (this.heartbeatUrl) {
                this.startHeartbeat();
            }

            window.addEventListener('pagehide', () => {
                if (this.documentId && this.unlockUrl && !this._isInternalSubmit && !this._isInternalExit) {
                    const fd = new FormData();
                    fd.append('_token', '{{ csrf_token() }}');
                    navigator.sendBeacon(this.unlockUrl, fd);
                }
            });
        },

        scheduleDbAutosave() {
            clearTimeout(this.autosaveTimer);
            this.autosaveTimer = setTimeout(() => {
                this.triggerDbAutosave();
            }, 1800);
        },

        async triggerDbAutosave() {
            if (!navigator.onLine) {
                this.autosaveState = 'offline';
                this.autosaveStatus = 'Mode Offline — menunggu koneksi';
                try {
                    localStorage.setItem(this.offlineSyncKey, JSON.stringify(this.form));
                } catch (e) {}
                return;
            }

            this.autosaveState = 'saving';
            this.autosaveStatus = 'Menyimpan...';

            try {
                const res = await fetch(this.autosaveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        document_id: this.documentId,
                        payload_json: JSON.stringify(this.form),
                    }),
                });
                const data = await res.json();

                if (res.status === 423 || res.status === 409) {
                    this.autosaveState = 'error';
                    this.autosaveStatus = 'Gagal menyimpan (Dokumen terkunci / konflik)';
                    this.lockOrConflictMessage = data.message || 'Dokumen sedang dikunci oleh editor lain.';
                    return;
                }

                if (!res.ok) {
                    this.autosaveState = 'error';
                    this.autosaveStatus = data.message || 'Gagal Menyimpan';
                    return;
                }

                this.documentId = data.document_id;
                this.autosavedDocNumber = data.document_number;
                this.updateUrl = data.update_url;
                this.unlockUrl = data.unlock_url || ('/hpp/' + data.document_id + '/unlock');
                this.showUrl = '/hpp/' + data.document_id;
                this.heartbeatUrl = data.heartbeat_url;
                this.form.expected_version_lock = data.version_lock;
                this.lastModifiedText = data.last_modified_text;
                this.isDirtyForAutosave = false;
                this.autosaveState = 'saved';
                this.autosaveStatus = 'Tersimpan';

                try {
                    localStorage.removeItem(this.offlineSyncKey);
                } catch (e) {}

                if (this.heartbeatUrl && !this._heartbeatStarted) {
                    this.startHeartbeat();
                }
            } catch (err) {
                this.autosaveState = 'offline';
                this.autosaveStatus = 'Gagal Menyimpan (Offline) — disimpan lokal';
                try {
                    localStorage.setItem(this.offlineSyncKey, JSON.stringify(this.form));
                } catch (e) {}
            }
        },

        startHeartbeat() {
            if (this._heartbeatStarted || !this.heartbeatUrl) return;
            this._heartbeatStarted = true;
            setInterval(async () => {
                if (!this.heartbeatUrl || !navigator.onLine) return;
                try {
                    const res = await fetch(this.heartbeatUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        },
                    });
                    const data = await res.json();
                    if (res.status === 423 || data.locked_by_other) {
                        this.lockOrConflictMessage = data.message || ('Dokumen sedang diedit oleh ' + (data.locked_by_name || 'pengguna lain') + '.');
                    }
                } catch (e) {}
            }, 30000);
        },

        async exitToIndex() {
            this._isInternalExit = true;
            if (this.documentId && this.unlockUrl) {
                try {
                    await fetch(this.unlockUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        },
                        keepalive: true,
                    });
                } catch (e) {}
            }
            window.location.href = '{{ route('hpp.index') }}';
        },

        releaseLockAndExit() {
            this.exitToIndex();
        },

        filteredMasterItems(query) {
            const q = String(query || '').trim().toLowerCase();
            if (!q) return this.masterItems.slice(0, 20);
            return this.masterItems
                .filter(i => String(i.name).toLowerCase().includes(q) || String(i.code).toLowerCase().includes(q))
                .slice(0, 20);
        },

        selectHeaderMasterItem(mi) {
            this.form.hpp_item_id = mi.id;
            this.form.item_name = mi.name;
            if (mi.default_unit_id) {
                this.form.hpp_unit_id = mi.default_unit_id;
            }
            if (mi.standard_unit) {
                this.form.unit = mi.standard_unit;
            }
            this.showHeaderItemDropdown = false;
        },

        syncHeaderUnitId() {
            const code = String(this.form.unit || '').trim().toLowerCase();
            const found = this.masterUnits.find(u => String(u.code).toLowerCase() === code);
            this.form.hpp_unit_id = found ? found.id : '';
        },

        itemRegisteredUnits(itemId, itemName) {
            const nameLower = String(itemName || '').trim().toLowerCase();
            const found = this.masterItems.find(i =>
                (itemId && String(i.id) === String(itemId))
                || (nameLower !== '' && String(i.name || '').trim().toLowerCase() === nameLower)
            );
            if (!found) return [];
            const codes = Array.isArray(found.unit_codes) ? [...found.unit_codes] : [];
            if (found.standard_unit && !codes.includes(String(found.standard_unit).toUpperCase())) {
                codes.unshift(String(found.standard_unit).toUpperCase());
            }
            return codes;
        },

        itemUnitOptions(itemId, itemName) {
            const registered = this.itemRegisteredUnits(itemId, itemName);
            const all = [...registered];
            this.masterUnits.forEach(u => {
                const c = String(u.code || '').toUpperCase().trim();
                if (c && !all.includes(c)) all.push(c);
            });
            return all;
        },

        inferUnitFromText(text) {
            const match = String(text || '').match(/\(([A-Za-z0-9]{1,12})\)\s*$/);
            if (!match) return '';
            const candidate = match[1].toUpperCase();
            const exists = this.masterUnits.some(u => String(u.code || '').toUpperCase() === candidate);
            return exists ? candidate : candidate;
        },

        matchLogisticsMasterItem(row) {
            const q = String(row.item_name || '').trim().toLowerCase();
            const found = this.masterItems.find(i => String(i.name).toLowerCase() === q);
            row.hpp_item_id = found ? found.id : '';
            const inferredUnit = (found && found.standard_unit) ? String(found.standard_unit).toUpperCase() : this.inferUnitFromText(row.item_name);
            if (inferredUnit && !row._unitTouched) {
                row.price_unit = inferredUnit;
            }
            if ((!row.hpp1_unit || row.hpp1_unit === '') && (this.form.unit || inferredUnit)) {
                row.hpp1_unit = this.form.unit || inferredUnit;
            }
        },

        matchMaterialMasterItem(mat) {
            const q = String(mat.item_name || '').trim().toLowerCase();
            const found = this.masterItems.find(i => String(i.name).toLowerCase() === q);
            mat.hpp_item_id = found ? found.id : '';
            const inferredUnit = (found && found.standard_unit) ? String(found.standard_unit).toUpperCase() : this.inferUnitFromText(mat.item_name);
            if (inferredUnit) {
                if (!mat.unit) mat.unit = inferredUnit;
                if (!mat.hpp1_unit) mat.hpp1_unit = inferredUnit;
            }
        },

        openQuickItemModal() {
            this.itemModalError = '';
            const defaultUnitObj = this.masterUnits.find(u => String(u.code).toUpperCase() === String(this.form.unit || 'SAK').toUpperCase());
            this.newItem = {
                name: this.form.item_name || '',
                code: '',
                category: '',
                standard_unit: this.form.unit || 'SAK',
                unit_ids: defaultUnitObj ? [defaultUnitObj.id] : [],
            };
            this.showItemModal = true;
        },

        async saveNewMasterItem() {
            this.itemModalError = '';
            try {
                const res = await fetch('{{ route('hpp.master.items.store') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify(this.newItem),
                });
                const data = await res.json();
                if (!res.ok) {
                    this.itemModalError = data.message || 'Gagal menambahkan Master Item.';
                    return;
                }
                this.masterItems.push(data.item);
                this.selectHeaderMasterItem(data.item);
                this.showItemModal = false;
            } catch (e) {
                this.itemModalError = 'Terjadi kesalahan jaringan.';
            }
        },

        async saveNewMasterUnit() {
            this.unitModalError = '';
            try {
                const res = await fetch('{{ route('hpp.master.units.store') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify(this.newUnit),
                });
                const data = await res.json();
                if (!res.ok) {
                    this.unitModalError = data.message || 'Gagal menambahkan Master Satuan.';
                    return;
                }
                this.masterUnits.push(data.unit);
                this.form.unit = data.unit.code;
                this.form.hpp_unit_id = data.unit.id;
                this.newUnit = { code: '', name: '' };
                this.showUnitModal = false;
            } catch (e) {
                this.unitModalError = 'Terjadi kesalahan jaringan.';
            }
        },

        romanMonth(monthNum) {
            const romans = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
            return romans[(Number(monthNum) || 1) - 1] || 'I';
        },

        previewDocNumber() {
            if (this.autosavedDocNumber) {
                return this.autosavedDocNumber;
            }
            const p = this.projects.find(item => String(item.id) === String(this.form.hpp_project_id));
            const dateStr = this.form.document_date || '{{ now()->toDateString() }}';
            const parts = String(dateStr).split('-');
            const year = parts[0] || '{{ now()->format('Y') }}';
            const monthRoman = this.romanMonth(parts[1] || {{ now()->month }});
            if (!p) {
                return '001/SLI/' + monthRoman + '/' + year;
            }
            const seq = String(p.next_sequence || 1).padStart(3, '0');
            const code = String(p.code || 'PRJ').replace(/[^A-Za-z0-9]/g, '').toUpperCase() || 'PRJ';
            if (code === 'SLI') {
                return seq + '/SLI/' + monthRoman + '/' + year;
            }
            return seq + '/SLI/' + code + '/' + monthRoman + '/' + year;
        },

        onProjectChange() {
            const p = this.projects.find(item => String(item.id) === String(this.form.hpp_project_id));
            if (!p) return;
            this.form.project_name = p.name;
            if (p.default_location) this.form.project_location = p.default_location;
            if (p.default_loading_origin) this.form.loading_origin = p.default_loading_origin;
        },

        async saveNewProject() {
            this.projectModalError = '';
            try {
                const res = await fetch('{{ route('hpp.projects.store') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify(this.newProject),
                });
                const data = await res.json();
                if (!res.ok) {
                    this.projectModalError = data.message || 'Gagal menambah proyek.';
                    return;
                }
                const proj = {
                    id: data.project.id,
                    code: data.project.code,
                    name: data.project.name,
                    default_location: data.project.default_location || '',
                    default_loading_origin: data.project.default_loading_origin || '',
                    next_sequence: data.project.next_sequence || 1,
                };
                this.projects.push(proj);
                this.form.hpp_project_id = proj.id;
                this.onProjectChange();
                this.newProject = { code: '', name: '', default_location: '', default_loading_origin: '' };
                this.showProjectModal = false;
            } catch (err) {
                this.projectModalError = 'Terjadi kesalahan jaringan.';
            }
        },

        addLogisticsRow() {
            this.form.logistics_items.push({
                hpp_item_id: '',
                item_name: '',
                supplier_name: '',
                offer_month: '',
                offer_date: '',
                price: 0,
                price_unit: this.form.unit || 'SAK',
                _unitTouched: false,
                qty_factor: 1,
                conversion_quantity: 1,
                hpp1_unit: this.form.unit || 'SAK',
                price_condition: '',
                tax_inclusion: '',
                additional_note: '',
            });
        },

        duplicateLogisticsRow(idx) {
            const copy = JSON.parse(JSON.stringify(this.form.logistics_items[idx]));
            this.form.logistics_items.splice(idx + 1, 0, copy);
        },

        removeLogisticsRow(idx) {
            if (!confirm('Hapus baris logistik ini?')) return;
            this.form.logistics_items.splice(idx, 1);
        },

        logisticsRowTotal(row) {
            const price = Math.max(0, Number(row.price) || 0);
            const factor = (Number(row.qty_factor) || 1) > 0 ? Number(row.qty_factor) : 1;
            const convQty = (Number(row.conversion_quantity) || 1) > 0 ? Number(row.conversion_quantity) : 1;
            return (price * factor) / convQty;
        },

        logisticsTotal() {
            return this.form.logistics_items.reduce((sum, r) => sum + this.logisticsRowTotal(r), 0);
        },

        addMaterialRow() {
            const nextOpt = this.form.material_items.reduce((max, m) => Math.max(max, Number(m.option_number) || 0), 0) + 1;
            this.form.material_items.push({
                hpp_item_id: this.form.hpp_item_id || '',
                option_number: nextOpt,
                item_name: this.form.item_name || '',
                supplier_name: '',
                price: 0,
                unit: this.form.unit || 'sak',
                hpp1_unit: this.form.unit || 'sak',
                conversion_factor: 1,
                conversion_quantity: 1,
                price_condition: '',
                so_destination: '',
                note: '',
            });
        },

        duplicateMaterialRow(idx) {
            const copy = JSON.parse(JSON.stringify(this.form.material_items[idx]));
            copy.option_number = this.form.material_items.reduce((max, m) => Math.max(max, Number(m.option_number) || 0), 0) + 1;
            this.form.material_items.splice(idx + 1, 0, copy);
        },

        removeMaterialRow(idx) {
            if (!confirm('Hapus baris material ini?')) return;
            this.form.material_items.splice(idx, 1);
        },

        materialHpp1Price(mat) {
            const price = Math.max(0, Number(mat.price) || 0);
            const factor = (Number(mat.conversion_factor) || 1) > 0 ? Number(mat.conversion_factor) : 1;
            const convQty = (Number(mat.conversion_quantity) || 1) > 0 ? Number(mat.conversion_quantity) : 1;
            return (price * factor) / convQty;
        },

        addShippingCondition(name, divisor = 1, templateId = null) {
            const codeKey = 'cond_' + (Date.now() + Math.floor(Math.random() * 1000));
            const allOps = this.form.logistics_items.map((_, i) => i + 1);
            this.form.shipping_conditions.push({
                hpp_shipping_condition_id: templateId,
                code_key: codeKey,
                name: name || '',
                selected_logistics_options: allOps,
                formula_label: '',
                extra_fee: 0,
                unit_divisor: divisor || 1,
                unit_label: this.form.unit || 'sak',
                save_as_template: false,
            });
        },

        removeShippingCondition(idx) {
            if (!confirm('Hapus kondisi pengiriman ini?')) return;
            this.form.shipping_conditions.splice(idx, 1);
        },

        isOptionSelected(cond, opNum) {
            return (cond.selected_logistics_options || []).map(Number).includes(Number(opNum));
        },

        toggleConditionOption(cond, opNum) {
            if (!Array.isArray(cond.selected_logistics_options)) {
                cond.selected_logistics_options = [];
            }
            const num = Number(opNum);
            const pos = cond.selected_logistics_options.map(Number).indexOf(num);
            if (pos >= 0) {
                cond.selected_logistics_options.splice(pos, 1);
            } else {
                cond.selected_logistics_options.push(num);
            }
        },

        selectAllConditionOptions(cond) {
            cond.selected_logistics_options = this.form.logistics_items.map((_, i) => i + 1);
        },

        conditionSubtotal(cond) {
            const selected = (cond.selected_logistics_options || []).map(Number);
            let sum = 0;
            this.form.logistics_items.forEach((item, idx) => {
                if (selected.includes(idx + 1)) {
                    sum += this.logisticsRowTotal(item);
                }
            });
            return sum + Math.max(0, Number(cond.extra_fee) || 0);
        },

        conditionPerUnit(cond) {
            const div = Number(cond.unit_divisor) > 0 ? Number(cond.unit_divisor) : 1;
            return this.conditionSubtotal(cond) / div;
        },

        generateAllAlternatives() {
            const materials = this.form.material_items.filter(m => String(m.item_name || '').trim() !== '');
            const conditions = this.form.shipping_conditions.filter(c => String(c.name || '').trim() !== '');
            if (materials.length === 0 || conditions.length === 0) {
                alert('Isi minimal 1 Material dan 1 Kondisi Pengiriman terlebih dahulu.');
                return;
            }
            const nextList = [];
            materials.forEach(mat => {
                conditions.forEach(cond => {
                    nextList.push({
                        material_option_number: Number(mat.option_number),
                        condition_code_key: cond.code_key,
                        material_name: mat.item_name,
                        material_price_condition: mat.price_condition || '',
                        shipping_condition_name: cond.name,
                        so_destination: mat.so_destination || '',
                        material_unit_price: this.materialHpp1Price(mat),
                        logistics_unit_price: this.conditionPerUnit(cond),
                        additional_cost_percent: null,
                        material_additional_cost_percent: null,
                        logistics_additional_cost_percent: null,
                        marketing_note: '',
                        is_selected_for_final: false,
                        is_manual_composition: false,
                    });
                });
            });
            this.form.alternatives = nextList;
        },

        addManualAlternative() {
            this.form.alternatives.push({
                material_option_number: '',
                condition_code_key: '',
                material_name: '',
                material_price_condition: '',
                shipping_condition_name: '',
                so_destination: '',
                material_unit_price: 0,
                logistics_unit_price: 0,
                additional_cost_percent: null,
                material_additional_cost_percent: null,
                logistics_additional_cost_percent: null,
                marketing_note: '',
                is_selected_for_final: false,
                is_manual_composition: true,
                _explicit_manual: false,
            });
        },

        toggleAltManualMode(alt) {
            alt.is_manual_composition = !alt.is_manual_composition;
            alt._explicit_manual = alt.is_manual_composition;
            if (alt.is_manual_composition) {
                alt.material_unit_price = this.altMaterialPrice(alt);
                alt.logistics_unit_price = this.altLogisticsPrice(alt);
            } else {
                this.syncAltMaterial(alt);
                this.syncAltCondition(alt);
            }
        },

        distinctSoDestinations() {
            const list = [];
            this.form.material_items.forEach(m => {
                const so = String(m.so_destination || '').trim();
                if (so !== '' && !list.includes(so)) {
                    list.push(so);
                }
            });
            return list;
        },

        isKnownSoDestination(val) {
            const v = String(val || '').trim();
            if (v === '') return true;
            return this.distinctSoDestinations().includes(v);
        },

        onSelectAltSoDestination(alt, selectedVal) {
            if (selectedVal === '__custom__') {
                alt._so_custom = true;
                return;
            }
            alt._so_custom = false;
            alt.so_destination = selectedVal;

            // Harga barang mengikuti item semen + SO Tujuan yang dipilih (tanpa mengubah biaya logistik)
            const normSo = String(selectedVal || '').trim().toLowerCase();
            if (normSo !== '' && !alt._explicit_manual) {
                const currentName = String(alt.material_name || '').trim().toLowerCase();
                const byNameAndSo = this.form.material_items.find(m =>
                    String(m.so_destination || '').trim().toLowerCase() === normSo
                    && (currentName === '' || String(m.item_name || '').trim().toLowerCase() === currentName)
                ) || this.form.material_items.find(m => String(m.so_destination || '').trim().toLowerCase() === normSo);

                if (byNameAndSo) {
                    alt.material_option_number = byNameAndSo.option_number;
                    alt.material_name = byNameAndSo.item_name;
                    alt.material_price_condition = byNameAndSo.price_condition || '';
                    alt.material_unit_price = this.materialHpp1Price(byNameAndSo);
                    alt.is_manual_composition = false;
                }
            }
        },

        removeAlternative(idx) {
            if (!confirm('Hapus alternatif ini?')) return;
            this.form.alternatives.splice(idx, 1);
        },

        syncAltMaterial(alt) {
            if (!alt.material_option_number) {
                alt.is_manual_composition = true;
                return;
            }
            const mat = this.form.material_items.find(m => Number(m.option_number) === Number(alt.material_option_number));
            if (mat) {
                alt.material_name = mat.item_name;
                alt.material_price_condition = mat.price_condition || '';
                alt.material_unit_price = this.materialHpp1Price(mat);
                alt.so_destination = String(mat.so_destination || '').trim();
                alt._so_custom = false;
                if (!alt._explicit_manual) {
                    alt.is_manual_composition = false;
                }
            }
        },

        selectedMaterialHasNoSo(alt) {
            if (!alt || !alt.material_option_number) return false;
            const mat = this.form.material_items.find(m => Number(m.option_number) === Number(alt.material_option_number));
            return mat ? String(mat.so_destination || '').trim() === '' : false;
        },

        syncAllAlternativesFromMaterials() {
            (this.form.alternatives || []).forEach(alt => {
                if (alt.is_manual_composition || !alt.material_option_number) return;
                const mat = this.form.material_items.find(m => Number(m.option_number) === Number(alt.material_option_number));
                if (mat && String(alt.so_destination || '').trim() === '' && String(mat.so_destination || '').trim() !== '') {
                    alt.so_destination = String(mat.so_destination).trim();
                    alt._so_custom = false;
                }
            });
        },

        syncAlternativesForMaterial(mat) {
            if (!mat) return;
            (this.form.alternatives || []).forEach(alt => {
                if (!alt.is_manual_composition && Number(alt.material_option_number) === Number(mat.option_number)) {
                    alt.so_destination = String(mat.so_destination || '').trim();
                    alt._so_custom = false;
                }
            });
        },

        syncAltCondition(alt) {
            if (!alt.condition_code_key) {
                return;
            }
            const cond = this.form.shipping_conditions.find(c => c.code_key === alt.condition_code_key);
            if (cond) {
                alt.shipping_condition_name = cond.name;
                alt.logistics_unit_price = this.conditionPerUnit(cond);
                if (!alt._explicit_manual && alt.material_option_number) {
                    alt.is_manual_composition = false;
                }
            }
        },

        altMaterialPrice(alt) {
            if (alt.is_manual_composition || !alt.material_option_number) {
                return Math.max(0, Number(alt.material_unit_price) || 0);
            }
            const mat = this.form.material_items.find(m => Number(m.option_number) === Number(alt.material_option_number));
            return mat ? this.materialHpp1Price(mat) : Math.max(0, Number(alt.material_unit_price) || 0);
        },

        altUnit(alt) {
            const mat = this.form.material_items.find(m => Number(m.option_number) === Number(alt.material_option_number));
            return (mat && (mat.hpp1_unit || mat.unit)) || this.form.unit || 'sak';
        },

        altLogisticsPrice(alt) {
            if (alt.is_manual_composition || !alt.condition_code_key) {
                return Math.max(0, Number(alt.logistics_unit_price) || 0);
            }
            const cond = this.form.shipping_conditions.find(c => c.code_key === alt.condition_code_key);
            return cond ? this.conditionPerUnit(cond) : Math.max(0, Number(alt.logistics_unit_price) || 0);
        },

        altSubtotal(alt) {
            return this.altMaterialPrice(alt) + this.altLogisticsPrice(alt);
        },

        syncUnifiedAdditionalCostPercent() {
            const pct = Math.max(0, Number(this.form.additional_cost_percent) || 0);
            this.form.material_additional_cost_percent = null;
            this.form.logistics_additional_cost_percent = null;
            this.form.alternatives.forEach(a => {
                a.additional_cost_percent = null;
                a.material_additional_cost_percent = null;
                a.logistics_additional_cost_percent = null;
            });
            return pct;
        },

        altEffectivePercent(alt) {
            const headerPct = Math.max(0, Number(this.form.additional_cost_percent) || 0);
            if (headerPct > 0 || (this.form.material_additional_cost_percent === null && this.form.logistics_additional_cost_percent === null)) {
                return headerPct;
            }
            if (alt && alt.additional_cost_percent !== null && alt.additional_cost_percent !== '' && alt.additional_cost_percent !== undefined) {
                return Math.max(0, Number(alt.additional_cost_percent) || 0);
            }
            return headerPct;
        },

        altPercent(alt) {
            return this.altEffectivePercent(alt);
        },

        altMaterialPercent(alt) {
            return this.altEffectivePercent(alt);
        },

        altLogisticsPercent(alt) {
            return this.altEffectivePercent(alt);
        },

        altMaterialAdditionalAmount(alt) {
            return this.altMaterialPrice(alt) * (this.altMaterialPercent(alt) / 100);
        },

        altLogisticsAdditionalAmount(alt) {
            return this.altLogisticsPrice(alt) * (this.altLogisticsPercent(alt) / 100);
        },

        altMaterialFinalPrice(alt) {
            return this.roundUpValue(this.altMaterialPrice(alt) + this.altMaterialAdditionalAmount(alt));
        },

        altLogisticsFinalPrice(alt) {
            return this.roundUpValue(this.altLogisticsPrice(alt) + this.altLogisticsAdditionalAmount(alt));
        },

        altFinalSubtotal(alt) {
            return this.altMaterialFinalPrice(alt) + this.altLogisticsFinalPrice(alt);
        },

        altAdditionalAmount(alt) {
            return this.altMaterialAdditionalAmount(alt) + this.altLogisticsAdditionalAmount(alt);
        },

        roundUpValue(val) {
            const d = Math.max(-4, Math.min(4, Number(this.form.roundup_digits) || 0));
            const num = Number(val) || 0;
            if (d === 0) {
                return Math.ceil(Number(num.toFixed(6)));
            }
            const factor = Math.pow(10, d);
            const scaled = Number((num * factor).toFixed(6));
            const ceiled = Math.ceil(scaled) / factor;
            return d < 0 ? Math.round(ceiled) : Number(ceiled.toFixed(d));
        },

        altFinalTotal(alt) {
            return this.roundUpValue(this.altFinalSubtotal(alt));
        },

        signersInGroup(groupKey) {
            return this.form.signers.filter(s => s.signer_group === groupKey);
        },

        orderedSignersForTable() {
            return [
                ...this.signersInGroup('membuat'),
                ...this.signersInGroup('mengetahui'),
                ...this.signersInGroup('menyetujui'),
            ];
        },

        renumberSigners() {
            ['membuat', 'mengetahui', 'menyetujui'].forEach(g => {
                this.signersInGroup(g).forEach((s, idx) => {
                    s.order_index = idx + 1;
                });
            });
        },

        addSigner(groupKey) {
            const nextIdx = this.signersInGroup(groupKey).length + 1;
            this.form.signers.push({
                signer_group: groupKey,
                order_index: nextIdx,
                user_id: null,
                name: '',
                position: '',
                email: '',
            });
        },

        removeSignerObj(target) {
            const groupList = this.signersInGroup(target.signer_group);
            if (groupList.length <= 1) {
                target.user_id = null;
                target.name = '';
                target.position = '';
                target.email = '';
                return;
            }
            const idx = this.form.signers.indexOf(target);
            if (idx >= 0) {
                this.form.signers.splice(idx, 1);
            }
            this.renumberSigners();
        },

        onSelectSignerUser(signer) {
            const u = this.users.find(item => String(item.id) === String(signer.user_id));
            if (u) {
                signer.name = u.name;
                signer.position = u.position;
                signer.email = u.email;
            }
        },

        formatEditableNumber(val, maxDec = 4) {
            if (val === null || val === undefined || val === '') return '';
            const num = Number(val);
            if (!Number.isFinite(num)) return '';
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: maxDec }).format(num);
        },

        formatInputNum(el, val, maxDec = 4) {
            if (el && document.activeElement === el && this.rawInputDrafts && this.rawInputDrafts.has(el)) {
                return this.rawInputDrafts.get(el);
            }
            return this.formatEditableNumber(val, maxDec);
        },

        clearRawDraft(el, val, maxDec = 4) {
            if (el && this.rawInputDrafts) {
                this.rawInputDrafts.delete(el);
                el.value = this.formatEditableNumber(val, maxDec);
            }
        },

        handleFormattedPriceInput(targetObj, fieldName, rawInput, event) {
            const str = String(rawInput ?? '');
            const cleaned = str.replace(/[^0-9,]/g, '');
            const parts = cleaned.split(',');
            const intPart = parts[0].replace(/^0+(?=\d)/, '');
            const hasComma = parts.length > 1;
            const decPart = hasComma ? parts.slice(1).join('').slice(0, 4) : '';
            const numericStr = (intPart || '0') + (hasComma ? '.' + decPart : '');
            targetObj[fieldName] = cleaned === '' ? 0 : (parseFloat(numericStr) || 0);

            const intFormatted = intPart === '' ? '' : intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            const display = hasComma ? ((intFormatted || '0') + ',' + decPart) : intFormatted;
            if (event && event.target) {
                if (this.rawInputDrafts) {
                    this.rawInputDrafts.set(event.target, display);
                }
                if (event.target.value !== display) {
                    event.target.value = display;
                }
            }
        },

        formatNum(num) {
            const val = Number(num) || 0;
            const minMax = Math.max(2, Math.min(4, Number(this.form.roundup_digits) || 0));
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: minMax }).format(val);
        },

        formatRp(num) {
            return 'Rp ' + this.formatNum(num);
        },

        applyNoteFormat(event, command) {
            const card = event.target.closest('div.border');
            const editor = card ? card.querySelector('[data-note-editor]') : null;
            if (!editor) return;
            editor.focus();
            document.execCommand(command, false, null);
            editor.dispatchEvent(new Event('input', { bubbles: true }));
        },

        applyNoteHighlight(event, color) {
            const card = event.target.closest('div.border');
            const editor = card ? card.querySelector('[data-note-editor]') : null;
            if (!editor) return;
            editor.focus();
            if (!document.execCommand('hiliteColor', false, color)) {
                document.execCommand('backColor', false, color);
            }
            editor.dispatchEvent(new Event('input', { bubbles: true }));
        },

        downloadDraftPdf() {
            this.prepareSubmit();
            const f = document.createElement('form');
            f.method = 'POST';
            f.action = '{{ route('hpp.live-pdf') }}';
            f.target = '_blank';
            const addField = (k, v) => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = k;
                inp.value = v;
                f.appendChild(inp);
            };
            addField('_token', '{{ csrf_token() }}');
            addField('payload_json', this.serializedPayload);
            addField('preview_document_number', this.previewDocNumber());
            addField('preview_revision_number', '{{ $isEdit ? (int) $revision->revision_number : 0 }}');
            document.body.appendChild(f);
            f.submit();
            f.remove();
        },

        openSubmitConfirm() {
            this.showSubmitConfirm = true;
        },

        setFullscreen(state) {
            this.isFullscreen = Boolean(state);
            document.body.style.overflow = this.isFullscreen ? 'hidden' : '';
            window.dispatchEvent(new CustomEvent('hpp-fullscreen-toggle', { detail: this.isFullscreen }));
        },

        toggleFullscreen() {
            this.setFullscreen(!this.isFullscreen);
        },

        submitAction(actionName) {
            this.showSubmitConfirm = false;
            this._isInternalSubmit = true;
            this.afterSaveAction = actionName;
            this.$refs.mainForm.noValidate = (actionName !== 'submit');
            this.prepareSubmit();
            try {
                localStorage.removeItem(this.offlineSyncKey);
            } catch (e) {}
            this.$nextTick(() => {
                this.$refs.mainForm.submit();
            });
        },

        prepareSubmit() {
            this.renumberSigners();
            this.serializedPayload = JSON.stringify(this.form);
        },
    };
}
</script>
@endsection
