@php
    $user = auth()->user();
    $unreadNotifications = $user ? $user->unreadNotifications()->count() : 0;

    if (! $user) {
        $items = [
            ['route' => 'home', 'label' => 'Beranda', 'icon' => 'home', 'active' => 'home'],
            ['route' => 'catalog.index', 'label' => 'Katalog', 'icon' => 'shopping-bag', 'active' => 'catalog.*'],
            ['route' => 'map.index', 'label' => 'Peta', 'icon' => 'map-pin', 'active' => 'map.*'],
            ['route' => 'login', 'label' => 'Masuk', 'icon' => 'user', 'active' => 'login'],
        ];
    } elseif ($user->isCustomer()) {
        $items = [
            ['route' => 'home', 'label' => 'Beranda', 'icon' => 'home', 'active' => 'home'],
            ['route' => 'catalog.index', 'label' => 'Katalog', 'icon' => 'shopping-bag', 'active' => 'catalog.*'],
            ['route' => 'demands.index', 'label' => 'Permintaan', 'icon' => 'clipboard-list', 'active' => 'demands.*'],
            ['route' => 'orders.index', 'label' => 'Pesanan', 'icon' => 'receipt', 'active' => 'orders.*'],
            ['route' => 'notifications.index', 'label' => 'Notifikasi', 'icon' => 'bell', 'active' => 'notifications.*', 'badge' => $unreadNotifications],
        ];
    } elseif ($user->isUmkm()) {
        $items = [
            ['route' => 'home', 'label' => 'Beranda', 'icon' => 'home', 'active' => 'home'],
            ['route' => 'catalog.index', 'label' => 'Katalog', 'icon' => 'shopping-bag', 'active' => 'catalog.*'],
            ['route' => 'umkm.dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'active' => 'umkm.dashboard'],
            ['route' => 'umkm.demands.index', 'label' => 'Permintaan', 'icon' => 'clipboard-list', 'active' => 'umkm.demands.*'],
            ['route' => 'notifications.index', 'label' => 'Notifikasi', 'icon' => 'bell', 'active' => 'notifications.*', 'badge' => $unreadNotifications],
        ];
    } else {
        $items = [
            ['route' => 'home', 'label' => 'Beranda', 'icon' => 'home', 'active' => 'home'],
            ['route' => 'admin.dashboard', 'label' => 'Admin', 'icon' => 'shield-check', 'active' => 'admin.dashboard'],
            ['route' => 'admin.orders.index', 'label' => 'Pesanan', 'icon' => 'receipt', 'active' => 'admin.orders.*'],
            ['route' => 'admin.reports.index', 'label' => 'Laporan', 'icon' => 'flag', 'active' => 'admin.reports.*'],
            ['route' => 'notifications.index', 'label' => 'Notifikasi', 'icon' => 'bell', 'active' => 'notifications.*', 'badge' => $unreadNotifications],
        ];
    }
@endphp

<nav class="fixed inset-x-0 bottom-0 z-40 border-t border-line/90 bg-white/95 pb-[env(safe-area-inset-bottom)] shadow-[0_-8px_30px_rgb(24_59_54/0.06)] backdrop-blur-md lg:hidden" aria-label="Navigasi aplikasi">
    <div class="mx-auto grid max-w-lg" style="grid-template-columns: repeat({{ count($items) }}, minmax(0, 1fr));">
        @foreach ($items as $item)
            @php
                $isActive = request()->routeIs($item['active']);
                $badgeCount = (int) ($item['badge'] ?? 0);
            @endphp

            <a
                href="{{ route($item['route']) }}"
                @if ($isActive) aria-current="page" @endif
                class="flex min-h-14 flex-col items-center justify-center gap-1 px-1 py-1.5 text-[10px] font-semibold transition-all duration-200 active:scale-95 {{ $isActive ? 'text-forest' : 'text-muted hover:text-forest' }}"
            >
                <span class="relative flex h-8 w-12 items-center justify-center rounded-full transition-colors {{ $isActive ? 'bg-sage shadow-xs' : '' }}">
                    <x-icon :name="$item['icon']" class="h-[18px] w-[18px]" />
                    @if ($badgeCount > 0)
                        <span class="pulse-dot absolute right-2 top-1 h-2 w-2 rounded-full bg-amber ring-2 ring-white" aria-label="{{ $badgeCount }} belum dibaca"></span>
                    @endif
                </span>
                <span class="max-w-full truncate">{{ $item['label'] }}</span>
            </a>
        @endforeach
    </div>
</nav>
