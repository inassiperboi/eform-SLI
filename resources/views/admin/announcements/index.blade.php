@extends('layouts.app', ['breadcrumb' => 'Manajemen Pengumuman'])

@section('content')
<div class="space-y-6"
     x-data="{
         formModalOpen: false,
         isEdit: false,
         formAction: '{{ route('admin.announcements.store') }}',
         formTitle: '',
         formContent: '',
         formTargetScope: 'all',
         formDepartmentIds: [],
         formIsPopup: true,
         formIsActive: true,
         formStartDate: '',
         formEndDate: '',
         existingAttachmentName: '',
         removeAttachment: false,
         openCreateModal() {
             this.isEdit = false;
             this.formAction = '{{ route('admin.announcements.store') }}';
             this.formTitle = '';
             this.formContent = '';
             this.formTargetScope = 'all';
             this.formDepartmentIds = [];
             this.formIsPopup = true;
             this.formIsActive = true;
             this.formStartDate = '';
             this.formEndDate = '';
             this.existingAttachmentName = '';
             this.removeAttachment = false;
             this.formModalOpen = true;
         },
         openEditModal(item) {
             this.isEdit = true;
             this.formAction = item.update_url;
             this.formTitle = item.title || '';
             this.formContent = item.content || '';
             this.formTargetScope = item.target_scope || 'all';
             this.formDepartmentIds = (item.department_ids || []).map(String);
             this.formIsPopup = Boolean(item.is_popup);
             this.formIsActive = Boolean(item.is_active);
             this.formStartDate = item.start_date || '';
             this.formEndDate = item.end_date || '';
             this.existingAttachmentName = item.attachment_name || '';
             this.removeAttachment = false;
             this.formModalOpen = true;
         }
     }">

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-amber-100 text-amber-800">
                    Administrator Control
                </span>
                <span class="text-xs text-slate-400">Siaran &amp; Pop-up Informasi Pegawai</span>
            </div>
            <h1 class="text-xl font-black text-slate-900 mt-1">Manajemen Pengumuman</h1>
            <p class="text-xs text-slate-500 mt-1">
                Unggah gambar, dokumen, atau pesan pengumuman resmi yang muncul saat pegawai login (sebagai pop-up yang dapat disilang atau banner info) untuk seluruh pegawai maupun departemen tertentu.
            </p>
        </div>

        <button type="button" @click="openCreateModal()"
                class="px-5 py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-md transition flex items-center space-x-2 self-start sm:self-auto">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"></path>
            </svg>
            <span>Buat Pengumuman Baru</span>
        </button>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase block">Total Pengumuman</span>
            <span class="text-2xl font-black text-slate-900 mt-1 block">{{ $stats['total'] }}</span>
        </div>
        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase block">Sedang Aktif</span>
            <span class="text-2xl font-black text-[#007c36] mt-1 block">{{ $stats['active'] }}</span>
        </div>
        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase block">Mode Pop-up Login</span>
            <span class="text-2xl font-black text-blue-700 mt-1 block">{{ $stats['popup'] }}</span>
        </div>
        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase block">Target Dept Tertentu</span>
            <span class="text-2xl font-black text-amber-700 mt-1 block">{{ $stats['targeted'] }}</span>
        </div>
    </div>

    <!-- Search & Filter -->
    <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-xs">
        <form method="GET" action="{{ route('admin.announcements.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 text-xs">
            <div class="sm:col-span-6">
                <input type="text" name="search" value="{{ $search }}"
                       placeholder="Cari judul atau isi pengumuman..."
                       class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
            </div>
            <div class="sm:col-span-4">
                <select name="target_scope" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                    <option value="">-- Semua Target Penerima --</option>
                    <option value="all" {{ $scopeFilter === 'all' ? 'selected' : '' }}>Seluruh Pegawai</option>
                    <option value="departments" {{ $scopeFilter === 'departments' ? 'selected' : '' }}>Departemen Tertentu</option>
                </select>
            </div>
            <div class="sm:col-span-2 flex items-center space-x-2">
                <button type="submit" class="w-full py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold rounded-xl">
                    Filter
                </button>
                @if($search !== '' || $scopeFilter !== '')
                    <a href="{{ route('admin.announcements.index') }}" class="px-3 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-600 font-semibold rounded-xl">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Announcements Table -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                    <tr>
                        <th class="py-3.5 px-4">Judul &amp; Isi Pengumuman</th>
                        <th class="py-3.5 px-4">Lampiran / Media</th>
                        <th class="py-3.5 px-4">Target Penerima</th>
                        <th class="py-3.5 px-4">Mode Tampil</th>
                        <th class="py-3.5 px-4">Periode Aktif</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($announcements as $ann)
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="py-3 px-4 max-w-xs">
                                <div class="font-bold text-slate-900">{{ $ann->title }}</div>
                                @if($ann->content)
                                    <div class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">{{ $ann->content }}</div>
                                @endif
                                <div class="text-[10px] text-slate-400 mt-1">
                                    Dibuat: {{ $ann->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                                </div>
                            </td>
                            <td class="py-3 px-4">
                                @if($ann->attachment_path)
                                    @if($ann->isImageAttachment())
                                        <a href="{{ route('announcements.attachment', $ann->id) }}" target="_blank" class="inline-flex items-center space-x-2 group">
                                            <img src="{{ route('announcements.attachment', $ann->id) }}"
                                                 alt="{{ $ann->title }}"
                                                 class="w-12 h-12 rounded-lg object-cover border border-slate-200 shadow-2xs group-hover:opacity-90">
                                            <span class="text-[10px] font-semibold text-blue-700 group-hover:underline max-w-[110px] truncate">{{ $ann->attachment_name }}</span>
                                        </a>
                                    @else
                                        <a href="{{ route('announcements.attachment', ['announcement' => $ann->id, 'download' => 1]) }}"
                                           class="inline-flex items-center space-x-1.5 px-2.5 py-1 rounded-lg bg-purple-50 text-purple-800 border border-purple-200 text-[10px] font-bold hover:bg-purple-100">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                            <span class="max-w-[110px] truncate">{{ $ann->attachment_name }}</span>
                                        </a>
                                    @endif
                                @else
                                    <span class="text-[11px] text-slate-400 italic">Teks saja</span>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                @if($ann->target_scope === 'all')
                                    <span class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800 border border-blue-200">
                                        Seluruh Pegawai
                                    </span>
                                @else
                                    <div class="flex flex-wrap gap-1 max-w-[200px]">
                                        @foreach($ann->departments as $dept)
                                            <span class="inline-block px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                                {{ $dept->name }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                @if($ann->is_popup)
                                    <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-[#007c36] border border-emerald-200">
                                        Pop-up (Bisa Disilang)
                                    </span>
                                @else
                                    <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        Banner Info (Non Pop-up)
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px] text-slate-600 whitespace-nowrap">
                                @if($ann->start_date || $ann->end_date)
                                    {{ $ann->start_date ? $ann->start_date->format('d/m/Y') : 'Mulai' }}
                                    s/d
                                    {{ $ann->end_date ? $ann->end_date->format('d/m/Y') : 'Seterusnya' }}
                                @else
                                    <span class="text-slate-400 font-sans">Tanpa Batas Waktu</span>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $ann->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                    {{ $ann->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center space-x-2">
                                    <button type="button"
                                            @click="openEditModal({{ json_encode([
                                                'update_url' => route('admin.announcements.update', $ann->id),
                                                'title' => $ann->title,
                                                'content' => $ann->content,
                                                'target_scope' => $ann->target_scope,
                                                'department_ids' => $ann->departments->pluck('id')->all(),
                                                'is_popup' => $ann->is_popup,
                                                'is_active' => $ann->is_active,
                                                'start_date' => $ann->start_date?->format('Y-m-d') ?? '',
                                                'end_date' => $ann->end_date?->format('Y-m-d') ?? '',
                                                'attachment_name' => $ann->attachment_name ?? '',
                                            ]) }})"
                                            class="text-blue-600 hover:text-blue-800 font-bold">
                                        Edit
                                    </button>
                                    <form action="{{ route('admin.announcements.toggle', $ann->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="text-slate-400 hover:text-slate-700 text-[11px] underline">
                                            {{ $ann->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <form action="{{ route('admin.announcements.destroy', $ann->id) }}" method="POST" class="inline"
                                          onsubmit="return confirm('Yakin ingin menghapus pengumuman {{ addslashes($ann->title) }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:text-rose-800 text-[11px] font-bold">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-slate-400">
                                Belum ada pengumuman yang dibuat. Klik <strong>Buat Pengumuman Baru</strong> untuk menerbitkan pengumuman pertama.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($announcements->hasPages())
            <div class="px-4 py-3 border-t border-slate-200">
                {{ $announcements->links() }}
            </div>
        @endif
    </div>

    <!-- MODAL: Create / Edit Announcement -->
    <div x-show="formModalOpen"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs overflow-y-auto"
         x-cloak>
        <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-4 my-8"
             @click.away="formModalOpen = false">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-black text-slate-900" x-text="isEdit ? 'Edit Pengumuman' : 'Buat Pengumuman Baru'"></h3>
                <button type="button" @click="formModalOpen = false" class="text-slate-400 hover:text-slate-700 font-bold text-lg">&times;</button>
            </div>

            <form :action="formAction" method="POST" enctype="multipart/form-data" class="space-y-4 text-xs">
                @csrf
                <template x-if="isEdit">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Judul Pengumuman <span class="text-rose-500">*</span></label>
                    <input type="text" name="title" x-model="formTitle" required
                           placeholder="Contoh: Pemberitahuan Libur Nasional / Perubahan Kebijakan Kantor"
                           class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Isi Pesan Pengumuman</label>
                    <textarea name="content" rows="4" x-model="formContent"
                              placeholder="Tuliskan isi pengumuman secara jelas (opsional bila mengunggah gambar/poster)..."
                              class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#007c36]"></textarea>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Upload Gambar / Poster / Dokumen Pengumuman (Opsional)</label>
                    <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx"
                           class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-[#007c36] hover:file:bg-emerald-100">
                    <span class="text-[10px] text-slate-400 block mt-1">Format: JPG, PNG, WEBP, GIF, PDF, DOC, DOCX (Maks. 5MB). Gambar akan tampil langsung pada pop-up saat pegawai login.</span>

                    <div x-show="isEdit && existingAttachmentName" class="mt-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between">
                        <span class="text-[11px] text-slate-700">Lampiran saat ini: <strong x-text="existingAttachmentName"></strong></span>
                        <label class="inline-flex items-center space-x-1.5 text-rose-600 cursor-pointer">
                            <input type="checkbox" name="remove_attachment" value="1" x-model="removeAttachment" class="rounded border-slate-300 text-rose-600">
                            <span class="text-[11px] font-semibold">Hapus lampiran</span>
                        </label>
                    </div>
                </div>

                <!-- Target Penerima -->
                <div class="pt-2 border-t border-slate-100 space-y-2">
                    <label class="block font-semibold text-slate-700">Target Penerima Pengumuman <span class="text-rose-500">*</span></label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="flex items-center space-x-2 p-3 rounded-xl border cursor-pointer transition"
                               :class="formTargetScope === 'all' ? 'border-[#007c36] bg-emerald-50/50' : 'border-slate-200 hover:bg-slate-50'">
                            <input type="radio" name="target_scope" value="all" x-model="formTargetScope" class="text-[#007c36] focus:ring-[#007c36]">
                            <div>
                                <span class="font-bold text-slate-900 block">Seluruh Pegawai</span>
                                <span class="text-[10px] text-slate-500">Tampil kepada seluruh akun pegawai aktif</span>
                            </div>
                        </label>
                        <label class="flex items-center space-x-2 p-3 rounded-xl border cursor-pointer transition"
                               :class="formTargetScope === 'departments' ? 'border-[#007c36] bg-emerald-50/50' : 'border-slate-200 hover:bg-slate-50'">
                            <input type="radio" name="target_scope" value="departments" x-model="formTargetScope" class="text-[#007c36] focus:ring-[#007c36]">
                            <div>
                                <span class="font-bold text-slate-900 block">Departemen Tertentu</span>
                                <span class="text-[10px] text-slate-500">Hanya pegawai di departemen yang dipilih</span>
                            </div>
                        </label>
                    </div>

                    <div x-show="formTargetScope === 'departments'" class="p-3 bg-slate-50 border border-slate-200 rounded-xl space-y-2">
                        <label class="block text-[11px] font-bold text-slate-700">Pilih Departemen Tujuan:</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-44 overflow-y-auto pr-1">
                            @foreach($departments as $dept)
                                <label class="flex items-center space-x-2 p-2 rounded-lg bg-white border border-slate-200 hover:border-[#007c36] cursor-pointer">
                                    <input type="checkbox" name="department_ids[]" value="{{ $dept->id }}"
                                           x-model="formDepartmentIds"
                                           class="rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                                    <div class="min-w-0">
                                        <span class="font-semibold text-slate-800 block truncate">{{ $dept->name }}</span>
                                        <span class="text-[10px] text-slate-400 block truncate">{{ $dept->division?->name ?? '' }}</span>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- Jadwal & Mode Tampil -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Tanggal Mulai Tampil (Opsional)</label>
                        <input type="date" name="start_date" x-model="formStartDate"
                               class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Tanggal Berakhir (Opsional)</label>
                        <input type="date" name="end_date" x-model="formEndDate"
                               class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl font-mono">
                    </div>
                </div>

                <div class="space-y-2 pt-1">
                    <label class="flex items-start space-x-2.5 p-2.5 rounded-xl border border-blue-200 bg-blue-50/40 cursor-pointer">
                        <input type="checkbox" name="is_popup" value="1" x-model="formIsPopup"
                               class="mt-0.5 rounded border-slate-300 text-[#007c36] focus:ring-[#007c36]">
                        <div>
                            <span class="font-bold text-slate-900 block">Tampilkan sebagai Pop-up Saat Login (Opsional)</span>
                            <span class="text-[10px] text-slate-500 block">Jika dicentang, muncul berupa pop-up layar penuh dengan tombol silang (&times;). Jika tidak dicentang, tampil sebagai banner informasi di atas halaman.</span>
                        </div>
                    </label>

                    <label class="flex items-center space-x-2 cursor-pointer px-1">
                        <input type="checkbox" name="is_active" value="1" x-model="formIsActive"
                               class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-600">
                        <span class="font-bold text-slate-800">Aktifkan Pengumuman Sekarang</span>
                    </label>
                </div>

                <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-200">
                    <button type="button" @click="formModalOpen = false"
                            class="px-4 py-2 bg-[#f7f5ef] hover:bg-slate-200 text-slate-700 font-semibold rounded-xl transition">
                        Batal
                    </button>
                    <button type="submit"
                            class="px-5 py-2 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-xs transition">
                        <span x-text="isEdit ? 'Simpan Perubahan' : 'Terbitkan Pengumuman'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
