@extends('layouts.app', ['breadcrumb' => 'Preview V' . $version->version_number])

@section('content')
<div class="max-w-5xl mx-auto space-y-6 text-xs">
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('hpp.versions.index', $document->id) }}" class="font-semibold text-slate-500 hover:text-slate-900">&larr; Riwayat Versi</a>
                <span class="px-2.5 py-0.5 rounded-full bg-slate-900 text-white font-mono font-bold">V{{ $version->version_number }} (Read-Only)</span>
            </div>
            <h1 class="text-lg font-black text-slate-900 mt-1">{{ $snapshot['project_name'] ?? '-' }} &mdash; {{ $snapshot['customer_name'] ?? '-' }}</h1>
            <p class="text-[11px] text-slate-500 mt-0.5">
                Disimpan pada {{ $version->created_at?->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i:s') }} WIB oleh <strong>{{ $version->user_name }}</strong>
            </p>
        </div>

        @if((int) $version->version_number !== (int) $document->current_version_number && $document->currentRevision?->isEditable() && $document->canBeEditedBy(auth()->user()))
            <form method="POST" action="{{ route('hpp.versions.restore', [$document->id, $version->id]) }}"
                  onsubmit="return confirm('Pulihkan versi V{{ $version->version_number }} menjadi versi aktif baru?');">
                @csrf
                <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-xl">
                    Pulihkan V{{ $version->version_number }}
                </button>
            </form>
        @endif
    </div>

    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="p-3 bg-slate-50 rounded-xl border border-slate-200"><span class="text-[10px] text-slate-400 uppercase block">Customer</span><strong>{{ $snapshot['customer_name'] ?? '-' }}</strong></div>
            <div class="p-3 bg-slate-50 rounded-xl border border-slate-200"><span class="text-[10px] text-slate-400 uppercase block">Proyek</span><strong>{{ $snapshot['project_name'] ?? '-' }} ({{ $snapshot['project_location'] ?? '-' }})</strong></div>
            <div class="p-3 bg-slate-50 rounded-xl border border-slate-200"><span class="text-[10px] text-slate-400 uppercase block">Barang &amp; QTY</span><strong>{{ $snapshot['item_name'] ?? '-' }} ({{ $snapshot['quantity'] ?? '-' }} {{ $snapshot['unit'] ?? '' }})</strong></div>
        </div>

        <h2 class="font-bold text-slate-800 pt-2">A. Logistik</h2>
        <div class="overflow-x-auto border border-slate-200 rounded-xl">
            <table class="w-full text-left">
                <thead class="bg-slate-50 border-b border-slate-200 text-[10px] uppercase">
                    <tr><th class="p-2">Op</th><th class="p-2">Item</th><th class="p-2">Supplier</th><th class="p-2">Bulan</th><th class="p-2 text-right">Vendor</th><th class="p-2 text-right">HPP 1</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($snapshot['logistics_items'] ?? [] as $row)
                        <tr>
                            <td class="p-2">{{ $row['option_number'] ?? '-' }}</td>
                            <td class="p-2 font-semibold">{{ $row['item_name'] ?? '-' }}</td>
                            <td class="p-2">{{ $row['supplier_name'] ?? '-' }}</td>
                            <td class="p-2">{{ $row['offer_month'] ?? '-' }}</td>
                            <td class="p-2 text-right font-mono">Rp {{ number_format((float) ($row['price'] ?? 0), 0, ',', '.') }} /{{ $row['price_unit'] ?? '' }}</td>
                            <td class="p-2 text-right font-mono font-bold">Rp {{ number_format((float) ($row['hpp1_amount'] ?? 0), 0, ',', '.') }} /{{ $row['hpp1_unit'] ?? '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-4 text-center text-slate-400">Kosong</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h2 class="font-bold text-slate-800 pt-2">B. Material &amp; Alternatif HPP 1</h2>
        <div class="overflow-x-auto border border-slate-200 rounded-xl">
            <table class="w-full text-left">
                <thead class="bg-slate-50 border-b border-slate-200 text-[10px] uppercase">
                    <tr><th class="p-2">Material</th><th class="p-2">Kondisi Pengiriman</th><th class="p-2">SO Tujuan</th><th class="p-2 text-right">Total HPP 1</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($snapshot['alternatives'] ?? [] as $alt)
                        <tr>
                            <td class="p-2 font-semibold">{{ $alt['material_name'] ?? '-' }}</td>
                            <td class="p-2">{{ $alt['shipping_condition_name'] ?? '-' }}</td>
                            <td class="p-2">{{ $alt['so_destination'] ?? '-' }}</td>
                            <td class="p-2 text-right font-mono font-bold">Rp {{ number_format((float) ($alt['total_hpp1'] ?? 0), 0, ',', '.') }} /{{ $alt['unit'] ?? '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-4 text-center text-slate-400">Kosong</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
