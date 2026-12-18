<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>document.documentElement.classList.add('js');</script>
    <title>@yield('title', 'Masuk') — RANAYA</title>
    @php
        $cmsFaviconUrl = ! empty($cms['site_favicon_path']) ? Storage::url($cms['site_favicon_path']) : '/icons/favicon-32.png';
        $cmsLogoUrl = ! empty($cms['site_logo_path']) ? Storage::url($cms['site_logo_path']) : null;
    @endphp
    <link rel="icon" href="{{ $cmsFaviconUrl }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ $cmsFaviconUrl }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-ivory antialiased">
    <div class="grid min-h-screen lg:grid-cols-[1.02fr_1fr]">
        {{-- Left Section: Spacious Luxury Atelier & E-Commerce Motion Stage --}}
        <aside class="relative hidden overflow-hidden bg-gradient-to-br from-forest via-forest to-[#0f2925] p-12 text-ivory lg:flex lg:flex-col lg:justify-between xl:p-14">
            {{-- Ambient Drifting Luxury Auras --}}
            <div class="animate-orbit pointer-events-none absolute -right-24 -top-24 h-96 w-96 rounded-full bg-amber/20 blur-3xl"></div>
            <div class="animate-orbit-reverse pointer-events-none absolute -bottom-28 -left-24 h-[26rem] w-[26rem] rounded-full bg-sage/15 blur-3xl"></div>
            <div class="pointer-events-none absolute inset-0 opacity-[0.045]" style="background-image: radial-gradient(circle at 1px 1px, #F7F5F0 1px, transparent 0); background-size: 32px 32px;"></div>

            {{-- Subtle Architectural Rings --}}
            <div class="pointer-events-none absolute left-1/2 top-1/2 h-[34rem] w-[34rem] -translate-x-1/2 -translate-y-1/2 rounded-full border border-ivory/[0.06]"></div>
            <div class="pointer-events-none absolute left-1/2 top-1/2 h-[24rem] w-[24rem] -translate-x-1/2 -translate-y-1/2 rounded-full border border-amber/10"></div>

            {{-- Top Minimal Brand Bar --}}
            <div class="relative z-10 flex items-center justify-between">
                <a href="{{ route('home') }}" class="group inline-flex items-center gap-3">
                    @if ($cmsLogoUrl)
                        <img src="{{ $cmsLogoUrl }}" alt="RANAYA" class="h-11 w-11 rounded-2xl object-contain bg-white/95 p-1 ring-1 ring-white/20 transition duration-300 group-hover:scale-105" />
                    @else
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-white/10 text-ivory ring-1 ring-white/20 backdrop-blur-md transition duration-300 group-hover:scale-105 group-hover:bg-white/15">
                            <x-icon name="leaf" class="h-5 w-5 text-amber-300" />
                        </span>
                    @endif
                    <div>
                        <span class="block font-serif text-3xl leading-none tracking-tight text-white">RANAYA</span>
                        <span class="mt-1 block text-[10px] font-semibold uppercase tracking-[0.26em] text-ivory/55">Bogor Flagship Market</span>
                    </div>
                </a>

                <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/5 px-4 py-2 text-xs font-medium text-ivory/85 backdrop-blur transition hover:border-white/30 hover:bg-white/10">
                    <x-icon name="arrow-left" class="h-3.5 w-3.5" /> Beranda
                </a>
            </div>

            {{-- Centerpiece: Clean Headline + Interactive Animated Luxury E-Commerce Stage --}}
            <div
                class="relative z-10 my-auto mx-auto w-full max-w-md py-8"
                x-data="{
                    active: 0,
                    slides: [
                        {
                            tag: 'Kurasi Karya Lokal',
                            title: 'Produk Asli Bogor',
                            desc: 'Dipilih langsung dari perajin & produsen UMKM terverifikasi.',
                            metricLabel: 'Jaminan Keaslian',
                            metricValue: '100% Kurasi UMKM',
                            pill: 'Terverifikasi',
                            icon: 'sparkles'
                        },
                        {
                            tag: 'Transaksi Transparan',
                            title: 'Langsung ke UMKM',
                            desc: 'Pembayaran langsung masuk ke toko UMKM dengan rincian komisi dan hak refund yang jelas.',
                            metricLabel: 'Alur Pembayaran',
                            metricValue: 'Langsung & Terlindungi',
                            pill: 'Direct UMKM',
                            icon: 'shield-check'
                        },
                        {
                            tag: 'Pengadaan Cerdas',
                            title: 'Permintaan Multi-Produk',
                            desc: 'Bandingkan penawaran kompetitif UMKM sesuai budget & jadwal Anda.',
                            metricLabel: 'Alur Pengadaan',
                            metricValue: 'Transparan & Cepat',
                            pill: 'Penawaran Langsung',
                            icon: 'layers'
                        }
                    ],
                    init() {
                        setInterval(() => {
                            this.active = (this.active + 1) % this.slides.length;
                        }, 4200);
                    }
                }"
            >
                <div class="text-center">
                    <p class="inline-flex items-center gap-2 rounded-full border border-amber/30 bg-white/5 px-3.5 py-1 text-[10px] font-semibold uppercase tracking-[0.22em] text-amber-300 backdrop-blur">
                        <span class="pulse-dot h-1.5 w-1.5 rounded-full bg-amber-300"></span>
                        Local Roots · Greater Possibilities
                    </p>
                    <h1 class="mt-5 font-serif text-4xl leading-[1.12] text-white xl:text-[2.75rem]">
                        Belanja dengan rasa tenang,<br>
                        <span class="text-amber-300">dukung karya lokal.</span>
                    </h1>
                </div>

                {{-- Floating Luxury Showcase Stage --}}
                <div class="relative mt-10 px-3">
                    {{-- Top-right subtle floating badge --}}
                    <div class="animate-float pointer-events-none absolute -right-2 -top-4 z-20 inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1.5 text-[11px] font-semibold text-white shadow-lg backdrop-blur-md">
                        <x-icon name="truck" class="h-3.5 w-3.5 text-amber-300" /> Live Tracking
                    </div>

                    {{-- Glass Showcase Card --}}
                    <div class="luxury-sheen relative min-h-[13.5rem] overflow-hidden rounded-3xl border border-white/20 bg-white/[0.09] p-6 shadow-2xl backdrop-blur-xl">
                        <template x-for="(slide, idx) in slides" :key="idx">
                            <div
                                x-show="active === idx"
                                x-transition:enter="transition ease-out duration-500"
                                x-transition:enter-start="opacity-0 translate-y-3"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-300 absolute inset-6"
                                x-transition:leave-start="opacity-100 translate-y-0"
                                x-transition:leave-end="opacity-0 -translate-y-3"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10px] font-bold uppercase tracking-[0.2em] text-amber-300" x-text="slide.tag"></span>
                                    <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-semibold text-ivory" x-text="slide.pill"></span>
                                </div>

                                <h2 class="mt-3 font-serif text-2xl text-white" x-text="slide.title"></h2>
                                <p class="mt-2 text-xs leading-relaxed text-ivory/75" x-text="slide.desc"></p>

                                <div class="mt-5 flex items-center justify-between border-t border-white/15 pt-4 text-xs">
                                    <span class="text-ivory/60" x-text="slide.metricLabel"></span>
                                    <span class="font-semibold text-amber-300" x-text="slide.metricValue"></span>
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- Bottom-left subtle floating badge --}}
                    <div class="animate-float-delayed pointer-events-none absolute -bottom-4 left-0 z-20 inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-forest-700/90 px-3 py-1.5 text-[11px] font-semibold text-ivory shadow-lg backdrop-blur-md">
                        <x-icon name="shield-check" class="h-3.5 w-3.5 text-amber-300" /> Direct UMKM · Terlindungi
                    </div>
                </div>

                {{-- Minimal Interactive Stage Dots --}}
                <div class="mt-9 flex items-center justify-center gap-2">
                    <template x-for="(slide, idx) in slides" :key="'dot-'+idx">
                        <button
                            type="button"
                            @click="active = idx"
                            :aria-label="'Lihat highlight ' + (idx + 1)"
                            class="h-1.5 rounded-full transition-all duration-300"
                            :class="active === idx ? 'w-8 bg-amber-300' : 'w-2 bg-white/25 hover:bg-white/45'"
                        ></button>
                    </template>
                </div>
            </div>

            {{-- Quiet Minimal Signature Footer --}}
            <div class="relative z-10 flex items-center justify-between border-t border-white/10 pt-5 text-xs text-ivory/55">
                <span>Ekosistem Digital UMKM Bogor</span>
                <span>Kurasi · Transaksi · Kolaborasi</span>
            </div>
        </aside>

        {{-- Right Section: Crisp Ivory & Glass Auth Card --}}
        <main class="relative flex items-center justify-center overflow-y-auto bg-gradient-to-br from-ivory via-ivory to-sage/35 px-5 py-8 sm:px-10 sm:py-12">
            <div class="pointer-events-none absolute right-0 top-0 h-72 w-72 rounded-full bg-amber/10 blur-3xl"></div>

            <div class="animate-scale-in relative w-full @yield('container_width', 'max-w-[28rem]')">
                <div class="mb-6 flex items-center justify-between lg:hidden">
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5">
                        @if ($cmsLogoUrl)
                            <img src="{{ $cmsLogoUrl }}" alt="RANAYA" class="h-9 w-9 rounded-xl object-contain bg-white p-0.5 shadow-sm border border-line" />
                        @else
                            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-forest text-ivory shadow-sm">
                                <x-icon name="leaf" class="h-[18px] w-[18px]" />
                            </span>
                        @endif
                        <span class="font-serif text-2xl text-forest">RANAYA</span>
                    </a>
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-1 rounded-full border border-line bg-white px-3 py-1.5 text-xs font-semibold text-forest">
                        <x-icon name="arrow-left" class="h-3.5 w-3.5" /> Beranda
                    </a>
                </div>

                @if (session('success') || session('error') || $errors->any())
                    <div class="mb-5 space-y-3">
                        @include('partials.flash')
                    </div>
                @endif

                <div class="rounded-[1.75rem] border border-line/90 bg-white/95 p-6 shadow-elevated backdrop-blur sm:p-8">
                    @yield('content')
                </div>
            </div>
        </main>
    </div>
</body>
</html>
