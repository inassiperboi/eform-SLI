@extends('layouts.app', ['breadcrumb' => 'Pengaturan Sistem'])

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Pengaturan Sistem SLI DMS</h1>
            <p class="text-xs text-slate-500 mt-1">Konfigurasi parameter global perusahaan dan metode penentuan pejabat verifier.</p>
        </div>
    </div>

    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs">
        <form action="{{ route('admin.settings.update') }}" method="POST" class="space-y-4 text-xs">
            @csrf

            @foreach($settings as $setting)
            <div>
                <label class="block font-semibold text-slate-700 mb-1">
                    {{ ucwords(str_replace('_', ' ', $setting->key)) }}
                </label>
                <input type="text" name="{{ $setting->key }}" value="{{ old($setting->key, $setting->value) }}"
                       class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                @if($setting->description)
                    <p class="text-[10px] text-slate-400 mt-0.5">{{ $setting->description }}</p>
                @endif
            </div>
            @endforeach

            <div class="pt-4 border-t border-slate-100 flex items-center justify-end">
                <button type="submit" class="px-6 py-2.5 bg-[#0f2b48] hover:bg-[#1a3c63] text-white font-bold rounded-xl shadow-md transition">
                    Simpan Pengaturan
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
