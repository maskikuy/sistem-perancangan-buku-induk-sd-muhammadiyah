<x-dynamic-component :component="'layouts.wali-pwa'">
    <x-slot name="header">Pemberitahuan & Pengumuman</x-slot>

    <!-- Header & Tombol Tandai Semua Dibaca -->
    <div class="bg-white rounded-2xl p-4 border border-gray-200/80 shadow-sm mb-4 flex items-center justify-between text-xs">
        <div>
            <h4 class="font-bold text-gray-800 text-sm">Kotak Masuk Notifikasi</h4>
            <p class="text-[11px] text-gray-500">
                @if($unreadCount > 0)
                    Ada <strong class="text-rose-600">{{ $unreadCount }}</strong> pemberitahuan belum dibaca
                @else
                    Semua pemberitahuan sudah dibaca
                @endif
            </p>
        </div>

        @if($unreadCount > 0)
            <form method="POST" action="{{ route('wali.notifikasi.baca-semua') }}">
                @csrf
                <button type="submit" class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 rounded-xl font-semibold text-[11px] transition">
                    ✓ Tandai Semua Dibaca
                </button>
            </form>
        @endif
    </div>

    <!-- Daftar Notifikasi -->
    <div class="space-y-2.5 mb-6">
        @forelse($notifikasi as $n)
            <form method="POST" action="{{ route('wali.notifikasi.baca', $n->id) }}" class="block">
                @csrf
                <button type="submit" class="w-full text-left p-3.5 rounded-2xl border transition shadow-sm
                    {{ $n->is_dibaca ? 'bg-white border-gray-200/80 opacity-85' : 'bg-emerald-50/70 border-emerald-300 ring-1 ring-emerald-200' }}">
                    <div class="flex items-center justify-between mb-1">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase
                            {{ $n->tipe === 'pengumuman' ? 'bg-indigo-100 text-indigo-800' :
                               ($n->tipe === 'rapor_disetujui' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800') }}">
                            {{ str_replace('_', ' ', $n->tipe) }}
                        </span>
                        <div class="flex items-center space-x-1.5">
                            @if(!$n->is_dibaca)
                                <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span>
                            @endif
                            <span class="text-[10px] text-gray-400 font-mono">{{ $n->created_at->diffForHumans() }}</span>
                        </div>
                    </div>
                    <h5 class="font-bold text-gray-900 text-xs">{{ $n->judul }}</h5>
                    <p class="text-[11px] text-gray-600 mt-1 leading-relaxed">{{ $n->pesan }}</p>
                </button>
            </form>
        @empty
            <div class="bg-white p-8 rounded-2xl border border-gray-200 text-center text-xs text-gray-400 italic">
                Belum ada pemberitahuan untuk Anda saat ini.
            </div>
        @endforelse
    </div>

    <div class="mt-4">
        {{ $notifikasi->links() }}
    </div>
</x-dynamic-component>
