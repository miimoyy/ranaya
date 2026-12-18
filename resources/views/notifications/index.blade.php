@extends(auth()->user()->isCustomer() ? 'layouts.app' : 'layouts.dashboard')

@section('title', 'Notifikasi')
@section('heading', 'Notifikasi')
@section('subheading', 'Pembaruan pesanan, penawaran, ulasan, dan laporan Anda.')

@section('content')
    <div class="mx-auto w-full max-w-3xl {{ auth()->user()->isCustomer() ? 'py-10 px-5 sm:px-0' : '' }}">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="font-serif text-3xl text-forest">Notifikasi</h1>
                <p class="mt-1 text-sm text-muted">Pembaruan terbaru seputar aktivitas akun Anda.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2" id="notif-filter-bar">
                <a href="{{ route('notifications.index') }}" data-realtime-link="#notif-list-panel,#notif-filter-bar" class="{{ ($filter ?? '') !== 'unread' ? 'pill-filter-active' : 'pill-filter' }}">Semua</a>
                <a href="{{ route('notifications.index', ['filter' => 'unread']) }}" data-realtime-link="#notif-list-panel,#notif-filter-bar" class="{{ ($filter ?? '') === 'unread' ? 'pill-filter-active' : 'pill-filter' }}">Belum dibaca ({{ $unreadCount ?? 0 }})</a>
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="btn-outline px-3.5 py-1.5 text-xs">Tandai semua dibaca</button>
                </form>
            </div>
        </div>

        <div id="notif-list-panel" class="card mt-6 divide-y divide-line overflow-hidden">
            @forelse ($notifications as $notification)
                @php
                    $data = $notification->data;
                    $isUnread = $notification->read_at === null;
                @endphp
                <a href="{{ route('notifications.read', $notification->id) }}" class="flex gap-4 px-5 py-4 transition-colors hover:bg-ivory {{ $isUnread ? 'bg-sage/20' : '' }}">
                    <span class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-sage text-forest">
                        <x-icon :name="$data['icon'] ?? 'bell'" class="h-[18px] w-[18px]" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-semibold text-charcoal">{{ $data['title'] ?? 'Notifikasi' }}</span>
                            @if ($isUnread)
                                <span class="rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-red-600">Baru</span>
                            @endif
                        </span>
                        <span class="mt-1 block text-sm leading-relaxed text-muted">{{ $data['message'] ?? '' }}</span>
                        <span class="mt-1 block text-xs text-muted">{{ $notification->created_at?->translatedFormat('d M Y, H:i') }}</span>
                    </span>
                </a>
            @empty
                <div class="px-5 py-14 text-center">
                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-sage text-forest">
                        <x-icon name="bell" class="h-5 w-5" />
                    </span>
                    <p class="mt-3 font-semibold text-charcoal">Belum ada notifikasi</p>
                    <p class="mt-1 text-sm text-muted">Kami akan memberi tahu Anda saat ada aktivitas baru.</p>
                </div>
            @endforelse
            @if ($notifications->hasPages())
                <div class="p-4">{{ $notifications->links() }}</div>
            @endif
        </div>
    </div>
@endsection
