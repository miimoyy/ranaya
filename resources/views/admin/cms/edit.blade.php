@extends('layouts.dashboard')

@section('title', 'Content Management System')
@section('heading', 'Content Management System')
@section('subheading', 'Kelola identitas visual (logo & favicon), teks hero, banner promosi, sorotan event tahunan, pilar kepercayaan, dan footer secara terpusat.')

@section('content')
    <div
        x-data="{
            tab: 'brand',
            logoPreview: @js(! empty($cmsData['site_logo_path']) ? Storage::url($cmsData['site_logo_path']) : null),
            faviconPreview: @js(! empty($cmsData['site_favicon_path']) ? Storage::url($cmsData['site_favicon_path']) : null),
            heroPreview: @js(! empty($cmsData['hero_image_path']) ? Storage::url($cmsData['hero_image_path']) : null),
            updatePreview(event, key) {
                const file = event.target.files && event.target.files[0];
                if (!file) return;
                if (this[key] && this[key].startsWith('blob:')) {
                    URL.revokeObjectURL(this[key]);
                }
                this[key] = URL.createObjectURL(file);
            }
        }"
        class="space-y-6"
    >
        <div class="dash-panel flex flex-wrap items-center justify-between gap-4 p-5">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="tab = 'brand'" :class="tab === 'brand' ? 'bg-forest text-ivory shadow-sm' : 'bg-ivory text-charcoal hover:bg-forest/5'" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition">
                    <x-icon name="image" class="h-4 w-4" />
                    Logo &amp; Favicon
                </button>
                <button type="button" @click="tab = 'hero'" :class="tab === 'hero' ? 'bg-forest text-ivory shadow-sm' : 'bg-ivory text-charcoal hover:bg-forest/5'" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition">
                    <x-icon name="sparkles" class="h-4 w-4" />
                    Hero &amp; Banner Beranda
                </button>
                <button type="button" @click="tab = 'announcement'" :class="tab === 'announcement' ? 'bg-forest text-ivory shadow-sm' : 'bg-ivory text-charcoal hover:bg-forest/5'" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition">
                    <x-icon name="megaphone" class="h-4 w-4" />
                    Announcement Bar
                </button>
                <button type="button" @click="tab = 'spotlight'" :class="tab === 'spotlight' ? 'bg-forest text-ivory shadow-sm' : 'bg-ivory text-charcoal hover:bg-forest/5'" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition">
                    <x-icon name="shield-check" class="h-4 w-4" />
                    Event &amp; Pilar Kepercayaan
                </button>
                <button type="button" @click="tab = 'footer'" :class="tab === 'footer' ? 'bg-forest text-ivory shadow-sm' : 'bg-ivory text-charcoal hover:bg-forest/5'" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition">
                    <x-icon name="building-storefront" class="h-4 w-4" />
                    Footer &amp; Kontak
                </button>
            </div>

            <div class="flex items-center gap-2.5">
                <a href="{{ route('home') }}" target="_blank" class="btn-outline !py-2 !text-xs">
                    Lihat Storefront
                    <x-icon name="arrow-up-right" class="h-3.5 w-3.5" />
                </a>
                <form method="POST" action="{{ route('admin.cms.reset') }}" onsubmit="return confirm('Kembalikan seluruh logo, favicon, gambar, dan teks CMS ke setelan default RANAYA?');">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                        Reset Default
                    </button>
                </form>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.cms.update') }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PATCH')

            {{-- TAB: LOGO & FAVICON --}}
            <div x-show="tab === 'brand'" class="dash-panel space-y-6 p-6">
                <div class="border-b border-line pb-4">
                    <h2 class="font-serif text-2xl text-forest">Identitas Brand (Logo &amp; Favicon)</h2>
                    <p class="mt-1 text-xs text-muted">Unggah logo dan favicon resmi agar otomatis tampil di header, footer, halaman login/register, dashboard, dan tab browser.</p>
                </div>

                <div class="grid gap-6 md:grid-cols-2">
                    {{-- LOGO UPLOAD + PREVIEW --}}
                    <div class="rounded-2xl border border-line bg-ivory/50 p-5 space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-bold text-forest">Logo Website</h3>
                                <p class="mt-0.5 text-xs text-muted">Format JPG, PNG, WebP, atau SVG (maks. 2 MB). Disarankan rasio 1:1.</p>
                            </div>
                            <span class="badge-forest">Header &amp; Sidebar</span>
                        </div>

                        <div class="flex items-center gap-4 rounded-2xl border border-dashed border-forest/25 bg-white p-4">
                            <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-line bg-ivory">
                                <template x-if="logoPreview">
                                    <img :src="logoPreview" alt="Preview Logo RANAYA" class="h-full w-full object-contain p-1" />
                                </template>
                                <template x-if="!logoPreview">
                                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-forest text-ivory">
                                        <x-icon name="leaf" class="h-6 w-6" />
                                    </div>
                                </template>
                            </div>
                            <div class="min-w-0 flex-1 space-y-2">
                                <p class="text-xs font-semibold text-forest" x-text="logoPreview ? 'Pratinjau Gambar Logo' : 'Menggunakan Ikon Default RANAYA'"></p>
                                <input
                                    type="file"
                                    name="site_logo"
                                    accept="image/*"
                                    @change="updatePreview($event, 'logoPreview')"
                                    class="block w-full text-xs text-charcoal file:mr-3 file:rounded-lg file:border-0 file:bg-forest file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ivory hover:file:bg-forest-dark"
                                />
                            </div>
                        </div>

                        @if (! empty($cmsData['site_logo_path']))
                            <label class="flex items-center justify-between rounded-xl border border-rose-200 bg-rose-50/70 px-3.5 py-2.5 text-xs font-semibold text-rose-700 cursor-pointer">
                                <span>Hapus logo kustom dan kembalikan ke ikon default</span>
                                <input type="checkbox" name="remove_site_logo" value="1" class="rounded border-rose-300 text-rose-600 focus:ring-rose-500" />
                            </label>
                        @endif
                    </div>

                    {{-- FAVICON UPLOAD + PREVIEW --}}
                    <div class="rounded-2xl border border-line bg-ivory/50 p-5 space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-bold text-forest">Favicon Website</h3>
                                <p class="mt-0.5 text-xs text-muted">Ikon kecil pada tab browser. Mendukung PNG, ICO, SVG, atau WebP (maks. 1 MB).</p>
                            </div>
                            <span class="badge-amber">Tab Browser</span>
                        </div>

                        <div class="flex items-center gap-4 rounded-2xl border border-dashed border-forest/25 bg-white p-4">
                            <div class="flex flex-col items-center gap-2 shrink-0">
                                <div class="flex h-16 w-16 items-center justify-center overflow-hidden rounded-xl border border-line bg-ivory">
                                    <img :src="faviconPreview || '/icons/favicon-32.png'" alt="Preview Favicon RANAYA" class="h-12 w-12 object-contain" />
                                </div>
                                <div class="inline-flex items-center gap-1.5 rounded-md border border-line bg-ivory px-2 py-0.5 text-[10px] text-muted">
                                    <img :src="faviconPreview || '/icons/favicon-32.png'" alt="Favicon 16px" class="h-3.5 w-3.5 object-contain" />
                                    <span>RANAYA</span>
                                </div>
                            </div>
                            <div class="min-w-0 flex-1 space-y-2">
                                <p class="text-xs font-semibold text-forest" x-text="faviconPreview ? 'Pratinjau Gambar Favicon' : 'Menggunakan Favicon Default'"></p>
                                <input
                                    type="file"
                                    name="site_favicon"
                                    accept=".ico,.png,.jpg,.jpeg,.webp,.svg,image/*"
                                    @change="updatePreview($event, 'faviconPreview')"
                                    class="block w-full text-xs text-charcoal file:mr-3 file:rounded-lg file:border-0 file:bg-forest file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ivory hover:file:bg-forest-dark"
                                />
                            </div>
                        </div>

                        @if (! empty($cmsData['site_favicon_path']))
                            <label class="flex items-center justify-between rounded-xl border border-rose-200 bg-rose-50/70 px-3.5 py-2.5 text-xs font-semibold text-rose-700 cursor-pointer">
                                <span>Hapus favicon kustom dan kembalikan ke default</span>
                                <input type="checkbox" name="remove_site_favicon" value="1" class="rounded border-rose-300 text-rose-600 focus:ring-rose-500" />
                            </label>
                        @endif
                    </div>
                </div>
            </div>

            {{-- TAB: HERO --}}
            <div x-show="tab === 'hero'" x-cloak class="dash-panel space-y-5 p-6">
                <div class="border-b border-line pb-4">
                    <h2 class="font-serif text-2xl text-forest">Hero &amp; Banner Beranda</h2>
                    <p class="mt-1 text-xs text-muted">Atur judul utama, ajakan bertindak (CTA), gambar banner hero, serta kartu sorotan Demand-to-Production.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="label">Eyebrow Badge</label>
                        <input type="text" name="hero_eyebrow" value="{{ old('hero_eyebrow', $cmsData['hero_eyebrow']) }}" class="input" required />
                    </div>
                    <div>
                        <label class="label">Headline Utama</label>
                        <input type="text" name="hero_title" value="{{ old('hero_title', $cmsData['hero_title']) }}" class="input" required />
                    </div>
                    <div>
                        <label class="label">Kata Highlight (Warna Amber)</label>
                        <input type="text" name="hero_highlight" value="{{ old('hero_highlight', $cmsData['hero_highlight']) }}" class="input" required />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">Subjudul / Deskripsi Hero</label>
                        <textarea name="hero_subtitle" rows="3" class="input" required>{{ old('hero_subtitle', $cmsData['hero_subtitle']) }}</textarea>
                    </div>
                    <div>
                        <label class="label">Teks Tombol Utama</label>
                        <input type="text" name="hero_primary_cta_text" value="{{ old('hero_primary_cta_text', $cmsData['hero_primary_cta_text']) }}" class="input" required />
                    </div>
                    <div>
                        <label class="label">URL Tombol Utama</label>
                        <input type="text" name="hero_primary_cta_url" value="{{ old('hero_primary_cta_url', $cmsData['hero_primary_cta_url']) }}" class="input font-mono text-xs" required />
                    </div>
                    <div>
                        <label class="label">Teks Tombol Sekunder</label>
                        <input type="text" name="hero_secondary_cta_text" value="{{ old('hero_secondary_cta_text', $cmsData['hero_secondary_cta_text']) }}" class="input" required />
                    </div>
                    <div>
                        <label class="label">URL Tombol Sekunder</label>
                        <input type="text" name="hero_secondary_cta_url" value="{{ old('hero_secondary_cta_url', $cmsData['hero_secondary_cta_url']) }}" class="input font-mono text-xs" required />
                    </div>

                    <div class="sm:col-span-2 rounded-2xl border border-dashed border-forest/25 bg-ivory/60 p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <p class="text-sm font-semibold text-forest">Banner Visual Hero Kustom (Opsional)</p>
                                <p class="text-xs text-muted">Ditampilkan di sisi kanan atas kartu Demand-to-Production di halaman Beranda (JPG/PNG/WebP/SVG maks 2 MB).</p>
                            </div>
                            <input
                                type="file"
                                name="hero_image"
                                accept="image/*"
                                @change="updatePreview($event, 'heroPreview')"
                                class="text-xs text-charcoal file:mr-3 file:rounded-lg file:border-0 file:bg-forest file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ivory hover:file:bg-forest-dark"
                            />
                        </div>

                        <template x-if="heroPreview">
                            <div class="overflow-hidden rounded-2xl border border-line bg-white p-2">
                                <img :src="heroPreview" alt="Preview Banner Hero" class="h-44 w-full rounded-xl object-cover" />
                            </div>
                        </template>

                        @if (! empty($cmsData['hero_image_path']))
                            <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-rose-700 cursor-pointer">
                                <input type="checkbox" name="remove_hero_image" value="1" class="rounded border-line text-rose-600 focus:ring-rose-500" />
                                Hapus banner hero terpasang
                            </label>
                        @endif
                    </div>
                </div>

                <div class="border-t border-line pt-5">
                    <h3 class="text-sm font-bold text-forest">Kartu Kanan Hero (Demand-to-Production &amp; 3 Langkah)</h3>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label">Eyebrow Kartu</label>
                            <input type="text" name="hero_card_eyebrow" value="{{ old('hero_card_eyebrow', $cmsData['hero_card_eyebrow']) }}" class="input" required />
                        </div>
                        <div>
                            <label class="label">Judul Kartu</label>
                            <input type="text" name="hero_card_title" value="{{ old('hero_card_title', $cmsData['hero_card_title']) }}" class="input" required />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Deskripsi Kartu</label>
                            <textarea name="hero_card_desc" rows="2" class="input" required>{{ old('hero_card_desc', $cmsData['hero_card_desc']) }}</textarea>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="label">Langkah 1 Label</label>
                                <input type="text" name="hero_step_1_label" value="{{ old('hero_step_1_label', $cmsData['hero_step_1_label']) }}" class="input text-xs" required />
                            </div>
                            <div>
                                <label class="label">Langkah 1 Nilai</label>
                                <input type="text" name="hero_step_1_value" value="{{ old('hero_step_1_value', $cmsData['hero_step_1_value']) }}" class="input text-xs" required />
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="label">Langkah 2 Label</label>
                                <input type="text" name="hero_step_2_label" value="{{ old('hero_step_2_label', $cmsData['hero_step_2_label']) }}" class="input text-xs" required />
                            </div>
                            <div>
                                <label class="label">Langkah 2 Nilai</label>
                                <input type="text" name="hero_step_2_value" value="{{ old('hero_step_2_value', $cmsData['hero_step_2_value']) }}" class="input text-xs" required />
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="label">Langkah 3 Label</label>
                                <input type="text" name="hero_step_3_label" value="{{ old('hero_step_3_label', $cmsData['hero_step_3_label']) }}" class="input text-xs" required />
                            </div>
                            <div>
                                <label class="label">Langkah 3 Nilai</label>
                                <input type="text" name="hero_step_3_value" value="{{ old('hero_step_3_value', $cmsData['hero_step_3_value']) }}" class="input text-xs" required />
                            </div>
                        </div>
                        <div>
                            <label class="label">Judul Kartu Mengambang</label>
                            <input type="text" name="hero_floating_title" value="{{ old('hero_floating_title', $cmsData['hero_floating_title']) }}" class="input" required />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Deskripsi Kartu Mengambang</label>
                            <input type="text" name="hero_floating_desc" value="{{ old('hero_floating_desc', $cmsData['hero_floating_desc']) }}" class="input" required />
                        </div>
                    </div>
                </div>
            </div>

            {{-- TAB: ANNOUNCEMENT BAR --}}
            <div x-show="tab === 'announcement'" x-cloak class="dash-panel space-y-5 p-6">
                <div class="border-b border-line pb-4">
                    <h2 class="font-serif text-2xl text-forest">Announcement Bar Global</h2>
                    <p class="mt-1 text-xs text-muted">Pita informasi paling atas di seluruh halaman pelanggan (cocok untuk pengumuman event tahunan atau promo ongkir).</p>
                </div>

                <label class="flex items-center justify-between rounded-2xl border border-line bg-ivory/70 px-4 py-3 cursor-pointer">
                    <div>
                        <p class="text-sm font-semibold text-forest">Tampilkan Announcement Bar di Header</p>
                        <p class="text-xs text-muted">Nonaktifkan jika tidak sedang menjalankan pengumuman khusus.</p>
                    </div>
                    <input type="hidden" name="announcement_enabled" value="0" />
                    <input type="checkbox" name="announcement_enabled" value="1" {{ old('announcement_enabled', $cmsData['announcement_enabled']) ? 'checked' : '' }} class="h-5 w-5 rounded border-line text-forest focus:ring-forest" />
                </label>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label">Label Badge</label>
                        <input type="text" name="announcement_badge" value="{{ old('announcement_badge', $cmsData['announcement_badge']) }}" class="input" required />
                    </div>
                    <div>
                        <label class="label">Teks Tautan</label>
                        <input type="text" name="announcement_link_text" value="{{ old('announcement_link_text', $cmsData['announcement_link_text']) }}" class="input" required />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">Pesan Pengumuman</label>
                        <input type="text" name="announcement_text" value="{{ old('announcement_text', $cmsData['announcement_text']) }}" class="input" required />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">URL Tujuan Tautan</label>
                        <input type="text" name="announcement_link_url" value="{{ old('announcement_link_url', $cmsData['announcement_link_url']) }}" class="input font-mono text-xs" required />
                    </div>
                </div>
            </div>

            {{-- TAB: SPOTLIGHT & PILLARS --}}
            <div x-show="tab === 'spotlight'" x-cloak class="dash-panel space-y-5 p-6">
                <div class="border-b border-line pb-4">
                    <h2 class="font-serif text-2xl text-forest">Sorotan Event Tahunan &amp; Pilar Kepercayaan</h2>
                    <p class="mt-1 text-xs text-muted">Atur judul bagian Event Tahunan (yang otomatis menampilkan Event Besar aktif dari menu Event Tahunan) serta 3 pilar keunggulan RANAYA.</p>
                </div>

                <label class="flex items-center justify-between rounded-2xl border border-line bg-ivory/70 px-4 py-3 cursor-pointer">
                    <div>
                        <p class="text-sm font-semibold text-forest">Tampilkan Sorotan Event Tahunan di Beranda &amp; Katalog</p>
                        <p class="text-xs text-muted">Otomatis menarik daftar Event Besar aktif yang diikuti UMKM.</p>
                    </div>
                    <input type="hidden" name="event_section_enabled" value="0" />
                    <input type="checkbox" name="event_section_enabled" value="1" {{ old('event_section_enabled', $cmsData['event_section_enabled']) ? 'checked' : '' }} class="h-5 w-5 rounded border-line text-forest focus:ring-forest" />
                </label>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="label">Judul Bagian Event Tahunan</label>
                        <input type="text" name="event_section_title" value="{{ old('event_section_title', $cmsData['event_section_title']) }}" class="input" required />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">Subjudul Bagian Event Tahunan</label>
                        <input type="text" name="event_section_subtitle" value="{{ old('event_section_subtitle', $cmsData['event_section_subtitle']) }}" class="input" required />
                    </div>
                </div>

                <div class="grid gap-4 border-t border-line pt-4 md:grid-cols-3">
                    @foreach ([1, 2, 3] as $idx)
                        <div class="rounded-2xl border border-line bg-ivory/40 p-4 space-y-2.5">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Pilar #{{ $idx }}</p>
                            <div>
                                <label class="label">Judul Pilar {{ $idx }}</label>
                                <input type="text" name="pillar_{{ $idx }}_title" value="{{ old("pillar_{$idx}_title", $cmsData["pillar_{$idx}_title"]) }}" class="input" required />
                            </div>
                            <div>
                                <label class="label">Deskripsi Pilar {{ $idx }}</label>
                                <textarea name="pillar_{{ $idx }}_desc" rows="3" class="input" required>{{ old("pillar_{$idx}_desc", $cmsData["pillar_{$idx}_desc"]) }}</textarea>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- TAB: FOOTER --}}
            <div x-show="tab === 'footer'" x-cloak class="dash-panel space-y-5 p-6">
                <div class="border-b border-line pb-4">
                    <h2 class="font-serif text-2xl text-forest">Footer &amp; Informasi Kontak Resmi</h2>
                    <p class="mt-1 text-xs text-muted">Ditampilkan di footer seluruh halaman publik dan halaman belanja pelanggan.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="label">Tagline Brand di Footer</label>
                        <textarea name="footer_tagline" rows="2" class="input" required>{{ old('footer_tagline', $cmsData['footer_tagline']) }}</textarea>
                    </div>
                    <div>
                        <label class="label">Kota / Wilayah Layanan</label>
                        <input type="text" name="footer_city" value="{{ old('footer_city', $cmsData['footer_city']) }}" class="input" required />
                    </div>
                    <div>
                        <label class="label">Email Bantuan Resmi</label>
                        <input type="text" name="footer_email" value="{{ old('footer_email', $cmsData['footer_email']) }}" class="input" required />
                    </div>
                    <div>
                        <label class="label">Nomor WhatsApp Layanan</label>
                        <input type="text" name="footer_whatsapp" value="{{ old('footer_whatsapp', $cmsData['footer_whatsapp']) }}" class="input" required />
                    </div>
                    <div>
                        <label class="label">Akun Instagram Resmi</label>
                        <input type="text" name="footer_instagram" value="{{ old('footer_instagram', $cmsData['footer_instagram']) }}" class="input" required />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">Teks Hak Cipta (Copyright)</label>
                        <input type="text" name="footer_copyright" value="{{ old('footer_copyright', $cmsData['footer_copyright']) }}" class="input" required />
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-forest/15 bg-forest/5 px-5 py-4">
                <p class="text-xs text-charcoal/80">Perubahan tersimpan ke database platform dan langsung aktif pada logo, favicon, dan storefront publik.</p>
                <button type="submit" class="btn-primary !px-6 !py-3">
                    <x-icon name="check-circle" class="h-4 w-4" />
                    Simpan &amp; Terbitkan CMS
                </button>
            </div>
        </form>
    </div>
@endsection
