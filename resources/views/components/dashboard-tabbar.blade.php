@props(['admin' => false, 'badges' => []])

@php
    if ($admin) {
        $items = [
            ['route' => 'admin.dashboard', 'label' => 'Ringkasan', 'icon' => 'layout-dashboard', 'active' => 'admin.dashboard'],
            ['route' => 'admin.businesses.index', 'label' => 'UMKM', 'icon' => 'store', 'active' => 'admin.businesses.*', 'badge' => $badges['pendingBusinesses'] ?? 0],
            ['route' => 'admin.orders.index', 'label' => 'Pesanan', 'icon' => 'receipt', 'active' => 'admin.orders.*', 'badge' => $badges['pendingRefunds'] ?? 0],
            ['route' => 'admin.reports.index', 'label' => 'Laporan', 'icon' => 'flag', 'active' => 'admin.reports.*', 'badge' => $badges['newReports'] ?? 0],
        ];
        $menuPending = ($badges['openDisputes'] ?? 0) + ($badges['pendingRefunds'] ?? 0);
    } else {
        $items = [
            ['route' => 'umkm.dashboard', 'label' => 'Ringkasan', 'icon' => 'layout-dashboard', 'active' => 'umkm.dashboard'],
            ['route' => 'umkm.products.index', 'label' => 'Produk', 'icon' => 'package', 'active' => 'umkm.products.*'],
            ['route' => 'umkm.orders.index', 'label' => 'Pesanan', 'icon' => 'receipt', 'active' => 'umkm.orders.*', 'badge' => $badges['orders'] ?? 0],
            ['route' => 'umkm.demands.index', 'label' => 'Permintaan', 'icon' => 'clipboard-list', 'active' => 'umkm.demands.*'],
        ];
        $menuPending = ($badges['deliveries'] ?? 0) + ($badges['unreadChat'] ?? 0) + ($badges['unrepliedReviews'] ?? 0);
    }
@endphp

<nav class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden" aria-label="Navigasi dashboard">
    <div class="mx-auto grid max-w-lg grid-cols-5">
        @foreach ($items as $item)
            @php
                $isActive = request()->routeIs($item['active']);
                $badgeCount = (int) ($item['badge'] ?? 0);
            @endphp

            <a
                href="{{ route($item['route']) }}"
                @if ($isActive) aria-current="page" @endif
                class="flex min-h-14 flex-col items-center justify-center gap-1 px-1 py-1.5 text-[10px] font-semibold transition-colors {{ $isActive ? 'text-forest' : 'text-muted hover:text-forest' }}"
            >
                <span class="relative flex h-8 w-12 items-center justify-center rounded-full transition-colors {{ $isActive ? 'bg-sage' : '' }}">
                    <x-icon :name="$item['icon']" class="h-[18px] w-[18px]" />
                    @if ($badgeCount > 0)
                        <span class="absolute right-2 top-1 h-2 w-2 rounded-full bg-amber ring-2 ring-white" aria-label="{{ $badgeCount }} perlu perhatian"></span>
                    @endif
                </span>
                <span class="max-w-full truncate">{{ $item['label'] }}</span>
            </a>
        @endforeach

        <button
            type="button"
            @click="sidebar = true"
            class="flex min-h-14 flex-col items-center justify-center gap-1 px-1 py-1.5 text-[10px] font-semibold text-muted transition-colors hover:text-forest"
        >
            <span class="relative flex h-8 w-12 items-center justify-center rounded-full">
                <x-icon name="menu" class="h-[18px] w-[18px]" />
                @if ($menuPending > 0)
                    <span class="absolute right-2 top-1 h-2 w-2 rounded-full bg-red-600 ring-2 ring-white" aria-label="{{ $menuPending }} antrean tambahan"></span>
                @endif
            </span>
            <span>Menu</span>
        </button>
    </div>
</nav>
