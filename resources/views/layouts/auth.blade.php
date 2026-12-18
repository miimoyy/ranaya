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
    <div class="grid min-h-screen lg:grid-cols-[1.06fr_1fr]">
        <aside class="relative hidden overflow-hidden bg-forest p-12 text-ivory lg:flex lg:flex-col lg:justify-between">
            <div class="pointer-events-none absolute -right-24 -top-24 h-80 w-80 rounded-full bg-amber/15 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 -left-24 h-80 w-80 rounded-full bg-sage/10 blur-3xl"></div>
            <div class="absolute inset-0 opacity-[0.06]" style="background-image: radial-gradient(circle at 1px 1px, #F7F5F0 1px, transparent 0); background-size: 26px 26px;"></div>

            <div class="relative flex items-center justify-between">
                <a href="{{ route('home') }}" class="group flex items-center gap-3">
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-ivory/10 text-ivory ring-1 ring-ivory/15 transition group-hover:bg-ivory/20">
                        <x-icon name="leaf" class="h-5 w-5" />
                    </span>
                    <div>
                        <span class="block font-serif text-3xl leading-none">RANAYA</span>
                        <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.22em] text-ivory/60">Bogor Local Ecosystem</span>
                    </div>
                </a>
                <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 rounded-full border border-ivory/20 px-3.5 py-1.5 text-xs font-medium text-ivory/80 transition hover:bg-ivory/10">
                    <x-icon name="arrow-left" class="h-3.5 w-3.5" /> Beranda
                </a>
            </div>

            <div class="relative my-auto max-w-lg py-10">
                <span class="inline-flex items-center gap-2 rounded-full bg-ivory/10 px-3.5 py-1.5 text-[11px] font-semibold uppercase tracking-[0.18em] text-amber ring-1 ring-amber/30">
                    <span class="pulse-dot h-1.5 w-1.5 rounded-full bg-amber"></span>
                    Local Roots · Greater Possibilities
                </span>
                <h1 class="mt-6 font-serif text-4xl leading-[1.12] xl:text-5xl">Belanja karya lokal,<br>tumbuh bersama UMKM Bogor.</h1>
                <p class="mt-4 text-base leading-relaxed text-ivory/75">Satu platform untuk belanja presisi per produk, diskusi ulasan nyata pembeli, hingga pengadaan banyak produk melalui penawaran langsung dari pelaku UMKM.</p>

                <div class="mt-8 grid gap-3 sm:grid-cols-2">
                    <div class="animate-float rounded-2xl border border-ivory/15 bg-white/10 p-4 backdrop-blur-sm">
                        <div class="flex items-center gap-2 text-xs font-semibold text-amber">
                            <x-icon name="shield-check" class="h-4 w-4" /> Escrow Transparan
                        </div>
                        <p class="mt-1.5 text-xs leading-relaxed text-ivory/75">Pembayaran aman ditahan RANAYA hingga Anda mengonfirmasi penerimaan.</p>
                    </div>
                    <div class="animate-float-delayed rounded-2xl border border-ivory/15 bg-white/10 p-4 backdrop-blur-sm">
                        <div class="flex items-center gap-2 text-xs font-semibold text-amber">
                            <x-icon name="clipboard-list" class="h-4 w-4" /> Permintaan Multi-Produk
                        </div>
                        <p class="mt-1.5 text-xs leading-relaxed text-ivory/75">Butuh banyak jenis barang sekaligus? Buat permintaan &amp; bandingkan penawaran.</p>
                    </div>
                </div>
            </div>

            <div class="relative grid grid-cols-3 gap-4 border-t border-ivory/15 pt-6 text-sm">
                <div>
                    <p class="font-serif text-2xl">Discover</p>
                    <p class="mt-1 text-xs text-ivory/60">Filter katalog instan</p>
                </div>
                <div>
                    <p class="font-serif text-2xl">Verify</p>
                    <p class="mt-1 text-xs text-ivory/60">Ulasan pembeli asli</p>
                </div>
                <div>
                    <p class="font-serif text-2xl">Empower</p>
                    <p class="mt-1 text-xs text-ivory/60">Kolaborasi UMKM Bogor</p>
                </div>
            </div>
        </aside>

        <main class="flex items-center justify-center px-5 py-10 sm:px-10">
            <div class="animate-scale-in w-full max-w-md">
                <div class="mb-8 flex items-center justify-between lg:hidden">
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-forest text-ivory">
                            <x-icon name="leaf" class="h-[18px] w-[18px]" />
                        </span>
                        <span class="font-serif text-2xl text-forest">RANAYA</span>
                    </a>
                    <a href="{{ route('home') }}" class="link text-xs">Ke beranda</a>
                </div>

                @if (session('success') || session('error') || $errors->any())
                    <div class="mb-6 space-y-4">
                        @include('partials.flash')
                    </div>
                @endif

                <div class="rounded-3xl border border-line bg-white p-6 shadow-soft sm:p-8">
                    @yield('content')
                </div>
            </div>
        </main>
    </div>
</body>
</html>
