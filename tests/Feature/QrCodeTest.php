<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\User;
use App\Services\QrCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_umkm_can_download_own_qr_as_png_and_svg(): void
    {
        $business = BusinessProfile::factory()->create(['name' => 'Dapur QR']);

        $png = $this->actingAs($business->user)->get(route('umkm.qr.download', ['format' => 'png']));

        $png->assertOk();
        $png->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", $png->getContent());
        $this->assertStringContainsString('ranaya-qr-dapur-qr.png', $png->headers->get('Content-Disposition'));

        $svg = $this->actingAs($business->user)->get(route('umkm.qr.download', ['format' => 'svg']));

        $svg->assertOk();
        $this->assertStringContainsString('image/svg+xml', $svg->headers->get('Content-Type'));
        $this->assertStringContainsString('<svg', $svg->getContent());
    }

    public function test_public_can_download_qr_only_for_visible_businesses(): void
    {
        $approved = BusinessProfile::factory()->create();
        $suspended = BusinessProfile::factory()->create(['status' => BusinessProfile::STATUS_SUSPENDED]);
        $pending = BusinessProfile::factory()->pending()->create();

        $this->get(route('businesses.qr', [$approved, 'png']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->get(route('businesses.qr', [$suspended, 'svg']))
            ->assertOk();

        $this->get(route('businesses.qr', [$pending, 'png']))->assertNotFound();
    }

    public function test_non_umkm_cannot_download_private_qr(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('umkm.qr.download', ['format' => 'png']))
            ->assertForbidden();
    }

    public function test_qr_is_shown_in_settings_dashboard_and_public_shop(): void
    {
        $business = BusinessProfile::factory()->create(['name' => 'Toko QR Tampil']);

        $this->actingAs($business->user)
            ->get(route('umkm.settings.edit'))
            ->assertOk()
            ->assertSee('QR halaman usaha')
            ->assertSee('data:image/svg+xml;base64,', false)
            ->assertSee(route('businesses.qr', [$business, 'png']), false)
            ->assertSee(route('businesses.qr', [$business, 'svg']), false);

        $this->actingAs($business->user)
            ->get(route('umkm.dashboard'))
            ->assertOk()
            ->assertSee('QR halaman usaha');

        $this->get(route('businesses.show', $business))
            ->assertOk()
            ->assertSee('QR halaman usaha')
            ->assertSee('data:image/svg+xml;base64,', false);
    }

    public function test_qr_service_encodes_the_url_in_both_formats(): void
    {
        $service = app(QrCodeService::class);

        $this->assertStringStartsWith("\x89PNG", $service->png('https://ranaya.test/umkm/toko'));
        $this->assertStringContainsString('<svg', $service->svg('https://ranaya.test/umkm/toko'));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $service->dataUri('https://ranaya.test/umkm/toko'));
    }
}
