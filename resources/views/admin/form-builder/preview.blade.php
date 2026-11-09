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
                    @elseif($f->type === 'currency')
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">Rp</span>
                            <input type="text" disabled class="w-full pl-10 pr-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-slate-400" placeholder="0">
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
