<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class CmsService
{
    public const SETTINGS_KEY = 'cms_config';

    public function defaults(): array
    {
        return [
            'announcement_enabled' => true,
            'announcement_badge' => 'Ekonomi Lokal Bogor',
            'announcement_text' => 'Belanja langsung ke UMKM Bogor — pembayaran terverifikasi langsung ke penjual & dilindungi fitur komplain.',
            'announcement_link_text' => 'Jelajahi Katalog',
            'announcement_link_url' => '/katalog',

            'site_logo_path' => null,
            'site_favicon_path' => null,

            'hero_eyebrow' => 'UMKM Lokal Bogor · Kurasi & Demand Matching',
            'hero_title' => 'Dari Bogor, untuk',
            'hero_highlight' => 'tumbuh bersama.',
            'hero_subtitle' => 'Belanja produk autentik langsung dari pengrajin dan produsen Bogor. Untuk kebutuhan acara atau banyak produk sekaligus, ajukan permintaan dan biarkan UMKM terverifikasi menawar.',
            'hero_primary_cta_text' => 'Jelajahi Katalog',
            'hero_primary_cta_url' => '/katalog',
            'hero_secondary_cta_text' => 'Ajukan Permintaan',
            'hero_secondary_cta_url' => '/permintaan/baru',
            'hero_image_path' => null,

            'hero_card_eyebrow' => 'Demand-to-Production',
            'hero_card_title' => 'Butuh paket acara atau produk custom?',
            'hero_card_desc' => 'Ceritakan anggaran dan batas waktu Anda. Sistem mencocokkan permintaan Anda dengan UMKM Bogor terverifikasi — bahkan kolaborasi antar-toko.',
            'hero_step_1_label' => '1. Ajukan',
            'hero_step_1_value' => 'Anggaran jelas',
            'hero_step_2_label' => '2. Tawar',
            'hero_step_2_value' => 'UMKM cocok',
            'hero_step_3_label' => '3. Produksi',
            'hero_step_3_value' => 'Langsung & aman',

            'hero_floating_title' => 'Pembayaran Langsung & Aman',
            'hero_floating_desc' => 'Pembayaran QRIS terverifikasi langsung ke toko dengan proteksi komplain & pengembalian dana.',

            'event_section_enabled' => true,
            'event_section_title' => 'Event & Promo Spesial RANAYA',
            'event_section_subtitle' => 'Gunakan kode event tahunan pada toko UMKM Bogor yang ikut berpartisipasi.',

            'pillar_1_title' => 'Kurasi UMKM Bogor Asli',
            'pillar_1_desc' => 'Setiap toko diverifikasi admin dengan identitas usaha jelas, lokasi tervalidasi, dan ulasan terverifikasi pembeli.',
            'pillar_2_title' => 'Langsung ke Penjual & Transparan',
            'pillar_2_desc' => 'Dana masuk langsung ke UMKM pilihan Anda tanpa potongan tersembunyi, lengkap dengan ongkir jarak akurat.',
            'pillar_3_title' => 'Komplain & Refund Terjamin',
            'pillar_3_desc' => 'Barang tidak sesuai atau rusak? Ajukan pengembalian dana dengan mediasi cepat dari tim moderator RANAYA.',

            'footer_tagline' => 'Marketplace UMKM Bogor dengan kurasi kualitas, kolaborasi bundel antar-UMKM, dan fitur permintaan khusus (Demand-to-Production Matching).',
            'footer_city' => 'Kota & Kabupaten Bogor, Jawa Barat',
            'footer_email' => 'halo@ranaya.id',
            'footer_whatsapp' => '0812-8000-2026',
            'footer_instagram' => '@ranaya.bogor',
            'footer_copyright' => '© 2026 RANAYA Marketplace UMKM Bogor. Seluruh hak cipta dilindungi.',
        ];
    }

    public function all(): array
    {
        $defaults = $this->defaults();

        if (! Schema::hasTable('platform_settings')) {
            return $defaults;
        }

        $raw = PlatformSetting::getValue(self::SETTINGS_KEY);
        if (! is_string($raw) || $raw === '') {
            return $defaults;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $defaults;
        }

        return array_replace($defaults, array_intersect_key($decoded, $defaults));
    }

    public function update(
        array $data,
        ?UploadedFile $heroImage = null,
        bool $removeHeroImage = false,
        ?UploadedFile $siteLogo = null,
        bool $removeSiteLogo = false,
        ?UploadedFile $siteFavicon = null,
        bool $removeSiteFavicon = false,
    ): array {
        $current = $this->all();
        $defaults = $this->defaults();

        $next = $current;
        foreach (array_keys($defaults) as $key) {
            if (in_array($key, ['hero_image_path', 'site_logo_path', 'site_favicon_path'], true)) {
                continue;
            }
            if (in_array($key, ['announcement_enabled', 'event_section_enabled'], true)) {
                $next[$key] = filter_var($data[$key] ?? false, FILTER_VALIDATE_BOOL);
                continue;
            }
            if (array_key_exists($key, $data)) {
                $next[$key] = trim((string) ($data[$key] ?? '')) ?: $defaults[$key];
            }
        }

        $next['hero_image_path'] = $this->handleAssetUpload($current['hero_image_path'] ?? null, $heroImage, $removeHeroImage, 'cms');
        $next['site_logo_path'] = $this->handleAssetUpload($current['site_logo_path'] ?? null, $siteLogo, $removeSiteLogo, 'cms/brand');
        $next['site_favicon_path'] = $this->handleAssetUpload($current['site_favicon_path'] ?? null, $siteFavicon, $removeSiteFavicon, 'cms/brand');

        PlatformSetting::setValue(self::SETTINGS_KEY, json_encode($next, JSON_UNESCAPED_UNICODE));

        return $next;
    }

    public function reset(): array
    {
        $current = $this->all();
        foreach (['hero_image_path', 'site_logo_path', 'site_favicon_path'] as $pathKey) {
            if (! empty($current[$pathKey])) {
                Storage::disk('public')->delete($current[$pathKey]);
            }
        }

        $defaults = $this->defaults();
        PlatformSetting::setValue(self::SETTINGS_KEY, json_encode($defaults, JSON_UNESCAPED_UNICODE));

        return $defaults;
    }

    private function handleAssetUpload(?string $currentPath, ?UploadedFile $file, bool $remove, string $directory): ?string
    {
        $nextPath = $currentPath;

        if ($remove && ! empty($currentPath)) {
            Storage::disk('public')->delete($currentPath);
            $nextPath = null;
        }

        if ($file !== null) {
            if (! empty($currentPath)) {
                Storage::disk('public')->delete($currentPath);
            }
            $nextPath = $file->store($directory, 'public');
        }

        return $nextPath;
    }
}
