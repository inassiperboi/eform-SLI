@extends('layouts.app', ['breadcrumb' => 'Pusat Notifikasi'])

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-black text-slate-900">Pusat Notifikasi Dokumen</h1>
            <p class="text-xs text-slate-500 mt-1">Pemberitahuan resmi mengenai progres persetujuan, penolakan, dan penugasan verifikasi dokumen.</p>
        </div>

        <form action="{{ route('notifications.read-all') }}" method="POST">
            @csrf
            <button type="submit" class="px-4 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-semibold text-xs rounded-xl shadow-xs transition">
                Tandai Semua Sudah Dibaca
            </button>
        </form>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        @if($notifications->isEmpty())
            <div class="p-12 text-center text-xs text-slate-400">
                <svg class="w-12 h-12 text-slate-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
                <div class="text-sm font-semibold text-slate-700">Kotak Notifikasi Kosong</div>
                <p class="mt-1">Tidak ada notifikasi riwayat dokumen saat ini.</p>
            </div>
        @else
            <div class="divide-y divide-slate-100">
                @foreach($notifications as $notif)
                <div class="p-5 hover:bg-slate-50 transition flex items-start justify-between gap-4 {{ $notif->is_read ? 'opacity-70' : 'bg-blue-50/30' }}">
                    <div class="flex items-start space-x-4">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0 
                            @if(str_contains($notif->type, 'REJECTED')) bg-rose-100 text-rose-600
                            @elseif(str_contains($notif->type, 'APPROVED')) bg-emerald-100 text-emerald-600
                            @elseif(str_contains($notif->type, 'REQUESTED')) bg-amber-100 text-amber-600
                            @else bg-blue-100 text-blue-600 @endif">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
                        </div>

                        <div class="space-y-1">
                            <div class="flex items-center space-x-2">
                                <h3 class="text-xs font-bold text-slate-900">{{ $notif->title }}</h3>
                                @if(!$notif->is_read)
                                    <span class="w-2 h-2 rounded-full bg-blue-600"></span>
                                @endif
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">{{ $notif->message }}</p>
                            <div class="flex items-center space-x-3 text-[10px] text-slate-400 font-mono pt-1">
                                <span>{{ $notif->created_at->format('d/m/Y H:i:s') }} WIB</span>
                                <span>&bull; {{ $notif->created_at->diffForHumans() }}</span>
                            </div>
                        </div>
                    </div>

                    @if($notif->action_url)
                    <div class="flex-shrink-0">
                        <form action="{{ route('notifications.read', $notif->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 bg-[#007c36] hover:bg-[#00632b] text-white text-xs font-semibold rounded-lg shadow-xs">
                                Buka Dokumen &rarr;
                            </button>
                        </form>
                    </div>
                    @endif
                </div>
                @endforeach
            </div>

            <div class="px-4 py-3 border-t border-slate-200">
                {{ $notifications->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
