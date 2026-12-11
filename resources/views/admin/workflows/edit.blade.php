@extends('layouts.app', ['breadcrumb' => 'Konfigurasi Alur: ' . $workflow->formType->name])

@section('content')
<div class="space-y-6" x-data="{ addStepModal: false }">

    <!-- Top Toolbar -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-100 text-amber-800 font-mono">
                    {{ $workflow->formType->code }}
                </span>
                <span class="text-xs text-slate-400 font-medium">{{ $workflow->formType->name }}</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">{{ $workflow->name }}</h1>
            <p class="text-xs text-slate-500 mt-1">Konfigurasi tahapan persetujuan sekuensial. Approval berjalan secara ketat dari tahap 1 hingga tahap akhir.</p>
        </div>

        <div class="flex items-center space-x-2">
            <a href="{{ route('admin.workflows.index') }}" class="px-3.5 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl">
                &larr; Daftar Alur
            </a>
            <button @click="addStepModal = true" class="px-4 py-2 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-bold rounded-xl shadow-md flex items-center space-x-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                <span>Tambah Tahapan Baru</span>
            </button>
        </div>
    </div>

    <!-- Steps Sequence Card -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-xs space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">Urutan Tahapan Approval Sekuensial</h2>
            <span class="text-xs text-slate-400">Total: {{ $workflow->steps->count() }} Tahapan</span>
        </div>

        @if($workflow->steps->isEmpty())
            <div class="p-12 text-center text-xs text-slate-400">
                Belum ada tahapan yang dikonfigurasi. Klik "Tambah Tahapan Baru" di atas.
            </div>
        @else
            <div class="space-y-4">
                @foreach($workflow->steps as $step)
                <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-slate-50 transition flex items-center justify-between gap-4">
                    <div class="flex items-center space-x-4">
                        <div class="w-8 h-8 rounded-xl bg-blue-100 text-blue-800 flex items-center justify-center font-bold text-sm shadow-inner flex-shrink-0">
                            {{ $step->step_order }}
                        </div>
                        <div>
                            <div class="flex items-center space-x-2">
                                <span class="font-bold text-slate-900 text-sm">{{ $step->step_name }}</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold 
                                    @if($step->approver_type === 'gm_division') bg-blue-100 text-blue-800
                                    @elseif($step->approver_type === 'hcm_final') bg-purple-100 text-purple-800
                                    @elseif($step->approver_type === 'department_manager') bg-amber-100 text-amber-800
                                    @else bg-slate-200 text-slate-700 @endif">
                                    {{ match($step->approver_type) {
                                        'gm_division' => 'Otomatis GM Divisi Pengaju',
                                        'hcm_final' => 'Otomatis Human Capital Manager (Final)',
                                        'finance_manager' => 'Otomatis Finance Manager (FAT)',
                                        'bod_final' => 'Otomatis BOD / Direksi (Final)',
                                        'bod_fprd_conditional' => 'Kondisional BOD (Non-Project / Realisasi > Pengajuan)',
                                        'department_manager' => 'Otomatis Manager Departemen',
                                        'specific_position' => 'Jabatan Tertentu: ' . ($step->position?->name ?? '-'),
                                        'specific_user' => 'User Tertentu: ' . ($step->user?->name ?? '-'),
                                        default => $step->approver_type
                                    } }}
                                </span>
                                @if($step->is_mandatory)
                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-rose-100 text-rose-700">Wajib</span>
                                @else
                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-medium bg-[#f7f5ef] text-slate-600">Opsional</span>
                                @endif
                            </div>

                            <p class="text-xs text-slate-500 mt-1">
                                @if($step->approver_type === 'gm_division')
                                    Sistem mengambil <strong>Approval Level 2</strong> sesuai konfigurasi masing-masing pegawai di menu Master Pegawai &amp; User (GM Divisi / BOD / Pejabat Opsional, atau dilewati jika tidak dipilih).
                                @elseif($step->approver_type === 'hcm_final')
                                    Approval akhir. Sistem mengambil <strong>Approval Level 3</strong> sesuai konfigurasi pegawai di menu Master Pegawai &amp; User (bawaan Human Capital Manager, atau dilewati jika diset opsional).
                                @elseif($step->approver_type === 'finance_manager')
                                    Sistem mencari Finance / FAT Manager aktif (Nicole Christia Verena).
                                @elseif($step->approver_type === 'bod_final')
                                    Approval akhir oleh Dewan Direksi (BOD).
                                @elseif($step->approver_type === 'bod_fprd_conditional')
                                    Otomatis aktif apabila Kategori Biaya adalah Non Project (Overhead) atau nominal Realisasi lebih besar daripada Pengajuan.
                                @elseif($step->approver_type === 'department_manager')
                                    Sistem mencari Manager aktif pada departemen pengaju.
                                @else
                                    Diverifikasi oleh: {{ $step->position?->name ?? $step->user?->name ?? '-' }}
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center space-x-2 flex-shrink-0">
                        <form action="{{ route('admin.workflows.steps.delete', $step->id) }}" method="POST" onsubmit="return confirm('Hapus tahapan ini?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="p-1.5 text-slate-400 hover:text-rose-600 transition rounded-lg hover:bg-rose-50" title="Hapus Tahap">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                            </button>
                        </form>
                    </div>
                </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- MODAL: Tambah Step Baru -->
    <div x-show="addStepModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" x-cloak>
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4" @click.away="addStepModal = false">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Tambah Tahapan Persetujuan</h3>
                <button @click="addStepModal = false" class="text-slate-400 hover:text-slate-700 font-bold">&times;</button>
            </div>

            <form action="{{ route('admin.workflows.steps.store', $workflow->id) }}" method="POST" class="space-y-4 text-xs" x-data="{ approverType: 'gm_division' }">
                @csrf

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Nama Tahapan <span class="text-rose-500">*</span></label>
                    <input type="text" name="step_name" required placeholder="Contoh: Persetujuan General Manager Divisi"
                           class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Metode Penentuan Pejabat Verifier <span class="text-rose-500">*</span></label>
                    <select name="approver_type" x-model="approverType" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        <option value="replacement_employee">1. Dinamis: Pegawai Pengganti yang Dipilih di Formulir (Handover Cuti)</option>
                        <option value="gm_division">2. Otomatis: General Manager Divisi Pengaju (GM)</option>
                        <option value="hcm_final">3. Otomatis: Human Capital Manager (Final Approval Wajib)</option>
                        <option value="department_manager">4. Otomatis: Manager Departemen Pengaju</option>
                        <option value="finance_manager">5. Otomatis: Finance / FAT Manager</option>
                        <option value="bod_final">6. Otomatis: BOD / Direksi (Final Approval)</option>
                        <option value="bod_fprd_conditional">7. Kondisional: BOD (Non-Project / Realisasi &gt; Pengajuan)</option>
                        <option value="specific_position">8. Berdasarkan Jabatan & Divisi Tertentu</option>
                        <option value="specific_user">9. Pejabat Tertentu (Spesifik User)</option>
                    </select>
                </div>

                <!-- Conditional: specific_position -->
                <div x-show="approverType === 'specific_position'" class="grid grid-cols-2 gap-3 p-3 bg-slate-50 border border-slate-200 rounded-xl">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Pilih Jabatan</label>
                        <select name="position_id" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg">
                            <option value="">-- Pilih Jabatan --</option>
                            @foreach($positions as $pos)
                                <option value="{{ $pos->id }}">{{ $pos->name }} (Level {{ $pos->level }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Pilih Divisi (Opsional)</label>
                        <select name="division_id" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg">
                            <option value="">-- Sama dengan Pengaju --</option>
                            @foreach($divisions as $div)
                                <option value="{{ $div->id }}">{{ $div->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Conditional: specific_user -->
                <div x-show="approverType === 'specific_user'" class="p-3 bg-slate-50 border border-slate-200 rounded-xl">
                    <label class="block font-semibold text-slate-700 mb-1">Pilih User Spesifik</label>
                    <select name="user_id" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-lg">
                        <option value="">-- Pilih User --</option>
                        @foreach($users as $u)
                            <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->employee_id }}) - {{ $u->position?->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center space-x-2 pt-1">
                    <label class="flex items-center space-x-2 cursor-pointer">
                        <input type="checkbox" name="is_mandatory" value="1" checked class="rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                        <span class="font-semibold text-slate-700">Tahapan Wajib (Mandatory)</span>
                    </label>
                </div>

                <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-200">
                    <button type="button" @click="addStepModal = false" class="px-4 py-2 bg-[#f7f5ef] text-slate-700 font-semibold rounded-xl">
                        Batal
                    </button>
                    <button type="submit" class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs">
                        Tambahkan ke Alur
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
