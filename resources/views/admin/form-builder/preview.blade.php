@extends('layouts.app', ['breadcrumb' => 'Live Preview: ' . $formType->name])

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="p-4 rounded-xl bg-purple-50 border border-purple-200 text-purple-900 text-xs flex items-center justify-between">
        <div class="flex items-center space-x-2">
            <span class="w-2.5 h-2.5 rounded-full bg-purple-600 animate-pulse"></span>
            <span class="font-bold">MODE PREVIEW:</span>
            <span>Ini adalah tampilan simulasi formulir sebagaimana dilihat oleh pegawai saat melakukan pengisian.</span>
        </div>
        <a href="{{ route('admin.forms.builder', $formType->id) }}" class="px-3 py-1 bg-purple-600 text-white font-bold rounded-lg hover:bg-purple-700">
            &larr; Kembali ke Builder
        </a>
    </div>

    <!-- Render Form as Preview -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-6">
        <div class="border-b border-slate-200 pb-4">
            <div class="flex items-center space-x-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-100 text-blue-800 font-mono">
                    {{ $formType->code }} &bull; Preview
                </span>
                <span class="text-xs text-slate-400">{{ $formType->category }}</span>
            </div>
            <h1 class="text-xl font-bold text-slate-900 mt-1">{{ $formType->name }}</h1>
            <p class="text-xs text-slate-500 mt-1">{{ $formType->description }}</p>
        </div>

        <div class="grid grid-cols-12 gap-5 text-xs">
            @foreach($fields as $f)
                @php
                    $col = match($f->column_width) {
                        'col-span-12' => 'col-span-12',
                        'col-span-6' => 'col-span-12 sm:col-span-6',
                        'col-span-4' => 'col-span-12 sm:col-span-4',
                        'col-span-3' => 'col-span-12 sm:col-span-3',
                        default => 'col-span-12'
                    };
                @endphp

                <div class="{{ $col }} space-y-1">
                    <label class="block font-semibold text-slate-700">
                        {{ $f->label }}
                        @if($f->is_required) <span class="text-rose-500">*</span> @endif
                    </label>

                    @if($f->type === 'textarea')
                        <textarea rows="3" disabled class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-slate-400" placeholder="{{ $f->placeholder }}"></textarea>
                    @elseif($f->type === 'select')
                        <select disabled class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-slate-400">
                            <option>-- Pilih {{ $f->label }} --</option>
                        </select>
                    @elseif($f->type === 'date')
                        <input type="text" disabled class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-slate-400 font-mono" placeholder="{{ $f->placeholder ?: 'dd/mm/yyyy' }}">
                    @elseif($f->type === 'date_range')
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" disabled class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-slate-400 font-mono" placeholder="dd/mm/yyyy">
                            <input type="text" disabled class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-slate-400 font-mono" placeholder="dd/mm/yyyy">
                        </div>
                    @elseif($f->type === 'time')
                        <div class="relative flex items-center" data-time24-picker>
                            <input type="text" disabled class="w-full pl-3 pr-10 py-2 bg-slate-50 border border-slate-300 rounded-xl text-slate-400 font-mono" placeholder="HH:mm (24 jam)">
                            <span class="absolute right-3 text-[10px] font-semibold text-slate-400">24J</span>
                        </div>
                    @elseif($f->type === 'currency')
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">Rp</span>
                            <input type="text" disabled class="w-full pl-10 pr-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-slate-400 font-mono" placeholder="0,00">
                        </div>
                    @elseif($f->type === 'table_repeater')
                        @php
                            $previewCols = is_array($f->repeater_columns) && !empty($f->repeater_columns)
                                ? $f->repeater_columns
                                : [['name' => 'item', 'label' => 'Keterangan', 'type' => 'text']];
                            $hasCurrencyPreview = false;
                            foreach ($previewCols as $pc) {
                                if (($pc['type'] ?? '') === 'currency' || in_array($pc['name'] ?? '', ['nominal', 'biaya', 'subtotal'], true)) {
                                    $hasCurrencyPreview = true;
                                    break;
                                }
                            }
                        @endphp
                        <div class="border border-slate-200 rounded-xl overflow-hidden bg-slate-50/70">
                            <table class="w-full text-left text-[11px]">
                                <thead class="bg-[#f7f5ef] text-slate-600 font-bold border-b border-slate-200">
                                    <tr>
                                        <th class="py-1.5 px-2.5 w-8 text-center">#</th>
                                        @foreach($previewCols as $pc)
                                            <th class="py-1.5 px-2.5">{{ $pc['label'] ?? $pc['name'] }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td class="py-2 px-2.5 text-center text-slate-400">1</td>
                                        @foreach($previewCols as $pc)
                                            <td class="py-2 px-2.5 text-slate-400 font-mono">
                                                @if(($pc['type'] ?? '') === 'currency')
                                                    Rp 0,00
                                                @elseif(($pc['type'] ?? '') === 'date')
                                                    dd/mm/yyyy
                                                @elseif(($pc['type'] ?? '') === 'time')
                                                    HH:mm
                                                @else
                                                    ...
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                </tbody>
                                @if($hasCurrencyPreview)
                                    <tfoot class="bg-emerald-50/60 border-t border-emerald-200 text-[10px]">
                                        <tr>
                                            <td colspan="{{ count($previewCols) + 1 }}" class="py-1.5 px-2.5 text-right font-bold text-[#007c36]">
                                                Subtotal Otomatis: Rp 0,00 &bull; Terbilang: Nol Rupiah
                                            </td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    @else
                        <input type="text" disabled class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-slate-400" placeholder="{{ $f->placeholder }}">
                    @endif
                </div>
            @endforeach
        </div>
    </div>

</div>
@endsection
