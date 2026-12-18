<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $revision->document_number }} - FORM HPP 1</title>
    <style>
        @page {
            margin: 10mm 11mm 12mm 11mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 8.2px;
            color: #111827;
            line-height: 1.3;
            margin: 0;
            padding: 0;
        }
        .watermark {
            position: fixed;
            top: 42%;
            left: 22%;
            transform: rotate(-24deg);
            font-size: 46px;
            font-weight: bold;
            color: rgba(180, 83, 9, 0.12);
            letter-spacing: 6px;
            z-index: -1;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-box {
            border: 1px solid #374151;
            margin-bottom: 6px;
        }
        .header-box td {
            border: 1px solid #374151;
            padding: 5px 8px;
            vertical-align: middle;
        }
        .doc-title {
            font-size: 16px;
            font-weight: bold;
            text-align: center;
            letter-spacing: 0.6px;
            color: #064e3b;
        }
        .doc-subtitle {
            font-size: 8px;
            text-align: center;
            color: #4b5563;
            margin-top: 2px;
        }
        .info-grid {
            margin-bottom: 6px;
        }
        .info-grid td {
            padding: 2px 6px;
            vertical-align: top;
        }
        .info-label {
            width: 135px;
            font-weight: bold;
            color: #1f2937;
        }
        .info-value-highlight {
            background-color: #fef3c7;
            font-weight: bold;
        }
        .rev-banner {
            border: 1px solid #1f2937;
            background-color: #fff1f2;
            color: #991b1b;
            font-weight: bold;
            padding: 6px 8px;
            font-size: 8.5px;
            text-align: center;
        }
        .section-bar {
            background-color: #a7f3d0;
            border: 1px solid #1f2937;
            font-weight: bold;
            padding: 3px 6px;
            font-size: 8.5px;
            margin-top: 6px;
        }
        .sub-meta {
            font-weight: bold;
            margin: 4px 0 3px 0;
            font-size: 8.5px;
        }
        .data-table {
            border: 1px solid #1f2937;
            margin-bottom: 7px;
            page-break-inside: auto;
        }
        .data-table thead {
            display: table-header-group;
        }
        .data-table tr {
            page-break-inside: avoid;
        }
        .data-table th {
            background-color: #f3f4f6;
            border: 1px solid #1f2937;
            padding: 4px 5px;
            font-weight: bold;
            text-align: center;
            font-size: 8px;
        }
        .data-table td {
            border: 1px solid #374151;
            padding: 3.5px 5px;
            vertical-align: middle;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .font-bold { font-weight: bold; }
        .bg-summary {
            background-color: #ecfdf5;
            font-weight: bold;
        }
        .alt-section-title {
            font-size: 9.5px;
            font-weight: bold;
            margin: 8px 0 4px 0;
            color: #064e3b;
        }
        .alt-card {
            border: 1.2px solid #111827;
            margin-bottom: 6px;
            page-break-inside: avoid;
        }
        .alt-card td {
            padding: 3px 6px;
            border: 1px solid #374151;
        }
        .alt-head {
            background-color: #f3f4f6;
            font-weight: bold;
        }
        .alt-body-blue {
            background-color: #bae6fd;
        }
        .alt-summary-blue {
            background-color: #e0f2fe;
        }
        .alt-mode-badge {
            display: inline-block;
            padding: 1px 4px;
            border-radius: 3px;
            font-size: 6.5px;
            font-weight: bold;
            margin-left: 4px;
        }
        .alt-rec-badge {
            background-color: #e0f2fe;
            color: #0369a1;
            font-weight: bold;
            text-align: center;
            font-size: 7px;
        }
        .alt-cond-badge {
            background-color: #e9d5ff;
            font-weight: bold;
            text-align: center;
        }
        .alt-so-badge {
            background-color: #86efac;
            font-weight: bold;
            text-align: center;
        }
        .notes-box {
            border: 1px solid #111827;
            margin-top: 8px;
            page-break-inside: avoid;
        }
        .notes-box td {
            padding: 6px 8px;
            vertical-align: top;
        }
        .validity-bar {
            border: 1px solid #111827;
            border-top: none;
            background-color: #fef08a;
            padding: 4px 8px;
            font-weight: bold;
            page-break-inside: avoid;
        }
        .validity-warn {
            background-color: #86efac;
            border-top: 1px solid #111827;
            padding: 3px 8px;
            font-weight: bold;
        }
        .sig-wrapper {
            margin-top: 10px;
            page-break-inside: avoid;
        }
        .sig-table {
            border: 1px solid #111827;
        }
        .sig-table th {
            border: 1px solid #111827;
            background-color: #f3f4f6;
            padding: 4px 5px;
            font-weight: bold;
            text-align: center;
        }
        .sig-table td {
            border: 1px solid #111827;
            padding: 4px 5px;
            text-align: center;
            vertical-align: bottom;
        }
        .sig-space {
            height: 54px;
            vertical-align: middle !important;
        }
        .sig-img {
            max-height: 44px;
            max-width: 110px;
            object-fit: contain;
        }
        .sig-placeholder {
            font-size: 7px;
            color: #6b7280;
            font-style: italic;
        }
        .sig-approved-stamp {
            font-size: 7px;
            color: #065f46;
            font-weight: bold;
        }
    </style>
</head>
<body>
    @if($isDraftOrPreview)
        <div class="watermark">{{ strtoupper($revision->status) }}</div>
    @endif

    <!-- Header -->
    <table class="header-box">
        <tr>
            <td style="width: 24%;">
                @if($logoBase64)
                    <img src="{{ $logoBase64 }}" style="height: 36px; width: auto;" alt="PT Sarana Logistik Indonesia">
                @else
                    <div class="font-bold" style="font-size: 10px;">PT SARANA LOGISTIK INDONESIA</div>
                @endif
            </td>
            <td style="width: 48%;">
                <div class="doc-title">FORM HPP 1</div>
                <div class="doc-subtitle">HARGA POKOK PENJUALAN 1 &mdash; DIVISI BISNIS</div>
            </td>
            <td style="width: 28%; font-size: 8px;">
                <div><strong>NO. HPP 1 :</strong> {{ $revision->document_number }}</div>
                <div><strong>TANGGAL :</strong> {{ $revision->document_date?->translatedFormat('d F Y') }}</div>
                <div><strong>STATUS :</strong> {{ $revision->status }} (Rev. {{ $revision->revision_number }})</div>
            </td>
        </tr>
    </table>

    <!-- Project / Customer Info + Revision Summary -->
    <table class="info-grid">
        <tr>
            <td style="width: 65%; padding: 0;">
                <table>
                    <tr>
                        <td class="info-label">Nama Customer</td>
                        <td class="info-value-highlight">: {{ $revision->customer_name }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Nama Proyek</td>
                        <td class="info-value-highlight">: {{ $revision->project_name }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Lokasi Proyek</td>
                        <td>: {{ $revision->project_location ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Nama Barang &amp; QTY</td>
                        <td>: {{ $revision->item_name }}@if($revision->quantity !== null) ({{ number_format((float) $revision->quantity, 0, ',', '.') }} {{ $revision->unit }})@endif</td>
                    </tr>
                    <tr>
                        <td class="info-label">Catatan</td>
                        <td>: {{ $revision->header_note ?: '-' }}</td>
                    </tr>
                </table>
            </td>
            <td style="width: 35%; vertical-align: middle;">
                <div class="rev-banner">
                    REV.{{ $revision->revision_number }} : {{ $revision->revision_summary ?: 'Dokumen Harga Pokok Penjualan 1' }}
                </div>
            </td>
        </tr>
    </table>

    <!-- Section A: Logistik -->
    @php
        $roundupDigits = (int) ($revision->roundup_digits ?? 0);
        $totalDec = max(0, min(4, $roundupDigits));
        $fmtHppNum = static function (float $val, int $maxDec = 2): string {
            $rounded = round($val, $maxDec);
            $intVal = round($rounded, 0);
            if ($maxDec <= 0 || abs($rounded - $intVal) < 0.00001) {
                return number_format($rounded, 0, ',', '.');
            }
            $formatted = number_format($rounded, $maxDec, ',', '.');
            $formatted = rtrim($formatted, '0');
            return rtrim($formatted, ',');
        };
    @endphp
    <div class="section-bar">{{ $revision->logistics_section_label ?: 'OPSI 1' }}</div>
    <div class="sub-meta">
        A. LOGISTIK
        @if($revision->loading_origin)
            &nbsp;&nbsp;&mdash;&nbsp;&nbsp;Asal Pemuatan : {{ $revision->loading_origin }}
        @endif
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 17%;">Nama Item</th>
                <th style="width: 4%;">op.</th>
                <th style="width: 10%;">Nama Supplier</th>
                <th style="width: 10%;">Bulan Penawaran</th>
                <th style="width: 15%;">Harga Vendor</th>
                <th style="width: 13%;">HPP 1</th>
                <th style="width: 10%;">Kondisi Harga</th>
                <th style="width: 10%;">Inc. PPN/PPH</th>
                <th style="width: 11%;">Ket. Tambahan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($revision->logisticsItems as $item)
                <tr>
                    <td>{{ $item->item_name }}</td>
                    <td class="text-center">{{ $item->option_number }}</td>
                    <td class="text-center">{{ $item->supplier_name ?: '-' }}</td>
                    <td class="text-center">{{ $item->offer_month ?: ($item->offer_date?->translatedFormat('F Y') ?: '-') }}</td>
                    <td class="text-right">
                        {{ $fmtHppNum((float) $item->price, 2) }} /{{ $item->price_unit }}
                        @if((float) $item->qty_factor !== 1.0 || (float) ($item->conversion_quantity ?: 1) !== 1.0)
                            <div style="font-size: 6.8px; color: #4b5563;">
                                (&times; {{ $fmtHppNum((float) $item->qty_factor, 4) }}
                                @if((float) ($item->conversion_quantity ?: 1) !== 1.0)
                                    &divide; {{ $fmtHppNum((float) $item->conversion_quantity, 4) }}
                                @endif
                                )
                            </div>
                        @endif
                    </td>
                    <td class="text-right font-bold">
                        {{ $fmtHppNum((float) $item->hpp1_amount, 2) }}
                        <span style="font-size: 6.8px; font-weight: normal; color: #374151;">/{{ $item->hpp1_unit ?: ($revision->unit ?: 'sak') }}</span>
                    </td>
                    <td class="text-center">{{ $item->price_condition ?: '-' }}</td>
                    <td class="text-center">{{ $item->tax_inclusion ?: '-' }}</td>
                    <td>{{ $item->additional_note ?: '' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center" style="color: #6b7280;">Belum ada item logistik.</td>
                </tr>
            @endforelse
            <tr class="bg-summary">
                <td colspan="5" class="text-right">HPP 1 LOGISTIK (Total)</td>
                <td class="text-right">{{ $fmtHppNum((float) $logisticsTotal, 2) }}</td>
                <td colspan="3"></td>
            </tr>
            @foreach($revision->shippingConditions as $cond)
                @php
                    $condPerUnitVal = (float) $cond->logistics_hpp1_per_unit;
                    $condPerUnitCeiled = $totalDec > 0 ? round($condPerUnitVal, $totalDec) : ceil(round($condPerUnitVal, 6));
                @endphp
                <tr>
                    <td colspan="5" class="text-right font-bold">
                        HPP 1 LOGISTIK ({{ $cond->formula_label }}) &divide; {{ $fmtHppNum((float) $cond->unit_divisor, 4) }} {{ $cond->unit_label }}
                    </td>
                    <td class="text-right font-bold">{{ $fmtHppNum((float) $condPerUnitCeiled, max(2, $totalDec)) }}</td>
                    <td colspan="2" class="font-bold">{{ $cond->name }}</td>
                    <td style="font-size: 7.2px;">Subtotal: {{ $fmtHppNum((float) $cond->logistics_subtotal, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Section B: Data Barang / Material -->
    <div class="sub-meta">{{ $revision->material_section_title ?: 'B. DATA BARANG / MATERIAL' }}</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 19%;">Nama Item</th>
                <th style="width: 4%;">op.</th>
                <th style="width: 11%;">Supplier</th>
                <th style="width: 13%;">Harga Vendor</th>
                <th style="width: 8%;">Satuan Vendor</th>
                <th style="width: 11%;">Kondisi Harga</th>
                <th style="width: 11%;">SO Tujuan</th>
                <th style="width: 9%;">Satuan HPP 1</th>
                <th style="width: 14%;">Catatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($revision->materialItems as $mat)
                <tr>
                    <td>{{ $mat->item_name }}</td>
                    <td class="text-center font-bold">{{ $mat->option_number }}</td>
                    <td class="text-center">{{ $mat->supplier_name ?: '-' }}</td>
                    <td class="text-right font-bold">
                        {{ number_format((float) $mat->price, 2, ',', '.') }}
                        @if((float) ($mat->hpp1_price ?? $mat->price) !== (float) $mat->price)
                            <div style="font-size: 6.8px; color: #065f46;">HPP1: {{ number_format((float) $mat->hpp1_price, 2, ',', '.') }}</div>
                        @endif
                    </td>
                    <td class="text-center">/{{ $mat->unit }}</td>
                    <td class="text-center">{{ $mat->price_condition ?: '-' }}</td>
                    <td class="text-center">{{ $mat->so_destination ?: '-' }}</td>
                    <td class="text-center font-bold">/{{ $mat->hpp1_unit ?: $mat->unit }}</td>
                    <td>{{ $mat->note ?: '' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center" style="color: #6b7280;">Belum ada item material.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- Section C: Perhitungan HPP 1 (Satu Tampilan Biru Sinkron dengan Web) -->
    @if($revision->shippingAlternatives->isNotEmpty())
        <div class="alt-section-title">Rincian Perhitungan HPP 1</div>
        @foreach($revision->shippingAlternatives as $altIdx => $alt)
            @php
                $matAddPct = (float) ($alt->material_additional_cost_percent ?? $alt->additional_cost_percent);
                $logAddPct = (float) ($alt->logistics_additional_cost_percent ?? $alt->additional_cost_percent);
                $hasSplitPct = abs($matAddPct - $logAddPct) > 0.0001;
                $costLabel = $revision->additional_cost_label ?: 'Biaya Tambahan';
                $isManualMode = (bool) ($alt->is_manual_composition ?? false);
                $matBasePrice = (float) $alt->material_unit_price;
                $logBasePrice = (float) $alt->logistics_unit_price;
                $matAddAmt = $alt->material_additional_cost_amount !== null
                    ? (float) $alt->material_additional_cost_amount
                    : round($matBasePrice * ($matAddPct / 100), 4);
                $logAddAmt = $alt->logistics_additional_cost_amount !== null
                    ? (float) $alt->logistics_additional_cost_amount
                    : round($logBasePrice * ($logAddPct / 100), 4);
                $roundUpPdf = static function (float $val, int $digits): float|int {
                    $clamped = max(-4, min(4, $digits));
                    if ($clamped === 0) {
                        return (int) ceil(round($val, 6));
                    }
                    $factor = 10 ** $clamped;
                    $scaled = round($val * $factor, 6);
                    $ceiled = ceil($scaled) / $factor;
                    return $clamped < 0 ? (int) round($ceiled) : round($ceiled, $clamped);
                };
                $roundupDigits = (int) ($revision->roundup_digits ?? 0);
                $matFinalPrice = $roundUpPdf(round($matBasePrice + $matAddAmt, 6), $roundupDigits);
                $logFinalPrice = $roundUpPdf(round($logBasePrice + $logAddAmt, 6), $roundupDigits);
                $finalSubtotal = $matFinalPrice + $logFinalPrice;
            @endphp
            <table class="alt-card">
                <tr class="alt-head">
                    <td style="width: 28%;">
                        HPP 1 (#{{ $altIdx + 1 }})
                        <span class="alt-mode-badge" style="background-color: {{ $isManualMode ? '#0284c7' : '#e2e8f0' }}; color: {{ $isManualMode ? '#ffffff' : '#334155' }};">
                            {{ $isManualMode ? 'Manual/Campuran' : 'Auto' }}
                        </span>
                    </td>
                    <td style="width: 22%;">
                        {{ $alt->material_option_number ? ('Op.' . $alt->material_option_number . ' - ' . $alt->material_name) : ($alt->material_name ?: 'Input Manual') }}
                    </td>
                    <td style="width: 50%; padding: 0;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <tr>
                                <td style="width: 62%; border: none; border-right: 1px solid #374151;" class="alt-cond-badge">{{ $alt->shipping_condition_name ?: '-' }}</td>
                                <td style="width: 38%; border: none;" class="alt-so-badge">{{ $alt->so_destination ?: '-' }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr class="alt-body-blue">
                    <td>
                        <div class="font-bold">{{ $alt->material_name }}</div>
                        @if($matAddPct > 0)
                            <div style="font-size: 6.5px; color: #475569;">Dasar: {{ $fmtHppNum($matBasePrice, 2) }} + {{ $fmtHppNum($matAddPct, 2) }}% ({{ $fmtHppNum($matAddAmt, 2) }})</div>
                        @endif
                    </td>
                    <td class="text-right font-bold">{{ $fmtHppNum($matFinalPrice, $totalDec) }} /{{ $alt->unit }}</td>
                    <td rowspan="5" class="alt-summary-blue" style="vertical-align: middle; font-size: 7.8px;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <tr>
                                <td style="border: none; padding: 1px 0; font-weight: bold;">Subtotal HPP 1</td>
                                <td style="border: none; padding: 1px 0; text-align: right; font-weight: bold;">Rp {{ $fmtHppNum($finalSubtotal, $totalDec) }}</td>
                            </tr>
                            <tr>
                                <td style="border: none; padding: 2px 0 0 0; font-weight: bold;">
                                    @if($hasSplitPct)
                                        {{ $costLabel }} Semen ({{ $fmtHppNum($matAddPct, 2) }}%) &amp; Logistik ({{ $fmtHppNum($logAddPct, 2) }}%)
                                    @else
                                        {{ $costLabel }} ({{ $fmtHppNum((float) $alt->additional_cost_percent, 2) }}%)
                                    @endif
                                </td>
                                <td style="border: none; padding: 2px 0 0 0; text-align: right; font-weight: bold;">Rp {{ $fmtHppNum((float) $alt->additional_cost_amount, 2) }}</td>
                            </tr>
                        </table>
                        <div style="font-size: 6.8px; font-style: italic; color: #64748b;">(Barang + Logistik)</div>
                        @if($alt->marketing_note)
                            <div style="margin-top: 4px; color: #1e293b;">Catatan: {{ $alt->marketing_note }}</div>
                        @endif
                    </td>
                </tr>
                <tr class="alt-body-blue">
                    <td>
                        <div class="font-bold">Biaya Logistik</div>
                        @if(!empty($alt->shipping_condition_name) && $alt->shipping_condition_name !== '-')
                            <div style="font-size: 6.8px; color: #4b5563;">{{ $alt->shipping_condition_name }}</div>
                        @endif
                        @if($logAddPct > 0)
                            <div style="font-size: 6.5px; color: #475569;">Dasar: {{ $fmtHppNum($logBasePrice, 2) }} + {{ $fmtHppNum($logAddPct, 2) }}% ({{ $fmtHppNum($logAddAmt, 2) }})</div>
                        @endif
                    </td>
                    <td class="text-right font-bold">{{ $fmtHppNum($logFinalPrice, $totalDec) }} /{{ $alt->unit }}</td>
                </tr>
                <tr class="alt-body-blue">
                    <td class="font-bold">Subtotal HPP 1</td>
                    <td class="text-right font-bold">{{ $fmtHppNum($finalSubtotal, $totalDec) }} /{{ $alt->unit }}</td>
                </tr>
                <tr class="alt-body-blue">
                    <td>{{ $costLabel }} ({{ $fmtHppNum((float) $alt->additional_cost_percent, 2) }}%)</td>
                    <td class="text-right">{{ $fmtHppNum((float) $alt->additional_cost_amount, 2) }} /{{ $alt->unit }}</td>
                </tr>
                <tr class="alt-body-blue">
                    <td>
                        <div class="font-bold" style="font-size: 9px;">TOTAL HPP 1</div>
                        <div style="font-size: 6.8px; color: #374151;">{{ $alt->tax_note }}</div>
                    </td>
                    <td class="text-right font-bold" style="font-size: 10.5px; color: #0c4a6e;">
                        Rp {{ $fmtHppNum((float) $alt->total_hpp1, $totalDec) }} /{{ $alt->unit }}
                    </td>
                </tr>
            </table>
        @endforeach
    @endif

    <!-- Notes & Validity -->
    <table class="notes-box">
        <tr>
            <td style="width: 18%; font-weight: bold;">NOTES :</td>
            <td style="width: 82%;">
                @forelse($revision->documentNotes as $note)
                    <div>* {!! \App\Models\HppDocumentNote::sanitizeRichHtml($note->content) !!}</div>
                @empty
                    <div>- Tidak ada catatan tambahan -</div>
                @endforelse
            </td>
        </tr>
    </table>
    <div class="validity-bar">
        * HPP1 ini berlaku mulai {{ $revision->valid_from?->translatedFormat('d F Y') ?? '-' }}
        &nbsp;&nbsp;|&nbsp;&nbsp;
        * Valid sampai {{ $revision->valid_until?->translatedFormat('d F Y') ?? '-' }}
    </div>
    @if($revision->validity_note)
        <div class="validity-warn">{{ $revision->validity_note }}</div>
    @endif

    <!-- Dynamic 3-Group Signature Block -->
    <div class="sig-wrapper">
        @php
            $membuat = $signersByGroup['membuat'];
            $mengetahui = $signersByGroup['mengetahui'];
            $menyetujui = $signersByGroup['menyetujui'];

            $membuatColspan = max(1, $membuat->count());
            $mengetahuiColspan = max(1, $mengetahui->count());
            $menyetujuiColspan = max(1, $menyetujui->count());
            $allColumns = collect()
                ->merge($membuat->isNotEmpty() ? $membuat : [null])
                ->merge($mengetahui->isNotEmpty() ? $mengetahui : [null])
                ->merge($menyetujui->isNotEmpty() ? $menyetujui : [null]);
        @endphp
        <table class="sig-table">
            <thead>
                <tr>
                    <th colspan="{{ $membuatColspan }}">Membuat</th>
                    <th colspan="{{ $mengetahuiColspan }}">Mengetahui</th>
                    <th colspan="{{ $menyetujuiColspan }}">Menyetujui</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    @foreach($allColumns as $signer)
                        <td class="sig-space">
                            @if($signer === null)
                                <span class="sig-placeholder">Belum ditentukan</span>
                            @elseif($signer->status === 'approved')
                                @if($signer->signature_data && str_starts_with($signer->signature_data, 'data:image/'))
                                    <img src="{{ $signer->signature_data }}" class="sig-img" alt="TTD {{ $signer->name }}">
                                @else
                                    <div class="sig-approved-stamp">[DITANDATANGANI DIGITAL]</div>
                                @endif
                                <div style="font-size: 6.5px; color: #065f46; margin-top: 2px;">
                                    Disetujui: {{ $signer->signed_at?->format('d/m/Y H:i') }} WIB
                                </div>
                            @elseif($signer->status === 'rejected')
                                <span style="font-size: 7px; color: #b91c1c; font-weight: bold;">DITOLAK</span>
                            @elseif($signer->status === 'revision_requested')
                                <span style="font-size: 7px; color: #b45309; font-weight: bold;">MINTA REVISI</span>
                            @else
                                <span class="sig-placeholder">[Menunggu Tanda Tangan]</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
                <tr>
                    @foreach($allColumns as $signer)
                        <td class="font-bold">{{ $signer?->name ?? '-' }}</td>
                    @endforeach
                </tr>
                <tr>
                    @foreach($allColumns as $signer)
                        <td style="font-size: 7.5px; color: #374151;">{{ $signer?->position ?? '-' }}</td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    </div>
</body>
</html>
