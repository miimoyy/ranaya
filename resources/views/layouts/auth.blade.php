<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>document.documentElement.classList.add('js');</script>
    <title>@yield('title', 'Masuk') — RANAYA</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-ivory">
    <div class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
        <aside class="relative hidden overflow-hidden bg-forest p-12 text-ivory lg:flex lg:flex-col lg:justify-between">
            <div class="absolute inset-0 opacity-[0.07]" style="background-image: radial-gradient(circle at 1px 1px, #F7F5F0 1px, transparent 0); background-size: 26px 26px;"></div>
            <div class="relative">
                <a href="{{ route('home') }}" class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-ivory/10 text-ivory">
                        <x-icon name="leaf" class="h-5 w-5" />
                    </span>
                    <span class="font-serif text-3xl">RANAYA</span>
                </a>
                <p class="mt-3 max-w-sm text-sm leading-relaxed text-ivory/60">Local Roots. Greater Possibilities.</p>
            </div>

            <div class="relative max-w-lg">
                <p class="eyebrow text-amber">Demand-to-Production Matching</p>
                <h1 class="mt-5 font-serif text-4xl leading-[1.15] xl:text-5xl">Permintaan dulu,<br>produksi kemudian.</h1>
                <p class="mt-5 text-base leading-relaxed text-ivory/70">Customer mengajukan kebutuhan, UMKM Bogor menawar, dan penawaran terpilih otomatis menjadi pesanan. Satu ekosistem untuk menemukan, mengelola, dan bertumbuh.</p>
            </div>

            <div class="relative grid grid-cols-3 gap-4 border-t border-ivory/15 pt-6 text-sm">
                <div>
                    <p class="font-serif text-2xl">Discover</p>
                    <p class="mt-1 text-ivory/55">Katalog UMKM</p>
                </div>
                <div>
                    <p class="font-serif text-2xl">Manage</p>
                    <p class="mt-1 text-ivory/55">Produk & keuangan</p>
                </div>
                <div>
                    <p class="font-serif text-2xl">Grow</p>
                    <p class="mt-1 text-ivory/55">Insight penjualan</p>
                </div>
            </div>
        </aside>

        <main class="flex items-center justify-center px-5 py-10 sm:px-10">
            <div class="w-full max-w-md">
                <a href="{{ route('home') }}" class="mb-8 inline-flex items-center gap-2.5 lg:hidden">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-forest text-ivory">
                        <x-icon name="leaf" class="h-[18px] w-[18px]" />
                    </span>
                    <span class="font-serif text-2xl text-forest">RANAYA</span>
                </a>

                <div class="mb-6 space-y-4">
                    @include('partials.flash')
                </div>

                @yield('content')
            </div>
        </main>
    </div>
</body>
</html>
