<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_layout_exposes_pwa_metadata_and_mobile_tabbar_for_guests(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('manifest.webmanifest', false)
            ->assertSee('apple-touch-icon', false)
            ->assertSee('viewport-fit=cover', false)
            ->assertSee('theme-color', false)
            ->assertSee('Navigasi aplikasi', false)
            ->assertSee('Pasang aplikasi', false);
    }

    public function test_customer_mobile_tabbar_uses_customer_routes(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('home'))
            ->assertOk()
            ->assertSee(route('orders.index'), false)
            ->assertSee(route('demands.index'), false)
            ->assertSee(route('notifications.index'), false)
            ->assertDontSee(route('umkm.dashboard'), false)
            ->assertDontSee(route('admin.dashboard'), false);
    }

    public function test_umkm_mobile_tabbar_uses_umkm_routes(): void
    {
        $umkm = User::factory()->umkm()->create();
        BusinessProfile::factory()->create(['user_id' => $umkm->id]);

        $this->actingAs($umkm)
            ->get(route('home'))
            ->assertOk()
            ->assertSee(route('umkm.demands.index'), false)
            ->assertDontSee(route('demands.create'), false)
            ->assertDontSee(route('admin.dashboard'), false);
    }

    public function test_dashboard_layout_adds_mobile_tabbar_and_menu_trigger(): void
    {
        $umkm = User::factory()->umkm()->create();
        BusinessProfile::factory()->create(['user_id' => $umkm->id]);

        $this->actingAs($umkm)
            ->get(route('umkm.dashboard'))
            ->assertOk()
            ->assertSee('Navigasi dashboard', false)
            ->assertSee('sidebar = true', false)
            ->assertSee(route('umkm.products.index'), false);
    }

    public function test_admin_dashboard_mobile_tabbar_uses_admin_routes(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Navigasi dashboard', false)
            ->assertSee(route('admin.businesses.index'), false)
            ->assertSee(route('admin.reports.index'), false)
            ->assertDontSee(route('umkm.products.index'), false);
    }

    public function test_manifest_and_offline_assets_are_present_and_valid(): void
    {
        $manifestPath = public_path('manifest.webmanifest');

        $this->assertFileExists($manifestPath);
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('icons/icon-192.png'));
        $this->assertFileExists(public_path('icons/icon-512.png'));
        $this->assertFileExists(public_path('icons/maskable-512.png'));

        $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('RANAYA — UMKM Bogor', $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/?source=pwa', $manifest['start_url']);
        $this->assertNotEmpty($manifest['icons']);
    }
}
