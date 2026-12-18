<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>document.documentElement.classList.add('js');</script>
    <meta name="theme-color" content="#183B36">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="RANAYA">
    <link rel="manifest" href="/manifest.webmanifest">
    @php
        $cmsFaviconUrl = ! empty($cms['site_favicon_path']) ? Storage::url($cms['site_favicon_path']) : '/icons/favicon-32.png';
        $cmsLogoUrl = ! empty($cms['site_logo_path']) ? Storage::url($cms['site_logo_path']) : null;
    @endphp
    <link rel="icon" href="{{ $cmsFaviconUrl }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ $cmsFaviconUrl }}">
    <title>@yield('title', 'Dashboard') — RANAYA</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="min-h-full bg-ivory">
    @php
        $user = auth()->user();
        $isAdmin = $user->isAdmin();
        $business = $user->businessProfile;

        $adminBadges = [];
        $umkmBadges = [];

        if ($isAdmin) {
            $adminBadges = [
                'pendingBusinesses' => \App\Models\BusinessProfile::query()->where('status', \App\Models\BusinessProfile::STATUS_PENDING)->count(),
                'openDisputes' => \App\Models\OrderDispute::query()->whereIn('status', [\App\Models\OrderDispute::STATUS_OPEN, \App\Models\OrderDispute::STATUS_SELLER_RESPONDED])->count(),
                'pendingRefunds' => \App\Models\Order::query()->where('refund_status', \App\Models\Order::REFUND_PENDING)->count(),
                'newReports' => \App\Models\Report::query()->where('status', \App\Models\Report::STATUS_NEW)->count(),
            ];
        } elseif ($business) {
            $umkmBadges = [
                'orders' => $business->orderParts()->whereIn('status', [\App\Models\Order::STATUS_PENDING, \App\Models\Order::STATUS_PROCESSING])->count(),
                'deliveries' => \App\Models\Order::query()
                    ->where('delivery_method', 'delivery')
                    ->whereHas('orderBusinesses', fn ($q) => $q->where('business_id', $business->id)->whereIn('status', [\App\Models\Order::STATUS_PROCESSING, \App\Models\Order::STATUS_SHIPPED]))
                    ->count(),
                'unreadChat' => \App\Models\Message::query()
                    ->whereNull('read_at')
                    ->where('sender_id', '!=', $user->id)
                    ->whereHas('conversation', fn ($q) => $q->where('business_id', $business->id))
                    ->count(),
                'unrepliedReviews' => $business->reviews()->whereNull('seller_reply')->count(),
            ];
        }
    @endphp

    <div x-data="{ sidebar: false }" class="min-h-screen lg:flex">
        <div x-cloak x-show="sidebar" @click="sidebar = false" x-transition.opacity class="fixed inset-0 z-40 bg-forest/40 lg:hidden"></div>

        <aside x-cloak :class="sidebar ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-line bg-white/95 backdrop-blur-sm transition-transform duration-300 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0" aria-label="Navigasi dashboard">
            <div class="flex h-[68px] items-center justify-between border-b border-line px-5">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                    @if ($cmsLogoUrl)
                        <img src="{{ $cmsLogoUrl }}" alt="RANAYA" class="h-9 w-9 rounded-xl object-contain bg-ivory p-0.5 border border-line" />
                    @else
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-forest text-ivory shadow-sm">
                            <x-icon name="leaf" class="h-[18px] w-[18px]" />
                        </span>
                    @endif
                    <div class="leading-none">
                        <span class="block font-serif text-2xl text-forest">RANAYA</span>
                        <span class="mt-0.5 block text-[9px] font-bold uppercase tracking-[0.2em] text-amber-700">{{ $isAdmin ? 'Admin Control Tower' : 'Ruang Usaha UMKM' }}</span>
                    </div>
                </a>
                <button type="button" @click="sidebar = false" class="flex h-9 w-9 items-center justify-center rounded-lg text-muted hover:bg-forest/5 lg:hidden" aria-label="Tutup menu">
                    <x-icon name="x" class="h-5 w-5" />
                </button>
            </div>

            <div class="flex-1 overflow-y-auto px-3 py-5">
                @if ($isAdmin)
                    <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-muted">Control Tower</p>
                    <nav class="flex flex-col gap-1">
                        <x-sidebar-link route="admin.dashboard" icon="layout-dashboard" active="admin.dashboard">Ringkasan</x-sidebar-link>
                        @if ($user->hasAdminPermission('verification'))
                            <x-sidebar-link route="admin.businesses.index" icon="store" active="admin.businesses.*" :badge="$adminBadges['pendingBusinesses'] ?? 0">Verifikasi UMKM</x-sidebar-link>
                        @endif
                        @if ($user->hasAdminPermission('finance'))
                            <x-sidebar-link route="admin.disputes.index" icon="alert-triangle" active="admin.disputes.*" :badge="$adminBadges['openDisputes'] ?? 0" badge-tone="red">Sengketa &amp; Refund</x-sidebar-link>
                        @endif
                        @if ($user->hasAdminPermission('moderation'))
                            <x-sidebar-link route="admin.reports.index" icon="flag" active="admin.reports.*" :badge="$adminBadges['newReports'] ?? 0">Laporan</x-sidebar-link>
                        @endif
                    </nav>

                    <p class="mt-5 px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-muted">Operasional &amp; Katalog</p>
                    <nav class="flex flex-col gap-1">
                        @if ($user->hasAdminPermission('finance'))
                            <x-sidebar-link route="admin.orders.index" icon="receipt" active="admin.orders.*" :badge="$adminBadges['pendingRefunds'] ?? 0" badge-tone="red">Pesanan &amp; Refund</x-sidebar-link>
                            <x-sidebar-link route="admin.transactions.index" icon="history" active="admin.transactions.*">Transaksi</x-sidebar-link>
                            <x-sidebar-link route="admin.vouchers.index" icon="sparkles" active="admin.vouchers.*">Event Tahunan</x-sidebar-link>
                        @endif
                        @if ($user->hasAdminPermission('moderation'))
                            <x-sidebar-link route="admin.demands.index" icon="clipboard-list" active="admin.demands.*">Permintaan</x-sidebar-link>
                            <x-sidebar-link route="admin.products.index" icon="package" active="admin.products.*">Moderasi Produk</x-sidebar-link>
                            <x-sidebar-link route="admin.reviews.index" icon="star" active="admin.reviews.*">Ulasan</x-sidebar-link>
                        @endif
                        @if ($user->hasAdminPermission('super'))
                            <x-sidebar-link route="admin.categories.index" icon="tag" active="admin.categories.*">Kategori</x-sidebar-link>
                        @endif
                    </nav>

                    @if ($user->hasAdminPermission('super'))
                        <p class="mt-5 px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-muted">CMS &amp; Tata Kelola</p>
                        <nav class="flex flex-col gap-1">
                            <x-sidebar-link route="admin.cms.edit" icon="sparkles" active="admin.cms.*">Content Management System</x-sidebar-link>
                            <x-sidebar-link route="admin.users.index" icon="users" active="admin.users.*">Pengguna &amp; Admin</x-sidebar-link>
                            <x-sidebar-link route="admin.settings.edit" icon="settings" active="admin.settings.*">Komisi &amp; Pengaturan</x-sidebar-link>
                        </nav>
                    @endif
                @else
                    <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-muted">Ringkasan</p>
                    <nav class="flex flex-col gap-1">
                        <x-sidebar-link route="umkm.dashboard" icon="layout-dashboard" active="umkm.dashboard">Ringkasan usaha</x-sidebar-link>
                    </nav>

                    <p class="mt-5 px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-muted">Katalog &amp; Promo</p>
                    <nav class="flex flex-col gap-1">
                        <x-sidebar-link route="umkm.products.index" icon="package" active="umkm.products.*">Produk</x-sidebar-link>
                        <x-sidebar-link route="umkm.bundles.index" icon="boxes" active="umkm.bundles.*">Paket Bundling</x-sidebar-link>
                        <x-sidebar-link route="umkm.vouchers.index" icon="percent" active="umkm.vouchers.*">Voucher Toko</x-sidebar-link>
                    </nav>

                    <p class="mt-5 px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-muted">Pesanan &amp; Pelanggan</p>
                    <nav class="flex flex-col gap-1">
                        <x-sidebar-link route="umkm.orders.index" icon="receipt" active="umkm.orders.index,umkm.orders.show" :badge="$umkmBadges['orders'] ?? 0">Pesanan</x-sidebar-link>
                        <x-sidebar-link route="umkm.orders.deliveries" icon="truck" active="umkm.orders.deliveries" :badge="$umkmBadges['deliveries'] ?? 0" badge-tone="forest">Daftar Antar</x-sidebar-link>
                        <x-sidebar-link route="umkm.demands.index" icon="clipboard-list" active="umkm.demands.*">Permintaan Masuk</x-sidebar-link>
                        <x-sidebar-link route="chat.index" icon="message-square" active="chat.*" :badge="$umkmBadges['unreadChat'] ?? 0" badge-tone="forest">Pesan Masuk</x-sidebar-link>
                        <x-sidebar-link route="umkm.reviews.index" icon="star" active="umkm.reviews.*" :badge="$umkmBadges['unrepliedReviews'] ?? 0">Ulasan</x-sidebar-link>
                    </nav>

                    <p class="mt-5 px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-muted">Keuangan &amp; Toko</p>
                    <nav class="flex flex-col gap-1">
                        <x-sidebar-link route="umkm.transactions.index" icon="history" active="umkm.transactions.*">Riwayat &amp; Komisi</x-sidebar-link>
                        <x-sidebar-link route="umkm.finance.index" icon="wallet" active="umkm.finance.*">Keuangan</x-sidebar-link>
                        <x-sidebar-link route="umkm.settings.edit" icon="settings" active="umkm.settings.*">Pengaturan</x-sidebar-link>
                    </nav>
                @endif

                <div class="mt-8 border-t border-line pt-4">
                    <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-muted">Publik</p>
                    <nav class="flex flex-col gap-1">
                        <x-sidebar-link route="catalog.index" icon="shopping-bag">Lihat Katalog</x-sidebar-link>
                        @if (! $isAdmin && $business?->isApproved())
                            <x-sidebar-link route="businesses.show" :icon="'store'" :parameters="[$business]" active="businesses.*">Halaman Toko</x-sidebar-link>
                        @endif
                    </nav>
                </div>
            </div>

            <div class="border-t border-line p-3">
                <div class="mb-2 flex items-center gap-3 rounded-xl bg-ivory px-3 py-2.5">
                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-sage text-sm font-bold text-forest">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-charcoal">{{ $user->name }}</p>
                        <p class="truncate text-xs text-muted">{{ $isAdmin ? 'Admin RANAYA' : ($business?->name ?? 'UMKM') }}</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium text-red-600 transition-colors hover:bg-red-50">
                        <x-icon name="log-out" class="h-4 w-4" /> Keluar
                    </button>
                </form>
            </div>
        </aside>

        <div class="min-w-0 flex-1 bg-gradient-to-br from-ivory via-ivory to-sage/20">
            <header class="sticky top-0 z-30 flex h-[68px] items-center gap-3 border-b border-line/90 bg-white/85 px-5 backdrop-blur-md sm:px-8">
                <button type="button" @click="sidebar = true" class="flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-forest shadow-xs lg:hidden" aria-label="Buka menu">
                    <x-icon name="menu" class="h-5 w-5" />
                </button>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <h1 class="truncate font-serif text-lg text-forest sm:text-xl">@yield('heading', 'Dashboard')</h1>
                        <span class="hidden rounded-full bg-sage/70 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-forest md:inline-flex">{{ $isAdmin ? 'Admin' : 'UMKM' }}</span>
                    </div>
                    <p class="hidden truncate text-xs text-muted sm:block">@yield('subheading', 'Kelola usaha Anda dalam satu tempat.')</p>
                </div>
                <div class="flex items-center gap-2.5">
                    <span class="hidden items-center gap-1.5 rounded-xl border border-line bg-ivory/70 px-3 py-1.5 text-xs font-medium text-muted xl:inline-flex">
                        <x-icon name="calendar" class="h-3.5 w-3.5 text-forest" />
                        {{ now()->translatedFormat('d M Y') }}
                    </span>
                    <x-notification-bell />
                    <div class="hidden items-center gap-2 sm:flex">
                        @yield('actions')
                    </div>
                </div>
            </header>

            <div class="mx-auto w-full max-w-6xl px-5 py-8 pb-28 sm:px-8 lg:pb-8">
                @hasSection('actions')
                    <div class="mb-4 flex flex-wrap justify-end gap-2 sm:hidden">
                        @yield('actions')
                    </div>
                @endif

                @if (! $isAdmin && $business && $business->isSuspended())
                    <div class="mb-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        <x-icon name="shield-alert" class="mt-0.5 h-[18px] w-[18px] shrink-0" />
                        <div>
                            <p class="font-semibold">Akun usaha ditangguhkan.</p>
                            <p class="mt-0.5 leading-relaxed">{{ $business->suspension_reason ?: 'Hubungi admin RANAYA untuk informasi lebih lanjut.' }}</p>
                            <p class="mt-1 leading-relaxed text-red-600/80">Toko tidak tampil di katalog dan Anda belum bisa menambah produk atau mengirim penawaran. Pesanan yang sudah masuk tetap bisa diselesaikan.</p>
                        </div>
                    </div>
                @elseif (! $isAdmin && $business && ! $business->isApproved())
                    <div class="mb-6 flex items-start gap-3 rounded-xl border border-amber/40 bg-amber/10 px-4 py-3 text-sm text-amber-600">
                        <x-icon name="clock" class="mt-0.5 h-[18px] w-[18px] shrink-0" />
                        <div>
                            <p class="font-semibold">Akun usaha belum terverifikasi.</p>
                            <p class="mt-0.5 leading-relaxed">Admin akan memeriksa profil usaha Anda. Setelah disetujui, Anda bisa menambah produk dan mengirim penawaran.</p>
                        </div>
                    </div>
                @elseif (! $isAdmin && $business && $business->is_on_holiday)
                    <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber/40 bg-amber/10 px-4 py-3 text-sm text-amber-800">
                        <div class="flex items-start gap-3">
                            <x-icon name="calendar" class="mt-0.5 h-[18px] w-[18px] shrink-0" />
                            <div>
                                <p class="font-semibold">Mode Toko Libur sedang aktif.</p>
                                <p class="mt-0.5 text-xs leading-relaxed">Produk dan checkout toko Anda sementara disembunyikan dari pembeli. {{ $business->holiday_note }}</p>
                            </div>
                        </div>
                        <a href="{{ route('umkm.settings.edit') }}" class="btn-outline bg-white px-3 py-1.5 text-xs">Kelola Mode Libur</a>
                    </div>
                @endif

                @if (session('success') || session('error') || $errors->any())
                    <div class="mb-6">
                        @include('partials.flash')
                    </div>
                @endif

                @yield('content')
            </div>
        </div>

        <x-dashboard-tabbar :admin="$isAdmin" :badges="$isAdmin ? $adminBadges : $umkmBadges" />
    </div>

    @stack('scripts')
</body>
</html>
