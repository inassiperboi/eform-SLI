@extends('layouts.app', ['breadcrumb' => 'Form Builder: ' . $formType->name])

@section('content')
<div class="space-y-6" x-data="{ addFieldModal: false, editFieldModal: false, editMetaModal: false, activeField: null }">

    <!-- Top Toolbar -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800 font-mono">
                    {{ $formType->code }} &bull; Versi {{ $formType->version }}
                </span>
                @if($formType->form_identifier)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-[#f7f5ef] text-[#007c36] border border-[#ded8cb] font-mono">
                        {{ $formType->form_identifier }}
                    </span>
                @endif
                <span class="text-xs text-slate-400 font-medium">{{ $formType->category }}</span>
                @if(!$formType->is_active)
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">Nonaktif</span>
                @endif
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">{{ $formType->name }}</h1>
            <p class="text-xs text-slate-500 mt-1">Atur tata letak, field input, validasi, dan pengelompokan section formulir.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.forms.index') }}" class="px-3.5 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
                &larr; Daftar Formulir
            </a>
            <button type="button" @click="editMetaModal = true" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-xs font-semibold rounded-xl">
                Pengaturan Formulir
            </button>
            <a href="{{ route('admin.workflows.edit', $formType->workflow->id ?? 1) }}" class="px-3.5 py-2 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-semibold rounded-xl">
                Atur Alur Approval &rarr;
            </a>
            <a href="{{ route('admin.pdf-templates.edit', $formType->id) }}" class="px-3.5 py-2 bg-purple-50 hover:bg-purple-100 text-purple-800 border border-purple-200 text-xs font-semibold rounded-xl">
                Template PDF &rarr;
            </a>
            <a href="{{ route('admin.forms.preview', $formType->id) }}" target="_blank" class="px-3.5 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold rounded-xl flex items-center space-x-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                <span>Live Preview</span>
            </a>
            <button @click="addFieldModal = true" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-md flex items-center space-x-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                <span>Tambah Field Baru</span>
            </button>
        </div>
    </div>

    <!-- Fields Canvas -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"></path></svg>
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Daftar Field Konfigurasi (Total: {{ $formType->fields->count() }})</h2>
            </div>
            <span class="text-xs text-slate-400">Diurutkan berdasarkan Order Index</span>
        </div>

        @if($formType->fields->isEmpty())
            <div class="p-12 text-center text-xs text-slate-400">
                <svg class="w-12 h-12 text-slate-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                <div class="text-sm font-semibold text-slate-700">Belum ada field pada formulir ini</div>
                <p class="mt-1">Klik tombol <b>Tambah Field Baru</b> di atas untuk mulai menyusun formulir.</p>
            </div>
        @else
            <div class="space-y-3">
                @foreach($formType->fields as $field)
                <div class="p-4 rounded-xl border border-slate-200 hover:border-blue-400 bg-slate-50/60 hover:bg-slate-50 transition flex items-center justify-between gap-4">
                    <div class="flex items-center space-x-3 min-w-0">
                        <span class="w-6 h-6 rounded-lg bg-slate-200 text-slate-600 flex items-center justify-center text-[11px] font-mono font-bold flex-shrink-0">
                            {{ $field->order_index }}
                        </span>
                        <div class="min-w-0">
                            <div class="flex items-center space-x-2">
                                <span class="font-bold text-slate-900 text-xs truncate">{{ $field->label }}</span>
                                <span class="px-2 py-0.5 rounded text-[9px] font-mono font-semibold bg-blue-100 text-blue-800">
                                    {{ $field->type }}
                                </span>
                                @if($field->is_required)
                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-rose-100 text-rose-700">Wajib</span>
                                @endif
                                @if($field->section_name)
                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-medium bg-slate-200 text-slate-700">Section: {{ $field->section_name }}</span>
                                @endif
                                @if($field->scope_division)
                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-medium bg-emerald-100 text-emerald-800">Scoped Divisi</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                                name: <code class="text-blue-700 font-semibold">{{ $field->name }}</code> &bull; Lebar: {{ $field->column_width }}
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center space-x-2 flex-shrink-0">
                        <form action="{{ route('admin.forms.fields.delete', $field->id) }}" method="POST" onsubmit="return confirm('Hapus field ini?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="p-1.5 text-slate-400 hover:text-rose-600 transition rounded-lg hover:bg-rose-50" title="Hapus Field">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                            </button>
                        </form>
                    </div>
                </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- MODAL: Tambah Field Baru (19 Field Types Support) -->
    <div x-show="addFieldModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" x-cloak>
        <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl space-y-4" @click.away="addFieldModal = false">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Tambah Field Baru</h3>
                <button @click="addFieldModal = false" class="text-slate-400 hover:text-slate-700 font-bold">&times;</button>
            </div>

            <form action="{{ route('admin.forms.fields.store', $formType->id) }}" method="POST" class="space-y-4 text-xs" x-data="{ selectedType: 'text' }">
                @csrf

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Tipe Field <span class="text-rose-500">*</span></label>
                        <select name="type" x-model="selectedType" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                            <optgroup label="Teks & Input Dasar">
                                <option value="text">1. Text Input</option>
                                <option value="textarea">2. Textarea (Teks Panjang)</option>
                                <option value="number">3. Number (Angka)</option>
                                <option value="currency">4. Currency (Mata Uang Rupiah)</option>
                            </optgroup>
                            <optgroup label="Tanggal & Waktu">
                                <option value="date">5. Date (Tanggal)</option>
                                <option value="date_range">6. Date Range (Rentang Tanggal)</option>
                                <option value="time">7. Time (Waktu/Jam)</option>
                            </optgroup>
                            <optgroup label="Pilihan & Opsi">
                                <option value="select">8. Dropdown (Select Option)</option>
                                <option value="radio">9. Radio Button</option>
                                <option value="checkbox">10. Checkbox (Tunggal)</option>
                                <option value="multiple_checkbox">11. Multiple Checkbox</option>
                            </optgroup>
                            <optgroup label="File & Berkas">
                                <option value="file">12. File Upload</option>
                                <option value="attachment">13. Attachment (Lampiran)</option>
                            </optgroup>
                            <optgroup label="Pemilih Struktur Organisasi">
                                <option value="employee_selector">14. Employee Selector (Pegawai)</option>
                                <option value="department_selector">15. Department Selector (Departemen)</option>
                                <option value="division_selector">16. Division Selector (Divisi)</option>
                            </optgroup>
                            <optgroup label="Struktur & Tabel Dinamis">
                                <option value="table_repeater">17. Table / Repeater (Daftar Baris Item)</option>
                                <option value="section">18. Section / Group Header</option>
                                <option value="hidden">19. Hidden Field</option>
                            </optgroup>
                        </select>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Lebar Kolom (Grid) <span class="text-rose-500">*</span></label>
                        <select name="column_width" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                            <option value="col-span-12">Penuh (12 Kolom / 1 Baris Penuh)</option>
                            <option value="col-span-6" selected>Setengah (6 Kolom / 2 Kolom per Baris)</option>
                            <option value="col-span-4">Sepertiga (4 Kolom / 3 Kolom per Baris)</option>
                            <option value="col-span-3">Seperempat (3 Kolom / 4 Kolom per Baris)</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Label Field <span class="text-rose-500">*</span></label>
                    <input type="text" name="label" required placeholder="Contoh: Estimasi Biaya, Keperluan, Lokasi Tujuan"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Nama Variabel / Key (Opsional)</label>
                        <input type="text" name="name" placeholder="Otomatis dari label jika kosong"
                               class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono text-[11px]">
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Nama Section / Pengelompokan</label>
                        <input type="text" name="section_name" placeholder="Contoh: Informasi Kebutuhan, Rincian Biaya"
                               class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Placeholder</label>
                        <input type="text" name="placeholder" placeholder="Contoh: Masukkan nilai..."
                               class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Default Value</label>
                        <input type="text" name="default_value" placeholder="Nilai bawaan jika ada"
                               class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                    </div>
                </div>

                <!-- Conditional options for select/radio/multiple_checkbox -->
                <div x-show="['select', 'radio', 'multiple_checkbox'].includes(selectedType)" class="space-y-1">
                    <label class="block font-semibold text-slate-700 mb-1">Daftar Pilihan (1 baris per opsi, atau format Label:Value)</label>
                    <textarea name="raw_options" rows="3" placeholder="Opsi A&#10;Opsi B&#10;Opsi C:value_c"
                              class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono text-[11px]"></textarea>
                </div>

                <!-- Conditional columns for table_repeater -->
                <div x-show="selectedType === 'table_repeater'" class="space-y-1">
                    <label class="block font-semibold text-slate-700 mb-1">Kolom Tabel Repeater (Format: nama_kolom|Label Kolom|tipe)</label>
                    <textarea name="repeater_columns_raw" rows="3" placeholder="nama_barang|Nama Barang|text&#10;jumlah|Jumlah|number&#10;satuan|Satuan|text&#10;harga|Estimasi Harga|currency"
                              class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono text-[11px]"></textarea>
                </div>

                <!-- Scoped Division setting for employee selector -->
                <div x-show="selectedType === 'employee_selector'" class="p-3 bg-blue-50 border border-blue-200 rounded-xl space-y-1">
                    <label class="flex items-center space-x-2 cursor-pointer">
                        <input type="checkbox" name="scope_division" value="1" checked class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span class="font-bold text-blue-900">Batasi Pemilihan Hanya pada Divisi Pengaju</span>
                    </label>
                    <p class="text-[10px] text-blue-700">Mencegah pegawai memilih user dari divisi lain melalui UI maupun request API.</p>
                </div>

                <div class="flex items-center space-x-4 pt-1">
                    <label class="flex items-center space-x-2 cursor-pointer">
                        <input type="checkbox" name="is_required" value="1" class="rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                        <span class="font-semibold text-slate-700">Field Wajib Diisi (Required)</span>
                    </label>
                </div>

                <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-200">
                    <button type="button" @click="addFieldModal = false" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs">
                        Tambahkan Field
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Pengaturan Metadata Formulir -->
    <div x-show="editMetaModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 overflow-y-auto">
        <div @click.away="editMetaModal = false" class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-sm font-bold text-slate-900">Pengaturan Identitas & Status Formulir</h3>
                <button @click="editMetaModal = false" class="text-slate-400 hover:text-slate-600 font-bold text-lg">&times;</button>
            </div>

            <form action="{{ route('admin.forms.update', $formType->id) }}" method="POST" class="space-y-3 text-xs">
                @csrf
                @method('PUT')

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nama Formulir <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" value="{{ $formType->name }}" required
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">ID Formulir Resmi</label>
                        <input type="text" name="form_identifier" value="{{ $formType->form_identifier }}" placeholder="FORM-NAMA-HC-001"
                               class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono uppercase">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Prefix Nomor Dokumen <span class="text-rose-500">*</span></label>
                        <input type="text" name="document_number_prefix" value="{{ $formType->document_number_prefix }}" required
                               class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono uppercase">
                    </div>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Kategori <span class="text-rose-500">*</span></label>
                    <input type="text" name="category" value="{{ $formType->category }}" required
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Deskripsi Formulir</label>
                    <textarea name="description" rows="2" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">{{ $formType->description }}</textarea>
                </div>

                <div>
                    <label class="flex items-center space-x-2 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" {{ $formType->is_active ? 'checked' : '' }} class="rounded border-slate-300 text-[#007c36]">
                        <span class="font-semibold text-slate-700">Formulir Aktif (Dapat diajukan pegawai)</span>
                    </label>
                </div>

                <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-200">
                    <button type="button" @click="editMetaModal = false" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 font-semibold rounded-xl">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
