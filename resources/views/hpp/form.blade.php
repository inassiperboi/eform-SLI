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
        'additional_cost_percent' => $revision?->additional_cost_percent ?? 0,
        'additional_cost_label' => $revision?->additional_cost_label ?? 'Biaya Tambahan',
        'tax_note' => $revision?->tax_note ?? 'EXCLUDE PPN 11%',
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
                'price_unit' => $i->price_unit ?? 'CTN',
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
                'material_option_number' => $a->material_option_number,
                'condition_code_key' => $a->condition_code_key,
                'material_name' => $a->material_name,
                'material_price_condition' => $a->material_price_condition ?? '',
                'shipping_condition_name' => $a->shipping_condition_name,
                'so_destination' => $a->so_destination ?? '',
                'additional_cost_percent' => $a->additional_cost_percent,
                'marketing_note' => $a->marketing_note ?? '',
                'is_selected_for_final' => (bool) $a->is_selected_for_final,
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

<div x-data="hppStructuredForm()" x-init="init()" class="max-w-7xl mx-auto space-y-5 pb-16">
    <!-- Top Header & Action Bar -->
    <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-xs space-y-3">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <a href="{{ route('hpp.index') }}" class="font-bold text-slate-500 hover:text-slate-900">&larr; Daftar HPP 1</a>
                    <span class="text-slate-300">|</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-slate-900 text-white font-mono text-[10px] font-bold" x-text="previewDocNumber()"></span>
                    <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-bold">
                        {{ $document ? $document->displayStatusLabel() : 'Draft' }} &bull; Rev. {{ $isEdit ? $revision->revision_number : 0 }}
                    </span>
                    <template x-if="documentId">
                        <span class="px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-800 border border-indigo-200 text-[10px] font-bold">
                            Single Editor Lock Aktif ({{ auth()->user()->name }} &bull; {{ $lockedAtText }})
                        </span>
                    </template>
                </div>
                <h1 class="text-xl font-black text-slate-900">Form HPP 1 Retail PT Sarana Logistik Indonesia</h1>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" x-show="documentId" x-cloak @click="historyDrawerOpen = true"
                        class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 text-xs font-bold rounded-xl transition">
                    Riwayat Edit
                </button>
                <button type="button" @click="submitAction('draft')"
                        class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold rounded-xl transition">
                    Simpan Draft
                </button>
                <button type="button" @click="submitAction('draft_and_exit')"
                        class="px-4 py-2 bg-indigo-700 hover:bg-indigo-800 text-white text-xs font-bold rounded-xl transition">
                    Simpan &amp; Selesai Edit
                </button>
                <button type="button" @click="openSubmitConfirm()"
                        class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-md transition">
                    Ajukan Tanda Tangan &rarr;
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-2.5 border-t border-slate-100 text-[11px]">
            <div class="flex flex-wrap items-center gap-2">
                <span x-show="autosaveStatus"
                      :class="{
                          'bg-emerald-50 text-emerald-700 border-emerald-200': autosaveState === 'saved',
                          'bg-amber-50 text-amber-800 border-amber-200': autosaveState === 'saving' || autosaveState === 'offline',
                          'bg-rose-50 text-rose-700 border-rose-200': autosaveState === 'error'
                      }"
                      class="px-2.5 py-0.5 rounded-lg border font-semibold"
                      x-text="autosaveStatus"></span>
                <span x-show="lastModifiedText" x-text="lastModifiedText" class="text-slate-500 font-medium"></span>
            </div>
            <div x-show="documentId && unlockUrl" x-cloak>
                <button type="button" @click="releaseLockAndExit()" class="text-[11px] font-semibold text-slate-500 hover:text-rose-700 underline">
                    Keluar tanpa menyimpan &amp; lepas kunci edit
                </button>
            </div>
        </div>
    </div>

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

    <!-- Main Structured Form -->
    <form x-ref="mainForm" method="POST" :action="updateUrl || storeUrl" @submit="prepareSubmit" class="space-y-5">
        @csrf
        <input type="hidden" name="_method" :value="documentId ? 'PUT' : 'POST'">
        <input type="hidden" name="payload_json" x-model="serializedPayload">
        <input type="hidden" name="after_save" x-model="afterSaveAction">

        <!-- SECTION 1: PROYEK MASTER & INFORMASI UTAMA DOKUMEN -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-sm font-black text-slate-900">1. Informasi Utama Dokumen &amp; Proyek Master</h2>
                    <p class="text-[11px] text-slate-500">Nomor dokumen dibentuk otomatis per Proyek Master ketika pertama kali disimpan.</p>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-[#fbf9f5] border border-[#ded8cb] font-mono font-bold text-[#007c36]" x-text="previewDocNumber()"></span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                <div class="md:col-span-5">
                    <label class="block font-bold text-slate-700 mb-1">Proyek Master (Sequence Nomor) <span class="text-rose-600">*</span></label>
                    <div class="flex gap-2">
                        <select x-model="form.hpp_project_id" @change="onProjectChange()" :disabled="Boolean(documentId)"
                                class="flex-1 px-3 py-2 border border-slate-300 rounded-xl bg-white disabled:bg-slate-100 font-semibold text-slate-900 focus:ring-2 focus:ring-[#007c36]">
                            <option value="">-- Pilih Proyek Master --</option>
                            <template x-for="p in projects" :key="p.id">
                                <option :value="p.id" x-text="p.code + ' - ' + p.name + ' (Seq #' + String(p.next_sequence || 1).padStart(3, '0') + ')'"></option>
                            </template>
                        </select>
                        <template x-if="!documentId">
                            <button type="button" @click="showProjectModal = true" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl whitespace-nowrap">
                                + Proyek
                            </button>
                        </template>
                    </div>
                    <p class="text-[10px] text-slate-400 mt-1">Setiap proyek memiliki nomor urut tersendiri mulai dari 001.</p>
                </div>

                @if($hasDelegationAccess)
                    <div class="md:col-span-4">
                        <label class="block font-bold text-indigo-900 mb-1">Atas Nama <span class="text-rose-600">*</span></label>
                        <select x-model="form.represented_employee_id" :required="afterSaveAction === 'submit'"
                                class="w-full px-3 py-2 border border-indigo-300 rounded-xl bg-indigo-50/40 font-semibold text-slate-900 focus:ring-2 focus:ring-[#007c36]">
                            @foreach($selectableEmployees as $empOpt)
                                <option value="{{ $empOpt->id }}">
                                    {{ $empOpt->name }} ({{ $empOpt->employee_id ?? 'SLI-EMP-' . $empOpt->id }}) &mdash; {{ $empOpt->position?->name ?? 'Pegawai' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="{{ $hasDelegationAccess ? 'md:col-span-3' : 'md:col-span-4' }}">
                    <label class="block font-bold text-slate-700 mb-1">Tanggal Dokumen <span class="text-rose-600">*</span></label>
                    <input type="date" x-model="form.document_date" :required="afterSaveAction === 'submit'"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-[#007c36]">
                </div>

                @if(!$hasDelegationAccess)
                    <div class="md:col-span-3">
                        <label class="block font-bold text-slate-700 mb-1">Atas Nama</label>
                        <input type="text" value="{{ auth()->user()->name }}" readonly
                               class="w-full px-3 py-2 border border-slate-200 rounded-xl bg-slate-50 font-semibold text-slate-700">
                    </div>
                @endif

                <div class="md:col-span-4">
                    <label class="block font-bold text-slate-700 mb-1">Nama Customer <span class="text-rose-600">*</span></label>
                    <input type="text" list="customerSuggestions" x-model="form.customer_name" :required="afterSaveAction === 'submit'"
                           placeholder="Ketik atau pilih nama customer..."
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div class="md:col-span-4">
                    <label class="block font-bold text-slate-700 mb-1">Nama Proyek <span class="text-rose-600">*</span></label>
                    <input type="text" x-model="form.project_name" :required="afterSaveAction === 'submit'"
                           placeholder="Nama proyek..."
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div class="md:col-span-4">
                    <label class="block font-bold text-slate-700 mb-1">Lokasi Proyek</label>
                    <input type="text" x-model="form.project_location" placeholder="Kota / Kabupaten tujuan..."
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-[#007c36]">
                </div>

                <!-- Searchable Master Item + QTY + Master Unit -->
                <div class="md:col-span-6 relative" @click.away="showHeaderItemDropdown = false">
                    <label class="block font-bold text-slate-700 mb-1">Nama Barang (Master Item) <span class="text-rose-600">*</span></label>
                    <div class="flex gap-2">
                        <div class="flex-1 relative">
                            <input type="text"
                                   x-model="form.item_name"
                                   @focus="showHeaderItemDropdown = true"
                                   @input="form.hpp_item_id = ''; showHeaderItemDropdown = true"
                                   :required="afterSaveAction === 'submit'"
                                   placeholder="Cari kode / nama item di Master Item..."
                                   class="w-full px-3 py-2 border border-slate-300 rounded-xl font-semibold focus:ring-2 focus:ring-[#007c36]">
                            <div x-show="showHeaderItemDropdown && filteredMasterItems(form.item_name).length > 0" x-cloak
                                 class="absolute left-0 right-0 top-full mt-1 bg-white border border-slate-300 rounded-xl shadow-xl max-h-52 overflow-y-auto z-40">
                                <template x-for="mi in filteredMasterItems(form.item_name)" :key="mi.id">
                                    <button type="button" @click="selectHeaderMasterItem(mi)"
                                            class="w-full text-left px-3 py-2 hover:bg-emerald-50 border-b border-slate-100 last:border-0 flex items-center justify-between gap-2">
                                        <div>
                                            <span class="font-mono text-[10px] text-slate-500 mr-1" x-text="mi.code"></span>
                                            <strong class="text-slate-900" x-text="mi.name"></strong>
                                            <span class="text-[10px] text-slate-400 block" x-text="mi.category || 'Umum'"></span>
                                        </div>
                                        <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 text-[10px] font-bold" x-text="mi.standard_unit"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        @if(auth()->user()->canManageHppMasters())
                            <button type="button" @click="openQuickItemModal()"
                                    class="px-3 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold rounded-xl whitespace-nowrap">
                                + Item Baru
                            </button>
                        @endif
                    </div>
                </div>

                <div class="md:col-span-3">
                    <label class="block font-bold text-slate-700 mb-1">Quantity &amp; Satuan</label>
                    <div class="flex gap-1.5">
                        <input type="number" step="any" min="0" x-model.number="form.quantity" placeholder="0"
                               class="w-24 px-3 py-2 border border-slate-300 rounded-xl font-mono text-right focus:ring-2 focus:ring-[#007c36]">
                        <input type="text" list="unitSuggestions" x-model="form.unit" @input="syncHeaderUnitId()" placeholder="SAK"
                               class="flex-1 min-w-[70px] px-2.5 py-2 border border-slate-300 rounded-xl uppercase font-bold text-center focus:ring-2 focus:ring-[#007c36]">
                        @if(auth()->user()->canManageHppMasters())
                            <button type="button" @click="showUnitModal = true" title="Tambah Master Satuan"
                                    class="px-2.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl">+Sat</button>
                        @endif
                    </div>
                </div>

                <div class="md:col-span-3">
                    <label class="block font-bold text-slate-700 mb-1">Asal Pemuatan</label>
                    <input type="text" x-model="form.loading_origin" placeholder="Lokasi / pelabuhan muat..."
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div class="md:col-span-6">
                    <label class="block font-bold text-slate-700 mb-1">Notes Header</label>
                    <input type="text" x-model="form.header_note" placeholder="Catatan singkat header (opsional)..."
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div class="md:col-span-6">
                    <label class="block font-bold text-slate-700 mb-1">Keterangan Revisi</label>
                    <input type="text" x-model="form.revision_summary" placeholder="Contoh: Dokumen awal / Update penawaran"
                           class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:ring-2 focus:ring-[#007c36]">
                </div>
            </div>
        </div>

        <!-- SECTION 2: BAGIAN A — LOGISTIK -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div class="flex items-center gap-3">
                    <h2 class="text-sm font-black text-slate-900">2. Bagian A &mdash; Logistik</h2>
                    <input type="text" x-model="form.logistics_section_label"
                           class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-950 font-bold text-[11px] w-28 text-center border border-emerald-200">
                </div>
                <button type="button" @click="addLogisticsRow()"
                        class="px-3.5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs">
                    + Tambah Baris Logistik
                </button>
            </div>

            <div class="overflow-x-auto border border-slate-200 rounded-xl">
                <table class="w-full min-w-[1060px] text-left text-[11px]">
                    <thead class="bg-slate-50 border-b border-slate-200 font-bold text-slate-700 text-center">
                        <tr>
                            <th class="p-2 w-10">Opsi</th>
                            <th class="p-2 text-left w-44">Nama Item</th>
                            <th class="p-2 text-left w-32">Nama Supplier</th>
                            <th class="p-2 w-32">Bulan Penawaran</th>
                            <th class="p-2 text-right w-32">Harga Vendor</th>
                            <th class="p-2 w-24">Satuan Vendor</th>
                            <th class="p-2 w-28">Pengali / Konversi</th>
                            <th class="p-2 text-right w-28 bg-emerald-50 text-emerald-950">Harga HPP 1</th>
                            <th class="p-2 w-24 bg-emerald-50 text-emerald-950">Satuan HPP 1</th>
                            <th class="p-2 w-28">Kondisi Harga</th>
                            <th class="p-2 w-24">Inc. PPN/PPH</th>
                            <th class="p-2 w-32">Ket. Tambahan</th>
                            <th class="p-2 w-20">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(row, idx) in form.logistics_items" :key="idx">
                            <tr class="hover:bg-slate-50/70">
                                <td class="p-2 text-center font-bold text-slate-700" x-text="idx + 1"></td>
                                <td class="p-1.5">
                                    <input type="text" list="masterItemSuggestions" x-model="row.item_name" @change="matchLogisticsMasterItem(row)"
                                           placeholder="Pilih / ketik item..."
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:ring-1 focus:ring-[#007c36]">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" list="supplierSuggestions" x-model="row.supplier_name" placeholder="Supplier"
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:ring-1 focus:ring-[#007c36]">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" x-model="row.offer_month" placeholder="Desember 2026"
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg text-center focus:ring-1 focus:ring-[#007c36]">
                                </td>
                                <td class="p-1.5">
                                    <input type="number" step="any" min="0" x-model.number="row.price"
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg text-right font-mono focus:ring-1 focus:ring-[#007c36]">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" list="unitSuggestions" x-model="row.price_unit" placeholder="CTN"
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg text-center uppercase focus:ring-1 focus:ring-[#007c36]">
                                </td>
                                <td class="p-1.5">
                                    <div class="flex items-center justify-center gap-1">
                                        <span class="text-slate-400">&times;</span>
                                        <input type="number" step="any" min="0.0001" x-model.number="row.qty_factor" title="Faktor Pengali"
                                               class="w-11 px-1 py-1.5 border border-slate-200 rounded-lg text-center font-mono">
                                        <span class="text-slate-400">&divide;</span>
                                        <input type="number" step="any" min="0.0001" x-model.number="row.conversion_quantity" title="Konversi ke Satuan HPP 1"
                                               class="w-11 px-1 py-1.5 border border-slate-200 rounded-lg text-center font-mono">
                                    </div>
                                </td>
                                <td class="p-2 text-right font-bold font-mono bg-emerald-50/50 text-emerald-950" x-text="formatNum(logisticsRowTotal(row))"></td>
                                <td class="p-1.5 bg-emerald-50/50">
                                    <input type="text" list="unitSuggestions" x-model="row.hpp1_unit" placeholder="SAK"
                                           class="w-full px-2 py-1.5 border border-emerald-200 rounded-lg text-center uppercase font-bold text-emerald-900 bg-white">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" x-model="row.price_condition" placeholder="Kondisi"
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:ring-1 focus:ring-[#007c36]">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" x-model="row.tax_inclusion" placeholder="PPN/PPH"
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:ring-1 focus:ring-[#007c36]">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" x-model="row.additional_note" placeholder="Keterangan..."
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg focus:ring-1 focus:ring-[#007c36]">
                                </td>
                                <td class="p-1.5 text-center whitespace-nowrap">
                                    <button type="button" @click="duplicateLogisticsRow(idx)" class="text-sky-700 hover:underline font-bold mr-1.5">Dup</button>
                                    <button type="button" @click="removeLogisticsRow(idx)" class="text-rose-600 hover:underline font-bold">Hapus</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                    <tfoot class="bg-emerald-50 font-bold border-t border-emerald-200">
                        <tr>
                            <td colspan="7" class="p-2.5 text-right text-emerald-950">TOTAL HPP 1 LOGISTIK</td>
                            <td class="p-2.5 text-right font-mono text-emerald-950" x-text="formatRp(logisticsTotal())"></td>
                            <td colspan="5"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- SECTION 3: KONDISI PENGIRIMAN DINAMIS -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-sm font-black text-slate-900">3. Kondisi Pengiriman (Dynamic Shipping Conditions)</h2>
                    <p class="text-[11px] text-slate-500">Pilih item logistik (Opsi) yang membentuk masing-masing kondisi pengiriman proyek.</p>
                </div>
                <button type="button" @click="addShippingCondition('')" class="px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl">
                    + Tambah Kondisi Pengiriman
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                <span class="text-slate-500 font-semibold">Saran cepat:</span>
                @foreach($defaultConditionSuggestions as $sug)
                    <button type="button" @click="addShippingCondition(@js($sug))" class="px-2.5 py-1 bg-slate-100 hover:bg-emerald-100 text-slate-700 rounded-lg border border-slate-200">
                        + {{ $sug }}
                    </button>
                @endforeach
            </div>

            <div class="space-y-3">
                <template x-for="(cond, cIdx) in form.shipping_conditions" :key="cond.code_key">
                    <div class="p-4 rounded-xl bg-slate-50/80 border border-slate-200 grid grid-cols-1 lg:grid-cols-12 gap-3 items-center">
                        <div class="lg:col-span-4">
                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Nama Kondisi Pengiriman</label>
                            <input type="text" list="shippingConditionSuggestions" x-model="cond.name" placeholder="Contoh: Franco Gudang Kota"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white font-bold">
                        </div>
                        <div class="lg:col-span-3">
                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Opsi Logistik Termasuk</label>
                            <div class="flex flex-wrap items-center gap-1">
                                <template x-for="(lItem, lIdx) in form.logistics_items" :key="lIdx">
                                    <button type="button"
                                            @click="toggleConditionOption(cond, lIdx + 1)"
                                            :class="isOptionSelected(cond, lIdx + 1) ? 'bg-[#007c36] text-white border-[#007c36]' : 'bg-white text-slate-600 border-slate-300'"
                                            class="px-2 py-1 border rounded-lg text-[10px] font-bold">
                                        Op.<span x-text="lIdx + 1"></span>
                                    </button>
                                </template>
                                <button type="button" @click="selectAllConditionOptions(cond)" class="text-[10px] font-bold text-sky-700 hover:underline ml-1">Semua</button>
                            </div>
                        </div>
                        <div class="lg:col-span-3">
                            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">+ Biaya Tambahan &amp; Pembagi Satuan</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="any" min="0" x-model.number="cond.extra_fee" title="+Jasa"
                                       class="w-24 px-2 py-1.5 border border-slate-300 rounded-lg bg-white text-right font-mono">
                                <span class="text-slate-400">&divide;</span>
                                <input type="number" step="any" min="0.0001" x-model.number="cond.unit_divisor" title="Pembagi Unit"
                                       class="w-16 px-2 py-1.5 border border-slate-300 rounded-lg bg-white text-center font-mono">
                                <input type="text" list="unitSuggestions" x-model="cond.unit_label" class="w-14 px-2 py-1.5 border border-slate-300 rounded-lg bg-white text-center uppercase">
                            </div>
                        </div>
                        <div class="lg:col-span-2 flex items-center justify-between gap-2 bg-emerald-50 p-2.5 rounded-xl border border-emerald-200">
                            <div>
                                <div class="text-[9.5px] font-bold text-emerald-800 uppercase">HPP1 Logistik/Unit</div>
                                <div class="font-mono font-extrabold text-emerald-950" x-text="formatRp(Math.ceil(Number(conditionPerUnit(cond).toFixed(6))))"></div>
                                <div class="text-[9.5px] text-slate-500" x-text="'Sub: ' + formatNum(conditionSubtotal(cond))"></div>
                            </div>
                            <button type="button" @click="removeShippingCondition(cIdx)" class="text-rose-600 font-bold text-sm px-1">&times;</button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- SECTION 4: BAGIAN B — MATERIAL / SEMEN -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <input type="text" x-model="form.material_section_title" class="text-sm font-black text-slate-900 bg-transparent border-0 focus:outline-none w-80">
                <button type="button" @click="addMaterialRow()" class="px-3.5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl">
                    + Tambah Baris Material
                </button>
            </div>

            <div class="overflow-x-auto border border-slate-200 rounded-xl">
                <table class="w-full min-w-[1040px] text-left text-[11px]">
                    <thead class="bg-slate-50 border-b border-slate-200 font-bold text-slate-700 text-center">
                        <tr>
                            <th class="p-2 w-12">Opsi</th>
                            <th class="p-2 text-left w-44">Nama Item</th>
                            <th class="p-2 text-left w-32">Supplier</th>
                            <th class="p-2 text-right w-32">Harga Vendor</th>
                            <th class="p-2 w-36">Satuan Vendor &amp; Konversi</th>
                            <th class="p-2 text-right w-28 bg-emerald-50 text-emerald-950">Harga HPP 1</th>
                            <th class="p-2 w-24 bg-emerald-50 text-emerald-950">Satuan HPP 1</th>
                            <th class="p-2 w-28">Kondisi Harga</th>
                            <th class="p-2 w-28">SO Tujuan</th>
                            <th class="p-2 w-36">Catatan</th>
                            <th class="p-2 w-20">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(mat, mIdx) in form.material_items" :key="mIdx">
                            <tr class="hover:bg-slate-50/70">
                                <td class="p-1.5">
                                    <input type="number" min="1" x-model.number="mat.option_number" class="w-full px-1 py-1.5 border border-slate-200 rounded-lg text-center font-bold">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" list="masterItemSuggestions" x-model="mat.item_name" @change="matchMaterialMasterItem(mat)"
                                           placeholder="Pilih / ketik barang..."
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" list="supplierSuggestions" x-model="mat.supplier_name" placeholder="Supplier"
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg">
                                </td>
                                <td class="p-1.5">
                                    <input type="number" step="any" min="0" x-model.number="mat.price"
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg text-right font-mono font-bold">
                                </td>
                                <td class="p-1.5">
                                    <div class="flex items-center justify-center gap-1">
                                        <input type="text" list="unitSuggestions" x-model="mat.unit" placeholder="TON"
                                               class="w-12 px-1 py-1.5 border border-slate-200 rounded-lg text-center uppercase">
                                        <span class="text-slate-400">&times;</span>
                                        <input type="number" step="any" min="0.0001" x-model.number="mat.conversion_factor"
                                               class="w-10 px-1 py-1.5 border border-slate-200 rounded-lg text-center font-mono">
                                        <span class="text-slate-400">&divide;</span>
                                        <input type="number" step="any" min="0.0001" x-model.number="mat.conversion_quantity"
                                               class="w-10 px-1 py-1.5 border border-slate-200 rounded-lg text-center font-mono">
                                    </div>
                                </td>
                                <td class="p-2 text-right font-mono font-bold bg-emerald-50/50 text-emerald-950" x-text="formatNum(materialHpp1Price(mat))"></td>
                                <td class="p-1.5 bg-emerald-50/50">
                                    <input type="text" list="unitSuggestions" x-model="mat.hpp1_unit" placeholder="SAK"
                                           class="w-full px-2 py-1.5 border border-emerald-200 rounded-lg text-center uppercase font-bold text-emerald-900 bg-white">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" x-model="mat.price_condition" placeholder="FOB / Franco"
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" x-model="mat.so_destination" placeholder="SO Tujuan"
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg">
                                </td>
                                <td class="p-1.5">
                                    <input type="text" x-model="mat.note" placeholder="Catatan..."
                                           class="w-full px-2 py-1.5 border border-slate-200 rounded-lg">
                                </td>
                                <td class="p-1.5 text-center whitespace-nowrap">
                                    <button type="button" @click="duplicateMaterialRow(mIdx)" class="text-sky-700 hover:underline font-bold mr-1.5">Dup</button>
                                    <button type="button" @click="removeMaterialRow(mIdx)" class="text-rose-600 hover:underline font-bold">Hapus</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- SECTION 5: ALTERNATIF KONDISI PENGIRIMAN & REKAPITULASI OTOMATIS -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-sm font-black text-slate-900">5. Alternatif Kondisi Pengiriman &amp; Total HPP 1 (Otomatis Round Up)</h2>
                    <p class="text-[11px] text-slate-500">Total HPP 1 = RoundUp((Material + Logistik) &times; (1 + Biaya Tambahan %)).</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="generateAllAlternatives()" class="px-3 py-2 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl">
                        Generate Kombinasi Material &times; Kondisi
                    </button>
                    <button type="button" @click="addManualAlternative()" class="px-3 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl">
                        + Tambah Alternatif
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 p-3 rounded-xl bg-[#fbf9f5] border border-[#ded8cb]">
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Biaya Tambahan Default (%)</label>
                    <input type="number" step="0.01" min="0" max="100" x-model.number="form.additional_cost_percent"
                           class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-xl font-mono font-bold">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Label Biaya Tambahan</label>
                    <input type="text" x-model="form.additional_cost_label" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Keterangan Pajak</label>
                    <input type="text" x-model="form.tax_note" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-xl">
                </div>
            </div>

            <div class="space-y-3">
                <template x-for="(alt, aIdx) in form.alternatives" :key="aIdx">
                    <div class="border border-slate-300 rounded-xl overflow-hidden">
                        <div class="bg-slate-100 px-4 py-2 flex flex-wrap items-center justify-between gap-2 border-b border-slate-200">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-slate-800">Alternatif #<span x-text="aIdx + 1"></span></span>
                                <select x-model.number="alt.material_option_number" @change="syncAltMaterial(alt)" class="px-2 py-1 border border-slate-300 rounded-lg bg-white font-semibold">
                                    <option value="">-- Pilih Material --</option>
                                    <template x-for="m in form.material_items" :key="m.option_number">
                                        <option :value="m.option_number" x-text="'Op.' + m.option_number + ' - ' + (m.item_name || 'Material')"></option>
                                    </template>
                                </select>
                                <select x-model="alt.condition_code_key" @change="syncAltCondition(alt)" class="px-2 py-1 border border-purple-300 rounded-lg bg-purple-50 font-bold text-purple-950">
                                    <option value="">-- Pilih Kondisi Pengiriman --</option>
                                    <template x-for="c in form.shipping_conditions" :key="c.code_key">
                                        <option :value="c.code_key" x-text="c.name"></option>
                                    </template>
                                </select>
                                <input type="text" x-model="alt.so_destination" placeholder="SO Tujuan" class="px-2.5 py-1 border border-emerald-300 rounded-lg bg-emerald-50 font-bold text-emerald-900 w-36">
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                                    <input type="checkbox" x-model="alt.is_selected_for_final" class="rounded text-[#007c36]">
                                    <span>Tampilkan di Rekomendasi PDF</span>
                                </label>
                                <button type="button" @click="removeAlternative(aIdx)" class="text-rose-600 font-bold hover:underline">Hapus</button>
                            </div>
                        </div>

                        <div class="p-4 grid grid-cols-1 md:grid-cols-4 gap-3 bg-amber-50/40 items-center">
                            <div class="space-y-1">
                                <div class="text-[10px] text-slate-500">Material (<span x-text="alt.material_name || '-'"></span>)</div>
                                <div class="font-mono font-bold text-slate-900" x-text="formatRp(altMaterialPrice(alt)) + ' /' + altUnit(alt)"></div>
                            </div>
                            <div class="space-y-1">
                                <div class="text-[10px] text-slate-500">Biaya Logistik</div>
                                <div class="font-mono font-bold text-slate-900" x-text="formatRp(altLogisticsPrice(alt)) + ' /' + altUnit(alt)"></div>
                            </div>
                            <div class="space-y-1">
                                <div class="flex items-center gap-1 text-[10px] text-slate-600">
                                    <span>Subtotal: <strong class="font-mono" x-text="formatRp(altSubtotal(alt))"></strong></span>
                                </div>
                                <div class="flex items-center gap-1">
                                    <span class="text-[10px]" x-text="(form.additional_cost_label || 'Biaya Tambahan') + ' (%):'"></span>
                                    <input type="number" step="0.01" min="0" x-model.number="alt.additional_cost_percent" :placeholder="form.additional_cost_percent"
                                           class="w-16 px-1.5 py-0.5 bg-white border border-slate-300 rounded text-center font-mono">
                                    <span class="font-mono font-semibold text-amber-800" x-text="formatRp(altAdditionalAmount(alt))"></span>
                                </div>
                                <input type="text" x-model="alt.marketing_note" placeholder="Catatan alternatif..."
                                       class="w-full px-2 py-1 bg-white border border-slate-200 rounded text-[11px]">
                            </div>
                            <div class="p-3 rounded-xl bg-emerald-100/80 border border-emerald-300 text-center">
                                <div class="text-[10px] font-bold text-emerald-900 uppercase">TOTAL HPP 1 (Round Up)</div>
                                <div class="text-base font-black font-mono text-emerald-950" x-text="formatRp(altFinalTotal(alt)) + ' /' + altUnit(alt)"></div>
                                <div class="text-[9.5px] font-bold text-emerald-800" x-text="form.tax_note"></div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- SECTION 6: CATATAN / KETENTUAN & MASA BERLAKU -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4 text-xs">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h2 class="text-sm font-black text-slate-900">6. Notes, Ketentuan &amp; Masa Berlaku</h2>
                <button type="button" @click="form.document_notes.push('')" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold rounded-xl">
                    + Tambah Baris Note
                </button>
            </div>

            <div class="space-y-2">
                <template x-for="(noteText, nIdx) in form.document_notes" :key="nIdx">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-slate-400" x-text="(nIdx + 1) + '.'"></span>
                        <input type="text" x-model="form.document_notes[nIdx]" placeholder="Ketik ketentuan atau catatan dokumen..."
                               class="flex-1 px-3 py-2 border border-slate-300 rounded-xl">
                        <button type="button" @click="form.document_notes.splice(nIdx, 1)" x-show="form.document_notes.length > 1"
                                class="px-2.5 py-2 text-rose-600 font-bold">&times;</button>
                    </div>
                </template>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-2">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Berlaku Mulai</label>
                    <input type="date" x-model="form.valid_from" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Berlaku Sampai</label>
                    <input type="date" x-model="form.valid_until" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Catatan Masa Berlaku</label>
                    <input type="text" x-model="form.validity_note" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                </div>
            </div>
        </div>

        <!-- SECTION 7: KELOMPOK PENANDATANGAN (APPROVAL WORKFLOW) -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-sm font-black text-slate-900">7. Pengaturan Penandatangan (Multi-Level Approval)</h2>
                    <p class="text-[11px] text-slate-500">Pilih penandatangan untuk kelompok Membuat, Mengetahui, dan Menyetujui.</p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="font-bold text-slate-600">Urutan Approval:</span>
                    <select x-model="form.approval_mode" class="px-3 py-1.5 border border-slate-300 rounded-xl bg-white font-semibold">
                        <option value="sequential">Berurutan (Sequential)</option>
                        <option value="parallel">Paralel (Bersamaan)</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                @foreach(['membuat' => 'MEMBUAT', 'mengetahui' => 'MENGETAHUI', 'menyetujui' => 'MENYETUJUI'] as $grpKey => $grpTitle)
                    <div class="border border-slate-200 rounded-2xl p-4 bg-slate-50/60 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="font-black text-slate-900 tracking-wide">{{ $grpTitle }}</span>
                            <button type="button" @click="addSigner('{{ $grpKey }}')"
                                    class="px-2.5 py-1 bg-[#007c36] hover:bg-[#00632b] text-white text-[10px] font-bold rounded-lg">
                                + Tambah
                            </button>
                        </div>

                        <template x-for="(signer, idx) in signersInGroup('{{ $grpKey }}')" :key="'{{ $grpKey }}_' + idx">
                            <div class="p-3 bg-white border border-slate-200 rounded-xl space-y-2 shadow-2xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10px] font-bold text-slate-500">Urutan #
                                        <input type="number" min="1" x-model.number="signer.order_index" class="w-10 text-center border-b border-slate-300 font-bold text-slate-800">
                                    </span>
                                    <button type="button" @click="removeSignerObj(signer)" class="text-rose-600 font-bold text-xs">Hapus</button>
                                </div>
                                <select x-model="signer.user_id" @change="onSelectSignerUser(signer)"
                                        class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg bg-white text-[11px] font-semibold">
                                    <option value="">-- Pilih dari Master Pegawai / Input Manual --</option>
                                    <template x-for="u in users" :key="u.id">
                                        <option :value="u.id" x-text="u.name + ' (' + u.position + ')'"></option>
                                    </template>
                                </select>
                                <input type="text" x-model="signer.name" placeholder="Nama lengkap penandatangan"
                                       class="w-full px-2.5 py-1.5 border border-slate-200 rounded-lg font-bold">
                                <input type="text" x-model="signer.position" placeholder="Jabatan penandatangan"
                                       class="w-full px-2.5 py-1.5 border border-slate-200 rounded-lg">
                                <input type="email" x-model="signer.email" placeholder="email@saranalogistikindonesia.com"
                                       class="w-full px-2.5 py-1.5 border border-slate-200 rounded-lg text-slate-500">
                            </div>
                        </template>
                    </div>
                @endforeach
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
                    <label class="block font-bold text-slate-700 mb-1">Satuan Standar</label>
                    <input type="text" list="unitSuggestions" x-model="newItem.standard_unit" placeholder="SAK / TON / CTN" class="w-full px-3 py-2 border border-slate-300 rounded-xl uppercase">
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
        newItem: { name: '', code: '', category: '', standard_unit: 'SAK' },
        showUnitModal: false,
        unitModalError: '',
        newUnit: { code: '', name: '' },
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

        releaseLockAndExit() {
            if (!this.unlockUrl) {
                window.location.href = '{{ route('hpp.index') }}';
                return;
            }
            this.$refs.unlockForm.submit();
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

        matchLogisticsMasterItem(row) {
            const q = String(row.item_name || '').trim().toLowerCase();
            const found = this.masterItems.find(i => String(i.name).toLowerCase() === q);
            row.hpp_item_id = found ? found.id : '';
        },

        matchMaterialMasterItem(mat) {
            const q = String(mat.item_name || '').trim().toLowerCase();
            const found = this.masterItems.find(i => String(i.name).toLowerCase() === q);
            mat.hpp_item_id = found ? found.id : '';
            if (found && found.standard_unit && !mat.hpp1_unit) {
                mat.hpp1_unit = found.standard_unit;
            }
        },

        openQuickItemModal() {
            this.itemModalError = '';
            this.newItem = { name: this.form.item_name || '', code: '', category: '', standard_unit: this.form.unit || 'SAK' };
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
                price_unit: 'CTN',
                qty_factor: 1,
                conversion_quantity: 1,
                hpp1_unit: this.form.unit || 'sak',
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
                        additional_cost_percent: null,
                        marketing_note: '',
                        is_selected_for_final: true,
                    });
                });
            });
            this.form.alternatives = nextList;
        },

        addManualAlternative() {
            const firstMat = this.form.material_items[0] || null;
            const firstCond = this.form.shipping_conditions[0] || null;
            this.form.alternatives.push({
                material_option_number: firstMat ? Number(firstMat.option_number) : '',
                condition_code_key: firstCond ? firstCond.code_key : '',
                material_name: firstMat ? firstMat.item_name : '',
                material_price_condition: firstMat ? firstMat.price_condition : '',
                shipping_condition_name: firstCond ? firstCond.name : '',
                so_destination: firstMat ? (firstMat.so_destination || '') : '',
                additional_cost_percent: null,
                marketing_note: '',
                is_selected_for_final: true,
            });
        },

        removeAlternative(idx) {
            if (!confirm('Hapus alternatif ini?')) return;
            this.form.alternatives.splice(idx, 1);
        },

        syncAltMaterial(alt) {
            const mat = this.form.material_items.find(m => Number(m.option_number) === Number(alt.material_option_number));
            if (mat) {
                alt.material_name = mat.item_name;
                alt.material_price_condition = mat.price_condition || '';
                if (!alt.so_destination) alt.so_destination = mat.so_destination || '';
            }
        },

        syncAltCondition(alt) {
            const cond = this.form.shipping_conditions.find(c => c.code_key === alt.condition_code_key);
            if (cond) {
                alt.shipping_condition_name = cond.name;
            }
        },

        altMaterialPrice(alt) {
            const mat = this.form.material_items.find(m => Number(m.option_number) === Number(alt.material_option_number));
            return mat ? this.materialHpp1Price(mat) : 0;
        },

        altUnit(alt) {
            const mat = this.form.material_items.find(m => Number(m.option_number) === Number(alt.material_option_number));
            return (mat && (mat.hpp1_unit || mat.unit)) || this.form.unit || 'sak';
        },

        altLogisticsPrice(alt) {
            const cond = this.form.shipping_conditions.find(c => c.code_key === alt.condition_code_key);
            return cond ? this.conditionPerUnit(cond) : 0;
        },

        altSubtotal(alt) {
            return this.altMaterialPrice(alt) + this.altLogisticsPrice(alt);
        },

        altPercent(alt) {
            if (alt.additional_cost_percent !== null && alt.additional_cost_percent !== '' && alt.additional_cost_percent !== undefined) {
                return Math.max(0, Number(alt.additional_cost_percent) || 0);
            }
            return Math.max(0, Number(this.form.additional_cost_percent) || 0);
        },

        altAdditionalAmount(alt) {
            return this.altSubtotal(alt) * (this.altPercent(alt) / 100);
        },

        altFinalTotal(alt) {
            const raw = this.altSubtotal(alt) + this.altAdditionalAmount(alt);
            return Math.ceil(Number(raw.toFixed(6)));
        },

        signersInGroup(groupKey) {
            return this.form.signers.filter(s => s.signer_group === groupKey);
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
        },

        onSelectSignerUser(signer) {
            const u = this.users.find(item => String(item.id) === String(signer.user_id));
            if (u) {
                signer.name = u.name;
                signer.position = u.position;
                signer.email = u.email;
            }
        },

        formatNum(num) {
            const val = Number(num) || 0;
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(val);
        },

        formatRp(num) {
            return 'Rp ' + this.formatNum(num);
        },

        openSubmitConfirm() {
            this.showSubmitConfirm = true;
        },

        submitAction(actionName) {
            this.showSubmitConfirm = false;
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
            this.serializedPayload = JSON.stringify(this.form);
        },
    };
}
</script>
@endsection
