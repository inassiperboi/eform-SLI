@extends('layouts.app', ['breadcrumb' => $document ? 'Live PDF Editor - ' . $revision->document_number : 'Live PDF Editor - FORM HPP 1'])

@section('content')
@php
    $isEdit = $document !== null && $revision !== null;
    $initialPayload = [
        'hpp_project_id' => $revision?->document?->hpp_project_id ?? $selectedProjectId ?? ($projects->first()?->id ?? ''),
        'document_date' => $revision?->document_date?->format('Y-m-d') ?? now()->toDateString(),
        'hpp_customer_id' => $revision?->hpp_customer_id ?? '',
        'customer_name' => $revision?->customer_name ?? '',
        'project_name' => $revision?->project_name ?? ($projects->firstWhere('id', $selectedProjectId ?? $projects->first()?->id)?->name ?? ''),
        'project_location' => $revision?->project_location ?? ($projects->firstWhere('id', $selectedProjectId ?? $projects->first()?->id)?->default_location ?? ''),
        'loading_origin' => $revision?->loading_origin ?? ($projects->firstWhere('id', $selectedProjectId ?? $projects->first()?->id)?->default_loading_origin ?? ''),
        'item_name' => $revision?->item_name ?? '',
        'quantity' => $revision?->quantity ?? '',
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
                'item_name' => $i->item_name,
                'supplier_name' => $i->supplier_name ?? '',
                'offer_date' => $i->offer_date?->format('Y-m-d') ?? '',
                'price' => (float) $i->price,
                'price_unit' => $i->price_unit ?? '/ctn',
                'qty_factor' => (float) ($i->qty_factor ?: 1),
                'price_condition' => $i->price_condition ?? '',
                'tax_inclusion' => $i->tax_inclusion ?? '',
                'additional_note' => $i->additional_note ?? '',
            ])->values()->all()
            : [],
        'material_items' => $revision
            ? $revision->materialItems->map(fn ($m) => [
                'option_number' => (int) $m->option_number,
                'item_name' => $m->item_name,
                'supplier_name' => $m->supplier_name ?? '',
                'price' => (float) $m->price,
                'unit' => $m->unit ?? 'sak',
                'price_condition' => $m->price_condition ?? '',
                'so_destination' => $m->so_destination ?? '',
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
                ['signer_group' => 'membuat', 'order_index' => 1, 'user_id' => auth()->id(), 'name' => auth()->user()->name, 'position' => auth()->user()->position?->name ?? 'Pembuat', 'email' => auth()->user()->email],
                ['signer_group' => 'mengetahui', 'order_index' => 1, 'user_id' => null, 'name' => '', 'position' => '', 'email' => ''],
                ['signer_group' => 'menyetujui', 'order_index' => 1, 'user_id' => null, 'name' => '', 'position' => '', 'email' => ''],
            ],
    ];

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
    $logoAsset = file_exists(public_path('images/logo-sli.png')) ? asset('images/logo-sli.png') : null;
@endphp

<div x-data="hppLiveEditor()" x-init="init()" class="space-y-4 pb-16">
    <!-- Top Master Project & Action Toolbar -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
        <div class="flex flex-col md:flex-row md:items-center gap-3 flex-1">
            <a href="{{ route('hpp.index') }}" class="text-xs font-bold text-slate-500 hover:text-slate-900 whitespace-nowrap">&larr; Daftar HPP 1</a>
            <div class="h-4 w-px bg-slate-200 hidden md:block"></div>
            <div class="flex flex-wrap items-center gap-2 flex-1 text-xs">
                <label class="font-bold text-slate-700 whitespace-nowrap">Proyek Master (Sequence Nomor) <span class="text-rose-600">*</span></label>
                <select x-model="form.hpp_project_id" @change="onProjectChange()" {{ $isEdit ? 'disabled' : '' }}
                        class="min-w-[240px] max-w-sm px-3 py-1.5 border border-slate-300 rounded-xl bg-white disabled:bg-slate-100 font-semibold text-slate-800 focus:ring-2 focus:ring-[#007c36]">
                    <option value="">-- Pilih Proyek Master --</option>
                    <template x-for="p in projects" :key="p.id">
                        <option :value="p.id" x-text="p.code + ' - ' + p.name + ' (Seq #' + String(p.next_sequence || 1).padStart(3, '0') + ')'"></option>
                    </template>
                </select>
                @if(!$isEdit)
                    <button type="button" @click="showProjectModal = true" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl">
                        + Proyek Baru
                    </button>
                @endif
                <span x-show="autosaveStatus" x-text="autosaveStatus" class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold"></span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="submitAction('draft')" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold rounded-xl transition">
                Simpan Draft
            </button>
            <button type="button" @click="downloadLivePdf()" class="px-4 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 text-xs font-bold rounded-xl transition">
                Download PDF
            </button>
            <button type="button" @click="openSubmitConfirm()" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-md transition">
                Ajukan Tanda Tangan &rarr;
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="max-w-[1140px] mx-auto p-4 bg-rose-50 border border-rose-200 rounded-2xl text-xs text-rose-800 space-y-1">
            <div class="font-bold">Periksa pengisian dokumen:</div>
            <ul class="list-disc pl-4">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Hidden Form for Live PDF Download -->
    <form x-ref="livePdfForm" method="POST" action="{{ route('hpp.live-pdf') }}" class="hidden">
        @csrf
        <input type="hidden" name="payload_json" x-model="serializedPayload">
        <input type="hidden" name="preview_document_number" x-model="liveDocNumber">
        <input type="hidden" name="preview_revision_number" value="{{ $isEdit ? (int) $revision->revision_number : 0 }}">
    </form>

    <!-- Main Form Wrapping the Live A4 Document Sheet -->
    <form x-ref="mainForm" method="POST" action="{{ $isEdit ? route('hpp.update', $document->id) : route('hpp.store') }}" @submit="prepareSubmit">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif
        <input type="hidden" name="payload_json" x-model="serializedPayload">
        <input type="hidden" name="after_save" x-model="afterSaveAction">

        <!-- A4 Landscape Live PDF Sheet Wrapper -->
        <div class="overflow-x-auto pb-4">
            <div class="w-[1120px] min-h-[790px] mx-auto bg-white border border-slate-400 shadow-2xl p-8 text-[11px] text-slate-900 leading-snug">

                <!-- 1. PDF HEADER BOX -->
                <table class="w-full border-collapse border border-slate-800 mb-3">
                    <tr>
                        <td class="w-[24%] border border-slate-800 px-3 py-2 align-middle">
                            @if($logoAsset)
                                <img src="{{ $logoAsset }}" alt="Logo SLI" class="h-10 w-auto">
                            @else
                                <div class="font-extrabold text-xs tracking-wide">PT SARANA LOGISTIK INDONESIA</div>
                            @endif
                        </td>
                        <td class="w-[46%] border border-slate-800 px-3 py-2 text-center align-middle">
                            <div class="text-xl font-extrabold tracking-wide text-emerald-950">FORM HPP 1</div>
                            <div class="text-[10px] text-slate-600 uppercase tracking-wider">Harga Pokok Penjualan 1 &mdash; Divisi Bisnis</div>
                        </td>
                        <td class="w-[30%] border border-slate-800 px-3 py-2 align-middle space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold">NO. HPP 1 :</span>
                                <span class="font-mono font-extrabold text-emerald-900" x-text="previewDocNumber()"></span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold">TANGGAL :</span>
                                <input type="date" x-model="form.document_date" required
                                       class="border-0 border-b border-dashed border-slate-300 focus:border-[#007c36] focus:outline-none bg-transparent text-right font-semibold py-0 px-1 text-[11px]">
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold">STATUS :</span>
                                <span class="font-semibold">{{ $isEdit ? $revision->status : 'Draft' }} (Rev. {{ $isEdit ? $revision->revision_number : 0 }})</span>
                            </div>
                        </td>
                    </tr>
                </table>

                <!-- 2. CUSTOMER / PROJECT INFO + REVISION BANNER -->
                <div class="grid grid-cols-12 gap-4 items-center mb-3">
                    <div class="col-span-8">
                        <table class="w-full border-collapse text-[11px]">
                            <tr>
                                <td class="w-36 font-bold py-0.5 pr-2">Nama Customer <span class="text-rose-600">*</span></td>
                                <td class="bg-amber-100/90 px-1.5 py-0.5 border border-amber-200/80">
                                    <div class="flex items-center gap-1">
                                        <span class="font-bold">:</span>
                                        <input type="text" list="customerSuggestions" x-model="form.customer_name" required placeholder="Ketik nama customer..."
                                               class="w-full bg-transparent border-0 focus:outline-none font-bold px-1 py-0.5">
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td class="font-bold py-0.5 pr-2">Nama Proyek <span class="text-rose-600">*</span></td>
                                <td class="bg-amber-100/90 px-1.5 py-0.5 border border-amber-200/80">
                                    <div class="flex items-center gap-1">
                                        <span class="font-bold">:</span>
                                        <input type="text" x-model="form.project_name" required placeholder="Nama proyek..."
                                               class="w-full bg-transparent border-0 focus:outline-none font-bold px-1 py-0.5">
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td class="font-bold py-0.5 pr-2">Lokasi Proyek</td>
                                <td class="px-1.5 py-0.5">
                                    <div class="flex items-center gap-1">
                                        <span>:</span>
                                        <input type="text" x-model="form.project_location" placeholder="Lokasi kota / kabupaten..."
                                               class="w-full bg-transparent border-0 border-b border-dashed border-slate-300 focus:border-[#007c36] focus:outline-none px-1 py-0.5">
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td class="font-bold py-0.5 pr-2">Nama Barang &amp; QTY <span class="text-rose-600">*</span></td>
                                <td class="px-1.5 py-0.5">
                                    <div class="flex items-center gap-1.5">
                                        <span>:</span>
                                        <input type="text" x-model="form.item_name" required placeholder="Nama barang / komoditas..."
                                               class="flex-1 bg-transparent border-0 border-b border-dashed border-slate-300 focus:border-[#007c36] focus:outline-none font-semibold px-1 py-0.5">
                                        <span class="text-slate-400">QTY:</span>
                                        <input type="number" step="any" min="0" x-model.number="form.quantity" placeholder="0"
                                               class="w-20 bg-transparent border-0 border-b border-dashed border-slate-300 focus:border-[#007c36] focus:outline-none text-right font-mono px-1 py-0.5">
                                        <input type="text" x-model="form.unit" placeholder="sak"
                                               class="w-16 bg-transparent border-0 border-b border-dashed border-slate-300 focus:border-[#007c36] focus:outline-none px-1 py-0.5">
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <td class="font-bold py-0.5 pr-2">note</td>
                                <td class="px-1.5 py-0.5">
                                    <div class="flex items-center gap-1">
                                        <span>:</span>
                                        <input type="text" x-model="form.header_note" placeholder="Catatan singkat header (opsional)..."
                                               class="w-full bg-transparent border-0 border-b border-dashed border-slate-300 focus:border-[#007c36] focus:outline-none px-1 py-0.5">
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </div>

                    <div class="col-span-4">
                        <div class="border border-slate-800 bg-rose-50 px-3 py-3 text-center">
                            <div class="text-[10px] font-extrabold text-rose-800 uppercase mb-1">
                                REV.{{ $isEdit ? $revision->revision_number : 0 }} Keterangan
                            </div>
                            <input type="text" x-model="form.revision_summary" placeholder="Ringkasan revisi / pengajuan"
                                   class="w-full bg-transparent border-0 border-b border-dashed border-rose-300 focus:border-rose-700 focus:outline-none text-center font-bold text-rose-900 text-[11px] py-0.5">
                        </div>
                    </div>
                </div>

                <!-- 3. OPSI BAR & A. LOGISTIK -->
                <div class="bg-emerald-200 border border-slate-800 px-2.5 py-1 flex items-center justify-between">
                    <input type="text" x-model="form.logistics_section_label" class="bg-transparent border-0 font-bold text-slate-900 focus:outline-none w-48">
                    <span class="text-[10px] text-emerald-950 font-semibold">Live Document Table &mdash; Perubahan langsung dihitung</span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 my-1.5 font-bold">
                    <div class="flex items-center gap-4">
                        <span>A. LOGISTIK</span>
                        <div class="flex items-center gap-1 font-normal">
                            <span class="font-bold">Asal Pemuatan :</span>
                            <input type="text" x-model="form.loading_origin" placeholder="Lokasi / pelabuhan muat..."
                                   class="border-0 border-b border-dashed border-slate-300 focus:border-[#007c36] focus:outline-none px-1 py-0.5 w-48 bg-transparent font-semibold">
                        </div>
                    </div>
                    <button type="button" @click="addLogisticsRow()" class="px-2.5 py-1 bg-[#007c36] hover:bg-[#00632b] text-white text-[10px] font-bold rounded">
                        + Tambah Baris Logistik
                    </button>
                </div>

                <!-- LOGISTICS TABLE -->
                <table class="w-full border-collapse border border-slate-800 text-[10.5px] mb-2">
                    <thead>
                        <tr class="bg-slate-100 font-bold text-center">
                            <th class="border border-slate-700 px-1.5 py-1 w-[17%]">Nama Item</th>
                            <th class="border border-slate-700 px-1 py-1 w-[4%]">op.</th>
                            <th class="border border-slate-700 px-1.5 py-1 w-[10%]">Nama Supplier</th>
                            <th class="border border-slate-700 px-1 py-1 w-[9%]">TGL Penawaran</th>
                            <th class="border border-slate-700 px-1.5 py-1 w-[14%]">Harga &amp; Pengali</th>
                            <th class="border border-slate-700 px-1.5 py-1 w-[11%]">HPP 1</th>
                            <th class="border border-slate-700 px-1.5 py-1 w-[10%]">Kondisi harga</th>
                            <th class="border border-slate-700 px-1.5 py-1 w-[10%]">Inc. PPN/PPH</th>
                            <th class="border border-slate-700 px-1.5 py-1 w-[10%]">Ket. Tambahan</th>
                            <th class="border border-slate-700 px-1 py-1 w-[5%] bg-slate-200 text-[9px]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, idx) in form.logistics_items" :key="idx">
                            <tr class="hover:bg-amber-50/30">
                                <td class="border border-slate-700 px-1 py-0.5">
                                    <input type="text" x-model="row.item_name" placeholder="Nama item..."
                                           class="w-full bg-transparent border-0 focus:outline-none px-0.5 py-0.5">
                                </td>
                                <td class="border border-slate-700 px-1 py-0.5 text-center font-bold" x-text="idx + 1"></td>
                                <td class="border border-slate-700 px-1 py-0.5">
                                    <input type="text" list="supplierSuggestions" x-model="row.supplier_name" placeholder="Supplier"
                                           class="w-full bg-transparent border-0 focus:outline-none text-center px-0.5 py-0.5">
                                </td>
                                <td class="border border-slate-700 px-1 py-0.5">
                                    <input type="date" x-model="row.offer_date"
                                           class="w-full bg-transparent border-0 focus:outline-none text-[10px] py-0.5">
                                </td>
                                <td class="border border-slate-700 px-1 py-0.5">
                                    <div class="flex items-center gap-1">
                                        <input type="number" step="any" min="0" x-model.number="row.price"
                                               class="w-20 bg-transparent border-0 border-b border-dashed border-slate-300 focus:outline-none text-right font-mono py-0.5">
                                        <input type="text" x-model="row.price_unit" class="w-10 bg-transparent border-0 focus:outline-none text-[10px] text-slate-600">
                                        <span class="text-[9px] text-slate-400">&times;</span>
                                        <input type="number" step="any" min="0.0001" x-model.number="row.qty_factor" title="Faktor Pengali"
                                               class="w-9 bg-transparent border-0 border-b border-dashed border-slate-300 focus:outline-none text-center font-mono text-[10px]">
                                    </div>
                                </td>
                                <td class="border border-slate-700 px-1.5 py-0.5 text-right font-bold font-mono bg-emerald-50/40" x-text="formatNum(logisticsRowTotal(row))"></td>
                                <td class="border border-slate-700 px-1 py-0.5">
                                    <input type="text" x-model="row.price_condition" placeholder="Kondisi"
                                           class="w-full bg-transparent border-0 focus:outline-none text-center px-0.5 py-0.5">
                                </td>
                                <td class="border border-slate-700 px-1 py-0.5">
                                    <input type="text" x-model="row.tax_inclusion" placeholder="PPN/PPH"
                                           class="w-full bg-transparent border-0 focus:outline-none text-center px-0.5 py-0.5">
                                </td>
                                <td class="border border-slate-700 px-1 py-0.5">
                                    <input type="text" x-model="row.additional_note" placeholder="Ket..."
                                           class="w-full bg-transparent border-0 focus:outline-none px-0.5 py-0.5">
                                </td>
                                <td class="border border-slate-700 px-1 py-0.5 text-center whitespace-nowrap bg-slate-50">
                                    <button type="button" @click="duplicateLogisticsRow(idx)" title="Duplikasi" class="text-sky-700 hover:underline font-bold text-[9px] mr-1">Dup</button>
                                    <button type="button" @click="removeLogisticsRow(idx)" title="Hapus" class="text-rose-600 hover:text-rose-800 font-bold">&times;</button>
                                </td>
                            </tr>
                        </template>

                        <!-- Total Logistics Row -->
                        <tr class="bg-emerald-50 font-bold">
                            <td colspan="5" class="border border-slate-700 px-2 py-1 text-right">HPP 1 LOGISTIK (Total)</td>
                            <td class="border border-slate-700 px-1.5 py-1 text-right font-mono" x-text="formatNum(logisticsTotal())"></td>
                            <td colspan="4" class="border border-slate-700 px-2 py-1"></td>
                        </tr>

                        <!-- Dynamic Per-Shipping-Condition Summary Rows inside Section A Table -->
                        <template x-for="(cond, cIdx) in form.shipping_conditions" :key="cond.code_key">
                            <tr class="bg-slate-50/70">
                                <td colspan="5" class="border border-slate-700 px-2 py-1">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <span class="font-bold">HPP 1 LOGISTIK:</span>
                                            <template x-for="(lItem, lIdx) in form.logistics_items" :key="lIdx">
                                                <button type="button"
                                                        @click="toggleConditionOption(cond, lIdx + 1)"
                                                        :class="isOptionSelected(cond, lIdx + 1) ? 'bg-[#007c36] text-white border-[#007c36]' : 'bg-white text-slate-500 border-slate-300'"
                                                        class="px-1.5 py-0 border rounded text-[9px] font-bold">
                                                    <span x-text="lIdx + 1"></span>
                                                </button>
                                            </template>
                                            <button type="button" @click="selectAllConditionOptions(cond)" class="text-[9px] text-sky-700 hover:underline ml-1">All</button>
                                        </div>
                                        <div class="flex items-center gap-1 text-[10px]">
                                            <span class="text-slate-500">+Jasa:</span>
                                            <input type="number" step="any" min="0" x-model.number="cond.extra_fee"
                                                   class="w-20 border-0 border-b border-slate-300 bg-transparent text-right font-mono">
                                            <span class="text-slate-500">&divide;</span>
                                            <input type="number" step="any" min="0.0001" x-model.number="cond.unit_divisor"
                                                   class="w-14 border-0 border-b border-slate-300 bg-transparent text-center font-mono">
                                            <input type="text" x-model="cond.unit_label" class="w-10 border-0 border-b border-slate-300 bg-transparent text-center">
                                        </div>
                                    </div>
                                </td>
                                <td class="border border-slate-700 px-1.5 py-1 text-right font-extrabold font-mono text-emerald-950" x-text="formatNum(Math.ceil(Number(conditionPerUnit(cond).toFixed(6))))"></td>
                                <td colspan="2" class="border border-slate-700 px-1.5 py-1 font-bold">
                                    <input type="text" list="shippingConditionSuggestions" x-model="cond.name" placeholder="Nama kondisi pengiriman..."
                                           class="w-full bg-transparent border-0 focus:outline-none font-bold">
                                </td>
                                <td class="border border-slate-700 px-1.5 py-1 text-[9.5px] text-slate-600" x-text="'Sub: ' + formatNum(conditionSubtotal(cond))"></td>
                                <td class="border border-slate-700 px-1 py-1 text-center">
                                    <button type="button" @click="removeShippingCondition(cIdx)" class="text-rose-600 font-bold">&times;</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>

                <!-- Quick Add Shipping Condition Strip -->
                <div class="flex flex-wrap items-center gap-1.5 mb-5 text-[10px]">
                    <button type="button" @click="addShippingCondition('')" class="px-2.5 py-1 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded">
                        + Tambah Kondisi Pengiriman
                    </button>
                    <span class="text-slate-400">| Saran cepat:</span>
                    @foreach($defaultConditionSuggestions as $sug)
                        <button type="button" @click="addShippingCondition(@js($sug))" class="px-2 py-0.5 bg-slate-100 hover:bg-emerald-100 text-slate-700 rounded border border-slate-200">
                            + {{ $sug }}
                        </button>
                    @endforeach
                </div>

                <!-- 4. SECTION B: MATERIAL -->
                <div class="flex items-center justify-between my-1.5">
                    <input type="text" x-model="form.material_section_title" class="font-bold text-[11px] bg-transparent border-0 focus:outline-none w-80">
                    <button type="button" @click="addMaterialRow()" class="px-2.5 py-1 bg-[#007c36] hover:bg-[#00632b] text-white text-[10px] font-bold rounded">
                        + Tambah Baris Material
                    </button>
                </div>

                <table class="w-full border-collapse border border-slate-800 text-[10.5px] mb-5">
                    <thead>
                        <tr class="bg-slate-100 font-bold text-center">
                            <th class="border border-slate-700 px-2 py-1 w-[24%]">Nama Item</th>
                            <th class="border border-slate-700 px-1 py-1 w-[6%]">op.</th>
                            <th class="border border-slate-700 px-2 py-1 w-[14%]">Supplier</th>
                            <th class="border border-slate-700 px-2 py-1 w-[14%]">Harga</th>
                            <th class="border border-slate-700 px-1 py-1 w-[8%]">Satuan</th>
                            <th class="border border-slate-700 px-2 py-1 w-[14%]">Kondisi Harga</th>
                            <th class="border border-slate-700 px-2 py-1 w-[15%]">SO Tujuan</th>
                            <th class="border border-slate-700 px-1 py-1 w-[5%] bg-slate-200 text-[9px]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(mat, mIdx) in form.material_items" :key="mIdx">
                            <tr class="hover:bg-amber-50/30">
                                <td class="border border-slate-700 px-1.5 py-0.5">
                                    <input type="text" x-model="mat.item_name" placeholder="Nama barang/material..." class="w-full bg-transparent border-0 focus:outline-none">
                                </td>
                                <td class="border border-slate-700 px-1 py-0.5 text-center">
                                    <input type="number" min="1" x-model.number="mat.option_number" class="w-full bg-transparent border-0 text-center font-bold focus:outline-none">
                                </td>
                                <td class="border border-slate-700 px-1.5 py-0.5">
                                    <input type="text" list="supplierSuggestions" x-model="mat.supplier_name" placeholder="Supplier" class="w-full bg-transparent border-0 text-center focus:outline-none">
                                </td>
                                <td class="border border-slate-700 px-1.5 py-0.5">
                                    <input type="number" step="any" min="0" x-model.number="mat.price" class="w-full bg-transparent border-0 text-right font-mono font-bold focus:outline-none">
                                </td>
                                <td class="border border-slate-700 px-1 py-0.5">
                                    <input type="text" x-model="mat.unit" class="w-full bg-transparent border-0 text-center focus:outline-none">
                                </td>
                                <td class="border border-slate-700 px-1.5 py-0.5">
                                    <input type="text" x-model="mat.price_condition" placeholder="FOB / Franco" class="w-full bg-transparent border-0 text-center focus:outline-none">
                                </td>
                                <td class="border border-slate-700 px-1.5 py-0.5">
                                    <input type="text" x-model="mat.so_destination" placeholder="SO Tujuan" class="w-full bg-transparent border-0 text-center focus:outline-none">
                                </td>
                                <td class="border border-slate-700 px-1 py-0.5 text-center bg-slate-50 whitespace-nowrap">
                                    <button type="button" @click="duplicateMaterialRow(mIdx)" class="text-sky-700 font-bold text-[9px] mr-1">Dup</button>
                                    <button type="button" @click="removeMaterialRow(mIdx)" class="text-rose-600 font-bold">&times;</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>

                <!-- 5. ALTERNATIF KONDISI PENGIRIMAN (YELLOW CARDS) -->
                <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-100 border border-slate-300 px-3 py-2 mb-3 rounded">
                    <div class="flex flex-wrap items-center gap-3 text-[10.5px]">
                        <span class="font-bold text-slate-800">Alternatif Kondisi Pengiriman</span>
                        <div class="flex items-center gap-1">
                            <span>Biaya Tambahan (%):</span>
                            <input type="number" step="0.01" min="0" max="100" x-model.number="form.additional_cost_percent"
                                   class="w-16 px-1.5 py-0.5 bg-white border border-slate-300 rounded font-mono font-bold text-center">
                        </div>
                        <div class="flex items-center gap-1">
                            <span>Label:</span>
                            <input type="text" x-model="form.additional_cost_label" class="w-40 px-1.5 py-0.5 bg-white border border-slate-300 rounded">
                        </div>
                        <div class="flex items-center gap-1">
                            <span>Pajak:</span>
                            <input type="text" x-model="form.tax_note" class="w-32 px-1.5 py-0.5 bg-white border border-slate-300 rounded">
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <button type="button" @click="generateAllAlternatives()" class="px-2.5 py-1 bg-slate-800 hover:bg-slate-900 text-white text-[10px] font-bold rounded">
                            Generate Kombinasi Material &times; Kondisi
                        </button>
                        <button type="button" @click="addManualAlternative()" class="px-2.5 py-1 bg-[#007c36] hover:bg-[#00632b] text-white text-[10px] font-bold rounded">
                            + Alternatif
                        </button>
                    </div>
                </div>

                <div class="space-y-2.5 mb-5">
                    <template x-for="(alt, aIdx) in form.alternatives" :key="aIdx">
                        <table class="w-full border-collapse border border-slate-800 text-[10.5px]">
                            <tr class="bg-slate-100 font-bold">
                                <td class="border border-slate-700 px-2 py-1 w-[20%]">
                                    <div class="flex items-center justify-between">
                                        <span>HPP1</span>
                                        <select x-model.number="alt.material_option_number" @change="syncAltMaterial(alt)" class="bg-transparent border-0 text-[10px] font-semibold focus:outline-none">
                                            <option value="">-- Material --</option>
                                            <template x-for="m in form.material_items" :key="m.option_number">
                                                <option :value="m.option_number" x-text="'Op.' + m.option_number"></option>
                                            </template>
                                        </select>
                                    </div>
                                </td>
                                <td class="border border-slate-700 px-2 py-1 w-[18%]" x-text="alt.material_price_condition || '-'"></td>
                                <td class="border border-slate-700 px-2 py-1 w-[36%] bg-purple-200 text-center">
                                    <select x-model="alt.condition_code_key" @change="syncAltCondition(alt)" class="w-full bg-transparent border-0 text-center font-bold focus:outline-none">
                                        <option value="">-- Pilih Kondisi Pengiriman --</option>
                                        <template x-for="c in form.shipping_conditions" :key="c.code_key">
                                            <option :value="c.code_key" x-text="c.name"></option>
                                        </template>
                                    </select>
                                </td>
                                <td class="border border-slate-700 px-2 py-1 w-[26%] bg-emerald-300">
                                    <div class="flex items-center justify-between gap-1">
                                        <input type="text" x-model="alt.so_destination" placeholder="SO Tujuan" class="w-full bg-transparent border-0 text-center font-bold focus:outline-none">
                                        <label class="inline-flex items-center gap-0.5 text-[9px] whitespace-nowrap cursor-pointer" title="Tampilkan di Pilihan Marketing">
                                            <input type="checkbox" x-model="alt.is_selected_for_final"> Mkt
                                        </label>
                                        <button type="button" @click="removeAlternative(aIdx)" class="text-rose-700 font-bold ml-1">&times;</button>
                                    </div>
                                </td>
                            </tr>
                            <tr class="bg-yellow-200">
                                <td class="border border-slate-700 px-2 py-0.5" x-text="': ' + (alt.material_name || 'Material')"></td>
                                <td class="border border-slate-700 px-2 py-0.5 text-right font-mono" x-text="formatNum(altMaterialPrice(alt)) + ' /' + (form.unit || 'sak')"></td>
                                <td rowspan="3" class="border border-slate-700 px-2.5 py-1 align-middle text-[10px]">
                                    <div>Subtotal: <strong class="font-mono" x-text="formatRp(altSubtotal(alt))"></strong></div>
                                    <div class="flex items-center gap-1">
                                        <span x-text="(form.additional_cost_label || 'Biaya Tambahan') + ' ('"></span>
                                        <input type="number" step="0.01" min="0" x-model.number="alt.additional_cost_percent" :placeholder="form.additional_cost_percent"
                                               class="w-11 bg-white/70 border border-amber-400 rounded text-center font-mono text-[9.5px]">
                                        <span>%):</span>
                                        <strong class="font-mono" x-text="formatRp(altAdditionalAmount(alt))"></strong>
                                    </div>
                                    <input type="text" x-model="alt.marketing_note" placeholder="Catatan alternatif..."
                                           class="w-full mt-1 bg-transparent border-0 border-b border-dashed border-amber-500/60 focus:outline-none text-[10px]">
                                </td>
                                <td rowspan="3" class="border border-slate-700 px-2 py-1 text-center align-middle bg-yellow-100">
                                    <div class="text-[9px] text-slate-600 font-semibold">TOTAL HPP1 (Round Up)</div>
                                    <div class="text-sm font-extrabold text-emerald-950 font-mono" x-text="formatRp(altFinalTotal(alt)) + ' /' + (form.unit || 'sak')"></div>
                                    <div class="text-[9px] font-bold" x-text="form.tax_note"></div>
                                </td>
                            </tr>
                            <tr class="bg-yellow-200">
                                <td class="border border-slate-700 px-2 py-0.5">Biaya Logistik</td>
                                <td class="border border-slate-700 px-2 py-0.5 text-right font-mono" x-text="formatNum(altLogisticsPrice(alt)) + ' /' + (form.unit || 'sak')"></td>
                            </tr>
                            <tr class="bg-yellow-200 font-bold">
                                <td class="border border-slate-700 px-2 py-0.5">TOTAL HPP1</td>
                                <td class="border border-slate-700 px-2 py-0.5 text-right font-mono" x-text="formatNum(altFinalTotal(alt)) + ' /' + (form.unit || 'sak')"></td>
                            </tr>
                        </table>
                    </template>
                </div>

                <!-- 6. MARKETING RECOMMENDED SECTION (BLUE CARDS) -->
                <div x-show="selectedMarketingAlternatives().length > 0" class="mb-5 space-y-2">
                    <div class="font-bold text-xs text-emerald-950">Marketing dapat menggunakan HPP 1 Berikut</div>
                    <template x-for="(alt, mIdx) in selectedMarketingAlternatives()" :key="mIdx">
                        <table class="w-full border-collapse border border-slate-800 text-[10.5px]">
                            <tr class="bg-slate-100 font-bold">
                                <td class="border border-slate-700 px-2 py-1 w-[20%]">HPP1</td>
                                <td class="border border-slate-700 px-2 py-1 w-[18%]" x-text="alt.material_price_condition || '-'"></td>
                                <td class="border border-slate-700 px-2 py-1 w-[36%] bg-purple-200 text-center" x-text="alt.shipping_condition_name"></td>
                                <td class="border border-slate-700 px-2 py-1 w-[26%] bg-emerald-300 text-center" x-text="alt.so_destination || 'Rekomendasi'"></td>
                            </tr>
                            <tr class="bg-sky-200">
                                <td class="border border-slate-700 px-2 py-0.5" x-text="': ' + alt.material_name"></td>
                                <td class="border border-slate-700 px-2 py-0.5 text-right font-mono" x-text="formatNum(altMaterialPrice(alt)) + ' /' + (form.unit || 'sak')"></td>
                                <td rowspan="3" class="border border-slate-700 px-2.5 py-1 align-middle text-[10px]">
                                    <div x-text="'Include ' + (form.additional_cost_label || 'Biaya Tambahan') + ' ' + altPercent(alt) + '%'"></div>
                                    <div x-show="alt.marketing_note" x-text="alt.marketing_note"></div>
                                </td>
                                <td rowspan="3" class="border border-slate-700 px-2 py-1 text-center align-middle bg-sky-100">
                                    <div class="text-[9px] text-sky-800 font-bold">HPP 1 FINAL (Round Up)</div>
                                    <div class="text-sm font-extrabold text-sky-950 font-mono" x-text="formatRp(altFinalTotal(alt)) + ' /' + (form.unit || 'sak')"></div>
                                    <div class="text-[9px] font-bold" x-text="form.tax_note"></div>
                                </td>
                            </tr>
                            <tr class="bg-sky-200">
                                <td class="border border-slate-700 px-2 py-0.5">Biaya Logistik</td>
                                <td class="border border-slate-700 px-2 py-0.5 text-right font-mono" x-text="formatNum(altLogisticsPrice(alt)) + ' /' + (form.unit || 'sak')"></td>
                            </tr>
                            <tr class="bg-sky-200 font-bold">
                                <td class="border border-slate-700 px-2 py-0.5">TOTAL HPP1</td>
                                <td class="border border-slate-700 px-2 py-0.5 text-right font-mono" x-text="formatNum(altFinalTotal(alt)) + ' /' + (form.unit || 'sak')"></td>
                            </tr>
                        </table>
                    </template>
                </div>

                <!-- 7. NOTES & VALIDITY BANNER -->
                <table class="w-full border-collapse border border-slate-800 text-[10.5px]">
                    <tr>
                        <td class="w-[18%] border border-slate-700 px-3 py-2 font-bold align-top">
                            <div>NOTES :</div>
                            <button type="button" @click="form.document_notes.push('')" class="mt-2 px-2 py-0.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-[9px] font-bold rounded">
                                + Tambah Note
                            </button>
                        </td>
                        <td class="w-[82%] border border-slate-700 px-3 py-2 space-y-1">
                            <template x-for="(note, nIdx) in form.document_notes" :key="nIdx">
                                <div class="flex items-center gap-1.5">
                                    <span>*</span>
                                    <input type="text" x-model="form.document_notes[nIdx]" placeholder="Ketik ketentuan / catatan..."
                                           class="flex-1 bg-transparent border-0 border-b border-dashed border-slate-300 focus:border-[#007c36] focus:outline-none py-0.5">
                                    <button type="button" @click="form.document_notes.splice(nIdx, 1)" class="text-rose-600 font-bold px-1">&times;</button>
                                </div>
                            </template>
                        </td>
                    </tr>
                </table>
                <div class="border border-t-0 border-slate-800 bg-yellow-200 px-3 py-1.5 font-bold flex flex-wrap items-center gap-4 text-[10.5px]">
                    <div class="flex items-center gap-1">
                        <span>* HPP1 ini berlaku mulai</span>
                        <input type="date" x-model="form.valid_from" class="bg-white/70 border border-amber-400 rounded px-1.5 py-0.5 text-[10px]">
                    </div>
                    <div class="flex items-center gap-1">
                        <span>* Valid sampai</span>
                        <input type="date" x-model="form.valid_until" class="bg-white/70 border border-amber-400 rounded px-1.5 py-0.5 text-[10px]">
                    </div>
                </div>
                <div class="border border-t-0 border-slate-800 bg-emerald-300 px-3 py-1 font-bold mb-5">
                    <input type="text" x-model="form.validity_note" class="w-full bg-transparent border-0 focus:outline-none font-bold text-[10.5px]">
                </div>

                <!-- 8. DYNAMIC 3-GROUP BOTTOM SIGNATURE BLOCK (PAGE 6 STYLE) -->
                <div class="flex items-center justify-between mb-1.5 text-[10.5px]">
                    <span class="font-bold text-slate-700">Tabel Tanda Tangan Persetujuan (Otomatis Terbawa ke PDF)</span>
                    <div class="flex items-center gap-2">
                        <span class="font-semibold">Alur Tanda Tangan:</span>
                        <select x-model="form.approval_mode" class="px-2 py-0.5 border border-slate-300 rounded bg-white font-semibold text-[10.5px]">
                            <option value="sequential">Berurutan (Sequential)</option>
                            <option value="parallel">Paralel (Semua Sekaligus)</option>
                        </select>
                    </div>
                </div>

                <table class="w-full border-collapse border border-slate-800 text-[10.5px]">
                    <thead>
                        <tr class="bg-slate-100 font-bold text-center">
                            <th :colspan="Math.max(1, signersInGroup('membuat').length)" class="border border-slate-700 px-2 py-1">
                                <div class="flex items-center justify-center gap-2">
                                    <span>Membuat</span>
                                    <button type="button" @click="addSigner('membuat')" class="px-1.5 py-0 bg-[#007c36] text-white rounded text-[9px]">+</button>
                                </div>
                            </th>
                            <th :colspan="Math.max(1, signersInGroup('mengetahui').length)" class="border border-slate-700 px-2 py-1">
                                <div class="flex items-center justify-center gap-2">
                                    <span>Mengetahui</span>
                                    <button type="button" @click="addSigner('mengetahui')" class="px-1.5 py-0 bg-[#007c36] text-white rounded text-[9px]">+</button>
                                </div>
                            </th>
                            <th :colspan="Math.max(1, signersInGroup('menyetujui').length)" class="border border-slate-700 px-2 py-1">
                                <div class="flex items-center justify-center gap-2">
                                    <span>Menyetujui</span>
                                    <button type="button" @click="addSigner('menyetujui')" class="px-1.5 py-0 bg-[#007c36] text-white rounded text-[9px]">+</button>
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Signature Space + Account Selector -->
                        <tr>
                            <template x-for="(signer, idx) in orderedAllSigners()" :key="idx">
                                <td class="border border-slate-700 px-1.5 py-2 text-center align-top h-20 bg-slate-50/40">
                                    <div class="flex items-center justify-between gap-1 mb-1">
                                        <span class="text-[9px] text-slate-400 font-bold">#<input type="number" min="1" x-model.number="signer.order_index" class="w-7 text-center bg-transparent border-b border-slate-300"></span>
                                        <button type="button" @click="removeSignerObj(signer)" class="text-rose-600 font-bold text-[10px]" title="Hapus kolom">&times;</button>
                                    </div>
                                    <select x-model="signer.user_id" @change="onSelectSignerUser(signer)" class="w-full px-1 py-0.5 border border-slate-300 rounded bg-white text-[9.5px]">
                                        <option value="">-- Akun / Manual --</option>
                                        <template x-for="u in users" :key="u.id">
                                            <option :value="u.id" x-text="u.name"></option>
                                        </template>
                                    </select>
                                    <div class="text-[9px] italic text-slate-400 mt-2">[Tanda Tangan Digital]</div>
                                </td>
                            </template>
                        </tr>
                        <!-- Signer Name Row -->
                        <tr>
                            <template x-for="(signer, idx) in orderedAllSigners()" :key="'n_'+idx">
                                <td class="border border-slate-700 px-1 py-0.5 text-center font-bold">
                                    <input type="text" x-model="signer.name" placeholder="Nama penandatangan" class="w-full bg-transparent border-0 text-center font-bold focus:outline-none">
                                </td>
                            </template>
                        </tr>
                        <!-- Signer Position Row -->
                        <tr>
                            <template x-for="(signer, idx) in orderedAllSigners()" :key="'p_'+idx">
                                <td class="border border-slate-700 px-1 py-0.5 text-center text-slate-700 text-[10px]">
                                    <input type="text" x-model="signer.position" placeholder="Jabatan" class="w-full bg-transparent border-0 text-center focus:outline-none">
                                    <input type="email" x-model="signer.email" placeholder="email@perusahaan" class="w-full bg-transparent border-0 text-center text-[9px] text-slate-400 focus:outline-none">
                                </td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </form>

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
                Dokumen <strong class="font-mono" x-text="previewDocNumber()"></strong> akan disimpan, dikunci dari pengeditan langsung, dan dikirimkan kepada penandatangan yang tercantum pada lembar dokumen.
            </p>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="showSubmitConfirm = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl">Batal</button>
                <button type="button" @click="submitAction('submit')" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl">
                    Ya, Simpan &amp; Ajukan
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
</div>

<script>
function hppLiveEditor() {
    return {
        projects: @json($projectsMeta),
        users: @json($users),
        form: @json($initialPayload),
        afterSaveAction: 'draft',
        serializedPayload: '',
        liveDocNumber: '',
        autosaveStatus: '',
        showSubmitConfirm: false,
        showProjectModal: false,
        projectModalError: '',
        newProject: { code: '', name: '', default_location: '', default_loading_origin: '' },
        storageKey: 'hpp1_live_editor_{{ $isEdit ? "rev_" . $revision->id : "new" }}',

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

            this.liveDocNumber = this.previewDocNumber();

            this.$watch('form', () => {
                this.liveDocNumber = this.previewDocNumber();
                try {
                    localStorage.setItem(this.storageKey, JSON.stringify(this.form));
                    this.autosaveStatus = 'Tersimpan di browser';
                } catch (e) {}
            }, { deep: true });
        },

        romanMonth(monthNum) {
            const romans = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
            return romans[(Number(monthNum) || 1) - 1] || 'I';
        },

        previewDocNumber() {
            @if($isEdit)
                return @json($revision->document_number);
            @else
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
            @endif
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
                item_name: '',
                supplier_name: '',
                offer_date: '',
                price: 0,
                price_unit: '/ctn',
                qty_factor: 1,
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
            return price * factor;
        },

        logisticsTotal() {
            return this.form.logistics_items.reduce((sum, r) => sum + this.logisticsRowTotal(r), 0);
        },

        addMaterialRow() {
            const nextOpt = this.form.material_items.reduce((max, m) => Math.max(max, Number(m.option_number) || 0), 0) + 1;
            this.form.material_items.push({
                option_number: nextOpt,
                item_name: this.form.item_name || '',
                supplier_name: '',
                price: 0,
                unit: this.form.unit || 'sak',
                price_condition: '',
                so_destination: '',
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

        selectedMarketingAlternatives() {
            return this.form.alternatives.filter(a => Boolean(a.is_selected_for_final));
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
            return mat ? Math.max(0, Number(mat.price) || 0) : 0;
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

        orderedAllSigners() {
            const order = ['membuat', 'mengetahui', 'menyetujui'];
            let result = [];
            order.forEach(g => {
                result = result.concat(this.signersInGroup(g));
            });
            return result;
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
            this.prepareSubmit();
            this.$refs.mainForm.submit();
        },

        downloadLivePdf() {
            this.prepareSubmit();
            this.liveDocNumber = this.previewDocNumber();
            this.$nextTick(() => {
                this.$refs.livePdfForm.submit();
            });
        },

        prepareSubmit() {
            this.serializedPayload = JSON.stringify(this.form);
        },
    };
}
</script>
@endsection
