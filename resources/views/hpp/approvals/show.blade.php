@extends('layouts.app', ['breadcrumb' => 'Penandatanganan FORM HPP 1'])

@section('content')
<div x-data="hppSignerPad()" x-init="initPad()" class="space-y-6">
    <!-- Top Header -->
    <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-xs flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('hpp.approvals.inbox') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800">&larr; Inbox Persetujuan</a>
                <span class="font-mono font-bold text-xs px-2.5 py-0.5 rounded-full bg-slate-900 text-white">{{ $revision->document_number }}</span>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">{{ $revision->status }}</span>
            </div>
            <h1 class="text-lg font-bold text-slate-900 mt-1">Pemeriksaan &amp; Tanda Tangan Digital: {{ $revision->project_name }}</h1>
            <p class="text-xs text-slate-500">Tinjau isi dokumen PDF terlebih dahulu sebelum menyetujui, menolak, atau meminta revisi.</p>
        </div>
        @if($document->isFinalCompleted() || $revision->status === \App\Models\HppDocument::STATUS_APPROVED)
            <a href="{{ route('hpp.pdf.download', [$document->id, 'revision_id' => $revision->id]) }}" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold rounded-xl">
                Download PDF
            </a>
        @endif
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
        <!-- PDF Document Viewer -->
        <div class="xl:col-span-8 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 bg-slate-900 text-white text-xs font-bold flex items-center justify-between">
                <span>Pratinjau Dokumen Resmi ({{ $revision->document_number }})</span>
                <span class="text-slate-300">Mode Persetujuan: {{ $revision->approval_mode === 'parallel' ? 'Paralel' : 'Berurutan' }}</span>
            </div>
            <div class="bg-slate-200" style="height: 75vh; min-height: 520px;">
                <iframe src="{{ $pdfStreamUrl }}" class="w-full h-full border-0" title="PDF Dokumen HPP 1"></iframe>
            </div>
        </div>

        <!-- Signing Controls & Signer Status -->
        <div class="xl:col-span-4 space-y-5">
            @if($actionableSigner)
                <form method="POST" action="{{ route('hpp.approval.decide', $document->id) }}" @submit="handleSubmit($event)" class="bg-white rounded-2xl p-5 border-2 border-[#007c36] shadow-sm space-y-4 text-xs">
                    @csrf
                    <div>
                        <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold uppercase">{{ $actionableSigner->groupLabel() }}</span>
                        <h2 class="text-sm font-bold text-slate-900 mt-1">Aksi Penandatangan: {{ $actionableSigner->name }}</h2>
                        <p class="text-slate-500">{{ $actionableSigner->position }}</p>
                    </div>

                    <input type="hidden" name="decision" x-model="decision">
                    <input type="hidden" name="signature_data" x-model="signatureData">

                    <!-- Digital Signature Canvas -->
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label class="font-bold text-slate-700">Tanda Tangan Digital (Wajib untuk Setuju)</label>
                            <button type="button" @click="clearCanvas()" class="text-[11px] font-bold text-rose-600 hover:underline">Bersihkan</button>
                        </div>
                        <canvas x-ref="sigCanvas" width="380" height="150"
                                class="w-full border border-slate-300 rounded-xl bg-slate-50 cursor-crosshair touch-none"></canvas>
                        <p class="text-[10px] text-slate-400">Bubuhkan tanda tangan Anda langsung di kotak di atas.</p>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Catatan / Alasan (Wajib saat Tolak / Minta Revisi)</label>
                        <textarea name="decision_notes" x-model="notes" rows="3" placeholder="Tuliskan catatan persetujuan atau alasan penolakan/revisi..."
                                  class="w-full px-3 py-2 border border-slate-300 rounded-xl"></textarea>
                    </div>

                    <div class="space-y-2 pt-2">
                        <button type="submit" @click="decision = 'approved'" class="w-full py-2.5 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl shadow-md transition">
                            Setujui &amp; Tanda Tangani
                        </button>
                        <div class="grid grid-cols-2 gap-2">
                            <button type="submit" @click="decision = 'revision_requested'" class="py-2 bg-amber-500 hover:bg-amber-600 text-white font-bold rounded-xl transition">
                                Minta Revisi
                            </button>
                            <button type="submit" @click="decision = 'rejected'" class="py-2 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl transition">
                                Tolak
                            </button>
                        </div>
                    </div>
                </form>
            @elseif($mySignerRecord)
                <div class="bg-white rounded-2xl p-5 border border-slate-200 space-y-2 text-xs">
                    <div class="font-bold text-slate-900">Status Tanda Tangan Anda: <span class="uppercase text-[#007c36]">{{ $mySignerRecord->status }}</span></div>
                    <p class="text-slate-500">
                        @if($mySignerRecord->status === 'pending')
                            Dokumen menggunakan alur berurutan dan sedang menunggu tanda tangan pihak sebelum giliran Anda.
                        @else
                            Anda telah memproses dokumen ini pada {{ $mySignerRecord->signed_at?->format('d/m/Y H:i') }} WIB.
                        @endif
                    </p>
                </div>
            @endif

            <!-- Signer Queue Overview -->
            <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-xs space-y-3 text-xs">
                <h3 class="font-bold text-slate-900 border-b border-slate-100 pb-2">Daftar Penandatangan</h3>
                <div class="space-y-2">
                    @foreach($orderedSigners as $s)
                        <div class="p-2.5 rounded-xl border border-slate-100 bg-slate-50 flex items-center justify-between">
                            <div>
                                <div class="font-bold text-slate-800">{{ $s->name }}</div>
                                <div class="text-[10px] text-slate-500 uppercase">{{ $s->groupLabel() }} #{{ $s->order_index }} &bull; {{ $s->position }}</div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $s->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($s->status === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                                {{ $s->status }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function hppSignerPad() {
    return {
        decision: 'approved',
        signatureData: '',
        notes: '',
        hasStroke: false,
        drawing: false,
        ctx: null,

        initPad() {
            const canvas = this.$refs.sigCanvas;
            if (!canvas) return;
            this.ctx = canvas.getContext('2d');
            this.ctx.strokeStyle = '#0f172a';
            this.ctx.lineWidth = 2.2;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';

            const getPos = (e) => {
                const rect = canvas.getBoundingClientRect();
                const clientX = e.touches ? e.touches[0].clientX : e.clientX;
                const clientY = e.touches ? e.touches[0].clientY : e.clientY;
                return {
                    x: (clientX - rect.left) * (canvas.width / rect.width),
                    y: (clientY - rect.top) * (canvas.height / rect.height),
                };
            };

            const start = (e) => {
                this.drawing = true;
                this.hasStroke = true;
                const pos = getPos(e);
                this.ctx.beginPath();
                this.ctx.moveTo(pos.x, pos.y);
            };
            const move = (e) => {
                if (!this.drawing) return;
                if (e.cancelable) e.preventDefault();
                const pos = getPos(e);
                this.ctx.lineTo(pos.x, pos.y);
                this.ctx.stroke();
            };
            const end = () => {
                if (!this.drawing) return;
                this.drawing = false;
                this.signatureData = canvas.toDataURL('image/png');
            };

            canvas.addEventListener('mousedown', start);
            canvas.addEventListener('mousemove', move);
            window.addEventListener('mouseup', end);
            canvas.addEventListener('touchstart', start, { passive: true });
            canvas.addEventListener('touchmove', move, { passive: false });
            window.addEventListener('touchend', end);
        },

        clearCanvas() {
            const canvas = this.$refs.sigCanvas;
            if (!canvas || !this.ctx) return;
            this.ctx.clearRect(0, 0, canvas.width, canvas.height);
            this.hasStroke = false;
            this.signatureData = '';
        },

        handleSubmit(event) {
            if (this.decision === 'approved') {
                if (!this.hasStroke || !this.signatureData) {
                    event.preventDefault();
                    alert('Silakan bubuhkan tanda tangan digital pada kotak terlebih dahulu.');
                    return;
                }
            } else if (!String(this.notes || '').trim()) {
                event.preventDefault();
                alert('Catatan atau alasan wajib diisi saat menolak atau meminta revisi.');
            }
        },
    };
}
</script>
@endsection
