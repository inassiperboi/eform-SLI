@extends('layouts.app', ['breadcrumb' => ($submission ? 'Edit Draft: ' : 'Pengisian Formulir: ') . $formType->name])

@section('content')
<div class="max-w-5xl mx-auto space-y-6">

    <!-- Header & Instructions -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-blue-100 text-blue-800 border border-blue-200">
                    {{ $formType->code }} &bull; Versi {{ $formType->version }}
                </span>
                <span class="text-xs text-slate-400 font-medium">{{ $formType->category }}</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">{{ $formType->name }}</h1>
            <p class="text-xs text-slate-500 mt-1">{{ $formType->description ?: 'Isi formulir dengan data yang valid dan dapat dipertanggungjawabkan.' }}</p>
        </div>

        <div class="flex items-center space-x-2">
            <a href="{{ route('submissions.create') }}" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition">
                &larr; Ganti Formulir
            </a>
        </div>
    </div>

    <form action="{{ route('forms.submit', $formType->id) }}" method="POST" enctype="multipart/form-data" id="dynamicForm" class="space-y-6">
        @csrf
        @if($submission)
            <input type="hidden" name="submission_id" value="{{ $submission->id }}">
        @endif

        <!-- SECTION 1: Submitter Identity (Read-only snapshot from logged in user) -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs">
            <div class="flex items-center space-x-2 border-b border-slate-200 pb-3 mb-4">
                <svg class="w-4 h-4 text-[#0f2b48]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Identitas Pengaju (Otomatis dari Akun Login)</h2>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 text-xs">
                <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl">
                    <span class="text-[10px] text-slate-400 uppercase font-semibold block">Nama Pegawai</span>
                    <span class="font-bold text-slate-800 text-sm">{{ $user->name }}</span>
                </div>
                <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl">
                    <span class="text-[10px] text-slate-400 uppercase font-semibold block">NIP / ID Karyawan</span>
                    <span class="font-bold text-slate-800 font-mono">{{ $user->employee_id ?? 'SLI-EMP-' . $user->id }}</span>
                </div>
                <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl">
                    <span class="text-[10px] text-slate-400 uppercase font-semibold block">Divisi & Departemen</span>
                    <span class="font-bold text-slate-800 truncate block">{{ $user->division?->name ?? '-' }}</span>
                    <span class="text-[10px] text-slate-500 truncate block">{{ $user->department?->name ?? 'Semua Departemen' }}</span>
                </div>
                <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl">
                    <span class="text-[10px] text-slate-400 uppercase font-semibold block">Jabatan Pengaju</span>
                    <span class="font-bold text-blue-700 block">{{ $user->position?->name ?? 'Staff' }}</span>
                </div>
            </div>

            <div class="mt-4">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Judul / Perihal Ringkas Pengajuan <span class="text-rose-500">*</span></label>
                <input type="text" name="submission_title" required
                       value="{{ old('submission_title', $submission?->title ?? ($formType->name . ' - ' . date('d/m/Y'))) }}"
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]"
                       placeholder="Contoh: Permintaan ATK Gudang Triwulan I">
            </div>
        </div>

        <!-- SECTION 2: Dynamic Form Fields -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-6">
            <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
                <svg class="w-4 h-4 text-[#0f2b48]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Isian Formulir Dinamis</h2>
            </div>

            @php
                $currentSection = null;
            @endphp

            <div class="grid grid-cols-12 gap-5">
                @foreach($fields as $field)
                    <!-- Section Header if changed -->
                    @if($field->section_name && $field->section_name !== $currentSection)
                        @php $currentSection = $field->section_name; @endphp
                        <div class="col-span-12 pt-3 border-t border-slate-200 first:border-t-0 first:pt-0">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-[#0f2b48] flex items-center space-x-2">
                                <span class="w-1.5 h-3 bg-[#0f2b48] rounded-full"></span>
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
                    <div class="{{ $widthClass }} space-y-1">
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
                                <input type="text" name="{{ $field->name }}" 
                                       value="{{ $fieldVal }}" 
                                       placeholder="{{ $field->placeholder }}" 
                                       {{ $field->is_required ? 'required' : '' }}
                                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                                @break

                            @case('textarea')
                                <textarea name="{{ $field->name }}" rows="3"
                                          placeholder="{{ $field->placeholder }}"
                                          {{ $field->is_required ? 'required' : '' }}
                                          class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">{{ $fieldVal }}</textarea>
                                @break

                            @case('number')
                                <input type="number" name="{{ $field->name }}" 
                                       id="field_{{ $field->name }}"
                                       value="{{ $fieldVal }}" 
                                       placeholder="{{ $field->placeholder }}" 
                                       {{ $field->is_required ? 'required' : '' }}
                                       @if($field->name === 'jumlah_hari') readonly @endif
                                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48] @if($field->name === 'jumlah_hari') bg-blue-50/60 font-bold text-[#0f2b48] border-blue-200 cursor-not-allowed @endif">
                                @if($field->name === 'jumlah_hari')
                                    <div class="flex items-center space-x-1.5 mt-1 text-[11px] text-blue-700 bg-blue-50/70 px-2 py-1 rounded-lg border border-blue-200">
                                        <svg class="w-3.5 h-3.5 flex-shrink-0 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                        <span><strong>Otomatis Terhitung:</strong> Jumlah hari cuti dihitung otomatis dari rentang Tanggal Mulai s/d Tanggal Selesai (inklusif).</span>
                                    </div>
                                @endif
                                @break

                            @case('currency')
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">Rp</span>
                                    <input type="number" name="{{ $field->name }}" 
                                           id="field_{{ $field->name }}"
                                           value="{{ $fieldVal }}" 
                                           placeholder="{{ $field->placeholder ?: '0' }}" 
                                           {{ $field->is_required ? 'required' : '' }}
                                           class="w-full pl-10 pr-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                                </div>
                                @break

                            @case('date')
                                <input type="date" name="{{ $field->name }}" 
                                       id="field_{{ $field->name }}"
                                       value="{{ $fieldVal }}" 
                                       {{ $field->is_required ? 'required' : '' }}
                                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                                @break

                            @case('date_range')
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <span class="text-[10px] text-slate-400 block">Mulai</span>
                                        <input type="date" name="{{ $field->name }}[start]" 
                                               value="{{ is_array($fieldVal) ? ($fieldVal['start'] ?? '') : '' }}" 
                                               {{ $field->is_required ? 'required' : '' }}
                                               class="w-full px-3 py-1.5 text-xs bg-slate-50 border border-slate-300 rounded-lg">
                                    </div>
                                    <div>
                                        <span class="text-[10px] text-slate-400 block">Selesai</span>
                                        <input type="date" name="{{ $field->name }}[end]" 
                                               value="{{ is_array($fieldVal) ? ($fieldVal['end'] ?? '') : '' }}" 
                                               {{ $field->is_required ? 'required' : '' }}
                                               class="w-full px-3 py-1.5 text-xs bg-slate-50 border border-slate-300 rounded-lg">
                                    </div>
                                </div>
                                @break

                            @case('time')
                                <input type="time" name="{{ $field->name }}" 
                                       value="{{ $fieldVal }}" 
                                       {{ $field->is_required ? 'required' : '' }}
                                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                                @break

                            @case('select')
                                <select name="{{ $field->name }}" 
                                        {{ $field->is_required ? 'required' : '' }}
                                        class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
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
                                                       class="text-[#0f2b48] focus:ring-[#0f2b48]">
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
                                               class="rounded border-slate-300 text-[#0f2b48] focus:ring-[#0f2b48]">
                                        <span>{{ $field->placeholder ?: 'Ya, saya menyetujui pernyataan ini' }}</span>
                                    </label>
                                </div>
                                @break

                            @case('multiple_checkbox')
                                <div class="space-y-1.5 pt-1">
                                    @php $checkedVals = is_array($fieldVal) ? $fieldVal : []; @endphp
                                    @if(is_array($field->options))
                                        @foreach($field->options as $opt)
                                            @php $val = $opt['value'] ?? $opt['label']; @endphp
                                            <label class="flex items-center space-x-2 text-xs text-slate-700 cursor-pointer">
                                                <input type="checkbox" name="{{ $field->name }}[]" value="{{ $val }}"
                                                       {{ in_array($val, $checkedVals) ? 'checked' : '' }}
                                                       class="rounded border-slate-300 text-[#0f2b48] focus:ring-[#0f2b48]">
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
                                        class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
                                    <option value="">-- Pilih Pegawai --</option>
                                    @foreach($divisionEmployees as $emp)
                                        <option value="{{ $emp->id }}" {{ $fieldVal == $emp->id ? 'selected' : '' }}>
                                            {{ $emp->name }} ({{ $emp->employee_id }}) - {{ $emp->position?->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @if($field->name === 'pegawai_pengganti')
                                    <div class="flex items-start space-x-1.5 mt-1.5 text-[11px] text-amber-800 bg-amber-50 p-2 rounded-lg border border-amber-200">
                                        <svg class="w-4 h-4 flex-shrink-0 text-amber-600 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                        <span><strong>Alur Persetujuan Handover:</strong> Pegawai pengganti yang dipilih wajib memeriksa dan menandatangani/menyetujui serah terima tugas (Tahap 1) terlebih dahulu sebelum diteruskan ke General Manager.</span>
                                    </div>
                                @else
                                    <span class="text-[10px] text-blue-600">Terbatas pada pegawai dalam divisi Anda: {{ $user->division?->name }}</span>
                                @endif
                                @break

                            @case('department_selector')
                                <select name="{{ $field->name }}" 
                                        {{ $field->is_required ? 'required' : '' }}
                                        class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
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
                                        class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0f2b48]">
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
                                    
                                    $initialRows = is_array($fieldVal) && !empty($fieldVal) ? $fieldVal : [[]];
                                @endphp

                                <div x-data="{
                                    rows: {{ json_encode($initialRows) }},
                                    addRow() {
                                        this.rows.push({});
                                    },
                                    removeRow(index) {
                                        if (this.rows.length > 1) {
                                            this.rows.splice(index, 1);
                                        }
                                    }
                                }" class="space-y-3">
                                    <div class="border border-slate-200 rounded-xl overflow-hidden shadow-xs">
                                        <table class="w-full text-left text-xs">
                                            <thead class="bg-slate-100 text-slate-700 font-bold border-b border-slate-200">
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
                                                            <td class="py-2 px-3">
                                                                <input type="{{ $col['type'] ?? 'text' }}"
                                                                       :name=\"'{{ $field->name }}[' + rIndex + '][{{ $col['name'] }}]'\"
                                                                       x-model=\"row.{{ $col['name'] }}\"
                                                                       class="w-full px-2.5 py-1.5 text-xs bg-slate-50 border border-slate-300 rounded-lg focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0f2b48]"
                                                                       placeholder="{{ $col['label'] }}">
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
                                        </table>
                                    </div>

                                    <button type="button" @click="addRow()" class="px-3 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-semibold rounded-lg border border-blue-200 flex items-center space-x-1 transition">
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
        </div>

        <!-- SECTION 3: Action Buttons (Draft / Submit) -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500">
                <span class="font-semibold text-slate-700">Catatan Pengajuan:</span> Draft dapat diedit dan dihapus kapan saja. Pengajuan yang disubmit akan langsung masuk ke antrean approval berjenjang.
            </div>

            <div class="flex items-center space-x-3 w-full sm:w-auto">
                <button type="submit" name="action" value="draft"
                        class="flex-1 sm:flex-none px-5 py-2.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold rounded-xl text-xs shadow-xs transition">
                    Simpan sebagai Draft
                </button>

                <button type="submit" name="action" value="submit"
                        onclick="return confirm('Apakah Anda yakin data formulir sudah lengkap dan siap diajukan untuk proses approval?');"
                        class="flex-1 sm:flex-none px-6 py-2.5 bg-[#0f2b48] hover:bg-[#1a3c63] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center justify-center space-x-1.5">
                    <span>Submit Pengajuan</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                </button>
            </div>
        </div>
    </form>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tglMulai = document.querySelector('input[name="tanggal_mulai"]');
    const tglSelesai = document.querySelector('input[name="tanggal_selesai"]');
    const jmlHari = document.querySelector('input[name="jumlah_hari"]');

    function updateCalculatedDays() {
        if (!tglMulai || !tglSelesai || !jmlHari) return;
        const startVal = tglMulai.value;
        const endVal = tglSelesai.value;

        if (startVal && endVal) {
            const startDate = new Date(startVal + 'T00:00:00');
            const endDate = new Date(endVal + 'T00:00:00');

            if (endDate >= startDate) {
                const diffTime = endDate - startDate;
                const diffDays = Math.round(diffTime / (1000 * 60 * 60 * 24)) + 1; // Inclusive count
                jmlHari.value = diffDays;
            } else {
                jmlHari.value = 0;
            }
        }
    }

    if (tglMulai && tglSelesai && jmlHari) {
        tglMulai.addEventListener('change', updateCalculatedDays);
        tglSelesai.addEventListener('change', updateCalculatedDays);
        tglMulai.addEventListener('input', updateCalculatedDays);
        tglSelesai.addEventListener('input', updateCalculatedDays);

        // Calculate initially if dates are pre-filled
        updateCalculatedDays();
    }
});
</script>
@endsection
