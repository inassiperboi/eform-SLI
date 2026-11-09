@extends('layouts.app', ['breadcrumb' => 'Master Alur Persetujuan Bertingkat'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-amber-100 text-amber-800">
                    Sequential Approval Engine
                </span>
                <span class="text-xs text-slate-400">Position & Structure Based</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Alur Persetujuan Dokumen (Approval Workflows)</h1>
            <p class="text-xs text-slate-500 mt-1">Konfigurasikan tahapan persetujuan sekuensial. GM ditentukan otomatis dari divisi pengaju, dan HCM menjadi approval akhir wajib.</p>
        </div>
    </div>

    @if($formTypesWithoutWorkflow->isNotEmpty())
    <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center space-x-3">
            <svg class="w-5 h-5 text-amber-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            <div>
                <span class="font-bold">Formulir Baru Belum Memiliki Workflow Khusus:</span>
                <span class="text-slate-600 ml-1">Terdapat {{ $formTypesWithoutWorkflow->count() }} formulir yang belum dikonfigurasi alur khususnya (saat ini menggunakan default SLI: GM -> HCM).</span>
            </div>
        </div>

        <form action="{{ route('admin.workflows.create') }}" method="POST" class="flex items-center space-x-2">
            @csrf
            <select name="form_type_id" required class="px-3 py-1.5 bg-white border border-amber-300 rounded-lg text-xs">
                @foreach($formTypesWithoutWorkflow as $fw)
                    <option value="{{ $fw->id }}">{{ $fw->name }} ({{ $fw->code }})</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-lg shadow-xs">
                Inisialisasi Workflow
            </button>
        </form>
    </div>
    @endif

    <!-- Workflows List Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach($workflows as $wf)
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs hover:border-[#0f2b48] hover:shadow-md transition flex flex-col justify-between group">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-slate-100 text-slate-700 font-mono">
                        {{ $wf->formType->code }}
                    </span>
                    <span class="text-xs font-semibold {{ $wf->is_active ? 'text-emerald-600' : 'text-slate-400' }}">
                        {{ $wf->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>

                <h3 class="text-base font-bold text-slate-900 group-hover:text-[#0f2b48] transition">{{ $wf->name }}</h3>
                <div class="text-[11px] text-blue-600 font-semibold mt-0.5">{{ $wf->formType->name }}</div>
                <p class="text-xs text-slate-500 mt-2 line-clamp-2 leading-relaxed">
                    {{ $wf->description ?: 'Alur persetujuan resmi dokumen internal.' }}
                </p>

                <!-- Step Previews -->
                <div class="mt-4 pt-3 border-t border-slate-100 space-y-2 text-xs">
                    <span class="text-[10px] font-bold uppercase text-slate-400 tracking-wider block">Urutan Tahapan Approval (Sekuensial):</span>
                    @foreach($wf->steps as $s)
                    <div class="flex items-center space-x-2 text-[11px] text-slate-700">
                        <span class="w-4 h-4 rounded-full bg-blue-100 text-blue-800 flex items-center justify-center font-bold text-[9px] flex-shrink-0">
                            {{ $s->step_order }}
                        </span>
                        <span class="font-semibold truncate">{{ $s->step_name }}</span>
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between">
                <span class="text-xs text-slate-400">Total: {{ $wf->steps->count() }} Tahapan</span>
                <a href="{{ route('admin.workflows.edit', $wf->id) }}" 
                   class="px-4 py-1.5 bg-[#0f2b48] hover:bg-[#1a3c63] text-white text-xs font-bold rounded-xl shadow-xs transition">
                    Konfigurasi Tahap &rarr;
                </a>
            </div>
        </div>
        @endforeach
    </div>

</div>
@endsection
