@extends('layouts.app', ['breadcrumb' => 'Edit Layout PDF: ' . $formType->name])

@section('content')
<div class="max-w-5xl mx-auto space-y-6">

    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-purple-100 text-purple-800 font-mono">
                    {{ $formType->code }}
                </span>
                <span class="text-xs text-slate-400 font-medium">{{ $formType->name }}</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Konfigurasi Template PDF & Custom HTML/CSS</h1>
            <p class="text-xs text-slate-500 mt-1">Sesuaikan ukuran kertas, orientasi, margin, kop perusahaan, dan struktur cetak dokumen resmi.</p>
        </div>

        <div class="flex items-center space-x-2">
            <a href="{{ route('admin.pdf-templates.index') }}" class="px-3.5 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
                &larr; Kembali
            </a>
            <a href="{{ route('admin.pdf-templates.preview', $formType->id) }}" target="_blank"
               class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-md flex items-center space-x-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                <span>Uji Preview PDF</span>
            </a>
        </div>
    </div>

    <!-- Template Form -->
    <form action="{{ route('admin.pdf-templates.update', $formType->id) }}" method="POST" enctype="multipart/form-data" class="space-y-6">
        @csrf
        @method('PUT')

        <!-- SECTION 1: Page Layout, Size & Orientation -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
            <div class="flex items-center space-x-2 border-b border-slate-200 pb-3">
                <svg class="w-4 h-4 text-[#007c36]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Pengaturan Kertas & Orientasi Halaman</h2>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 text-xs">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Ukuran Kertas <span class="text-rose-500">*</span></label>
                    <select name="paper_size" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="A4" {{ $template->paper_size === 'A4' ? 'selected' : '' }}>A4 (Standar Resmi SLI)</option>
                        <option value="letter" {{ $template->paper_size === 'letter' ? 'selected' : '' }}>Letter</option>
                        <option value="legal" {{ $template->paper_size === 'legal' ? 'selected' : '' }}>Legal / F4</option>
                    </select>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Orientasi Halaman <span class="text-rose-500">*</span></label>
                    <select name="orientation" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="portrait" {{ $template->orientation === 'portrait' ? 'selected' : '' }}>Portrait (Vertikal)</option>
                        <option value="landscape" {{ $template->orientation === 'landscape' ? 'selected' : '' }}>Landscape (Horizontal)</option>
                    </select>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Margin Atas / Bawah (mm)</label>
                    <div class="grid grid-cols-2 gap-2">
                        <input type="number" name="margin_top" value="{{ old('margin_top', $template->margin_top) }}" min="0" max="50" class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg" placeholder="Top">
                        <input type="number" name="margin_bottom" value="{{ old('margin_bottom', $template->margin_bottom) }}" min="0" max="50" class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg" placeholder="Bottom">
                    </div>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Margin Kiri / Kanan (mm)</label>
                    <div class="grid grid-cols-2 gap-2">
                        <input type="number" name="margin_left" value="{{ old('margin_left', $template->margin_left) }}" min="0" max="50" class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg" placeholder="Left">
                        <input type="number" name="margin_right" value="{{ old('margin_right', $template->margin_right) }}" min="0" max="50" class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg" placeholder="Right">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 text-xs">
                <div>
                    <label class="flex items-center space-x-2 cursor-pointer">
                        <input type="checkbox" name="show_company_header" value="1" {{ $template->show_company_header ? 'checked' : '' }} class="rounded border-slate-300 text-[#007c36]">
                        <span class="font-semibold text-slate-700">Tampilkan Kop Surat Resmi PT Sarana Logistik Indonesia</span>
                    </label>
                </div>
                <div>
                    <label class="flex items-center space-x-2 cursor-pointer">
                        <input type="checkbox" name="show_approval_signatures" value="1" {{ $template->show_approval_signatures ? 'checked' : '' }} class="rounded border-slate-300 text-[#007c36]">
                        <span class="font-semibold text-slate-700">Sertakan Kolom Tanda Tangan & Verifikasi Elektronik</span>
                    </label>
                </div>
            </div>

            <div class="pt-2 text-xs">
                <label class="block font-semibold text-slate-700 mb-1">Teks Footer Dokumen</label>
                <input type="text" name="footer_text" value="{{ old('footer_text', $template->footer_text) }}"
                       placeholder="PT Sarana Logistik Indonesia - Dokumen Resmi Terverifikasi Sistem Elektronik"
                       class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-300 rounded-xl">
            </div>
        </div>

        <!-- SECTION 2: Dynamic Placeholders Reference Table -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-3">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Daftar Placeholder Data Dinamis</h2>
                <span class="text-[11px] text-slate-400">Gunakan tag ini di dalam template HTML kustom Anda</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 text-xs max-h-48 overflow-y-auto p-1 font-mono">
                @foreach($placeholders as $tag => $desc)
                    <div class="p-2 rounded-lg bg-slate-50 border border-slate-200">
                        <span class="font-bold text-blue-700 select-all">{{ $tag }}</span>
                        <div class="text-[10px] text-slate-500 font-sans mt-0.5">{{ $desc }}</div>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- SECTION 3: Custom HTML & CSS Code Editor -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Custom HTML & CSS Layout Template</h2>
                <span class="text-xs text-slate-400">Kosongkan jika ingin menggunakan tata letak default SLI standar</span>
            </div>

            <div class="space-y-4 text-xs">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1 font-mono">Custom HTML Template</label>
                    <textarea name="custom_html" rows="12" placeholder="Kosongkan untuk tata letak standar default..."
                              class="w-full px-3.5 py-2 font-mono text-[11px] bg-slate-900 text-emerald-400 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('custom_html', $template->custom_html) }}</textarea>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1 font-mono">Custom CSS Stylesheet</label>
                    <textarea name="custom_css" rows="6" placeholder="body { font-family: Arial; } ..."
                              class="w-full px-3.5 py-2 font-mono text-[11px] bg-slate-900 text-cyan-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('custom_css', $template->custom_css) }}</textarea>
                </div>
            </div>
        </div>

        <!-- Submit Button -->
        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex items-center justify-between">
            <span class="text-xs text-slate-500">Perubahan konfigurasi PDF akan otomatis diterapkan pada saat pengunduhan dokumen.</span>
            <button type="submit" class="px-6 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-md transition">
                Simpan Konfigurasi PDF
            </button>
        </div>
    </form>

</div>
@endsection
