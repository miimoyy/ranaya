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
    <title>@yield('title', 'RANAYA — Local Roots. Greater Possibilities.')</title>
    <meta name="description" content="@yield('description', 'RANAYA menghubungkan customer dengan UMKM lokal Bogor: belanja katalog, ajukan permintaan, dan tumbuh bersama.')">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="flex min-h-full flex-col">
    @php
        $unreadChatCount = 0;

        if (auth()->check()) {
            $authUser = auth()->user();

            if ($authUser->isCustomer()) {
                $unreadChatCount = \App\Models\Message::query()
                    ->whereNull('read_at')
                    ->where('sender_id', '!=', $authUser->id)
                    ->whereHas('conversation', fn ($q) => $q->where('user_id', $authUser->id))
                    ->count();
            } elseif ($authUser->isUmkm() && $authUser->businessProfile) {
                $unreadChatCount = \App\Models\Message::query()
                    ->whereNull('read_at')
                    ->where('sender_id', '!=', $authUser->id)
                    ->whereHas('conversation', fn ($q) => $q->where('business_id', $authUser->businessProfile->id))
                    ->count();
            }
        }
    @endphp
    @if (! empty($cms['announcement_enabled']))
        <div class="border-b border-forest-600/30 bg-forest text-ivory">
            <div class="container-page flex flex-wrap items-center justify-between gap-2 py-2 text-xs">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-amber px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-charcoal">{{ $cms['announcement_badge'] }}</span>
                    <span class="text-ivory/90">{{ $cms['announcement_text'] }}</span>
                </div>
                <a href="{{ $cms['announcement_link_url'] }}" class="inline-flex items-center gap-1 font-semibold text-amber hover:underline">
                    {{ $cms['announcement_link_text'] }}
                    <x-icon name="arrow-right" class="h-3.5 w-3.5" />
                </a>
            </div>
        </div>
    @endif
    <header x-data="{ open: false }" class="sticky top-0 z-40 border-b border-line/80 bg-ivory/95 backdrop-blur-md">
        <div class="container-page flex h-[70px] items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="group flex shrink-0 items-center gap-2.5" aria-label="RANAYA, kembali ke beranda">
                @if ($cmsLogoUrl)
                    <img src="{{ $cmsLogoUrl }}" alt="RANAYA" class="h-9 w-9 rounded-xl object-contain bg-white p-0.5 shadow-sm border border-line" />
                @else
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-forest text-ivory shadow-sm transition-colors group-hover:bg-forest-600">
                        <x-icon name="leaf" class="h-[18px] w-[18px]" />
                    </span>
                @endif
                <span class="leading-none">
                    <span class="block font-serif text-2xl tracking-tight text-forest">RANAYA</span>
                    <span class="hidden text-[9px] font-semibold uppercase tracking-[0.2em] text-muted sm:block">Bogor Local Market</span>
                </span>
            </a>

            @if (! request()->routeIs('home'))
                <form method="GET" action="{{ route('catalog.index') }}" class="relative hidden max-w-sm flex-1 lg:block">
                    <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                    <input type="search" name="q" value="{{ request()->routeIs('catalog.*') ? request('q') : '' }}" placeholder="Cari produk, hampers, atau UMKM Bogor..." class="w-full rounded-full border border-line bg-white py-2 pl-10 pr-4 text-xs text-charcoal placeholder:text-muted/70 focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/15" aria-label="Cari di RANAYA">
                </form>
            @endif

            <nav class="hidden items-center gap-1 lg:flex" aria-label="Navigasi utama">
                <a href="{{ route('catalog.index') }}" class="{{ request()->routeIs('catalog.*', 'products.*') ? 'bg-sage/70 text-forest font-semibold' : 'text-charcoal/75 hover:bg-forest/5 hover:text-forest' }} rounded-full px-3.5 py-2 text-sm font-medium transition-colors">Katalog</a>
                <a href="{{ route('map.index') }}" class="{{ request()->routeIs('map.*') ? 'bg-sage/70 text-forest font-semibold' : 'text-charcoal/75 hover:bg-forest/5 hover:text-forest' }} rounded-full px-3.5 py-2 text-sm font-medium transition-colors">Peta UMKM</a>
                @if (! auth()->check() || auth()->user()->isCustomer())
                    <a href="{{ route('demands.index') }}" class="{{ request()->routeIs('demands.*') ? 'bg-sage/70 text-forest font-semibold' : 'text-charcoal/75 hover:bg-forest/5 hover:text-forest' }} rounded-full px-3.5 py-2 text-sm font-medium transition-colors">Permintaan</a>
                @endif
                @auth
                    @if (auth()->user()->isUmkm())
                        <a href="{{ route('umkm.dashboard') }}" class="rounded-full px-3.5 py-2 text-sm font-medium text-charcoal/75 transition-colors hover:bg-forest/5 hover:text-forest">Dashboard UMKM</a>
                    @elseif (auth()->user()->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="rounded-full px-3.5 py-2 text-sm font-medium text-charcoal/75 transition-colors hover:bg-forest/5 hover:text-forest">Admin</a>
                    @else
                        <a href="{{ route('orders.index') }}" class="{{ request()->routeIs('orders.*') ? 'bg-sage/70 text-forest font-semibold' : 'text-charcoal/75 hover:bg-forest/5 hover:text-forest' }} rounded-full px-3.5 py-2 text-sm font-medium transition-colors">Pesanan</a>
                        <a href="{{ route('refunds.index') }}" class="{{ request()->routeIs('refunds.*') ? 'bg-sage/70 text-forest font-semibold' : 'text-charcoal/75 hover:bg-forest/5 hover:text-forest' }} rounded-full px-3.5 py-2 text-sm font-medium transition-colors">Refund</a>
                    @endif
                @else
                    <a href="{{ route('register', ['role' => 'umkm']) }}" class="rounded-full px-3.5 py-2 text-sm font-medium text-charcoal/75 transition-colors hover:bg-forest/5 hover:text-forest">Jual di RANAYA</a>
                @endauth
            </nav>

            <div class="hidden items-center gap-2 lg:flex">
                @auth
                    @if (auth()->user()->isCustomer() || auth()->user()->isUmkm())
                        <a href="{{ route('chat.index') }}" class="relative flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-forest transition-colors hover:border-forest/30" aria-label="Pesan masuk">
                            <x-icon name="message-square" class="h-[18px] w-[18px]" />
                            @if ($unreadChatCount > 0)
                                <span class="absolute -right-1.5 -top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-forest px-1 text-[10px] font-bold text-ivory">{{ $unreadChatCount > 99 ? '99+' : $unreadChatCount }}</span>
                            @endif
                        </a>
                    @endif
                    <x-notification-bell />
                    @if (auth()->user()->isCustomer())
                        <a href="{{ route('wishlist.index') }}" class="{{ request()->routeIs('wishlist.*') ? 'border-forest bg-sage/50' : 'border-line bg-white' }} relative flex h-10 w-10 items-center justify-center rounded-xl border text-forest transition-colors hover:border-forest/30" aria-label="Favorit & toko diikuti">
                            <x-icon name="heart" class="h-[18px] w-[18px]" />
                        </a>
                        <x-cart-button />
                    @endif

                    <div x-data="{ open: false }" class="relative">
                        <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-xl border border-line bg-white px-3 py-2 text-sm font-medium text-charcoal transition-colors hover:border-forest/30" aria-haspopup="true" :aria-expanded="open">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-sage text-[11px] font-bold text-forest">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                            <span class="max-w-[9rem] truncate">{{ auth()->user()->name }}</span>
                            <x-icon name="chevron-down" class="h-4 w-4 text-muted" />
                        </button>
                        <div x-cloak x-show="open" @click.outside="open = false" x-transition class="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-line bg-white p-1.5 shadow-soft">
                            <p class="px-3 py-2 text-xs text-muted">{{ ucfirst(auth()->user()->role) }} · {{ auth()->user()->email }}</p>
                            @if (auth()->user()->isCustomer())
                                <a href="{{ route('orders.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-charcoal hover:bg-forest/5"><x-icon name="package" class="h-4 w-4" /> Pesanan saya</a>
                                <a href="{{ route('refunds.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-charcoal hover:bg-forest/5"><x-icon name="rotate-ccw" class="h-4 w-4" /> Pusat Refund</a>
                                <a href="{{ route('demands.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-charcoal hover:bg-forest/5"><x-icon name="clipboard-list" class="h-4 w-4" /> Permintaan saya</a>
                                <a href="{{ route('wishlist.index') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-charcoal hover:bg-forest/5"><x-icon name="heart" class="h-4 w-4" /> Favorit &amp; toko</a>
                                <a href="{{ route('chat.index') }}" class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm text-charcoal hover:bg-forest/5">
                                    <span class="flex items-center gap-2"><x-icon name="message-square" class="h-4 w-4" /> Pesan masuk</span>
                                    @if ($unreadChatCount > 0)
                                        <span class="rounded-full bg-forest px-1.5 py-0.5 text-[10px] font-bold text-ivory">{{ $unreadChatCount }}</span>
                                    @endif
                                </a>
                                <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-charcoal hover:bg-forest/5"><x-icon name="user" class="h-4 w-4" /> Profil &amp; alamat</a>
                            @elseif (auth()->user()->isUmkm())
                                <a href="{{ route('umkm.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-charcoal hover:bg-forest/5"><x-icon name="layout-dashboard" class="h-4 w-4" /> Dashboard UMKM</a>
                            @else
                                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-charcoal hover:bg-forest/5"><x-icon name="shield-check" class="h-4 w-4" /> Dashboard admin</a>
                            @endif
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-red-600 hover:bg-red-50"><x-icon name="log-out" class="h-4 w-4" /> Keluar</button>
                            </form>
                        </div>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="btn-ghost">Masuk</a>
                    <a href="{{ route('register') }}" class="btn-primary">Daftar</a>
                @endauth
            </div>

            @auth
                <div class="flex items-center gap-2 lg:hidden">
                    <x-notification-bell />
                    @if (auth()->user()->isCustomer())
                        <a href="{{ route('wishlist.index') }}" class="relative flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-forest transition-colors hover:border-forest/30" aria-label="Favorit & toko diikuti">
                            <x-icon name="heart" class="h-[18px] w-[18px]" />
                        </a>
                        <x-cart-button />
                    @endif
                </div>
            @endauth

            <button type="button" @click="open = !open" class="flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-forest lg:hidden" :aria-expanded="open" aria-label="Buka menu">
                <span x-show="!open"><x-icon name="menu" class="h-5 w-5" /></span>
                <span x-show="open" x-cloak><x-icon name="x" class="h-5 w-5" /></span>
            </button>
        </div>

        <div x-cloak x-show="open" x-transition class="border-t border-line bg-ivory px-5 pb-6 pt-3 lg:hidden">
            <form method="GET" action="{{ route('catalog.index') }}" class="relative mb-3">
                <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                <input type="search" name="q" value="{{ request()->routeIs('catalog.*') ? request('q') : '' }}" placeholder="Cari produk atau UMKM..." class="input bg-white py-2 pl-10 text-sm" aria-label="Cari produk">
            </form>
            <nav class="flex flex-col gap-1" aria-label="Navigasi seluler">
                <a href="{{ route('catalog.index') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Katalog</a>
                <a href="{{ route('map.index') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Peta UMKM</a>
                @if (! auth()->check() || auth()->user()->isCustomer())
                    <a href="{{ route('demands.index') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Permintaan</a>
                @endif
                @auth
                    <a href="{{ route('notifications.index') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Notifikasi</a>
                    @if (auth()->user()->isCustomer())
                        <a href="{{ route('cart.index') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Keranjang ({{ app(\App\Services\CartService::class)->count() }})</a>
                        <a href="{{ route('orders.index') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Pesanan saya</a>
                        <a href="{{ route('refunds.index') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Pusat Refund</a>
                        <a href="{{ route('wishlist.index') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Favorit &amp; toko</a>
                        <a href="{{ route('chat.index') }}" class="flex items-center justify-between rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">
                            <span>Pesan masuk</span>
                            @if ($unreadChatCount > 0)
                                <span class="rounded-full bg-forest px-2 py-0.5 text-[10px] font-bold text-ivory">{{ $unreadChatCount }}</span>
                            @endif
                        </a>
                        <a href="{{ route('profile.edit') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Profil &amp; alamat</a>
                    @elseif (auth()->user()->isUmkm())
                        <a href="{{ route('umkm.dashboard') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Dashboard UMKM</a>
                    @else
                        <a href="{{ route('admin.dashboard') }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Dashboard admin</a>
                    @endif
                @else
                    <a href="{{ route('register', ['role' => 'umkm']) }}" class="rounded-xl px-3 py-2.5 text-sm font-medium text-charcoal hover:bg-forest/5">Jual di RANAYA</a>
                @endauth

                <button type="button" onclick="installRanaya()" class="install-app mt-1 flex items-center gap-2 rounded-xl px-3 py-2.5 text-left text-sm font-medium text-forest hover:bg-forest/5">
                    <x-icon name="download" class="h-4 w-4" /> Pasang aplikasi
                </button>
            </nav>

            <div class="mt-4 flex flex-col gap-2 border-t border-line pt-4">
                @auth
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn-outline w-full">Keluar</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn-outline w-full">Masuk</a>
                    <a href="{{ route('register') }}" class="btn-primary w-full">Daftar</a>
                @endauth
            </div>
        </div>
    </header>

    @if (session('success') || session('error') || $errors->any())
        <div class="container-page mt-5">
            @include('partials.flash')
        </div>
    @endif

    <main class="flex-1 pb-16 lg:pb-0">
        @yield('content')
    </main>

    <footer class="mt-20 border-t border-line bg-white">
        <div class="container-page grid gap-10 py-12 pb-28 md:grid-cols-[1.4fr_1fr_1fr_1fr] lg:pb-12">
            <div>
                <div class="flex items-center gap-2.5">
                    @if ($cmsLogoUrl)
                        <img src="{{ $cmsLogoUrl }}" alt="RANAYA" class="h-9 w-9 rounded-xl object-contain bg-ivory p-0.5 border border-line" />
                    @else
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-forest text-ivory">
                            <x-icon name="leaf" class="h-[18px] w-[18px]" />
                        </span>
                    @endif
                    <span class="font-serif text-2xl text-forest">RANAYA</span>
                </div>
                <p class="mt-4 max-w-xs text-sm leading-relaxed text-muted">{{ $cms['footer_tagline'] ?? 'Local Roots. Greater Possibilities. Menghubungkan UMKM Bogor dengan pelanggan dan peluang yang lebih besar.' }}</p>
            </div>

            <div>
                <p class="eyebrow">Jelajahi</p>
                <ul class="mt-3 space-y-2 text-sm text-charcoal/70">
                    <li><a href="{{ route('catalog.index') }}" class="hover:text-forest">Katalog produk</a></li>
                    <li><a href="{{ route('map.index') }}" class="hover:text-forest">Peta UMKM Bogor</a></li>
                    <li><x-demand-link class="hover:text-forest" icon="" /></li>
                </ul>
            </div>

            @auth
                @if (auth()->user()->isUmkm())
                    <div>
                        <p class="eyebrow">Ruang usaha</p>
                        <ul class="mt-3 space-y-2 text-sm text-charcoal/70">
                            <li><a href="{{ route('umkm.dashboard') }}" class="hover:text-forest">Dashboard usaha</a></li>
                            <li><a href="{{ route('umkm.finance.index') }}" class="hover:text-forest">Catatan keuangan</a></li>
                            <li><a href="{{ route('umkm.demands.index') }}" class="hover:text-forest">Permintaan pelanggan</a></li>
                        </ul>
                    </div>
                @elseif (auth()->user()->isAdmin())
                    <div>
                        <p class="eyebrow">Panel admin</p>
                        <ul class="mt-3 space-y-2 text-sm text-charcoal/70">
                            <li><a href="{{ route('admin.businesses.index') }}" class="hover:text-forest">Verifikasi UMKM</a></li>
                            <li><a href="{{ route('admin.reports.index') }}" class="hover:text-forest">Laporan customer</a></li>
                            <li><a href="{{ route('admin.transactions.index') }}" class="hover:text-forest">Transaksi platform</a></li>
                        </ul>
                    </div>
                @else
                    <div>
                        <p class="eyebrow">Akun Anda</p>
                        <ul class="mt-3 space-y-2 text-sm text-charcoal/70">
                            <li><a href="{{ route('orders.index') }}" class="hover:text-forest">Pesanan saya</a></li>
                            <li><a href="{{ route('cart.index') }}" class="hover:text-forest">Keranjang belanja</a></li>
                            <li><a href="{{ route('notifications.index') }}" class="hover:text-forest">Notifikasi</a></li>
                        </ul>
                    </div>
                @endif
            @else
                <div>
                    <p class="eyebrow">Untuk UMKM</p>
                    <ul class="mt-3 space-y-2 text-sm text-charcoal/70">
                        <li><a href="{{ route('register', ['role' => 'umkm']) }}" class="hover:text-forest">Gabung sebagai UMKM</a></li>
                        <li><a href="{{ route('login') }}" class="hover:text-forest">Masuk ke dashboard</a></li>
                    </ul>
                </div>
            @endauth

            <div>
                <p class="eyebrow">Area &amp; Kontak</p>
                <p class="mt-3 flex items-start gap-2 text-sm text-charcoal/70"><x-icon name="map-pin" class="mt-0.5 h-4 w-4 text-forest" /> {{ $cms['footer_city'] ?? 'Bogor, Jawa Barat' }}</p>
                <div class="mt-2.5 space-y-1 text-xs text-muted">
                    <p>Email: <span class="font-medium text-charcoal">{{ $cms['footer_email'] ?? 'halo@ranaya.id' }}</span></p>
                    <p>WhatsApp: <span class="font-medium text-charcoal">{{ $cms['footer_whatsapp'] ?? '0812-8000-2026' }}</span></p>
                    <p>Instagram: <span class="font-medium text-charcoal">{{ $cms['footer_instagram'] ?? '@ranaya.bogor' }}</span></p>
                </div>
            </div>
        </div>
        <div class="border-t border-line">
            <div class="container-page flex flex-col items-start justify-between gap-2 py-5 text-xs text-muted sm:flex-row sm:items-center">
                <p>{{ $cms['footer_copyright'] ?? '© '.date('Y').' RANAYA. Dibangun untuk UMKM lokal.' }}</p>
                <p>Demand-to-Production Matching · Bogor</p>
            </div>
        </div>
    </footer>

    <x-mobile-tabbar />

    @stack('scripts')
</body>
</html>
